<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\Attribute\Option;
use Exception;
use App\Entity\Permission;
use App\Entity\Role;
use App\Entity\User;
use App\Repository\PermissionRepository;
use App\Repository\RoleRepository;
use App\Repository\UserRepository;
use App\Service\AuditLogger;
use App\Service\Setup\SystemRoleDefinitions;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:setup-permissions',
    description: 'Initialize default permissions, roles and admin user',
)]
class SetupPermissionsCommand
{
    public function __construct(private readonly EntityManagerInterface $entityManager, private readonly PermissionRepository $permissionRepository, private readonly RoleRepository $roleRepository, private readonly UserRepository $userRepository, private readonly UserPasswordHasherInterface $userPasswordHasher, private readonly AuditLogger $auditLogger, private readonly ?\App\Repository\TenantRepository $tenantRepository = null)
    {
    }

    public function __invoke(
        #[Option(name: 'reset', description: 'Reset all permissions and roles (WARNING: deletes existing data)')]
        bool $reset = false,
        #[Option(name: 'admin-email', description: 'Create admin user with this email')]
        ?string $adminEmail = null,
        #[Option(name: 'admin-password', description: 'Password for admin user')]
        ?string $adminPassword = null,
        #[Option(name: 'admin-firstname', description: 'First name for admin user')]
        string $adminFirstname = 'Admin',
        #[Option(name: 'admin-lastname', description: 'Last name for admin user')]
        string $adminLastname = 'User',
        ?SymfonyStyle $symfonyStyle = null
    ): int {
        // Before anything is written: a weak first password must not leave a half-built installation behind (#1710).
        if ($adminEmail && $adminPassword && ($refusal = \App\Service\PasswordPolicyResolver::setupRefusal($adminPassword)) !== null) {
            $symfonyStyle->error('Admin account not created. ' . $refusal);

            return Command::FAILURE;
        }
        if ($reset) {
            if (!$symfonyStyle->confirm('This will delete all existing permissions and roles. Continue?', false)) {
                $symfonyStyle->warning('Operation cancelled.');
                return Command::SUCCESS;
            }

            $this->resetPermissions();
            $symfonyStyle->success('Reset completed.');
        }
        $symfonyStyle->title('Setting up Permissions and Roles');
        // Ensure EntityManager is in a clean state (important when called from web context)
        // Roll back ALL nested transactions/savepoints, not just one level
        $connection = $this->entityManager->getConnection();
        // Get transaction nesting level (Doctrine uses this internally)
        while ($connection->isTransactionActive()) {
            try {
                $connection->rollBack();
            } catch (Exception) {
                // If rollback fails due to missing savepoint, close the connection
                // Doctrine will automatically reconnect on next use
                try {
                    $connection->close();
                } catch (Exception $closeException) {
                    $symfonyStyle->warning('Could not close database connection: ' . $closeException->getMessage());
                }
                break; // Exit loop to avoid infinite attempts
            }
        }
        // Clear EntityManager to reset any cached state
        $this->entityManager->clear();
        // Create permissions
        $symfonyStyle->section('Creating Permissions');
        $this->createPermissions($symfonyStyle);
        // Create roles
        $symfonyStyle->section('Creating Roles');
        $this->createRoles($symfonyStyle);
        // Create admin user if requested
        if ($adminEmail && $adminPassword) {
            $symfonyStyle->section('Creating Admin User');
            $this->createAdminUser(
                $adminEmail,
                $adminPassword,
                $adminFirstname,
                $adminLastname,
                $symfonyStyle
            );
        }
        $symfonyStyle->success('Permissions and roles setup completed successfully!');
        return Command::SUCCESS;
    }

    private function resetPermissions(): void
    {
        $conn = $this->entityManager->getConnection();

        // Capture the pre-state so the audit entry says what was actually
        // dropped — raw DELETEs on the junction tables bypass the Doctrine
        // lifecycle and would otherwise leave no trace at all.
        $userRoles = (int) $conn->fetchOne('SELECT COUNT(*) FROM user_roles');
        $rolePermissions = (int) $conn->fetchOne('SELECT COUNT(*) FROM role_permissions');

        // Delete all user_roles and role_permissions first (junction tables)
        $conn->executeStatement('DELETE FROM user_roles');
        $conn->executeStatement('DELETE FROM role_permissions');

        // Delete all permissions and roles
        $permissions = $this->entityManager->createQuery('DELETE FROM App\Entity\Permission')->execute();
        $roles = $this->entityManager->createQuery('DELETE FROM App\Entity\Role')->execute();

        // Wiping the whole RBAC graph is a security-relevant administrative
        // act and must be reconstructable (ISO 27001 Cl. 7.5.3, A.5.15/A.5.18).
        $this->auditLogger->logBulk(
            'rbac.reset',
            'Role',
            [
                'user_role_assignments_deleted' => $userRoles,
                'role_permission_links_deleted' => $rolePermissions,
                'permissions_deleted' => (int) $permissions,
                'roles_deleted' => (int) $roles,
                'command' => 'app:setup-permissions --reset',
            ],
            [],
            'RBAC reset: all roles, permissions and assignments deleted before re-seeding',
        );
    }

    private function createPermissions(SymfonyStyle $symfonyStyle): void
    {
        // Each entry: [name, description, category, action, module, frameworkReference]
        // module must match a key from config/modules.yaml; frameworkReference is free-form.
        $permissions = SystemRoleDefinitions::permissions();

        $count = 0;
        foreach ($permissions as $permData) {
            $existingPerm = $this->permissionRepository->findByName($permData[0]);
            if (!$existingPerm instanceof Permission) {
                $permission = new Permission();
                $permission->setName($permData[0]);
                $permission->setDescription($permData[1]);
                $permission->setCategory($permData[2]);
                $permission->setAction($permData[3]);
                $permission->setModule($permData[4] ?? null);
                $permission->setFrameworkReference($permData[5] ?? null);
                $permission->setIsSystemPermission(true);

                $this->entityManager->persist($permission);
                $count++;
            } else {
                // Backfill module + frameworkReference for existing permissions (idempotent)
                if ($existingPerm->getModule() === null && isset($permData[4])) {
                    $existingPerm->setModule($permData[4]);
                }
                if ($existingPerm->getFrameworkReference() === null && isset($permData[5])) {
                    $existingPerm->setFrameworkReference($permData[5]);
                }
            }
        }

        try {
            $this->entityManager->flush();
            $symfonyStyle->success("Created $count permissions.");
        } catch (Exception $e) {
            $symfonyStyle->error("Failed to create permissions: " . $e->getMessage());
            throw $e;
        }
    }

    private function createRoles(SymfonyStyle $symfonyStyle): void
    {
        $roles = SystemRoleDefinitions::roles();

        $created = 0;
        $updated = 0;
        foreach ($roles as $roleName => $roleData) {
            $existingRole = $this->roleRepository->findByName($roleName);
            if (!$existingRole instanceof Role) {
                $role = new Role();
                $role->setName($roleName);
                $role->setDescription($roleData['description']);
                $role->setIsSystemRole(true);
                $this->entityManager->persist($role);
                $created++;
            } else {
                $role = $existingRole;
            }

            // Sync permissions — add any missing ones (idempotent upsert)
            if ($roleData['permissions'] === '*') {
                // Admin gets all permissions
                $allPermissions = $this->permissionRepository->findAll();
                foreach ($allPermissions as $allPermission) {
                    $role->addPermission($allPermission);
                }
            } else {
                $existingPermNames = array_map(
                    fn (Permission $p) => $p->getName(),
                    $role->getPermissions()->toArray()
                );
                foreach ($roleData['permissions'] as $permName) {
                    if (in_array($permName, $existingPermNames, true)) {
                        continue;
                    }
                    $permission = $this->permissionRepository->findByName($permName);
                    if ($permission instanceof Permission) {
                        $role->addPermission($permission);
                        $updated++;
                    }
                }
            }
        }

        try {
            $this->entityManager->flush();
            $symfonyStyle->success("Created $created roles, updated $updated role-permission assignments.");
        } catch (Exception $e) {
            $symfonyStyle->error("Failed to create roles: " . $e->getMessage());
            throw $e;
        }
    }

    private function createAdminUser(string $email, string $password, string $firstName, string $lastName, SymfonyStyle $symfonyStyle): void
    {
        $existingUser = $this->userRepository->findOneBy(['email' => $email]); // @phpstan-ignore tenant.unscopedBackgroundQuery (operator CLI finds an account by e-mail across organisations)
        if ($existingUser) {
            $symfonyStyle->warning("User with email $email already exists.");
            return;
        }

        $user = new User();
        $user->setEmail($email);
        $user->setFirstName($firstName);
        $user->setLastName($lastName);
        // Security hotfix 3.15.3: ROLE_ADMIN is scoped to its own tenant tree,
        // so the installer must be the instance operator. Only the first
        // operator is created this way; later admins stay ROLE_ADMIN.
        $isOperator = !$this->userRepository->hasSuperAdmin();
        $user->setRoles($isOperator ? ['ROLE_ADMIN', 'ROLE_SUPER_ADMIN'] : ['ROLE_ADMIN']);
        // The instance operator stays without an organisation (instance-wide,
        // like SetupTenantBootstrapper::assignAccountsWithoutOrganisation()).
        // Any other admin without an organisation would see no organisation's
        // data; on a single-organisation installation it belongs to the sole one.
        $user->setTenant($isOperator ? null : $this->tenantRepository?->findSoleTenant());
        $user->setAuthProvider('local');
        $user->setIsActive(true);
        $user->setIsVerified(true);

        $hashedPassword = $this->userPasswordHasher->hashPassword($user, $password);
        $user->setPassword($hashedPassword);

        $this->entityManager->persist($user);

        try {
            $this->entityManager->flush();
            $symfonyStyle->success(sprintf(
                'Admin user created: %s %s (%s)%s',
                $firstName,
                $lastName,
                $email,
                in_array('ROLE_SUPER_ADMIN', $user->getStoredRoles(), true) ? ' with ROLE_SUPER_ADMIN (instance operator)' : '',
            ));
        } catch (Exception $e) {
            $symfonyStyle->error("Failed to create admin user: " . $e->getMessage());
            throw $e;
        }
    }
}
