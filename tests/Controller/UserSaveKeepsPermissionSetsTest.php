<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Role;
use App\Entity\Tenant;
use App\Entity\User;
use App\Service\Setup\SystemRoleSync;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * #1765: saving an account in the real form without touching its roles leaves the permission sets of its roles in
 * the database. Read back from `user_roles` after clearing the entity manager: a check on the object in memory
 * does not see the rows that a flush deletes.
 */
final class UserSaveKeepsPermissionSetsTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        self::getContainer()->get(SystemRoleSync::class)->syncMissing();
    }

    #[Test]
    public function savingWithoutARoleChangeKeepsTheSetsInTheDatabase(): void
    {
        $tenant = $this->tenant();
        $target = $this->account('ROLE_AUDITOR', $tenant);
        $admin = $this->account('ROLE_ADMIN', $tenant);
        self::assertSame(['ROLE_AUDITOR'], $this->heldSets($target), 'precondition: the set is stored');

        $this->client->loginUser($admin);
        for ($round = 1; $round <= 2; ++$round) {
            $crawler = $this->client->request('GET', '/de/admin/users/' . $target->getId() . '/edit');
            self::assertResponseIsSuccessful();
            $this->client->submit($crawler->filter('form[name="user"]')->form(['user[phoneNumber]' => '+49 30 1234' . $round]));
            self::assertResponseRedirects();
            self::assertSame(['ROLE_AUDITOR'], $this->heldSets($target), 'after save ' . $round);
        }
    }

    #[Test]
    public function addingAndRemovingARoleChangesTheSetsAndNothingElse(): void
    {
        $tenant = $this->tenant();
        $target = $this->account('ROLE_AUDITOR', $tenant);
        $this->client->loginUser($this->account('ROLE_ADMIN', $tenant));

        $crawler = $this->client->request('GET', '/de/admin/users/' . $target->getId() . '/edit');
        $form = $crawler->filter('form[name="user"]')->form();
        $this->box($form, 'ROLE_MANAGER')->tick();
        $this->client->submit($form);
        self::assertResponseRedirects();
        $added = $this->em->getConnection()->fetchOne('SELECT roles FROM users WHERE id = ?', [$target->getId()]);
        self::assertCount(count(json_decode((string) $added, true)), $this->heldSets($target), 'one set per stored role: ' . $added);

        $crawler = $this->client->request('GET', '/de/admin/users/' . $target->getId() . '/edit');
        $form = $crawler->filter('form[name="user"]')->form();
        $this->box($form, 'ROLE_MANAGER')->untick();
        $this->client->submit($form);
        $removed = $this->em->getConnection()->fetchOne('SELECT roles FROM users WHERE id = ?', [$target->getId()]);
        self::assertCount(count(json_decode((string) $removed, true)), $this->heldSets($target), 'a removed role takes its set along: ' . $removed);
        self::assertLessThan(count(json_decode((string) $added, true)), count(json_decode((string) $removed, true)));
    }

    private function box(\Symfony\Component\DomCrawler\Form $form, string $role): \Symfony\Component\DomCrawler\Field\ChoiceFormField
    {
        foreach ($form['user[roles]'] as $box) {
            if ($box->availableOptionValues() === [$role]) {
                return $box;
            }
        }
        self::fail($role . ' is not offered');
    }

    #[Test]
    public function aNewAccountThatKeepsThePreselectedUserRoleIsSavedWithRoleAndSet(): void
    {
        $this->client->loginUser($this->account('ROLE_ADMIN', $this->tenant()));
        $crawler = $this->client->request('GET', '/de/admin/users/new');
        $email = 'new_' . uniqid() . '@example.com';
        $form = $crawler->filter('form[name="user"]')->form([
            'user[email]' => $email,
            'user[firstName]' => 'Neu',
            'user[lastName]' => 'Konto',
        ]);
        self::assertTrue($this->box($form, 'ROLE_USER')->hasValue(), 'the form preselects the role');
        $this->client->submit($form);

        $created = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        self::assertNotNull($created, 'the account was created');
        $stored = $this->em->getConnection()->fetchOne('SELECT roles FROM users WHERE id = ?', [$created->getId()]);
        self::assertContains('ROLE_USER', json_decode((string) $stored, true));
        self::assertContains('ROLE_USER', $this->heldSets($created));
    }

    /** @return list<string> the role names the database holds for the account */
    private function heldSets(User $user): array
    {
        $names = $this->em->getConnection()->fetchFirstColumn(
            'SELECT r.name FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ?',
            [$user->getId()],
        );
        sort($names);

        return $names;
    }

    private function tenant(): Tenant
    {
        $tenant = (new Tenant())->setName('Sets ' . uniqid())->setCode('sets' . uniqid());
        $this->em->persist($tenant);
        $this->em->flush();

        return $tenant;
    }

    private function account(string $role, Tenant $tenant): User
    {
        $user = (new User())->setEmail('sets_' . uniqid() . '@example.com')->setFirstName('S')->setLastName('Set')->setRoles([$role])->setTenant($tenant)->setIsActive(true);
        $user->setPassword('x');
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }
}
