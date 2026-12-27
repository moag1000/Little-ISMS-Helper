<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\CrisisTeam;
use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;

/**
 * Functional tests for CrisisTeamController
 */
#[AllowMockObjectsWithoutExpectations]
class CrisisTeamControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private ?Tenant $testTenant = null;
    private ?User $testUser = null;
    private ?CrisisTeam $testTeam = null;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();

        $container = static::getContainer();

        $moduleService = $this->createMock(\App\Service\ModuleConfigurationService::class);
        $moduleService->method('isModuleActive')->willReturnCallback(
            fn (string $key) => in_array($key, [
                'core', 'authentication', 'assets', 'risks', 'controls',
                'incidents', 'audits', 'training', 'reviews', 'bcm',
                'compliance', 'audit_logging', 'privacy', 'nis2_dora',
                'ai_governance', 'cloud_security', 'vulnerability_intel',
                'marisk', 'tisax', 'quantitative_risk', 'notifications', 'eu_authority_reporting', 'tisax_isa', 'ai_act', 'cra_sbom', 'procedures',
            ], true)
        );
        $container->set(\App\Service\ModuleConfigurationService::class, $moduleService);

        $this->entityManager = $container->get(EntityManagerInterface::class);

        $this->createTestData();
    }

    protected function tearDown(): void
    {
        if ($this->testTeam) {
            try {
                $team = $this->entityManager->find(CrisisTeam::class, $this->testTeam->getId());
                if ($team) {
                    $this->entityManager->remove($team);
                }
            } catch (\Exception $e) {
            }
        }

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

        $this->testTeam = new CrisisTeam();
        $this->testTeam->setTenant($this->testTenant);
        $this->testTeam->setTeamName('Test Team ' . $uniqueId);
        $this->testTeam->setTeamType('primary');
        $this->testTeam->setIsActive(true);
        $this->entityManager->persist($this->testTeam);

        $this->entityManager->flush();
    }

    #[Test]
    public function testIndexRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/crisis-team');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testIndexDisplaysForUser(): void
    {
        $this->client->loginUser($this->testUser);
        $this->client->request('GET', '/en/crisis-team');
        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testNewRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/crisis-team/new');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testNewDisplaysFormForUser(): void
    {
        $this->client->loginUser($this->testUser);
        $this->client->request('GET', '/en/crisis-team/new');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('form');
    }

    #[Test]
    public function testShowRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/crisis-team/' . $this->testTeam->getId());
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testShowDisplaysForUser(): void
    {
        $this->client->loginUser($this->testUser);
        $this->client->request('GET', '/en/crisis-team/' . $this->testTeam->getId());
        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testShowPrintsLeaderDeputyContactsAndMembers(): void
    {
        $leader = new \App\Entity\Person();
        $leader->setFullName('Lena Leitung');
        $leader->setTenant($this->testTenant);
        $deputy = new \App\Entity\Person();
        $deputy->setFullName('Viktor Vertretung');
        $deputy->setTenant($this->testTenant);
        $this->entityManager->persist($leader);
        $this->entityManager->persist($deputy);
        $this->testTeam->setTeamLeaderPerson($leader);
        $this->testTeam->setDeputyLeaderPerson($deputy);
        $this->testTeam->setPrimaryPhone('+49 30 1234567');
        $this->testTeam->setMeetingLocation('Raum Nord');
        $this->testTeam->addMember(['name' => 'Mia Mitglied', 'role' => 'Technik', 'contact' => '0170 99']);
        $this->entityManager->flush();

        $this->client->loginUser($this->testUser);
        $this->client->request('GET', '/en/crisis-team/' . $this->testTeam->getId());
        $this->assertResponseIsSuccessful();
        $text = (string) $this->client->getResponse()->getContent();
        foreach (['Lena Leitung', 'Viktor Vertretung', '+49 30 1234567', 'Raum Nord', 'Mia Mitglied', '0170 99'] as $needle) {
            self::assertStringContainsString($needle, $text, 'the page of a crisis team shows ' . $needle . ' (#1659)');
        }
    }

    #[Test]
    public function testEditRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/crisis-team/' . $this->testTeam->getId() . '/edit');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testEditDisplaysFormForUser(): void
    {
        $this->client->loginUser($this->testUser);
        $this->client->request('GET', '/en/crisis-team/' . $this->testTeam->getId() . '/edit');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('form');
    }

    #[Test]
    public function testDeleteRequiresAuthentication(): void
    {
        $this->client->request('POST', '/en/crisis-team/' . $this->testTeam->getId() . '/delete');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testDeleteRequiresPost(): void
    {
        $this->client->loginUser($this->testUser);
        $this->client->request('GET', '/en/crisis-team/' . $this->testTeam->getId() . '/delete');
        $this->assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
    }

    #[Test]
    public function testActivateRequiresAuthentication(): void
    {
        $this->client->request('POST', '/en/crisis-team/' . $this->testTeam->getId() . '/activate');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testActivateRequiresPost(): void
    {
        $this->client->loginUser($this->testUser);
        $this->client->request('GET', '/en/crisis-team/' . $this->testTeam->getId() . '/activate');
        $this->assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
    }
}
