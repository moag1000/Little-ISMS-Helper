<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\AuditLog;
use App\Entity\Tenant;
use App\Entity\User;
use App\Service\ModuleConfigurationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** #1758: a self-granted Leitung and a second active account: the hint appears, the person confirms, it ends. */
final class LeitungSplitConfirmControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private string $uid;
    /** @var list<array{class: class-string, id: int}> */
    private array $created = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->uid = substr(md5(uniqid('', true)), 0, 10);
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        foreach (array_reverse($this->created) as $ref) {
            if (($e = $this->em->find($ref['class'], $ref['id'])) !== null) {
                $this->em->remove($e);
                $this->em->flush();
            }
        }
        parent::tearDown();
    }

    private function user(Tenant $tenant, string $label, array $roles, bool $selfGranted = false): User
    {
        $user = (new User())->setEmail($label . '_' . $this->uid . '@example.com')->setFirstName(ucfirst($label))->setLastName('Split')
            ->setRoles($roles)->setPassword('hashed_password')->setTenant($tenant)->setIsActive(true);
        if ($selfGranted) {
            $user->setTopManagementSelfGrantedAt(new \DateTimeImmutable('-1 day'));
        }
        $this->em->persist($user);
        $this->em->flush();
        $this->created[] = ['class' => User::class, 'id' => (int) $user->getId()];

        return $user;
    }

    #[Test]
    public function theHintAppearsWithASecondAccountAndTheConfirmationEndsIt(): void
    {
        $tenant = (new Tenant())->setName('Split ' . $this->uid)->setCode('split_' . $this->uid);
        $tenant->setActiveModules(static::getContainer()->get(ModuleConfigurationService::class)->getInstanceDefaultModules());
        $this->em->persist($tenant);
        $this->em->flush();
        $this->created[] = ['class' => Tenant::class, 'id' => (int) $tenant->getId()];
        $solo = $this->user($tenant, 'solo', ['ROLE_ADMIN', 'ROLE_TOP_MGMT'], selfGranted: true);
        $soloId = (int) $solo->getId();
        $this->client->loginUser($solo);

        $crawler = $this->client->request('GET', '/en/admin/users');
        self::assertCount(0, $crawler->filter('form[action$="/leitung/aufteilung-bestaetigen"]'), 'alone: no hint');

        $second = $this->user($tenant, 'second', ['ROLE_USER']);
        $crawler = $this->client->request('GET', '/en/admin/users');
        $form = $crawler->filter('form[action$="/leitung/aufteilung-bestaetigen"]');
        self::assertCount(1, $form, 'a second active account: the hint with the confirmation');

        $this->client->submit($form->form());
        self::assertResponseRedirects();
        $this->em->clear();
        self::assertNotNull($this->em->find(User::class, $soloId)->getTopManagementSplitConfirmedAt());
        $confirmed = $this->em->getRepository(AuditLog::class)->findOneBy(['action' => 'user.top_management_split_confirmed', 'entityId' => $soloId]);
        self::assertInstanceOf(AuditLog::class, $confirmed, 'the confirmation is in the audit log');

        $this->client->loginUser($this->em->find(User::class, $soloId));
        $crawler = $this->client->request('GET', '/en/admin/users');
        self::assertCount(0, $crawler->filter('form[action$="/leitung/aufteilung-bestaetigen"]'), 'confirmed: the hint is gone');
        unset($second);
    }

    #[Test]
    public function aStrayPostWithoutTheTokenChangesNothing(): void
    {
        $tenant = (new Tenant())->setName('Split ' . $this->uid)->setCode('split_' . $this->uid);
        $tenant->setActiveModules(static::getContainer()->get(ModuleConfigurationService::class)->getInstanceDefaultModules());
        $this->em->persist($tenant);
        $this->em->flush();
        $this->created[] = ['class' => Tenant::class, 'id' => (int) $tenant->getId()];
        $solo = $this->user($tenant, 'solo', ['ROLE_ADMIN', 'ROLE_TOP_MGMT'], selfGranted: true);
        $soloId = (int) $solo->getId();

        $this->client->loginUser($solo);
        $this->client->request('POST', '/en/leitung/aufteilung-bestaetigen');
        self::assertResponseStatusCodeSame(403);
        $this->em->clear();
        self::assertNull($this->em->find(User::class, $soloId)->getTopManagementSplitConfirmedAt());
    }
}
