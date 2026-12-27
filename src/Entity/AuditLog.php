<?php

declare(strict_types=1);

namespace App\Entity;

use App\Attribute\EvidenceRecord;
use DateTimeImmutable;
use App\Repository\AuditLogRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[EvidenceRecord('AuditLogger (every change, HMAC chain)')]
#[ORM\Entity(repositoryClass: AuditLogRepository::class)]
#[ORM\Index(name: 'idx_entity', columns: ['entity_type', 'entity_id'])]
#[ORM\Index(name: 'idx_user', columns: ['user_name'])]
#[ORM\Index(name: 'idx_action', columns: ['action'])]
#[ORM\Index(name: 'idx_created_at', columns: ['created_at'])]
#[ORM\Index(name: 'idx_audit_actor_role', columns: ['actor_role'])]
#[ORM\Index(name: 'idx_audit_tenant', columns: ['tenant_id'])]
// S31: the list, the dropdowns and the statistics filter by organisation and sort or group by these columns.
#[ORM\Index(name: 'idx_audit_tenant_created', columns: ['tenant_id', 'created_at'])]
#[ORM\Index(name: 'idx_audit_tenant_action', columns: ['tenant_id', 'action'])]
#[ORM\Index(name: 'idx_audit_tenant_entity_type', columns: ['tenant_id', 'entity_type'])]
#[ORM\Index(name: 'idx_audit_chain', columns: ['chain_id', 'id'])]
class AuditLog implements \App\Doctrine\SystemRowsForOperatorInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * Multi-tenancy: explicit FK to Tenant. Captured at write time so
     * future user-renames / re-tenancy do not leak audit-trail data
     * across boundaries (prior brittle string-JOIN via userName).
     */
    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Tenant $tenant = null;

    #[ORM\Column(length: 100)]
    private ?string $entityType = null;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $entityId = null;

    #[ORM\Column(length: 50)]
    private ?string $action = null;

    #[ORM\Column(length: 100)]
    private ?string $userName = null;

    /**
     * Actor's highest role at time of action.
     * Values: ROLE_SUPER_ADMIN | ROLE_ADMIN | ROLE_MANAGER | ROLE_AUDITOR |
     * ROLE_USER | null (pre-migration rows, or system actions).
     */
    #[ORM\Column(length: 30, nullable: true)]
    private ?string $actorRole = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $ipAddress = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $oldValues = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $newValues = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?DateTimeImmutable $createdAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $userAgent = null;

    /**
     * AUD-02: HMAC-SHA256 signature over (entityType|entityId|action|userName|oldValues|newValues|createdAt|previousHash).
     * Detects tampering and deletions; verified via `bin/console app:audit-log:verify`.
     */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $hmac = null;

    /**
     * AUD-02: Hash of the previous row (chain) — enables detection of deletions.
     */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $previousHmac = null;

    /**
     * The chain this row belongs to: the organisation id, 0 = instance chain. A plain number, not
     * the tenant relation: deleting an organisation sets tenant_id to NULL, the chain must not move (S46).
     */
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 0])]
    private int $chainId = 0;

    /** 1 = signed before S46 (loose payload, loose links), 2 = canonical payload, strict chain. */
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 1])]
    private int $hmacVersion = 1;

    public function __construct()
    {
        $this->createdAt = self::wholeSeconds(new DateTimeImmutable());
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
        $this->chainId = $tenant?->getId() ?? 0;
        return $this;
    }

    public function getEntityType(): ?string
    {
        return $this->entityType;
    }

    public function setEntityType(?string $entityType): static
    {
        $this->entityType = $entityType;
        return $this;
    }

    public function getEntityId(): ?int
    {
        return $this->entityId;
    }

    public function setEntityId(?int $entityId): static
    {
        $this->entityId = $entityId;
        return $this;
    }

    public function getAction(): ?string
    {
        return $this->action;
    }

    public function setAction(?string $action): static
    {
        $this->action = $action;
        return $this;
    }

    public function getUserName(): ?string
    {
        return $this->userName;
    }

    public function setUserName(?string $userName): static
    {
        $this->userName = $userName;
        return $this;
    }

    public function getActorRole(): ?string
    {
        return $this->actorRole;
    }

    public function setActorRole(?string $actorRole): static
    {
        $this->actorRole = $actorRole;
        return $this;
    }

    public function getIpAddress(): ?string
    {
        return $this->ipAddress;
    }

    public function setIpAddress(?string $ipAddress): static
    {
        $this->ipAddress = $ipAddress;
        return $this;
    }

    public function getOldValues(): ?string
    {
        return $this->oldValues;
    }

    public function setOldValues(?string $oldValues): static
    {
        $this->oldValues = $oldValues;
        return $this;
    }

    public function getNewValues(): ?string
    {
        return $this->newValues;
    }

    public function setNewValues(?string $newValues): static
    {
        $this->newValues = $newValues;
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

    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(?DateTimeImmutable $createdAt): static
    {
        $this->createdAt = self::wholeSeconds($createdAt);
        return $this;
    }

    /**
     * The column keeps whole seconds; the signature must cover exactly what is stored,
     * or a reloaded row never verifies (B3: rows signed before carried microseconds).
     */
    private static function wholeSeconds(DateTimeImmutable $at): DateTimeImmutable
    {
        return $at->setTime((int) $at->format('H'), (int) $at->format('i'), (int) $at->format('s'));
    }

    public function getUserAgent(): ?string
    {
        return $this->userAgent;
    }

    public function setUserAgent(?string $userAgent): static
    {
        $this->userAgent = $userAgent;
        return $this;
    }

    public function getOldValuesArray(): ?array
    {
        return $this->oldValues ? json_decode($this->oldValues, true) : null;
    }

    public function getNewValuesArray(): ?array
    {
        return $this->newValues ? json_decode($this->newValues, true) : null;
    }

    public function getHmac(): ?string
    {
        return $this->hmac;
    }

    public function setHmac(?string $hmac): static
    {
        $this->hmac = $hmac;
        return $this;
    }

    public function getChainId(): int
    {
        return $this->chainId;
    }

    public function getHmacVersion(): int
    {
        return $this->hmacVersion;
    }

    /** Called only by AuditLogIntegrityService when it signs the row. */
    public function startChainV2(int $chainId): static
    {
        $this->chainId = $chainId;
        $this->hmacVersion = 2;

        return $this;
    }

    public function getPreviousHmac(): ?string
    {
        return $this->previousHmac;
    }

    public function setPreviousHmac(?string $previousHmac): static
    {
        $this->previousHmac = $previousHmac;
        return $this;
    }

    /**
     * Builds the canonical payload for HMAC signing — deterministic field order.
     */
    public function getSigningPayload(): string
    {
        if ($this->hmacVersion >= 2) {
            // Canonical JSON: no separator ambiguity, covers chain, IP and agent too (S46).
            return (string) json_encode([
                2,
                $this->chainId,
                $this->entityType,
                $this->entityId,
                $this->action,
                $this->userName,
                $this->actorRole,
                $this->ipAddress,
                $this->userAgent,
                $this->oldValues,
                $this->newValues,
                $this->description,
                $this->createdAt?->format('Y-m-d\TH:i:s'),
                $this->previousHmac,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        }

        return implode('|', [
            (string) $this->entityType,
            (string) $this->entityId,
            (string) $this->action,
            (string) $this->userName,
            (string) $this->actorRole,
            (string) $this->oldValues,
            (string) $this->newValues,
            (string) $this->description,
            // Wall time as stored (DATETIME, no fraction, no zone) — stable across reloads (B3).
            $this->createdAt?->format('Y-m-d\TH:i:s') ?? '',
            (string) $this->previousHmac,
        ]);
    }
}
