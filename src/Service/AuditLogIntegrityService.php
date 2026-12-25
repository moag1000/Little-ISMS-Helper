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
            if ($log->getId() !== null && $log->getHmac() !== null) {
                $this->storeHead($chainId, (int) $log->getId(), $log->getHmac());
            }
        });
    }

    /**
     * Signs and writes many rows in one transaction and one flush (S50): every chain involved is locked once (in
     * id order, so two batches cannot wait for each other), each row takes the signature of the one before it in
     * memory, the head mark of each chain is set once to its last row. One flush per row cost O(rows in the unit
     * of work) each, so a policy approval that logs a row per person took minutes.
     *
     * @param list<AuditLog>  $logs    in the order they were produced
     * @param callable(): void $persist persists and flushes all of $logs
     */
    public function writeSignedBatch(array $logs, callable $persist): void
    {
        if ($logs === []) {
            return;
        }
        if (!$this->isEnabled()) {
            $persist();

            return;
        }
        $this->entityManager->wrapInTransaction(function () use ($logs, $persist): void {
            $chainIds = array_values(array_unique(array_map(static fn (AuditLog $l): int => $l->getTenant()?->getId() ?? 0, $logs)));
            sort($chainIds);
            $previous = [];
            foreach ($chainIds as $chainId) {
                $this->lockChain($chainId);
                $previous[$chainId] = $this->latestHmac($chainId, null, true);
            }
            $last = [];
            foreach ($logs as $log) {
                $chainId = $log->getTenant()?->getId() ?? 0;
                $log->startChainV2($chainId);
                $log->setPreviousHmac($previous[$chainId]);
                $log->setHmac(hash_hmac(self::ALGO, $log->getSigningPayload(), $this->hmacSecret));
                $previous[$chainId] = $log->getHmac();
                $last[$chainId] = $log;
            }
            $persist();
            foreach ($last as $chainId => $log) {
                if ($log->getId() !== null && $log->getHmac() !== null) {
                    $this->storeHead($chainId, (int) $log->getId(), $log->getHmac());
                }
            }
        });
    }

    /**
     * Head mark of a chain (S46, tail truncation): the newest signed row's id and hmac, written in the same
     * transaction as the row and signed with the chain key, kept in the chain's lock row. Deleting the newest rows
     * leaves a mark that points at a row that is gone; the verification reports that as `tail_truncated`.
     */
    private function storeHead(int $chainId, int $rowId, string $hmac): void
    {
        $this->entityManager->getConnection()->executeStatement(
            "UPDATE system_settings SET value = :value WHERE category = 'audit_log' AND setting_key = :key",
            [
                'value' => json_encode([
                    'id' => $rowId,
                    'hmac' => $hmac,
                    'sig' => $this->headSignature($chainId, $rowId, $hmac),
                ], JSON_THROW_ON_ERROR),
                'key' => 'chain_lock_' . $chainId,
            ],
        );
    }

    private function headSignature(int $chainId, int $rowId, string $hmac): string
    {
        return hash_hmac(self::ALGO, 'head|' . $chainId . '|' . $rowId . '|' . $hmac, $this->hmacSecret);
    }

    /**
     * @return array{id:int,hmac:string,sig:string}|null
     */
    private function readHead(int $chainId): ?array
    {
        $raw = $this->entityManager->getConnection()->fetchOne(
            'SELECT value FROM system_settings WHERE category = :category AND setting_key = :key',
            ['category' => 'audit_log', 'key' => 'chain_lock_' . $chainId],
        );
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data) || !isset($data['id'], $data['hmac'], $data['sig'])) {
            return null;
        }

        return ['id' => (int) $data['id'], 'hmac' => (string) $data['hmac'], 'sig' => (string) $data['sig']];
    }

    /**
     * Sets the head mark of a chain to its newest signed row (or removes it when none is left). Called where the
     * log is legitimately rewritten (resign, restore), after the retention purge removed the marked row, and by
     * the nightly check for a chain that has no mark yet (first run after the upgrade).
     */
    public function resetHead(int $chainId): void
    {
        if (!$this->isEnabled()) {
            return;
        }
        $row = $this->entityManager->getConnection()->fetchAssociative(
            'SELECT id, hmac FROM audit_log WHERE hmac IS NOT NULL AND chain_id = :chain ORDER BY id DESC LIMIT 1',
            ['chain' => $chainId],
        );
        if ($row === false) {
            $this->entityManager->getConnection()->executeStatement(
                'UPDATE system_settings SET value = NULL WHERE category = :category AND setting_key = :key',
                ['category' => 'audit_log', 'key' => 'chain_lock_' . $chainId],
            );

            return;
        }
        $this->wrapLock($chainId, fn () => $this->storeHead($chainId, (int) $row['id'], (string) $row['hmac']));
    }

    /** Re-points the head marks of every chain; used after restore and resign. */
    public function resetAllHeads(): void
    {
        foreach ($this->chainScopes() as $chainId) {
            $this->resetHead($chainId);
        }
    }

    /**
     * Drops the head mark of a chain whose marked row is gone because the retention purge removed it
     * (the whole chain was older than the cut-off), then re-points the rest. Marks of chains whose rows were
     * cut away from the tail stay and are reported.
     */
    public function releaseHeadsAfterPurge(): void
    {
        if (!$this->isEnabled()) {
            return;
        }
        $keys = $this->entityManager->getConnection()->fetchFirstColumn(
            "SELECT setting_key FROM system_settings WHERE category = 'audit_log' AND setting_key LIKE 'chain_lock\_%' AND value IS NOT NULL",
        );
        foreach ($keys as $key) {
            $chainId = (int) substr((string) $key, strlen('chain_lock_'));
            $head = $this->readHead($chainId);
            if ($head === null) {
                continue;
            }
            $exists = $this->entityManager->getConnection()->fetchOne(
                'SELECT 1 FROM audit_log WHERE id = :id',
                ['id' => $head['id']],
            );
            if ($exists === false) {
                $this->resetHead($chainId);
            }
        }
    }

    /** Runs $work under the chain's lock row (own transaction when none is open). */
    private function wrapLock(int $chainId, callable $work): void
    {
        $this->entityManager->wrapInTransaction(function () use ($chainId, $work): void {
            $this->lockChain($chainId);
            $work();
        });
    }

    /** Nightly check: a chain without a mark (written before this check existed) gets one when it is clean. */
    public function adoptHeadIfMissing(int $chainId): void
    {
        if ($this->readHead($chainId) === null) {
            $this->resetHead($chainId);
        }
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
            array_push($issues, ...$this->checkHead($chainId));
            if ($onProgress !== null) {
                $onProgress($checked);
            }

            return $issues;
        };

        return TenantFilterState::suspended($this->entityManager, $walk);
    }

    /**
     * The chain's head mark must still point at its row: a missing row means the newest entries were cut away.
     *
     * @return list<array{id:int,reason:string}>
     */
    private function checkHead(int $chainId): array
    {
        $head = $this->readHead($chainId);
        if ($head === null) {
            return [];
        }
        if (!hash_equals($this->headSignature($chainId, $head['id'], $head['hmac']), $head['sig'])) {
            return [['id' => $head['id'], 'reason' => 'head_mark_invalid']];
        }
        $hmac = $this->entityManager->getConnection()->fetchOne(
            'SELECT hmac FROM audit_log WHERE id = :id AND chain_id = :chain',
            ['id' => $head['id'], 'chain' => $chainId],
        );
        if ($hmac === false) {
            return [['id' => $head['id'], 'reason' => 'tail_truncated']];
        }

        return $hmac === $head['hmac'] ? [] : [['id' => $head['id'], 'reason' => 'hmac_invalid']];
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
