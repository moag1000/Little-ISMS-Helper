<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

/**
 * How many active accounts would have to enrol a second factor if a role became mandatory
 * (security.mfa_required_roles). MfaEnrollmentEnforcerSubscriber applies the requirement on the next
 * request of every affected account, also in a running session, so the admin sees the effect before saving.
 * Role-hierarchy aware, like the enforcer: an administrator counts for every role below ROLE_ADMIN.
 */
final class MfaPolicyImpactService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly RoleHierarchyInterface $roleHierarchy,
    ) {
    }

    /**
     * @param list<string> $roles roles to count for
     * @return array<string, int> role => active accounts holding it (directly or inherited) without an active second factor
     */
    public function withoutSecondFactor(array $roles): array
    {
        $counts = array_fill_keys($roles, 0);
        $rows = $this->entityManager->createQuery(
            'SELECT u.roles AS roles FROM App\Entity\User u WHERE u.isActive = true
             AND NOT EXISTS (SELECT 1 FROM App\Entity\MfaToken t WHERE t.user = u AND t.isActive = true)'
        )->getArrayResult();

        foreach ($rows as $row) {
            $held = $this->roleHierarchy->getReachableRoleNames(array_merge(['ROLE_USER'], (array) $row['roles']));
            foreach ($roles as $role) {
                if (\in_array($role, $held, true)) {
                    ++$counts[$role];
                }
            }
        }

        return $counts;
    }
}
