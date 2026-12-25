<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Control;
use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use PHPUnit\Framework\Attributes\Test;
use App\Tests\Controller\Trait\SessionCsrfTokenTrait;

/**
 * Functional tests for HomeController
 */
class HomeControllerTest extends WebTestCase
{
    use SessionCsrfTokenTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private ?Tenant $testTenant = null;
    private ?User $testUser = null;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $container = static::getContainer();
        $this->entityManager = $container->get(EntityManagerInterface::class);

        $this->createTestData();
    }

    protected function tearDown(): void
    {
        if ($this->testUser) {
            try {
                $user = $this->entityManager->find(User::class, $this->testUser->getId());
                if ($user) {
                    $this->entityManager->remove($user);
                }
            } catch (\Exception $e) {
            }
        }

        if ($this->testTenant) {
            try {
                $tenant = $this->entityManager->find(Tenant::class, $this->testTenant->getId());
                if ($tenant) {
                    $this->entityManager->remove($tenant);
                }
            } catch (\Exception $e) {
            }
        }

        try {
            $this->entityManager->flush();
        } catch (\Exception $e) {
        }

        parent::tearDown();
    }

    private function createTestData(): void
    {
        $uniqueId = uniqid('test_', true);

        $this->testTenant = new Tenant();
        $this->testTenant->setName('Test Tenant ' . $uniqueId);
        $this->testTenant->setCode('test_tenant_' . $uniqueId);
        $this->entityManager->persist($this->testTenant);

        $this->testUser = new User();
        $this->testUser->setEmail('testuser_' . $uniqueId . '@example.com');
        $this->testUser->setFirstName('Test');
        $this->testUser->setLastName('User');
        $this->testUser->setRoles(['ROLE_USER']);
        $this->testUser->setPassword('hashed_password');
        $this->testUser->setTenant($this->testTenant);
        $this->testUser->setIsActive(true);
        $this->entityManager->persist($this->testUser);

        $this->entityManager->flush();
    }

    #[Test]
    public function testHomeRedirectsToLogin(): void
    {
        $this->client->request('GET', '/');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testHomeRedirectsToDashboardWhenAuthenticated(): void
    {
        $this->client->loginUser($this->testUser);
        $this->client->request('GET', '/');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testDashboardRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/dashboard');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testDashboardDisplaysForUser(): void
    {
        $this->client->loginUser($this->testUser);
        $this->client->request('GET', '/en/dashboard');
        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function dashboardControlTileShowsTheRealImplementedPercentage(): void
    {
        foreach (['implemented', 'planned'] as $i => $status) {
            $control = (new Control())->setControlId('H' . $i . '.' . uniqid())->setName('Control ' . $i)
                ->setDescription('Dashboard tile fixture.')->setCategory('organizational')->setApplicable(true)
                ->setImplementationStatus($status)->setTenant($this->testTenant);
            $this->entityManager->persist($control);
        }
        $this->entityManager->flush();

        $this->client->loginUser($this->testUser);
        $crawler = $this->client->request('GET', '/de/dashboard');

        $this->assertResponseIsSuccessful();
        self::assertStringContainsString('50% implementiert', $crawler->filter('body')->text());

        foreach ($this->entityManager->getRepository(Control::class)->findBy(['tenant' => $this->testTenant]) as $control) {
            $this->entityManager->remove($control);
        }
        $this->entityManager->flush();
    }

    #[Test]
    public function testDashboardGermanLocale(): void
    {
        $this->client->loginUser($this->testUser);
        $this->client->request('GET', '/de/dashboard');
        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function restoreJourneyIsStateChangingSoPostWithCsrfOnly(): void
    {
        $this->testUser->setSkipWelcomePage(true);
        $this->entityManager->flush();
        $this->client->loginUser($this->testUser);

        $this->client->request('GET', '/en/dashboard/restore-journey');
        $this->assertResponseStatusCodeSame(405, 'a GET (link, prefetch) must not reset the preference');

        $this->client->request('POST', '/en/dashboard/restore-journey');
        $this->assertResponseStatusCodeSame(403, 'POST without a CSRF token is rejected');
        $this->entityManager->clear();
        self::assertTrue($this->entityManager->find(User::class, $this->testUser->getId())->isSkipWelcomePage());

        $token = $this->seedSessionCsrfToken($this->client, 'restore_journey');
        $this->client->request('POST', '/en/dashboard/restore-journey', ['_token' => $token]);
        $this->assertResponseRedirects();
        $this->entityManager->clear();
        self::assertFalse($this->entityManager->find(User::class, $this->testUser->getId())->isSkipWelcomePage());
    }
}
