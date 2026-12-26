<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Asset;
use App\Entity\AuditFinding;
use App\Entity\Document;
use App\Entity\Incident;
use App\Entity\ProcessingActivity;
use App\Entity\Risk;
use App\Entity\Tenant;
use App\Entity\WorkflowInstance;
use App\Repository\TenantRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Enforces the per-tenant data-retention policies configured in the
 * /admin/settings/data-retention UI (Tenant.dataRetentionPolicies).
 *
 * Until now that UI was a pure stub ("auto-delete cron is NOT implemented"): retention periods were documented but never enforced, so data
 * stayed forever (GDPR Art. 5(1)(e) storage-limitation gap).
 *
 * This service only ever touches entity types the admin has explicitly opted
 * into (auto_delete = true); the GDPR maximum caps are already applied at save
 * time in the controller, the S29 floors (MIN_RETENTION_DAYS) there and here.
 * Deletion goes through EntityManager::remove() in one transaction with its
 * audit batch; a record that other evidence points at is kept
 * (DeletionPolicy::childRefusal), and a deleted document's file goes with it.
 *
 * Retention deletes only records in an END STATE (see END_STATES). An expired
 * record that is still active (an active asset, an open incident, a published
 * VVT entry, ...) is never removed: that would bypass the lifecycle (e.g. the
 * four-eyes asset disposal) and destroy live data. Such records are counted and
 * reported as "overdue for retention, still active" so a person can run the
 * lifecycle transition; no automatic transition is made because every path to
 * an end state needs a human decision or a four-eyes approval.
 *
 * Every query carries the tenant explicitly (the Doctrine tenant filter is not
 * armed in CLI), and the audit trail is written per tenant and type through
 * AuditLogger::logBulk() with that tenant pinned.
 */
final class RetentionEnforcementService
{
    /** The scheduler runs the sweep on Sundays at this hour (see App\Schedule). */
    public const int SWEEP_WEEKDAY = 0;
    public const int SWEEP_HOUR = 4;

    /**
     * entity-type key (as stored in the policy JSON) => [entity class, age field].
     * Only these types can be auto-enforced; any other configured type is
     * reported as "no enforcer" instead of being silently skipped.
     *
     * DELIBERATELY EXCLUDED — DataSubjectRequest, Consent and Person.
     * These are accountability / proof records, not free-floating operational
     * data: a Consent IS the Art. 7(1) proof of what the subject agreed to, a
     * DataSubjectRequest IS the Art. 5(2) evidence that a right was handled, and
     * Person carries BDSG § 26 employee records under their own statutory holds.
     * Blanket time-based auto-deletion would destroy exactly the evidence the
     * GDPR requires us to keep. Their erasure is governed by the dedicated
     * Art. 17 data-subject-request workflow and consent-withdrawal lifecycle
     * (case-by-case, legal-hold aware), NOT by this storage-limitation sweep.
     *
     * @var array<string, array{0: class-string, 1: string}>
     */
    public const array REGISTRY = [
        'asset'               => [Asset::class, 'createdAt'],
        'risk'                => [Risk::class, 'createdAt'],
        'incident'            => [Incident::class, 'createdAt'],
        'document'            => [Document::class, 'uploadedAt'],
        'processing_activity' => [ProcessingActivity::class, 'createdAt'],
        'audit_finding'       => [AuditFinding::class, 'createdAt'],
        'workflow_instance'   => [WorkflowInstance::class, 'startedAt'],
    ];

    /**
     * entity-type key => status values after which a record may be hard-deleted.
     * Taken from the lifecycle definitions in config/workflows/*.yaml:
     * - asset: `disposed` only (`retired` still needs the four-eyes `dispose` step)
     * - risk: `closed` (`accepted` is a live decision under periodic review)
     * - incident / audit_finding: `closed`
     * - document: `archived`, `deleted` (soft-deleted)
     * - processing_activity: `archived`
     * - workflow_instance: `approved`, `rejected`, `cancelled` (all terminal)
     *
     * @var array<string, list<string>>
     */
    public const array END_STATES = [
        'asset'               => ['disposed'],
        'risk'                => ['closed'],
        'incident'            => ['closed'],
        'document'            => ['archived', 'deleted'],
        'processing_activity' => ['archived'],
        'audit_finding'       => ['closed'],
        'workflow_instance'   => ['approved', 'rejected', 'cancelled'],
    ];

    /**
     * S29: the shortest keeping period per type, whatever an organisation sets
     * (ISO 27001 7.5.3 / A.5.33). Records an auditor examines over a
     * certification cycle — incidents, findings, risks, documents, approval
     * runs — are kept at least three years (one cycle: certification audit,
     * two surveillance audits); inventory and VVT entries at least one year.
     * The admin form clamps to these values, and the run applies them again.
     *
     * @var array<string, int>
     */
    public const array MIN_RETENTION_DAYS = [
        'asset'               => 365,
        'risk'                => 1095,
        'incident'            => 1095,
        'document'            => 1095,
        'processing_activity' => 365,
        'audit_finding'       => 1095,
        'workflow_instance'   => 1095,
    ];

    /**
     * Date fields that mark the end of a record's life (closure, completion).
     * Retention runs from the LATEST of: the age field, these fields, updatedAt
     * and the record's last audit row — a record closed yesterday is not
     * deleted because it was created ten years ago (Art. 5(1)(e) counts from
     * the end of the purpose, ISO 27001 A.5.33 from the end of the record).
     *
     * @var array<string, list<string>>
     */
    public const array COMPLETION_FIELDS = [
        'incident'            => ['closedAt', 'resolvedAt'],
        'audit_finding'       => ['closedAt'],
        'processing_activity' => ['endDate'],
        'workflow_instance'   => ['completedAt'],
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TenantRepository $tenantRepository,
        private readonly AuditLogger $auditLogger,
        private readonly LoggerInterface $logger,
        private readonly ?\App\Repository\AuditLogRepository $auditLogRepository = null,
        private readonly ?\App\Lifecycle\DeletionPolicy $deletionPolicy = null,
        private readonly ?\App\Service\Upload\ProtectedUploads $protectedUploads = null,
    ) {
    }

    /**
     * @return list<array{tenant: int|null, entity_type: string, expired: int, deleted: int, note: ?string}>
     */
    public function enforce(bool $apply): array
    {
        $report = [];

        foreach ($this->tenantRepository->findAll() as $tenant) {
            $policies = $tenant->getDataRetentionPolicies() ?? [];

            foreach ($policies as $type => $policy) {
                if (empty($policy['auto_delete'])) {
                    continue; // not opted in
                }
                $days = (int) $policy['retention_days'];
                if ($days <= 0) {
                    continue; // 0 = keep forever
                }
                $days = max($days, self::MIN_RETENTION_DAYS[$type] ?? 0); // S29 floor, also for old settings

                if (!isset(self::REGISTRY[$type])) {
                    $report[] = $this->row($tenant, $type, 0, 0, 'no enforcer (manual cleanup required)');
                    continue;
                }

                [$class, $dateField] = self::REGISTRY[$type];
                $cutoff = new DateTimeImmutable(sprintf('-%d days', $days));
                [$expired, $stillActive] = $this->partitionByEndState(
                    $type,
                    $this->findExpired($class, $dateField, $tenant, $cutoff),
                );
                [$expired, $withEvidence] = $this->withoutEvidenceChildren($this->endedBefore($type, $expired, $cutoff));
                $notes = [];
                if ($stillActive > 0) {
                    $notes[] = sprintf('%d overdue for retention, still active (not deleted)', $stillActive);
                }
                if ($withEvidence > 0) {
                    $notes[] = sprintf('%d kept: evidence records still point at them', $withEvidence);
                }
                $activeNote = $notes === [] ? null : implode('; ', $notes);
                if ($stillActive > 0) {
                    $this->logger->notice('Retention: expired records are not in an end state and were kept', [
                        'tenant' => $tenant->getId(),
                        'entity_type' => $type,
                        'count' => $stillActive,
                    ]);
                }

                if ($expired === []) {
                    $report[] = $this->row($tenant, $type, 0, 0, $activeNote);
                    continue;
                }

                if (!$apply) {
                    $report[] = $this->row($tenant, $type, count($expired), 0, $activeNote);
                    continue;
                }

                $report[] = $this->deleteExpired($tenant, $type, $expired, $cutoff, $days, $activeNote);

                if (!$this->entityManager->isOpen()) {
                    // A flush failure closed the EM — stop gracefully, the cron
                    // re-runs next cycle. Better than throwing fatals downstream.
                    $this->logger->error('Retention enforcement halted: EntityManager closed after a flush failure.');
                    break 2;
                }
            }
        }

        return $report;
    }

    /**
     * Split expired records into those in an end state (deletable) and the
     * count of those still active.
     *
     * @param list<Asset|Risk|Incident|Document|ProcessingActivity|AuditFinding|WorkflowInstance> $records
     * @return array{0: list<Asset|Risk|Incident|Document|ProcessingActivity|AuditFinding|WorkflowInstance>, 1: int}
     */
    private function partitionByEndState(string $type, array $records): array
    {
        $endStates = self::END_STATES[$type] ?? [];
        $deletable = [];
        $active = 0;
        foreach ($records as $record) {
            if (in_array($this->statusOf($record), $endStates, true)) {
                $deletable[] = $record;
            } else {
                ++$active;
            }
        }

        return [$deletable, $active];
    }

    /**
     * S29: a record other evidence points at (findings of an audit, versions of
     * a document, participations …) stays; those keys are RESTRICT anyway.
     *
     * @param list<Asset|Risk|Incident|Document|ProcessingActivity|AuditFinding|WorkflowInstance> $records
     * @return array{0: list<Asset|Risk|Incident|Document|ProcessingActivity|AuditFinding|WorkflowInstance>, 1: int}
     */
    private function withoutEvidenceChildren(array $records): array
    {
        if ($this->deletionPolicy === null) {
            return [$records, 0];
        }
        $kept = 0;
        $deletable = [];
        foreach ($records as $record) {
            if ($this->deletionPolicy->childRefusal($record) !== null) {
                ++$kept;
                continue;
            }
            $deletable[] = $record;
        }

        return [$deletable, $kept];
    }

    /**
     * Keep only records whose life ended before the cutoff (see COMPLETION_FIELDS).
     *
     * @param list<Asset|Risk|Incident|Document|ProcessingActivity|AuditFinding|WorkflowInstance> $records
     * @return list<Asset|Risk|Incident|Document|ProcessingActivity|AuditFinding|WorkflowInstance>
     */
    private function endedBefore(string $type, array $records, DateTimeImmutable $cutoff): array
    {
        if ($records === []) {
            return [];
        }
        $class = self::REGISTRY[$type][0];
        $short = substr($class, (int) strrpos($class, '\\') + 1);
        $lastAudit = $this->auditLogRepository?->lastChangeAt(
            $short,
            array_values(array_filter(array_map(static fn (Asset|Risk|Incident|Document|ProcessingActivity|AuditFinding|WorkflowInstance $r): ?int => $r->getId(), $records))),
        ) ?? [];

        $fields = [self::REGISTRY[$type][1], 'updatedAt', ...(self::COMPLETION_FIELDS[$type] ?? [])];
        $kept = [];
        foreach ($records as $record) {
            $dates = [$lastAudit[(int) $record->getId()] ?? null];
            foreach ($fields as $field) {
                $getter = 'get' . ucfirst($field);
                if (is_callable([$record, $getter])) {
                    $dates[] = $record->$getter();
                }
            }
            $latest = null;
            foreach ($dates as $date) {
                if ($date instanceof \DateTimeInterface && ($latest === null || $date > $latest)) {
                    $latest = $date;
                }
            }
            if ($latest === null || $latest < $cutoff) {
                $kept[] = $record;
            }
        }

        return $kept;
    }

    private function statusOf(object $record): ?string
    {
        if ($record instanceof Risk || $record instanceof Incident) {
            return $record->getStatusValue();
        }
        if ($record instanceof Asset || $record instanceof Document || $record instanceof ProcessingActivity
            || $record instanceof AuditFinding || $record instanceof WorkflowInstance) {
            return $record->getStatus();
        }

        return null;
    }

    /**
     * @param list<Asset|Risk|Incident|Document|ProcessingActivity|AuditFinding|WorkflowInstance> $expired
     * @return array{tenant: int|null, entity_type: string, expired: int, deleted: int, note: ?string}
     */
    private function deleteExpired(
        Tenant $tenant,
        string $type,
        array $expired,
        DateTimeImmutable $cutoff,
        int $days,
        ?string $activeNote,
    ): array {
        // Ids and status are read before remove()/flush() — Doctrine nulls the id afterwards.
        $perEntity = [];
        foreach ($expired as $entity) {
            $perEntity[] = [
                'entity_id' => $entity->getId(),
                'action' => 'delete',
                'old_values' => ['status' => $this->statusOf($entity), 'retention_type' => $type],
            ];
        }

        $files = [];
        foreach ($expired as $entity) {
            if ($entity instanceof Document && $entity->getFilePath() !== null) {
                $files[] = $entity->getFilePath();
            }
        }

        // S29: rows and trail in one transaction — no deletion without its audit row.
        $deleted = count($expired);
        $this->entityManager->beginTransaction();
        try {
            foreach ($expired as $entity) {
                $this->entityManager->remove($entity);
            }
            $this->auditLogger->beginCallerLoggedDeletes(); // the logBulk batch below is the trail
            try {
                $this->entityManager->flush();
            } finally {
                $this->auditLogger->endCallerLoggedDeletes();
            }
            $this->auditLogger->withTenant($tenant, fn () => $this->auditLogger->logBulk(
                eventType: 'retention.enforced',
                entityType: self::REGISTRY[$type][0],
                batchData: [
                    'tenant' => $tenant->getId(),
                    'entity_type' => $type,
                    'deleted' => $deleted,
                    'retention_days' => $days,
                    'cutoff' => $cutoff->format('Y-m-d'),
                    'end_states' => self::END_STATES[$type] ?? [],
                    'actor' => 'system:enforce-retention',
                ],
                perEntityData: $perEntity,
                description: sprintf('Retention: deleted %d %s record(s) older than %d days (GDPR Art. 5(1)(e))', $deleted, $type, $days),
                strict: true,
            ));
            $this->entityManager->commit();
        } catch (\Throwable $throwable) {
            try {
                $this->entityManager->rollback();
            } catch (\Throwable) {
                // connection already gone
            }
            $this->logger->error('Retention deletion failed', [
                'tenant' => $tenant->getId(),
                'entity_type' => $type,
                'error' => $throwable->getMessage(),
            ]);

            return $this->row($tenant, $type, count($expired), 0, 'deletion failed (FK / constraint)');
        }

        // Art. 5(1)(e): the evidence file goes with its row (only stored files under var/uploads).
        foreach ($files as $stored) {
            $file = $this->protectedUploads?->resolve($stored);
            if ($file !== null && is_file($file)) {
                @unlink($file);
            }
        }

        return $this->row($tenant, $type, $deleted, $deleted, $activeNote);
    }

    /**
     * @param class-string $class
     * @return list<Asset|Risk|Incident|Document|ProcessingActivity|AuditFinding|WorkflowInstance>
     */
    private function findExpired(string $class, string $dateField, Tenant $tenant, DateTimeImmutable $cutoff): array
    {
        return $this->entityManager->createQueryBuilder()
            ->select('e')
            ->from($class, 'e')
            ->where(sprintf('e.%s < :cutoff', $dateField))
            ->andWhere('e.tenant = :tenant')
            ->setParameter('cutoff', $cutoff)
            ->setParameter('tenant', $tenant)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array{tenant: int|null, entity_type: string, expired: int, deleted: int, note: ?string}
     */
    private function row(Tenant $tenant, string $type, int $expired, int $deleted, ?string $note): array
    {
        return [
            'tenant' => $tenant->getId(),
            'entity_type' => $type,
            'expired' => $expired,
            'deleted' => $deleted,
            'note' => $note,
        ];
    }
}
