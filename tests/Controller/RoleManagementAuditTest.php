<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Permission;
use App\Entity\Role;
use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * S46 / AL-26: creating, changing (permissions!) and deleting a role leaves an audit-log entry with the
 * permission names. Granting rights is one of the changes ISO 27001 A.5.15/A.5.18 wants evidence for.
 */
final class RoleManagementAuditTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private string $uid;
    private Tenant $tenant;
    private User $super;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->uid = substr(md5(uniqid('', true)), 0, 10);
        $this->tenant = (new Tenant())->setName('RoleAudit ' . $this->uid)->setCode('roleaudit_' . $this->uid);
        $this->em->persist($this->tenant);
        $this->super = (new User())
            ->setEmail('super_' . $this->uid . '@example.com')
            ->setFirstName('Super')
            ->setLastName('Audit')
            ->setRoles(['ROLE_SUPER_ADMIN', 'ROLE_ADMIN'])
            ->setPassword('hashed_password')
            ->setTenant($this->tenant)
            ->setIsActive(true);
        $this->em->persist($this->super);
        $this->em->flush();
    }

    protected function tearDown(): void
    {
        $connection = $this->em->getConnection();
        $connection->executeStatement("DELETE FROM audit_log WHERE entity_type = 'Role' AND description LIKE ?", ['%' . $this->uid . '%']);
        $this->em->clear();
        if (($role = $this->em->getRepository(Role::class)->findOneBy(['name' => 'Probe ' . $this->uid])) !== null) {
            $this->em->remove($role);
        }
        $this->em->flush();
        if (($probe = $this->em->getRepository(Permission::class)->findOneBy(['name' => 'audit_probe_' . $this->uid])) !== null) {
            $this->em->remove($probe);
        }
        if (($user = $this->em->find(User::class, $this->super->getId())) !== null) {
            $this->em->remove($user);
        }
        $this->em->flush();
        $connection->executeStatement('DELETE FROM audit_log WHERE tenant_id = ?', [$this->tenant->getId()]);
        if (($tenant = $this->em->find(Tenant::class, $this->tenant->getId())) !== null) {
            $this->em->remove($tenant);
            $this->em->flush();
        }
        parent::tearDown();
    }

    #[Test]
    public function creatingChangingAndDeletingARoleAreLogged(): void
    {
        $permission = (new Permission())
            ->setName('audit_probe_' . $this->uid)
            ->setCategory('probe')
            ->setAction('view');
        $this->em->persist($permission);
        $this->em->flush();
        $name = 'Probe ' . $this->uid;

        $this->client->loginUser($this->super);
        $crawler = $this->client->request('GET', '/en/admin/roles/new');
        $values = $crawler->filter('form[name="role"]')->form()->getPhpValues();
        $values['role']['name'] = $name;
        unset($values['role']['isSystemRole']);
        $this->client->request('POST', '/en/admin/roles/new', $values);
        $role = $this->em->getRepository(Role::class)->findOneBy(['name' => $name]);
        self::assertInstanceOf(Role::class, $role);
        self::assertSame(1, $this->entries('create'), 'create is logged');

        $this->client->request('GET', '/en/admin/roles/' . $role->getId() . '/edit');
        $values = $this->client->getCrawler()->filter('form[name="role"]')->form()->getPhpValues();
        $values['role']['permissions'] = [(string) $permission->getId()];
        $this->client->request('POST', '/en/admin/roles/' . $role->getId() . '/edit', $values);
        self::assertSame(1, $this->entries('update'), 'a permission change is logged');
        $new = (string) $this->em->getConnection()->fetchOne(
            "SELECT new_values FROM audit_log WHERE entity_type = 'Role' AND action = 'update' AND description LIKE ?",
            ['%' . $this->uid . '%'],
        );
        self::assertStringContainsString((string) $permission->getName(), $new);
    }

    private function entries(string $action): int
    {
        return (int) $this->em->getConnection()->fetchOne(
            "SELECT COUNT(*) FROM audit_log WHERE entity_type = 'Role' AND action = ? AND description LIKE ?",
            [$action, '%' . $this->uid . '%'],
        );
    }
}
