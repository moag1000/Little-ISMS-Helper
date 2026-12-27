<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\AuditLog;
use App\Lifecycle\DeletionPolicy;
use App\Service\AuditLogger;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityNotFoundException;
use App\Service\Audit\AuditLabelledInterface;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\UnitOfWork;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Audit Log Subscriber
 *
 * Doctrine Event Listener that automatically logs all entity lifecycle changes for compliance and forensic analysis.
 * Implements OWASP A9: Security Logging and Monitoring Failures prevention.
 *
 * Monitored Events:
 * - postPersist: Entity creation - logs new entity with all field values
 * - preUpdate: Before entity update - captures old values for change tracking
 * - postUpdate: After entity update - logs changes with old/new value comparison
 * - postRemove: Entity deletion - logs final state before removal
 *
 * Security Features:
 * - Infinite loop prevention: Skips AuditLog entities
 * - Selective auditing: Only logs configured entity types
 * - Change set tracking: Captures field-level changes
 * - Temporal storage: Uses the pendingUpdates WeakMap for pre/post update coordination
 *
 * Audited Entities:
 * - Core ISMS: Asset, Risk, Control, Incident
 * - Governance: ISMSContext, ISMSObjective, ManagementReview
 * - Compliance: ComplianceFramework, ComplianceRequirement, ComplianceMapping
 * - Operations: Training, BusinessProcess, InternalAudit, AuditChecklist
 *
 * ISO 27001 Compliance:
 * - A.12.4.1: Event logging - Complete audit trail
 * - A.12.4.3: Administrator and operator logs
 * - A.16.1.7: Collection of evidence
 *
 * Workflow (Update):
 * 1. preUpdate: Captures old values and stores in pendingUpdates
 * 2. Entity is persisted to database
 * 3. postUpdate: Retrieves stored values and creates audit log entry
 * 4. Cleanup: Removes temporary data from pendingUpdates
 */
#[AsDoctrineListener(event: Events::postPersist)]
#[AsDoctrineListener(event: Events::preUpdate)]
#[AsDoctrineListener(event: Events::postUpdate)]
#[AsDoctrineListener(event: Events::preRemove)]
#[AsDoctrineListener(event: Events::postRemove)]
#[AsDoctrineListener(event: Events::postFlush)]
final class AuditLogSubscriber implements ResetInterface
{
    /**
     * Old/new values captured in preUpdate, keyed by the entity object itself: a WeakMap
     * drops an entry with its entity, so a flush that fails between pre- and postUpdate
     * cannot hand its values to a later object (object ids and hashes are reused).
     *
     * @var \WeakMap<object, array{entityType: string, entityId: mixed, oldValues: array<string, mixed>, newValues: array<string, mixed>}>
     */
    private \WeakMap $pendingUpdates;

    /** @var \WeakMap<object, int|null> ids of the records being deleted: Doctrine clears a generated id before postRemove */
    private \WeakMap $removedIds;

    /**
     * Entries of the flush, written after it (S50): a write inside the running commit re-enters the UnitOfWork
     * (every entry flushes), and when a listener creates many audited rows at once (acknowledgement campaign of a
     * policy for every person) each nested flush commits the rest again: 200 people took 3 s, 800 took 50 s and
     * ended in a server error. After the flush the unit of work is empty, an entry costs one small write.
     *
     * @var list<callable(): mixed>
     */
    private array $deferredWrites = [];

    private bool $draining = false;

    /**
     * Tenant-owned classes whose rows are operational, not records: reminders
     * sent, deliveries, caches, personal settings, sessions. They are deleted by
     * routine cleanups in bulk and would only flood the trail.
     */
    private const array TRANSIENT_ON_DELETE = [
        'AlvaHintDismissal', 'AlvaHintRenderCount', 'DashboardLayout', 'PushSubscription', 'ObligationNotice',
        'NotificationDelivery', 'SlaDeadlineMonitor', 'KpiSnapshot', 'PortfolioSnapshot', 'ReuseTrendSnapshot',
        'ImportSession', 'BulkImportBatch', 'WizardSession', 'WizardRun', 'Suggestion', 'ApiToken', 'UserSession',
    ];

    /**
     * Fields that change on every use and say nothing about a decision: they alone leave no entry (a login or a
     * token call would write a row each time; the login and token events are logged where they happen).
     */
    private const array NOISE_FIELDS = [
        'User' => ['lastLoginAt', 'lastSeenNotifications'],
        'ApiToken' => ['lastUsedAt'],
    ];

    /** Fields whose text is the personal data a delete removes (Art. 17): the row is logged without them. */
    private const array NOT_LOGGED_ON_DELETE = [
        'Comment' => ['body'],
    ];

    public function __construct(
        private readonly AuditLogger $auditLogger
    ) {
        $this->pendingUpdates = new \WeakMap();
        $this->removedIds = new \WeakMap();
    }

    /**
     * Log entity creation
     */
    public function postPersist(PostPersistEventArgs $postPersistEventArgs): void
    {
        $entity = $postPersistEventArgs->getObject();

        // Don't log AuditLog entities themselves to prevent infinite loops
        if ($entity instanceof AuditLog) {
            return;
        }

        // Check if entity should be audited
        if (!$this->shouldAudit($entity)) {
            return;
        }

        $entityType = $this->auditLogger->getEntityTypeName($entity);
        $entityId = $this->getEntityId($entity);
        $values = $this->auditLogger->extractEntityValues($entity);

        $this->deferredWrites[] = fn () => $this->auditLogger->aboutRecord($entity, fn () => $this->auditLogger->logCreate(
            $entityType,
            $entityId,
            $values,
            $this->describe('created', $entity, $entityType)
        ));
    }

    /**
     * Capture old values before update
     */
    public function preUpdate(PreUpdateEventArgs $preUpdateEventArgs): void
    {
        $entity = $preUpdateEventArgs->getObject();

        // Don't log AuditLog entities themselves
        if ($entity instanceof AuditLog) {
            return;
        }

        // Check if entity should be audited
        if (!$this->shouldAudit($entity)) {
            return;
        }

        $entityId = $this->getEntityId($entity);

        // Store old and new values
        $oldValues = [];
        $newValues = [];

        $noise = self::NOISE_FIELDS[$this->auditLogger->getEntityTypeName($entity)] ?? [];
        foreach ($preUpdateEventArgs->getEntityChangeSet() as $field => $changes) {
            if (in_array($field, $noise, true)) {
                continue;
            }
            $oldValues[$field] = $changes[0];
            $newValues[$field] = $changes[1];
        }

        $this->pendingUpdates[$entity] = [
            'entityType' => $this->auditLogger->getEntityTypeName($entity),
            'entityId' => $entityId,
            'oldValues' => $oldValues,
            'newValues' => $newValues
        ];
    }

    /**
     * Log entity update after it's been saved
     */
    public function postUpdate(PostUpdateEventArgs $postUpdateEventArgs): void
    {
        $entity = $postUpdateEventArgs->getObject();

        // Don't log AuditLog entities themselves
        if ($entity instanceof AuditLog) {
            return;
        }

        // Check if we have pending update data
        if (!isset($this->pendingUpdates[$entity])) {
            return;
        }

        $updateData = $this->pendingUpdates[$entity];

        $this->deferredWrites[] = fn () => $this->auditLogger->aboutRecord($entity, fn () => $this->auditLogger->logUpdate(
            $updateData['entityType'],
            $updateData['entityId'],
            $updateData['oldValues'],
            $updateData['newValues'],
            $this->describe('updated', $entity, $updateData['entityType'])
        ));

        // Clean up
        unset($this->pendingUpdates[$entity]);
    }

    /** Remembers the id: after the DELETE Doctrine has already set it to null, and the trail would not say which record went. */
    public function preRemove(PreRemoveEventArgs $preRemoveEventArgs): void
    {
        $entity = $preRemoveEventArgs->getObject();
        if (!$entity instanceof AuditLog) {
            $this->removedIds[$entity] = $this->getEntityId($entity);
        }
    }

    /**
     * Log entity deletion
     */
    public function postRemove(PostRemoveEventArgs $postRemoveEventArgs): void
    {
        $entity = $postRemoveEventArgs->getObject();

        // Don't log AuditLog entities themselves
        if ($entity instanceof AuditLog) {
            return;
        }

        // S29: every delete of an organisation's record leaves a trail (ISO 27001
        // 7.5.3), not only the classes audited on create/update.
        $audited = $this->shouldAudit($entity);
        if (!$audited && !$this->isAuditedOnDelete($entity, $postRemoveEventArgs)) {
            return;
        }

        if ($audited && $this->auditLogger->areDeletesLoggedByCaller()) {
            return; // the caller's logBulk batch is the trail, not one more row per record
        }

        $entityType = $this->auditLogger->getEntityTypeName($entity);
        $entityId = $this->removedIds[$entity] ?? $this->getEntityId($entity);
        unset($this->removedIds[$entity]);
        $values = array_diff_key(
            $this->auditLogger->extractEntityValues($entity),
            array_flip(self::NOT_LOGGED_ON_DELETE[$entityType] ?? []),
        );
        if ($entityId !== null && array_key_exists('id', $values) && $values['id'] === null) {
            $values['id'] = $entityId;
        }
        $write = fn () => $this->auditLogger->aboutRecord($entity, fn () => $this->auditLogger->logDelete(
            $entityType,
            $entityId,
            $values,
            $this->describe('deleted', $entity, $entityType)
        ));

        // Written after the flush (S50; S29 first): a write inside the running commit stays pending and would
        // carry its organisation into the next flush — the one that may delete that organisation.
        $this->deferredWrites[] = $write;
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        if ($this->draining || $this->deferredWrites === []) {
            return;
        }
        $this->draining = true;
        try {
            $this->auditLogger->batched(function () use ($args): void {
                while (($write = array_shift($this->deferredWrites)) !== null) {
                    if ($args->getObjectManager()->isOpen()) {
                        $write();
                    }
                }
            });
        } finally {
            $this->draining = false;
            $this->deferredWrites = [];
        }
    }

    public function reset(): void
    {
        $this->pendingUpdates = new \WeakMap();
        $this->deferredWrites = [];
        $this->draining = false;
    }

    private function isAuditedOnDelete(object $entity, PostRemoveEventArgs $args): bool
    {
        if ($this->auditLogger->areDeletesLoggedByCaller()) {
            return false; // the caller's logBulk batch / reasoned entry is the trail
        }
        $em = $args->getObjectManager();
        $metadata = $em->getClassMetadata($entity::class);
        if (!DeletionPolicy::isTenantOwned($metadata)
            || in_array($this->auditLogger->getEntityTypeName($entity), self::TRANSIENT_ON_DELETE, true)) {
            return false;
        }
        // The whole organisation goes (tenant deletion, logged itself): its rows
        // cannot carry a tenant that is leaving in the same flush.
        $tenant = $metadata->getFieldValue($entity, 'tenant');
        if (!is_object($tenant)) {
            return true;
        }
        $uow = $em->getUnitOfWork();
        if ($uow->getEntityState($tenant) !== UnitOfWork::STATE_MANAGED || $uow->isScheduledForDelete($tenant)) {
            return false;
        }
        try {
            $uow->initializeObject($tenant); // removed by plain SQL meanwhile → nothing to log against
        } catch (EntityNotFoundException) {
            return false;
        }

        return true;
    }

    /** Short class names of the records whose create/update/delete the Doctrine subscriber logs by itself. */
    public const array AUDITED_ENTITIES = [
        'Asset',
        'Risk',
        'Control',
        'Incident',
        'InternalAudit',
        'ManagementReview',
        'ISMSContext',
        'ISMSObjective',
        'Training',
        'BusinessProcess',
        'AuditChecklist',
        'ComplianceRequirement',
        'ComplianceFramework',
        'ComplianceMapping',
        // New entities for 100% ISO compliance
        'Supplier',
        'InterestedParty',
        'BusinessContinuityPlan',
        'BCExercise',
        'RecurringDuty',
        'ChangeRequest',
        // SSO — config changes emit ACTION_SSO_CONFIG_CHANGED via postUpdate
        'IdentityProvider',
        // ISO 27001 Cl. 7.5.3 — vulnerability tracking is a documented information asset
        'Vulnerability',
        // ISO 27001 4.1/5.3/7.2/7.4 — norm registers (Paket 9)
        'IsmsRegisterEntry',
        // S46 Folge 2: rights, approvals, settings, personal data and norm records
        'User',
        'FourEyesApprovalRequest',
        'ApiToken',
        'SsoUserApproval',
        'IdentityProviderRoleMapping',
        'IdentityProviderUserMapping',
        'LifecycleConfig',
        'RiskAppetite',
        'TenantPolicySetting',
        'TenantBranding',
        'NotificationChannel',
        'NotificationRule',
        'NotificationTemplate',
        'CorporateGovernance',
        'PlanningSettings',
        'KpiThresholdConfig',
        'SourceConversionConfig',
        'TisaxLicenseConfirmation',
        'Nis2RegistrationProfile',
        'WizardManualConfirmation',
        'AuditFreeze',
        'Consent',
        'DataBreach',
        'DataSubjectRequest',
        'TransferImpactAssessment',
        'PolicyAcknowledgement',
        'AccessReviewCampaign',
        'AccessReviewItem',
        'Document',
        'DocumentVersion',
        'DocumentSection',
        'RiskTreatmentPlan',
        'ComplianceCertificate',
        'AuthorityTemplate',
        'CrisisTeam',
        // S46 Folge 3: remaining operational and norm records
        'AppliedBaseline',
        'AssetSubType',
        'Department',
        'DoraDataFlow',
        'DoraExitPlan',
        'DoraRegisterOfInformation',
        'DoraSubcontractor',
        'SupplierDoraContract',
        'FteCalibrationConstant',
        'Patch',
        'PrototypeProtectionAssessment',
        'RiskIncidentLink',
        'SupplierQuestionnaire',
        'Tag',
        'Team',
        'ThreatIntelligence',
        'TisaxCrosswalkEntry',
        'TrainingParticipation',
        'UnavailabilityCalendar',
        'RoadmapGroup',
        'RoadmapTask',
        // S46 Folge 4: records the UI path used to log by hand (now every writer is audited, once)
        'DataProtectionImpactAssessment',
        'ProcessingActivity',
        'CorrectiveAction',
        'AuditFinding',
        'AuditProgram',
        'SupplierCriticalityLevel',
        'IncidentSlaConfig',
        'RiskApprovalConfig',
        'ManagementDecision',
        'Person',
        'ThreatLedPenetrationTest',
        'Location',
        'ActionItem',
    ];

    /**
     * Determine if an entity should be audited
     */
    private function shouldAudit(object $entity): bool
    {
        // Get the class name without namespace
        $className = $this->auditLogger->getEntityTypeName($entity);

        $auditedEntities = self::AUDITED_ENTITIES;

        return in_array($className, $auditedEntities);
    }

    /** "ComplianceMapping updated: NIS2 NIS2-21.2.d → ISO27001 A.8.9": records that can name themselves do. */
    private function describe(string $verb, object $entity, string $entityType): string
    {
        $text = sprintf('%s %s', $entityType, $verb);
        if ($entity instanceof AuditLabelledInterface) {
            try {
                $text .= ': ' . $entity->getAuditLabel();
            } catch (\Throwable) {
                // a related row already gone behind a lazy proxy: the entry still says what happened
            }
        }

        return $text;
    }

    /**
     * Get entity ID
     */
    private function getEntityId(object $entity): ?int
    {
        if (method_exists($entity, 'getId')) {
            return $entity->getId();
        }

        return null;
    }
}
