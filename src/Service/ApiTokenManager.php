<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ApiToken;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Mint + revoke API tokens (read-only for the REST API; optionally allowed to
 * write through the assistant connection, MCP). Only the SHA-256 hash is stored; the
 * plaintext is returned once at mint time and never persisted. Shared by the
 * CLI command and the self-service UI. Every token expires after at most
 * {@see ApiToken::MAX_LIFETIME_DAYS} days; a role change of the owner revokes
 * all of their tokens ({@see \App\EventListener\RevokeApiTokensOnDeactivationListener}).
 */
final class ApiTokenManager
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    /**
     * Create a token for $user; returns the PLAINTEXT (shown once).
     */
    public function mint(User $user, string $label, ?int $expiresDays = null, bool $canWrite = false): string
    {
        $plain = bin2hex(random_bytes(32));

        $token = new ApiToken();
        $token->setUser($user);
        $token->setTenant($user->getTenant());
        $token->setTokenHash(hash('sha256', $plain));
        $token->setLabel($label !== '' ? $label : 'API token');
        $token->setCanWrite($canWrite);
        // Every token expires (S14): no value or one above the limit becomes the limit.
        $days = $expiresDays !== null && $expiresDays > 0
            ? min($expiresDays, ApiToken::MAX_LIFETIME_DAYS)
            : ApiToken::MAX_LIFETIME_DAYS;
        $token->setExpiresAt((new DateTimeImmutable())->modify(sprintf('+%d days', $days)));

        $this->entityManager->persist($token);
        $this->entityManager->flush();

        $this->auditLogger->logCustom(
            action: 'api_token.created',
            entityType: 'ApiToken',
            entityId: $token->getId(),
            description: sprintf(
                '%s API token "%s" created for %s',
                $canWrite ? 'Assistant-write' : 'Read-only',
                $token->getLabel(),
                $user->getUserIdentifier(),
            ),
        );

        return $plain;
    }

    public function revoke(ApiToken $token): void
    {
        $token->setRevoked(true);
        if ($token->getGrantId() !== null) {
            // Disconnecting an app revokes its whole chain (access and rotated refresh tokens).
            $this->entityManager->createQuery('UPDATE ' . ApiToken::class . ' t SET t.revoked = true WHERE t.grantId = :g')
                ->setParameter('g', $token->getGrantId())->execute();
        }
        $this->entityManager->flush();

        $this->auditLogger->logCustom(
            action: 'api_token.revoked',
            entityType: 'ApiToken',
            entityId: $token->getId(),
            description: sprintf('API token "%s" revoked', $token->getLabel()),
        );
    }

    /**
     * Revokes every token of one account (access tokens, assistant tokens and connected apps). Used when the
     * password is reset through a link: whoever held the old password or a stolen token must not keep access.
     *
     * @return int number of tokens that were still active
     */
    public function revokeAllFor(User $user): int
    {
        $count = (int) $this->entityManager->createQuery('UPDATE ' . ApiToken::class . ' t SET t.revoked = true WHERE t.user = :u AND t.revoked = false')
            ->setParameter('u', $user)->execute();
        if ($count > 0) {
            $this->auditLogger->logCustom(
                action: 'api_token.revoked_all',
                entityType: 'User',
                entityId: $user->getId(),
                description: sprintf('%d API token(s) revoked because the password was reset', $count),
            );
        }

        return $count;
    }
}
