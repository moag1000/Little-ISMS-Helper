<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Role;
use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Security hotfix (M3): the user form offered custom roles named like
 * privileged roles (e.g. a system role ROLE_GROUP_CISO) to tenant admins.
 * The server rejected them, but they must not be offered either — and a
 * target's hidden role must survive an edit by a tenant admin.
 */
final class UserFormCustomRoleVisibilityTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private string $uid;
    private Tenant $tenantA;
    private User $adminA;
    private User $userA;
    private User $super;
    private Role $holding;
    private bool $holdingCreated = false;
    private Role $ordinary;
    private ?Tenant $tenantSolo = null;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->uid = substr(md5(uniqid('', true)), 0, 10);

        $this->tenantA = (new Tenant())->setName('RoleVis A ' . $this->uid)->setCode('rolevis_a_' . $this->uid);
        $this->em->persist($this->tenantA);

        $holding = $this->em->getRepository(Role::class)->findOneBy(['name' => 'ROLE_GROUP_CISO']);
        if (!$holding instanceof Role) {
            $holding = (new Role())->setName('ROLE_GROUP_CISO')->setDescription('holding probe')->setIsSystemRole(true);
            $this->em->persist($holding);
            $this->holdingCreated = true;
        }
        $this->holding = $holding;
        $this->ordinary = (new Role())->setName('RoleVis ' . $this->uid)->setDescription('ordinary')->setIsSystemRole(false);
        $this->em->persist($this->ordinary);

        $this->adminA = $this->user('admina', ['ROLE_ADMIN']);
        $this->userA = $this->user('usera', ['ROLE_USER']);
        $this->super = $this->user('super', ['ROLE_SUPER_ADMIN', 'ROLE_ADMIN']);
        $this->userA->addCustomRole($this->holding);
        $this->em->flush();
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        foreach (['admina', 'usera', 'super', 'plain', 'solo'] as $label) {
            $user = $this->em->getRepository(User::class)->findOneBy(['email' => $label . '_' . $this->uid . '@example.com']);
            if ($user !== null) {
                $this->em->remove($user);
            }
        }
        $this->em->flush();
        $ids = [$this->ordinary->getId(), $this->holdingCreated ? $this->holding->getId() : null];
        foreach (array_filter($ids) as $id) {
            if (($role = $this->em->find(Role::class, $id)) !== null) {
                $this->em->remove($role);
            }
        }
        $this->em->flush();
        foreach ([$this->tenantA, $this->tenantSolo ?? null] as $t) {
            if ($t !== null && ($tenant = $this->em->find(Tenant::class, $t->getId())) !== null) {
                $this->em->remove($tenant);
                $this->em->flush();
            }
        }
        parent::tearDown();
    }

    #[Test]
    public function tenantAdminIsNotOfferedPrivilegedCustomRole(): void
    {
        $plain = $this->user('plain', ['ROLE_USER']);
        $this->em->flush();

        $this->client->loginUser($this->adminA);
        $crawler = $this->client->request('GET', '/en/admin/users/' . $plain->getId() . '/edit');
        self::assertResponseIsSuccessful();

        self::assertCount(0, $crawler->filter($this->checkbox($this->holding)), 'privileged custom role must not be offered');
        self::assertCount(1, $crawler->filter($this->checkbox($this->ordinary)), 'ordinary custom role stays assignable');
    }

    /**
     * S14: an account holding a holding role (here via a system custom role)
     * is above a tenant admin's role — view only, the edit form answers 403
     * and the role stays.
     */
    #[Test]
    public function tenantAdminCannotEditAnAccountWithAHoldingRole(): void
    {
        $this->client->loginUser($this->adminA);
        $url = '/en/admin/users/' . $this->userA->getId() . '/edit';
        $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', $url, ['user' => ['firstName' => 'Changed']]);
        self::assertResponseStatusCodeSame(403);

        $this->em->clear();
        $reloaded = $this->em->find(User::class, $this->userA->getId());
        self::assertInstanceOf(User::class, $reloaded);
        self::assertSame('Usera', $reloaded->getFirstName());
        self::assertContains(
            $this->holding->getId(),
            array_map(static fn (Role $r): ?int => $r->getId(), $reloaded->getCustomRoles()->toArray()),
        );
    }

    #[Test]
    public function superAdminIsStillOfferedPrivilegedCustomRole(): void
    {
        $this->client->loginUser($this->super);
        $crawler = $this->client->request('GET', '/en/admin/users/' . $this->userA->getId() . '/edit');
        self::assertResponseIsSuccessful();

        self::assertCount(1, $crawler->filter($this->checkbox($this->holding)));
    }

    /** #1745: a system role is chosen once; its permission set is not offered a second time. */
    #[Test]
    public function aSystemRoleIsOfferedOnlyInTheUpperList(): void
    {
        $manager = $this->em->getRepository(Role::class)->findOneBy(['name' => 'ROLE_MANAGER']);
        $created = false;
        if (!$manager instanceof Role) {
            $manager = (new Role())->setName('ROLE_MANAGER')->setDescription('probe')->setIsSystemRole(true);
            $this->em->persist($manager);
            $this->em->flush();
            $created = true;
        }
        $plain = $this->user('plain', ['ROLE_USER']);
        $this->em->flush();

        $this->client->loginUser($this->super);
        $crawler = $this->client->request('GET', '/en/admin/users/' . $plain->getId() . '/edit');
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter($this->checkbox($manager)), 'system role set must not be a second choice');
        self::assertCount(1, $crawler->filter('input[name="user[roles][]"][value="ROLE_MANAGER"]'));

        if ($created) {
            $this->em->remove($this->em->find(Role::class, $manager->getId()));
            $this->em->flush();
        }
    }

    /** #1751: "Leitung" is offered for other accounts and missing only on one's own (nobody grants it to themselves). */
    #[Test]
    public function leitungIsOfferedForOthersAndMissingOnOnesOwnAccount(): void
    {
        $this->client->loginUser($this->super);
        $leitung = 'input[name="user[roles][]"][value="ROLE_TOP_MGMT"]';

        $crawler = $this->client->request('GET', '/en/admin/users/' . $this->userA->getId() . '/edit');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter($leitung), 'Leitung is offered for another account');

        $crawler = $this->client->request('GET', '/en/admin/users/' . $this->super->getId() . '/edit');
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter($leitung), 'nobody grants Leitung to themselves');
        self::assertStringContainsString('Only another person with administration rights can grant', (string) $this->client->getResponse()->getContent(), 'the page says why it is missing');
    }

    /** #1753: the only account of an organisation can give itself Leitung, but only with the statement. */
    #[Test]
    public function theOnlyAccountOfAnOrganisationMayTakeLeitungWithTheStatement(): void
    {
        $this->tenantSolo = (new Tenant())->setName('Solo ' . $this->uid)->setCode('solo_' . $this->uid);
        $this->em->persist($this->tenantSolo);
        $solo = $this->user('solo', ['ROLE_ADMIN'])->setTenant($this->tenantSolo);
        $this->em->flush();
        $soloId = $solo->getId();
        $this->client->loginUser($solo);

        $url = '/en/admin/users/' . $soloId . '/edit';
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('input[name="user[roles][]"][value="ROLE_TOP_MGMT"]'), 'Leitung is offered to the only account');
        self::assertCount(1, $crawler->filter('input[name="user[confirmSoleManagement]"]'), 'the statement is asked');

        $values = $crawler->filter('form[name="user"]')->form()->getPhpValues();
        $values['user']['roles'][] = 'ROLE_TOP_MGMT';
        $this->client->request('POST', $url, $values);
        $this->em->clear();
        self::assertNotContains('ROLE_TOP_MGMT', $this->em->find(User::class, $soloId)->getStoredRoles(), 'without the statement the role is not saved');

        $crawler = $this->client->request('GET', $url);
        $values = $crawler->filter('form[name="user"]')->form()->getPhpValues();
        $values['user']['roles'][] = 'ROLE_TOP_MGMT';
        $values['user']['confirmSoleManagement'] = '1';
        $this->client->request('POST', $url, $values);
        $this->em->clear();
        self::assertContains('ROLE_TOP_MGMT', $this->em->find(User::class, $soloId)->getStoredRoles(), 'with the statement the role is saved');
    }

    private function checkbox(Role $role): string
    {
        return sprintf('input[name="user[customRoles][]"][value="%d"]', $role->getId());
    }

    /**
     * @param list<string> $roles
     */
    private function user(string $label, array $roles): User
    {
        $user = (new User())
            ->setEmail($label . '_' . $this->uid . '@example.com')
            ->setFirstName(ucfirst($label))
            ->setLastName('RoleVis')
            ->setRoles($roles)
            ->setPassword('hashed_password')
            ->setTenant($this->tenantA)
            ->setIsActive(true);
        $this->em->persist($user);

        return $user;
    }
}
