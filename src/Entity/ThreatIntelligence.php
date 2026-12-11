<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\OnlyCalledFrom;
use DateTimeInterface;
use DateTimeImmutable;
use App\Entity\Person;
use App\Enum\ThreatIntelligenceStatus;
use App\Service\OwnerResolver;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\Metadata\Delete;
use App\Attribute\RequiresModule;
use App\Repository\ThreatIntelligenceRepository;
use App\State\TenantAwareStateProcessor;
use App\Validator\Constraint\SameTenantOwner;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ThreatIntelligenceRepository::class)]
#[ORM\Index(name: 'idx_threat_type', columns: ['threat_type'])]
#[ORM\Index(name: 'idx_threat_severity', columns: ['severity'])]
#[ORM\Index(name: 'idx_threat_status', columns: ['status'])]
#[ORM\Index(name: 'idx_threat_detection_date', columns: ['detection_date'])]
#[RequiresModule('vulnerability_intel')]
#[ApiResource(
    operations: [
        new GetCollection(security: "is_granted('ROLE_USER')"),
        new Get(security: "is_granted('API_VIEW', object)"),
        new Post(securityPostDenormalize: "is_granted('API_CREATE', object)"),
        new Put(security: "is_granted('API_EDIT', object)"),
        new Delete(security: "is_granted('API_DELETE', object)"),
    ],
    normalizationContext: ['groups' => ['threat:read']],
    denormalizationContext: ['groups' => ['threat:write']],
    processor: TenantAwareStateProcessor::class
)]
class ThreatIntelligence
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['threat:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Groups(['threat:read', 'threat:write'])]
    #[Assert\NotBlank]
    private ?string $title = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Groups(['threat:read', 'threat:write'])]
    #[Assert\NotBlank]
    private ?string $description = null;

    #[ORM\Column(length: 100)]
    #[Groups(['threat:read', 'threat:write'])]
    #[Assert\NotBlank]
    #[Assert\Choice(choices: ['malware', 'phishing', 'ransomware', 'ddos', 'zero_day', 'apt', 'insider_threat', 'social_engineering', 'data_breach', 'vulnerability', 'other'])]
    private ?string $threatType = null;

    #[ORM\Column(length: 50)]
    #[Groups(['threat:read', 'threat:write'])]
    #[Assert\Choice(choices: ['critical', 'high', 'medium', 'low', 'informational'])]
    private ?string $severity = 'medium';

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['threat:read', 'threat:write'])]
    private ?string $source = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['threat:read', 'threat:write'])]
    private ?string $cveId = null;

    // Legacy field - kept for backward compatibility
    // @deprecated Use $affectedAssets instead
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['threat:read', 'threat:write'])]
    private ?array $affectedSystems = null;

    /** @var Collection<int, Asset> */
    #[ORM\ManyToMany(targetEntity: Asset::class)]
    #[ORM\JoinTable(name: 'threat_intelligence_affected_assets')]
    #[Groups(['threat:read', 'threat:write'])]
    private Collection $affectedAssets;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['threat:read', 'threat:write'])]
    private ?array $indicators = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['threat:read', 'threat:write'])]
    private ?string $mitigationRecommendations = null;

    #[ORM\Column(length: 50)]
    #[Groups(['threat:read'])]
    #[Assert\Choice(choices: ['new', 'analyzing', 'mitigated', 'monitoring', 'closed'])]
    private string $status = 'new';

    /**
     * Optimistic-locking version for Symfony Workflow / LifecycleService.
     * Required for safe concurrent status-transitions on threat_intelligence_lifecycle.
     */
    #[ORM\Version]
    #[ORM\Column(name: 'lock_version', type: 'integer', options: ['default' => 0])]
    private int $lockVersion = 0;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Groups(['threat:read', 'threat:write'])]
    private ?DateTimeImmutable $detectionDate = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Groups(['threat:read', 'threat:write'])]
    private ?DateTimeImmutable $mitigationDate = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['threat:read', 'threat:write'])]
    private ?string $actionsTaken = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'assigned_to_id', nullable: true)]
    #[Groups(['threat:read'])]
    #[SameTenantOwner]
    private ?User $assignedTo = null;

    #[ORM\ManyToOne(targetEntity: Person::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    #[SameTenantOwner]
    private ?Person $assignedPerson = null;

    /** @var Collection<int, Person> */
    #[ORM\ManyToMany(targetEntity: Person::class)]
    #[ORM\JoinTable(name: 'threat_intelligence_assigned_deputies')]
    #[ORM\JoinColumn(name: 'threat_intelligence_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'person_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[SameTenantOwner]
    private Collection $assignedDeputyPersons;

    #[ORM\Column(type: Types::BOOLEAN)]
    #[Groups(['threat:read', 'threat:write'])]
    private ?bool $affectsOrganization = false;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    #[Groups(['threat:read', 'threat:write'])]
    private ?int $cvssScore = null;

    // Column name `references` is a MariaDB/MySQL reserved keyword and breaks
    // unquoted INSERT/UPDATE — explicit `name: 'threat_references'` mirrors the
    // earlier rename for the `vulnerabilities.references` column.
    #[ORM\Column(name: 'threat_references', type: Types::TEXT, nullable: true)]
    #[Groups(['threat:read', 'threat:write'])]
    private ?string $references = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Groups(['threat:read'])]
    private ?DateTimeInterface $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['threat:read'])]
    private ?DateTimeInterface $updatedAt = null;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?Tenant $tenant = null;

    /**
     * TLP Classification (FIRST.org TLP — NIS2 Art. 30 information sharing).
     * Values: red | amber | green | white
     */
    #[ORM\Column(length: 20, nullable: true)]
    #[Groups(['threat:read', 'threat:write'])]
    #[Assert\Choice(choices: ['red', 'amber', 'green', 'white'])]
    private ?string $tlpClassification = null;

    /**
     * Threat actor attribution (APT-Group / Crime-Group, MITRE ATT&CK).
     */
    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['threat:read', 'threat:write'])]
    private ?string $threatActorAttribution = null;

    /**
     * MITRE ATT&CK Tactics (e.g. ["TA0001","TA0002"]).
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['threat:read', 'threat:write'])]
    private ?array $mitreAttackTactics = null;

    /**
     * MITRE ATT&CK Techniques (e.g. ["T1059","T1566"]).
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['threat:read', 'threat:write'])]
    private ?array $mitreAttackTechniques = null;

    /**
     * Indicators of Compromise — STIX 2.1 format.
     * [{type: ip|domain|hash|url|email, value: string, context: string}]
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['threat:read', 'threat:write'])]
    private ?array $iocsList = null;

    /**
     * Confidence level of the intelligence (NIST 800-150).
     * Values: low | medium | high
     */
    #[ORM\Column(length: 20, nullable: true)]
    #[Groups(['threat:read', 'threat:write'])]
    #[Assert\Choice(choices: ['low', 'medium', 'high'])]
    private ?string $confidenceLevel = null;

    /**
     * Whether this intelligence was shared externally (NIS2 Art. 30 — CERT/CSIRT sharing).
     */
    #[ORM\Column(options: ['default' => false])]
    #[Groups(['threat:read', 'threat:write'])]
    private bool $sharedExternally = false;

    /**
     * @var Collection<int, Incident>
     */
    #[ORM\OneToMany(targetEntity: Incident::class, mappedBy: 'originatingThreat')]
    #[Groups(['threat:read'])]
    private Collection $resultingIncidents;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
        $this->detectionDate = new DateTimeImmutable(); // mutable `date` column
        $this->affectedAssets = new ArrayCollection();
        $this->resultingIncidents = new ArrayCollection();
        $this->assignedDeputyPersons = new ArrayCollection();
    }

    // Getters and Setters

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

    public function getThreatType(): ?string
    {
        return $this->threatType;
    }

    public function setThreatType(?string $threatType): static
    {
        $this->threatType = $threatType;
        return $this;
    }

    public function getSeverity(): ?string
    {
        return $this->severity;
    }

    public function setSeverity(?string $severity): static
    {
        $this->severity = $severity;
        return $this;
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

    public function getCveId(): ?string
    {
        return $this->cveId;
    }

    public function setCveId(?string $cveId): static
    {
        $this->cveId = $cveId;
        return $this;
    }

    public function getAffectedSystems(): ?array
    {
        return $this->affectedSystems;
    }

    public function setAffectedSystems(?array $affectedSystems): static
    {
        $this->affectedSystems = $affectedSystems;
        return $this;
    }

    public function getIndicators(): ?array
    {
        return $this->indicators;
    }

    public function setIndicators(?array $indicators): static
    {
        $this->indicators = $indicators;
        return $this;
    }

    public function getMitigationRecommendations(): ?string
    {
        return $this->mitigationRecommendations;
    }

    public function setMitigationRecommendations(?string $mitigationRecommendations): static
    {
        $this->mitigationRecommendations = $mitigationRecommendations;
        return $this;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    #[OnlyCalledFrom(preset: OnlyCalledFrom::LIFECYCLE)]
    public function setStatus(ThreatIntelligenceStatus|string $status): static
    {
        // Accept both enum and string so new code can pass the typed enum while
        // existing string-passing callers keep working unchanged.
        $this->status = is_string($status) ? $status : $status->value;
        return $this;
    }

    /** Typed status surface for enum-aware code. */
    public function getStatusEnum(): ?ThreatIntelligenceStatus
    {
        return ThreatIntelligenceStatus::tryFrom($this->status);
    }

    public function getDetectionDate(): ?DateTimeImmutable
    {
        return $this->detectionDate;
    }

    public function setDetectionDate(?DateTimeInterface $detectionDate): static
    {
        $this->detectionDate = \App\Util\ImmutableDate::of($detectionDate);
        return $this;
    }

    public function getMitigationDate(): ?DateTimeImmutable
    {
        return $this->mitigationDate;
    }

    public function setMitigationDate(?DateTimeInterface $mitigationDate): static
    {
        $this->mitigationDate = \App\Util\ImmutableDate::of($mitigationDate);
        return $this;
    }

    public function getActionsTaken(): ?string
    {
        return $this->actionsTaken;
    }

    public function setActionsTaken(?string $actionsTaken): static
    {
        $this->actionsTaken = $actionsTaken;
        return $this;
    }

    public function getAssignedTo(): ?User
    {
        return $this->assignedTo;
    }

    public function setAssignedTo(?User $user): static
    {
        $this->assignedTo = $user;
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

    public function isAffectsOrganization(): ?bool
    {
        return $this->affectsOrganization;
    }

    public function setAffectsOrganization(?bool $affectsOrganization): static
    {
        $this->affectsOrganization = $affectsOrganization;
        return $this;
    }

    public function getCvssScore(): ?int
    {
        return $this->cvssScore;
    }

    public function setCvssScore(?int $cvssScore): static
    {
        $this->cvssScore = $cvssScore;
        return $this;
    }

    public function getReferences(): ?string
    {
        return $this->references;
    }

    public function setReferences(?string $references): static
    {
        $this->references = $references;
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
     * @return Collection<int, Asset>
     */
    public function getAffectedAssets(): Collection
    {
        return $this->affectedAssets;
    }

    public function addAffectedAsset(Asset $asset): static
    {
        if (!$this->affectedAssets->contains($asset)) {
            $this->affectedAssets->add($asset);
        }

        return $this;
    }

    public function removeAffectedAsset(Asset $asset): static
    {
        $this->affectedAssets->removeElement($asset);

        return $this;
    }

    /**
     * @return Collection<int, Incident>
     */
    public function getResultingIncidents(): Collection
    {
        return $this->resultingIncidents;
    }

    public function addResultingIncident(Incident $incident): static
    {
        if (!$this->resultingIncidents->contains($incident)) {
            $this->resultingIncidents->add($incident);
            $incident->setOriginatingThreat($this);
        }

        return $this;
    }

    public function removeResultingIncident(Incident $incident): static
    {
        if ($this->resultingIncidents->removeElement($incident) && $incident->getOriginatingThreat() === $this) {
            $incident->setOriginatingThreat(null);
        }

        return $this;
    }

    // ── vulnerability_intel module fields ──────────────────────────────────

    public function getTlpClassification(): ?string
    {
        return $this->tlpClassification;
    }

    public function setTlpClassification(?string $tlpClassification): static
    {
        $this->tlpClassification = $tlpClassification;
        return $this;
    }

    public function getThreatActorAttribution(): ?string
    {
        return $this->threatActorAttribution;
    }

    public function setThreatActorAttribution(?string $threatActorAttribution): static
    {
        $this->threatActorAttribution = $threatActorAttribution;
        return $this;
    }

    public function getMitreAttackTactics(): ?array
    {
        return $this->mitreAttackTactics;
    }

    public function setMitreAttackTactics(?array $mitreAttackTactics): static
    {
        $this->mitreAttackTactics = $mitreAttackTactics;
        return $this;
    }

    public function getMitreAttackTechniques(): ?array
    {
        return $this->mitreAttackTechniques;
    }

    public function setMitreAttackTechniques(?array $mitreAttackTechniques): static
    {
        $this->mitreAttackTechniques = $mitreAttackTechniques;
        return $this;
    }

    public function getIocsList(): ?array
    {
        return $this->iocsList;
    }

    public function setIocsList(?array $iocsList): static
    {
        $this->iocsList = $iocsList;
        return $this;
    }

    public function getConfidenceLevel(): ?string
    {
        return $this->confidenceLevel;
    }

    public function setConfidenceLevel(?string $confidenceLevel): static
    {
        $this->confidenceLevel = $confidenceLevel;
        return $this;
    }

    public function isSharedExternally(): bool
    {
        return $this->sharedExternally;
    }

    public function setSharedExternally(bool $sharedExternally): static
    {
        $this->sharedExternally = $sharedExternally;
        return $this;
    }

    public function getLockVersion(): int
    {
        return $this->lockVersion;
    }
}
