<?php

declare(strict_types=1);

namespace App\Service\TrustCenter;

use App\Entity\Tenant;
use App\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Switches an organisation's public Trust-Center page on and off and manages its link (F43,
 * S37b/T18). The link token is stored as a hash only; the clear text is returned once, by the
 * call that issued it. Every change is audit-logged (ISO 27001 Clause 7.5.3).
 */
class PostureSharing
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    /** Sharing on with a new link; returns the link token (the only copy). */
    public function enable(Tenant $tenant): string
    {
        $token = $this->issue($tenant);
        $this->log('trust_center.share_enabled', $tenant, ['publicPostureEnabled' => true]);

        return $token;
    }

    public function disable(Tenant $tenant): void
    {
        $tenant->setPublicPostureEnabled(false);
        $this->entityManager->flush();
        $this->log('trust_center.share_disabled', $tenant, ['publicPostureEnabled' => false]);
    }

    /** A new link; the old one stops working at once. Returns the new token. */
    public function regenerate(Tenant $tenant): string
    {
        $token = $this->issue($tenant);
        $this->log('trust_center.token_regenerated', $tenant, ['tokenRegenerated' => true, 'publicPostureEnabled' => true]);

        return $token;
    }

    /** Another 365 days for the running link; an expired or missing one is reissued, not revived. */
    public function extend(Tenant $tenant): bool
    {
        if ($tenant->getPublicPostureToken() === null || $tenant->isPublicPostureTokenExpired()) {
            return false;
        }
        $tenant->extendPublicPostureToken();
        $this->entityManager->flush();
        $this->log('trust_center.token_extended', $tenant, ['expiresAt' => $tenant->getPublicPostureTokenExpiresAt()?->format(\DATE_ATOM)]);

        return true;
    }

    private function issue(Tenant $tenant): string
    {
        $token = $tenant->issuePublicPostureToken();
        $tenant->setPublicPostureEnabled(true);
        $this->entityManager->flush();

        return $token;
    }

    /** @param array<string, mixed> $values */
    private function log(string $action, Tenant $tenant, array $values): void
    {
        $this->auditLogger->logCustom(action: $action, entityType: Tenant::class, entityId: $tenant->getId(), newValues: $values);
    }
}
