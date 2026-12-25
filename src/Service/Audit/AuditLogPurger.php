<?php

declare(strict_types=1);

namespace App\Service\Audit;

use App\Repository\AuditLogRepository;
use App\Service\AuditLogger;
use App\Service\AuditLogIntegrityService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The one way audit-log rows leave the database after their retention (S46, AL-33): the daily cleanup command
 * and the weekly retention handler both call this, so deleting evidence always leaves the entry
 * `audit_log_purge` (count, cut-off, retention) in the log itself (ISO 27001 7.5.3).
 */
final class AuditLogPurger
{
    public function __construct(
        private readonly AuditLogRepository $auditLogRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly AuditLogger $auditLogger,
        private readonly AuditLogIntegrityService $integrity,
    ) {
    }

    /**
     * Deletes the rows older than $cutoff and writes the meta entry; returns the number deleted.
     */
    public function purge(\DateTimeImmutable $cutoff, int $retentionDays, string $actor): int
    {
        $deleted = $this->auditLogRepository->deleteOldLogs($cutoff);
        $this->entityManager->flush();
        if ($deleted > 0) {
            $this->integrity->releaseHeadsAfterPurge();
            $this->auditLogger->logCustom(
                action: 'audit_log_purge',
                entityType: 'AuditLog',
                entityId: null,
                newValues: [
                    'deleted_count' => $deleted,
                    'cutoff_date' => $cutoff->format('Y-m-d H:i:s'),
                    'retention_days' => $retentionDays,
                ],
                description: sprintf('Purged %d audit log entries older than %s (retention: %d days)', $deleted, $cutoff->format('Y-m-d'), $retentionDays),
                userName: $actor,
            );
        }

        return $deleted;
    }
}
