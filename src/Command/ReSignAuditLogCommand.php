<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\AuditLog;
use App\Repository\AuditLogRepository;
use App\Service\AuditLogger;
use App\Service\AuditLogIntegrityService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Re-sign existing audit-log rows after a signing-payload change (e.g. new
 * columns added to AuditLog::getSigningPayload()). Idempotent — running it
 * multiple times produces the same result.
 *
 * Used once after the Version20260418190000 migration adds `actor_role` to
 * the signing payload; existing rows then carry a NULL actor_role in their
 * HMAC, which matches what AuditLogIntegrityService::verify() computes.
 */
#[AsCommand(
    name: 'app:audit-log:resign',
    description: 'Re-sign audit-log rows after a signing-payload change (idempotent)',
)]
final class ReSignAuditLogCommand
{
    public function __construct(
        private readonly AuditLogRepository $repository,
        private readonly AuditLogIntegrityService $integrity,
        private readonly EntityManagerInterface $entityManager,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(name: 'after', description: 'Only re-sign rows with id greater than this', shortcut: 'a')]
        int $after = 0,
        #[Option(name: 'dry-run', description: 'Compute new HMACs without persisting')]
        bool $dryRun = false,
        #[Option(name: 'batch-size', description: 'Flush every N rows to keep memory bounded', shortcut: 'b')]
        int $batchSize = 500,
        #[Option(name: 'accept-breaks', description: 'Re-sign although the chain check found breaks (key rotation, known repair); the entry records the count')]
        bool $acceptBreaks = false,
    ): int {
        // S46 (AL-14): re-signing "heals" tampering, so the chains are checked first and the run is refused
        // while breaks exist — unless the operator says so; either way the log records the run.
        if (!$this->integrity->isEnabled()) {
            $io->error('APP_AUDIT_HMAC_KEY is not set — there is nothing to sign with.');

            return Command::FAILURE;
        }
        $breaks = $dryRun ? [] : $this->integrity->verifyChain(allChains: true)->issues;
        if ($breaks !== [] && !$acceptBreaks) {
            $io->error(sprintf(
                'The chain check found %d break(s) (first: #%d %s). Re-signing would hide them. Fix the cause, or run with --accept-breaks after a key change.',
                count($breaks),
                $breaks[0]['id'],
                $breaks[0]['reason'],
            ));

            return Command::FAILURE;
        }

        $qb = $this->repository->createQueryBuilder('a') // @phpstan-ignore tenant.unscopedBackgroundQuery (operator CLI re-signs the chains of every organisation)
            ->where('a.id > :after')
            ->setParameter('after', $after)
            ->orderBy('a.id', \SortDirection::Ascending);

        $count = (int) (clone $qb)->select('COUNT(a.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();
        $io->title(sprintf('Re-signing %d audit-log rows%s', $count, $dryRun ? ' (dry-run)' : ''));

        // Anchor previousHmac per chain (one chain per organisation, B3): when
        // --after > 0 each chain continues from its newest row with id <= $after,
        // otherwise every chain starts fresh (anchor null). ISB MINOR finding —
        // sign() would pull the chain's newest row, which is the terminal row,
        // not the predecessor of the row being re-signed.
        return \App\EventListener\AuditLogWriteGuard::rewriting(
            fn (): int => $this->resign($io, $qb, $after, $dryRun, $batchSize, $breaks),
        );
    }

    /**
     * @param list<array{id:int,reason:string}> $breaks
     */
    private function resign(
        SymfonyStyle $io,
        \Doctrine\ORM\QueryBuilder $qb,
        int $after,
        bool $dryRun,
        int $batchSize,
        array $breaks,
    ): int {
        /** @var array<string, ?string> $previousByChain */
        $previousByChain = [];
        $iter = $qb->getQuery()->toIterable();
        $processed = 0;
        $changed = 0;
        foreach ($iter as $row) {
            /** @var AuditLog $row */
            $chainId = $row->getChainId();
            $chain = 'chain-' . $chainId;
            if (!array_key_exists($chain, $previousByChain)) {
                $previousByChain[$chain] = $after > 0 ? $this->integrity->latestHmac($chainId, $after) : null;
            }
            $oldHmac = $row->getHmac();
            $this->integrity->signWithPrevious($row, $previousByChain[$chain]);
            if ($oldHmac !== $row->getHmac()) {
                $changed++;
            }
            $previousByChain[$chain] = $row->getHmac() ?? $previousByChain[$chain];
            $processed++;
            if ($processed % $batchSize === 0) {
                if (!$dryRun) {
                    $this->entityManager->flush();
                }
                // The previous HMACs are plain strings, so clear() keeps memory flat.
                $this->entityManager->clear();
                $io->writeln(sprintf('  … processed %d', $processed));
            }
        }

        if (!$dryRun) {
            $this->entityManager->flush();
            $this->integrity->resetAllHeads();
        }

        if (!$dryRun) {
            $this->auditLogger->logCustom(
                action: 'audit_log_resigned',
                entityType: 'AuditLog',
                entityId: null,
                newValues: ['rows' => $processed, 'changed' => $changed, 'after_id' => $after, 'breaks_accepted' => count($breaks)],
                description: sprintf('Audit-log chain re-signed: %d rows, %d breaks accepted', $processed, count($breaks)),
                userName: 'system:audit-log:resign',
            );
        }

        $io->success(sprintf(
            '%s %d rows (%d HMACs changed, %d untouched)',
            $dryRun ? 'Would re-sign' : 'Re-signed',
            $processed,
            $changed,
            $processed - $changed,
        ));

        return Command::SUCCESS;
    }
}
