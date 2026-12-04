<?php

declare(strict_types=1);

namespace App\Service\Planning\Source\Adapter;

use App\Security\Authority\ExplicitRole;
use App\Entity\Tenant;
use App\Entity\WorkflowInstance;
use App\Entity\WorkflowStep;
use App\Enum\WorkflowInstanceStatus;
use App\Repository\UserRepository;
use App\Repository\WorkflowInstanceRepository;
use App\Service\Deadline\DeadlineProfile;
use App\Service\Deadline\ExistenceProbe;
use App\Service\Deadline\ProbesExistence;
use App\Service\Deadline\RecordLink;
use App\Service\Planning\Source\SourceAdapter;
use App\Service\Responsibility\Responsibility;
use App\Service\Workflow\WorkflowSubjectResolver;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * SourceAdapter for WorkflowInstances (approval / regulatory workflows).
 *
 * Deadline field : dueDate — explicit due date set at dispatch time, if any.
 * Terminal statuses: approved, rejected, cancelled
 *   (pending, in_progress still require action from an approver)
 */
final class WorkflowInstanceAdapter implements SourceAdapter, ProbesExistence
{
    /** Step approver keyword: whoever is responsible for the workflow's record. */
    public const string APPROVER_OWNER = 'owner';

    public function __construct(
        private readonly WorkflowInstanceRepository $repository,
        private readonly ?UserRepository $userRepository = null,
        private readonly ?EntityManagerInterface $entityManager = null,
        private readonly ?WorkflowSubjectResolver $subjects = null,
    ) {
    }

    public function slug(): string
    {
        return 'workflow';
    }

    public function label(): string
    {
        return 'Workflow-Instanz';
    }

    public function requiredModule(): string
    {
        return 'workflows';
    }

    /** @return iterable<WorkflowInstance> */
    public function findConvertible(Tenant $tenant): iterable
    {
        return $this->repository->findActiveForTenant($tenant);
    }

    public function dueDateOf(object $item): ?DateTimeInterface
    {
        assert($item instanceof WorkflowInstance);
        return $item->getDueDate();
    }

    public function titleOf(object $item): string
    {
        assert($item instanceof WorkflowInstance);
        $workflowName = $item->getWorkflow()?->getName();
        if ($workflowName !== null) {
            return sprintf('Workflow #%d — %s', (int) $item->getId(), $workflowName);
        }
        return sprintf('Workflow #%d', (int) $item->getId());
    }

    public function isCompleted(object $item): bool
    {
        assert($item instanceof WorkflowInstance);
        return in_array($item->getStatusEnum(), [
            WorkflowInstanceStatus::Approved,
            WorkflowInstanceStatus::Rejected,
            WorkflowInstanceStatus::Cancelled,
        ], true);
    }

    public function ownsRecurrence(): bool
    {
        return false;
    }

    public function refId(object $item): int
    {
        assert($item instanceof WorkflowInstance);
        return (int) $item->getId();
    }

    /** @return iterable<WorkflowInstance> */
    public function findOpen(Tenant $tenant): iterable
    {
        return $this->findConvertible($tenant);
    }

    public function existenceProbe(): ExistenceProbe
    {
        return new ExistenceProbe(WorkflowInstance::class);
    }

    public function supports(object $item): bool
    {
        return $item instanceof WorkflowInstance;
    }

    /**
     * Who has to decide the current step: see {@see responsibilityForStep()}.
     */
    public function responsibleOf(object $item): Responsibility
    {
        assert($item instanceof WorkflowInstance);
        $step = $item->getCurrentStep();

        return $step !== null ? $this->responsibilityForStep($item, $step) : Responsibility::nobody();
    }

    /**
     * The step's named approvers, else its role. `approver_role: owner` hands
     * the step to whoever is responsible for the workflow's record (risk
     * owner, control owner, DPIA conductor, …) — never to a role nobody holds;
     * without a record source it falls back to the managers.
     */
    public function responsibilityForStep(WorkflowInstance $instance, WorkflowStep $step): Responsibility
    {
        $named = $this->userRepository !== null && $instance->getTenant() !== null
            ? $this->userRepository->findByIdsInTenant($step->getApproverUsers() ?? [], $instance->getTenant())
            : [];
        if ($named !== []) {
            return Responsibility::holders(...$named);
        }
        $role = (string) $step->getApproverRole();
        if ($role === self::APPROVER_OWNER) {
            return Responsibility::ofRecord($this->subjectOf($instance))->orRoles('ROLE_MANAGER');
        }

        if (in_array($role, ExplicitRole::ASSIGNED_ONLY_STEP_ROLES, true)) {
            // Only top management / the DPO decides (WorkflowService skips the admin override
            // here too, S27): admins are not reminded of a step they cannot approve.
            return Responsibility::roles($role)->withoutAdminFallback();
        }

        return $role !== '' ? Responsibility::roles($role) : Responsibility::nobody();
    }

    public function linkOf(object $item): RecordLink
    {
        assert($item instanceof WorkflowInstance);

        return new RecordLink('app_workflow_instance_show', ['id' => (int) $item->getId()]);
    }

    public function profile(): DeadlineProfile
    {
        return new DeadlineProfile(bucket: 'workflows_pending', leadDays: null, decision: true);
    }

    /** S38: the record only while it belongs to the chain's organisation. */
    private function subjectOf(WorkflowInstance $instance): ?object
    {
        $subjects = $this->subjects
            ?? ($this->entityManager !== null ? new WorkflowSubjectResolver($this->entityManager) : null);

        return $subjects?->ofInstance($instance);
    }
}
