<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\OnlyCalledFrom;
use DateTimeInterface;
use DateTimeImmutable;
use DateTime;
use App\Enum\RiskTreatmentPlanStatus;
use App\Repository\RiskTreatmentPlanRepository;
use App\Service\OwnerResolver;
use App\Validator\Constraint\SameTenantOwner;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\MaxDepth;
use Symfony\Component\Validator\Constraints as Assert;
use App\Attribute\CreateOnly;

/**
 * RiskTreatmentPlan Entity (ISO 27005:2022)
 *
 * Tracks implementation of risk treatment measures.
 * Links risks to controls with timeline, budget, and responsibility tracking.
 *
 * Risk treatment plan management for ISO 27001 compliance
 */
#[ORM\Entity(repositoryClass: RiskTreatmentPlanRepository::class)]
#[ORM\Index(name: 'idx_treatment_plan_status', columns: ['status'])]
#[ORM\Index(name: 'idx_treatment_plan_priority', columns: ['priority'])]
#[ORM\Index(name: 'idx_treatment_plan_target', columns: ['target_completion_date'])]
#[ORM\Index(name: 'idx_treatment_plan_tenant', columns: ['tenant_id'])]
class RiskTreatmentPlan
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['treatment_plan:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['treatment_plan:read'])]
    private ?Tenant $tenant = null;

    /**
     * The risk being treated by this plan
     */
    #[ORM\ManyToOne(targetEntity: Risk::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['treatment_plan:read', 'treatment_plan:write'])]
    #[Assert\NotNull(message: 'risk_treatment_plan.validation.risk_required')]
    #[MaxDepth(1)]
    #[CreateOnly('A treatment plan belongs to the risk it was made for; re-pointing it would change another risk\'s treatment (ISO 27001 6.1.3)')]
    private ?Risk $risk = null;

    #[ORM\Column(length: 255)]
    #[Groups(['treatment_plan:read', 'treatment_plan:write'])]
    #[Assert\NotBlank(message: 'risk_treatment_plan.validation.title_required')]
    #[Assert\Length(max: 255, maxMessage: 'risk_treatment_plan.validation.title_max_length')]
    private ?string $title = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Groups(['treatment_plan:read', 'treatment_plan:write'])]
    #[Assert\NotBlank(message: 'risk_treatment_plan.validation.description_required')]
    private ?string $description = null;

    /**
     * Implementation status
     * planned: Plan created, not started
     * in_progress: Currently implementing
     * completed: Successfully implemented
     * cancelled: Plan cancelled
     * on_hold: Temporarily paused
     */
    #[ORM\Column(length: 50)]
    #[Groups(['treatment_plan:read', 'treatment_plan:write'])]
    #[Assert\NotBlank(message: 'risk_treatment_plan.validation.status_required')]
    #[Assert\Choice(
        choices: ['planned', 'in_progress', 'completed', 'cancelled', 'on_hold'],
        message: 'risk_treatment_plan.validation.status_invalid'
    )]
    private string $status = 'planned';

    /**
     * Optimistic-locking version for Symfony Workflow / LifecycleService.
     * Required for safe concurrent status-transitions on risk_treatment_plan_lifecycle.
     */
    #[ORM\Version]
    #[ORM\Column(name: 'lock_version', type: 'integer', options: ['default' => 0])]
    private int $lockVersion = 0;

    /**
     * Priority level for implementation
     */
    #[ORM\Column(length: 20)]
    #[Groups(['treatment_plan:read', 'treatment_plan:write'])]
    #[Assert\NotBlank(message: 'risk_treatment_plan.validation.priority_required')]
    #[Assert\Choice(
        choices: ['low', 'medium', 'high', 'critical'],
        message: 'risk_treatment_plan.validation.priority_invalid'
    )]
    private ?string $priority = 'medium';

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Groups(['treatment_plan:read', 'treatment_plan:write'])]
    private ?DateTimeImmutable $startDate = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Groups(['treatment_plan:read', 'treatment_plan:write'])]
    #[Assert\NotNull(message: 'risk_treatment_plan.validation.target_completion_date_required')]
    private ?DateTimeImmutable $targetCompletionDate = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Groups(['treatment_plan:read', 'treatment_plan:write'])]
    private ?DateTimeImmutable $actualCompletionDate = null;

    /**
     * Budget allocated for this treatment plan
     */
    #[ORM\Column(type: Types::DECIMAL, precision: 15, scale: 2, nullable: true)]
    #[Groups(['treatment_plan:read', 'treatment_plan:write'])]
    #[Assert\PositiveOrZero(message: 'risk_treatment_plan.validation.budget_positive')]
    private ?string $budget = null;

    /**
     * Person responsible for implementing this plan (legacy User slot).
     * DB column kept as `responsible_person_id` for zero-data-loss rename.
     */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'responsible_person_id', nullable: true, onDelete: 'SET NULL')]
    #[Groups(['treatment_plan:read', 'treatment_plan:write'])]
    #[MaxDepth(1)]
    #[SameTenantOwner]
    private ?User $responsiblePersonUser = null;

    /**
     * Tri-State Person slot: responsible person as Person master-data record.
     */
    #[ORM\ManyToOne(targetEntity: Person::class)]
    #[ORM\JoinColumn(name: 'responsible_person_person_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    #[Groups(['treatment_plan:read', 'treatment_plan:write'])]
    #[SameTenantOwner]
    private ?Person $responsiblePerson = null;

    /**
     * Deputy Persons for the responsible person slot.
     *
     * @var Collection<int, Person>
     */
    #[ORM\ManyToMany(targetEntity: Person::class)]
    #[ORM\JoinTable(name: 'rtp_responsible_deputy')]
    #[ORM\JoinColumn(name: 'risk_treatment_plan_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'person_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[Groups(['treatment_plan:read'])]
    #[SameTenantOwner]
    private Collection $responsibleDeputyPersons;

    /**
     * Evidence documents linked to this treatment plan (ISO 27001 Clause 7.5).
     *
     * @var Collection<int, Document>
     */
    #[ORM\ManyToMany(targetEntity: Document::class)]
    #[ORM\JoinTable(
        name: 'risk_treatment_plan_evidence',
        joinColumns: [new ORM\JoinColumn(onDelete: 'CASCADE')],
        inverseJoinColumns: [new ORM\JoinColumn(onDelete: 'CASCADE')]
    )]
    #[Groups(['treatment_plan:read'])]
    private Collection $evidenceDocuments;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['treatment_plan:read', 'treatment_plan:write'])]
    private ?string $implementationNotes = null;

    /**
     * Completion percentage (0-100)
     */
    #[ORM\Column(type: Types::INTEGER)]
    #[Groups(['treatment_plan:read', 'treatment_plan:write'])]
    #[Assert\Range(notInRangeMessage: 'risk_treatment_plan.validation.completion_percentage_range', min: 0, max: 100)]
    private int $completionPercentage = 0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Groups(['treatment_plan:read'])]
    private ?DateTimeInterface $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['treatment_plan:read'])]
    private ?DateTimeInterface $updatedAt = null;

    public function __construct()
    {
        $this->evidenceDocuments = new ArrayCollection();
        $this->responsibleDeputyPersons = new ArrayCollection();
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getRisk(): ?Risk
    {
        return $this->risk;
    }

    public function setRisk(?Risk $risk): static
    {
        $this->risk = $risk;
        return $this;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(?string $title): static
    {
        $this->title = $title;
        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;
        return $this;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    #[OnlyCalledFrom(preset: OnlyCalledFrom::LIFECYCLE)]
    public function setStatus(RiskTreatmentPlanStatus|string $status): static
    {
        // Accept both enum and string so new code can pass the typed enum while
        // existing string-passing callers keep working unchanged.
        $this->status = is_string($status) ? $status : $status->value;
        return $this;
    }

    /** Typed status surface for enum-aware code. */
    public function getStatusEnum(): ?RiskTreatmentPlanStatus
    {
        return RiskTreatmentPlanStatus::tryFrom($this->status);
    }

    public function getPriority(): ?string
    {
        return $this->priority;
    }

    public function setPriority(?string $priority): static
    {
        $this->priority = $priority;
        return $this;
    }

    public function getStartDate(): ?DateTimeImmutable
    {
        return $this->startDate;
    }

    public function setStartDate(?DateTimeInterface $startDate): static
    {
        $this->startDate = \App\Util\ImmutableDate::of($startDate);
        return $this;
    }

    public function getTargetCompletionDate(): ?DateTimeImmutable
    {
        return $this->targetCompletionDate;
    }

    public function setTargetCompletionDate(?DateTimeInterface $targetCompletionDate): static
    {
        $this->targetCompletionDate = \App\Util\ImmutableDate::of($targetCompletionDate);
        return $this;
    }

    public function getActualCompletionDate(): ?DateTimeImmutable
    {
        return $this->actualCompletionDate;
    }

    public function setActualCompletionDate(?DateTimeInterface $actualCompletionDate): static
    {
        $this->actualCompletionDate = \App\Util\ImmutableDate::of($actualCompletionDate);
        return $this;
    }

    public function getBudget(): ?string
    {
        return $this->budget;
    }

    public function setBudget(?string $budget): static
    {
        $this->budget = $budget;
        return $this;
    }

    public function getResponsiblePersonUser(): ?User
    {
        return $this->responsiblePersonUser;
    }

    public function setResponsiblePersonUser(?User $user): static
    {
        $this->responsiblePersonUser = $user;
        return $this;
    }

    public function getResponsiblePerson(): ?Person
    {
        return $this->responsiblePerson;
    }

    public function setResponsiblePerson(?Person $person): static
    {
        $this->responsiblePerson = $person;
        return $this;
    }

    /** @return Collection<int, Person> */
    public function getResponsibleDeputyPersons(): Collection
    {
        return $this->responsibleDeputyPersons;
    }

    public function addResponsibleDeputyPerson(Person $person): static
    {
        if (!$this->responsibleDeputyPersons->contains($person)) {
            $this->responsibleDeputyPersons->add($person);
        }
        return $this;
    }

    public function removeResponsibleDeputyPerson(Person $person): static
    {
        $this->responsibleDeputyPersons->removeElement($person);
        return $this;
    }

    /**
     * Effective responsible person: prefer User, then Person, then null.
     */
    public function getEffectiveResponsiblePerson(): ?string
    {
        return OwnerResolver::resolveEffective($this->responsiblePersonUser, $this->responsiblePerson);
    }

    /**
     * All responsible persons (primary + deputies).
     *
     * @return list<string>
     */
    public function getAllResponsiblePersons(): array
    {
        return OwnerResolver::resolveAll(
            $this->responsiblePersonUser,
            $this->responsiblePerson,
            $this->responsibleDeputyPersons
        );
    }

    /**
     * The controls of the treated risk — one list for risk and plan (P5). The plan
     * keeps no own control list: adding or removing here changes the risk's list.
     *
     * @return Collection<int, Control>
     */
    #[Groups(['treatment_plan:read'])]
    #[MaxDepth(1)]
    public function getControls(): Collection
    {
        return $this->risk?->getControls() ?? new ArrayCollection();
    }

    public function addControl(Control $control): static
    {
        $this->risk?->addControl($control);
        return $this;
    }

    public function removeControl(Control $control): static
    {
        $this->risk?->removeControl($control);
        return $this;
    }

    public function getImplementationNotes(): ?string
    {
        return $this->implementationNotes;
    }

    public function setImplementationNotes(?string $implementationNotes): static
    {
        $this->implementationNotes = $implementationNotes;
        return $this;
    }

    public function getCompletionPercentage(): int
    {
        return $this->completionPercentage;
    }

    public function setCompletionPercentage(int $completionPercentage): static
    {
        $this->completionPercentage = $completionPercentage;
        return $this;
    }

    public function getCreatedAt(): ?DateTimeInterface
    {
        return $this->createdAt;
    }

    public function setCreatedAt(?DateTimeInterface $createdAt): static
    {
        $this->createdAt = $createdAt;
        return $this;
    }

    public function getUpdatedAt(): ?DateTimeInterface
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(?DateTimeInterface $updatedAt): static
    {
        $this->updatedAt = $updatedAt;
        return $this;
    }

    /**
     * Check if plan is overdue
     */
    #[Groups(['treatment_plan:read'])]
    public function isOverdue(): bool
    {
        if ($this->status === 'completed' || $this->status === 'cancelled') {
            return false;
        }

        $now = new DateTime();
        return $this->targetCompletionDate < $now;
    }

    /**
     * Days until targetCompletionDate. Positive = future, negative = overdue, null = no target set.
     */
    #[Groups(['treatment_plan:read'])]
    public function getDaysUntilTarget(): ?int
    {
        if (!$this->targetCompletionDate instanceof DateTimeInterface) {
            return null;
        }

        $diff = (new DateTime())->diff($this->targetCompletionDate);

        return $diff->invert ? -$diff->days : $diff->days;
    }

    /**
     * Convenience: positive days overdue, null when no target or still on time.
     */
    #[Groups(['treatment_plan:read'])]
    public function getDaysOverdue(): ?int
    {
        $days = $this->getDaysUntilTarget();
        if ($days === null || $days >= 0) {
            return null;
        }

        return -$days;
    }

    /**
     * Check if plan is on track based on completion vs time elapsed
     * Data Reuse: Progress monitoring
     */
    #[Groups(['treatment_plan:read'])]
    public function isOnTrack(): bool
    {
        if ($this->status === 'completed') {
            return true;
        }

        if (!$this->startDate instanceof DateTimeInterface) {
            return true; // Not started yet
        }

        $now = new DateTime();
        $totalDuration = $this->startDate->diff($this->targetCompletionDate)->days;
        $elapsedDuration = $this->startDate->diff($now)->days;

        if ($totalDuration === 0) {
            return true;
        }

        $expectedCompletion = ($elapsedDuration / $totalDuration) * 100;

        // Allow 15% tolerance
        return $this->completionPercentage >= ($expectedCompletion - 15);
    }

    /**
     * Get count of linked controls
     * Data Reuse: Control coverage metric
     */
    #[Groups(['treatment_plan:read'])]
    public function getControlCount(): int
    {
        return $this->getControls()->count();
    }

    /**
     * Get responsible person's name (effective: User → Person → null).
     * Data Reuse: Quick display for serialization / PDF templates.
     */
    #[Groups(['treatment_plan:read'])]
    public function getResponsiblePersonName(): ?string
    {
        return $this->getEffectiveResponsiblePerson();
    }

    /**
     * Check if treatment plan has started
     */
    #[Groups(['treatment_plan:read'])]
    public function hasStarted(): bool
    {
        return $this->startDate instanceof DateTimeInterface && $this->startDate <= new DateTime();
    }

    /**
     * Check if treatment plan is complete
     */
    #[Groups(['treatment_plan:read'])]
    public function isComplete(): bool
    {
        return $this->status === 'completed' && $this->actualCompletionDate instanceof DateTimeInterface;
    }

    /**
     * @return Collection<int, Document>
     */
    public function getEvidenceDocuments(): Collection
    {
        return $this->evidenceDocuments;
    }

    public function addEvidenceDocument(Document $document): static
    {
        if (!$this->evidenceDocuments->contains($document)) {
            $this->evidenceDocuments->add($document);
        }
        return $this;
    }

    public function removeEvidenceDocument(Document $document): static
    {
        $this->evidenceDocuments->removeElement($document);
        return $this;
    }

    public function getLockVersion(): int
    {
        return $this->lockVersion;
    }
}
