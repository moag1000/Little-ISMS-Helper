<?php

declare(strict_types=1);

namespace App\Tests\EventListener;

use App\Entity\Role;
use App\Entity\User;
use App\EventListener\SystemRoleSetListener;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** #1745: whichever way an account is written, the permission set of its system role follows. */
final class SystemRoleSetListenerTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private string $uid;
    private Role $manager;
    private Role $auditor;
    private Role $holding;
    /** @var list<Role> */
    private array $created = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->uid = substr(md5(uniqid('', true)), 0, 10);
        $this->manager = $this->system('ROLE_MANAGER');
        $this->auditor = $this->system('ROLE_AUDITOR');
        $this->holding = $this->system('ROLE_GROUP_CISO');
        $this->em->flush();
    }

    protected function tearDown(): void
    {
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => 'sets_' . $this->uid . '@example.com']);
        if ($user !== null) {
            $this->em->remove($user);
            $this->em->flush();
        }
        foreach ($this->created as $role) {
            $attached = $this->em->find(Role::class, $role->getId());
            if ($attached instanceof Role) {
                $this->em->remove($attached);
            }
        }
        $this->em->flush();
        parent::tearDown();
    }

    private function system(string $name): Role
    {
        $role = $this->em->getRepository(Role::class)->findOneBy(['name' => $name]);
        if (!$role instanceof Role) {
            $role = (new Role())->setName($name)->setDescription('probe')->setIsSystemRole(true);
            $this->em->persist($role);
            $this->created[] = $role;
        }

        return $role;
    }

    /** @return list<string> */
    private function setNames(User $user): array
    {
        $names = array_map(static fn (Role $r): string => (string) $r->getName(), $user->getCustomRoles()->toArray());
        sort($names);

        return $names;
    }

    #[Test]
    public function aNewAccountGetsTheSetOfItsRole(): void
    {
        $user = (new User())->setEmail('sets_' . $this->uid . '@example.com')->setFirstName('S')->setLastName('T')->setRoles(['ROLE_MANAGER'])->setIsActive(true);
        $this->em->persist($user);
        $this->em->flush();
        $this->em->clear();

        $loaded = $this->em->getRepository(User::class)->findOneBy(['email' => 'sets_' . $this->uid . '@example.com']);
        self::assertInstanceOf(User::class, $loaded);
        self::assertContains('ROLE_MANAGER', $this->setNames($loaded));
    }

    #[Test]
    public function anAccountStoringNoRoleCountsAsPlainUserAndGetsThatSet(): void
    {
        // SAML and Azure sign-in create accounts without stored roles (effectively ROLE_USER).
        $this->system('ROLE_USER');
        $this->em->flush();
        $account = (new User())->setEmail('sets_' . $this->uid . '@example.com')->setFirstName('S')->setLastName('T')->setIsActive(true);
        self::assertSame([], $account->getStoredRoles());
        $this->em->persist($account);
        $this->em->flush();
        $this->em->clear();

        $loaded = $this->em->getRepository(User::class)->findOneBy(['email' => 'sets_' . $this->uid . '@example.com']);
        self::assertInstanceOf(User::class, $loaded);
        self::assertContains('ROLE_USER', $this->setNames($loaded));
    }

    #[Test]
    public function aDeactivatedAccountWithoutRoleGetsNoSet(): void
    {
        // An erased account stores no role and is switched off: it must not get rights back.
        $this->system('ROLE_USER');
        $this->em->flush();
        $account = (new User())->setEmail('sets_' . $this->uid . '@example.com')->setFirstName('S')->setLastName('T')->setIsActive(false);
        $this->em->persist($account);
        $this->em->flush();
        $this->em->clear();

        $loaded = $this->em->getRepository(User::class)->findOneBy(['email' => 'sets_' . $this->uid . '@example.com']);
        self::assertInstanceOf(User::class, $loaded);
        self::assertNotContains('ROLE_USER', $this->setNames($loaded));
    }

    #[Test]
    public function changingTheRoleSwapsTheSetAndLeavesHoldingRolesAlone(): void
    {
        $user = (new User())->setEmail('sets_' . $this->uid . '@example.com')->setFirstName('S')->setLastName('T')->setRoles(['ROLE_MANAGER'])->setIsActive(true);
        $user->addCustomRole($this->holding);
        $this->em->persist($user);
        $this->em->flush();

        $user->setRoles(['ROLE_AUDITOR']);
        $this->em->flush();
        $this->em->clear();

        $loaded = $this->em->getRepository(User::class)->findOneBy(['email' => 'sets_' . $this->uid . '@example.com']);
        self::assertInstanceOf(User::class, $loaded);
        $names = $this->setNames($loaded);
        self::assertContains('ROLE_AUDITOR', $names);
        self::assertNotContains('ROLE_MANAGER', $names);
        self::assertContains('ROLE_GROUP_CISO', $names);
    }

    #[Test]
    public function savingOtherFieldsKeepsTheSetsAsTheyAre(): void
    {
        $user = (new User())->setEmail('sets_' . $this->uid . '@example.com')->setFirstName('S')->setLastName('T')->setRoles(['ROLE_MANAGER'])->setIsActive(true);
        $this->em->persist($user);
        $this->em->flush();
        $user->removeCustomRole($this->manager);
        $this->em->flush();

        $user->setFirstName('Other');
        $this->em->flush();
        self::assertNotContains('ROLE_MANAGER', $this->setNames($user));
    }

    #[Test]
    public function theFollowedRolesAreTheOnesTheUserFormOffersAbove(): void
    {
        $type = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Form/UserType.php');
        preg_match_all("/=> '(ROLE_[A-Z_]+)',/", $type, $found);
        $offered = array_values(array_unique($found[1]));
        sort($offered);
        $followed = SystemRoleSetListener::FOLLOWED_ROLES;
        sort($followed);
        self::assertSame($followed, $offered);
    }
}
