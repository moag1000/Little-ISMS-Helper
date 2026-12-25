<?php

declare(strict_types=1);

namespace App\Service\PolicyWizard;

use App\Entity\Document;
use App\Security\RoleNames;

/**
 * The one answer to "who signs a policy": {@see Document::POLICY_APPROVER_ROLES} decide the approve and
 * publish steps (ISO 27001 5.2), and the people the wizard offers as approvers are exactly those who reach one of them
 * through the role hierarchy. A template names further roles only if the application defines them: a role nobody can
 * hold (a "HR lead", a "legal" role) promised a sign-off the system never asked for.
 */
final class PolicyApproverRoles
{
    /**
     * Roles that reach {@see Document::POLICY_APPROVER_ROLES} through the role hierarchy (ROLE_ADMIN inherits
     * ROLE_CISO, ROLE_SUPER_ADMIN inherits ROLE_ADMIN); `PolicyApproverRolesTest` compares this with security.yaml.
     */
    public const array POOL = ['ROLE_CISO', 'ROLE_TOP_MGMT', 'ROLE_ADMIN', 'ROLE_SUPER_ADMIN'];

    /** Fallback of a template whose roles were all unknown. */
    public const string DEFAULT = 'ROLE_CISO';

    /**
     * @param list<string> $roles
     *
     * @return list<string> the roles the application defines, in the given order; the CISO when none is left
     */
    public static function clean(array $roles): array
    {
        $kept = array_values(array_unique(array_filter(
            $roles,
            static fn (string $role): bool => \in_array($role, RoleNames::RESERVED, true),
        )));

        return $kept === [] ? [self::DEFAULT] : $kept;
    }
}
