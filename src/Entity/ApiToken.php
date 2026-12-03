<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ApiTokenRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * API access token (Bearer).
 *
 * Only the SHA-256 hash of the token is stored; the plaintext is shown once at
 * creation. A token is bound to a User (and therefore a tenant) and grants
 * read-only access to the REST API (enforced by ReadOnlyApiSubscriber). Tokens
 * can carry an optional expiry and be revoked. `canWrite` lets the assistant
 * connection (MCP, /mcp) create and change records with the user's rights;
 * the REST API stays read-only for every token.
 */
#[ORM\Entity(repositoryClass: ApiTokenRepository::class)]
#[ORM\Table(name: 'api_tokens')]
#[ORM\Index(name: 'idx_api_tokens_grant', columns: ['grant_id'])]
class ApiToken
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** SHA-256 hex hash of the plaintext token. */
    #[ORM\Column(name: 'token_hash', length: 64, unique: true)]
    private string $tokenHash;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $user = null;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Tenant $tenant = null;

    #[ORM\Column(length: 100)]
    private string $label = 'API token';

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'expires_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $expiresAt = null;

    #[ORM\Column(name: 'last_used_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $lastUsedAt = null;

    #[ORM\Column(name: 'revoked', type: 'boolean', options: ['default' => false])]
    private bool $revoked = false;

    /** The assistant connection (MCP) may write with this token; never the REST API. */
    #[ORM\Column(name: 'can_write', type: 'boolean', options: ['default' => false])]
    private bool $canWrite = false;

    /** Set for a token made by the OAuth flow (assistant connection of an app such as claude.ai). */
    #[ORM\ManyToOne(targetEntity: OAuthClient::class)]
    #[ORM\JoinColumn(name: 'oauth_client_id', nullable: true, onDelete: 'CASCADE')]
    private ?OAuthClient $oauthClient = null;

    /** All tokens that descend from one consent share it; revoking the grant revokes them all. */
    #[ORM\Column(name: 'grant_id', length: 32, nullable: true)]
    private ?string $grantId = null;

    /** SHA-256 of the refresh token (OAuth tokens only). Kept after use to recognise a replay. */
    #[ORM\Column(name: 'refresh_hash', length: 64, unique: true, nullable: true)]
    private ?string $refreshHash = null;

    #[ORM\Column(name: 'refresh_expires_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $refreshExpiresAt = null;

    #[ORM\Column(name: 'refresh_consumed', type: 'boolean', options: ['default' => false])]
    private bool $refreshConsumed = false;

    /** When the consent behind this OAuth grant was exchanged; every rotation carries it on (absolute grant age, S41). */
    #[ORM\Column(name: 'grant_started_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $grantStartedAt = null;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
    }

    /**
     * Longest lifetime of any token (S14). Applies to tokens minted before
     * the limit as well: a token without an expiry ends one year after its
     * creation.
     */
    public const int MAX_LIFETIME_DAYS = 365;

    public function isValid(DateTimeImmutable $now): bool
    {
        if ($this->revoked) {
            return false;
        }

        return $this->getEffectiveExpiresAt() > $now;
    }

    /**
     * The earlier of the chosen expiry and creation + {@see MAX_LIFETIME_DAYS}.
     */
    public function getEffectiveExpiresAt(): DateTimeImmutable
    {
        $cap = $this->createdAt->modify(sprintf('+%d days', self::MAX_LIFETIME_DAYS));

        return $this->expiresAt !== null && $this->expiresAt < $cap ? $this->expiresAt : $cap;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTokenHash(): string
    {
        return $this->tokenHash;
    }

    public function setTokenHash(string $tokenHash): static
    {
        $this->tokenHash = $tokenHash;
        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;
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

    public function getLabel(): string
    {
        return $this->label;
    }

    public function setLabel(string $label): static
    {
        $this->label = $label;
        return $this;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getExpiresAt(): ?DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function setExpiresAt(?DateTimeImmutable $expiresAt): static
    {
        $this->expiresAt = $expiresAt;
        return $this;
    }

    public function getLastUsedAt(): ?DateTimeImmutable
    {
        return $this->lastUsedAt;
    }

    public function setLastUsedAt(?DateTimeImmutable $lastUsedAt): static
    {
        $this->lastUsedAt = $lastUsedAt;
        return $this;
    }

    public function isRevoked(): bool
    {
        return $this->revoked;
    }

    public function setRevoked(bool $revoked): static
    {
        $this->revoked = $revoked;
        return $this;
    }

    public function canWrite(): bool
    {
        return $this->canWrite;
    }

    public function setCanWrite(bool $canWrite): static
    {
        $this->canWrite = $canWrite;

        return $this;
    }

    public function getOauthClient(): ?OAuthClient
    {
        return $this->oauthClient;
    }

    public function getGrantId(): ?string
    {
        return $this->grantId;
    }

    public function getRefreshHash(): ?string
    {
        return $this->refreshHash;
    }

    public function getRefreshExpiresAt(): ?DateTimeImmutable
    {
        return $this->refreshExpiresAt;
    }

    /** Start of the grant; rows from before S41 fall back to their own creation. */
    public function getGrantStartedAt(): ?DateTimeImmutable
    {
        return $this->grantStartedAt ?? ($this->grantId !== null ? $this->createdAt : null);
    }

    public function isRefreshConsumed(): bool
    {
        return $this->refreshConsumed;
    }

    /** Marks this token as made by the OAuth flow; access lifetime and refresh token are set by OAuthServer. */
    public function bindToOAuthGrant(OAuthClient $client, string $grantId, string $refreshHash, DateTimeImmutable $refreshExpiresAt, DateTimeImmutable $grantStartedAt): static
    {
        $this->grantStartedAt = $grantStartedAt;
        $this->oauthClient = $client;
        $this->grantId = $grantId;
        $this->refreshHash = $refreshHash;
        $this->refreshExpiresAt = $refreshExpiresAt;

        return $this;
    }
}
