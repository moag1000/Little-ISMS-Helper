<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\ApiReadOnlyEvidence;
use App\Attribute\OnlyCalledFrom;
use Symfony\Component\Serializer\Attribute\SerializedName;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\Doctrine\Orm\Filter\ExactFilter;
use Symfony\Component\Serializer\Attribute\Groups;
use App\Attribute\RequiresModule;
use App\Enum\ComplianceRequirementFulfillmentStatus;
use App\Repository\ComplianceRequirementFulfillmentRepository;
use App\Service\OwnerResolver;
use App\Validator\Constraint\SameTenantOwner;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Compliance Requirement Fulfillment
 *
 * Tenant-specific fulfillment tracking for compliance requirements.
 * Separates standard framework definitions from organization-specific implementation.
 *
 * Architecture Pattern: Definition-Fulfillment Separation
 * - ComplianceFramework: Global standards (ISO 27001, GDPR, NIS2)
 * - ComplianceRequirement: Global requirement definitions
 * - ComplianceRequirementFulfillment: Tenant-specific implementation & progress
 *
 * Multi-Tenancy: Each tenant has independent fulfillment tracking for each requirement.
 * Unique Constraint: (tenant_id, requirement_id) ensures one fulfillment record per tenant per requirement.
 *
 * Use Cases:
 * - Track compliance progress per tenant
 * - Justify applicability decisions per organization
 * - Document evidence and implementation notes
 * - Generate tenant-specific compliance reports
 *
 * @see ComplianceFramework For framework definitions
 * @see ComplianceRequirement For requirement definitions
 */
/*
 * REST: read-only. FulfillmentDerivationService is the only writer of the
 * percentage/status; hand values are overrides with reason and review date in
 * the UI. derivationBasis stays internal (it names records of other modules).
 */
#[ApiResource(
    operations: [
        new GetCollection(
            description: 'Fulfilment per requirement for the organisation: derived value, override, status',
            security: "is_granted('ROLE_USER')",
            parameters: [
                'framework' => new QueryParameter(filter: new ExactFilter(), property: 'requirement.framework.code'),
                'status' => new QueryParameter(filter: new ExactFilter()),
                'overrideSource' => new QueryParameter(filter: new ExactFilter()),
            ],
        ),
        new Get(security: "is_granted('API_VIEW', object)"),
    ],
    normalizationContext: ['groups' => ['fulfillment:read']],
)]
#[RequiresModule('compliance')]
#[ORM\Entity(repositoryClass: ComplianceRequirementFulfillmentRepository::class)]
#[ORM\Table(name: 'compliance_requirement_fulfillment')]
#[ORM\UniqueConstraint(name: 'unique_tenant_requirement', columns: ['tenant_id', 'requirement_id'])]
#[ORM\Index(name: 'idx_tenant', columns: ['tenant_id'])]
#[ORM\Index(name: 'idx_requirement', columns: ['requirement_id'])]
#[ORM\Index(name: 'idx_fulfillment_percentage', columns: ['fulfillment_percentage'])]
#[ORM\Index(name: 'idx_crf_override', columns: ['tenant_id', 'override_source'])]
class ComplianceRequirementFulfillment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['fulfillment:read'])]
    private ?int $id = null;

    /**
     * The tenant this fulfillment belongs to
     */
    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Tenant $tenant = null;

    /**
     * The compliance requirement being fulfilled
     */
    #[ORM\ManyToOne(targetEntity: ComplianceRequirement::class)]
    #[ORM\JoinColumn(name: 'requirement_id', nullable: false, onDelete: 'CASCADE')]
    private ?ComplianceRequirement $requirement = null;

    /**
     * Is this requirement applicable to this tenant?
     * Organizations can declare requirements as not applicable with justification.
     */
    #[ORM\Column]
    #[Groups(['fulfillment:read'])]
    private bool $applicable = true;

    /**
     * Justification for applicability decision
     * Required when applicable = false (ISO 27001 Statement of Applicability)
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['fulfillment:read'])]
    private ?string $applicabilityJustification = null;

    /**
     * Fulfillment progress percentage (0-100)
     * ISO 27001: Used for compliance gap analysis
     */
    #[ORM\Column]
    #[Groups(['fulfillment:read'])]
    private int $fulfillmentPercentage = 0;

    /**
     * Implementation notes and progress documentation
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $fulfillmentNotes = null;

    /**
     * Evidence description for compliance audit trail
     * ISO 27001: Documents how requirement is implemented
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $evidenceDescription = null;

    /**
     * Last review date for this requirement fulfillment
     * ISO 27001: Annual reviews required
     */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Groups(['fulfillment:read'])]
    private ?DateTimeImmutable $lastReviewDate = null;

    /**
     * Next review date
     * ISO 27001: Scheduled compliance reviews
     */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Groups(['fulfillment:read'])]
    private ?DateTimeImmutable $nextReviewDate = null;

    /**
     * Responsible person for implementing this requirement (legacy User slot).
     * DB column kept as `responsible_person_id` for zero-data-loss rename.
     */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'responsible_person_id', nullable: true, onDelete: 'SET NULL')]
    #[SameTenantOwner]
    private ?User $responsiblePersonUser = null;

    /**
     * Tri-State Person slot: responsible person as Person master-data record.
     */
    #[ORM\ManyToOne(targetEntity: Person::class)]
    #[ORM\JoinColumn(name: 'responsible_person_person_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    #[SameTenantOwner]
    private ?Person $responsiblePerson = null;

    /**
     * Deputy Persons for the responsible person slot.
     *
     * @var Collection<int, Person>
     */
    #[ORM\ManyToMany(targetEntity: Person::class)]
    #[ORM\JoinTable(name: 'crf_responsible_deputy')]
    #[ORM\JoinColumn(name: 'fulfillment_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'person_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[SameTenantOwner]
    private Collection $responsibleDeputyPersons;

    /**
     * Yearly attestation owner. Distinct from
     * `responsiblePerson` (day-to-day implementation owner) — the
     * attestation owner signs off on the formal compliance attestation
     * and may be a different governance role-holder (CISO, Compliance
     * Officer, external Auditor).
     */
    #[ORM\ManyToOne(targetEntity: Person::class)]
    #[ORM\JoinColumn(name: 'attestation_owner_person_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Person $attestationOwnerPerson = null;

    /**
     * Implementation status
     */
    #[ORM\Column(length: 50)]
    #[Groups(['fulfillment:read'])]
    #[Assert\Choice(callback: [\App\Enum\ComplianceRequirementFulfillmentStatus::class, 'values'])]
    private string $status = 'not_started'; // not_started, in_progress, implemented, verified

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?DateTimeImmutable $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['fulfillment:read'])]
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * User who last updated this fulfillment
     */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $lastUpdatedBy = null;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
        $this->responsibleDeputyPersons = new ArrayCollection();
        $this->evidenceDocuments = new ArrayCollection();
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

    public function getRequirement(): ?ComplianceRequirement
    {
        return $this->requirement;
    }

    public function setRequirement(?ComplianceRequirement $complianceRequirement): static
    {
        $this->requirement = $complianceRequirement;
        return $this;
    }

    public function isApplicable(): bool
    {
        return $this->applicable;
    }

    public function setApplicable(bool $applicable): static
    {
        $this->applicable = $applicable;
        return $this;
    }

    public function getApplicabilityJustification(): ?string
    {
        return $this->applicabilityJustification;
    }

    public function setApplicabilityJustification(?string $applicabilityJustification): static
    {
        $this->applicabilityJustification = $applicabilityJustification;
        return $this;
    }

    public function getFulfillmentPercentage(): int
    {
        return $this->fulfillmentPercentage;
    }

    #[OnlyCalledFrom(preset: OnlyCalledFrom::FULFILLMENT)]
    public function setFulfillmentPercentage(int $fulfillmentPercentage): static
    {
        // Clamp value between 0 and 100
        $this->fulfillmentPercentage = max(0, min(100, $fulfillmentPercentage));
        return $this;
    }

    public function getFulfillmentNotes(): ?string
    {
        return $this->fulfillmentNotes;
    }

    public function setFulfillmentNotes(?string $fulfillmentNotes): static
    {
        $this->fulfillmentNotes = $fulfillmentNotes;
        return $this;
    }

    public function getEvidenceDescription(): ?string
    {
        return $this->evidenceDescription;
    }

    public function setEvidenceDescription(?string $evidenceDescription): static
    {
        $this->evidenceDescription = $evidenceDescription;
        return $this;
    }

    public function getLastReviewDate(): ?DateTimeImmutable
    {
        return $this->lastReviewDate;
    }

    public function setLastReviewDate(?DateTimeImmutable $lastReviewDate): static
    {
        $this->lastReviewDate = $lastReviewDate;
        return $this;
    }

    public function getNextReviewDate(): ?DateTimeImmutable
    {
        return $this->nextReviewDate;
    }

    public function setNextReviewDate(?DateTimeImmutable $nextReviewDate): static
    {
        $this->nextReviewDate = $nextReviewDate;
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
    #[Groups(['fulfillment:read'])]
    #[SerializedName('responsible')]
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

    public function getAttestationOwnerPerson(): ?Person
    {
        return $this->attestationOwnerPerson;
    }

    public function setAttestationOwnerPerson(?Person $attestationOwnerPerson): static
    {
        $this->attestationOwnerPerson = $attestationOwnerPerson;
        return $this;
    }

    /**
     * Effective attestation-owner display: prefer the new
     * `attestationOwnerPerson.fullName`, fall back to the
     * day-to-day responsible person (User then Person), then null.
     */
    public function getEffectiveAttestationOwnerName(): ?string
    {
        return $this->attestationOwnerPerson?->getFullName()
            ?? $this->responsiblePersonUser?->getFullName()
            ?? $this->responsiblePerson?->getFullName();
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    #[OnlyCalledFrom(preset: OnlyCalledFrom::FULFILLMENT)]
    public function setStatus(ComplianceRequirementFulfillmentStatus|string $status): static
    {
        // Accept both enum and string so new code can pass the typed enum while
        // existing string-passing callers keep working unchanged.
        $value = is_string($status) ? $status : $status->value;
        $allowedStatuses = ['not_started', 'in_progress', 'implemented', 'verified'];
        if (!in_array($value, $allowedStatuses)) {
            throw new \App\Exception\InvalidArgument\InvalidArgumentException(sprintf(
                'Invalid status "%s". Allowed: %s',
                $value,
                implode(', ', $allowedStatuses)
            ));
        }
        $this->status = $value;
        return $this;
    }

    /** Typed status surface for enum-aware code. */
    public function getStatusEnum(): ?ComplianceRequirementFulfillmentStatus
    {
        return ComplianceRequirementFulfillmentStatus::tryFrom($this->status);
    }

    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(?DateTimeImmutable $updatedAt): static
    {
        $this->updatedAt = $updatedAt;
        return $this;
    }

    public function getLastUpdatedBy(): ?User
    {
        return $this->lastUpdatedBy;
    }

    public function setLastUpdatedBy(?User $user): static
    {
        $this->lastUpdatedBy = $user;
        return $this;
    }

    /**
     * Update timestamp on persist/update
     */
    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    /**
     * Calculate compliance score (0-100)
     * Takes into account applicability and fulfillment percentage
     *
     * @return int Compliance score
     */
    public function getComplianceScore(): int
    {
        if (!$this->applicable) {
            return 100; // Not applicable = 100% compliant
        }

        return $this->fulfillmentPercentage;
    }

    /**
     * Check if requirement is overdue for review
     *
     * @return bool True if next review date is in the past
     */
    public function isOverdueForReview(): bool
    {
        if (!$this->nextReviewDate instanceof DateTimeImmutable) {
            return false;
        }

        return $this->nextReviewDate < new DateTimeImmutable();
    }

    /**
     * Check if requirement is fully implemented
     *
     * @return bool True if fulfillment is 100% or not applicable
     */
    public function isFullyImplemented(): bool
    {
        return $this->getComplianceScore() === 100;
    }

    // ── WS-6: tenant-specific effort override (ISB MINOR-3) ────────────────
    #[ORM\Column(nullable: true)]
    private ?int $adjustedEffortDays = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $adjustedEffortReason = null;

    public function getAdjustedEffortDays(): ?int
    {
        return $this->adjustedEffortDays;
    }

    public function setAdjustedEffortDays(?int $days): self
    {
        if ($days !== null) {
            $days = max(0, min(999, $days));
        }
        $this->adjustedEffortDays = $days;
        return $this;
    }

    public function getAdjustedEffortReason(): ?string
    {
        return $this->adjustedEffortReason;
    }

    public function setAdjustedEffortReason(?string $reason): self
    {
        $this->adjustedEffortReason = $reason;
        return $this;
    }

    public function getEffectiveEffortDays(): ?int
    {
        if ($this->adjustedEffortDays !== null) {
            return $this->adjustedEffortDays;
        }
        return $this->requirement?->getBaseEffortDays();
    }

    // ── Evidence-Versioning ────────────────────────────────────────────────

    /**
     * Set to true by EvidenceCascadeInvalidationService when a linked
     * DocumentVersion is superseded. Reset when the reverification task is completed.
     */
    #[ORM\Column(name: 'evidence_outdated', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $evidenceOutdated = false;

    public function isEvidenceOutdated(): bool
    {
        return $this->evidenceOutdated;
    }

    public function setEvidenceOutdated(bool $evidenceOutdated): self
    {
        $this->evidenceOutdated = $evidenceOutdated;
        return $this;
    }

    // ── Certificate evidence-document link + verification fields ─────────────

    /**
     * Evidence documents linked to this fulfillment (e.g. compliance certificates).
     *
     * @var Collection<int, Document>
     */
    #[ORM\ManyToMany(targetEntity: Document::class)]
    #[ORM\JoinTable(name: 'compliance_fulfillment_evidence_documents')]
    private Collection $evidenceDocuments;

    /**
     * Timestamp when this fulfillment was formally verified.
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[ApiReadOnlyEvidence('verification action (S26)')]
    private ?DateTimeImmutable $verifiedAt = null;

    /**
     * User who performed the formal verification.
     */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'verified_by_id', nullable: true, onDelete: 'SET NULL')]
    #[ApiReadOnlyEvidence('verification action (S26)')]
    private ?User $verifiedBy = null;

    /** @return Collection<int, Document> */
    public function getEvidenceDocuments(): Collection
    {
        return $this->evidenceDocuments;
    }

    public function addEvidenceDocument(Document $d): static
    {
        if (!$this->evidenceDocuments->contains($d)) {
            $this->evidenceDocuments->add($d);
        }
        return $this;
    }

    public function removeEvidenceDocument(Document $d): static
    {
        $this->evidenceDocuments->removeElement($d);
        return $this;
    }

    public function getVerifiedAt(): ?DateTimeImmutable
    {
        return $this->verifiedAt;
    }

    public function setVerifiedAt(?DateTimeImmutable $verifiedAt): static
    {
        $this->verifiedAt = $verifiedAt;
        return $this;
    }

    public function getVerifiedBy(): ?User
    {
        return $this->verifiedBy;
    }

    public function setVerifiedBy(?User $verifiedBy): static
    {
        $this->verifiedBy = $verifiedBy;
        return $this;
    }

    // ── Paket 3: fulfilment = rule over data ─────────────────────────────
    // fulfillmentPercentage stays the effective value every reader uses. The
    // rule result lives next to it; a hand value differing from the rule is an
    // explicit override with reason and review date, never a silent overwrite.

    public const OVERRIDE_MANUAL = 'manual';
    public const OVERRIDE_LEGACY = 'legacy';
    public const OVERRIDE_CERTIFICATE = 'certificate';
    public const OVERRIDE_INHERITANCE = 'inheritance';

    /** Rule result (0-100), null while no rule applies to the requirement. */
    #[ORM\Column(nullable: true)]
    #[Groups(['fulfillment:read'])]
    private ?int $derivedPercentage = null;

    /** Rule kind that produced derivedPercentage: controls, mapping, maturity, checks. */
    #[ORM\Column(length: 20, nullable: true)]
    #[Groups(['fulfillment:read'])]
    private ?string $derivationKind = null;

    /** @var list<array<string, mixed>>|null contributors shown as "why" */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $derivationBasis = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['fulfillment:read'])]
    private ?DateTimeImmutable $derivedAt = null;

    /** manual | legacy | certificate | inheritance; null = the rule value is in effect. */
    #[ORM\Column(length: 20, nullable: true)]
    #[Groups(['fulfillment:read'])]
    private ?string $overrideSource = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['fulfillment:read'])]
    private ?string $overrideReason = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Groups(['fulfillment:read'])]
    private ?DateTimeImmutable $overrideReviewDue = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $overriddenAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'overridden_by_id', nullable: true, onDelete: 'SET NULL')]
    private ?User $overriddenBy = null;

    public function getDerivedPercentage(): ?int
    {
        return $this->derivedPercentage;
    }

    public function getDerivationKind(): ?string
    {
        return $this->derivationKind;
    }

    /** @return list<array<string, mixed>> */
    public function getDerivationBasis(): array
    {
        return $this->derivationBasis ?? [];
    }

    public function getDerivedAt(): ?DateTimeImmutable
    {
        return $this->derivedAt;
    }

    /** True when a rule over the organisation's data computes this requirement. */
    public function isDerived(): bool
    {
        return $this->derivationKind !== null;
    }

    /**
     * @param list<array<string, mixed>> $basis
     */
    #[OnlyCalledFrom(preset: OnlyCalledFrom::FULFILLMENT)]
    public function setDerivation(?int $percentage, ?string $kind, array $basis, DateTimeImmutable $at): static
    {
        $this->derivedPercentage = $percentage === null ? null : max(0, min(100, $percentage));
        $this->derivationKind = $kind;
        $this->derivationBasis = $basis === [] ? null : $basis;
        $this->derivedAt = $at;
        return $this;
    }

    /** Framework code of the global requirement (e.g. ISO27001, NIS2) — REST only. */
    #[Groups(['fulfillment:read'])]
    public function getFrameworkCode(): ?string
    {
        return $this->requirement?->getFramework()?->getCode();
    }

    /** Requirement number within its framework (e.g. A.5.1) — REST only. */
    #[Groups(['fulfillment:read'])]
    public function getRequirementNumber(): ?string
    {
        return $this->requirement?->getRequirementId();
    }

    #[Groups(['fulfillment:read'])]
    public function getRequirementTitle(): ?string
    {
        return $this->requirement?->getTitle();
    }

    #[Groups(['fulfillment:read'])]
    #[SerializedName('overridden')]
    public function isOverridden(): bool
    {
        return $this->overrideSource !== null;
    }

    public function getOverrideSource(): ?string
    {
        return $this->overrideSource;
    }

    public function getOverrideReason(): ?string
    {
        return $this->overrideReason;
    }

    public function getOverrideReviewDue(): ?DateTimeImmutable
    {
        return $this->overrideReviewDue;
    }

    public function getOverriddenAt(): ?DateTimeImmutable
    {
        return $this->overriddenAt;
    }

    public function getOverriddenBy(): ?User
    {
        return $this->overriddenBy;
    }

    public function isOverrideReviewDue(?DateTimeImmutable $today = null): bool
    {
        $today ??= new DateTimeImmutable('today');
        return $this->overrideSource !== null
            && $this->overrideReviewDue instanceof DateTimeImmutable
            && $this->overrideReviewDue <= $today;
    }

    #[OnlyCalledFrom(preset: OnlyCalledFrom::FULFILLMENT)]
    public function markOverride(
        string $source,
        ?string $reason,
        ?DateTimeImmutable $reviewDue,
        ?User $by,
        DateTimeImmutable $at,
    ): static {
        $this->overrideSource = $source;
        $this->overrideReason = $reason;
        $this->overrideReviewDue = $reviewDue;
        $this->overriddenBy = $by;
        $this->overriddenAt = $at;
        return $this;
    }

    #[OnlyCalledFrom(preset: OnlyCalledFrom::FULFILLMENT)]
    public function clearOverride(): static
    {
        $this->overrideSource = null;
        $this->overrideReason = null;
        $this->overrideReviewDue = null;
        $this->overriddenBy = null;
        $this->overriddenAt = null;
        return $this;
    }

    // ── S18: Reifegrad je Organisation ───────────────────────────────────
    // The Ist/Soll Reifegrad of a GLOBAL requirement (MRIS MHC, industry
    // baseline target) is the organisation's own assessment and lives here,
    // never on the shared catalogue row. Read and write only through
    // App\Service\Compliance\RequirementMaturity (tenant-owned TISAX rows
    // keep theirs on the requirement).

    #[ORM\Column(length: 20, nullable: true)]
    #[Groups(['fulfillment:read'])]
    private ?string $maturityCurrent = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Groups(['fulfillment:read'])]
    private ?string $maturityTarget = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[ApiReadOnlyEvidence('maturity review action (S26)')]
    private ?DateTimeImmutable $maturityReviewedAt = null;

    public function getMaturityCurrent(): ?string
    {
        return $this->maturityCurrent;
    }

    public function setMaturityCurrent(?string $maturityCurrent): static
    {
        $this->maturityCurrent = $maturityCurrent;
        return $this;
    }

    public function getMaturityTarget(): ?string
    {
        return $this->maturityTarget;
    }

    public function setMaturityTarget(?string $maturityTarget): static
    {
        $this->maturityTarget = $maturityTarget;
        return $this;
    }

    public function getMaturityReviewedAt(): ?DateTimeImmutable
    {
        return $this->maturityReviewedAt;
    }

    public function setMaturityReviewedAt(?DateTimeImmutable $maturityReviewedAt): static
    {
        $this->maturityReviewedAt = $maturityReviewedAt;
        return $this;
    }
}
