<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\OnlyCalledFrom;
use App\Entity\Person;
use App\Enum\AuditFindingStatus;
use App\Repository\AuditFindingRepository;
use App\Entity\ComplianceRequirement;
use App\Service\OwnerResolver;
use App\Validator\Constraint\SameTenantOwner;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use App\Attribute\ApiReadOnlyEvidence;

/**
 * Structured Audit Finding (ISO 27001 Clause 10.1).
 * Captures a single nonconformity, observation or opportunity for improvement
 * detected during an audit — replaces free-text `InternalAudit.findings`.
 */
#[ORM\Entity(repositoryClass: AuditFindingRepository::class)]
#[ORM\Table(name: 'audit_findings')]
#[ORM\Index(name: 'idx_af_tenant', columns: ['tenant_id'])]
#[ORM\Index(name: 'idx_af_audit', columns: ['audit_id'])]
#[ORM\Index(name: 'idx_af_status', columns: ['status'])]
#[ORM\Index(name: 'idx_af_severity', columns: ['severity'])]
#[ORM\HasLifecycleCallbacks]
class AuditFinding
{
    public const TYPE_MAJOR_NC = 'major_nc';
    public const TYPE_MINOR_NC = 'minor_nc';
    public const TYPE_OBSERVATION = 'observation';
    public const TYPE_OPPORTUNITY = 'opportunity';

    public const STATUS_OPEN = 'open';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_RESOLVED = 'resolved';
    public const STATUS_VERIFIED = 'verified';
    public const STATUS_CLOSED = 'closed';

    public const SEVERITY_CRITICAL = 'critical';
    public const SEVERITY_HIGH = 'high';
    public const SEVERITY_MEDIUM = 'medium';
    public const SEVERITY_LOW = 'low';

    public const SOURCE_INTERNAL_AUDIT = 'internal_audit';
    public const SOURCE_EXTERNAL_AUDIT = 'external_audit';
    public const SOURCE_INCIDENT = 'incident';
    public const SOURCE_REVIEW = 'review';
    public const SOURCE_CUSTOMER_COMPLAINT = 'customer_complaint';
    public const SOURCE_MANAGEMENT_REVIEW = 'management_review';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?Tenant $tenant = null;

    /**
     * The audit that found it — empty for nonconformities found elsewhere
     * (management review, incident, self-assessment, customer complaint;
     * ISO 27001 10.2 does not tie a nonconformity to an audit).
     */
    #[ORM\ManyToOne(targetEntity: InternalAudit::class, inversedBy: 'structuredFindings')]
    #[ORM\JoinColumn(nullable: true)]
    private ?InternalAudit $audit = null;

    #[ORM\Column(length: 50)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 50)]
    private ?string $findingNumber = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private ?string $title = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank]
    private ?string $description = null;

    #[ORM\Column(length: 50)]
    #[Assert\Choice(choices: ['major_nc', 'minor_nc', 'observation', 'opportunity'])]
    private string $type = self::TYPE_MINOR_NC;

    #[ORM\Column(length: 20)]
    #[Assert\Choice(choices: ['critical', 'high', 'medium', 'low'])]
    private string $severity = self::SEVERITY_MEDIUM;

    #[ORM\Column(length: 30)]
    #[Assert\Choice(callback: [\App\Enum\AuditFindingStatus::class, 'values'])]
    private string $status = self::STATUS_OPEN;

    #[ORM\Version]
    #[ORM\Column(name: 'lock_version', type: 'integer', options: ['default' => 0])]
    private int $lockVersion = 0;

    /**
     * Source of the finding — ISO 27001 §10.1: NCs can originate from any source.
     * Values: internal_audit | external_audit | incident | review | customer_complaint | management_review
     */
    #[ORM\Column(length: 50, nullable: true)]
    #[Assert\Choice(choices: [
        'internal_audit', 'external_audit', 'incident', 'review', 'customer_complaint', 'management_review',
    ])]
    private ?string $source = null;

    /** Clause/control reference (e.g. "ISO 27001 A.5.1", "Clause 9.3"). */
    #[ORM\Column(length: 100, nullable: true)]
    private ?string $clauseReference = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $evidence = null;

    /**
     * @deprecated since junior-isb-audit P0-NEW (2026-05-17). Findings can
     *             relate to multiple controls (e.g. Logging-finding hits
     *             ISO 27001 A.8.15 + A.8.16). Use $relatedControls (plural)
     *             instead. The singular column is preserved for read-only
     *             access during the migration window and is auto-mirrored
     *             into the plural collection by the migration backfill.
     */
    #[ORM\ManyToOne(targetEntity: Control::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Control $relatedControl = null;

    /**
     * Plural successor of $relatedControl. ISO 27001-Audit-Findings often
     * cover multiple controls; the singular FK is preserved as a legacy
     * read-side until callers migrate.
     *
     * @var Collection<int, Control>
     */
    #[ORM\ManyToMany(targetEntity: Control::class)]
    #[ORM\JoinTable(name: 'audit_finding_controls')]
    #[ORM\JoinColumn(name: 'audit_finding_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'control_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Collection $relatedControls;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?User $reportedBy = null;

    #[ORM\ManyToOne(targetEntity: Person::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Person $reportedByPerson = null;

    /** @var Collection<int, Person> */
    #[ORM\ManyToMany(targetEntity: Person::class)]
    #[ORM\JoinTable(name: 'audit_finding_reported_by_deputies')]
    #[ORM\JoinColumn(name: 'audit_finding_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'person_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[SameTenantOwner]
    private Collection $reportedByDeputyPersons;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[SameTenantOwner]
    private ?User $assignedTo = null;

    #[ORM\ManyToOne(targetEntity: Person::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    #[SameTenantOwner]
    private ?Person $assignedPerson = null;

    /** @var Collection<int, Person> */
    #[ORM\ManyToMany(targetEntity: Person::class)]
    #[ORM\JoinTable(name: 'audit_finding_assigned_deputies')]
    #[ORM\JoinColumn(name: 'audit_finding_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'person_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[SameTenantOwner]
    private Collection $assignedDeputyPersons;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeInterface $dueDate = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeInterface $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[ApiReadOnlyEvidence('lifecycle step close (S26)')]
    private ?DateTimeInterface $closedAt = null;

    /** @var Collection<int, CorrectiveAction> */
    #[ORM\OneToMany(targetEntity: CorrectiveAction::class, mappedBy: 'finding', cascade: ['persist'])] // S29: kept with the finding
    private Collection $correctiveActions;

    /**
     * Linked ComplianceRequirements (M2M).
     * Linking triggers AutoTaskCreator to create CorrectiveAction tasks per owner.
     *
     * @var Collection<int, ComplianceRequirement>
     */
    #[ORM\ManyToMany(targetEntity: ComplianceRequirement::class)]
    #[ORM\JoinTable(name: 'audit_finding_requirement')]
    #[ORM\JoinColumn(name: 'audit_finding_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'compliance_requirement_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Collection $linkedRequirements;

    // ── Hybrid JSON Nonconformity details (ISO 27001 Cl. 10.2 b) + d)) ──
    /**
     * Structured nonconformity details (Root-Cause-Analysis method, corrective
     * actions, verification evidence). Only populated when type ∈ {major_nc, minor_nc}.
     * Schema:
     *   - rootCauseAnalysisMethod: '5-why' | 'ishikawa' | 'fmea' | 'other'
     *   - correctiveActions: list<{description: string, owner_id: ?int, deadline: ?string}>
     *   - verificationMethod: 'document-review' | 'walkthrough' | 'test' | 'metrics-monitoring'
     *   - verificationEvidence: string
     *
     * @var array<string, mixed>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $nonconformityDetails = null;

    /** Short narrative summary of the root-cause analysis result. */
    #[ORM\Column(name: 'nc_root_cause_summary', type: Types::TEXT, nullable: true)]
    private ?string $ncRootCauseSummary = null;

    /** ISO 27001 Cl. 10.2 c) — auditable deadline for the corrective measure. */
    #[ORM\Column(name: 'nc_correction_due_date', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $ncCorrectionDueDate = null;

    /** Timestamp when verification of effectiveness was completed. */
    #[ORM\Column(name: 'nc_verified_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[ApiReadOnlyEvidence('lifecycle step verify (S22, ISO 27001 10.2)')]
    private ?DateTimeImmutable $ncVerifiedAt = null;

    /** Verifier (auditor or independent reviewer). */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'nc_verified_by_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    #[SameTenantOwner]
    #[ApiReadOnlyEvidence('lifecycle step verify (S22, ISO 27001 10.2)')]
    private ?User $ncVerifiedBy = null;

    public const RCA_METHOD_5_WHY = '5-why';
    public const RCA_METHOD_ISHIKAWA = 'ishikawa';
    public const RCA_METHOD_FMEA = 'fmea';
    public const RCA_METHOD_OTHER = 'other';

    public const VERIFICATION_DOCUMENT_REVIEW = 'document-review';
    public const VERIFICATION_WALKTHROUGH = 'walkthrough';
    public const VERIFICATION_TEST = 'test';
    public const VERIFICATION_METRICS_MONITORING = 'metrics-monitoring';

    public function __construct()
    {
        $this->correctiveActions = new ArrayCollection();
        $this->reportedByDeputyPersons = new ArrayCollection();
        $this->assignedDeputyPersons = new ArrayCollection();
        $this->linkedRequirements = new ArrayCollection();
        $this->relatedControls = new ArrayCollection();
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
        $this->syncTenantFromAudit();
        return $this;
    }

    public function getAudit(): ?InternalAudit
    {
        return $this->audit;
    }

    public function setAudit(?InternalAudit $audit): static
    {
        $this->audit = $audit;
        $this->syncTenantFromAudit();
        return $this;
    }

    /**
     * Invariant: a finding belongs to its audit's organisation. The finding
     * backlog is counted via the audit (AuditFindingBacklog) and via
     * finding.tenant (AuditFindingRepository::findOpenByTenant()); both
     * agree only while this holds.
     *
     * Enforced where it can actually be persisted: setAudit() and setTenant()
     * (in-memory, so a flush after any setter order writes the audit's
     * organisation) and PrePersist (safety net for new rows). There is
     * deliberately NO PreUpdate hook: Doctrine does not pick up a changed
     * association from a PreUpdate callback (it would need a manual
     * changeset recompute), so such a hook looked like a guard but never
     * wrote anything.
     */
    #[ORM\PrePersist]
    public function syncTenantFromAudit(): void
    {
        $auditTenant = $this->audit?->getTenant();
        if ($auditTenant !== null) {
            $this->tenant = $auditTenant;
        }
    }

    public function getFindingNumber(): ?string
    {
        return $this->findingNumber;
    }

    public function setFindingNumber(?string $findingNumber): static
    {
        $this->findingNumber = $findingNumber;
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

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;
        return $this;
    }

    public function getSeverity(): string
    {
        return $this->severity;
    }

    public function setSeverity(string $severity): static
    {
        $this->severity = $severity;
        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    #[OnlyCalledFrom(preset: OnlyCalledFrom::LIFECYCLE)]
    public function setStatus(AuditFindingStatus|string $status): static
    {
        // Accept both enum and string so new code can pass the typed enum while
        // existing string-passing callers keep working unchanged.
        $this->status = is_string($status) ? $status : $status->value;
        return $this;
    }

    /** Typed status surface for enum-aware code. */
    public function getStatusEnum(): ?AuditFindingStatus
    {
        return AuditFindingStatus::tryFrom($this->status);
    }

    public function getLockVersion(): int
    {
        return $this->lockVersion;
    }

    public function getSource(): ?string
    {
        return $this->source;
    }

    public function setSource(?string $source): static
    {
        $this->source = $source;
        return $this;
    }

    public function getClauseReference(): ?string
    {
        return $this->clauseReference;
    }

    public function setClauseReference(?string $clauseReference): static
    {
        $this->clauseReference = $clauseReference;
        return $this;
    }

    public function getEvidence(): ?string
    {
        return $this->evidence;
    }

    public function setEvidence(?string $evidence): static
    {
        $this->evidence = $evidence;
        return $this;
    }

    public function getRelatedControl(): ?Control
    {
        return $this->relatedControl;
    }

    public function setRelatedControl(?Control $relatedControl): static
    {
        $this->relatedControl = $relatedControl;
        return $this;
    }

    /** @return Collection<int, Control> */
    public function getRelatedControls(): Collection
    {
        return $this->relatedControls;
    }

    public function addRelatedControl(Control $control): static
    {
        if (!$this->relatedControls->contains($control)) {
            $this->relatedControls->add($control);
        }
        return $this;
    }

    public function removeRelatedControl(Control $control): static
    {
        $this->relatedControls->removeElement($control);
        return $this;
    }

    /**
     * Effective controls view: union of plural Collection and the legacy
     * singular FK. Use this in templates/services that need a uniform
     * iterable until callers migrate fully to the plural API.
     *
     * @return array<int, Control>
     */
    public function getEffectiveRelatedControls(): array
    {
        $controls = $this->relatedControls->toArray();
        if ($this->relatedControl !== null) {
            foreach ($controls as $existing) {
                if ($existing === $this->relatedControl) {
                    return $controls;
                }
            }
            $controls[] = $this->relatedControl;
        }
        return $controls;
    }

    public function getReportedBy(): ?User
    {
        return $this->reportedBy;
    }

    public function setReportedBy(?User $reportedBy): static
    {
        $this->reportedBy = $reportedBy;
        return $this;
    }

    public function getReportedByPerson(): ?Person
    {
        return $this->reportedByPerson;
    }

    public function setReportedByPerson(?Person $reportedByPerson): static
    {
        $this->reportedByPerson = $reportedByPerson;
        return $this;
    }

    /** @return Collection<int, Person> */
    public function getReportedByDeputyPersons(): Collection
    {
        return $this->reportedByDeputyPersons;
    }

    public function addReportedByDeputyPerson(Person $person): static
    {
        if (!$this->reportedByDeputyPersons->contains($person)) {
            $this->reportedByDeputyPersons->add($person);
        }
        return $this;
    }

    public function removeReportedByDeputyPerson(Person $person): static
    {
        $this->reportedByDeputyPersons->removeElement($person);
        return $this;
    }

    public function getEffectiveReportedBy(): ?string
    {
        return OwnerResolver::resolveEffective($this->reportedBy, $this->reportedByPerson);
    }

    /** @return list<string> */
    public function getAllReportedByOwners(): array
    {
        return OwnerResolver::resolveAll($this->reportedBy, $this->reportedByPerson, $this->reportedByDeputyPersons);
    }

    public function getAssignedTo(): ?User
    {
        return $this->assignedTo;
    }

    public function setAssignedTo(?User $assignedTo): static
    {
        $this->assignedTo = $assignedTo;
        return $this;
    }

    public function getAssignedPerson(): ?Person
    {
        return $this->assignedPerson;
    }

    public function setAssignedPerson(?Person $assignedPerson): static
    {
        $this->assignedPerson = $assignedPerson;
        return $this;
    }

    /** @return Collection<int, Person> */
    public function getAssignedDeputyPersons(): Collection
    {
        return $this->assignedDeputyPersons;
    }

    public function addAssignedDeputyPerson(Person $person): static
    {
        if (!$this->assignedDeputyPersons->contains($person)) {
            $this->assignedDeputyPersons->add($person);
        }
        return $this;
    }

    public function removeAssignedDeputyPerson(Person $person): static
    {
        $this->assignedDeputyPersons->removeElement($person);
        return $this;
    }

    public function getEffectiveAssignedTo(): ?string
    {
        return OwnerResolver::resolveEffective($this->assignedTo, $this->assignedPerson);
    }

    /** @return list<string> */
    public function getAllAssignedOwners(): array
    {
        return OwnerResolver::resolveAll($this->assignedTo, $this->assignedPerson, $this->assignedDeputyPersons);
    }

    public function getDueDate(): ?DateTimeInterface
    {
        return $this->dueDate;
    }

    public function setDueDate(?DateTimeInterface $dueDate): static
    {
        $this->dueDate = $dueDate;
        return $this;
    }

    public function getCreatedAt(): DateTimeInterface
    {
        return $this->createdAt;
    }

    public function getClosedAt(): ?DateTimeInterface
    {
        return $this->closedAt;
    }

    public function setClosedAt(?DateTimeInterface $closedAt): static
    {
        $this->closedAt = $closedAt;
        return $this;
    }

    /** @return Collection<int, CorrectiveAction> */
    public function getCorrectiveActions(): Collection
    {
        return $this->correctiveActions;
    }

    public function addCorrectiveAction(CorrectiveAction $action): static
    {
        if (!$this->correctiveActions->contains($action)) {
            $this->correctiveActions->add($action);
            $action->setFinding($this);
        }
        return $this;
    }

    public function removeCorrectiveAction(CorrectiveAction $action): static
    {
        if ($this->correctiveActions->removeElement($action)) {
            if ($action->getFinding() === $this) {
                $action->setFinding(null);
            }
        }
        return $this;
    }

    /**
     * Finding is done (resolved, verified or closed) — single source:
     * {@see AuditFindingStatus::isDone()}.
     */
    public function isDone(): bool
    {
        return AuditFindingStatus::tryFrom($this->status)?->isDone() ?? false;
    }

    public function isOverdue(): bool
    {
        if ($this->dueDate === null || $this->isDone()) {
            return false;
        }
        return $this->dueDate < new DateTimeImmutable();
    }

    // ── Linked ComplianceRequirements ─────────────────────────────────────

    /** @return Collection<int, ComplianceRequirement> */
    public function getLinkedRequirements(): Collection
    {
        return $this->linkedRequirements;
    }

    public function addLinkedRequirement(ComplianceRequirement $requirement): static
    {
        if (!$this->linkedRequirements->contains($requirement)) {
            $this->linkedRequirements->add($requirement);
        }
        return $this;
    }

    public function removeLinkedRequirement(ComplianceRequirement $requirement): static
    {
        $this->linkedRequirements->removeElement($requirement);
        return $this;
    }

    // ── Nonconformity Hybrid JSON accessors ──────────────────────────

    /** @return array<string, mixed>|null */
    public function getNonconformityDetails(): ?array
    {
        return $this->nonconformityDetails;
    }

    /** @param array<string, mixed>|null $nonconformityDetails */
    public function setNonconformityDetails(?array $nonconformityDetails): static
    {
        $this->nonconformityDetails = $nonconformityDetails;
        return $this;
    }

    public function getNcRootCauseSummary(): ?string
    {
        return $this->ncRootCauseSummary;
    }

    public function setNcRootCauseSummary(?string $ncRootCauseSummary): static
    {
        $this->ncRootCauseSummary = $ncRootCauseSummary;
        return $this;
    }

    public function getNcCorrectionDueDate(): ?DateTimeImmutable
    {
        return $this->ncCorrectionDueDate;
    }

    public function setNcCorrectionDueDate(?DateTimeImmutable $ncCorrectionDueDate): static
    {
        $this->ncCorrectionDueDate = $ncCorrectionDueDate;
        return $this;
    }

    public function getNcVerifiedAt(): ?DateTimeImmutable
    {
        return $this->ncVerifiedAt;
    }

    public function setNcVerifiedAt(?DateTimeImmutable $ncVerifiedAt): static
    {
        $this->ncVerifiedAt = $ncVerifiedAt;
        return $this;
    }

    public function getNcVerifiedBy(): ?User
    {
        return $this->ncVerifiedBy;
    }

    public function setNcVerifiedBy(?User $ncVerifiedBy): static
    {
        $this->ncVerifiedBy = $ncVerifiedBy;
        return $this;
    }

    /** True when finding is classified as a nonconformity (major or minor). */
    public function isNonconformity(): bool
    {
        return in_array($this->type, [self::TYPE_MAJOR_NC, self::TYPE_MINOR_NC], true);
    }
}
