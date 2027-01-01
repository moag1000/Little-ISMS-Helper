<?php

declare(strict_types=1);

namespace App\Service\Setup;

use App\Entity\Role;
use App\Entity\User;
use App\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;

/**
 * What {@see SystemRoleSync} deliberately leaves alone, shown and repaired on the repair page (#1755):
 *
 * - standard permissions a system role lacks (an instance from before the role had a permission set),
 * - accounts that hold a system role by name but not its permission set.
 *
 * Nothing is added without a selection: both widen access. The wanted permissions come from
 * {@see SystemRoleDefinitions}, the same list the installation and the update use.
 */
final class SystemRoleRepair
{
    /** Names shown per role; the counts are always complete. */
    public const int SAMPLE = 10;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SystemRoleSync $sync,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    /**
     * @return list<array{name: string, exists: bool, missingPermissions: list<array{name: string, module: ?string, action: string}>, accounts: int, sample: list<string>}>
     */
    public function report(): array
    {
        $roles = [];
        foreach ($this->entityManager->getRepository(Role::class)->findBy(['isSystemRole' => true]) as $role) {
            $roles[(string) $role->getName()] = $role;
        }
        $lacking = $this->accountsLackingTheirSet($roles);

        $details = [];
        foreach (SystemRoleDefinitions::permissions() as [$permissionName, , , $action, $module]) {
            $details[$permissionName] = ['module' => $module, 'action' => $action];
        }
        $report = [];
        foreach (SystemRoleDefinitions::roles() as $name => $definition) {
            $role = $roles[$name] ?? null;
            $held = $role instanceof Role ? $this->heldNames($role) : [];
            $missing = [];
            foreach (array_diff(self::wanted($definition['permissions']), $held) as $permissionName) {
                $missing[] = ['name' => $permissionName, 'module' => $details[$permissionName]['module'] ?? null, 'action' => $details[$permissionName]['action'] ?? ''];
            }
            $emails = array_map(static fn (User $u): string => (string) $u->getEmail(), $lacking[$name] ?? []);
            $report[] = [
                'name' => $name,
                'exists' => $role instanceof Role,
                'missingPermissions' => $missing,
                'accounts' => count($emails),
                'sample' => array_slice($emails, 0, self::SAMPLE),
            ];
        }

        return $report;
    }

    /**
     * Adds the standard permissions to the selected roles and the permission set to every account that
     * holds a selected role by name. Roles or permissions that do not exist yet are created first
     * (the update does the same). One audit entry says what was added.
     *
     * @param list<string> $permissionRoles roles that receive their missing standard permissions
     * @param list<string> $accountRoles    roles whose permission set is given to the accounts lacking it
     *
     * @return array{permissions: array<string, int>, accounts: array<string, int>}
     */
    public function complete(array $permissionRoles, array $accountRoles): array
    {
        $known = array_keys(SystemRoleDefinitions::roles());
        $permissionRoles = array_values(array_intersect($permissionRoles, $known));
        $accountRoles = array_values(array_intersect($accountRoles, $known));
        $result = ['permissions' => [], 'accounts' => []];
        if ($permissionRoles === [] && $accountRoles === []) {
            return $result;
        }

        $this->sync->syncMissing();

        $roles = [];
        foreach ($this->entityManager->getRepository(Role::class)->findBy(['isSystemRole' => true]) as $role) {
            $roles[(string) $role->getName()] = $role;
        }
        $permissionsByName = [];
        foreach ($this->entityManager->getRepository(\App\Entity\Permission::class)->findAll() as $permission) {
            $permissionsByName[(string) $permission->getName()] = $permission;
        }

        $definitions = SystemRoleDefinitions::roles();
        foreach ($permissionRoles as $name) {
            $role = $roles[$name] ?? null;
            if (!$role instanceof Role) {
                continue;
            }
            $added = 0;
            foreach (self::wanted($definitions[$name]['permissions']) as $permissionName) {
                $permission = $permissionsByName[$permissionName] ?? null;
                if ($permission !== null && !$role->getPermissions()->contains($permission)) {
                    $role->addPermission($permission);
                    ++$added;
                }
            }
            $result['permissions'][$name] = $added;
        }

        $lacking = $this->accountsLackingTheirSet($roles);
        foreach ($accountRoles as $name) {
            $role = $roles[$name] ?? null;
            if (!$role instanceof Role) {
                continue;
            }
            $given = 0;
            foreach ($lacking[$name] ?? [] as $user) {
                $user->addCustomRole($role);
                ++$given;
            }
            $result['accounts'][$name] = $given;
        }

        $this->entityManager->flush();
        $this->auditLogger->logCustom(
            'system_roles.repaired',
            'Role',
            null,
            null,
            $result,
            sprintf('System role repair: %d role(s) completed, %d role(s) given to accounts', count($result['permissions']), count($result['accounts'])),
        );

        return $result;
    }

    /**
     * @param array<string, Role> $roles
     *
     * @return array<string, list<User>> role name => accounts holding it without its set
     */
    private function accountsLackingTheirSet(array $roles): array
    {
        $lacking = [];
        $filters = $this->entityManager->getFilters();
        $suspended = $filters->isEnabled('tenant_filter');
        if ($suspended) {
            $filters->suspend('tenant_filter');
        }
        try {
            foreach ($this->entityManager->getRepository(User::class)->findAll() as $user) {
                // An account saved without any role (#1781) is a plain user for every check: it holds that set too.
                foreach ($user->getStoredRoles() ?: ['ROLE_USER'] as $name) {
                    $role = $roles[$name] ?? null;
                    if ($role instanceof Role && !$user->getCustomRoles()->contains($role)) {
                        $lacking[$name][] = $user;
                    }
                }
            }
        } finally {
            if ($suspended) {
                $filters->restore('tenant_filter');
            }
        }

        return $lacking;
    }

    /** @return list<string> */
    private function heldNames(Role $role): array
    {
        return array_values(array_map(static fn ($p): string => (string) $p->getName(), $role->getPermissions()->toArray()));
    }

    /**
     * @param list<string>|'*' $permissions
     *
     * @return list<string>
     */
    private static function wanted(array|string $permissions): array
    {
        return $permissions === '*' ? array_column(SystemRoleDefinitions::permissions(), 0) : $permissions;
    }
}
