<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\Tenant;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Role\RoleHierarchy;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

/**
 * Shared helper for voter unit tests.
 *
 * Provides a real {@see RoleHierarchy} instance matching the application's
 * `security.yaml` role_hierarchy. Use a real instance (not a mock) because
 * voters call `getReachableRoleNames()` and rely on the actual expansion
 * logic — mocking would require duplicating that logic in every test.
 */
final class VoterTestHelper
{
    /**
     * Builds a role hierarchy that mirrors the production
     * `config/packages/security.yaml` role_hierarchy section.
     */
    public static function createRoleHierarchy(): RoleHierarchyInterface
    {
        return new RoleHierarchy([
            'ROLE_AUDITOR'            => ['ROLE_USER'],
            'ROLE_MANAGER'            => ['ROLE_USER', 'ROLE_AUDITOR'],
            'ROLE_CISO'               => ['ROLE_MANAGER'],
            'ROLE_RISK_MANAGER'       => ['ROLE_MANAGER'],
            'ROLE_DPO'                => ['ROLE_MANAGER'],
            'ROLE_COMPLIANCE_MANAGER' => ['ROLE_MANAGER'],
            'ROLE_ISB'                => ['ROLE_MANAGER'],
            'ROLE_BCM_OFFICER'        => ['ROLE_MANAGER'],
            'ROLE_TOP_MGMT'           => ['ROLE_AUDITOR'],
            'ROLE_ADMIN'              => [
                'ROLE_USER',
                'ROLE_AUDITOR',
                'ROLE_MANAGER',
                'ROLE_CISO',
                'ROLE_RISK_MANAGER',
                'ROLE_DPO',
                'ROLE_COMPLIANCE_MANAGER',
                'ROLE_ISB',
                'ROLE_BCM_OFFICER',
                // ROLE_TOP_MGMT deliberately not inherited (ISO 27001 5.1 — Leitung is assigned explicitly).
            ],
            'ROLE_SUPER_ADMIN' => [
                'ROLE_ADMIN',
                'ROLE_ALLOWED_TO_SWITCH',
                'ROLE_GROUP_CISO',
                'ROLE_KONZERN_AUDITOR',
            ],
            'ROLE_GROUP_CISO'      => ['ROLE_USER'],
            'ROLE_KONZERN_AUDITOR' => ['ROLE_USER'],
        ]);
    }

    /** Real tenant with a fixed id, optionally below a parent (holding tree). */
    public static function tenant(int $id, ?Tenant $parent = null): Tenant
    {
        $tenant = new Tenant();
        $property = new \ReflectionProperty(Tenant::class, 'id');
        $property->setValue($tenant, $id);
        if ($parent instanceof Tenant) {
            $tenant->setParent($parent);
        }

        return $tenant;
    }

    /**
     * Stubbed user with id, roles, tenant and active flag (the fields voters read).
     *
     * @param list<string> $roles
     */
    public static function user(int $id, array $roles, ?Tenant $tenant, bool $active = true): User
    {
        $user = new class () extends User {
            public int $fakeId = 0;
            /** @var list<string> */
            public array $fakeRoles = [];
            public ?Tenant $fakeTenant = null;
            public bool $fakeActive = true;

            public function getId(): ?int
            {
                return $this->fakeId;
            }

            public function getRoles(): array
            {
                return $this->fakeRoles;
            }

            public function getTenant(): ?Tenant
            {
                return $this->fakeTenant;
            }

            public function isActive(): bool
            {
                return $this->fakeActive;
            }
        };
        $user->fakeId = $id;
        $user->fakeRoles = $roles;
        $user->fakeTenant = $tenant;
        $user->fakeActive = $active;

        return $user;
    }

    public static function token(User $user): UsernamePasswordToken
    {
        return new UsernamePasswordToken($user, 'main', $user->getRoles());
    }
}
