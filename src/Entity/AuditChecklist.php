<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\ApiReadOnlyEvidence;
use DateTimeInterface;
use DateTimeImmutable;
use App\Entity\Tenant;
use App\Repository\AuditChecklistRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Represents audit checklist items for verifying compliance requirements
 * during internal audits
 */
#[ORM\Entity(repositoryClass: AuditChecklistRepository::class)]
class AuditChecklist
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'audit_id', nullable: false)]
    private ?InternalAudit $audit = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'requirement_id', nullable: false)]
    private ?ComplianceRequirement $requirement = null;

    #[ORM\Column(length: 50)]
    #[ApiReadOnlyEvidence('checklist verdict action, auditors/audit team only (S20, S26)')]
    #[Assert\Choice(choices: ['not_checked', 'compliant', 'partial', 'non_compliant', 'not_applicable'])]
    private string $verificationStatus = 'not_checked'; // not_checked, compliant, partial, non_compliant, not_applicable

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $auditNotes = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $evidenceFound = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $findings = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $recommendations = null;

    #[ORM\Column]
    private int $complianceScore = 0; // 0-100

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $auditor = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[ApiReadOnlyEvidence('checklist verdict action (S20, S26)')]
    private ?DateTimeInterface $verifiedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?DateTimeInterface $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeInterface $updatedAt = null;


    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?Tenant $tenant = null;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAudit(): ?InternalAudit
    {
        return $this->audit;
    }

    public function setAudit(?InternalAudit $internalAudit): static
    {
        $this->audit = $internalAudit;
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

    public function getVerificationStatus(): string
    {
        return $this->verificationStatus;
    }

    public function setVerificationStatus(string $verificationStatus): static
    {
        $this->verificationStatus = $verificationStatus;
        return $this;
    }

    public function getAuditNotes(): ?string
    {
        return $this->auditNotes;
    }

    public function setAuditNotes(?string $auditNotes): static
    {
        $this->auditNotes = $auditNotes;
        return $this;
    }

    public function getEvidenceFound(): ?string
    {
        return $this->evidenceFound;
    }

    public function setEvidenceFound(?string $evidenceFound): static
    {
        $this->evidenceFound = $evidenceFound;
        return $this;
    }

    public function getFindings(): ?string
    {
        return $this->findings;
    }

    public function setFindings(?string $findings): static
    {
        $this->findings = $findings;
        return $this;
    }

    public function getRecommendations(): ?string
    {
        return $this->recommendations;
    }

    public function setRecommendations(?string $recommendations): static
    {
        $this->recommendations = $recommendations;
        return $this;
    }

    public function getComplianceScore(): int
    {
        return $this->complianceScore;
    }

    public function setComplianceScore(int $complianceScore): static
    {
        $this->complianceScore = max(0, min(100, $complianceScore));
        return $this;
    }

    public function getAuditor(): ?string
    {
        return $this->auditor;
    }

    public function setAuditor(?string $auditor): static
    {
        $this->auditor = $auditor;
        return $this;
    }

    public function getVerifiedAt(): ?DateTimeInterface
    {
        return $this->verifiedAt;
    }

    public function setVerifiedAt(?DateTimeInterface $verifiedAt): static
    {
        $this->verifiedAt = $verifiedAt;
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
     * Get status badge class
     */
    public function getStatusBadgeClass(): string
    {
        return match($this->verificationStatus) {
            'compliant' => 'success',
            'partial' => 'warning',
            'non_compliant' => 'danger',
            'not_applicable' => 'secondary',
            'not_checked' => 'info',
            default => 'secondary',
        };
    }

    /**
     * Get translation key for the verification status label (domain: audits).
     * Call-sites must pass this through |trans({}, 'audits') (Twig) or
     * $translator->trans($key, [], 'audits') (PHP).
     */
    public function getStatusLabel(): string
    {
        return match($this->verificationStatus) {
            'compliant'      => 'audits.verification_status.compliant',
            'partial'        => 'audits.verification_status.partial',
            'non_compliant'  => 'audits.verification_status.non_compliant',
            'not_applicable' => 'audits.verification_status.not_applicable',
            'not_checked'    => 'audits.verification_status.not_checked',
            default          => 'audits.verification_status.unknown',
        };
    }

    /**
     * Mark as verified
     */
    public function markAsVerified(string $auditor): static
    {
        $this->auditor = $auditor;
        $this->verifiedAt = new DateTimeImmutable();
        return $this;
    }

    /**
     * Check if verified
     */
    public function isVerified(): bool
    {
        return $this->verifiedAt instanceof DateTimeInterface;
    }

    /**
     * Check if has findings
     */
    public function hasFindings(): bool
    {
        return !in_array($this->findings, [null, '', '0'], true);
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
}
