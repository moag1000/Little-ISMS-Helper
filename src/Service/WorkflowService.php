<?php

declare(strict_types=1);

namespace App\Service;

use DateMalformedStringException;
use DateTimeImmutable;
use App\Entity\Workflow;
use App\Entity\WorkflowInstance;
use App\Entity\WorkflowStep;
use App\Entity\Tenant;
use App\Entity\User;
use App\Enum\WorkflowInstanceStatus;
use App\Lifecycle\EligibleApprovers;
use App\Lifecycle\EntityTypeRegistry;
use App\Lifecycle\EventListener\FourEyesValidator;
use App\Lifecycle\Exception\FourEyesRequiredException;
use App\Lifecycle\LifecycleTransitionInterface;
use App\Repository\WorkflowRepository;
use App\Security\Authority\ExplicitRole;
use App\Security\Voter\AuditWorkVoter;
use App\Repository\WorkflowInstanceRepository;
use App\Repository\UserRepository;
use App\Service\Planning\Source\Adapter\WorkflowInstanceAdapter;
use App\Service\Responsibility\ResponsibilityResolver;
use App\Service\Workflow\WorkflowSubjectResolver;
use App\Workflow\Loader\RegulatoryWorkflowLoader;
use App\Workflow\Mirror\RegulatoryWorkflowMirror;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Workflow Management Service — public API facade.
 *
 * Manages the lifecycle of approval workflows for ISMS entities.
 * Supports multi-step approval processes with configurable approvers and SLA tracking.
 *
 * Internal status mutations have been replaced with
 * LifecycleTransitionInterface::transition() calls against the
 * `workflow_instance_lifecycle` Symfony state-machine
 * (config/workflows/workflow_instance.yaml).
 * The public method signatures are UNCHANGED — callers are unaffected.
 *
 * StartWorkflow() now consults RegulatoryWorkflowLoader first;
 * if the requested workflow name is registered in the Symfony Workflow Registry
 * (config/workflows/regulatory/*.yaml), the YAML-defined steps are used to seed
 * the WorkflowInstance. Falls back to DB-backed WorkflowRepository for tenant-custom
 * workflows not yet migrated to YAML.
 *
 * Workflow States (now driven by Symfony Workflow):
 * - pending:     Workflow created but not yet started (initial_marking)
 * - in_progress: First step reached; actively being processed
 * - approved:    All steps completed successfully
 * - rejected:    Rejected at any step by an authorised reviewer
 * - cancelled:   Manually cancelled (from pending or in_progress)
 */
class WorkflowService
{
    private readonly WorkflowSubjectResolver $subjects;

    private const WORKFLOW_NAME = 'workflow_instance_lifecycle';

    /**
     * Map: entityType → canonical YAML workflow name.
     * Used when startWorkflow() is called without an explicit $workflowName.
     */
    private const ENTITY_TYPE_TO_YAML_WORKFLOW = [
        'DataBreach' => 'gdpr_data_breach',
        'Incident' => 'incident_high_severity',
        'Risk' => 'risk_treatment',
        'DPIA' => 'dpia',
        'DataSubjectRequest' => 'dsr',
        'CorrectiveAction' => 'capa',
        'ChangeRequest' => 'change_request',
        'ManagementReview' => 'management_review',
        'Control' => 'control_verification',
        'Supplier' => 'supplier_assessment',
        'Training' => 'training_verification',
        'BusinessContinuityPlan' => 'bc_plan_activation',
        'Document' => 'document_review',
    ];

    /** Workflow entity types whose class name differs from the type. */
    private const ENTITY_TYPE_CLASS_ALIASES = [
        'DPIA' => 'DataProtectionImpactAssessment',
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly WorkflowRepository $workflowRepository,
        private readonly WorkflowInstanceRepository $workflowInstanceRepository,
        private readonly UserRepository $userRepository,
        private readonly EmailNotificationService $emailNotificationService,
        private readonly Security $security,
        private readonly LifecycleTransitionInterface $lifecycleService,
        private readonly RegulatoryWorkflowLoader $regulatoryWorkflowLoader,
        private readonly ?FourEyesValidator $fourEyesValidator = null,
        private readonly ?ResponsibilityResolver $responsibility = null,
        private readonly ?WorkflowInstanceAdapter $workflowSource = null,
        private readonly ?RegulatoryWorkflowMirror $regulatoryWorkflowMirror = null,
        private readonly ?ExplicitRole $explicitRole = null,
        private readonly ?ModuleConfigurationService $moduleConfiguration = null,
        ?WorkflowSubjectResolver $subjects = null,
    ) {
        $this->subjects = $subjects ?? new WorkflowSubjectResolver($entityManager);
    }

    /**
     * Pre-check for automatic progression (time-based cron, auto-progression
     * service): throws when approving $step automatically would close the
     * workflow through a four-eyes `approve` — i.e. $step is the last step
     * or only notification steps follow it. FourEyesValidator decides (it
     * refuses every automatic actor on a four-eyes transition, tenant
     * overrides included); this only runs that check BEFORE anything is
     * mutated, so a refused attempt writes nothing and sends no
     * notification-step e-mail. The transition itself is checked again
     * when applied (moveToNextStep(automatic: true)). Without a wired
     * validator it cannot decide and refuses the closing approval (fail
     * closed) rather than letting the attempt mutate and roll back.
     *
     * @throws FourEyesRequiredException with reason code `automatic_actor`
     */
    public function assertAutomaticApprovalAllowed(WorkflowInstance $workflowInstance, WorkflowStep $step): void
    {
        if (!$this->approvalWouldCloseWorkflow($workflowInstance, $step)) {
            return;
        }
        if (!$this->fourEyesValidator instanceof FourEyesValidator) {
            throw FourEyesRequiredException::automaticActor(self::WORKFLOW_NAME, 'approve');
        }

        $this->fourEyesValidator->assertSatisfied($workflowInstance, self::WORKFLOW_NAME, 'approve', [
            'user' => $workflowInstance->getInitiatedBy(),
            'four_eyes_automatic' => true,
        ]);
    }

    /**
     * True when approving $step completes the workflow: it is the last step,
     * or every following step is a notification step (those auto-progress).
     */
    private function approvalWouldCloseWorkflow(WorkflowInstance $workflowInstance, WorkflowStep $step): bool
    {
        $steps = array_values($workflowInstance->getWorkflow()->getSteps()->toArray());
        $index = array_search($step, $steps, true);
        if ($index === false) {
            return false;
        }

        foreach (array_slice($steps, $index + 1) as $following) {
            if ($following->getStepType() !== 'notification') {
                return false;
            }
        }

        return true;
    }

    /**
     * Start a workflow for an entity.
     *
     * Tries YAML-registered regulatory workflow first (via
     * RegulatoryWorkflowLoader), then falls back to DB-backed WorkflowRepository
     * for tenant-custom workflows not yet migrated to YAML.
     *
     * S38: the chain runs only on a record {@see WorkflowSubjectResolver::forNewChain()} resolves
     * (canonical type, existing record of the acting organisation); its organisation owns the
     * instance. Nothing else: no fallback to the caller's organisation.
     *
     * @param string $entityType The entity type (e.g., 'Incident', 'Risk')
     * @param int $entityId The entity ID
     * @param string|null $workflowName Optional specific workflow name (YAML name or DB name)
     * @param bool $autoFlush Whether to automatically flush after persisting (default: true)
     * @return WorkflowInstance|null The workflow instance or null if no workflow or no such record was found
     * @throws DateMalformedStringException
     */
    public function startWorkflow(string $entityType, int $entityId, ?string $workflowName = null, bool $autoFlush = true): ?WorkflowInstance
    {
        $subject = $this->subjects->forNewChain($entityType, $entityId);
        $tenant = $subject !== null ? $this->subjects->ownerOf($subject) : null;
        if (!$tenant instanceof Tenant) {
            return null;
        }

        // YAML-first lookup: resolve the YAML workflow name for this entity type.
        // When a regulatory YAML is registered, we prefer it over the DB row.
        $yamlWorkflowName = $workflowName ?? (self::ENTITY_TYPE_TO_YAML_WORKFLOW[$entityType] ?? null);
        $yamlSteps = $yamlWorkflowName !== null
            ? $this->regulatoryWorkflowLoader->getStepsForWorkflow($yamlWorkflowName)
            : null;

        // Find appropriate workflow — DB lookup (backwards-compat for tenant-custom workflows).
        // Even when a YAML workflow is used, we still look up the DB row so that
        // WorkflowInstance.workflow_id FK is set (required for history display).
        $workflow = $this->findDefinition($entityType, $workflowName, $tenant);
        // A regulatory chain without its database row yet (fresh install, nobody aligned the
        // definitions): write the row from the YAML instead of starting no approval at all (S17).
        if (!$workflow && $yamlSteps !== null) {
            $workflow = $this->regulatoryWorkflowMirror?->ensure($yamlWorkflowName);
        }
        // A named chain of another record type never runs on this record (S38).
        if ($workflow instanceof Workflow && $workflow->getEntityType() !== $entityType) {
            return null;
        }

        // If neither YAML steps nor a DB workflow was found, give up
        if ($yamlSteps === null && !$workflow) {
            return null;
        }

        // Check if workflow instance already exists
        // Note: findOneBy doesn't support array values, use QueryBuilder
        $queryBuilder = $this->entityManager->createQueryBuilder();
        $existingInstance = $queryBuilder->select('wi')
            ->from(WorkflowInstance::class, 'wi')
            ->where('wi.entityType = :entityType')
            ->andWhere('wi.entityId = :entityId')
            ->andWhere('wi.tenant = :tenant')
            ->andWhere($queryBuilder->expr()->in('wi.status', ':statuses'))
            ->setParameter('entityType', $entityType)
            ->setParameter('entityId', $entityId)
            ->setParameter('tenant', $tenant)
            ->setParameter('statuses', ['pending', 'in_progress'])
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        if ($existingInstance) {
            return $existingInstance;
        }

        // Create new workflow instance — status starts at 'pending' (initial_marking).
        // The setStatus() call here is the only allowed direct setter: it seeds the
        // Symfony Workflow marking-store on a brand-new (pre-persist) entity.
        // All subsequent mutations go through LifecycleTransitionInterface::transition().
        // Without a DB row (no regulatory YAML chain either) the nullable: false FK on
        // workflow_id cannot be satisfied: no approval starts.
        if (!$workflow) {
            return null;
        }

        $workflowInstance = new WorkflowInstance(); // @lifecycle-initial-state
        $workflowInstance->setWorkflow($workflow);
        $workflowInstance->setEntityType($entityType);
        $workflowInstance->setEntityId($entityId);
        // Status stays at the entity default `pending` (initial marking).
        $workflowInstance->setInitiatedBy($this->security->getUser());
        // The record's organisation owns the chain (approval inbox, My Day, overdue lists).
        $workflowInstance->setTenant($tenant);

        $this->entityManager->persist($workflowInstance);

        // Resolve steps: YAML-loader takes precedence; fall back to DB-backed workflow.
        // When YAML steps are available, we resolve the first step from YAML
        // metadata. DB workflow steps are still used for WorkflowStep entity FK references
        // when the DB row exists.
        $hasYamlSteps = $yamlSteps !== null && count($yamlSteps) > 0;
        $dbSteps = $workflow?->getSteps();
        $hasDbSteps = $dbSteps !== null && $dbSteps->count() > 0;

        if ($hasYamlSteps || $hasDbSteps) {
            // Prefer DB step entity for the currentStep FK if available (audit-trail)
            $firstStep = $hasDbSteps ? $dbSteps->first() : null;
            $firstStepDays = $hasYamlSteps
                ? (int) ($yamlSteps[0]['days_to_complete'] ?? 0)
                : (($firstStep instanceof WorkflowStep ? $firstStep->getDaysToComplete() : null) ?? 0);

            if ($firstStep instanceof WorkflowStep) {
                $workflowInstance->setCurrentStep($firstStep);
            }
            $workflowInstance->setCurrentStepIndex(0);

            // Calculate due date based on first step's SLA
            if ($firstStepDays > 0) {
                $dueDate = new DateTimeImmutable()->modify('+' . $firstStepDays . ' days');
                $workflowInstance->setDueDate($dueDate);
            }

            // Flush before transition so the entity has an ID for the SM
            $this->entityManager->flush();

            // Transition pending → in_progress via Symfony state-machine
            $this->lifecycleService->transition(
                $workflowInstance,
                self::WORKFLOW_NAME,
                'start',
                $this->security->getUser() instanceof User ? $this->security->getUser() : null,
            );

            // Handle notification step auto-progression or send assignment notification
            if ($firstStep instanceof WorkflowStep) {
                $this->handleStepAssignment($workflowInstance, $firstStep);
            }
        } elseif ($autoFlush) {
            // No steps — stay in 'pending'; flush if requested
            $this->entityManager->flush();
        }

        return $workflowInstance;
    }

    /**
     * Approve a workflow step.
     *
     * When this approval closes the workflow (final step, or only
     * notification steps left), the `approve` lifecycle transition is
     * four-eyes: the initiator must not be the sole approver. A refusal
     * throws FourEyesRequiredException and leaves the instance exactly as
     * it was (no history entry, no completed step, no step advance).
     *
     * @throws FourEyesRequiredException when the closing approval is refused
     */
    public function approveStep(WorkflowInstance $workflowInstance, User $user, ?string $comments = null): bool
    {
        if ($workflowInstance->getStatus() !== WorkflowInstanceStatus::InProgress->value) {
            return false;
        }

        $currentStep = $workflowInstance->getCurrentStep();
        if (!$currentStep instanceof WorkflowStep) {
            return false;
        }

        // Check if user is allowed to approve
        if (!$this->canUserApprove($user, $currentStep, $workflowInstance)) {
            return false;
        }

        $snapshot = $workflowInstance->captureProgress();

        try {
            // Add to approval history
            $workflowInstance->addApprovalHistoryEntry([
                'step_id' => $currentStep->getId(),
                'step_name' => $currentStep->getName(),
                'action' => 'approved',
                'approver_id' => $user->getId(),
                'approver_name' => $user->getFirstName() . ' ' . $user->getLastName(),
                'comments' => $comments,
                'timestamp' => new DateTimeImmutable()->format('Y-m-d H:i:s'),
            ]);

            // Mark step as completed
            $workflowInstance->addCompletedStep($currentStep->getId());

            // Move to next step or complete workflow
            // NOTE: on the final step, moveToNextStep calls lifecycleService->transition('approve')
            // which includes a flush. For intermediate steps, flush below handles persistence.
            // canUserApprove() above verified $user against the step's
            // approver_role / approver_users — that is the approver authority
            // for the closing four-eyes check.
            $nextStep = $this->moveToNextStep($workflowInstance, $user, $comments, $currentStep);

            // Handle next step (notification or approval notification). A
            // closing notification step completes the workflow on behalf of
            // this approver.
            if ($nextStep instanceof WorkflowStep) {
                $this->handleStepAssignment($workflowInstance, $nextStep, $user, $comments, $currentStep);
            }
        } catch (FourEyesRequiredException $e) {
            // The transition aborted before the marking changed and before
            // any flush — undo the in-memory progress so nothing partial can
            // be persisted by a later flush.
            $workflowInstance->restoreProgress($snapshot);
            throw $e;
        }

        // Flush for intermediate steps; harmless double-flush on final step (Doctrine no-ops empty EM)
        $this->entityManager->flush();

        return true;
    }

    /**
     * Reject a workflow step
     */
    public function rejectStep(WorkflowInstance $workflowInstance, User $user, string $reason): bool
    {
        if ($workflowInstance->getStatus() !== WorkflowInstanceStatus::InProgress->value) {
            return false;
        }

        $currentStep = $workflowInstance->getCurrentStep();
        if (!$currentStep instanceof WorkflowStep) {
            return false;
        }

        // Check if user is allowed to reject
        if (!$this->canUserApprove($user, $currentStep, $workflowInstance)) {
            return false;
        }

        // Add to approval history
        $workflowInstance->addApprovalHistoryEntry([
            'step_id' => $currentStep->getId(),
            'step_name' => $currentStep->getName(),
            'action' => 'rejected',
            'approver_id' => $user->getId(),
            'approver_name' => $user->getFirstName() . ' ' . $user->getLastName(),
            'reason' => $reason,
            'timestamp' => new DateTimeImmutable()->format('Y-m-d H:i:s'),
        ]);

        // A step with `reject_action: loop_back` (e.g. CAPA effectiveness check, ISO 27001 10.1 f)
        // sends the chain back to an earlier step instead of ending it (S17).
        $loopBackTarget = $this->loopBackTarget($workflowInstance, $currentStep);
        if ($loopBackTarget !== null) {
            [$targetIndex, $targetStep] = $loopBackTarget;
            $workflowInstance->setCurrentStep($targetStep);
            $workflowInstance->setCurrentStepIndex($targetIndex);
            if ($targetStep->getDaysToComplete()) {
                $workflowInstance->setDueDate(new DateTimeImmutable()->modify('+' . $targetStep->getDaysToComplete() . ' days'));
            }
            $this->entityManager->flush();
            $this->handleStepAssignment($workflowInstance, $targetStep);

            return true;
        }

        $workflowInstance->setCompletedAt(new DateTimeImmutable());
        $workflowInstance->setComments($reason);

        // Transition in_progress → rejected via Symfony state-machine (includes flush)
        $this->lifecycleService->transition(
            $workflowInstance,
            self::WORKFLOW_NAME,
            'reject',
            $user,
            $reason,
            // canUserApprove() checked $user against the step's approver_role / approver_users (S21).
            approverAuthorityVerified: true,
        );

        return true;
    }

    /**
     * The earlier step a rejection returns to (`rejectAction: loop_back`, `rejectTargetStep` = step
     * order), or null when the rejection ends the chain.
     *
     * @return array{0: int, 1: WorkflowStep}|null
     */
    private function loopBackTarget(WorkflowInstance $workflowInstance, WorkflowStep $currentStep): ?array
    {
        $metadata = $currentStep->getMetadata() ?? [];
        if (($metadata['rejectAction'] ?? null) !== 'loop_back' || !isset($metadata['rejectTargetStep'])) {
            return null;
        }
        $steps = array_values($workflowInstance->getWorkflow()?->getSteps()->toArray() ?? []);
        foreach ($steps as $index => $step) {
            if ($step->getStepOrder() === (int) $metadata['rejectTargetStep'] && $step !== $currentStep) {
                return [$index, $step];
            }
        }

        return null;
    }

    /**
     * Cancel a workflow instance — administrators only (callers check ROLE_ADMIN).
     */
    public function cancelWorkflow(WorkflowInstance $workflowInstance, string $reason): void
    {
        $workflowInstance->setCompletedAt(new DateTimeImmutable());
        $workflowInstance->setComments($reason);

        // Choose cancel vs cancel_in_progress depending on current state
        $transitionName = $workflowInstance->getStatus() === WorkflowInstanceStatus::Pending->value ? 'cancel' : 'cancel_in_progress';

        // Transition → cancelled via Symfony state-machine (includes flush)
        $this->lifecycleService->transition(
            $workflowInstance,
            self::WORKFLOW_NAME,
            $transitionName,
            null,
            $reason,
            // S27: a chain is ended only here; the one caller (WorkflowController::cancelInstance)
            // is #[IsGranted('ROLE_ADMIN')]. The generic lifecycle endpoint cannot cancel a chain.
            approverAuthorityVerified: true,
        );
    }

    /**
     * Move workflow to next step or complete.
     *
     * Intermediate step advancement does NOT change WorkflowInstance.status — the SM
     * only tracks the coarse-grained approval-chain state. Only the final step
     * triggers a transition (in_progress → approved via LifecycleTransitionInterface).
     * currentStepIndex is updated as a plain field write alongside the step-ID
     * reference in currentStep.
     *
     * @param WorkflowStep|null $authorizedForStep the step the caller verified
     *                                        $approver against (approver_role /
     *                                        approver_users, see approveStep()).
     *                                        The closing four-eyes check then does
     *                                        not re-check the transition's roles,
     *                                        and its single-approver escape counts
     *                                        the users eligible for THIS step.
     * @param bool $automatic                 true for automatic progression (cron,
     *                                        auto-progression service): a closing
     *                                        four-eyes `approve` is then refused with
     *                                        reason code `automatic_actor` and the
     *                                        workflow waits for a human approval.
     *
     * @return WorkflowStep|null The next step, or null if workflow is complete
     * @throws DateMalformedStringException
     * @throws FourEyesRequiredException when the closing approval is refused
     */
    public function moveToNextStep(
        WorkflowInstance $workflowInstance,
        ?User $approver = null,
        ?string $reason = null,
        ?WorkflowStep $authorizedForStep = null,
        bool $automatic = false,
    ): ?WorkflowStep {
        $workflow = $workflowInstance->getWorkflow();
        $currentStep = $workflowInstance->getCurrentStep();

        $steps = $workflow->getSteps()->toArray();
        $currentIndex = array_search($currentStep, $steps, strict: true);

        if ($currentIndex !== false && isset($steps[$currentIndex + 1])) {
            // Move to next step — status stays in_progress; only index advances
            $nextStep = $steps[$currentIndex + 1];
            $workflowInstance->setCurrentStep($nextStep);
            $workflowInstance->setCurrentStepIndex((int) $currentIndex + 1);

            // Update due date based on next step's SLA
            if ($nextStep->getDaysToComplete()) {
                $dueDate = new DateTimeImmutable()->modify('+' . $nextStep->getDaysToComplete() . ' days');
                $workflowInstance->setDueDate($dueDate);
            }

            return $nextStep;
        }

        // All steps completed → transition in_progress → approved via Symfony SM
        $workflowInstance->setCompletedAt(new DateTimeImmutable());
        $workflowInstance->setCurrentStep(null);

        // LifecycleTransitionInterface::transition calls flush internally.
        // `approve` is four-eyes in workflow_instance_lifecycle: the
        // initiator requested the approval, the approver of the final step
        // grants it (FourEyesValidator rejects initiator == approver unless
        // the tenant has a single eligible approver and a reason is given).
        $this->lifecycleService->transition(
            $workflowInstance,
            self::WORKFLOW_NAME,
            'approve',
            $workflowInstance->getInitiatedBy(),
            $reason,
            $approver,
            $authorizedForStep instanceof WorkflowStep,
            $authorizedForStep instanceof WorkflowStep
                ? $this->eligibleStepApprovers($authorizedForStep, $workflowInstance)
                : null,
            automatic: $automatic,
        );

        return null;
    }

    /**
     * Handle step assignment - send notifications or auto-progress notification steps.
     *
     * $actingApprover is the user whose approval led to this step. When a
     * notification step closes the workflow, that user grants the closing
     * four-eyes `approve` transition (authorised for $authorizedForStep as
     * established by the caller, see moveToNextStep()). $automatic marks an
     * automatic caller (see moveToNextStep()).
     */
    public function handleStepAssignment(
        WorkflowInstance $workflowInstance,
        WorkflowStep $workflowStep,
        ?User $actingApprover = null,
        ?string $reason = null,
        ?WorkflowStep $authorizedForStep = null,
        bool $automatic = false,
    ): void {
        if ($workflowStep->getStepType() === 'notification') {
            // Auto-progress notification steps
            $this->autoProgressNotificationStep($workflowInstance, $workflowStep, $actingApprover, $reason, $authorizedForStep, $automatic);
        } else {
            // Send assignment notification for approval steps
            $this->sendStepAssignmentNotification($workflowInstance, $workflowStep);
        }
    }

    /**
     * Auto-progress a notification step (no approval required)
     */
    private function autoProgressNotificationStep(
        WorkflowInstance $workflowInstance,
        WorkflowStep $workflowStep,
        ?User $actingApprover = null,
        ?string $reason = null,
        ?WorkflowStep $authorizedForStep = null,
        bool $automatic = false,
    ): void {
        // Add to history
        $workflowInstance->addApprovalHistoryEntry([
            'step_id' => $workflowStep->getId(),
            'step_name' => $workflowStep->getName(),
            'action' => 'notification_sent',
            'approver_id' => null,
            'approver_name' => 'System',
            'comments' => 'Notification step automatically processed',
            'timestamp' => new DateTimeImmutable()->format('Y-m-d H:i:s'),
        ]);

        // Mark step as completed
        $workflowInstance->addCompletedStep($workflowStep->getId());

        // Move to next step first: if this notification closes the workflow
        // and the closing approval is refused, no notification goes out.
        $nextStep = $this->moveToNextStep($workflowInstance, $actingApprover, $reason, $authorizedForStep, $automatic);

        // Send notification to assigned users
        $recipients = $this->getStepApprovers($workflowStep, $workflowInstance->getTenant(), $workflowInstance);
        if ($recipients !== []) {
            $this->emailNotificationService->sendWorkflowNotificationStepEmail($workflowInstance, $workflowStep, $recipients);
        }

        // Handle next step recursively (in case of consecutive notification steps)
        if ($nextStep instanceof WorkflowStep) {
            $this->handleStepAssignment($workflowInstance, $nextStep, $actingApprover, $reason, $authorizedForStep, $automatic);
        }
    }

    /**
     * Send notification to approvers when a step is assigned
     */
    private function sendStepAssignmentNotification(WorkflowInstance $workflowInstance, WorkflowStep $workflowStep): void
    {
        $recipients = $this->getStepApprovers($workflowStep, $workflowInstance->getTenant(), $workflowInstance);
        if ($recipients !== []) {
            $this->emailNotificationService->sendWorkflowAssignmentNotification($workflowInstance, $workflowStep, $recipients);
        }
    }

    /**
     * Who has to decide a step, inside the organisation that owns the
     * workflow instance: the step's named approvers, else the record's owner
     * (`approver_role: owner`), else the holders of the step's role (role
     * hierarchy, admins only as the last resort) — ResponsibilityResolver.
     *
     * @return User[]
     */
    private function getStepApprovers(WorkflowStep $workflowStep, ?Tenant $tenant, ?WorkflowInstance $instance = null): array
    {
        if ($tenant === null) {
            return [];
        }
        if ($instance !== null && $this->responsibility !== null && $this->workflowSource !== null) {
            return $this->responsibility->resolve($this->workflowSource->responsibilityForStep($instance, $workflowStep), $tenant);
        }

        $recipients = $this->userRepository->findByIdsInTenant($workflowStep->getApproverUsers() ?? [], $tenant);
        $approverRole = (string) $workflowStep->getApproverRole();
        if ($recipients === [] && $approverRole !== '' && $approverRole !== WorkflowInstanceAdapter::APPROVER_OWNER) {
            $recipients = $this->responsibility?->usersHolding($tenant, $approverRole)
                // @role-lookup-ok: only without a ResponsibilityResolver (unit tests); production resolves through it
                ?? $this->userRepository->findByRoleInTenant($approverRole, $tenant);
        }

        return $recipients;
    }

    /**
     * Check if a workflow step has any eligible approvers (non-admin users who can act on it)
     *
     * Returns true if there are users with the required role or explicit user assignments
     * inside $tenant (the organisation owning the workflow instance).
     * Returns false if only admins can approve (which indicates a configuration issue).
     */
    public function hasEligibleApprovers(WorkflowStep $workflowStep, ?Tenant $tenant): bool
    {
        // Check if specific users are assigned
        $approverUsers = $workflowStep->getApproverUsers() ?? [];
        if ($approverUsers !== []) {
            // Verify at least one of the assigned users exists in this tenant and is active
            $activeAssigned = array_filter(
                $this->userRepository->findByIdsInTenant($approverUsers, $tenant),
                static fn (User $user): bool => $user->isActive(),
            );
            if ($activeAssigned !== []) {
                return true;
            }
        }

        // The record's owner always resolves (owner, deputy, role fallback).
        $approverRole = $workflowStep->getApproverRole();
        if ($approverRole === WorkflowInstanceAdapter::APPROVER_OWNER) {
            return true;
        }
        // A role is assigned and active users hold it in this tenant
        if ($approverRole && $tenant !== null) {
            return ($this->responsibility?->usersHolding($tenant, $approverRole)
                // @role-lookup-ok: only without a ResponsibilityResolver (unit tests); production resolves through it
                ?? $this->userRepository->findByRoleInTenant($approverRole, $tenant)) !== [];
        }

        return false;
    }

    /**
     * Get all eligible approvers of $tenant for a workflow step
     * (public version of getStepApprovers).
     *
     * @return User[]
     */
    public function getEligibleApprovers(WorkflowStep $workflowStep, ?Tenant $tenant, ?WorkflowInstance $instance = null): array
    {
        return $this->getStepApprovers($workflowStep, $tenant, $instance);
    }

    /**
     * S35: a running approval belongs to the module of its record type (EntityTypeRegistry) — with the module off
     * the run is neither listed nor decided (UI, REST, MCP, My Day, counters), it resumes when the module is on.
     */
    public function isInstanceModuleActive(WorkflowInstance $instance): bool
    {
        $module = EntityTypeRegistry::moduleOfClass((string) $instance->getEntityType());
        if ($module === null || $this->moduleConfiguration === null) {
            return true;
        }
        $tenant = $instance->getTenant();

        return $tenant instanceof Tenant
            ? $this->moduleConfiguration->isModuleActiveForTenant($module, $tenant)
            : $this->moduleConfiguration->isModuleActive($module);
    }

    /**
     * Check if user can approve a step
     *
     * Uses Symfony Security to respect role hierarchy. ROLE_ADMIN and ROLE_SUPER_ADMIN
     * can approve any workflow step regardless of the required role — except a
     * step reserved for top management (ISO 27001 5.1, NIS-2 Art. 20) or the data
     * protection officer (GDPR Art. 38(3)): those need the assigned ROLE_TOP_MGMT /
     * ROLE_DPO (S27). A ROLE_AUDITOR step is audit work ({@see AuditWorkVoter}).
     * This is the only rule that decides a step: the generic lifecycle endpoint
     * cannot approve or reject an approval chain (TransitionAccess, S27).
     */
    public function canUserApprove(User $user, WorkflowStep $workflowStep, ?WorkflowInstance $instance = null): bool
    {
        if ($instance !== null && !$this->isInstanceModuleActive($instance)) {
            return false;
        }

        $approverRole = $workflowStep->getApproverRole();

        // ROLE_ADMIN and ROLE_SUPER_ADMIN can approve any step that is not reserved for
        // top management or the data protection officer (S27). Decided for $user, not
        // for whoever is logged in.
        if (!$this->isAssignedRoleStep($workflowStep) && $this->security->isGrantedForUser($user, 'ROLE_ADMIN')) {
            return true;
        }

        // Check by user ID (explicit assignment)
        if ($workflowStep->getApproverUsers() && in_array($user->getId(), $workflowStep->getApproverUsers())) {
            return true;
        }

        // `approver_role: owner`: whoever is responsible for the record decides.
        if ($approverRole === WorkflowInstanceAdapter::APPROVER_OWNER) {
            if ($instance === null || $user->getId() === null) {
                return false;
            }
            foreach ($this->stepOwners($workflowStep, $instance) as $owner) {
                if ($owner->getId() === $user->getId()) {
                    return true;
                }
            }

            return false;
        }

        if ($approverRole === null || $approverRole === '') {
            return false;
        }

        // S27: an auditor step is audit work (auditors and managers, not the read-only
        // reviewer roles that inherit ROLE_AUDITOR); a top management or DPO step needs
        // the assigned role, not the one ROLE_ADMIN inherits.
        if ($approverRole === 'ROLE_AUDITOR') {
            return $this->security->isGrantedForUser($user, AuditWorkVoter::AUDIT_WORK, $instance);
        }
        if ($this->isAssignedRoleStep($workflowStep)) {
            return $this->security->isGrantedForUser($user, $approverRole)
                && ($this->explicitRole === null || $this->explicitRole->holdsAssigned($user, $approverRole));
        }

        return $this->security->isGrantedForUser($user, $approverRole);
    }

    /** Steps of top management or the DPO: assigned role only, no admin override (S27). */
    private function isAssignedRoleStep(WorkflowStep $workflowStep): bool
    {
        return in_array($workflowStep->getApproverRole(), ExplicitRole::ASSIGNED_ONLY_STEP_ROLES, true);
    }

    /**
     * The people `approver_role: owner` resolves to for this instance.
     *
     * @return list<User>
     */
    private function stepOwners(WorkflowStep $workflowStep, WorkflowInstance $instance): array
    {
        $tenant = $instance->getTenant();
        if ($tenant === null || $this->responsibility === null || $this->workflowSource === null) {
            return [];
        }

        return $this->responsibility->resolve($this->workflowSource->responsibilityForStep($instance, $workflowStep), $tenant);
    }

    /**
     * Who may approve $workflowStep — the same rule as {@see canUserApprove()}:
     * ROLE_ADMIN, the step's approver_role (both through the role hierarchy)
     * or an explicit approver_users entry. FourEyesValidator counts the OTHER
     * active users matching it to decide whether a second approver exists for
     * the closing four-eyes check.
     */
    private function eligibleStepApprovers(WorkflowStep $workflowStep, ?WorkflowInstance $instance = null): EligibleApprovers
    {
        $roles = $this->isAssignedRoleStep($workflowStep) ? [] : ['ROLE_ADMIN'];
        $userIds = array_map(intval(...), $workflowStep->getApproverUsers() ?? []);
        $approverRole = $workflowStep->getApproverRole();
        if ($approverRole === WorkflowInstanceAdapter::APPROVER_OWNER) {
            $owners = $instance !== null ? $this->stepOwners($workflowStep, $instance) : [];
            $userIds = [...$userIds, ...array_map(static fn (User $u): int => (int) $u->getId(), $owners)];
        } elseif ($approverRole !== null && $approverRole !== '') {
            $roles[] = $approverRole;
        }

        return new EligibleApprovers($roles, array_values(array_unique($userIds)));
    }

    /**
     * Get pending approvals for a user (one definition: WorkflowInstanceRepository::findPendingForUser)
     */
    public function getPendingApprovals(User $user, ?Tenant $tenant = null): array
    {
        $tenant ??= $user->getTenant();
        // The repository pre-selects by role; the step rule decides (S27: no admin
        // override on top management / DPO steps, audit work only for auditors).
        $pending = array_values(array_filter(
            $this->workflowInstanceRepository->findPendingForUser($user, $tenant),
            fn (WorkflowInstance $i): bool => $i->getCurrentStep() instanceof WorkflowStep
                && $this->canUserApprove($user, $i->getCurrentStep(), $i),
        ));
        if ($tenant === null) {
            return $pending;
        }
        // Steps on `approver_role: owner` belong to the record's owner — the
        // repository cannot see that relation, the resolver can.
        $seen = array_flip(array_map(static fn (WorkflowInstance $i): int => (int) $i->getId(), $pending));
        foreach ($this->workflowInstanceRepository->findActiveForTenant($tenant) as $instance) {
            $step = $instance->getCurrentStep();
            if ($step !== null && !isset($seen[(int) $instance->getId()])
                && $step->getApproverRole() === WorkflowInstanceAdapter::APPROVER_OWNER
                && $this->canUserApprove($user, $step, $instance)) {
                $pending[] = $instance;
            }
        }
        usort($pending, static fn (WorkflowInstance $a, WorkflowInstance $b): int
            => ($a->getDueDate()?->getTimestamp() ?? PHP_INT_MAX) <=> ($b->getDueDate()?->getTimestamp() ?? PHP_INT_MAX));

        return $pending;
    }

    /**
     * The newest chain of a record, only one of the record's own organisation (S38).
     */
    public function getWorkflowInstance(string $entityType, int $entityId): ?WorkflowInstance
    {
        $record = $this->subjects->record($entityType, $entityId);
        $tenant = $record !== null ? $this->subjects->ownerOf($record) : null;
        if (!$tenant instanceof Tenant) {
            return null;
        }

        return $this->workflowInstanceRepository->findOneBy([
            'entityType' => $entityType,
            'entityId' => $entityId,
            'tenant' => $tenant,
        ], ['id' => 'DESC']);
    }

    /**
     * Get all active workflow instances
     */
    public function getActiveWorkflows(): array
    {
        return $this->workflowInstanceRepository->findBy([
            'status' => ['pending', 'in_progress']
        ], ['startedAt' => 'DESC']);
    }

    /**
     * Get overdue workflows
     */
    public function getOverdueWorkflows(): array
    {
        $instances = $this->workflowInstanceRepository->findBy([
            'status' => ['pending', 'in_progress']
        ]);

        return array_filter($instances, fn (WorkflowInstance $workflowInstance): bool => $workflowInstance->isOverdue());
    }

    /**
     * Entity class behind a workflow instance's entity_type (short name such
     * as 'Risk' or 'DPIA', or a class name); null when there is none.
     *
     * @return class-string|null
     */
    public static function subjectClass(?string $entityType): ?string
    {
        if ($entityType === null || $entityType === '') {
            return null;
        }
        $short = (string) preg_replace('#^.*\\\\#', '', $entityType);
        $class = 'App\\Entity\\' . (self::ENTITY_TYPE_CLASS_ALIASES[$short] ?? $short);

        return class_exists($class) ? $class : null;
    }

    /**
     * The one spelling of a record class as workflow entity type (inverse of
     * {@see subjectClass()}): its alias where one exists, else the short class name.
     */
    public static function subjectType(string $class): string
    {
        $short = (string) preg_replace('#^.*\\\\#', '', $class);
        $alias = array_search($short, self::ENTITY_TYPE_CLASS_ALIASES, true);

        return is_string($alias) ? $alias : $short;
    }

    /**
     * Active workflow definition for the record's organisation: its own custom
     * definition first, else a shared one (no tenant). Never another
     * organisation's — outside a web request the tenant filter is not armed.
     */
    private function findDefinition(string $entityType, ?string $name, ?Tenant $tenant): ?Workflow
    {
        $criteria = ['entityType' => $entityType, 'isActive' => true] + ($name !== null ? ['name' => $name] : []);
        $shared = null;
        foreach ($this->workflowRepository->findBy($criteria, ['id' => 'ASC']) as $candidate) {
            $owner = $candidate->getTenant();
            if ($owner !== null && $tenant !== null && $owner->getId() === $tenant->getId()) {
                return $candidate;
            }
            $shared ??= $owner === null ? $candidate : null;
        }

        return $shared;
    }
}
