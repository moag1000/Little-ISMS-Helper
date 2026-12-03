<?php

declare(strict_types=1);

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * An application that registered itself for the assistant connection (MCP, OAuth).
 * Dynamic registration is anonymous, so a client carries no rights at all: it only
 * names where a code may be sent. Rights come with the consent of a person
 * ({@see OAuthAuthorizationCode}); a client nobody consented to is deleted after a day.
 * Public client: no secret, PKCE (S256) is mandatory.
 */
#[ORM\Entity]
#[ORM\Table(name: 'oauth_clients')]
class OAuthClient
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(name: 'client_id', length: 32, unique: true)]
    private string $clientId;

    #[ORM\Column(length: 100)]
    private string $name;

    /** @var list<string> */
    #[ORM\Column(name: 'redirect_uris', type: 'json')]
    private array $redirectUris = [];

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    /** First consent of a person; null = never used (pruned after a day). */
    #[ORM\Column(name: 'used_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $usedAt = null;

    /** @param list<string> $redirectUris */
    public function __construct(string $name, array $redirectUris)
    {
        $this->clientId = bin2hex(random_bytes(16));
        $this->name = $name;
        $this->redirectUris = $redirectUris;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getClientId(): string
    {
        return $this->clientId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /** @return list<string> */
    public function getRedirectUris(): array
    {
        return $this->redirectUris;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUsedAt(): ?DateTimeImmutable
    {
        return $this->usedAt;
    }

    public function markUsed(): void
    {
        $this->usedAt ??= new DateTimeImmutable();
    }
}
