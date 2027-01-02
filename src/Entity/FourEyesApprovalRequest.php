<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\EvidenceRecord;
use App\Attribute\OnlyCalledFrom;
use App\Entity\Person;
use App\Enum\FourEyesApprovalRequestStatus;
use App\Repository\FourEyesApprovalRequestRepository;
use App\Service\OwnerResolver;
use App\Validator\Constraint\SameTenantOwner;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[EvidenceRecord('FourEyesApprovalService (request, approve, reject)')]
#[ORM\Entity(repositoryClass: FourEyesApprovalRequestRepository::class)]
#[ORM\Table(name: 'four_eyes_approval_request')]
#[ORM\Index(name: 'idx_feyes_status', columns: ['status'])]
#[ORM\Index(name: 'idx_feyes_tenant_status', columns: ['tenant_id', 'status'])]
#[ORM\Index(name: 'idx_feyes_approver', columns: ['requested_approver_id'])]
class FourEyesApprovalRequest
{
    public const ACTION_INHERITANCE_IMPLEMENT = 'inheritance_implement';
    public const ACTION_MAPPING_OVERRIDE = 'mapping_override';
    public const ACTION_BULK_TAG_REMOVAL = 'bulk_tag_removal';
    public const ACTION_IMPORT_LARGE_COMMIT = 'import_large_commit';
    /** S27: a four-eyes lifecycle transition waiting for the second person's own confirmation. */
    public const ACTION_LIFECYCLE_TRANSITION = 'lifecycle_transition';

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_EXPIRED = 'expired';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Tenant $tenant = null;

    #[ORM\Column(length: 50)]
    private string $actionType;

    #[ORM\Column(type: Types::JSON)]
    private array $payload = [];

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $requestedBy = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    #[SameTenantOwner]
    private ?User $requestedApprover = null;

    #[ORM\ManyToOne(targetEntity: Person::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    #[SameTenantOwner]
    private ?Person $requestedApproverPerson = null;

    /** @var Collection<int, Person> */
    #[ORM\ManyToMany(targetEntity: Person::class)]
    #[ORM\JoinTable(name: 'four_eyes_approver_deputies')]
    #[ORM\JoinColumn(name: 'four_eyes_approval_request_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'person_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[SameTenantOwner]
    private Collection $requestedApproverDeputyPersons;

    #[ORM\Column(length: 20)]
    #[Assert\Choice(callback: [\App\Enum\FourEyesApprovalRequestStatus::class, 'values'])]
    private string $status = self::STATUS_PENDING;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $approvedBy = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeInterface $approvedAt = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $rejectionReason = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeInterface $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeInterface $expiresAt;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
        $this->expiresAt = (new DateTimeImmutable())->modify('+7 days');
        $this->requestedApproverDeputyPersons = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTenant(): ?Tenant
    {
        return $this->tenant;
    }

    public function setTenant(Tenant $tenant): static
    {
        $this->tenant = $tenant;
        return $this;
    }

    public function getActionType(): string
    {
        return $this->actionType;
    }

    public function setActionType(string $type): static
    {
        $this->actionType = $type;
        return $this;
    }

    public function getPayload(): array
    {
        return $this->payload;
    }

    public function setPayload(array $payload): static
    {
        $this->payload = $payload;
        return $this;
    }

    public function getRequestedBy(): ?User
    {
        return $this->requestedBy;
    }

    public function setRequestedBy(User $user): static
    {
        $this->requestedBy = $user;
        return $this;
    }

    public function getRequestedApprover(): ?User
    {
        return $this->requestedApprover;
    }

    public function setRequestedApprover(?User $user): static
    {
        $this->requestedApprover = $user;
        return $this;
    }

    public function getRequestedApproverPerson(): ?Person
    {
        return $this->requestedApproverPerson;
    }

    public function setRequestedApproverPerson(?Person $requestedApproverPerson): static
    {
        $this->requestedApproverPerson = $requestedApproverPerson;
        return $this;
    }

    /** @return Collection<int, Person> */
    public function getRequestedApproverDeputyPersons(): Collection
    {
        return $this->requestedApproverDeputyPersons;
    }

    public function addRequestedApproverDeputyPerson(Person $person): static
    {
        if (!$this->requestedApproverDeputyPersons->contains($person)) {
            $this->requestedApproverDeputyPersons->add($person);
        }
        return $this;
    }

    public function removeRequestedApproverDeputyPerson(Person $person): static
    {
        $this->requestedApproverDeputyPersons->removeElement($person);
        return $this;
    }

    public function getEffectiveRequestedApprover(): ?string
    {
        return OwnerResolver::resolveEffective($this->requestedApprover, $this->requestedApproverPerson);
    }

    /** @return list<string> */
    public function getAllRequestedApproverOwners(): array
    {
        return OwnerResolver::resolveAll($this->requestedApprover, $this->requestedApproverPerson, $this->requestedApproverDeputyPersons);
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    #[OnlyCalledFrom(callers: [\App\Service\FourEyesApprovalService::class], reason: 'a four-eyes request is decided only by FourEyesApprovalService: it checks that the approver is a second person with the right (canUserApprove) and writes the audit entry; a new caller is a new door: add it here with the reason after review')]
    public function setStatus(FourEyesApprovalRequestStatus|string $status): static
    {
        // Accept both enum and string so new code can pass the typed enum while
        // existing string-passing callers keep working unchanged.
        $this->status = is_string($status) ? $status : $status->value;
        return $this;
    }

    /** Typed status surface for enum-aware code. */
    public function getStatusEnum(): ?FourEyesApprovalRequestStatus
    {
        return FourEyesApprovalRequestStatus::tryFrom($this->status);
    }

    public function getApprovedBy(): ?User
    {
        return $this->approvedBy;
    }

    #[OnlyCalledFrom(callers: [\App\Service\FourEyesApprovalService::class], reason: 'a four-eyes request is decided only by FourEyesApprovalService: it checks that the approver is a second person with the right (canUserApprove) and writes the audit entry; a new caller is a new door: add it here with the reason after review')]
    public function setApprovedBy(?User $user): static
    {
        $this->approvedBy = $user;
        return $this;
    }

    public function getApprovedAt(): ?DateTimeInterface
    {
        return $this->approvedAt;
    }

    #[OnlyCalledFrom(callers: [\App\Service\FourEyesApprovalService::class], reason: 'a four-eyes request is decided only by FourEyesApprovalService: it checks that the approver is a second person with the right (canUserApprove) and writes the audit entry; a new caller is a new door: add it here with the reason after review')]
    public function setApprovedAt(?DateTimeInterface $at): static
    {
        $this->approvedAt = $at;
        return $this;
    }

    public function getRejectionReason(): ?string
    {
        return $this->rejectionReason;
    }

    public function setRejectionReason(?string $reason): static
    {
        $this->rejectionReason = $reason;
        return $this;
    }

    public function getCreatedAt(): DateTimeInterface
    {
        return $this->createdAt;
    }

    public function getExpiresAt(): DateTimeInterface
    {
        return $this->expiresAt;
    }

    public function setExpiresAt(DateTimeInterface $at): static
    {
        $this->expiresAt = $at;
        return $this;
    }

    public function isExpired(): bool
    {
        return $this->expiresAt < new DateTimeImmutable();
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING && !$this->isExpired();
    }
}
