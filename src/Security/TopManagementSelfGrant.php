<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Repository\UserRepository;

/**
 * The one place that decides whether somebody may give themselves the role
 * Leitung (ROLE_TOP_MGMT) — #1753. The role is otherwise never self-granted
 * ({@see RoleNames::NEVER_SELF_GRANTED}); in a one-person organisation the
 * person is the management, so the role then maps reality.
 *
 * Allowed only when
 *  1. the actor may grant the role within their ceiling (administrator),
 *  2. the actor holds the only account of their organisation that is active or
 *     changed in the last {@see self::RECENT_DAYS} days (a freshly deactivated
 *     account still counts, so deactivating colleagues does not open the way);
 *     an account without an organisation, such as the operator account from the
 *     setup, never qualifies and is told so,
 *  3. and the actor states it explicitly ({@see self::STATEMENT}); the caller
 *     passes whether the form carried that statement.
 * Form, guard and every other path ask this class; the form shows
 * {@see self::refusalFor()} as the reason instead of leaving the role out silently.
 */
final class TopManagementSelfGrant
{
    public const string ROLE = 'ROLE_TOP_MGMT';
    public const int RECENT_DAYS = 30;
    public const string CONFIRM_FIELD = 'confirmSoleManagement';
    /** Translation key (domain `user`) of the statement the person confirms. */
    public const string STATEMENT = 'user.field.confirm_sole_management';

    public function __construct(
        private readonly UserRepository $users,
        private readonly RoleCeiling $roleCeiling,
    ) {
    }

    /** Null when $actor may offer the statement to themselves, else the translation key (domain `user`) of the reason. */
    public function refusalFor(User $actor): ?string
    {
        // Not mayChange(): while a form is submitted the actor object already carries the new role.
        if (!in_array('ROLE_ADMIN', $this->roleCeiling->reachable($actor), true)) {
            return 'user.validation.self_grant_forbidden';
        }
        $tenant = $actor->getTenant();
        if ($tenant === null) {
            // The operator account from the setup belongs to no organisation: say so (#1760).
            return 'user.validation.self_grant_no_organisation';
        }
        if ($actor->getId() === null || !$actor->isActive()) {
            return 'user.validation.self_grant_forbidden';
        }
        $others = $this->users->countColleaguesIncludingRecentlyChanged(
            $tenant,
            $actor,
            new \DateTimeImmutable(sprintf('-%d days', self::RECENT_DAYS)),
        );

        return $others === 0 ? null : 'user.validation.self_grant_forbidden';
    }

    /** May $actor give themselves the role now, with or without the statement? */
    public function allowed(User $actor, bool $confirmed): bool
    {
        return $confirmed && $this->refusalFor($actor) === null;
    }
}
