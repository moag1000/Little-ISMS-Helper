<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\ModuleField;
use App\Util\ImmutableDate;
use App\Attribute\OnlyCalledFrom;
use App\Entity\Trait\IsmsScopeTrait;
use DateTimeInterface;
use DateTimeImmutable;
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
use App\Enum\AssetStatus;
use App\Repository\AssetRepository;
use App\Service\OwnerResolver;
use App\State\TenantAwareStateProcessor;
use App\Validator\Constraint\SameTenantOwner;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\MaxDepth;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Component\Serializer\Attribute\SerializedName;
use App\Attribute\ManagerOrResponsibleField;

#[ORM\Entity(repositoryClass: AssetRepository::class)]
#[ORM\Index(name: 'idx_asset_type', columns: ['asset_type'])]
#[ORM\Index(name: 'idx_asset_status', columns: ['status'])]
#[ORM\Index(name: 'idx_asset_created_at', columns: ['created_at'])]
#[ORM\Index(name: 'idx_asset_tenant', columns: ['tenant_id'])]
#[ApiResource(
    operations: [
        new Get(
            description: 'Retrieve a specific asset by ID',
            security: "is_granted('view', object)"
        ),
        new GetCollection(
            description: 'Retrieve the collection of assets with pagination and filtering',
            security: "is_granted('ROLE_USER')",
            parameters: [
                'name' => new QueryParameter(filter: new PartialSearchFilter()),
                'assetType' => new QueryParameter(filter: new ExactFilter()),
                'status' => new QueryParameter(filter: new ExactFilter()),
                'order[:property]' => new QueryParameter(filter: new SortFilter(), properties: ['name', 'assetType', 'createdAt'], castToArray: false),
            ],
        ),
        new Post(
            description: 'Create a new asset with protection requirements',
            securityPostDenormalize: "is_granted('ROLE_USER')"
        ),
        new Put(
            description: 'Update an existing asset',
            security: "is_granted('edit', object)"
        ),
        new Delete(
            description: 'Delete an asset (Admin only)',
            security: "is_granted('delete', object)"
        ),
    ],
    normalizationContext: ['groups' => ['asset:read']],
    denormalizationContext: ['groups' => ['asset:write']],
    processor: TenantAwareStateProcessor::class
)]
class Asset
{
    use IsmsScopeTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['asset:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['asset:read'])]
    private ?Tenant $tenant = null;

    #[ORM\ManyToOne(targetEntity: Location::class, inversedBy: 'assets')]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['asset:read', 'asset:write'])]
    private ?Location $physicalLocation = null;

    #[ORM\Column(length: 255)]
    #[Groups(['asset:read', 'asset:write', 'risk:read'])]
    #[Assert\NotBlank(message: 'asset.validation.name_required')]
    #[Assert\Length(max: 255, maxMessage: 'asset.validation.name_max_length')]
    private ?string $name = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['asset:read', 'asset:write'])]
    private ?string $description = null;

    #[ORM\Column(length: 100)]
    #[Groups(['asset:read', 'asset:write'])]
    #[Assert\NotBlank(message: 'asset.validation.asset_type_required')]
    #[Assert\Length(max: 100, maxMessage: 'asset.validation.asset_type_max_length')]
    #[Assert\Choice(choices: [
        'Information', 'Software', 'Hardware', 'Service', 'Personnel', 'Physical', 'ai_agent', 'information',
        'software', 'hardware', 'service', 'personnel', 'physical',
    ])]
    private ?string $assetType = null;

    /**
     * Tenant-konfigurierbarer Sub-Type. Additiv zu $assetType (Top-Level)
     * — bestehende Daten bleiben unverändert, sub_type ist nullable.
     */
    #[ORM\ManyToOne(targetEntity: AssetSubType::class)]
    #[ORM\JoinColumn(name: 'sub_type_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    #[Groups(['asset:read', 'asset:write'])]
    private ?AssetSubType $subType = null;

    // ── AI-Agent-Inventar (Asset-Subtyp 'ai_agent') ───────────────────────
    // Erfüllt EU AI Act Art. 6/9-16, ISO 42001 Annex A, MRIS MHC-13
    // (Peddi 2026, CC BY 4.0), ISO 27001 A.5.16/A.8.27.

    #[ORM\Column(length: 30, nullable: true)]
    #[Groups(['asset:read', 'asset:write'])]
    #[Assert\Choice(
        choices: [null, 'prohibited', 'high_risk', 'limited_risk', 'minimal_risk'],
        message: 'asset.validation.ai_classification_invalid',
    ), ModuleField('ai_governance')]
    #[ManagerOrResponsibleField('protection need: ISO 27001 A.5.9, A.5.12')]
    private ?string $aiAgentClassification = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['asset:read', 'asset:write']), ModuleField('ai_governance')]
    private ?string $aiAgentPurpose = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['asset:read', 'asset:write']), ModuleField('ai_governance')]
    private ?string $aiAgentDataSources = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['asset:read', 'asset:write']), ModuleField('ai_governance')]
    private ?string $aiAgentOversightMechanism = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['asset:read', 'asset:write']), ModuleField('ai_governance')]
    private ?string $aiAgentProvider = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Groups(['asset:read', 'asset:write']), ModuleField('ai_governance')]
    private ?string $aiAgentModelVersion = null;

    /** @var array<int, string>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['asset:read', 'asset:write']), ModuleField('ai_governance')]
    private ?array $aiAgentCapabilityScope = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['asset:read', 'asset:write']), ModuleField('ai_governance')]
    private ?int $aiAgentThreatModelDocId = null;

    /** @var array<int, string>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['asset:read', 'asset:write']), ModuleField('ai_governance')]
    private ?array $aiAgentExtensionAllowlist = null;

    // Legacy field - kept for backward compatibility
    // @deprecated Use $physicalLocation instead
    #[ORM\Column(length: 100, nullable: true)]
    #[Groups(['asset:read', 'asset:write'])]
    #[Assert\Length(max: 100, maxMessage: 'asset.validation.location_max_length')]
    private ?string $location = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, nullable: true)]
    #[Groups(['asset:read', 'asset:write'])]
    private ?string $acquisitionValue = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, nullable: true)]
    #[Groups(['asset:read', 'asset:write'])]
    private ?string $currentValue = null;

    #[ORM\Column(type: Types::INTEGER)]
    #[Groups(['asset:read', 'asset:write'])]
    #[Assert\NotNull(message: 'asset.validation.confidentiality_required')]
    #[Assert\Range(notInRangeMessage: 'asset.validation.confidentiality_range', min: 1, max: 5)]
    #[ManagerOrResponsibleField('protection need: ISO 27001 A.5.9, A.5.12')]
    private ?int $confidentialityValue = null;

    #[ORM\Column(type: Types::INTEGER)]
    #[Groups(['asset:read', 'asset:write'])]
    #[Assert\NotNull(message: 'asset.validation.integrity_required')]
    #[Assert\Range(notInRangeMessage: 'asset.validation.integrity_range', min: 1, max: 5)]
    #[ManagerOrResponsibleField('protection need: ISO 27001 A.5.9, A.5.12')]
    private ?int $integrityValue = null;

    #[ORM\Column(type: Types::INTEGER)]
    #[Groups(['asset:read', 'asset:write'])]
    #[Assert\NotNull(message: 'asset.validation.availability_required')]
    #[Assert\Range(notInRangeMessage: 'asset.validation.availability_range', min: 1, max: 5)]
    #[ManagerOrResponsibleField('protection need: ISO 27001 A.5.9, A.5.12')]
    private ?int $availabilityValue = null;

    // ISO 27001 Compliance Fields
    //
    // The legacy `monetaryValue` /
    // `monetary_value` column was removed. Asset valuation now lives in the
    // canonical `acquisitionValue` + `currentValue` fields. Legacy column
    // data was backfilled into `current_value` during
    // Version20260612100000_DropAssetMonetaryValue.

    /**
     * Data classification level for the asset.
     * Values: public, internal, confidential, restricted
     */
    #[ORM\Column(length: 50, nullable: true)]
    #[Groups(['asset:read', 'asset:write'])]
    #[Assert\Choice(
        choices: ['public', 'internal', 'confidential', 'restricted'],
        message: 'asset.validation.data_classification_invalid'
    )]
    #[ManagerOrResponsibleField('protection need: ISO 27001 A.5.9, A.5.12')]
    private ?string $dataClassification = null;

    /**
     * TISAX / VDA-ISA 6.0 information classification overlay.
     * Values: public, internal, confidential, strictly_confidential, prototype.
     * Kept separate from dataClassification so the TISAX label does not
     * collide with the ISO-leaning `restricted` vocabulary already in use.
     */
    #[ORM\Column(length: 30, nullable: true)]
    #[Groups(['asset:read', 'asset:write'])]
    #[Assert\Choice(
        choices: ['public', 'internal', 'confidential', 'strictly_confidential', 'prototype'],
        message: 'asset.validation.tisax_classification_invalid'
    ), ModuleField('tisax')]
    #[ManagerOrResponsibleField('protection need: ISO 27001 A.5.9, A.5.12')]
    private ?string $tisaxInformationClassification = null;

    /**
     * Acceptable Use Policy reference or description for this asset.
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['asset:read', 'asset:write'])]
    private ?string $acceptableUsePolicy = null;

    /**
     * Specific handling instructions for this asset (supports Markdown).
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['asset:read', 'asset:write'])]
    private ?string $handlingInstructions = null;

    /**
     * Return date for assets that need to be returned (e.g., leased equipment).
     */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Groups(['asset:read', 'asset:write'])]
    private ?DateTimeImmutable $returnDate = null;

    /**
     * DORA Art. 28 — Register of Information scope flag.
     * When true, this ICT asset is included in the DORA RoI XBRL export
     * as a DORA-scoped ICT asset (Art. 28 ICT-Asset).
     */
    #[ORM\Column(type: Types::BOOLEAN)]
    #[Groups(['asset:read', 'asset:write']), ModuleField('nis2_dora')]
    #[ManagerOrResponsibleField('protection need: ISO 27001 A.5.9, A.5.12')]
    private bool $isDoraRelevant = false;

    #[ORM\Column(length: 50)]
    #[Groups(['asset:read'])]
    #[Assert\NotBlank(message: 'asset.validation.status_required')]
    #[Assert\Choice(
        choices: ['draft', 'active', 'inactive', 'in_use', 'returned', 'retired', 'disposed'],
        message: 'asset.validation.status_invalid'
    )]
    private string $status = 'active';

    /**
     * Optimistic locking version counter.
     * Required by LifecycleService to detect concurrent transition conflicts (HTTP 409).
     *
     * @see LifecycleService::transition()
     */
    #[ORM\Version]
    #[ORM\Column(name: 'lock_version', type: 'integer', options: ['default' => 0])]
    #[Groups(['asset:read'])]
    private int $lockVersion = 0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Groups(['asset:read'])]
    private ?DateTimeImmutable $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['asset:read'])]
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * @var Collection<int, Risk>
     */
    #[ORM\OneToMany(targetEntity: Risk::class, mappedBy: 'asset')]
    #[Groups(['asset:read'])]
    #[MaxDepth(1)]
    private Collection $risks;

    /**
     * @var Collection<int, Incident>
     */
    #[ORM\ManyToMany(targetEntity: Incident::class, mappedBy: 'affectedAssets')]
    #[Groups(['asset:read'])]
    #[MaxDepth(1)]
    private Collection $incidents;

    /**
     * @var Collection<int, Control>
     */
    #[ORM\ManyToMany(targetEntity: Control::class, mappedBy: 'protectedAssets')]
    #[Groups(['asset:read'])]
    #[MaxDepth(1)]
    private Collection $protectingControls;

    /**
     * BSI 3.6: Assets this asset depends on (upstream).
     * Schutzbedarfsvererbung uses Maximumprinzip along this graph.
     *
     * @var Collection<int, Asset>
     */
    #[ORM\ManyToMany(targetEntity: self::class, inversedBy: 'dependentAssets')]
    #[ORM\JoinTable(name: 'asset_dependencies')]
    #[ORM\JoinColumn(name: 'dependent_asset_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'depends_on_asset_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Collection $dependsOn;

    /**
     * @var Collection<int, Asset>
     */
    #[ORM\ManyToMany(targetEntity: self::class, mappedBy: 'dependsOn')]
    private Collection $dependentAssets;

    /**
     * GDPR Art. 30 / DPIA-trigger feedback loop.
     *
     * Inverse side of the M:N relation between processing activities
     * and the assets they touch. The owning side is on
     * {@see ProcessingActivity::$assets}; we only declare the inverse
     * here so that callers can navigate `Asset → ProcessingActivities`
     * (used e.g. in the asset show view's "Privacy / DPIA-Triggers"
     * section). The DPIA-Auto-Suggest listener reads the reverse
     * direction on ProcessingActivity to detect linked confidential /
     * restricted assets.
     *
     * @var Collection<int, ProcessingActivity>
     */
    #[ORM\ManyToMany(targetEntity: ProcessingActivity::class, mappedBy: 'assets')]
    private Collection $processingActivities;

    public function __construct()
    {
        $this->risks = new ArrayCollection();
        $this->incidents = new ArrayCollection();
        $this->protectingControls = new ArrayCollection();
        $this->dependsOn = new ArrayCollection();
        $this->dependentAssets = new ArrayCollection();
        $this->ownerDeputyPersons = new ArrayCollection();
        $this->processingActivities = new ArrayCollection();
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

    public function getAssetType(): ?string
    {
        return $this->assetType;
    }

    public function setAssetType(?string $assetType): static
    {
        $this->assetType = $assetType;
        return $this;
    }

    public function getSubType(): ?AssetSubType
    {
        return $this->subType;
    }

    public function setSubType(?AssetSubType $subType): static
    {
        $this->subType = $subType;
        return $this;
    }

    /**
     * Convenience display: "[Top-Level] → Sub-Type" — falls back to plain top-level.
     */
    public function getTypeDisplay(): string
    {
        if ($this->subType !== null) {
            return sprintf('%s → %s', (string) $this->assetType, $this->subType->getName());
        }
        return (string) $this->assetType;
    }

    public function isAiAgent(): bool
    {
        return $this->assetType === 'ai_agent';
    }

    /**
     * EU AI Act Art. 5: Prohibited AI systems must not be in active operational use.
     * Inactive/retired/disposed status is allowed for Audit-Trail / Archive purposes.
     * Status values: active | inactive | in_use | returned | retired | disposed
     */
    #[Assert\Callback]
    public function validateAiAgentProhibitedStatus(ExecutionContextInterface $context): void
    {
        if ($this->aiAgentClassification === 'prohibited' && $this->status === 'active') {
            $context->buildViolation('asset.validation.ai_prohibited_must_be_inactive')
                ->atPath('status')
                ->addViolation();
        }
    }

    public function getAiAgentClassification(): ?string
    {
        return $this->aiAgentClassification;
    }
    public function setAiAgentClassification(?string $v): static
    {
        $this->aiAgentClassification = $v;
        return $this;
    }

    public function getAiAgentPurpose(): ?string
    {
        return $this->aiAgentPurpose;
    }
    public function setAiAgentPurpose(?string $v): static
    {
        $this->aiAgentPurpose = $v;
        return $this;
    }

    public function getAiAgentDataSources(): ?string
    {
        return $this->aiAgentDataSources;
    }
    public function setAiAgentDataSources(?string $v): static
    {
        $this->aiAgentDataSources = $v;
        return $this;
    }

    public function getAiAgentOversightMechanism(): ?string
    {
        return $this->aiAgentOversightMechanism;
    }
    public function setAiAgentOversightMechanism(?string $v): static
    {
        $this->aiAgentOversightMechanism = $v;
        return $this;
    }

    public function getAiAgentProvider(): ?string
    {
        return $this->aiAgentProvider;
    }
    public function setAiAgentProvider(?string $v): static
    {
        $this->aiAgentProvider = $v;
        return $this;
    }

    public function getAiAgentModelVersion(): ?string
    {
        return $this->aiAgentModelVersion;
    }
    public function setAiAgentModelVersion(?string $v): static
    {
        $this->aiAgentModelVersion = $v;
        return $this;
    }

    /** @return array<int, string>|null */
    public function getAiAgentCapabilityScope(): ?array
    {
        return $this->aiAgentCapabilityScope;
    }
    /** @param array<int, string>|null $v */
    public function setAiAgentCapabilityScope(?array $v): static
    {
        $this->aiAgentCapabilityScope = $v;
        return $this;
    }

    public function getAiAgentThreatModelDocId(): ?int
    {
        return $this->aiAgentThreatModelDocId;
    }
    public function setAiAgentThreatModelDocId(?int $v): static
    {
        $this->aiAgentThreatModelDocId = $v;
        return $this;
    }

    /** @return array<int, string>|null */
    public function getAiAgentExtensionAllowlist(): ?array
    {
        return $this->aiAgentExtensionAllowlist;
    }
    /** @param array<int, string>|null $v */
    public function setAiAgentExtensionAllowlist(?array $v): static
    {
        $this->aiAgentExtensionAllowlist = $v;
        return $this;
    }

    public function getLocation(): ?string
    {
        return $this->location;
    }

    public function setLocation(?string $location): static
    {
        $this->location = $location;
        return $this;
    }

    public function getAcquisitionValue(): ?string
    {
        return $this->acquisitionValue;
    }

    public function setAcquisitionValue(?string $acquisitionValue): static
    {
        $this->acquisitionValue = $acquisitionValue;
        return $this;
    }

    public function getCurrentValue(): ?string
    {
        return $this->currentValue;
    }

    public function setCurrentValue(?string $currentValue): static
    {
        $this->currentValue = $currentValue;
        return $this;
    }

    public function getConfidentialityValue(): ?int
    {
        return $this->confidentialityValue;
    }

    public function setConfidentialityValue(?int $confidentialityValue): static
    {
        $this->confidentialityValue = $confidentialityValue;
        return $this;
    }

    public function getIntegrityValue(): ?int
    {
        return $this->integrityValue;
    }

    public function setIntegrityValue(?int $integrityValue): static
    {
        $this->integrityValue = $integrityValue;
        return $this;
    }

    public function getAvailabilityValue(): ?int
    {
        return $this->availabilityValue;
    }

    public function setAvailabilityValue(?int $availabilityValue): static
    {
        $this->availabilityValue = $availabilityValue;
        return $this;
    }

    public function isDoraRelevant(): bool
    {
        return $this->isDoraRelevant;
    }

    public function setIsDoraRelevant(bool $isDoraRelevant): static
    {
        $this->isDoraRelevant = $isDoraRelevant;
        return $this;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    #[OnlyCalledFrom(preset: OnlyCalledFrom::LIFECYCLE)]
    public function setStatus(AssetStatus|string $status): static
    {
        // Accept both enum and string so new code can pass the typed enum while
        // existing string-passing callers keep working unchanged.
        $this->status = is_string($status) ? $status : $status->value;
        return $this;
    }

    /** Typed status surface for enum-aware code. */
    public function getStatusEnum(): ?AssetStatus
    {
        return AssetStatus::tryFrom($this->status);
    }

    public function getLockVersion(): int
    {
        return $this->lockVersion;
    }

    /**
     * Operationally active = not retired/disposed. Covers active, inactive,
     * in_use, returned. Use this for KPI counts that mean "assets currently
     * in scope" rather than the literal status === 'active' string.
     */
    public function isOperational(): bool
    {
        return !in_array($this->status, ['retired', 'disposed'], true);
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
            $risk->setAsset($this);
        }
        return $this;
    }

    public function removeRisk(Risk $risk): static
    {
        if ($this->risks->removeElement($risk) && $risk->getAsset() === $this) {
            $risk->setAsset(null);
        }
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
            $incident->addAffectedAsset($this);
        }
        return $this;
    }

    public function removeIncident(Incident $incident): static
    {
        if ($this->incidents->removeElement($incident)) {
            $incident->removeAffectedAsset($this);
        }
        return $this;
    }

    /**
     * @return Collection<int, Control>
     */
    public function getProtectingControls(): Collection
    {
        return $this->protectingControls;
    }

    public function addProtectingControl(Control $control): static
    {
        if (!$this->protectingControls->contains($control)) {
            $this->protectingControls->add($control);
            $control->addProtectedAsset($this);
        }
        return $this;
    }

    public function removeProtectingControl(Control $control): static
    {
        if ($this->protectingControls->removeElement($control)) {
            $control->removeProtectedAsset($this);
        }
        return $this;
    }

    #[Groups(['asset:read'])]
    public function getTotalValue(): int
    {
        return max($this->confidentialityValue, $this->integrityValue, $this->availabilityValue);
    }

    // Note: Full risk calculation logic moved to AssetRiskCalculator service (Symfony best practice)
    // Computed properties (riskScore, protectionStatus) are added during serialization via AssetNormalizer

    /**
     * Simple high-risk check for entity filtering
     *
     * This method provides a quick high-risk classification for use in Collection filtering
     * (e.g., Control::getHighRiskAssetCount(), Incident::hasCriticalAssetsAffected()).
     *
     * For full risk score calculation, use AssetRiskCalculator service.
     *
     * Threshold: Total CIA value >= 4 OR has active risks
     */
    public function isHighRisk(): bool
    {
        // High CIA value assets are considered high-risk
        if ($this->getTotalValue() >= 4) {
            return true;
        }

        // Assets with active (not handled — RiskStatus::isHandled()) risks are high-risk
        $activeRisks = $this->risks->filter(fn ($r): bool => $r->getStatus()?->isHandled() !== true)->count();
        return $activeRisks > 0;
    }

    // Getter/Setter for ISO 27001 Compliance Fields
    // (getMonetaryValue/setMonetaryValue removed —
    // see Asset valuation block above.)

    public function getDataClassification(): ?string
    {
        return $this->dataClassification;
    }

    public function setDataClassification(?string $dataClassification): static
    {
        $this->dataClassification = $dataClassification;
        return $this;
    }

    public function getTisaxInformationClassification(): ?string
    {
        return $this->tisaxInformationClassification;
    }

    public function setTisaxInformationClassification(?string $value): static
    {
        $this->tisaxInformationClassification = $value;
        return $this;
    }

    public function getAcceptableUsePolicy(): ?string
    {
        return $this->acceptableUsePolicy;
    }

    public function setAcceptableUsePolicy(?string $acceptableUsePolicy): static
    {
        $this->acceptableUsePolicy = $acceptableUsePolicy;
        return $this;
    }

    public function getHandlingInstructions(): ?string
    {
        return $this->handlingInstructions;
    }

    public function setHandlingInstructions(?string $handlingInstructions): static
    {
        $this->handlingInstructions = $handlingInstructions;
        return $this;
    }

    public function getReturnDate(): ?DateTimeImmutable
    {
        return $this->returnDate;
    }

    public function setReturnDate(?DateTimeInterface $returnDate): static
    {
        $this->returnDate = ImmutableDate::of($returnDate);
        return $this;
    }

    public function getPhysicalLocation(): ?Location
    {
        return $this->physicalLocation;
    }

    public function setPhysicalLocation(?Location $physicalLocation): static
    {
        $this->physicalLocation = $physicalLocation;

        // Sync legacy field for backward compatibility
        if ($physicalLocation instanceof Location) {
            $this->location = $physicalLocation->getName();
        }

        return $this;
    }

    /**
     * Get effective location (from Location entity or legacy field)
     */
    public function getEffectiveLocation(): ?string
    {
        return $this->physicalLocation?->getName() ?? $this->location;
    }

    /**
     * Pattern A dual-state: preferred structured owner. Falls back to string owner.
     */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'owner_user_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    #[Groups(['asset:read', 'asset:write'])]
    #[SameTenantOwner]
    private ?User $ownerUser = null;

    public function getOwnerUser(): ?User
    {
        return $this->ownerUser;
    }

    public function setOwnerUser(?User $ownerUser): static
    {
        $this->ownerUser = $ownerUser;
        return $this;
    }

    /**
     * Person-based owner: für Personen-Eintraege ohne System-Login (externe
     * Stakeholder, Berater, abteilungs-shared Mailbox-Inhaber). Zweite Stufe
     * nach dem User.
     */
    #[ORM\ManyToOne(targetEntity: Person::class)]
    #[ORM\JoinColumn(name: 'owner_person_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    #[Groups(['asset:read', 'asset:write'])]
    #[SameTenantOwner]
    private ?Person $ownerPerson = null;

    public function getOwnerPerson(): ?Person
    {
        return $this->ownerPerson;
    }

    public function setOwnerPerson(?Person $ownerPerson): static
    {
        $this->ownerPerson = $ownerPerson;
        return $this;
    }

    /**
     * Deputies / Vertretung — n additional Persons sharing ownership of this
     * asset. ManyToMany via dedicated join table.
     *
     * @var Collection<int, Person>
     */
    #[Groups(['asset:read', 'asset:write'])]
    #[ORM\ManyToMany(targetEntity: Person::class)]
    #[ORM\JoinTable(name: 'asset_owner_deputy')]
    #[ORM\JoinColumn(name: 'asset_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'person_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[SameTenantOwner]
    private Collection $ownerDeputyPersons;

    /** @return Collection<int, Person> */
    public function getOwnerDeputyPersons(): Collection
    {
        return $this->ownerDeputyPersons;
    }

    public function addOwnerDeputyPerson(Person $person): static
    {
        if (!$this->ownerDeputyPersons->contains($person)) {
            $this->ownerDeputyPersons->add($person);
        }
        return $this;
    }

    public function removeOwnerDeputyPerson(Person $person): static
    {
        $this->ownerDeputyPersons->removeElement($person);
        return $this;
    }

    /**
     * Effective owner: prefer ownerUser.fullName, then ownerPerson.fullName.
     */
    #[Groups(['asset:read'])]
    #[SerializedName('owner')]
    public function getEffectiveOwner(): ?string
    {
        return OwnerResolver::resolveEffective(
            $this->ownerUser,
            $this->ownerPerson,
        );
    }

    /**
     * Full owner roster: primary (Tri-State chain) followed by every deputy.
     *
     * @return list<string>
     */
    public function getAllOwners(): array
    {
        return OwnerResolver::resolveAll(
            $this->ownerUser,
            $this->ownerPerson,
            $this->ownerDeputyPersons,
        );
    }

    /** @return Collection<int, Asset> */
    public function getDependsOn(): Collection
    {
        return $this->dependsOn;
    }

    public function addDependsOn(Asset $asset): static
    {
        if ($asset !== $this && !$this->dependsOn->contains($asset)) {
            $this->dependsOn->add($asset);
        }
        return $this;
    }

    public function removeDependsOn(Asset $asset): static
    {
        $this->dependsOn->removeElement($asset);
        return $this;
    }

    /** @return Collection<int, Asset> */
    public function getDependentAssets(): Collection
    {
        return $this->dependentAssets;
    }

    /**
     * Linked processing activities (inverse side).
     *
     * @return Collection<int, ProcessingActivity>
     */
    public function getProcessingActivities(): Collection
    {
        return $this->processingActivities;
    }

    public function addProcessingActivity(ProcessingActivity $activity): static
    {
        if (!$this->processingActivities->contains($activity)) {
            $this->processingActivities->add($activity);
            // Keep the owning side in sync without recursing back.
            $activity->addAsset($this);
        }
        return $this;
    }

    public function removeProcessingActivity(ProcessingActivity $activity): static
    {
        if ($this->processingActivities->removeElement($activity)) {
            $activity->removeAsset($this);
        }
        return $this;
    }
}
