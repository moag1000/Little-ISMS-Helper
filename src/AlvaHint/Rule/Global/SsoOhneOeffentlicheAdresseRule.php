<?php

declare(strict_types=1);

namespace App\AlvaHint\Rule\Global;

use App\AlvaHint\AbstractGlobalAlvaHintRule;
use App\AlvaHint\AlvaHint;
use App\Entity\Tenant;
use App\Entity\User;
use App\Http\PublicUrlGenerator;
use App\Repository\IdentityProviderRepository;

/**
 * Tier-1 hint: an SSO provider is enabled but DEFAULT_URI still carries the placeholder.
 *
 * The OIDC redirect_uri is built from DEFAULT_URI (S25), so the IdP would receive
 * http://localhost/... and refuse every login (#1210). Mirrors the refusal in
 * SsoController::start() so the admin sees the cause before users hit it.
 */
final class SsoOhneOeffentlicheAdresseRule extends AbstractGlobalAlvaHintRule
{
    public function __construct(
        private readonly PublicUrlGenerator $publicUrls,
        private readonly IdentityProviderRepository $idpRepository,
    ) {
    }

    public function key(): string
    {
        return 'global.sso_ohne_oeffentliche_adresse';
    }

    public function priorityTier(): int
    {
        return 1;
    }

    public function requiredModules(): array
    {
        return ['authentication'];
    }

    public function appliesToPages(): array
    {
        return ['admin_sso_index', 'user_management_index'];
    }

    public function evaluate(Tenant $tenant, ?User $user): ?AlvaHint
    {
        if ($this->publicUrls->isConfigured()) {
            return null;
        }
        if ($this->idpRepository->findEnabledForTenant($tenant) === []) {
            return null;
        }

        return new AlvaHint(
            key: $this->key(),
            titleTranslationKey: 'global.sso_ohne_oeffentliche_adresse.title',
            bodyTranslationKey: 'global.sso_ohne_oeffentliche_adresse.body',
            bodyTranslationParams: [],
            translationDomain: 'alva',
            variant: 'warning',
            priorityTier: 1,
            dismissible: false,
            entityType: 'Tenant',
            entityId: $tenant->getId() ?? 0,
            actionLabelTranslationKey: 'global.sso_ohne_oeffentliche_adresse.action',
            actionRoute: 'monitoring_health',
            actionRouteParams: [],
            actionMethod: 'GET',
            requiredRoles: ['ROLE_ADMIN'],
            mood: 'warning',
        );
    }
}
