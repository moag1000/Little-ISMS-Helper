<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Tenant;
use App\Entity\User;
use App\Service\ModuleConfigurationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * #1701: a role that may not maintain the shared catalogue's mappings reads that on the form BEFORE it picks two
 * requirements, not only after saving. The super admin sees no hint.
 */
final class ComplianceMappingSharedCatalogueHintTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    /** @var list<object> */
    private array $created = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->created) as $entity) {
            $managed = $this->em->contains($entity) ? $entity : $this->em->find($entity::class, $entity->getId());
            if ($managed !== null) {
                $this->em->remove($managed);
                $this->em->flush();
            }
        }
        parent::tearDown();
    }

    #[Test]
    public function aManagerOnAnInstanceWithSeveralOrganisationsSeesTheHintTheSuperAdminDoesNot(): void
    {
        $modules = [...static::getContainer()->get(ModuleConfigurationService::class)->getInstanceDefaultModules(), 'compliance'];
        $a = $this->tenant('hint_a', $modules);
        $this->tenant('hint_b', $modules); // the second organisation: the catalogue is now shared
        $manager = $this->user($a, ['ROLE_MANAGER']);
        $super = $this->user($a, ['ROLE_SUPER_ADMIN']);

        $this->client->loginUser($manager);
        $crawler = $this->client->request('GET', '/en/compliance/mapping/new');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('maintained by the super admin', $crawler->filter('main, body')->text());

        $this->client->loginUser($super);
        $crawler = $this->client->request('GET', '/en/compliance/mapping/new');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('maintained by the super admin', $crawler->filter('main, body')->text());
    }

    /** @param list<string> $modules */
    private function tenant(string $code, array $modules): Tenant
    {
        $tenant = (new Tenant())->setName($code . bin2hex(random_bytes(3)))->setCode($code . '_' . bin2hex(random_bytes(3)));
        $tenant->setActiveModules($modules);
        $this->em->persist($tenant);
        $this->em->flush();
        $this->created[] = $tenant;

        return $tenant;
    }

    /** @param list<string> $roles */
    private function user(Tenant $tenant, array $roles): User
    {
        $user = (new User())->setEmail('hint_' . bin2hex(random_bytes(4)) . '@example.com')->setFirstName('H')->setLastName('T')
            ->setRoles($roles)->setPassword('x')->setTenant($tenant)->setIsActive(true);
        $this->em->persist($user);
        $this->em->flush();
        $this->created[] = $user;

        return $user;
    }
}
