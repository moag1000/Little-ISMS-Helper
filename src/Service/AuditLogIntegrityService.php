<?php

declare(strict_types=1);

namespace App\Service;

use App\Doctrine\TenantFilterState;
use App\Entity\AuditLog;
use App\Entity\Tenant;
use App\Repository\SystemSettingsRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\EntityManagerInterface;

/**
 * AUD-02: Signs audit-log rows with HMAC-SHA256 and chains them via previousHmac.
 *
 * Chain:   row_N.hmac = HMAC(payload(row_N) including row_{N-1}.hmac).
 * Deletion or tampering of any row breaks verification of the next row's HMAC.
 *
 * One chain per organisation (B3, 2026-11): row_{N-1} is the newest signed row
 * of the SAME organisation (tenant_id), rows without organisation form the
 * instance chain. The predecessor is read without the Doctrine tenant filter,
 * so a request, a console command and a job sign the same way. Before B3 the
 * predecessor depended on the filter of the writing context (own organisation
 * in a request, the whole table in console/jobs), so older rows may point to
 * another organisation's row; {@see verifyChain()} accepts such a link when the
 * row it points to exists and is older — a deleted or rewritten row still breaks it.
 *
 * S46 (strict chain): a row signed from now on is version 2. Its chain is the plain number
 * `chain_id` (organisation id, 0 = instance), it is written under a lock on that chain
 * ({@see writeSigned()}), so two writers cannot take the same predecessor, and verification
 * demands that its predecessor is exactly the row before it in the same chain. The tolerance
 * for links to "some older row" stays only for version-1 rows (signed before S46). Rows without
 * signature inside a signed chain are reported.
 *
 * Secret is read from env APP_AUDIT_HMAC_KEY (must be set in production;
 * empty secret falls back to a derived key and emits no signature to avoid
 * a false sense of integrity).
 */
final class AuditLogIntegrityService
{
    private const string ALGO = 'sha256';

    /** Rows kept managed before the verification walk clears the EntityManager. */
    private const int BATCH = 500;

    private readonly string $hmacSecret;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        ?string $hmacSecret,
        private readonly ?SystemSettingsRepository $settings = null,
        ?string $appSecret = null,
    ) {
        $secret = (string) $hmacSecret;
        // No handgrip for operators (S46): without APP_AUDIT_HMAC_KEY the key is derived from the installation's
        // APP_SECRET; an own key stays possible and is better when APP_SECRET is ever rotated.
        if ($secret === '' && $appSecret !== null && $appSecret !== '') {
            $secret = hash_hmac('sha256', 'audit-log-chain', $appSecret);
        }
        $this->hmacSecret = $secret;
    }

    public function isEnabled(): bool
    {
        return $this->hmacSecret !== '';
    }

    /**
     * Signs a row and runs $persist (persist + flush of the row) in one transaction under a lock on
     * the row's chain: the predecessor is read after the lock, so a parallel writer of the same
     * organisation waits and signs on top of this row instead of forking the chain (S46).
     *
     * @param callable(): void $persist
     */
    public function writeSigned(AuditLog $log, callable $persist): void
    {
        if (!$this->isEnabled()) {
            $persist();

            return;
        }
        $chainId = $log->getTenant()?->getId() ?? 0;
        $this->entityManager->wrapInTransaction(function () use ($log, $chainId, $persist): void {
            $this->lockChain($chainId);
            $this->sign($log, true);
            $persist();
        });
    }

    /**
     * Called before AuditLog is persisted. Sets previousHmac from the latest
     * signed row of the log's organisation and computes the row's own hmac.
     * Outside {@see writeSigned()} no lock is held (tests, tools).
     */
    public function sign(AuditLog $log, bool $locking = false): void
    {
        if (!$this->isEnabled()) {
            return;
        }

        $chainId = $log->getTenant()?->getId() ?? 0;
        $log->startChainV2($chainId);
        $log->setPreviousHmac($this->latestHmac($chainId, null, $locking));
        $log->setHmac(hash_hmac(self::ALGO, $log->getSigningPayload(), $this->hmacSecret));
    }

    /**
     * Re-sign a row with an explicit previousHmac — used by the
     * app:audit-log:resign command when walking the chain from a
     * specific starting point. Bypasses the latest-row lookup so
     * mid-chain re-signing does not inherit the terminal HMAC as
     * every row's predecessor (which would corrupt the chain).
     * Keeps the row's chain and signature version.
     */
    public function signWithPrevious(AuditLog $log, ?string $previousHmac): void
    {
        if (!$this->isEnabled()) {
            return;
        }
        $log->setPreviousHmac($previousHmac);
        $log->setHmac(hash_hmac(self::ALGO, $log->getSigningPayload(), $this->hmacSecret));
    }

    /**
     * Newest signed HMAC of one chain (organisation id, 0 = instance chain),
     * optionally only among rows with id <= $upToId. Reads past the tenant filter.
     * $locking reads the committed newest row (FOR UPDATE), not the transaction's snapshot.
     */
    public function latestHmac(int $chainId, ?int $upToId = null, bool $locking = false): ?string
    {
        $sql = 'SELECT hmac FROM audit_log WHERE hmac IS NOT NULL AND chain_id = :chain';
        $params = ['chain' => $chainId];
        if ($upToId !== null) {
            $sql .= ' AND id <= :upTo';
            $params['upTo'] = $upToId;
        }
        $hmac = $this->entityManager->getConnection()
            ->fetchOne($sql . ' ORDER BY id DESC LIMIT 1' . ($locking ? ' FOR UPDATE' : ''), $params);

        return is_string($hmac) ? $hmac : null;
    }

    /**
     * One lock row per chain (system_settings audit_log/chain_lock_<id>), created on first use.
     * Held until the surrounding transaction ends.
     */
    private function lockChain(int $chainId): void
    {
        $connection = $this->entityManager->getConnection();
        $key = 'chain_lock_' . $chainId;
        $select = 'SELECT id FROM system_settings WHERE category = :category AND setting_key = :key FOR UPDATE';
        $params = ['category' => 'audit_log', 'key' => $key];
        if ($connection->fetchOne($select, $params) !== false) {
            return;
        }
        $postgres = $connection->getDatabasePlatform() instanceof PostgreSQLPlatform;
        $connection->executeStatement(
            ($postgres ? 'INSERT' : 'INSERT IGNORE')
            . ' INTO system_settings (category, setting_key, is_encrypted, description, created_at)'
            . ' VALUES (:category, :key, ' . ($postgres ? 'FALSE' : '0') . ', :description, :createdAt)'
            . ($postgres ? ' ON CONFLICT DO NOTHING' : ''),
            $params + [
                'description' => 'Lock row of one audit-log chain (S46), no setting.',
                'createdAt' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            ],
        );
        $connection->fetchOne($select, $params);
    }

    /**
     * Verifies a single row's HMAC against its current payload.
     */
    public function verify(AuditLog $log): bool
    {
        if (!$this->isEnabled() || $log->getHmac() === null) {
            return false;
        }
        $expected = hash_hmac(self::ALGO, $log->getSigningPayload(), $this->hmacSecret);
        return hash_equals($expected, $log->getHmac());
    }

    /**
     * Ids of every chain: one per organisation that has signed rows, null for the instance chain.
     *
     * @return list<int>
     */
    public function chainScopes(): array
    {
        $ids = $this->entityManager->getConnection()->fetchFirstColumn(
            'SELECT DISTINCT chain_id FROM audit_log WHERE hmac IS NOT NULL',
        );
        $scopes = array_map(static fn (mixed $id): int => (int) $id, $ids);
        sort($scopes);

        return $scopes;
    }

    /**
     * Walks the chain of one organisation from its oldest signed row forward and
     * returns every broken link. $allChains = true walks every chain
     * (instance-wide check for a SUPER_ADMIN without organisation and the CLI).
     *
     * The oldest remaining row of a chain is its anchor: the retention cleanup
     * deletes old rows, so its predecessor may be gone. Rows up to
     * system_settings(audit_log, hmac_legacy_until_id) were signed over microseconds
     * the column never kept: their content counts as "unverifiable", their links are
     * still checked. Memory stays flat — the EntityManager is cleared every
     * {@see self::BATCH} rows.
     *
     * @param callable(int $checked): void|null $onProgress
     */
    public function verifyChain(?Tenant $tenant = null, bool $allChains = false, ?callable $onProgress = null): AuditChainReport
    {
        if (!$this->isEnabled()) {
            return new AuditChainReport([['id' => 0, 'reason' => 'hmac_secret_not_configured']], 0, 0);
        }

        $legacyUntil = (int) ($this->settings?->getSetting('audit_log', 'hmac_legacy_until_id', 0) ?? 0);
        $scopes = $allChains ? $this->chainScopes() : [$tenant?->getId() ?? 0];
        $issues = [];
        $checked = 0;
        $unverifiable = 0;
        foreach ($scopes as $scope) {
            array_push($issues, ...$this->verifyScope($scope, $legacyUntil, $checked, $unverifiable, $onProgress));
        }
        usort($issues, static fn (array $a, array $b): int => $a['id'] <=> $b['id']);

        return new AuditChainReport($issues, $checked, $unverifiable);
    }

    /**
     * Walks one chain by its id (organisation id, 0 = instance chain): the nightly check keeps a result per chain.
     */
    public function verifyChainById(int $chainId): AuditChainReport
    {
        if (!$this->isEnabled()) {
            return new AuditChainReport([['id' => 0, 'reason' => 'hmac_secret_not_configured']], 0, 0);
        }
        $legacyUntil = (int) ($this->settings?->getSetting('audit_log', 'hmac_legacy_until_id', 0) ?? 0);
        $checked = 0;
        $unverifiable = 0;
        $issues = $this->verifyScope($chainId, $legacyUntil, $checked, $unverifiable, null);

        return new AuditChainReport($issues, $checked, $unverifiable);
    }

    /**
     * Signed rows in the chain.
     */
    public function countSigned(?Tenant $tenant = null, bool $allChains = false): int
    {
        $sql = 'SELECT COUNT(*) FROM audit_log WHERE hmac IS NOT NULL';
        if ($allChains) {
            return (int) $this->entityManager->getConnection()->fetchOne($sql);
        }

        return (int) $this->entityManager->getConnection()->fetchOne(
            $sql . ' AND chain_id = :chain',
            ['chain' => $tenant?->getId() ?? 0],
        );
    }

    /**
     * @param callable(int $checked): void|null $onProgress
     *
     * @return list<array{id:int,reason:string}>
     */
    private function verifyScope(
        int $chainId,
        int $legacyUntil,
        int &$checked,
        int &$unverifiable,
        ?callable $onProgress,
    ): array {
        $walk = function () use ($chainId, $legacyUntil, &$checked, &$unverifiable, $onProgress): array {
            $qb = $this->entityManager->createQueryBuilder()
                ->select('a')
                ->from(AuditLog::class, 'a')
                ->where('a.chainId = :chain')
                ->setParameter('chain', $chainId)
                ->orderBy('a.id', \SortDirection::Ascending);

            $issues = [];
            /** @var array<string, list<int>> $unresolved previousHmac => ids of the rows that point to it */
            $unresolved = [];
            $previousHash = null;
            $first = true;
            $inBatch = 0;
            foreach ($qb->getQuery()->toIterable() as $log) {
                /** @var AuditLog $log */
                $id = (int) $log->getId();
                if ($log->getHmac() === null) {
                    // Inside a signed chain every later row carries a signature (S46).
                    if (!$first) {
                        $issues[] = ['id' => $id, 'reason' => 'unsigned_row'];
                    }
                    ++$inBatch;
                    continue;
                }
                if (!$this->verify($log)) {
                    if ($id <= $legacyUntil) {
                        ++$unverifiable;
                    } else {
                        $issues[] = ['id' => $id, 'reason' => 'hmac_invalid'];
                    }
                }
                $pointsTo = $log->getPreviousHmac();
                if (!$first && $pointsTo !== $previousHash) {
                    if ($pointsTo === null || $log->getHmacVersion() >= 2) {
                        $issues[] = ['id' => $id, 'reason' => 'previous_hmac_mismatch'];
                    } else {
                        // Signed before B3 (or two rows signed at the same instant):
                        // valid only if the row it names still exists and is older.
                        $unresolved[$pointsTo][] = $id;
                    }
                }
                $previousHash = $log->getHmac();
                $first = false;
                ++$checked;

                if (++$inBatch >= self::BATCH) {
                    $this->entityManager->clear();
                    $inBatch = 0;
                    if ($onProgress !== null) {
                        $onProgress($checked);
                    }
                }
                if (count($unresolved) >= self::BATCH) {
                    array_push($issues, ...$this->resolveLinks($unresolved));
                    $unresolved = [];
                }
            }
            $this->entityManager->clear();
            array_push($issues, ...$this->resolveLinks($unresolved));
            if ($onProgress !== null) {
                $onProgress($checked);
            }

            return $issues;
        };

        return TenantFilterState::suspended($this->entityManager, $walk);
    }

    /**
     * @param array<string, list<int>> $unresolved
     *
     * @return list<array{id:int,reason:string}>
     */
    private function resolveLinks(array $unresolved): array
    {
        if ($unresolved === []) {
            return [];
        }
        $rows = $this->entityManager->getConnection()->fetchAllKeyValue(
            'SELECT hmac, MIN(id) FROM audit_log WHERE hmac IN (:hashes) GROUP BY hmac',
            ['hashes' => array_map('strval', array_keys($unresolved))],
            ['hashes' => ArrayParameterType::STRING],
        );
        $issues = [];
        foreach ($unresolved as $hash => $ids) {
            $foundId = isset($rows[$hash]) ? (int) $rows[$hash] : null;
            foreach ($ids as $id) {
                if ($foundId === null || $foundId >= $id) {
                    $issues[] = ['id' => $id, 'reason' => 'previous_hmac_mismatch'];
                }
            }
        }

        return $issues;
    }
}
