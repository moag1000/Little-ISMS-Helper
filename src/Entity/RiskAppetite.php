<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\ApiReadOnlyEvidence;
use App\Entity\Trait\VersionedTrait;
use App\Repository\RiskAppetiteRepository;
use App\Validator\Constraint\SameTenantOwner;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * RiskAppetite Entity (ISO 27005:2022)
 *
 * Defines the organization's willingness to accept risk.
 * Supports both global and category-specific risk appetite levels.
 *
 * Risk appetite management for ISO 27001 compliance
 */
#[ORM\Entity(repositoryClass: RiskAppetiteRepository::class)]
#[ORM\Index(name: 'idx_risk_appetite_category', columns: ['category'])]
#[ORM\Index(name: 'idx_risk_appetite_active', columns: ['is_active'])]
#[ORM\Index(name: 'idx_risk_appetite_tenant', columns: ['tenant_id'])]
class RiskAppetite
{
    use VersionedTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['risk_appetite:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['risk_appetite:read'])]
    private ?Tenant $tenant = null;

    /**
     * Risk category (null = global appetite, otherwise category-specific)
     * Examples: "Financial", "Operational", "Compliance", "Strategic", "Reputational"
     */
    #[ORM\Column(length: 100, nullable: true)]
    #[Groups(['risk_appetite:read', 'risk_appetite:write'])]
    #[Assert\Length(max: 100, maxMessage: 'risk_appetite.validation.category_max_length')]
    private ?string $category = null;

    /**
     * Maximum acceptable risk level (probability × impact)
     * Scale: 1-25 (5×5 matrix)
     * Example thresholds:
     * - 1-6: Low risk (generally acceptable)
     * - 7-12: Medium risk (requires justification)
     * - 13-25: High risk (requires executive approval)
     */
    #[ORM\Column(type: Types::INTEGER)]
    #[Groups(['risk_appetite:read', 'risk_appetite:write'])]
    #[Assert\NotNull(message: 'risk_appetite.validation.max_acceptable_risk_required')]
    #[Assert\Range(
        notInRangeMessage: 'risk_appetite.validation.max_acceptable_risk_range',
        min: 1,
        max: 25
    )]
    private ?int $maxAcceptableRisk = null;

    /**
     * Risk appetite description and rationale
     */
    #[ORM\Column(type: Types::TEXT)]
    #[Groups(['risk_appetite:read', 'risk_appetite:write'])]
    #[Assert\NotBlank(message: 'risk_appetite.validation.description_required')]
    private ?string $description = null;

    /**
     * Active status (only one appetite per category should be active)
     */
    #[ORM\Column(type: Types::BOOLEAN)]
    #[Groups(['risk_appetite:read', 'risk_appetite:write'])]
    private bool $isActive = true;

    /**
     * User who approved this risk appetite
     */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'approved_by_id', nullable: true, onDelete: 'SET NULL')]
    #[Groups(['risk_appetite:read'])]
    #[ApiReadOnlyEvidence('RiskAppetiteController::approve (S34: formal approval by CISO or top management)')]
    #[SameTenantOwner]
    private ?User $approvedBy = null;

    /**
     * Date when this risk appetite was approved
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['risk_appetite:read'])]
    #[ApiReadOnlyEvidence('RiskAppetiteController::approve (S34: formal approval by CISO or top management)')]
    private ?DateTimeInterface $approvedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Groups(['risk_appetite:read'])]
    private ?DateTimeInterface $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['risk_appetite:read'])]
    private ?DateTimeInterface $updatedAt = null;

    public function __construct()
    {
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

    public function getCategory(): ?string
    {
        return $this->category;
    }

    public function setCategory(?string $category): static
    {
        $this->category = $category;
        return $this;
    }

    public function getMaxAcceptableRisk(): ?int
    {
        return $this->maxAcceptableRisk;
    }

    public function setMaxAcceptableRisk(?int $maxAcceptableRisk): static
    {
        $this->maxAcceptableRisk = $maxAcceptableRisk;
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

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;
        return $this;
    }

    public function getApprovedBy(): ?User
    {
        return $this->approvedBy;
    }

    public function setApprovedBy(?User $user): static
    {
        $this->approvedBy = $user;
        return $this;
    }

    public function getApprovedAt(): ?DateTimeInterface
    {
        return $this->approvedAt;
    }

    public function setApprovedAt(?DateTimeInterface $approvedAt): static
    {
        $this->approvedAt = $approvedAt;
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
     * Check if this is a global risk appetite (applies to all risk categories)
     */
    #[Groups(['risk_appetite:read'])]
    public function isGlobal(): bool
    {
        return $this->category === null;
    }

    /**
     * Get display name for this appetite
     */
    #[Groups(['risk_appetite:read'])]
    public function getDisplayName(): string
    {
        return $this->isGlobal()
            ? 'Global Risk Appetite'
            : $this->category . ' Risk Appetite';
    }

    /**
     * Get risk level classification based on appetite
     * Data Reuse: Classify risk scores relative to appetite
     */
    public function getRiskLevelClassification(int $riskScore): string
    {
        if ($riskScore <= $this->maxAcceptableRisk) {
            return 'acceptable';
        }
        if ($riskScore <= $this->maxAcceptableRisk * $this->reviewBufferMultiplier) {
            return 'review_required';
        }
        return 'exceeds_appetite';
    }

    /**
     * Check if a given risk score is within appetite
     * Data Reuse: Quick acceptance check for risk assessments
     */
    #[Groups(['risk_appetite:read'])]
    public function isRiskAcceptable(int $riskScore): bool
    {
        return $riskScore <= $this->maxAcceptableRisk;
    }

    /**
     * Get percentage of appetite consumed by a risk score
     * Data Reuse: Visual representation of risk vs appetite
     */
    #[Groups(['risk_appetite:read'])]
    public function getAppetitePercentage(int $riskScore): float
    {
        if ($this->maxAcceptableRisk === 0) {
            return 0.0;
        }
        return round(($riskScore / $this->maxAcceptableRisk) * 100, 2);
    }

    /**
     * Review buffer multiplier for the "review_required" zone.
     *
     * A risk score above maxAcceptableRisk but below
     * maxAcceptableRisk × reviewBufferMultiplier is classified as
     * 'review_required' rather than 'exceeds_appetite'.
     *
     * Default: 1.5 (preserves historic behaviour before QW-2).
     * Range: 1.0–3.0
     */
    #[ORM\Column(type: Types::FLOAT)]
    #[Groups(['risk_appetite:read', 'risk_appetite:write'])]
    #[Assert\NotNull]
    #[Assert\Range(
        notInRangeMessage: 'risk_appetite.validation.review_buffer_multiplier_range',
        min: 1.0,
        max: 3.0,
    )]
    private float $reviewBufferMultiplier = 1.5;

    public function getReviewBufferMultiplier(): float
    {
        return $this->reviewBufferMultiplier;
    }

    public function setReviewBufferMultiplier(float $reviewBufferMultiplier): static
    {
        $this->reviewBufferMultiplier = $reviewBufferMultiplier;
        return $this;
    }

    /**
     * Check if appetite is properly approved
     * ISO 27005 compliance: Risk appetite must be formally approved
     */
    #[Groups(['risk_appetite:read'])]
    public function isApproved(): bool
    {
        return $this->approvedBy instanceof User && $this->approvedAt instanceof DateTimeInterface;
    }

    /**
     * Fields a stamped approval does not vouch for: a change of any other field withdraws it
     * ({@see \App\EventListener\ApprovalWithdrawalGuard}, S42 N10-04).
     */
    public const array APPROVAL_NEUTRAL_FIELDS = ['id', 'tenant', 'approvedBy', 'approvedAt', 'createdAt', 'updatedAt'];

    /**
     * S34: stamped only by the approve action (CISO / top management). An approval that stands is
     * evidence of who vouched when: a second call does not replace it (withdraw first).
     */
    public function approve(User $by, DateTimeInterface $at): static
    {
        if ($this->isApproved()) {
            return $this;
        }
        $this->approvedBy = $by;
        $this->approvedAt = $at;

        return $this;
    }

    public function withdrawApproval(): static
    {
        $this->approvedBy = null;
        $this->approvedAt = null;

        return $this;
    }
}
