<?php

declare(strict_types=1);

namespace App\AlvaHint\Rule\Global;

use App\AlvaHint\AbstractGlobalAlvaHintRule;
use App\AlvaHint\AlvaHint;
use App\Entity\Tenant;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Security\TopManagementSelfGrant;

/**
 * Tier-2 hint: somebody gave themselves the role Leitung as the only person of the organisation (#1753); since then
 * another active account joined, so the reason for the exception is gone. The role stays; the person is asked
 * to review the split and can confirm that it stays (recorded in the audit log). Ends when the role is withdrawn
 * by any path (the account forgets the note) or when the person confirms.
 */
final class LeitungSelbstVergebenZweitesKontoRule extends AbstractGlobalAlvaHintRule
{
    public const string CSRF_INTENT = 'leitung-split-confirm';

    public function __construct(
        private readonly UserRepository $userRepository,
    ) {
    }

    public function key(): string
    {
        return 'global.leitung_selbst_vergeben_zweites_konto';
    }

    public function priorityTier(): int
    {
        return 2;
    }

    public function requiredModules(): array
    {
        return ['authentication'];
    }

    public function appliesToPages(): array
    {
        return ['user_management_index', 'dashboard_ciso', 'dashboard_compliance_manager', 'dashboard_board'];
    }

    public function evaluate(Tenant $tenant, ?User $user): ?AlvaHint
    {
        if (!$user instanceof User || $user->getTopManagementSelfGrantedAt() === null || $user->getTopManagementSplitConfirmedAt() !== null) {
            return null;
        }
        if ($user->getTenant()?->getId() !== $tenant->getId() || !in_array(TopManagementSelfGrant::ROLE, $user->getRoles(), true)) {
            return null;
        }
        // Active accounts only: a deactivated colleague does not end the one-person situation again (#1758).
        $others = $this->userRepository->countActiveByTenant($tenant) - ($user->isActive() ? 1 : 0);
        if ($others <= 0) {
            return null;
        }

        return new AlvaHint(
            key: $this->key(),
            titleTranslationKey: 'global.leitung_selbst_vergeben_zweites_konto.title',
            bodyTranslationKey: 'global.leitung_selbst_vergeben_zweites_konto.body',
            bodyTranslationParams: [],
            translationDomain: 'alva',
            variant: 'warning',
            priorityTier: 2,
            dismissible: false,
            entityType: 'User',
            entityId: $user->getId() ?? 0,
            actionLabelTranslationKey: 'global.leitung_selbst_vergeben_zweites_konto.action',
            actionRoute: 'app_leitung_split_confirm',
            actionRouteParams: [],
            actionMethod: 'POST',
            actionCsrfIntent: self::CSRF_INTENT,
            requiredRoles: ['ROLE_USER'],
            mood: 'thinking',
        );
    }
}
