<?php

declare(strict_types=1);

namespace App\Service;

use DateTimeImmutable;
use DateTimeInterface;
use Deprecated;
use DateTime;
use App\Entity\DataBreach;
use App\Entity\Incident;
use App\Entity\ProcessingActivity;
use App\Entity\Tenant;
use App\Entity\User;
use App\Exception\Tenant\TenantOrphanException;
use App\Exception\Workflow\InvalidStatusTransitionException;
use App\Lifecycle\LifecycleTransitionInterface;
use App\Repository\DataBreachRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Service for managing Data Breaches per GDPR Art. 33/34
 *
 * CRITICAL: Handles 72-hour notification deadline tracking!
 */
final class DataBreachService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly DataBreachRepository $dataBreachRepository,
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
        private readonly LoggerInterface $logger,
        private readonly LifecycleTransitionInterface $lifecycleService,
        private readonly ?\App\Service\Responsibility\ResponsibilityResolver $responsibility = null,
    ) {
    }

    /**
     * Prepare a new DataBreach entity with tenant and reference number already set
     * Used for form binding (validation requires these fields)
     */
    public function prepareNewBreach(): DataBreach
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            throw new TenantOrphanException(null, 'No tenant context available');
        }

        $referenceNumber = $this->dataBreachRepository->getNextReferenceNumber($tenant);

        $dataBreach = new DataBreach();
        $dataBreach->setTenant($tenant);
        $dataBreach->setReferenceNumber($referenceNumber);
        $dataBreach->setStatus('draft'); // @phpstan-ignore lifecycle.directSetStatus (initial state on pre-persist entity; 'draft' is the data_breach_lifecycle initial_marking)
        // Defaults to false - user decides based on risk assessment
        $dataBreach->setRequiresAuthorityNotification(false);
        $dataBreach->setRequiresSubjectNotification(false);

        return $dataBreach;
    }

    /**
     * The first capture of a breach must not fail on two people nobody thought of while the 72 hours run (#1651):
     * the one data protection officer of the organisation (when there is exactly one) and the person who registers
     * the breach as assessor are entered beforehand; both stay changeable.
     */
    public function prefillResponsible(DataBreach $breach, ?User $actor): void
    {
        $tenant = $breach->getTenant();
        if ($this->responsibility instanceof \App\Service\Responsibility\ResponsibilityResolver && $tenant instanceof Tenant
            && $breach->getDataProtectionOfficer() === null && $breach->getDataProtectionOfficerPerson() === null) {
            $dpos = $this->responsibility->usersHolding($tenant, 'ROLE_DPO');
            if (count($dpos) === 1) {
                $breach->setDataProtectionOfficer($dpos[0]);
            }
        }
        if ($breach->getAssessorPerson() === null && $actor instanceof User && $actor->getLinkedPerson() !== null) {
            $breach->setAssessorPerson($actor->getLinkedPerson());
        }
    }

    /**
     * Create new data breach from incident
     * Pre-populates fields from incident for data reuse
     */
    public function createFromIncident(
        Incident $incident,
        ?User $user,
        ?ProcessingActivity $processingActivity = null
    ): DataBreach {
        // The incident's organisation first: the draft listener runs without a request.
        $tenant = $incident->getTenant() ?? $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            throw new TenantOrphanException(null, 'No tenant context available');
        }

        // Generate reference number
        $referenceNumber = $this->dataBreachRepository->getNextReferenceNumber($tenant);

        $dataBreach = new DataBreach();
        $dataBreach->setTenant($tenant);
        $dataBreach->setReferenceNumber($referenceNumber);
        $dataBreach->setIncident($incident);
        $dataBreach->setCreatedBy($user);

        $this->prefillFromIncident($dataBreach, $incident);

        // Link processing activity if provided
        if ($processingActivity instanceof ProcessingActivity) {
            $dataBreach->setProcessingActivity($processingActivity);
        }

        $dataBreach->setRequiresSubjectNotification(false);
        $dataBreach->setStatus('draft'); // @phpstan-ignore lifecycle.directSetStatus (initial state on pre-persist entity; 'draft' is the data_breach_lifecycle initial_marking)

        $this->entityManager->persist($dataBreach);
        $this->entityManager->flush();

        $this->auditLogger->logCustom(
            'data_breach.created',
            DataBreach::class,
            $dataBreach->getId(),
            null,
            [
                'reference_number' => $referenceNumber,
                'incident_id' => $incident->getId(),
                'created_by' => $user?->getEmail(),
            ]
        );

        $this->logger->info('Data breach created from incident', [
            'breach_id' => $dataBreach->getId(),
            'reference_number' => $referenceNumber,
            'incident_id' => $incident->getId(),
        ]);

        return $dataBreach;
    }

    /**
     * Takes over what the incident already records, so the DPO does not type
     * it again (GDPR Art. 33 (3)): what happened, when it was detected, how
     * many people are affected, root cause, measures taken, lessons learned.
     * Only empty breach fields are filled (detection time and the notification
     * default only on a new breach); the one path behind "create from
     * incident": the service, the prefilled /new form and the automatic draft.
     */
    public function prefillFromIncident(DataBreach $breach, Incident $incident): void
    {
        $breach->setIncident($incident);
        if (($breach->getTitle() ?? '') === '' && $incident->getTitle() !== null) {
            $breach->setTitle(sprintf('Data Breach: %s', $incident->getTitle()));
        }
        if ($breach->getSeverity() === null) {
            $breach->setSeverity($incident->getSeverity()?->value);
        }
        if ($breach->getId() === null) {
            // A new breach starts the GDPR Art. 33 clock when the controller
            // became aware: the incident's detection, not the moment the
            // breach record is typed in (the constructor's "now").
            if ($incident->getDetectedAt() !== null) {
                $breach->setDetectedAt($incident->getDetectedAt());
            }
            // Art. 33 (1): notify unless the breach is unlikely to result in a risk.
            $breach->setRequiresAuthorityNotification(true);
        }
        if ($breach->getAffectedDataSubjects() === null) {
            $breach->setAffectedDataSubjects($incident->getAffectedUsersCount());
        }
        $filled = static fn (?string $text): bool => $text !== null && trim($text) !== '';
        if (!$filled($breach->getBreachNature()) && $filled($incident->getDescription())) {
            $breach->setBreachNature($incident->getDescription());
        }
        if (!$filled($breach->getRootCause()) && $filled($incident->getRootCause())) {
            $breach->setRootCause($incident->getRootCause());
        }
        $measures = implode("\n\n", array_filter(
            [$incident->getContainmentActions(), $incident->getCorrectiveActions()],
            $filled,
        ));
        if (!$filled($breach->getMeasuresTaken()) && $measures !== '') {
            $breach->setMeasuresTaken($measures);
        }
        if (!$filled($breach->getLessonsLearned()) && $filled($incident->getLessonsLearned())) {
            $breach->setLessonsLearned($incident->getLessonsLearned());
        }
    }

    /**
     * Create standalone data breach (without linking to a security incident)
     * Used when the breach is not caused by/related to a security incident
     * (e.g., accidental email to wrong recipient, paper documents lost)
     */
    public function createStandalone(
        User $user,
        DateTimeInterface $detectedAt,
        ?ProcessingActivity $processingActivity = null
    ): DataBreach {
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            throw new TenantOrphanException(null, 'No tenant context available');
        }

        // Generate reference number
        $referenceNumber = $this->dataBreachRepository->getNextReferenceNumber($tenant);

        $dataBreach = new DataBreach();
        $dataBreach->setTenant($tenant);
        $dataBreach->setReferenceNumber($referenceNumber);
        $dataBreach->setDetectedAt($detectedAt);
        $dataBreach->setCreatedBy($user);

        // Link processing activity if provided
        if ($processingActivity instanceof ProcessingActivity) {
            $dataBreach->setProcessingActivity($processingActivity);
        }

        // Set defaults per Art. 33(1)
        $dataBreach->setRequiresAuthorityNotification(true);
        $dataBreach->setRequiresSubjectNotification(false);
        $dataBreach->setStatus('draft'); // @phpstan-ignore lifecycle.directSetStatus (initial state on pre-persist clone; 'draft' is the data_breach_lifecycle initial_marking)

        return $dataBreach;
    }

    #[Deprecated(message: 'Use createStandalone() or createFromIncident() instead')]
    public function create(Incident $incident, User $user): DataBreach
    {
        return $this->createFromIncident($incident, $user);
    }

    /**
     * Save (create or update) data breach
     */
    public function update(DataBreach $dataBreach, User $user): DataBreach
    {
        $isNew = $dataBreach->getId() === null;
        $dataBreach->setUpdatedBy($user);

        // Persist if new entity
        if ($isNew) {
            $this->entityManager->persist($dataBreach);
        }

        $this->entityManager->flush();

        $action = $isNew ? 'data_breach.created' : 'data_breach.updated';
        $this->auditLogger->logCustom(
            $action,
            DataBreach::class,
            $dataBreach->getId(),
            null,
            [
                'reference_number' => $dataBreach->getReferenceNumber(),
                'updated_by' => $user->getEmail(),
            ]
        );

        if ($isNew) {
            $this->logger->info('Data breach created (standalone)', [
                'breach_id' => $dataBreach->getId(),
                'reference_number' => $dataBreach->getReferenceNumber(),
            ]);
        }

        return $dataBreach;
    }

    /**
     * What the audit trail keeps of a deleted breach — the one snapshot the
     * single delete and the bulk delete (BulkDeleteService) both record. The
     * reference number is the key of the Art. 33(5) breach register.
     *
     * @return array<string, mixed>
     */
    public function deletionAuditValues(DataBreach $dataBreach): array
    {
        return [
            'reference_number' => $dataBreach->getReferenceNumber(),
            'title' => $dataBreach->getTitle(),
        ];
    }

    /**
     * Delete data breach
     *
     * @param bool $flush false: only schedule the removal — the caller flushes and
     *                   audits (BulkDeleteService, one transaction for the batch)
     */
    public function delete(DataBreach $dataBreach, bool $flush = true): void
    {
        if (!$flush) {
            // Bulk path (BulkDeleteService): only schedule the removal. The caller
            // owns the one flush + commit of the batch and writes the per-entity
            // audit row (with deletionAuditValues()) inside its transaction; an
            // AuditLogger call here would flush the whole unit of work mid-batch.
            $this->entityManager->remove($dataBreach);

            return;
        }

        $referenceNumber = $dataBreach->getReferenceNumber();

        $this->auditLogger->logCustom(
            'data_breach.deleted',
            DataBreach::class,
            $dataBreach->getId(),
            null,
            $this->deletionAuditValues($dataBreach)
        );

        $this->auditLogger->withDeletesLoggedByCaller(function () use ($dataBreach): void {
            $this->entityManager->remove($dataBreach);
            $this->entityManager->flush();
        });

        $this->logger->info('Data breach deleted', [
            'reference_number' => $referenceNumber,
        ]);
    }

    // =========================================================================
    // WORKFLOW METHODS - Art. 33/34 GDPR
    // =========================================================================

    /**
     * Submit data breach for assessment
     * Validates completeness before submission
     */
    public function submitForAssessment(DataBreach $dataBreach, User $user): DataBreach
    {
        if ($dataBreach->getStatus() !== 'draft') {
            throw new \App\Exception\BusinessRule\BusinessRuleException('Only draft data breaches can be submitted for assessment', 'draft_required');
        }

        if (!$dataBreach->isComplete()) {
            throw new \App\Exception\BusinessRule\BusinessRuleException(sprintf(
                'Data breach must be complete before assessment (currently %d%% complete)',
                $dataBreach->getCompletenessPercentage()
            ), 'incomplete');
        }

        $dataBreach->setAssessor($user);
        $this->entityManager->flush();

        // X.6: assess transition (draft → under_assessment) via data_breach_lifecycle.
        // data_breach_lifecycle already had this transition; migrated from direct setStatus().
        $this->lifecycleService->transition(
            $dataBreach,
            'data_breach_lifecycle',
            'assess',
            $user,
            'Submitted for assessment per GDPR Art. 33',
        );

        $this->auditLogger->logCustom(
            'data_breach.submitted_for_assessment',
            DataBreach::class,
            $dataBreach->getId(),
            null,
            [
                'reference_number' => $dataBreach->getReferenceNumber(),
                'assessor' => $user->getEmail(),
            ]
        );

        $this->logger->info('Data breach submitted for assessment', [
            'breach_id' => $dataBreach->getId(),
            'reference_number' => $dataBreach->getReferenceNumber(),
            'assessor_email' => $user->getEmail(),
        ]);

        return $dataBreach;
    }

    /**
     * Notify supervisory authority (Art. 33 GDPR)
     * CRITICAL: Must be done within 72 hours of detection!
     */
    public function notifySupervisoryAuthority(
        DataBreach $dataBreach,
        string $authorityName,
        string $notificationMethod,
        ?string $authorityReference = null,
        array $documents = []
    ): DataBreach {
        if (!$dataBreach->getRequiresAuthorityNotification()) {
            throw new \App\Exception\BusinessRule\BusinessRuleException('This data breach does not require supervisory authority notification', 'notification_not_required');
        }

        if ($dataBreach->getSupervisoryAuthorityNotifiedAt() instanceof DateTimeInterface) {
            throw new \App\Exception\BusinessRule\BusinessRuleException('Supervisory authority has already been notified', 'already_notified');
        }

        $notifiedAt = new DateTimeImmutable();

        // Capture overdue state BEFORE setting the notification timestamp, because
        // isAuthorityNotificationOverdue() / getHoursUntilAuthorityDeadline() short-circuit
        // to null/false once supervisoryAuthorityNotifiedAt is set ("Already notified").
        $wasOverdue = $dataBreach->isAuthorityNotificationOverdue();
        $hoursUntilDeadline = $dataBreach->getHoursUntilAuthorityDeadline();

        $dataBreach->setSupervisoryAuthorityNotifiedAt($notifiedAt);
        $dataBreach->setSupervisoryAuthorityName($authorityName);
        $dataBreach->setNotificationMethod($notificationMethod);
        $dataBreach->setSupervisoryAuthorityReference($authorityReference);
        $dataBreach->setNotificationDocuments($documents);

        // Check if notification is overdue (>72h) using the pre-captured value
        if ($wasOverdue) {
            $hoursLate = abs($hoursUntilDeadline);
            $logContext = [
                'breach_id' => $dataBreach->getId(),
                'reference_number' => $dataBreach->getReferenceNumber(),
                'hours_late' => $hoursLate,
                'notified_at' => $notifiedAt->format('Y-m-d H:i:s'),
            ];

            // Add detected_at if incident is linked (standalone breaches may not have incidents)
            $incident = $dataBreach->getIncident();
            if ($incident !== null && $incident->getDetectedAt() !== null) {
                $logContext['detected_at'] = $incident->getDetectedAt()->format('Y-m-d H:i:s');
            }

            $this->logger->warning('Supervisory authority notification is OVERDUE', $logContext);
        }

        // X.6: notify_authority transition (under_assessment → authority_notified) via data_breach_lifecycle.
        // reason_required=true on this transition; authority name is the GDPR Art.33 reason.
        $this->lifecycleService->transition(
            $dataBreach,
            'data_breach_lifecycle',
            'notify_authority',
            null,
            sprintf('Supervisory authority "%s" notified per GDPR Art. 33', $authorityName),
        );

        $this->auditLogger->logCustom(
            'data_breach.authority_notified',
            DataBreach::class,
            $dataBreach->getId(),
            null,
            [
                'reference_number' => $dataBreach->getReferenceNumber(),
                'authority_name' => $authorityName,
                'notification_method' => $notificationMethod,
                'notified_at' => $notifiedAt->format('Y-m-d H:i:s'),
                'hours_until_deadline' => $hoursUntilDeadline,
                'overdue' => $wasOverdue,
            ]
        );

        $this->logger->info('Supervisory authority notified of data breach', [
            'breach_id' => $dataBreach->getId(),
            'reference_number' => $dataBreach->getReferenceNumber(),
            'authority_name' => $authorityName,
            'hours_until_deadline' => $hoursUntilDeadline,
        ]);

        return $dataBreach;
    }

    /**
     * Record delayed notification reason (Art. 33(1) GDPR)
     * Required when notification exceeds 72-hour deadline
     */
    public function recordNotificationDelay(DataBreach $dataBreach, string $delayReason): DataBreach
    {
        if (!$dataBreach->isAuthorityNotificationOverdue()) {
            throw new \App\Exception\BusinessRule\BusinessRuleException('Notification is not overdue - delay reason not needed', 'not_overdue');
        }

        $dataBreach->setNotificationDelayReason($delayReason);
        $this->entityManager->flush();

        $this->auditLogger->logCustom(
            'data_breach.notification_delay_recorded',
            DataBreach::class,
            $dataBreach->getId(),
            null,
            [
                'reference_number' => $dataBreach->getReferenceNumber(),
                'delay_reason' => $delayReason,
                'hours_late' => abs($dataBreach->getHoursUntilAuthorityDeadline()),
            ]
        );

        return $dataBreach;
    }

    /**
     * Notify data subjects (Art. 34 GDPR)
     */
    public function notifyDataSubjects(
        DataBreach $dataBreach,
        string $notificationMethod,
        int $subjectsNotified,
        array $documents = []
    ): DataBreach {
        if (!$dataBreach->getRequiresSubjectNotification()) {
            throw new \App\Exception\BusinessRule\BusinessRuleException('This data breach does not require data subject notification', 'notification_not_required');
        }

        if ($dataBreach->getDataSubjectsNotifiedAt() instanceof DateTimeInterface) {
            throw new \App\Exception\BusinessRule\BusinessRuleException('Data subjects have already been notified', 'already_notified');
        }

        $notifiedAt = new DateTimeImmutable();
        $dataBreach->setDataSubjectsNotifiedAt($notifiedAt);
        $dataBreach->setSubjectNotificationMethod($notificationMethod);
        $dataBreach->setSubjectsNotified($subjectsNotified);
        $dataBreach->setSubjectNotificationDocuments($documents);
        // X.6: notify_subjects transition (authority_notified → subjects_notified) via data_breach_lifecycle.
        // lifecycleService->transition() calls flush internally; entity mutations above are included.
        $this->lifecycleService->transition(
            $dataBreach,
            'data_breach_lifecycle',
            'notify_subjects',
            null,
            sprintf('%d data subjects notified per GDPR Art. 34', $subjectsNotified),
        );

        $this->auditLogger->logCustom(
            'data_breach.subjects_notified',
            DataBreach::class,
            $dataBreach->getId(),
            null,
            [
                'reference_number' => $dataBreach->getReferenceNumber(),
                'notification_method' => $notificationMethod,
                'subjects_notified' => $subjectsNotified,
                'notified_at' => $notifiedAt->format('Y-m-d H:i:s'),
            ]
        );

        $this->logger->info('Data subjects notified of data breach', [
            'breach_id' => $dataBreach->getId(),
            'reference_number' => $dataBreach->getReferenceNumber(),
            'subjects_notified' => $subjectsNotified,
        ]);

        return $dataBreach;
    }

    /**
     * Record exemption from data subject notification (Art. 34(3) GDPR)
     */
    public function recordSubjectNotificationExemption(
        DataBreach $dataBreach,
        string $exemptionReason
    ): DataBreach {
        $dataBreach->setRequiresSubjectNotification(false);
        $dataBreach->setNoSubjectNotificationReason($exemptionReason);

        $this->entityManager->flush();

        $this->auditLogger->logCustom(
            'data_breach.subject_notification_exemption',
            DataBreach::class,
            $dataBreach->getId(),
            null,
            [
                'reference_number' => $dataBreach->getReferenceNumber(),
                'exemption_reason' => $exemptionReason,
            ]
        );

        return $dataBreach;
    }

    /**
     * Close data breach investigation
     */
    public function close(DataBreach $dataBreach, User $user): DataBreach
    {
        if (!in_array($dataBreach->getStatus(), ['authority_notified', 'subjects_notified'])) {
            throw new InvalidStatusTransitionException(
                (string) $dataBreach->getStatus(),
                'closed',
                DataBreach::class,
                'Data breach must be in authority_notified or subjects_notified status to close',
            );
        }

        // Validate required notifications are complete
        if ($dataBreach->getRequiresAuthorityNotification() && !$dataBreach->getSupervisoryAuthorityNotifiedAt()) {
            throw new \App\Exception\BusinessRule\BusinessRuleException('Supervisory authority notification required before closing', 'authority_notification_required');
        }

        if ($dataBreach->getRequiresSubjectNotification() && !$dataBreach->getDataSubjectsNotifiedAt()) {
            throw new \App\Exception\BusinessRule\BusinessRuleException('Data subject notification required before closing', 'subject_notification_required');
        }

        $dataBreach->setUpdatedBy($user);

        // X.6: close transition ([authority_notified|subjects_notified] → closed) via data_breach_lifecycle.
        $this->lifecycleService->transition(
            $dataBreach,
            'data_breach_lifecycle',
            'close',
            $user,
            'Data breach investigation closed',
        );

        $this->auditLogger->logCustom(
            'data_breach.closed',
            DataBreach::class,
            $dataBreach->getId(),
            null,
            [
                'reference_number' => $dataBreach->getReferenceNumber(),
                'closed_by' => $user->getEmail(),
            ]
        );

        $this->logger->info('Data breach closed', [
            'breach_id' => $dataBreach->getId(),
            'reference_number' => $dataBreach->getReferenceNumber(),
        ]);

        return $dataBreach;
    }

    /**
     * Reopen closed data breach
     */
    public function reopen(DataBreach $dataBreach, User $user, string $reopenReason): DataBreach
    {
        if ($dataBreach->getStatus() !== 'closed') {
            throw new \App\Exception\BusinessRule\BusinessRuleException('Only closed data breaches can be reopened', 'closed_required');
        }

        $dataBreach->setUpdatedBy($user);

        // Route via LifecycleService so ROLE_DPO guard from data_breach_lifecycle metadata
        // is enforced and the transition is audit-logged as a lifecycle event (audit H-6).
        $this->lifecycleService->transition(
            $dataBreach,
            'data_breach_lifecycle',
            'reopen',
            $user,
            $reopenReason,
        );

        $this->auditLogger->logCustom(
            'data_breach.reopened',
            DataBreach::class,
            $dataBreach->getId(),
            null,
            [
                'reference_number' => $dataBreach->getReferenceNumber(),
                'reopened_by' => $user->getEmail(),
                'reopen_reason' => $reopenReason,
            ]
        );

        return $dataBreach;
    }

    // =========================================================================
    // QUERY METHODS
    // =========================================================================

    public function findAll(): array
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            return [];
        }

        return $this->dataBreachRepository->findByTenant($tenant);
    }

    public function findById(int $id): ?DataBreach
    {
        $dataBreach = $this->dataBreachRepository->find($id);
        if ($dataBreach === null) {
            return null;
        }

        $tenant = $this->tenantContext->getCurrentTenant();
        if ($tenant instanceof Tenant && $dataBreach->getTenant() !== $tenant) {
            return null;
        }

        return $dataBreach;
    }

    public function findByStatus(string $status): array
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            return [];
        }

        return $this->dataBreachRepository->findByStatus($tenant, $status);
    }

    public function findByRiskLevel(string $riskLevel): array
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            return [];
        }

        return $this->dataBreachRepository->findByRiskLevel($tenant, $riskLevel);
    }

    public function findHighRisk(): array
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            return [];
        }

        return $this->dataBreachRepository->findHighRisk($tenant);
    }

    /**
     * CRITICAL: Find data breaches requiring supervisory authority notification
     */
    public function findRequiringAuthorityNotification(): array
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            return [];
        }

        return $this->dataBreachRepository->findRequiringAuthorityNotification($tenant);
    }

    /**
     * CRITICAL: Find overdue notifications (>72h since detection)
     */
    public function findAuthorityNotificationOverdue(): array
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            return [];
        }

        return $this->dataBreachRepository->findAuthorityNotificationOverdue($tenant);
    }

    public function findRequiringSubjectNotification(): array
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            return [];
        }

        return $this->dataBreachRepository->findRequiringSubjectNotification($tenant);
    }

    public function findWithSpecialCategories(): array
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            return [];
        }

        return $this->dataBreachRepository->findWithSpecialCategories($tenant);
    }

    public function findIncomplete(): array
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            return [];
        }

        return $this->dataBreachRepository->findIncomplete($tenant);
    }

    public function findByProcessingActivity(ProcessingActivity $processingActivity): array
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            return [];
        }

        return $this->dataBreachRepository->findByProcessingActivity($tenant, $processingActivity->getId());
    }

    public function findRecent(int $days = 30): array
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            return [];
        }

        return $this->dataBreachRepository->findRecent($tenant, $days);
    }

    // =========================================================================
    // STATISTICS & REPORTING
    // =========================================================================

    /**
     * Get dashboard statistics
     */
    public function getDashboardStatistics(): array
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            return $this->getEmptyStatistics();
        }

        return $this->dataBreachRepository->getDashboardStatistics($tenant);
    }

    /**
     * Calculate GDPR Art. 33/34 compliance score
     */
    public function calculateComplianceScore(): array
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            return [
                'overall_score' => 0,
                'notification_compliance' => 0,
                'timeliness_score' => 0,
                'completeness_score' => 0,
                'overdue_notifications' => 0,
                'total_affected_subjects' => 0,
            ];
        }

        $statistics = $this->dataBreachRepository->getDashboardStatistics($tenant);
        $allBreaches = $this->dataBreachRepository->findByTenant($tenant);
        $overdueCount = count($this->dataBreachRepository->findAuthorityNotificationOverdue($tenant));

        $total = count($allBreaches);
        if ($total === 0) {
            return [
                'overall_score' => 100,
                'notification_compliance' => 100,
                'timeliness_score' => 100,
                'completeness_score' => 100,
                'overdue_notifications' => 0,
                'total_affected_subjects' => 0,
            ];
        }

        // 1. Notification Compliance (40% weight)
        // All required notifications must be completed
        $notificationCompliance = 0;
        if ($statistics['requires_authority_notification'] > 0) {
            $notificationCompliance = ($statistics['authority_notified'] / $statistics['requires_authority_notification']) * 100;
        } else {
            $notificationCompliance = 100;
        }

        // 2. Timeliness Score (40% weight)
        // No overdue notifications (already calculated above)
        $timelinessScore = 100;
        if ($overdueCount > 0) {
            $timelinessScore = max(0, 100 - ($overdueCount / $total * 100));
        }

        // 3. Completeness Score (20% weight)
        $completenessScore = $statistics['completeness_rate'];

        // Overall score (weighted average)
        $overallScore = ($notificationCompliance * 0.4) + ($timelinessScore * 0.4) + ($completenessScore * 0.2);

        return [
            'overall_score' => (int) round($overallScore),
            'notification_compliance' => (int) round($notificationCompliance),
            'timeliness_score' => (int) round($timelinessScore),
            'completeness_score' => (int) round($completenessScore),
            'total_breaches' => $total,
            'overdue_notifications' => $overdueCount,
            'total_affected_subjects' => $this->dataBreachRepository->getTotalAffectedDataSubjects($tenant),
        ];
    }

    /**
     * Get action items for dashboard
     */
    public function getActionItems(): array
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            return [];
        }

        $items = [];

        // CRITICAL: Overdue authority notifications
        $overdueBreaches = $this->dataBreachRepository->findAuthorityNotificationOverdue($tenant);
        foreach ($overdueBreaches as $breach) {
            $items[] = [
                'priority' => 'critical',
                'type' => 'overdue_authority_notification',
                'breach_id' => $breach->getId(),
                'reference_number' => $breach->getReferenceNumber(),
                'title' => sprintf(
                    'Supervisory authority notification OVERDUE by %d hours',
                    abs($breach->getHoursUntilAuthorityDeadline())
                ),
                'hours_overdue' => abs($breach->getHoursUntilAuthorityDeadline()),
            ];
        }

        // HIGH: Pending authority notifications (within 72h)
        $pendingAuthority = $this->dataBreachRepository->findRequiringAuthorityNotification($tenant);
        foreach ($pendingAuthority as $breach) {
            if (!in_array($breach->getId(), array_map(fn (DataBreach $b): ?int => $b->getId(), $overdueBreaches), true)) {
                $hoursRemaining = $breach->getHoursUntilAuthorityDeadline();
                $items[] = [
                    'priority' => $hoursRemaining < 24 ? 'high' : 'medium',
                    'type' => 'pending_authority_notification',
                    'breach_id' => $breach->getId(),
                    'reference_number' => $breach->getReferenceNumber(),
                    'title' => sprintf(
                        'Supervisory authority notification required (%d hours remaining)',
                        $hoursRemaining
                    ),
                    'hours_remaining' => $hoursRemaining,
                ];
            }
        }

        // MEDIUM: Pending subject notifications
        $pendingSubjects = $this->dataBreachRepository->findRequiringSubjectNotification($tenant);
        foreach ($pendingSubjects as $breach) {
            $items[] = [
                'priority' => 'medium',
                'type' => 'pending_subject_notification',
                'breach_id' => $breach->getId(),
                'reference_number' => $breach->getReferenceNumber(),
                'title' => 'Data subject notification required',
            ];
        }

        // LOW: Incomplete breaches
        $incompleteBreaches = $this->dataBreachRepository->findIncomplete($tenant);
        foreach ($incompleteBreaches as $incompleteBreach) {
            $items[] = [
                'priority' => 'low',
                'type' => 'incomplete',
                'breach_id' => $incompleteBreach->getId(),
                'reference_number' => $incompleteBreach->getReferenceNumber(),
                'title' => sprintf(
                    'Incomplete data breach (%d%% complete)',
                    $incompleteBreach->getCompletenessPercentage()
                ),
                'completeness' => $incompleteBreach->getCompletenessPercentage(),
            ];
        }

        // Sort by priority: critical → high → medium → low
        $priorityOrder = ['critical' => 1, 'high' => 2, 'medium' => 3, 'low' => 4];
        usort($items, fn (array $a, array $b): int => $priorityOrder[$a['priority']] <=> $priorityOrder[$b['priority']]);

        return $items;
    }

    private function getEmptyStatistics(): array
    {
        return [
            'total' => 0,
            'draft' => 0,
            'under_assessment' => 0,
            'closed' => 0,
            'low_risk' => 0,
            'medium_risk' => 0,
            'high_risk' => 0,
            'critical_risk' => 0,
            'requires_authority_notification' => 0,
            'authority_notified' => 0,
            'requires_subject_notification' => 0,
            'subjects_notified' => 0,
            'special_categories_affected' => 0,
            'completeness_rate' => 0,
        ];
    }
}
