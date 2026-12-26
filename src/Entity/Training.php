<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\OnlyCalledFrom;
use App\Util\ImmutableDate;
use App\Attribute\PersonalDataResource;
use DateTimeInterface;
use DateTimeImmutable;
use App\Entity\Person;
use App\Entity\Tenant;
use App\Service\OwnerResolver;
use ApiPlatform\Doctrine\Orm\Filter\DateFilter;
use ApiPlatform\Doctrine\Orm\Filter\ExactFilter;
use ApiPlatform\Doctrine\Orm\Filter\PartialSearchFilter;
use ApiPlatform\Doctrine\Orm\Filter\SortFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\Metadata\Delete;
use App\Enum\TrainingStatus;
use App\Attribute\RequiresModule;
use App\Repository\TrainingRepository;
use App\State\TenantAwareStateProcessor;
use App\Validator\Constraint\SameTenantOwner;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\MaxDepth;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Serializer\Attribute\SerializedName;
use App\Attribute\ApiReadOnlyEvidence;

#[ORM\Entity(repositoryClass: TrainingRepository::class)]
#[ORM\Index(name: 'idx_training_type', columns: ['training_type'])]
#[ORM\Index(name: 'idx_training_status', columns: ['status'])]
#[ORM\Index(name: 'idx_training_scheduled_date', columns: ['scheduled_date'])]
#[RequiresModule('training')]
// S39: participant lists and free-text feedback name people (GDPR Art. 5 (1) c, 25).
#[PersonalDataResource(fields: ['participants', 'feedback'])]
#[ApiResource(
    operations: [
        new Get(
            description: 'Retrieve a specific security awareness training by ID',
            security: "is_granted('API_VIEW', object)"
        ),
        new GetCollection(
            description: 'Retrieve the collection of security awareness trainings with filtering by type, status, and date',
            security: "is_granted('ROLE_USER')",
            parameters: [
                'title' => new QueryParameter(filter: new PartialSearchFilter()),
                'trainingType' => new QueryParameter(filter: new ExactFilter()),
                'status' => new QueryParameter(filter: new ExactFilter()),
                'mandatory' => new QueryParameter(filter: new ExactFilter(), schema: ['type' => 'boolean'], castToArray: false, castToNativeType: true),
                'scheduledDate' => new QueryParameter(filter: new DateFilter()),
                'completionDate' => new QueryParameter(filter: new DateFilter()),
                'order[:property]' => new QueryParameter(filter: new SortFilter(), properties: ['scheduledDate', 'status'], castToArray: false),
            ],
        ),
        new Post(
            description: 'Create a new security awareness training event',
            securityPostDenormalize: "is_granted('API_CREATE', object)"
        ),
        new Put(
            description: 'Update an existing training event',
            security: "is_granted('API_EDIT', object)"
        ),
        new Delete(
            description: 'Delete a training event (Admin only)',
            security: "is_granted('API_DELETE', object)"
        ),
    ],
    normalizationContext: ['groups' => ['training:read']],
    denormalizationContext: ['groups' => ['training:write']],
    processor: TenantAwareStateProcessor::class
)]
class Training
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['training:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Groups(['training:read', 'training:write'])]
    #[Assert\NotBlank(message: 'training.validation.title_required')]
    #[Assert\Length(max: 255, maxMessage: 'training.validation.title_max_length')]
    private ?string $title = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['training:read', 'training:write'])]
    private ?string $description = null;

    #[ORM\Column(length: 100)]
    #[Groups(['training:read', 'training:write'])]
    #[Assert\NotBlank(message: 'training.validation.training_type_required')]
    #[Assert\Length(max: 100, maxMessage: 'training.validation.training_type_max_length')]
    #[Assert\Choice(choices: [
        'security_awareness', 'technical', 'compliance', 'emergency_drill', 'phishing_simulation', 'data_protection',
        'cyber_security', 'other',
    ])]
    private ?string $trainingType = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Groups(['training:read', 'training:write'])]
    #[Assert\NotNull(message: 'training.validation.scheduled_date_required')]
    private ?DateTimeImmutable $scheduledDate = null;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    #[Groups(['training:read', 'training:write'])]
    #[Assert\Positive(message: 'training.validation.duration_positive')]
    private ?int $durationMinutes = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['training:read', 'training:write'])]
    private ?string $targetAudience = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['training:read', 'training:write'])]
    private ?string $participants = null;

    /**
     * AttendeeCount derived from participants Collection.
     *
     * Legacy stored column kept for backwards compatibility with historical
     * imports (pre-structured free-text trainings carry a manually-set integer
     * here). New code MUST NOT rely on this directly — use
     * {@see Training::getAttendeeCount()} which returns the canonical
     * derived value (count of {@see TrainingParticipation} rows for this
     * training). The legacy stored value is returned only when no
     * structured TrainingParticipation rows exist, so old migration data
     * remains visible.
     */
    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    #[Groups(['training:read'])]
    #[Assert\PositiveOrZero(message: 'training.validation.attendee_count_positive')]
    private ?int $attendeeCount = 0;

    #[ORM\Column(length: 50, nullable: true)]
    #[Groups(['training:read', 'training:write'])]
    #[Assert\Choice(
        choices: ['in_person', 'online_live', 'e_learning', 'hybrid', 'workshop'],
        message: 'training.validation.delivery_method_invalid'
    )]
    private ?string $deliveryMethod = null;

    #[ORM\Column(type: Types::BOOLEAN)]
    #[Groups(['training:read', 'training:write'])]
    private bool $mandatory = false;

    #[ORM\Column(length: 50)]
    #[Groups(['training:read'])]
    #[Assert\NotBlank(message: 'training.validation.status_required')]
    #[Assert\Choice(
        choices: ['planned', 'scheduled', 'in_progress', 'completed', 'cancelled'],
        message: 'training.validation.status_invalid'
    )]
    private string $status = 'planned';

    /**
     * Optimistic-locking version field for Symfony Workflow / LifecycleService.
     * Required for safe concurrent status-transitions on training_lifecycle.
     */
    #[ORM\Version]
    #[ORM\Column(name: 'lock_version', type: 'integer', options: ['default' => 0])]
    private int $lockVersion = 0;

    /**
     * File-Upload statt Freitext-Pfade.
     *
     * Legacy free-text column retained for already-migrated data (URLs /
     * descriptive paragraphs). New uploads land in {@see $materialFiles}
     * via the FileType form widget; this column stays read-only on the
     * Twig show-page for historical content.
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['training:read', 'training:write'])]
    private ?string $materials = null;

    /**
     * File-Upload statt Freitext-Pfade.
     *
     * Structured list of uploaded training material files. Each entry is
     * an associative array with the keys:
     *   - `filename` (safe-renamed on disk)
     *   - `originalName` (client-supplied display name)
     *   - `mimeType`
     *   - `size` (bytes)
     *   - `uploadedAt` (ISO-8601 string)
     * Files live under `var/uploads/training-materials/` (ProtectedUploads). Validation
     * flows through {@see FileUploadSecurityService::validateUploadedFile()}
     * (MIME / magic-byte / extension / size whitelist).
     *
     * Persisted JSON: legacy rows may lack keys, hence the optional shape keys.
     *
     * @var array<int, array{filename?: string, originalName?: string, mimeType?: string, size?: int, uploadedAt?: string}>|null
     */
    #[ORM\Column(name: 'material_files', type: Types::JSON, nullable: true)]
    #[Groups(['training:read'])]
    private ?array $materialFiles = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['training:read', 'training:write'])]
    private ?string $feedback = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Groups(['training:read'])]
    #[ApiReadOnlyEvidence('lifecycle step complete (S22)')]
    private ?DateTimeImmutable $completionDate = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Groups(['training:read'])]
    private ?DateTimeImmutable $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['training:read'])]
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * @var Collection<int, Control>
     */
    #[ORM\ManyToMany(targetEntity: Control::class, inversedBy: 'trainings')]
    #[ORM\JoinTable(name: 'training_control')]
    #[Groups(['training:read'])]
    #[MaxDepth(1)]
    private Collection $coveredControls;

    /**
     * @var Collection<int, ComplianceRequirement>
     * Training ↔ ComplianceRequirement relationship for compliance training tracking
     */
    #[ORM\ManyToMany(targetEntity: ComplianceRequirement::class, inversedBy: 'trainings')]
    #[ORM\JoinTable(name: 'training_compliance_requirement')]
    #[Groups(['training:read'])]
    #[MaxDepth(1)]
    private Collection $complianceRequirements;


    /**
     * ISO 27001 §7.3 Awareness — programme classification for reporting
     * Values: awareness | role_specific | management | onboarding | compliance_specific | technical | regulatory_required
     */
    #[ORM\Column(length: 50, nullable: true)]
    #[Groups(['training:read', 'training:write'])]
    private ?string $programType = null;

    /**
     * Awareness-Recurrence.
     *
     * ISO 27001 A.6.3 expects awareness training to recur on a defined
     * cadence (typically annually). This integer holds the cadence in
     * months. NULL = one-off event. Typical values: 12 (annual), 6
     * (semi-annual), 3 (quarterly). The deadline source
     * TrainingRefreshSource reminds the trainer when the next session is due
     * (scheduled date, else {@see $lastReminderSentAt}, plus the cadence).
     */
    #[ORM\Column(name: 'recurrence_months', type: Types::INTEGER, nullable: true)]
    #[Groups(['training:read', 'training:write'])]
    private ?int $recurrenceMonths = null;

    /**
     * Last reminder timestamp.
     *
     * Kept from the former reminder cron; base date for the next session
     * when the training has no scheduled date.
     */
    #[ORM\Column(name: 'last_reminder_sent_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['training:read'])]
    private ?DateTimeImmutable $lastReminderSentAt = null;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?Tenant $tenant = null;

    /**
     * Pattern A dual-state: structured participants as
     * application Users. Persisting Users here triggers TrainingParticipation
     * row creation in TrainingController so the audit-trail (ISO 27001 §7.3)
     * stays intact. Legacy `participants` Textarea remains for migration
     * display only.
     *
     * NOTE: this collection is *transient* on the form — it is NOT a Doctrine
     * association on its own. We re-use the existing TrainingParticipation
     * entity as the canonical M:N link; this property is a UI convenience
     * for the multi-select. The setter is therefore a noop persistance-wise
     * (data lives in TrainingParticipation rows).
     *
     * @var Collection<int, User>
     */
    #[SameTenantOwner]
    private ?Collection $participantUsers = null;

    /**
     * AttendeeCount derived from participants Collection.
     *
     * Doctrine-managed inverse-side OneToMany to TrainingParticipation. This
     * is the canonical M:N link Training x User (the transient
     * `$participantUsers` above is a UI convenience for the multi-select
     * widget only). {@see Training::getAttendeeCount()} derives its return
     * value from `count($this->participations)` — Doctrine's lazy
     * `ExtraLazy` fetch issues a single COUNT(*) query rather than
     * hydrating all rows.
     *
     * @var Collection<int, TrainingParticipation>
     */
    #[ORM\OneToMany(mappedBy: 'training', targetEntity: TrainingParticipation::class, fetch: 'EXTRA_LAZY')]
    private Collection $participations;

    public function __construct()
    {
        $this->coveredControls = new ArrayCollection();
        $this->complianceRequirements = new ArrayCollection();
        $this->trainerDeputyPersons = new ArrayCollection();
        $this->participantUsers = new ArrayCollection();
        $this->participations = new ArrayCollection();
        $this->createdAt = new DateTimeImmutable();
    }

    /** @return Collection<int, TrainingParticipation> */
    public function getParticipations(): Collection
    {
        // Doctrine bypasses __construct() on hydration; lazy-init keeps
        // reflection-based readers (AuditLogger, serializer) safe. PHPStan only
        // sees the constructor initialising the property, hence the ignore.
        // @phpstan-ignore nullCoalesce.initializedProperty (uninitialised when __construct() is bypassed)
        return $this->participations ??= new ArrayCollection();
    }

    /** @return Collection<int, User> */
    public function getParticipantUsers(): Collection
    {
        // Doctrine bypasses __construct() on hydration; lazy-init keeps
        // AuditLogger and other reflection-based readers safe.
        return $this->participantUsers ??= new ArrayCollection();
    }

    /**
     * @param iterable<User> $users
     */
    public function setParticipantUsers(iterable $users): static
    {
        $this->participantUsers = new ArrayCollection();
        foreach ($users as $user) {
            $this->getParticipantUsers()->add($user);
        }
        return $this;
    }

    public function addParticipantUser(User $user): static
    {
        if (!$this->getParticipantUsers()->contains($user)) {
            $this->getParticipantUsers()->add($user);
        }
        return $this;
    }

    public function removeParticipantUser(User $user): static
    {
        $this->getParticipantUsers()->removeElement($user);
        return $this;
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getTrainingType(): ?string
    {
        return $this->trainingType;
    }

    public function setTrainingType(?string $trainingType): static
    {
        $this->trainingType = $trainingType;
        return $this;
    }

    public function getScheduledDate(): ?DateTimeImmutable
    {
        return $this->scheduledDate;
    }

    public function setScheduledDate(?DateTimeInterface $scheduledDate): static
    {
        $this->scheduledDate = ImmutableDate::of($scheduledDate);
        return $this;
    }

    public function getDurationMinutes(): ?int
    {
        return $this->durationMinutes;
    }

    public function setDurationMinutes(?int $durationMinutes): static
    {
        $this->durationMinutes = $durationMinutes;
        return $this;
    }

    public function getTargetAudience(): ?string
    {
        return $this->targetAudience;
    }

    public function setTargetAudience(?string $targetAudience): static
    {
        $this->targetAudience = $targetAudience;
        return $this;
    }

    public function getParticipants(): ?string
    {
        return $this->participants;
    }

    public function setParticipants(?string $participants): static
    {
        $this->participants = $participants;
        return $this;
    }

    /**
     * AttendeeCount derived from participants Collection.
     *
     * Canonical attendee count = number of {@see TrainingParticipation}
     * rows for this training. Falls back to the legacy stored column when
     * no structured rows exist (pre-structured import data). Doctrine's
     * EXTRA_LAZY fetch on $participations makes `->count()` a single
     * COUNT(*) query, so this getter is safe for use in list templates.
     *
     * Marked with the API-Platform read group so the JSON API surfaces
     * the derived value, not the legacy column.
     */
    #[Groups(['training:read'])]
    public function getAttendeeCount(): ?int
    {
        $derived = $this->getParticipations()->count();
        if ($derived > 0) {
            return $derived;
        }
        // No structured participation rows yet — surface the legacy stored
        // value so historical migrations stay readable.
        return $this->attendeeCount;
    }

    /**
     * Kept for migration backfills only.
     *
     * @internal Production code MUST derive the value from
     * {@see Training::$participations}. This setter survives only so
     * fixtures / data-import commands can hydrate pre-structured records.
     */
    public function setAttendeeCount(?int $attendeeCount): static
    {
        $this->attendeeCount = $attendeeCount;
        return $this;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    #[OnlyCalledFrom(preset: OnlyCalledFrom::LIFECYCLE)]
    public function setStatus(TrainingStatus|string $status): static
    {
        // Accept both enum and string so new code can pass the typed enum
        // while existing string-passing callers keep working unchanged.
        $this->status = is_string($status) ? $status : $status->value;
        return $this;
    }

    /** Typed status surface for enum-aware code. */
    public function getStatusEnum(): ?TrainingStatus
    {
        return TrainingStatus::tryFrom($this->status);
    }

    public function getDeliveryMethod(): ?string
    {
        return $this->deliveryMethod;
    }

    public function setDeliveryMethod(?string $deliveryMethod): static
    {
        $this->deliveryMethod = $deliveryMethod;
        return $this;
    }

    public function isMandatory(): bool
    {
        return $this->mandatory;
    }

    public function setMandatory(bool $mandatory): static
    {
        $this->mandatory = $mandatory;
        return $this;
    }

    public function getMaterials(): ?string
    {
        return $this->materials;
    }

    public function setMaterials(?string $materials): static
    {
        $this->materials = $materials;
        return $this;
    }

    /**
     * File-Upload statt Freitext-Pfade.
     *
     * @return array<int, array{filename?: string, originalName?: string, mimeType?: string, size?: int, uploadedAt?: string}>
     */
    public function getMaterialFiles(): array
    {
        return $this->materialFiles ?? [];
    }

    /**
     * @param array<int, array{filename?: string, originalName?: string, mimeType?: string, size?: int, uploadedAt?: string}>|null $materialFiles
     */
    public function setMaterialFiles(?array $materialFiles): static
    {
        $this->materialFiles = $materialFiles === null || $materialFiles === [] ? null : array_values($materialFiles);
        return $this;
    }

    /**
     * Append a single material-file metadata entry. Caller is responsible
     * for moving the physical file to `var/uploads/training-materials/` (ProtectedUploads)
     * and producing the metadata array.
     *
     * @param array{filename?: string, originalName?: string, mimeType?: string, size?: int, uploadedAt?: string} $entry
     */
    public function addMaterialFile(array $entry): static
    {
        $current = $this->materialFiles ?? [];
        $current[] = $entry;
        $this->materialFiles = $current;
        return $this;
    }

    /**
     * Remove a material-file metadata entry by its on-disk filename. Returns
     * the removed entry or null when no match. Caller is responsible for
     * unlinking the physical file.
     *
     * @return array{filename?: string, originalName?: string, mimeType?: string, size?: int, uploadedAt?: string}|null
     */
    public function removeMaterialFileByFilename(string $filename): ?array
    {
        if ($this->materialFiles === null) {
            return null;
        }
        foreach ($this->materialFiles as $idx => $entry) {
            if (($entry['filename'] ?? null) === $filename) {
                $removed = $entry;
                unset($this->materialFiles[$idx]);
                $this->materialFiles = $this->materialFiles === [] ? null : array_values($this->materialFiles);
                return $removed;
            }
        }
        return null;
    }

    public function getFeedback(): ?string
    {
        return $this->feedback;
    }

    public function setFeedback(?string $feedback): static
    {
        $this->feedback = $feedback;
        return $this;
    }

    public function getCompletionDate(): ?DateTimeImmutable
    {
        return $this->completionDate;
    }

    public function setCompletionDate(?DateTimeInterface $completionDate): static
    {
        $this->completionDate = ImmutableDate::of($completionDate);
        return $this;
    }

    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(?DateTimeInterface $createdAt): static
    {
        $this->createdAt = ImmutableDate::of($createdAt);
        return $this;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(?DateTimeInterface $updatedAt): static
    {
        $this->updatedAt = ImmutableDate::of($updatedAt);
        return $this;
    }

    /**
     * @return Collection<int, Control>
     */
    public function getCoveredControls(): Collection
    {
        return $this->coveredControls;
    }

    public function addCoveredControl(Control $control): static
    {
        if (!$this->coveredControls->contains($control)) {
            $this->coveredControls->add($control);
        }
        return $this;
    }

    public function removeCoveredControl(Control $control): static
    {
        $this->coveredControls->removeElement($control);
        return $this;
    }

    /**
     * Get count of ISO 27001 controls covered
     * Data Reuse: Shows training impact on compliance
     */
    #[Groups(['training:read'])]
    public function getControlCoverageCount(): int
    {
        return $this->coveredControls->count();
    }

    /**
     * Calculate training effectiveness based on control implementation
     * Data Reuse: Training completion should correlate with control implementation
     */
    #[Groups(['training:read'])]
    public function getTrainingEffectiveness(): ?float
    {
        if ($this->status !== 'completed' || $this->coveredControls->isEmpty()) {
            return null; // Cannot measure until training completed
        }

        $totalImplementation = 0;
        foreach ($this->coveredControls as $coveredControl) {
            $totalImplementation += $coveredControl->getImplementationPercentage() ?? 0;
        }

        return round($totalImplementation / $this->coveredControls->count(), 2);
    }

    /**
     * Get list of control categories covered
     * Data Reuse: Shows training scope
     */
    #[Groups(['training:read'])]
    public function getCoveredCategories(): array
    {
        $categories = [];
        foreach ($this->coveredControls as $coveredControl) {
            $category = $coveredControl->getCategory();
            if (!in_array($category, $categories)) {
                $categories[] = $category;
            }
        }
        return $categories;
    }

    /**
     * Check if training addresses high-priority controls
     * Data Reuse: Links training to critical security areas
     */
    #[Groups(['training:read'])]
    public function hasCriticalControls(): bool
    {
        foreach ($this->coveredControls as $coveredControl) {
            if (!$coveredControl->isApplicable() || $coveredControl->getImplementationPercentage() < 50) {
                return true; // Training addresses controls that need attention
            }
        }
        return false;
    }

    /**
     * @return Collection<int, ComplianceRequirement>
     */
    public function getComplianceRequirements(): Collection
    {
        return $this->complianceRequirements;
    }

    public function addComplianceRequirement(ComplianceRequirement $complianceRequirement): static
    {
        if (!$this->complianceRequirements->contains($complianceRequirement)) {
            $this->complianceRequirements->add($complianceRequirement);
        }
        return $this;
    }

    public function removeComplianceRequirement(ComplianceRequirement $complianceRequirement): static
    {
        $this->complianceRequirements->removeElement($complianceRequirement);
        return $this;
    }

    /**
     * Get count of compliance requirements covered
     * Data Reuse: Shows training impact on regulatory compliance
     */
    #[Groups(['training:read'])]
    public function getComplianceRequirementCount(): int
    {
        return $this->complianceRequirements->count();
    }

    /**
     * Get list of compliance frameworks covered
     * Data Reuse: Shows training scope across regulations
     */
    #[Groups(['training:read'])]
    public function getCoveredFrameworks(): array
    {
        $frameworkNames = [];
        foreach ($this->complianceRequirements as $complianceRequirement) {
            $framework = $complianceRequirement->getFramework();
            if ($framework) {
                $name = $framework->getName();
                if ($name && !in_array($name, $frameworkNames)) {
                    $frameworkNames[] = $name;
                }
            }
        }
        return $frameworkNames;
    }

    /**
     * Check if training fulfills specific compliance framework
     * Data Reuse: Validates training coverage for certifications
     *
     * Note: No Groups annotation - method takes parameter, not suitable for API serialization
     */
    public function coversFramework(string $frameworkName): bool
    {
        foreach ($this->complianceRequirements as $complianceRequirement) {
            $framework = $complianceRequirement->getFramework();
            if ($framework && $framework->getName() === $frameworkName) {
                return true;
            }
        }
        return false;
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
     * Pattern A dual-state: preferred structured owner. Falls back to string trainer.
     */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'trainer_user_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    #[Groups(['training:read', 'training:write'])]
    #[SameTenantOwner]
    private ?User $trainerUser = null;

    #[ORM\ManyToOne(targetEntity: Person::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    #[Groups(['training:read', 'training:write'])]
    #[SameTenantOwner]
    private ?Person $trainerPerson = null;

    /** @var Collection<int, Person> */
    #[Groups(['training:read', 'training:write'])]
    #[ORM\ManyToMany(targetEntity: Person::class)]
    #[ORM\JoinTable(name: 'training_trainer_deputies')]
    #[ORM\JoinColumn(name: 'training_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'person_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[SameTenantOwner]
    private Collection $trainerDeputyPersons;

    public function getTrainerUser(): ?User
    {
        return $this->trainerUser;
    }

    public function setTrainerUser(?User $trainerUser): static
    {
        $this->trainerUser = $trainerUser;
        return $this;
    }

    public function getTrainerPerson(): ?Person
    {
        return $this->trainerPerson;
    }

    public function setTrainerPerson(?Person $trainerPerson): static
    {
        $this->trainerPerson = $trainerPerson;
        return $this;
    }

    /** @return Collection<int, Person> */
    public function getTrainerDeputyPersons(): Collection
    {
        return $this->trainerDeputyPersons;
    }

    public function addTrainerDeputyPerson(Person $person): static
    {
        if (!$this->trainerDeputyPersons->contains($person)) {
            $this->trainerDeputyPersons->add($person);
        }
        return $this;
    }

    public function removeTrainerDeputyPerson(Person $person): static
    {
        $this->trainerDeputyPersons->removeElement($person);
        return $this;
    }

    /**
     * Effective trainer: prefer trainerUser.fullName, then trainerPerson.
     */
    #[Groups(['training:read'])]
    #[SerializedName('trainer')]
    public function getEffectiveTrainer(): ?string
    {
        return OwnerResolver::resolveEffective($this->trainerUser, $this->trainerPerson);
    }

    /** @return list<string> */
    public function getAllTrainerOwners(): array
    {
        return OwnerResolver::resolveAll($this->trainerUser, $this->trainerPerson, $this->trainerDeputyPersons);
    }

    public function getProgramType(): ?string
    {
        return $this->programType;
    }

    public function setProgramType(?string $programType): static
    {
        $this->programType = $programType;
        return $this;
    }

    public function getLockVersion(): int
    {
        return $this->lockVersion;
    }

    // ── C3-02 (S14 Cluster C) — Recurrence + reminder timestamp ────────

    public function getRecurrenceMonths(): ?int
    {
        return $this->recurrenceMonths;
    }

    public function setRecurrenceMonths(?int $recurrenceMonths): static
    {
        if ($recurrenceMonths !== null && $recurrenceMonths < 1) {
            $recurrenceMonths = null;
        }
        $this->recurrenceMonths = $recurrenceMonths;
        return $this;
    }

    public function getLastReminderSentAt(): ?DateTimeImmutable
    {
        return $this->lastReminderSentAt;
    }

    public function setLastReminderSentAt(?DateTimeInterface $lastReminderSentAt): static
    {
        $this->lastReminderSentAt = ImmutableDate::of($lastReminderSentAt);
        return $this;
    }
}
