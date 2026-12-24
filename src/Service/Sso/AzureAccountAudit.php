<?php

declare(strict_types=1);

namespace App\Service\Sso;

use App\Entity\User;
use App\Service\AuditLogger;

/**
 * The audit entry for an account the Azure authenticators (OAuth and SAML) create or link at login (S46, AL-28):
 * `sso.jit.provisioned` for a new account, `sso.account.linked` when an existing account is tied to the Azure
 * identity for the first time. Both authenticators call this one place after the account is saved; a returning
 * login that changes nothing writes nothing here.
 */
final class AzureAccountAudit
{
    public function __construct(private readonly AuditLogger $auditLogger)
    {
    }

    public function provisioned(User $user, string $provider): void
    {
        $this->auditLogger->logCustom(
            action: AuditLogger::ACTION_SSO_JIT_PROVISIONED,
            entityType: 'User',
            entityId: $user->getId(),
            newValues: ['provider' => $provider, 'email' => $user->getEmail()],
            description: sprintf('Account created at first %s login', $provider),
            userName: (string) $user->getEmail(),
        );
    }

    public function linked(User $user, string $provider, ?string $previousProvider): void
    {
        $this->auditLogger->logCustom(
            action: AuditLogger::ACTION_SSO_ACCOUNT_LINKED,
            entityType: 'User',
            entityId: $user->getId(),
            oldValues: ['auth_provider' => $previousProvider],
            newValues: ['auth_provider' => $provider, 'linked_by' => 'email'],
            description: sprintf('Existing account linked to the %s identity', $provider),
            userName: (string) $user->getEmail(),
        );
    }
}
