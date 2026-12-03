<?php

declare(strict_types=1);

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * Authorization code of the OAuth flow: stored only as SHA-256 hash, valid for
 * {@see self::LIFETIME_SECONDS}, redeemable once (the atomic claim is an UPDATE ... WHERE
 * used_at IS NULL in OAuthServer). Redeeming it a second time revokes every token of the grant.
 */
#[ORM\Entity]
#[ORM\Table(name: 'oauth_authorization_codes')]
class OAuthAuthorizationCode
{
    public const int LIFETIME_SECONDS = 60;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(name: 'code_hash', length: 64, unique: true)]
    private string $codeHash;

    #[ORM\ManyToOne(targetEntity: OAuthClient::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private OAuthClient $client;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Tenant $tenant;

    #[ORM\Column(name: 'redirect_uri', length: 255)]
    private string $redirectUri;

    /** base64url(SHA-256(verifier)), always S256. */
    #[ORM\Column(name: 'code_challenge', length: 64)]
    private string $codeChallenge;

    #[ORM\Column(name: 'can_write', type: 'boolean', options: ['default' => false])]
    private bool $canWrite;

    /** Ties the code to the tokens made from it, so a replayed code can revoke them. */
    #[ORM\Column(name: 'grant_id', length: 32)]
    private string $grantId;

    #[ORM\Column(name: 'expires_at', type: 'datetime_immutable')]
    private DateTimeImmutable $expiresAt;

    /** Written by the atomic UPDATE in OAuthServer::exchangeCode(), never through the entity. */
    #[ORM\Column(name: 'used_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $usedAt = null; // @phpstan-ignore property.unusedType

    public function __construct(
        string $codeHash,
        OAuthClient $client,
        User $user,
        Tenant $tenant,
        string $redirectUri,
        string $codeChallenge,
        bool $canWrite,
    ) {
        $this->codeHash = $codeHash;
        $this->client = $client;
        $this->user = $user;
        $this->tenant = $tenant;
        $this->redirectUri = $redirectUri;
        $this->codeChallenge = $codeChallenge;
        $this->canWrite = $canWrite;
        $this->grantId = bin2hex(random_bytes(16));
        $this->expiresAt = new DateTimeImmutable('+' . self::LIFETIME_SECONDS . ' seconds');
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCodeHash(): string
    {
        return $this->codeHash;
    }

    public function getClient(): OAuthClient
    {
        return $this->client;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getTenant(): Tenant
    {
        return $this->tenant;
    }

    public function getRedirectUri(): string
    {
        return $this->redirectUri;
    }

    public function getCodeChallenge(): string
    {
        return $this->codeChallenge;
    }

    public function canWrite(): bool
    {
        return $this->canWrite;
    }

    public function getGrantId(): string
    {
        return $this->grantId;
    }

    public function getExpiresAt(): DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getUsedAt(): ?DateTimeImmutable
    {
        return $this->usedAt;
    }
}
