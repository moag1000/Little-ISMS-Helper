<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\DateFilter;
use ApiPlatform\Doctrine\Orm\Filter\ExactFilter;
use ApiPlatform\Doctrine\Orm\Filter\PartialSearchFilter;
use ApiPlatform\Doctrine\Orm\Filter\SortFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\Metadata\QueryParameter;
use App\Attribute\ApiReadOnlyEvidence;
use App\Util\ImmutableDate;
use App\Attribute\ModuleField;
use App\Entity\Trait\ControlResponsiblePersonTrait;
use App\Entity\Trait\VersionedTrait;
use App\Repository\ControlRepository;
use App\State\TenantAwareStateProcessor;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\MaxDepth;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ControlRepository::class), \App\Attribute\ResponsibilityGrantsAuthority]
#[ORM\Index(name: 'idx_control_control_id', columns: ['control_id'])]
#[ORM\Index(name: 'idx_control_category', columns: ['category'])]
#[ORM\Index(name: 'idx_control_impl_status', columns: ['implementation_status'])]
#[ORM\Index(name: 'idx_control_target_date', columns: ['target_date'])]
#[ORM\Index(name: 'idx_control_applicable', columns: ['applicable'])]
#[ORM\Index(name: 'idx_control_tenant', columns: ['tenant_id'])]
#[ApiResource(
    operations: [
        new Get(
            description: 'Retrieve a specific ISO 27001 control by ID',
            security: "is_granted('view', object)"
        ),
        new GetCollection(
            description: 'Retrieve the collection of ISO 27001 controls with filtering by category, status, and applicability',
            security: "is_granted('ROLE_USER')",
            parameters: [
                'controlId' => new QueryParameter(filter: new ExactFilter()),
                'name' => new QueryParameter(filter: new PartialSearchFilter()),
                'category' => new QueryParameter(filter: new ExactFilter()),
                'implementationStatus' => new QueryParameter(filter: new ExactFilter()),
                'applicable' => new QueryParameter(filter: new ExactFilter(), schema: ['type' => 'boolean'], castToArray: false, castToNativeType: true),
                'targetDate' => new QueryParameter(filter: new DateFilter()),
                'lastReviewDate' => new QueryParameter(filter: new DateFilter()),
                'order[:property]' => new QueryParameter(filter: new SortFilter(), properties: ['controlId', 'category', 'implementationPercentage', 'targetDate'], castToArray: false),
            ],
        ),
        new Post(
            description: 'Create a new control implementation',
            securityPostDenormalize: "is_granted('ROLE_USER')"
        ),
        new Put(
            description: 'Update an existing control implementation status',
            security: "is_granted('edit', object)"
        ),
        new Delete(
            description: 'Delete a control (Admin only)',
            security: "is_granted('delete', object)"
        ),
    ],
    normalizationContext: ['groups' => ['control:read']],
    denormalizationContext: ['groups' => ['control:write']],
    processor: TenantAwareStateProcessor::class
)]
#[ORM\HasLifecycleCallbacks]
class Control
{
    use VersionedTrait;

    use ControlResponsiblePersonTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['control:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['control:read'])]
    private ?Tenant $tenant = null;

    #[ORM\Column(length: 20)]
    #[Groups(['control:read', 'control:write', 'risk:read'])]
    #[Assert\NotBlank(message: 'control.validation.control_id_required')]
    #[Assert\Length(max: 20, maxMessage: 'control.validation.control_id_max_length')]
    #[Assert\Regex(
        pattern: '/^[A-Z]{0,3}\.?\d+\.\d+(\.\d+){0,2}$/',
        message: 'control.validation.control_id_format'
    )]
    private ?string $controlId = null;

    #[ORM\Column(length: 255)]
    #[Groups(['control:read', 'control:write'])]
    #[Assert\NotBlank(message: 'control.validation.name_required')]
    #[Assert\Length(max: 255, maxMessage: 'control.validation.name_max_length')]
    private ?string $name = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Groups(['control:read', 'control:write'])]
    #[Assert\NotBlank(message: 'control.validation.description_required')]
    private ?string $description = null;

    #[ORM\Column(length: 100)]
    #[Groups(['control:read', 'control:write'])]
    #[Assert\NotBlank(message: 'control.validation.category_required')]
    #[Assert\Length(max: 100, maxMessage: 'control.validation.category_max_length')]
    #[Assert\Choice(choices: ['organizational', 'people', 'physical', 'technological'])]
    private ?string $category = null;

    #[ORM\Column(type: Types::BOOLEAN)]
    #[Groups(['control:read', 'control:write'])]
    #[Assert\NotNull(message: 'control.validation.applicable_required')]
    private ?bool $applicable = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['control:read', 'control:write'])]
    private ?string $justification = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['control:read', 'control:write'])]
    private ?string $implementationNotes = null;

    // Feeds the requirement fulfilment (FulfillmentRuleEngine::controlValue): set in the control
    // form / SoA by a person, never by an API client or the assistant (S11).
    #[ORM\Column(length: 50)]
    #[Groups(['control:read']), ApiReadOnlyEvidence('control form / SoA / reviewed bulk import (feeds requirement fulfilment)', importable: true)]
    #[Assert\NotBlank(message: 'control.validation.implementation_status_required')]
    #[Assert\Choice(
        choices: ['not_started', 'planned', 'in_progress', 'implemented', 'verified'],
        message: 'control.validation.implementation_status_invalid'
    )]
    private ?string $implementationStatus = 'not_started';

    /**
     * MRIS-Klassifikation gemäß Peddi (2026), MRIS v1.5 Anhang A.
     * S = Standfest, T = Teilweise degradiert, R = Reine Reibung, N = Nicht betroffen.
     * Quellenangabe (CC BY 4.0): Peddi, R. (2026). MRIS — Mythos-resistente Informationssicherheit, v1.5.
     */
    #[ORM\Column(length: 20, nullable: true)]
    #[Groups(['control:read', 'control:write'])]
    #[Assert\Choice(
        choices: [null, 'standfest', 'degradiert', 'reibung', 'nicht_betroffen'],
        message: 'control.validation.mythos_resilience_invalid'
    )]
    private ?string $mythosResilience = null;

    /**
     * @var array<int, string>|null Liste der flankierenden MHC-IDs (z. B. ["MHC-04","MHC-05"]).
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['control:read', 'control:write'])]
    private ?array $mythosFlankingMhcs = null;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    #[Groups(['control:read']), ApiReadOnlyEvidence('control form / SoA / reviewed bulk import (feeds requirement fulfilment)', importable: true)]
    #[Assert\Range(
        notInRangeMessage: 'control.validation.implementation_percentage_range',
        min: 0,
        max: 100
    )]
    private ?int $implementationPercentage = 0;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Groups(['control:read', 'control:write'])]
    private ?DateTimeImmutable $targetDate = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Groups(['control:read'])]
    #[ApiReadOnlyEvidence('"Review bestätigen" (S22)')]
    private ?DateTimeImmutable $lastReviewDate = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Groups(['control:read', 'control:write'])]
    private ?DateTimeImmutable $nextReviewDate = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Groups(['control:read'])]
    private ?DateTimeImmutable $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['control:read'])]
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * @var Collection<int, Risk>
     */
    #[ORM\ManyToMany(targetEntity: Risk::class, inversedBy: 'controls')]
    #[Groups(['control:read'])]
    #[MaxDepth(1)]
    private Collection $risks;

    /**
     * @var Collection<int, Incident>
     */
    #[ORM\ManyToMany(targetEntity: Incident::class, mappedBy: 'relatedControls')]
    #[Groups(['control:read'])]
    #[MaxDepth(1)]
    private Collection $incidents;

    /**
     * @var Collection<int, Asset>
     */
    #[ORM\ManyToMany(targetEntity: Asset::class, inversedBy: 'protectingControls')]
    #[ORM\JoinTable(name: 'control_asset')]
    #[Groups(['control:read'])]
    #[MaxDepth(1)]
    private Collection $protectedAssets;

    /**
     * @var Collection<int, Training>
     */
    #[ORM\ManyToMany(targetEntity: Training::class, mappedBy: 'coveredControls')]
    #[Groups(['control:read'])]
    #[MaxDepth(1)]
    private Collection $trainings;

    /**
     * Evidence documents linked to this control (ISO 27001 Clause 7.5).
     *
     * @var Collection<int, Document>
     */
    #[ORM\ManyToMany(targetEntity: Document::class)]
    #[ORM\JoinTable(
        name: 'control_evidence',
        joinColumns: [new ORM\JoinColumn(onDelete: 'CASCADE')],
        inverseJoinColumns: [new ORM\JoinColumn(onDelete: 'CASCADE')]
    )]
    #[Groups(['control:read'])]
    #[MaxDepth(1)]
    private Collection $evidenceDocuments;

    public function __construct()
    {
        $this->risks = new ArrayCollection();
        $this->incidents = new ArrayCollection();
        $this->protectedAssets = new ArrayCollection();
        $this->trainings = new ArrayCollection();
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

    public function getControlId(): ?string
    {
        return $this->controlId;
    }

    public function setControlId(?string $controlId): static
    {
        $this->controlId = $controlId;
        return $this;
    }

    /**
     * Alias for getControlId() for backward compatibility
     */
    public function getIsoReference(): ?string
    {
        return $this->getControlId();
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = $name;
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

    public function getCategory(): ?string
    {
        return $this->category;
    }

    public function setCategory(?string $category): static
    {
        $this->category = $category;
        return $this;
    }

    public function isApplicable(): ?bool
    {
        return $this->applicable;
    }

    public function setApplicable(?bool $applicable): static
    {
        $this->applicable = $applicable;
        return $this;
    }

    public function getJustification(): ?string
    {
        return $this->justification;
    }

    public function setJustification(?string $justification): static
    {
        $this->justification = $justification;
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

    public function getImplementationStatus(): ?string
    {
        return $this->implementationStatus;
    }

    public function setImplementationStatus(?string $implementationStatus): static
    {
        $this->implementationStatus = $implementationStatus;
        return $this;
    }

    public function getMythosResilience(): ?string
    {
        return $this->mythosResilience;
    }

    public function setMythosResilience(?string $mythosResilience): static
    {
        $this->mythosResilience = $mythosResilience;
        return $this;
    }

    /**
     * @return array<int, string>|null
     */
    public function getMythosFlankingMhcs(): ?array
    {
        return $this->mythosFlankingMhcs;
    }

    /**
     * @param array<int, string>|null $mythosFlankingMhcs
     */
    public function setMythosFlankingMhcs(?array $mythosFlankingMhcs): static
    {
        $this->mythosFlankingMhcs = $mythosFlankingMhcs;
        return $this;
    }

    public function getImplementationPercentage(): ?int
    {
        return $this->implementationPercentage;
    }

    public function setImplementationPercentage(?int $implementationPercentage): static
    {
        $this->implementationPercentage = $implementationPercentage;
        return $this;
    }

    public function getTargetDate(): ?DateTimeImmutable
    {
        return $this->targetDate;
    }

    public function setTargetDate(?DateTimeInterface $targetDate): static
    {
        $this->targetDate = ImmutableDate::of($targetDate);
        return $this;
    }

    public function getLastReviewDate(): ?DateTimeImmutable
    {
        return $this->lastReviewDate;
    }

    public function setLastReviewDate(?DateTimeInterface $lastReviewDate): static
    {
        $this->lastReviewDate = ImmutableDate::of($lastReviewDate);
        return $this;
    }

    /**
     * Days since lastReviewDate. Positive when in past, negative when future-dated, null when unset.
     */
    public function getDaysSinceLastReview(): ?int
    {
        if (!$this->lastReviewDate instanceof DateTimeInterface) {
            return null;
        }

        $diff = (new DateTimeImmutable())->diff($this->lastReviewDate);

        return $diff->invert ? $diff->days : -$diff->days;
    }

    public function getNextReviewDate(): ?DateTimeImmutable
    {
        return $this->nextReviewDate;
    }

    public function setNextReviewDate(?DateTimeInterface $nextReviewDate): static
    {
        $this->nextReviewDate = ImmutableDate::of($nextReviewDate);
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

    #[ORM\PreUpdate]
    public function setUpdatedAtValue(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    /**
     * @return Collection<int, Risk>
     */
    public function getRisks(): Collection
    {
        return $this->risks;
    }

    public function addRisk(Risk $risk): static
    {
        if (!$this->risks->contains($risk)) {
            $this->risks->add($risk);
        }
        return $this;
    }

    public function removeRisk(Risk $risk): static
    {
        $this->risks->removeElement($risk);
        return $this;
    }

    /**
     * @return Collection<int, Incident>
     */
    public function getIncidents(): Collection
    {
        return $this->incidents;
    }

    public function addIncident(Incident $incident): static
    {
        if (!$this->incidents->contains($incident)) {
            $this->incidents->add($incident);
            $incident->addRelatedControl($this);
        }
        return $this;
    }

    public function removeIncident(Incident $incident): static
    {
        if ($this->incidents->removeElement($incident)) {
            $incident->removeRelatedControl($this);
        }
        return $this;
    }

    /**
     * @return Collection<int, Asset>
     */
    public function getProtectedAssets(): Collection
    {
        return $this->protectedAssets;
    }

    public function addProtectedAsset(Asset $asset): static
    {
        if (!$this->protectedAssets->contains($asset)) {
            $this->protectedAssets->add($asset);
        }
        return $this;
    }

    public function removeProtectedAsset(Asset $asset): static
    {
        $this->protectedAssets->removeElement($asset);
        return $this;
    }

    /**
     * Get total value of protected assets
     * Data Reuse: Aggregates asset CIA values to show control importance
     */
    #[Groups(['control:read'])]
    public function getProtectedAssetValue(): int
    {
        $total = 0;
        foreach ($this->protectedAssets as $protectedAsset) {
            $total += $protectedAsset->getTotalValue();
        }
        return $total;
    }

    /**
     * Get count of high-risk assets protected
     * Data Reuse: Uses Asset risk scoring
     */
    #[Groups(['control:read'])]
    public function getHighRiskAssetCount(): int
    {
        return $this->protectedAssets->filter(fn ($asset): bool => $asset->isHighRisk())->count();
    }

    /**
     * Calculate control effectiveness based on incidents
     * Data Reuse: Compare protected assets' incidents before/after control
     */
    #[Groups(['control:read'])]
    public function getEffectivenessScore(): float
    {
        if ($this->implementationPercentage < 100) {
            return 0; // Not fully implemented yet
        }

        // Count incidents on protected assets after control implementation
        $incidentsAfterControl = 0;
        $implementationDate = $this->lastReviewDate ?? $this->createdAt;

        foreach ($this->protectedAssets as $protectedAsset) {
            foreach ($protectedAsset->getIncidents() as $incident) {
                if ($incident->getDetectedAt() >= $implementationDate) {
                    $incidentsAfterControl++;
                }
            }
        }

        // Fewer incidents = higher effectiveness
        $assetCount = $this->protectedAssets->count();
        if ($assetCount === 0) {
            return 100; // No assets to protect
        }

        // Score: 100 - (incidents per asset * 20)
        $incidentsPerAsset = $incidentsAfterControl / $assetCount;
        return max(0, min(100, 100 - ($incidentsPerAsset * 20)));
    }

    /**
     * Check if control needs review based on recent incidents
     * Data Reuse: Automatic review trigger from incident data
     */
    #[Groups(['control:read'])]
    public function isReviewNeeded(): bool
    {
        // Check if there are recent incidents affecting protected assets
        $threeMonthsAgo = new DateTimeImmutable('-3 months');

        foreach ($this->protectedAssets as $protectedAsset) {
            foreach ($protectedAsset->getIncidents() as $incident) {
                if ($incident->getDetectedAt() >= $threeMonthsAgo) {
                    return true; // Recent incident = needs review
                }
            }
        }
        // Also check regular review schedule
        return $this->nextReviewDate instanceof DateTimeInterface && $this->nextReviewDate < new DateTimeImmutable();
    }

    /**
     * @return Collection<int, Training>
     */
    public function getTrainings(): Collection
    {
        return $this->trainings;
    }

    public function addTraining(Training $training): static
    {
        if (!$this->trainings->contains($training)) {
            $this->trainings->add($training);
            $training->addCoveredControl($this);
        }
        return $this;
    }

    public function removeTraining(Training $training): static
    {
        if ($this->trainings->removeElement($training)) {
            $training->removeCoveredControl($this);
        }
        return $this;
    }

    /**
     * Check if control has adequate training coverage
     * Data Reuse: Training status affects control implementation
     */
    #[Groups(['control:read'])]
    public function hasTrainingCoverage(): bool
    {
        foreach ($this->trainings as $training) {
            if ($training->getStatus() === 'completed') {
                return true;
            }
        }
        return false;
    }

    /**
     * Get training gap analysis
     * Data Reuse: Identifies missing or outdated training
     */
    #[Groups(['control:read'])]
    public function getTrainingStatus(): string
    {
        if ($this->trainings->isEmpty()) {
            return 'no_training';
        }

        $hasCompleted = false;
        $hasPlanned = false;
        $mostRecentDate = null;

        foreach ($this->trainings as $training) {
            if ($training->getStatus() === 'completed') {
                $hasCompleted = true;
                $completionDate = $training->getCompletionDate();
                if ($completionDate && (!$mostRecentDate || $completionDate > $mostRecentDate)) {
                    $mostRecentDate = $completionDate;
                }
            } elseif ($training->getStatus() === 'planned') {
                $hasPlanned = true;
            }
        }

        if ($hasCompleted) {
            // Check if training is outdated (>1 year old)
            $oneYearAgo = new DateTimeImmutable('-1 year');
            if ($mostRecentDate && $mostRecentDate < $oneYearAgo) {
                return 'training_outdated';
            }
            return 'training_current';
        }

        if ($hasPlanned) {
            return 'training_planned';
        }

        return 'training_incomplete';
    }

    /**
     * Flag indicating this control is essential for small businesses (SME/KMU).
     * Derived from the Generic Starter baseline (~31 controls out of 93).
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    #[Groups(['control:read', 'control:write'])]
    private bool $essentialForSmallBusiness = false;

    public function isEssentialForSmallBusiness(): bool
    {
        return $this->essentialForSmallBusiness;
    }

    public function setEssentialForSmallBusiness(bool $essentialForSmallBusiness): static
    {
        $this->essentialForSmallBusiness = $essentialForSmallBusiness;
        return $this;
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

    // ── Effectiveness & Cloud fields ────────────────────────────────

    /**
     * Control effectiveness rating (ISO 27001 §9.1).
     * Values: not_assessed | ineffective | partially_effective | effective | highly_effective
     */
    #[ORM\Column(length: 50, nullable: true)]
    #[Groups(['control:read']), \App\Attribute\ApiReadOnlyEvidence('control form within the derivation rules, effectiveness suggestion (ISO 27001 9.1)')]
    #[Assert\Choice(choices: ['not_assessed', 'ineffective', 'partially_effective', 'effective', 'highly_effective'])]
    private ?string $effectiveness = null;

    /**
     * Control type classification (NIST 800-53).
     * Values: preventive | detective | corrective | deterrent | recovery
     */
    #[ORM\Column(length: 50, nullable: true)]
    #[Groups(['control:read', 'control:write'])]
    #[Assert\Choice(choices: ['preventive', 'detective', 'corrective', 'deterrent', 'recovery'])]
    private ?string $controlType = null;

    /**
     * Degree of automation for this control.
     * Values: manual | semi_automated | fully_automated
     */
    #[ORM\Column(length: 50, nullable: true)]
    #[Groups(['control:read', 'control:write'])]
    #[Assert\Choice(choices: ['manual', 'semi_automated', 'fully_automated'])]
    private ?string $automationLevel = null;

    /**
     * Process-capability maturity level 1-5 (ISO 27017 + ISO 33001).
     */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[Groups(['control:read', 'control:write'])]
    #[Assert\Range(min: 1, max: 5)]
    private ?int $controlMaturity = null;

    /**
     * Date of the most recent effectiveness test.
     */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Groups(['control:read']), \App\Attribute\ApiReadOnlyEvidence('control form, verified corrective action (ISO 27001 9.1)')]
    private ?DateTimeImmutable $lastEffectivenessTest = null;

    /**
     * Planned date for the next effectiveness test.
     */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Groups(['control:read', 'control:write'])]
    private ?DateTimeImmutable $nextEffectivenessTest = null;

    /**
     * Cross-framework references as JSON map.
     * Example: {iso27001: ['A.5.1'], bsi: ['ORP.1.A1'], nist: ['AC-1'], dora: ['Art. 6']}
     *
     * @var array<string, list<string>>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['control:read', 'control:write'])]
    private ?array $frameworkReferences = null;

    // ── Cloud-Security fields (gated 'cloud_security' module) ─────────────────

    /**
     * ISO 27017 cloud-control reference code.
     */
    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['control:read', 'control:write']), ModuleField('cloud_security')]
    private ?string $cloudControlReference = null;

    /**
     * ISO 27018 cloud-privacy reference code.
     */
    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['control:read', 'control:write']), ModuleField('cloud_security')]
    private ?string $cloudPrivacyReference = null;

    /**
     * ISO 27701 PIMS reference code.
     */
    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['control:read', 'control:write']), ModuleField('cloud_security')]
    private ?string $pimsReference = null;

    /**
     * Shared-responsibility model (ISO 27017 §5.1.1).
     * Values: customer | provider | shared
     */
    #[ORM\Column(length: 50, nullable: true)]
    #[Groups(['control:read', 'control:write']), ModuleField('cloud_security')]
    #[Assert\Choice(choices: ['customer', 'provider', 'shared'])]
    private ?string $customerOrProviderResponsibility = null;

    public function getEffectiveness(): ?string
    {
        return $this->effectiveness;
    }

    public function setEffectiveness(?string $effectiveness): static
    {
        $this->effectiveness = $effectiveness;
        return $this;
    }

    public function getControlType(): ?string
    {
        return $this->controlType;
    }

    public function setControlType(?string $controlType): static
    {
        $this->controlType = $controlType;
        return $this;
    }

    public function getAutomationLevel(): ?string
    {
        return $this->automationLevel;
    }

    public function setAutomationLevel(?string $automationLevel): static
    {
        $this->automationLevel = $automationLevel;
        return $this;
    }

    public function getControlMaturity(): ?int
    {
        return $this->controlMaturity;
    }

    public function setControlMaturity(?int $controlMaturity): static
    {
        $this->controlMaturity = $controlMaturity;
        return $this;
    }

    public function getLastEffectivenessTest(): ?DateTimeImmutable
    {
        return $this->lastEffectivenessTest;
    }

    public function setLastEffectivenessTest(?DateTimeImmutable $lastEffectivenessTest): static
    {
        $this->lastEffectivenessTest = $lastEffectivenessTest;
        return $this;
    }

    public function getNextEffectivenessTest(): ?DateTimeImmutable
    {
        return $this->nextEffectivenessTest;
    }

    public function setNextEffectivenessTest(?DateTimeImmutable $nextEffectivenessTest): static
    {
        $this->nextEffectivenessTest = $nextEffectivenessTest;
        return $this;
    }

    /** @return array<string, list<string>>|null */
    public function getFrameworkReferences(): ?array
    {
        return $this->frameworkReferences;
    }

    /** @param array<string, list<string>>|null $frameworkReferences */
    public function setFrameworkReferences(?array $frameworkReferences): static
    {
        $this->frameworkReferences = $frameworkReferences;
        return $this;
    }

    public function getCloudControlReference(): ?string
    {
        return $this->cloudControlReference;
    }

    public function setCloudControlReference(?string $cloudControlReference): static
    {
        $this->cloudControlReference = $cloudControlReference;
        return $this;
    }

    public function getCloudPrivacyReference(): ?string
    {
        return $this->cloudPrivacyReference;
    }

    public function setCloudPrivacyReference(?string $cloudPrivacyReference): static
    {
        $this->cloudPrivacyReference = $cloudPrivacyReference;
        return $this;
    }

    public function getPimsReference(): ?string
    {
        return $this->pimsReference;
    }

    public function setPimsReference(?string $pimsReference): static
    {
        $this->pimsReference = $pimsReference;
        return $this;
    }

    public function getCustomerOrProviderResponsibility(): ?string
    {
        return $this->customerOrProviderResponsibility;
    }

    public function setCustomerOrProviderResponsibility(?string $customerOrProviderResponsibility): static
    {
        $this->customerOrProviderResponsibility = $customerOrProviderResponsibility;
        return $this;
    }

    // ── Evidence-Versioning ────────────────────────────────────────────────

    /**
     * Set to true by EvidenceCascadeInvalidationService when a linked
     * DocumentVersion is superseded by a newer upload. Signals the reviewer
     * queue that this control's evidence needs re-verification.
     * Reset to false when the reviewer marks the reverification task as completed.
     */
    #[ORM\Column(name: 'evidence_outdated', type: Types::BOOLEAN, options: ['default' => false])]
    #[Groups(['control:read'])]
    private bool $evidenceOutdated = false;

    public function isEvidenceOutdated(): bool
    {
        return $this->evidenceOutdated;
    }

    public function setEvidenceOutdated(bool $evidenceOutdated): static
    {
        $this->evidenceOutdated = $evidenceOutdated;
        return $this;
    }

}
