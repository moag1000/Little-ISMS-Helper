<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\Role;
use App\Entity\Tenant;
use App\Entity\User;
use App\Service\Setup\SystemRoleDefinitions;
use App\Service\Setup\SystemRoleRepair;
use App\Service\Setup\SystemRoleSync;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * #1755: the repair page shows missing standard permissions and accounts without the set of their role; adding
 * takes an explicit selection, a super administrator and a valid token, and never happens on a GET.
 */
final class SystemRoleRepairControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        self::getContainer()->get(SystemRoleSync::class)->syncMissing();
        // Start from complete roles: the test database holds older, thinner sets.
        self::getContainer()->get(SystemRoleRepair::class)->complete(array_keys(SystemRoleDefinitions::roles()), []);
    }

    #[Test]
    public function theReportNamesWhatIsMissingFromTheSameListTheInstallationUses(): void
    {
        $auditor = $this->role('ROLE_AUDITOR');
        $removed = $this->permissionOf($auditor, 'audit.view');
        $auditor->removePermission($removed);
        $account = $this->account('ROLE_AUDITOR', withSet: false);
        $this->em->flush();

        $row = $this->row('ROLE_AUDITOR');
        self::assertContains('audit.view', array_column($row['missingPermissions'], 'name'));
        self::assertGreaterThanOrEqual(1, $row['accounts']);
        self::assertNotSame([], $row['sample']);
        self::assertNotNull($account->getId());
    }

    #[Test]
    public function anAccountSavedWithoutAnyRoleCountsAsAPlainUserWithoutItsSet(): void
    {
        $before = $this->row('ROLE_USER')['accounts'];
        $account = $this->account('ROLE_USER', withSet: false);
        // Written around the listener (which now gives the set on a role change): an old account as SAML/Azure sign-in stored it.
        $this->em->getConnection()->executeStatement('UPDATE users SET roles = :r WHERE id = :id', ['r' => '[]', 'id' => $account->getId()]);
        $this->em->clear();

        self::assertSame($before + 1, $this->row('ROLE_USER')['accounts']);
    }

    #[Test]
    public function aGetNeverChangesAnythingAndATenantAdminDoesNotSeeThePage(): void
    {
        $auditor = $this->role('ROLE_AUDITOR');
        $removed = $this->permissionOf($auditor, 'audit.view');
        $auditor->removePermission($removed);
        $this->em->flush();

        $this->client->loginUser($this->account('ROLE_ADMIN'));
        $this->client->request('GET', '/de/admin/data-repair/system-roles');
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser($this->account('ROLE_SUPER_ADMIN'));
        $this->client->request('GET', '/de/admin/data-repair/system-roles');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Super-Administrator hat bewusst keinen Rechtesatz', $this->client->getResponse()->getContent());
        $this->em->clear();
        self::assertFalse($this->role('ROLE_AUDITOR')->getPermissions()->contains($removed), 'viewing adds nothing');
    }

    #[Test]
    public function onlyWhatIsTickedIsAddedAndItIsAudited(): void
    {
        $auditor = $this->role('ROLE_AUDITOR');
        $user = $this->role('ROLE_USER');
        $removedAuditor = $this->permissionOf($auditor, 'audit.view');
        $removedUser = $this->permissionOf($user, 'risk.view');
        $auditor->removePermission($removedAuditor);
        $user->removePermission($removedUser);
        $lacking = $this->account('ROLE_MANAGER', withSet: false);
        $this->em->flush();
        $removedAuditorId = $removedAuditor->getId();
        $removedUserId = $removedUser->getId();
        $lackingId = $lacking->getId();

        $this->client->loginUser($this->account('ROLE_SUPER_ADMIN'));
        $this->client->request('POST', '/de/admin/data-repair/system-roles/apply', ['permissions' => ['ROLE_AUDITOR'], '_token' => 'wrong']);
        $this->em->clear();
        self::assertFalse($this->hasPermission('ROLE_AUDITOR', $removedAuditorId), 'a wrong token changes nothing');

        $this->submitTicked(['permissions' => 'ROLE_AUDITOR']);
        self::assertResponseRedirects();
        $this->em->clear();
        self::assertTrue($this->hasPermission('ROLE_AUDITOR', $removedAuditorId), 'the ticked role is completed');
        self::assertFalse($this->hasPermission('ROLE_USER', $removedUserId), 'the role that was not ticked stays as it is');
        $held = $this->em->find(User::class, $lackingId)->getCustomRoles()->map(static fn (Role $r) => $r->getName())->toArray();
        self::assertNotContains('ROLE_MANAGER', $held, 'accounts get their set only when that is ticked as well');

        $this->submitTicked(['accounts' => 'ROLE_MANAGER']);
        $this->em->clear();
        $held = $this->em->find(User::class, $lackingId)->getCustomRoles()->map(static fn (Role $r) => $r->getName())->toArray();
        self::assertContains('ROLE_MANAGER', $held);
        $audit = $this->em->getConnection()->fetchOne("SELECT COUNT(*) FROM audit_log WHERE action = 'system_roles.repaired'");
        self::assertGreaterThanOrEqual(2, (int) $audit);
    }

    /** @return array{name: string, exists: bool, missingPermissions: list<array{name: string, module: ?string, action: string}>, accounts: int, sample: list<string>} */
    private function row(string $name): array
    {
        foreach (self::getContainer()->get(SystemRoleRepair::class)->report() as $row) {
            if ($row['name'] === $name) {
                return $row;
            }
        }
        self::fail('role not in report');
    }

    /** Submits the page's form with exactly one box ticked. */
    private function submitTicked(array $tick): void
    {
        $crawler = $this->client->request('GET', '/de/admin/data-repair/system-roles');
        $form = $crawler->selectButton('Ausgewählte ergänzen')->form();
        foreach ($tick as $field => $value) {
            foreach ($form[$field] as $box) {
                if ($box->availableOptionValues() === [$value]) {
                    $box->tick();
                }
            }
        }
        $this->client->submit($form);
    }

    private function permissionOf(Role $role, string $name): \App\Entity\Permission
    {
        foreach ($role->getPermissions() as $permission) {
            if ($permission->getName() === $name) {
                return $permission;
            }
        }
        self::fail($name . ' not held by ' . $role->getName());
    }

    private function role(string $name): Role
    {
        return $this->em->getRepository(Role::class)->findOneBy(['name' => $name]);
    }

    private function hasPermission(string $role, int $permissionId): bool
    {
        foreach ($this->role($role)->getPermissions() as $permission) {
            if ($permission->getId() === $permissionId) {
                return true;
            }
        }

        return false;
    }

    private function account(string $role, bool $withSet = true): User
    {
        $tenant = $this->em->getRepository(Tenant::class)->findOneBy([]) ?? (new Tenant())->setName('T')->setCode('t' . uniqid());
        $this->em->persist($tenant);
        $user = (new User())->setEmail('rep_' . uniqid() . '@example.com')->setFirstName('R')->setLastName('P')->setRoles([$role])->setTenant($tenant)->setIsActive(true);
        $user->setPassword('x');
        $this->em->persist($user);
        $this->em->flush();
        if (!$withSet) {
            $user->removeCustomRole($this->role($role));
            $this->em->flush();
        }

        return $user;
    }
}
