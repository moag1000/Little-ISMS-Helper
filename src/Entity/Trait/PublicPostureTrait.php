<?php

declare(strict_types=1);

namespace App\Entity\Trait;

use App\Security\Token\PublicLinkToken;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Trust-Center / public posture page of an organisation (F43): the opt-in flag, the link token
 * (stored as a SHA-256 hash only — S37b, T18) and its expiry. Extracted from Tenant to keep the
 * entity within its god-class budget.
 */
trait PublicPostureTrait
{
    // ── Trust-Center / Public-Posture-Page ────────────────────────────────
    // publicPostureEnabled: tenant opt-in gate (default off — no disclosure).
    // publicPostureToken: SHA-256 of the random bearer in the /trust/{token} URL (S37b, T18) —
    //   the token itself is shown once when issued and never stored.
    // publicPostureTokenExpiresAt: the link stops answering then; an admin extends or reissues it.
    // TENANT-DISCLOSURE-SAFE: exposes ONLY §4 compliance-posture data;
    // risk/asset/user/incident/DPO/findings NEVER leave the authenticated perimeter.

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $publicPostureEnabled = false;

    #[ORM\Column(length: 64, nullable: true, unique: true)]
    private ?string $publicPostureToken = null;

    public function isPublicPostureEnabled(): bool
    {
        return $this->publicPostureEnabled;
    }
    public function setPublicPostureEnabled(bool $v): static
    {
        $this->publicPostureEnabled = $v;
        return $this;
    }

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $publicPostureTokenExpiresAt = null;

    /** Days a Trust-Center link answers after it was issued or extended. */
    public const int PUBLIC_POSTURE_TOKEN_DAYS = 365;

    /** The stored hash of the link token (never the token itself). */
    public function getPublicPostureToken(): ?string
    {
        return $this->publicPostureToken;
    }

    /**
     * Issues a new link token, stores its hash and the expiry, and returns the clear text —
     * the only copy there will be.
     */
    public function issuePublicPostureToken(?\DateTimeImmutable $now = null): string
    {
        $token = PublicLinkToken::issue(24);
        $this->publicPostureToken = PublicLinkToken::hash($token);
        $this->extendPublicPostureToken($now);

        return $token;
    }

    public function extendPublicPostureToken(?\DateTimeImmutable $now = null): static
    {
        $this->publicPostureTokenExpiresAt = ($now ?? new \DateTimeImmutable())->modify('+' . self::PUBLIC_POSTURE_TOKEN_DAYS . ' days');

        return $this;
    }

    public function getPublicPostureTokenExpiresAt(): ?\DateTimeImmutable
    {
        return $this->publicPostureTokenExpiresAt;
    }

    /** A token without expiry (restored from an old file) counts as expired: it was never issued by this version. */
    public function isPublicPostureTokenExpired(?\DateTimeImmutable $now = null): bool
    {
        return $this->publicPostureTokenExpiresAt === null || $this->publicPostureTokenExpiresAt <= ($now ?? new \DateTimeImmutable());
    }

    public function matchesPublicPostureToken(#[\SensitiveParameter] string $token): bool
    {
        return PublicLinkToken::matches($this->publicPostureToken, $token);
    }
}
