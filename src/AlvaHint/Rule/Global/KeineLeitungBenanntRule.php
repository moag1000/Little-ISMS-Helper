<?php

declare(strict_types=1);

namespace App\AlvaHint\Rule\Global;

use App\AlvaHint\AbstractGlobalAlvaHintRule;
use App\AlvaHint\AlvaHint;
use App\Entity\Tenant;
use App\Entity\User;
use App\Repository\UserRepository;

/**
 * Tier-1 hint: nobody in the organisation holds ROLE_TOP_MGMT (Leitung).
 *
 * ROLE_ADMIN does not inherit it, so after the update of an existing installation
 * every Leitung step (policy approval, management decisions, review execution)
 * waits for a person who does not exist. ISO 27001 Cl. 5.1, 5.3, 9.3; NIS-2 Art. 20.
 */
final class KeineLeitungBenanntRule extends AbstractGlobalAlvaHintRule
{
    public function __construct(
        private readonly UserRepository $userRepository,
    ) {
    }

    public function key(): string
    {
        return 'global.keine_leitung_benannt';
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
        return ['user_management_index', 'dashboard_ciso', 'dashboard_compliance_manager'];
    }

    public function evaluate(Tenant $tenant, ?User $user): ?AlvaHint
    {
        if ($this->userRepository->countActiveInTenantHoldingAny($tenant, ['ROLE_TOP_MGMT']) > 0) {
            return null;
        }

        return new AlvaHint(
            key: $this->key(),
            titleTranslationKey: 'global.keine_leitung_benannt.title',
            bodyTranslationKey: 'global.keine_leitung_benannt.body',
            bodyTranslationParams: [],
            translationDomain: 'alva',
            variant: 'warning',
            priorityTier: 1,
            dismissible: false,
            entityType: 'Tenant',
            entityId: $tenant->getId() ?? 0,
            actionLabelTranslationKey: 'global.keine_leitung_benannt.action',
            actionRoute: 'user_management_index',
            actionRouteParams: [],
            actionMethod: 'GET',
            requiredRoles: ['ROLE_ADMIN'],
            mood: 'warning',
        );
    }
}
