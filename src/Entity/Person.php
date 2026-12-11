<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use App\Attribute\ManagerOrResponsibleField;
use App\Util\ImmutableDate;
use App\Attribute\PersonalDataResource;
use App\Attribute\RequiresModule;
use App\Entity\Trait\VersionedTrait;
use App\Repository\PersonRepository;
use App\State\TenantAwareStateProcessor;
use App\Validator\Constraint\SameTenantOwner;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Person Entity
 *
 * Centralized management of all persons (employees, contractors, visitors, etc.)
 * Enables data reuse across PhysicalAccessLog and other entities
 */
#[ORM\Entity(repositoryClass: PersonRepository::class)]
#[ORM\Index(name: 'idx_person_type', columns: ['person_type'])]
#[ORM\Index(name: 'idx_person_badge', columns: ['badge_id'])]
#[ORM\Index(name: 'idx_person_company', columns: ['company'])]
#[RequiresModule('persons')]
// Contact and access details travel to the assistant only for the DPO role; the name stays (S24).
#[PersonalDataResource(
    fields: ['email', 'phone', 'badgeId', 'notes', 'accessValidFrom', 'accessValidUntil', 'linkedUser'],
    searchGroup: 'persons',
)]
#[ApiResource(
    operations: [
        new GetCollection(security: "is_granted('ROLE_USER')"),
        new Get(security: "is_granted('API_VIEW', object)"),
        new Post(securityPostDenormalize: "is_granted('API_CREATE', object)"),
        new Put(security: "is_granted('API_EDIT', object)"),
        new Delete(security: "is_granted('API_DELETE', object)"),
    ],
    normalizationContext: ['groups' => ['person:read']],
    denormalizationContext: ['groups' => ['person:write']],
    processor: TenantAwareStateProcessor::class
)]
class Person
{
    use VersionedTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['person:read', 'physical_access:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Groups(['person:read', 'person:write', 'physical_access:read'])]
    #[Assert\NotBlank]
    private ?string $fullName = null;

    #[ORM\Column(length: 50)]
    #[Groups(['person:read', 'person:write'])]
    #[Assert\Choice(choices: ['employee', 'contractor', 'visitor', 'vendor', 'auditor', 'consultant', 'other'])]
    private ?string $personType = 'visitor';

    #[ORM\Column(length: 100, unique: true, nullable: true)]
    #[Groups(['person:read', 'person:write', 'physical_access:read'])]
    private ?string $badgeId = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['person:read', 'person:write', 'physical_access:read'])]
    private ?string $company = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['person:read', 'person:write'])]
    private ?string $email = null;

    #[ORM\Column(length: 50, nullable: true)]
    #[Groups(['person:read', 'person:write'])]
    private ?string $phone = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Groups(['person:read', 'person:write'])]
    private ?string $department = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Groups(['person:read', 'person:write'])]
    private ?string $jobTitle = null;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'linkedPersons')]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['person:read'])]
    #[SameTenantOwner]
    private ?User $linkedUser = null;

    #[ORM\Column(type: Types::BOOLEAN)]
    #[Groups(['person:read', 'person:write'])]
    #[ManagerOrResponsibleField('Access validity of a person is identity administration (ISO 27001 A.5.16, A.5.18)')]
    private ?bool $active = true;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['person:read', 'person:write'])]
    private ?string $notes = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Groups(['person:read', 'person:write'])]
    #[ManagerOrResponsibleField('Access validity of a person is identity administration (ISO 27001 A.5.16, A.5.18)')]
    private ?DateTimeImmutable $accessValidFrom = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Groups(['person:read', 'person:write'])]
    #[ManagerOrResponsibleField('Access validity of a person is identity administration (ISO 27001 A.5.16, A.5.18)')]
    private ?DateTimeImmutable $accessValidUntil = null;

    /** @var Collection<int, PhysicalAccessLog> */
    #[ORM\OneToMany(targetEntity: PhysicalAccessLog::class, mappedBy: 'person')]
    private Collection $accessLogs;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?Tenant $tenant = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Groups(['person:read'])]
    private ?DateTimeImmutable $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['person:read'])]
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * Net ISMS availability (0.0…1.0) for resource planning.
     *
     * The user pre-computes employment-grade × ISMS-share themselves
     * (e.g. 80 % FTE × 50 % ISMS-time = 0.4) and enters the net value.
     * Drives the capacity baseline in PT/week — see CapacityService.
     * Default 1.0 keeps existing rows valid (full person for ISMS).
     */
    #[ORM\Column(type: Types::FLOAT, options: ['default' => 1.0])]
    #[Groups(['person:read', 'person:write'])]
    #[Assert\Range(min: 0, max: 1)]
    private float $ismsAvailabilityPct = 1.0;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
        $this->accessLogs = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIsmsAvailabilityPct(): float
    {
        return $this->ismsAvailabilityPct;
    }

    public function setIsmsAvailabilityPct(float $ismsAvailabilityPct): static
    {
        $this->ismsAvailabilityPct = $ismsAvailabilityPct;
        return $this;
    }

    /**
     * Capacity baseline in person-days per week for resource planning.
     *
     * @param float $fullTimePtPerWeek tenant constant (fullTimeHoursPerWeek / hoursPerDay), typically 5.0
     */
    public function getBaselinePtPerWeek(float $fullTimePtPerWeek): float
    {
        return $this->ismsAvailabilityPct * $fullTimePtPerWeek;
    }

    public function getFullName(): ?string
    {
        return $this->fullName;
    }

    public function setFullName(?string $fullName): static
    {
        $this->fullName = $fullName;
        return $this;
    }

    public function getPersonType(): ?string
    {
        return $this->personType;
    }

    public function setPersonType(?string $personType): static
    {
        $this->personType = $personType;
        return $this;
    }

    public function getBadgeId(): ?string
    {
        return $this->badgeId;
    }

    public function setBadgeId(?string $badgeId): static
    {
        $this->badgeId = $badgeId;
        return $this;
    }

    public function getCompany(): ?string
    {
        return $this->company;
    }

    public function setCompany(?string $company): static
    {
        $this->company = $company;
        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email;
        return $this;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): static
    {
        $this->phone = $phone;
        return $this;
    }

    public function getDepartment(): ?string
    {
        return $this->department;
    }

    public function setDepartment(?string $department): static
    {
        $this->department = $department;
        return $this;
    }

    public function getJobTitle(): ?string
    {
        return $this->jobTitle;
    }

    public function setJobTitle(?string $jobTitle): static
    {
        $this->jobTitle = $jobTitle;
        return $this;
    }

    public function getLinkedUser(): ?User
    {
        return $this->linkedUser;
    }

    public function setLinkedUser(?User $linkedUser): static
    {
        $this->linkedUser = $linkedUser;
        return $this;
    }

    public function isActive(): ?bool
    {
        return $this->active;
    }

    public function setActive(?bool $active): static
    {
        $this->active = $active;
        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;
        return $this;
    }

    public function getAccessValidFrom(): ?DateTimeImmutable
    {
        return $this->accessValidFrom;
    }

    public function setAccessValidFrom(?DateTimeInterface $accessValidFrom): static
    {
        $this->accessValidFrom = ImmutableDate::of($accessValidFrom);
        return $this;
    }

    public function getAccessValidUntil(): ?DateTimeImmutable
    {
        return $this->accessValidUntil;
    }

    public function setAccessValidUntil(?DateTimeInterface $accessValidUntil): static
    {
        $this->accessValidUntil = ImmutableDate::of($accessValidUntil);
        return $this;
    }

    /**
     * @return Collection<int, PhysicalAccessLog>
     */
    public function getAccessLogs(): Collection
    {
        return $this->accessLogs;
    }

    public function addAccessLog(PhysicalAccessLog $physicalAccessLog): static
    {
        if (!$this->accessLogs->contains($physicalAccessLog)) {
            $this->accessLogs->add($physicalAccessLog);
            $physicalAccessLog->setPerson($this);
        }

        return $this;
    }

    public function removeAccessLog(PhysicalAccessLog $physicalAccessLog): static
    {
        if ($this->accessLogs->removeElement($physicalAccessLog) && $physicalAccessLog->getPerson() === $this) {
            $physicalAccessLog->setPerson(null);
        }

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
     * Check if access is currently valid
     */
    public function hasValidAccess(): bool
    {
        $now = new DateTimeImmutable();

        if (!$this->active) {
            return false;
        }

        if ($this->accessValidFrom instanceof DateTimeInterface && $this->accessValidFrom > $now) {
            return false;
        }
        return !($this->accessValidUntil instanceof DateTimeInterface && $this->accessValidUntil < $now);
    }

    /**
     * Get display name with company if available
     */
    public function getDisplayName(): string
    {
        if ($this->company) {
            return sprintf('%s (%s)', $this->fullName, $this->company);
        }

        return $this->fullName;
    }
}
