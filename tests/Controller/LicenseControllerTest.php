<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use PHPUnit\Framework\Attributes\Test;

class LicenseControllerTest extends WebTestCase
{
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
    public function testIndexRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/about/licenses');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testIndexDisplaysForUser(): void
    {
        $this->client->loginUser($this->testUser);
        $this->client->request('GET', '/en/about/licenses');
        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testReportRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/about/licenses/report');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testReportRedirectsPermanentlyToAdminReport(): void
    {
        $this->client->loginUser($this->testUser);
        $this->client->request('GET', '/en/about/licenses/report');
        $this->assertResponseStatusCodeSame(301);
        $this->assertStringEndsWith('/admin/licensing/report', (string) $this->client->getResponse()->headers->get('Location'));
    }

    #[Test]
    public function testSummaryRedirectsPermanentlyToAdminSummary(): void
    {
        $this->client->loginUser($this->testUser);
        $this->client->request('GET', '/en/about/licenses/summary');
        $this->assertResponseStatusCodeSame(301);
        $this->assertStringEndsWith('/admin/licensing/summary', (string) $this->client->getResponse()->headers->get('Location'));
    }

    #[Test]
    public function testGenerateRouteIsGone(): void
    {
        $this->client->loginUser($this->testUser);
        $this->client->request('POST', '/en/about/licenses/generate');
        $this->assertResponseStatusCodeSame(404);
    }
}
