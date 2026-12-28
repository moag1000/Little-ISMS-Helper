<?php

declare(strict_types=1);

namespace App\Service\Setup;

use App\Entity\Permission;
use App\Entity\Role;
use App\Repository\PermissionRepository;
use App\Repository\RoleRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Brings system permissions and system roles of an instance up to what
 * {@see SystemRoleDefinitions} defines, without taking back a decision of its admins (#1751).
 *
 * - a missing permission is created,
 * - a missing role is created with its whole permission set,
 * - an existing role only receives permissions that were created in this very run: a permission an
 *   admin removed from a role stays removed, because it already existed on an earlier run.
 *
 * Idempotent; the second run changes nothing. `app:setup-permissions` stays the full resync.
 */
final class SystemRoleSync
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PermissionRepository $permissionRepository,
        private readonly RoleRepository $roleRepository,
    ) {
    }

    /** @return array{permissions: int, roles: int, links: int} */
    public function syncMissing(): array
    {
        /** @var array<string, Permission> $permissions */
        $permissions = [];
        $newPermissions = [];
        foreach (SystemRoleDefinitions::permissions() as [$name, $description, $category, $action, $module, $reference]) {
            $permission = $this->permissionRepository->findByName($name);
            if (!$permission instanceof Permission) {
                $permission = (new Permission())
                    ->setName($name)
                    ->setDescription($description)
                    ->setCategory($category)
                    ->setAction($action)
                    ->setModule($module)
                    ->setFrameworkReference($reference)
                    ->setIsSystemPermission(true);
                $this->entityManager->persist($permission);
                $newPermissions[$name] = true;
            }
            $permissions[$name] = $permission;
        }

        $createdRoles = 0;
        $links = 0;
        foreach (SystemRoleDefinitions::roles() as $roleName => $definition) {
            $role = $this->roleRepository->findByName($roleName);
            $isNew = !$role instanceof Role;
            if ($isNew) {
                $role = (new Role())->setName($roleName)->setDescription($definition['description'])->setIsSystemRole(true);
                $this->entityManager->persist($role);
                ++$createdRoles;
            }
            $wanted = $definition['permissions'] === '*' ? array_keys($permissions) : $definition['permissions'];
            foreach ($wanted as $name) {
                if (!isset($permissions[$name]) || (!$isNew && !isset($newPermissions[$name]))) {
                    continue;
                }
                if (!$role->getPermissions()->contains($permissions[$name])) {
                    $role->addPermission($permissions[$name]);
                    ++$links;
                }
            }
        }
        $this->entityManager->flush();

        return ['permissions' => count($newPermissions), 'roles' => $createdRoles, 'links' => $links];
    }
}
