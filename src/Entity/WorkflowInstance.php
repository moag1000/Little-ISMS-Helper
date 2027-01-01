<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\EvidenceRecord;
use App\Attribute\OnlyCalledFrom;
use DateTimeImmutable;
use App\Entity\Tenant;
use App\Enum\WorkflowInstanceStatus;
use App\Validator\Constraint\SameTenantOwner;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[EvidenceRecord('WorkflowService (approval chain: who approved which step when)')]
#[ORM\Entity]
#[ORM\Table(name: 'workflow_instances')]
#[ORM\Index(columns: ['entity_type', 'entity_id'])]
#[ORM\Index(columns: ['status'])]
class WorkflowInstance
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Workflow::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?Workflow $workflow = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    private ?string $entityType = null; // e.g., 'App\Entity\Risk'

    #[ORM\Column(type: Types::INTEGER)]
    #[Assert\NotNull]
    private ?int $entityId = null;

    #[ORM\Column(length: 50)]
    #[Assert\Choice(callback: [\App\Enum\WorkflowInstanceStatus::class, 'values'])]
    private string $status = 'pending'; // pending, in_progress, approved, rejected, cancelled

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'initiated_by_id', nullable: true)]
    #[SameTenantOwner]
    private ?User $initiatedBy = null;

    #[ORM\ManyToOne(targetEntity: WorkflowStep::class)]
    #[ORM\JoinColumn(name: 'current_step_id', nullable: true)]
    private ?WorkflowStep $currentStep = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $completedSteps = []; // Array of step IDs

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $approvalHistory = []; // History of approvals/rejections

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $comments = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?DateTimeImmutable $startedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $completedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $dueDate = null;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?Tenant $tenant = null;

    /**
     * Optimistic-locking version column — guards concurrent status transitions
     * via Symfony Workflow. Doctrine @Version increments this on
     * every flush so parallel approve/reject calls are serialised safely.
     */
    #[ORM\Version]
    #[ORM\Column(name: 'lock_version', type: Types::INTEGER, options: ['default' => 0])]
    private int $lockVersion = 0;

    /**
     * Zero-based index tracking which step is currently active.
     * Maintained by WorkflowService::moveToNextStep() as a plain field update
     * alongside the step-ID reference stored in currentStep.
     * Kept as a simple integer field; the Symfony Workflow SM only controls
     * the coarser-grained status (pending/in_progress/approved/rejected/cancelled).
     */
    #[ORM\Column(name: 'current_step_index', type: Types::INTEGER, options: ['default' => 0])]
    private int $currentStepIndex = 0;

    /**
     * Policy-Wizard — co-signature / witness on the approval-trail.
     *
     * GDPR DPO/CISO joint sign-offs (Art. 38(3), DPO independence) and
     * BSI-aligned 4-eyes ceremonies use this slot to record the second
     * signatory beside the regular approver chain stored in
     * `approvalHistory`. Always optional — older instances and
     * single-signature workflows leave both columns null.
     */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'witness_user_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $witnessUser = null;

    #[ORM\Column(name: 'witnessed_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $witnessedAt = null;

    public function __construct()
    {
        $this->startedAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getWorkflow(): ?Workflow
    {
        return $this->workflow;
    }

    public function setWorkflow(?Workflow $workflow): static
    {
        $this->workflow = $workflow;
        return $this;
    }

    public function getEntityType(): ?string
    {
        return $this->entityType;
    }

    public function setEntityType(?string $entityType): static
    {
        $this->entityType = $entityType;
        return $this;
    }

    public function getEntityId(): ?int
    {
        return $this->entityId;
    }

    public function setEntityId(?int $entityId): static
    {
        $this->entityId = $entityId;
        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    #[OnlyCalledFrom(preset: OnlyCalledFrom::LIFECYCLE)]
    public function setStatus(WorkflowInstanceStatus|string $status): static
    {
        // Accept both enum and string so new code can pass the typed enum
        // while existing string-passing callers keep working unchanged.
        $this->status = is_string($status) ? $status : $status->value;
        return $this;
    }

    /** Typed status surface for enum-aware code. */
    public function getStatusEnum(): ?WorkflowInstanceStatus
    {
        return WorkflowInstanceStatus::tryFrom($this->status);
    }

    public function getInitiatedBy(): ?User
    {
        return $this->initiatedBy;
    }

    public function setInitiatedBy(?User $user): static
    {
        $this->initiatedBy = $user;
        return $this;
    }

    public function getCurrentStep(): ?WorkflowStep
    {
        return $this->currentStep;
    }

    public function setCurrentStep(?WorkflowStep $workflowStep): static
    {
        $this->currentStep = $workflowStep;
        return $this;
    }

    public function getCompletedSteps(): ?array
    {
        return $this->completedSteps;
    }

    public function setCompletedSteps(?array $completedSteps): static
    {
        $this->completedSteps = $completedSteps;
        return $this;
    }

    public function addCompletedStep(int $stepId): static
    {
        if (!in_array($stepId, $this->completedSteps)) {
            $this->completedSteps[] = $stepId;
        }
        return $this;
    }

    public function getApprovalHistory(): ?array
    {
        return $this->approvalHistory;
    }

    public function setApprovalHistory(?array $approvalHistory): static
    {
        $this->approvalHistory = $approvalHistory;
        return $this;
    }

    public function addApprovalHistoryEntry(array $entry): static
    {
        $this->approvalHistory[] = $entry;
        return $this;
    }

    public function getComments(): ?string
    {
        return $this->comments;
    }

    public function setComments(?string $comments): static
    {
        $this->comments = $comments;
        return $this;
    }

    public function getStartedAt(): ?DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function setStartedAt(?DateTimeImmutable $startedAt): static
    {
        $this->startedAt = $startedAt;
        return $this;
    }

    public function getCompletedAt(): ?DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function setCompletedAt(?DateTimeImmutable $completedAt): static
    {
        $this->completedAt = $completedAt;
        return $this;
    }

    public function getDueDate(): ?DateTimeImmutable
    {
        return $this->dueDate;
    }

    public function setDueDate(?DateTimeImmutable $dueDate): static
    {
        $this->dueDate = $dueDate;
        return $this;
    }

    /**
     * Check if workflow is overdue
     */
    public function isOverdue(): bool
    {
        if (!$this->dueDate instanceof DateTimeImmutable) {
            return false;
        }

        return $this->dueDate < new DateTimeImmutable() && !$this->completedAt instanceof DateTimeImmutable;
    }

    /**
     * Get workflow progress percentage
     */
    public function getProgressPercentage(): int
    {
        $totalSteps = count($this->workflow->getSteps());
        if ($totalSteps === 0) {
            return 0;
        }

        $completedCount = count($this->completedSteps);
        return (int) round(($completedCount / $totalSteps) * 100);
    }

    public function getTenant(): ?Tenant
    {
        return $this->tenant;
    }

    public function setTenant(?Tenant $tenant): static
    {
        $this->tenant = $tenant;
        return $this;
    }

    /**
     * Optimistic-lock version — read-only from application code; Doctrine
     * handles increments automatically on flush.
     */
    public function getLockVersion(): int
    {
        return $this->lockVersion;
    }

    /**
     * Snapshot of the approval-chain progress fields that WorkflowService
     * mutates while advancing a step (status is excluded — it only changes
     * through the lifecycle transition itself).
     *
     * Used to undo in-memory progress when the closing `approve` transition
     * is refused (four-eyes), so a refused approval leaves no partial
     * history / completed-step entries that a later flush could persist.
     *
     * @return array{currentStep: ?WorkflowStep, currentStepIndex: int, completedSteps: ?array, approvalHistory: ?array, completedAt: ?DateTimeImmutable, dueDate: ?DateTimeImmutable}
     */
    public function captureProgress(): array
    {
        return [
            'currentStep' => $this->currentStep,
            'currentStepIndex' => $this->currentStepIndex,
            'completedSteps' => $this->completedSteps,
            'approvalHistory' => $this->approvalHistory,
            'completedAt' => $this->completedAt,
            'dueDate' => $this->dueDate,
        ];
    }

    /**
     * @param array{currentStep: ?WorkflowStep, currentStepIndex: int, completedSteps: ?array, approvalHistory: ?array, completedAt: ?DateTimeImmutable, dueDate: ?DateTimeImmutable} $snapshot
     */
    public function restoreProgress(array $snapshot): void
    {
        $this->currentStep = $snapshot['currentStep'];
        $this->currentStepIndex = $snapshot['currentStepIndex'];
        $this->completedSteps = $snapshot['completedSteps'];
        $this->approvalHistory = $snapshot['approvalHistory'];
        $this->completedAt = $snapshot['completedAt'];
        $this->dueDate = $snapshot['dueDate'];
    }

    public function getCurrentStepIndex(): int
    {
        return $this->currentStepIndex;
    }

    public function setCurrentStepIndex(int $currentStepIndex): static
    {
        $this->currentStepIndex = $currentStepIndex;
        return $this;
    }

    public function getWitnessUser(): ?User
    {
        return $this->witnessUser;
    }

    public function setWitnessUser(?User $witnessUser): static
    {
        $this->witnessUser = $witnessUser;
        return $this;
    }

    public function getWitnessedAt(): ?DateTimeImmutable
    {
        return $this->witnessedAt;
    }

    public function setWitnessedAt(?DateTimeImmutable $witnessedAt): static
    {
        $this->witnessedAt = $witnessedAt;
        return $this;
    }

    /**
     * True when both witnessUser and witnessedAt are populated. Mirrors
     * the audit-trail semantics of the BSI 4-eyes ceremony: a witness
     * exists only when both the actor and timestamp are known.
     */
    public function hasWitness(): bool
    {
        return $this->witnessUser instanceof User && $this->witnessedAt instanceof DateTimeImmutable;
    }
}
