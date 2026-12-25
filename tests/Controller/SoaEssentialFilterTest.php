<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Control;
use App\Entity\Tenant;
use App\Entity\User;
use App\Service\Control\SmallBusinessEssentials;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * "Nur wesentliche Controls (KMU)" is filled on every installation: a control is essential by its id, not by a
 * flag that a console command nobody called had to set.
 */
final class SoaEssentialFilterTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    #[Test]
    public function theListHoldsThirtyOneOfTheAnnexAControls(): void
    {
        self::assertCount(31, SmallBusinessEssentials::CONTROL_IDS);
        self::assertSame(array_values(array_unique(SmallBusinessEssentials::CONTROL_IDS)), SmallBusinessEssentials::CONTROL_IDS);
    }

    #[Test]
    public function theFilterShowsTheEssentialControlsOfAFreshOrganisation(): void
    {
        $uid = str_replace('.', '', uniqid('soe', true));
        $tenant = (new Tenant())->setName('SOE ' . $uid)->setCode('soe_' . $uid);
        $this->em->persist($tenant);
        foreach ([['A.5.1', 'Essential Policy Control'], ['A.5.3', 'Nonessential Duties Control']] as [$id, $name]) {
            $this->em->persist((new Control())->setControlId($id)->setName($name)->setDescription('d')
                ->setCategory('organizational')->setApplicable(true)->setTenant($tenant));
        }
        $user = (new User())->setEmail('soe_' . $uid . '@example.com')->setFirstName('S')->setLastName('E')
            ->setRoles(['ROLE_MANAGER'])->setPassword('hashed_password')->setTenant($tenant)->setAuthProvider('local')->setIsActive(true);
        $this->em->persist($user);
        $this->em->flush();

        $this->client->loginUser($user);
        $this->client->request('GET', '/de/soa?essential=1');

        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Essential Policy Control', $html);
        self::assertStringNotContainsString('Nonessential Duties Control', $html);

        $conn = $this->em->getConnection();
        $conn->executeStatement('DELETE FROM control WHERE tenant_id = ?', [$tenant->getId()]);
        $conn->delete('users', ['id' => $user->getId()]);
        $conn->delete('tenant', ['id' => $tenant->getId()]);
    }
}
