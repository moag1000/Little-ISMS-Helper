<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\DocumentSectionRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Data-protection text of a generated policy: one row per section inside a host {@see Document}, identified by
 * `sectionKey` (matches the `body_translation_key` suffix in {@see PolicyTemplate}, e.g. `privacy_addendum`).
 *
 * The text is a snapshot of what the wizard wrote into the host policy. It has no sign-off of its own: the policy
 * is approved as a whole (CISO or top management, {@see Document::POLICY_APPROVER_ROLES}); the data protection
 * officer's view is recorded as a statement on the policy before that approval.
 *
 * Tenant-scoped. Unique on (document_id, sectionKey): each section appears at most once per host document.
 */
#[ORM\Entity(repositoryClass: DocumentSectionRepository::class)]
#[ORM\Table(name: 'document_section')]
#[ORM\UniqueConstraint(name: 'uq_document_section_doc_key', columns: ['document_id', 'section_key'])]
#[ORM\Index(name: 'idx_document_section_tenant', columns: ['tenant_id'])]
class DocumentSection
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Document::class)]
    #[ORM\JoinColumn(name: 'document_id', nullable: false)]
    private ?Document $document = null;

    #[ORM\Column(name: 'section_key', length: 100)]
    private ?string $sectionKey = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $contentSnapshot = null;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', nullable: false, onDelete: 'CASCADE')]
    private ?Tenant $tenant = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDocument(): ?Document
    {
        return $this->document;
    }

    public function setDocument(?Document $document): static
    {
        $this->document = $document;
        return $this;
    }

    public function getSectionKey(): ?string
    {
        return $this->sectionKey;
    }

    public function setSectionKey(?string $sectionKey): static
    {
        $this->sectionKey = $sectionKey;
        return $this;
    }

    public function getContentSnapshot(): ?string
    {
        return $this->contentSnapshot;
    }

    public function setContentSnapshot(?string $contentSnapshot): static
    {
        $this->contentSnapshot = $contentSnapshot;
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

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
