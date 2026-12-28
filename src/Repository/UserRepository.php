<?php

declare(strict_types=1);

namespace App\Repository;

use App\Util\LikePattern;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * User Repository
 *
 * Repository for querying User entities with support for Azure SSO integration.
 * Implements PasswordUpgraderInterface for automatic password rehashing.
 *
 * Features:
 * - Azure OAuth/SAML user synchronization
 * - User search by name, email, role
 * - Active user filtering
 * - User statistics and analytics
 * - Recently active user tracking
 *
 * @extends ServiceEntityRepository<User>
 *
 * @method User|null find($id, $lockMode = null, $lockVersion = null)
 * @method User|null findOneBy(array $criteria, array $orderBy = null)
 * @method User[]    findAll()
 * @method User[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly ?\Symfony\Component\Security\Core\Role\RoleHierarchyInterface $roleHierarchy = null,
    ) {
        parent::__construct($registry, User::class);
    }

    /**
     * Used to upgrade (rehash) the user's password automatically over time.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->upgradePasswordHash($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

    /**
     * Find all users with their customRoles eagerly loaded via LEFT JOIN.
     *
     * Replaces bare findAll() on the admin user list, eliminating the N+1
     * pattern where each user.customRoles access triggered an individual
     * SELECT (one per user). Before: 1 + N queries. After: 2 queries.
     *
     * @return User[]
     */
    public function findAllWithRoles(): array
    {
        return $this->createQueryBuilder('u')
            ->leftJoin('u.customRoles', 'cr')
            ->addSelect('cr')
            ->orderBy('u.lastName', \SortDirection::Ascending)
            ->addOrderBy('u.firstName', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Users of the given organisations, roles eager-loaded, same order as
     * {@see findAllWithRoles()} (async user export, {@see \App\Service\User\UserListScope}).
     *
     * @param list<int> $tenantIds
     * @return list<User>
     */
    public function findByTenantIdsWithRoles(array $tenantIds): array
    {
        if ($tenantIds === []) {
            return [];
        }

        return $this->createQueryBuilder('u')
            ->leftJoin('u.customRoles', 'cr')
            ->addSelect('cr')
            ->where('IDENTITY(u.tenant) IN (:tenantIds)')
            ->setParameter('tenantIds', $tenantIds)
            ->orderBy('u.lastName', \SortDirection::Ascending)
            ->addOrderBy('u.firstName', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Find user by Azure Object ID
     */
    public function findByAzureObjectId(string $azureObjectId): ?User
    {
        return $this->createQueryBuilder('u')
            ->andWhere('u.azureObjectId = :azureObjectId')
            ->setParameter('azureObjectId', $azureObjectId)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Find or create user from Azure data
     */
    public function findOrCreateFromAzure(array $azureData): User
    {
        $user = null;

        // Try to find by Azure Object ID first
        if (isset($azureData['id'])) {
            $user = $this->findByAzureObjectId($azureData['id']);
        }

        // Try to find by email if not found
        if (!$user && isset($azureData['email'])) {
            $user = $this->findOneBy(['email' => $azureData['email']]);
        }

        // Create new user if not found
        if (!$user) {
            $user = new User();
            $user->setIsVerified(true); // Azure users are pre-verified
        }

        return $user;
    }

    /**
     * Find active users
     */
    public function findActiveUsers(): array
    {
        return $this->createQueryBuilder('u')
            ->andWhere('u.isActive = :active')
            ->setParameter('active', true)
            ->orderBy('u.lastName', \SortDirection::Ascending)
            ->addOrderBy('u.firstName', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Active users of a tenant who hold the role — themselves or through a
     * non-admin role of the role hierarchy (an ISB who is also CISO counts;
     * an admin who merely inherits ROLE_DPO does not, unless an admin role is
     * asked for). Same rule as ResponsibilityResolver::usersHolding().
     *
     * This is the ONLY role-based lookup for an organisation's users
     * (instance operators aside, see findActiveInstanceOperators()):
     * recipients and approvers are always resolved inside the tenant that
     * owns the record being notified about. Who has to act on a record is
     * answered by the ResponsibilityResolver (owner first, role as fallback).
     *
     * A null / unresolvable tenant yields an empty list instead of "all
     * tenants": a record without an owning tenant has no legitimate
     * recipient pool, and falling back to a global query would recreate the
     * cross-tenant leak.
     *
     * @param string                          $role   Symfony role string (e.g. 'ROLE_DPO')
     * @param \App\Entity\Tenant|int|null     $tenant Tenant entity or id; null → []
     *
     * @return list<User>
     */
    public function findByRoleInTenant(string $role, mixed $tenant = null): array
    {
        $tenantId = null;
        if ($tenant instanceof \App\Entity\Tenant) {
            $tenantId = $tenant->getId();
        } elseif (is_int($tenant)) {
            $tenantId = $tenant;
        }

        if ($tenantId === null) {
            return [];
        }

        /** @var list<User> $users */
        $users = $this->createQueryBuilder('u')
            ->andWhere('u.isActive = :active')
            ->andWhere('u.tenant = :tenantId')
            ->setParameter('active', true)
            ->setParameter('tenantId', $tenantId)
            ->orderBy('u.lastName', \SortDirection::Ascending)
            ->addOrderBy('u.firstName', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        $adminRoles = ['ROLE_ADMIN', 'ROLE_SUPER_ADMIN'];
        $countAdmin = in_array($role, $adminRoles, true);

        return array_values(array_filter($users, function (User $user) use ($role, $adminRoles, $countAdmin): bool {
            $own = $countAdmin ? $user->getRoles() : array_values(array_diff($user->getRoles(), $adminRoles));
            $reachable = $this->roleHierarchy?->getReachableRoleNames($own) ?? $own;

            return in_array($role, $reachable, true);
        }));
    }

    /**
     * Active instance operators (ROLE_SUPER_ADMIN). Operators administer the
     * whole instance, so this pool is deliberately not tenant-scoped. Use it
     * only for operator-only actions (second approver of an organisation
     * suspend / reactivate, TenantStatusService) — never as a recipient or
     * approver pool for an organisation's records; that is findByRoleInTenant().
     *
     * @return list<User>
     */
    public function findActiveInstanceOperators(): array
    {
        /** @var list<User> $rows */
        $rows = $this->createQueryBuilder('u')
            ->andWhere('JSON_TEXT(u.roles) LIKE :role')
            ->andWhere('u.isActive = :active')
            ->setParameter('role', '%"ROLE_SUPER_ADMIN"%')
            ->setParameter('active', true)
            ->orderBy('u.lastName', \SortDirection::Ascending)
            ->addOrderBy('u.firstName', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $rows;
    }

    /**
     * Resolve explicitly configured approver/recipient user ids, restricted
     * to one tenant. Workflow steps store plain user ids; without the tenant
     * restriction an id pointing at another organisation's user would make
     * that user a recipient of this organisation's data.
     *
     * @param array<int|string> $ids
     * @param \App\Entity\Tenant|int|null $tenant Tenant entity or id; null → []
     *
     * @return list<User>
     */
    public function findByIdsInTenant(array $ids, mixed $tenant): array
    {
        $tenantId = $tenant instanceof \App\Entity\Tenant ? $tenant->getId() : (is_int($tenant) ? $tenant : null);
        $ids = array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0));
        if ($tenantId === null || $ids === []) {
            return [];
        }

        /** @var list<User> $rows */
        $rows = $this->createQueryBuilder('u')
            ->andWhere('u.id IN (:ids)')
            ->andWhere('u.tenant = :tenantId')
            ->setParameter('ids', $ids)
            ->setParameter('tenantId', $tenantId)
            ->getQuery()
            ->getResult();
        return $rows;
    }

    /**
     * Find active users in a tenant who can serve as policy approvers.
     *
     * Approver pool = the users who may approve a policy in the document lifecycle
     * ({@see \App\Service\PolicyWizard\PolicyApproverRoles::POOL}: CISO, top management and the
     * admin roles that inherit the CISO), so nobody is offered who could not sign.
     *
     * @param \App\Entity\Tenant|int|null $tenant Tenant entity, id or null for global
     *
     * @return list<User>
     */
    public function findApproversInTenant(mixed $tenant = null): array
    {
        $approverRoles = \App\Service\PolicyWizard\PolicyApproverRoles::POOL;

        $tenantId = null;
        if ($tenant instanceof \App\Entity\Tenant) {
            $tenantId = $tenant->getId();
        } elseif (is_int($tenant)) {
            $tenantId = $tenant;
        }

        $qb = $this->createQueryBuilder('u')
            ->andWhere('u.isActive = :active')
            ->setParameter('active', true);

        $orParts = [];
        foreach ($approverRoles as $idx => $r) {
            $param = 'role' . $idx;
            $orParts[] = sprintf('JSON_TEXT(u.roles) LIKE :%s', $param);
            $qb->setParameter($param, '%"' . $r . '"%');
        }
        $qb->andWhere(implode(' OR ', $orParts));

        if ($tenantId !== null) {
            $qb->andWhere('u.tenant = :tenantId')
               ->setParameter('tenantId', $tenantId);
        }

        $qb->orderBy('u.lastName', \SortDirection::Ascending)
           ->addOrderBy('u.firstName', \SortDirection::Ascending);

        /** @var list<User> $rows */
        $rows = $qb->getQuery()->getResult();
        return $rows;
    }

    /**
     * Find users with custom role
     */
    public function findByCustomRole(string $roleName): array
    {
        return $this->createQueryBuilder('u')
            ->innerJoin('u.customRoles', 'r')
            ->andWhere('r.name = :roleName')
            ->setParameter('roleName', $roleName)
            ->orderBy('u.lastName', \SortDirection::Ascending)
            ->addOrderBy('u.firstName', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Search users by name or email
     */
    public function searchUsers(string $query): array
    {
        $queryBuilder = $this->createQueryBuilder('u');

        return $queryBuilder->andWhere($queryBuilder->expr()->orX(
            $queryBuilder->expr()->like('u.firstName', ':query'),
            $queryBuilder->expr()->like('u.lastName', ':query'),
            $queryBuilder->expr()->like('u.email', ':query')
        ))
            ->setParameter('query', LikePattern::contains($query))
            ->orderBy('u.lastName', \SortDirection::Ascending)
            ->addOrderBy('u.firstName', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Get user statistics
     */
    public function getUserStatistics(): array
    {
        $this->getEntityManager();

        $totalUsers = (int) ($this->createQueryBuilder('u')
            ->select('COUNT(u.id)')
            ->getQuery()
            ->getSingleScalarResult());

        $activeUsers = (int) ($this->createQueryBuilder('u')
            ->select('COUNT(u.id)')
            ->andWhere('u.isActive = :active')
            ->setParameter('active', true)
            ->getQuery()
            ->getSingleScalarResult());

        $azureUsers = (int) ($this->createQueryBuilder('u')
            ->select('COUNT(u.id)')
            ->andWhere('u.authProvider IN (:providers)')
            ->setParameter('providers', ['azure_oauth', 'azure_saml'])
            ->getQuery()
            ->getSingleScalarResult());

        $localUsers = (int) ($this->createQueryBuilder('u')
            ->select('COUNT(u.id)')
            ->andWhere('u.authProvider = :provider OR u.authProvider IS NULL')
            ->setParameter('provider', 'local')
            ->getQuery()
            ->getSingleScalarResult());

        return [
            'total' => $totalUsers,
            'active' => $activeUsers,
            'inactive' => $totalUsers - $activeUsers,
            'azure' => $azureUsers,
            'local' => $localUsers,
        ];
    }

    /**
     * Does any user hold ROLE_SUPER_ADMIN (instance operator) as a stored
     * role? Same LIKE rule as {@see \App\Service\InitialAdminService}.
     */
    public function hasSuperAdmin(): bool
    {
        return (int) $this->createQueryBuilder('u')
            ->select('COUNT(u.id)')
            ->where('JSON_TEXT(u.roles) LIKE :super')
            ->setParameter('super', \App\Service\InitialAdminService::ROLE_SUPER_ADMIN_LIKE)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    /**
     * Same keys as {@see getUserStatistics()}, computed over an already scoped
     * user list (security hotfix: tenant admins must not see global counts).
     *
     * @param list<User> $users
     * @return array{total: int, active: int, inactive: int, azure: int, local: int}
     */
    public function computeStatistics(array $users): array
    {
        $active = count(array_filter($users, static fn (User $u): bool => $u->isActive()));
        $providers = array_map(static fn (User $u): ?string => $u->getAuthProvider(), $users);

        return [
            'total' => count($users),
            'active' => $active,
            'inactive' => count($users) - $active,
            'azure' => count(array_intersect($providers, ['azure_oauth', 'azure_saml'])),
            'local' => count(array_filter($providers, static fn (?string $p): bool => $p === null || $p === 'local')),
        ];
    }

    /**
     * Get recently logged in users
     */
    public function getRecentlyActiveUsers(int $limit = 10): array
    {
        return $this->createQueryBuilder('u')
            ->andWhere('u.lastLoginAt IS NOT NULL')
            ->orderBy('u.lastLoginAt', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Count active users for a given tenant (used by AlvaHint rules).
     */
    public function countActiveByTenant(\App\Entity\Tenant $tenant): int
    {
        return (int) $this->createQueryBuilder('u')
            ->select('COUNT(u.id)')
            ->andWhere('u.tenant = :tenant')
            ->andWhere('u.isActive = :active')
            ->setParameter('tenant', $tenant)
            ->setParameter('active', true)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Other accounts of $tenant that count as colleagues: active ones and ones changed since $since
     * (a deactivation changes the row). One COUNT query. Accounts without an organisation never count here.
     */
    public function countColleaguesIncludingRecentlyChanged(\App\Entity\Tenant $tenant, \App\Entity\User $except, \DateTimeImmutable $since): int
    {
        return (int) $this->createQueryBuilder('u')
            ->select('COUNT(u.id)')
            ->andWhere('u.tenant = :tenant')
            ->andWhere('u.id != :except')
            ->andWhere('u.isActive = :active OR u.updatedAt >= :since')
            ->setParameter('tenant', $tenant)
            ->setParameter('except', $except->getId())
            ->setParameter('active', true)
            ->setParameter('since', $since)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Count the active users of $tenant that hold any of $roleNames — stored
     * directly or through a custom Role entity that may contribute the name
     * ({@see \App\Security\RoleNames::isGrantedByCustomRole()}, the same rule
     * as User::getRoles()) — or whose id is in $userIds. $excludeUserId is not
     * counted. One COUNT query: no user is hydrated.
     *
     * $roleNames are matched literally; the caller expands them through the
     * role hierarchy first (FourEyesValidator: every role that REACHES the
     * required one).
     *
     * @param list<string> $roleNames
     * @param list<int>    $userIds
     */
    public function countActiveInTenantHoldingAny(
        \App\Entity\Tenant $tenant,
        array $roleNames,
        array $userIds = [],
        ?int $excludeUserId = null,
    ): int {
        $roleNames = array_values(array_unique(array_filter($roleNames, static fn (string $r): bool => $r !== '')));
        $userIds = array_values(array_unique(array_filter($userIds, static fn (int $id): bool => $id > 0)));
        if ($roleNames === [] && $userIds === []) {
            return 0;
        }

        $qb = $this->createQueryBuilder('u')
            ->select('COUNT(DISTINCT u.id)')
            ->leftJoin('u.customRoles', 'cr')
            ->andWhere('u.tenant = :tenant')
            ->andWhere('u.isActive = :active')
            ->setParameter('tenant', $tenant)
            ->setParameter('active', true);

        $matches = $qb->expr()->orX();
        $plainCustom = [];
        $systemOnlyCustom = [];
        foreach ($roleNames as $i => $role) {
            $matches->add('JSON_TEXT(u.roles) LIKE :role' . $i);
            $qb->setParameter('role' . $i, '%"' . $role . '"%');
            if (!\App\Security\RoleNames::isReserved($role)) {
                $plainCustom[] = $role;
            } elseif (\App\Security\RoleNames::isGrantedByCustomRole($role, true)) {
                $systemOnlyCustom[] = $role;
            }
        }
        if ($plainCustom !== []) {
            $matches->add('cr.name IN (:plainCustom)');
            $qb->setParameter('plainCustom', $plainCustom);
        }
        if ($systemOnlyCustom !== []) {
            $matches->add('(cr.name IN (:systemCustom) AND cr.isSystemRole = :systemRole)');
            $qb->setParameter('systemCustom', $systemOnlyCustom);
            $qb->setParameter('systemRole', true);
        }
        if ($userIds !== []) {
            $matches->add('u.id IN (:userIds)');
            $qb->setParameter('userIds', $userIds);
        }
        $qb->andWhere($matches);

        if ($excludeUserId !== null) {
            $qb->andWhere('u.id <> :excludeUserId')->setParameter('excludeUserId', $excludeUserId);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * Active users of one tenant, sorted by name — the assignee choices of the
     * bulk "assign" action.
     *
     * @return list<User>
     */
    public function findActiveByTenant(\App\Entity\Tenant $tenant): array
    {
        /** @var list<User> $users */
        // Custom roles come along: role checks over all users (who is reminded, who may
        // approve) read them per user otherwise — one query per person (S31).
        $users = $this->createQueryBuilder('u')
            ->leftJoin('u.customRoles', 'customRole')
            ->addSelect('customRole')
            ->andWhere('u.tenant = :tenant')
            ->andWhere('u.isActive = :active')
            ->setParameter('tenant', $tenant)
            ->setParameter('active', true)
            ->orderBy('u.lastName', \SortDirection::Ascending)
            ->addOrderBy('u.firstName', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $users;
    }

    /**
     * Count users with NO tenant assignment. Such accounts cannot see any
     * multi-tenant data (controls, risks, VVT, …) because every repository
     * scopes to `u.tenant = :tenant`. Surfaced on the Tenant-Admin index
     * so admins notice orphan accounts.
     */
    public function countOrphan(): int
    {
        return (int) $this->createQueryBuilder('u')
            ->select('COUNT(u.id)')
            ->andWhere('u.tenant IS NULL')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return User[]
     */
    public function findOrphan(): array
    {
        return $this->createQueryBuilder('u')
            ->andWhere('u.tenant IS NULL')
            ->orderBy('u.email', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }
}
