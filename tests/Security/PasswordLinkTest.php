<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\Tenant;
use App\Entity\User;
use App\Service\User\PasswordLinkService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Invitation and forgot password: one single-use link with an expiry, the same answer for every address,
 * nothing for accounts with an external sign-in, no way into another organisation's account.
 */
final class PasswordLinkTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private PasswordLinkService $links;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->links = self::getContainer()->get(PasswordLinkService::class);
    }

    #[Test]
    public function aLinkSetsThePasswordOnceAndOnlyBeforeItExpires(): void
    {
        $user = $this->user('local');
        $this->links->invite($user, 'admin');
        $token = $this->tokenFromMail();

        $this->client->request('GET', '/de/password/set/' . $token);
        self::assertResponseIsSuccessful();

        $this->client->submitForm('Passwort speichern', ['password' => 'kurz', 'password_repeat' => 'kurz']);
        self::assertResponseStatusCodeSame(422, 'a short password is refused and the link stays valid');

        $this->client->request('GET', '/de/password/set/' . $token);
        $this->client->submitForm('Passwort speichern', ['password' => 'Ein-gutes-Passwort-2026', 'password_repeat' => 'Ein-gutes-Passwort-2026']);
        self::assertResponseRedirects();

        $this->em->clear();
        $stored = $this->em->find(User::class, $user->getId());
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($stored, 'Ein-gutes-Passwort-2026'));
        self::assertNull($stored->getPasswordLinkHash(), 'the link is consumed');

        $this->client->request('GET', '/de/password/set/' . $token);
        self::assertResponseStatusCodeSame(404, 'a used link is dead');
    }

    #[Test]
    public function aPasswordResetEndsEveryApiTokenOfThatAccountOnly(): void
    {
        $user = $this->user('local');
        $other = $this->user('local');
        $manager = self::getContainer()->get(\App\Service\ApiTokenManager::class);
        $manager->mint($user, 'mine');
        $manager->mint($user, 'mine write', null, true);
        $manager->mint($other, 'not mine');

        $this->links->invite($user, 'admin');
        $this->links->redeem($user, 'Ein-gutes-Passwort-2026');
        self::assertFalse($user->isPasswordChangeRequired(), 'the person chose it themselves');

        $this->em->clear();
        $repository = $this->em->getRepository(\App\Entity\ApiToken::class);
        self::assertCount(0, $repository->findBy(['user' => $user->getId(), 'revoked' => false]), 'every token of the account is revoked');
        self::assertCount(1, $repository->findBy(['user' => $other->getId(), 'revoked' => false]), 'other accounts keep theirs');
    }

    #[Test]
    public function anExpiredLinkOpensNothing(): void
    {
        $user = $this->user('local');
        $this->links->invite($user, 'admin');
        $token = $this->tokenFromMail();
        $user->setPasswordLink($user->getPasswordLinkHash(), new \DateTimeImmutable('-1 minute'));
        $this->em->flush();

        $this->client->request('GET', '/de/password/set/' . $token);
        self::assertResponseStatusCodeSame(404);
    }

    #[Test]
    public function aNewLinkReplacesTheOldOne(): void
    {
        $user = $this->user('local');
        $this->links->invite($user, 'admin');
        $first = $this->tokenFromMail();
        $this->links->invite($user, 'admin');
        $second = $this->tokenFromMail();

        $this->client->request('GET', '/de/password/set/' . $first);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/de/password/set/' . $second);
        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function forgotAnswersTheSameForEveryAddressAndMailsOnlyPasswordAccounts(): void
    {
        $known = $this->user('local');
        $external = $this->user('azure_oauth');

        $bodies = [];
        $mails = [];
        foreach ([$known->getEmail(), $external->getEmail(), 'nobody-' . uniqid() . '@example.com'] as $address) {
            $this->client->request('GET', '/de/password/forgot');
            $this->client->submitForm('Link anfordern', ['email' => $address]);
            self::assertResponseIsSuccessful();
            $bodies[] = $this->client->getCrawler()->filter('.fa-auth-form')->text();
            $mails[] = count(self::getMailerMessages());
        }

        self::assertCount(1, array_unique($bodies), 'the page does not tell whether an account exists');
        self::assertSame([1, 0, 0], $mails, 'only the password account got mail');

        $this->client->request('GET', '/de/password/forgot');
        $this->client->submitForm('Link anfordern', ['email' => $known->getEmail()]);
        self::assertCount(0, self::getMailerMessages(), 'a second request within minutes sends no second mail');
    }

    #[Test]
    public function anExternalAccountGetsNoInvitationAndItsLinkIsDead(): void
    {
        $external = $this->user('azure_oauth');
        self::assertFalse($this->links->invite($external, 'admin'));
        self::assertCount(0, self::getMailerMessages());

        $local = $this->user('local');
        $this->links->invite($local, 'admin');
        $token = $this->tokenFromMail();
        $local->setAuthProvider('azure_oauth');
        $this->em->flush();
        $this->client->request('GET', '/de/password/set/' . $token);
        self::assertResponseStatusCodeSame(404, 'an account that moved to external sign-in keeps no password link');
    }

    #[Test]
    public function anAdministratorOfAnotherOrganisationCannotInvite(): void
    {
        $victim = $this->user('local');
        $otherAdmin = $this->user('local', ['ROLE_ADMIN']);
        $otherAdmin->setTenant($this->tenant());
        $this->em->flush();

        $this->client->loginUser($otherAdmin);
        $this->client->request('POST', '/de/admin/users/' . $victim->getId() . '/invite', ['_token' => 'x']);
        self::assertContains($this->client->getResponse()->getStatusCode(), [403, 404]);
        self::assertCount(0, self::getMailerMessages());
    }

    #[Test]
    public function aNewAccountHasAPasswordOrAnInvitationOrNoWayToSignInLocally(): void
    {
        $typed = $this->user('local');
        self::assertSame('password', $this->links->provisionAccess($typed, 'Ein-gutes-Passwort-2026', 'admin'));
        self::assertNotNull($typed->getPassword());
        self::assertTrue($typed->isPasswordChangeRequired(), 'a password typed by an administrator is temporary (#1759)');
        self::assertCount(0, self::getMailerMessages());

        $invited = $this->user('local');
        self::assertSame('invited', $this->links->provisionAccess($invited, '', 'admin'));
        self::assertNull($invited->getPassword(), 'nobody typed a password for it');
        self::assertFalse($invited->isPasswordChangeRequired());
        self::assertCount(1, self::getMailerMessages());

        $external = $this->user('azure_oauth');
        self::assertSame('none', $this->links->provisionAccess($external, null, 'admin'));
    }

    #[Test]
    public function anyOtherPasswordChangeEndsTheLinkAndAnExpiredAccountGetsNone(): void
    {
        $user = $this->user('local');
        $this->links->invite($user, 'admin');
        $token = $this->tokenFromMail();
        $user->setPassword('another-hash');
        $this->em->flush();
        $this->client->request('GET', '/de/password/set/' . $token);
        self::assertResponseStatusCodeSame(404, 'a password set another way kills the link');

        $expired = $this->user('local');
        $expired->setAccessExpiresAt(new \DateTimeImmutable('-1 day'));
        $this->em->flush();
        self::assertFalse($this->links->canReceiveLink($expired));
    }

    #[Test]
    public function aResetStillGoesOutWhileAnInvitationIsOpen(): void
    {
        $user = $this->user('local');
        $this->links->invite($user, 'admin');
        $this->links->requestReset($user->getEmail());
        self::assertCount(2, self::getMailerMessages(), 'the invitation and the reset');
    }

    private function tenant(): Tenant
    {
        $tenant = new Tenant();
        $tenant->setName('Org ' . uniqid());
        $tenant->setCode('org_' . uniqid());
        $this->em->persist($tenant);
        $this->em->flush();

        return $tenant;
    }

    /** @param list<string> $roles */
    private function user(string $provider, array $roles = ['ROLE_USER']): User
    {
        $user = new User();
        $user->setEmail('pl_' . uniqid() . '@example.com');
        $user->setFirstName('Pia');
        $user->setLastName('Link');
        $user->setRoles($roles);
        $user->setAuthProvider($provider);
        $user->setTenant($this->tenant());
        $user->setIsActive(true);
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    private function tokenFromMail(): string
    {
        $messages = self::getMailerMessages();
        self::assertNotEmpty($messages);
        $body = (string) end($messages)->getTextBody();
        self::assertSame(1, preg_match('#/password/set/([A-Za-z0-9]+)#', $body, $m), $body);

        return $m[1];
    }
}
