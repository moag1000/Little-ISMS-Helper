<?php

declare(strict_types=1);

namespace App\Tests\Service\Setup;

use App\Entity\Permission;
use App\Entity\Role;
use App\EventListener\SystemRoleSetListener;
use App\Service\Setup\SystemRoleDefinitions;
use App\Service\Setup\SystemRoleSync;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** #1751: the update brings missing system roles and permissions to an instance that was set up before they existed. */
final class SystemRoleSyncTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private SystemRoleSync $sync;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->sync = self::getContainer()->get(SystemRoleSync::class);
        $this->sync->syncMissing();
        $this->em->clear();
    }

    private function role(string $name): ?Role
    {
        return $this->em->getRepository(Role::class)->findOneBy(['name' => $name]);
    }

    /** @return list<string> */
    private function permissionNames(Role $role): array
    {
        $names = array_map(static fn (Permission $p): string => (string) $p->getName(), $role->getPermissions()->toArray());
        sort($names);

        return $names;
    }

    #[Test]
    public function aMissingRoleIsCreatedWithItsWholeSet(): void
    {
        $leitung = $this->role('ROLE_TOP_MGMT');
        self::assertInstanceOf(Role::class, $leitung);
        $this->em->remove($leitung);
        $this->em->flush();
        $this->em->clear();

        $done = $this->sync->syncMissing();
        $this->em->clear();

        self::assertSame(1, $done['roles']);
        $created = $this->role('ROLE_TOP_MGMT');
        self::assertInstanceOf(Role::class, $created);
        self::assertTrue($created->isSystemRole());
        $expected = SystemRoleDefinitions::roles()['ROLE_TOP_MGMT']['permissions'];
        sort($expected);
        self::assertSame($expected, $this->permissionNames($created));
    }

    #[Test]
    public function aPermissionAnAdminRemovedStaysRemoved(): void
    {
        $manager = $this->role('ROLE_MANAGER');
        self::assertInstanceOf(Role::class, $manager);
        $removed = null;
        foreach ($manager->getPermissions() as $permission) {
            if ($permission->getName() === 'risk.approve') {
                $removed = $permission;
            }
        }
        self::assertInstanceOf(Permission::class, $removed);
        $manager->removePermission($removed);
        $this->em->flush();
        $this->em->clear();

        $done = $this->sync->syncMissing();
        $this->em->clear();

        self::assertSame(['permissions' => 0, 'roles' => 0, 'links' => 0], $done);
        self::assertNotContains('risk.approve', $this->permissionNames($this->role('ROLE_MANAGER')));
    }

    #[Test]
    public function aNewPermissionReachesTheRolesThatDefineIt(): void
    {
        $permission = $this->em->getRepository(Permission::class)->findOneBy(['name' => 'kpi.view']);
        self::assertInstanceOf(Permission::class, $permission);
        foreach ($this->em->getRepository(Role::class)->findAll() as $role) {
            $role->removePermission($permission);
        }
        $this->em->flush();
        $this->em->remove($permission);
        $this->em->flush();
        $this->em->clear();

        $done = $this->sync->syncMissing();
        $this->em->clear();

        self::assertSame(1, $done['permissions']);
        self::assertContains('kpi.view', $this->permissionNames($this->role('ROLE_TOP_MGMT')));
    }

    #[Test]
    public function everyRoleTheFormFollowsHasADefinition(): void
    {
        $defined = array_keys(SystemRoleDefinitions::roles());
        foreach (SystemRoleSetListener::FOLLOWED_ROLES as $name) {
            if ($name === 'ROLE_SUPER_ADMIN') {
                continue; // the voter lets it through, it needs no set
            }
            self::assertContains($name, $defined, $name . ' has no definition, so no instance can get its set');
        }
    }
}
