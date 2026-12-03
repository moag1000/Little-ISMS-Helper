<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Consent;
use App\Entity\Person;
use App\Entity\Supplier;
use App\Entity\Tenant;
use App\Entity\User;
use App\Service\ApiTokenManager;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * S37a acceptance: a plain ROLE_USER sees the NAME of a person, not the contact, badge, access and note fields — on
 * the page, in the list, in the search and in the REST answer (the assistant connection runs the same REST
 * operations); a manager and the person's own account see them. Consents open for managers and the responsible only.
 */
#[AllowMockObjectsWithoutExpectations]
final class PersonalFieldsPagesTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Tenant $tenant;
    /** @var array<string, User> */
    private array $users = [];
    private Person $person;
    private Supplier $supplier;
    private Consent $consent;
    private string $marker;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $container = static::getContainer();
        $modules = $this->createMock(\App\Service\ModuleConfigurationService::class);
        $modules->method('isModuleActive')->willReturn(true);
        $container->set(\App\Service\ModuleConfigurationService::class, $modules);
        $this->em = $container->get(EntityManagerInterface::class);

        $this->marker = substr(md5(uniqid('', true)), 0, 10);
        $this->tenant = new Tenant();
        $this->tenant->setName('S37a tenant ' . uniqid());
        $this->tenant->setCode('s37a_' . uniqid());
        $this->em->persist($this->tenant);

        foreach (['plain' => 'ROLE_USER', 'own' => 'ROLE_USER', 'manager' => 'ROLE_MANAGER'] as $key => $role) {
            $user = new User();
            $user->setEmail(sprintf('s37a_%s_%s@example.com', $key, uniqid()));
            $user->setFirstName('S37a');
            $user->setLastName($key);
            $user->setRoles([$role]);
            $user->setPassword('hashed_password');
            $user->setTenant($this->tenant);
            $user->setIsActive(true);
            $this->em->persist($user);
            $this->users[$key] = $user;
        }

        $this->person = new Person();
        $this->person->setTenant($this->tenant);
        $this->person->setFullName('Erika Beispiel ' . $this->marker);
        $this->person->setPersonType('employee');
        $this->person->setEmail('erika_' . $this->marker . '@example.com');
        $this->person->setBadgeId('BADGE-' . $this->marker);
        $this->person->setNotes('Notiz ' . $this->marker);
        $this->person->setLinkedUser($this->users['own']);
        $this->em->persist($this->person);

        $this->supplier = new Supplier();
        $this->supplier->setTenant($this->tenant);
        $this->supplier->setName('Lieferant ' . $this->marker);
        $this->supplier->setServiceProvided('Hosting');
        $this->supplier->setEmail('lieferant_' . $this->marker . '@example.com');
        $this->em->persist($this->supplier);

        $this->em->flush();
    }

    protected function tearDown(): void
    {
        try {
            foreach (array_filter([$this->person, $this->supplier, ...array_values($this->users), $this->tenant]) as $entity) {
                $managed = $this->em->find($entity::class, $entity->getId());
                if ($managed !== null) {
                    $this->em->remove($managed);
                }
            }
            $this->em->flush();
        } catch (\Throwable) {
            // best effort
        }
        parent::tearDown();
    }

    #[Test]
    public function aPersonPageHidesContactBadgeAndNotesFromAPlainAccount(): void
    {
        $show = '/en/person/' . $this->person->getId();
        $this->client->loginUser($this->users['plain']);
        $this->client->request('GET', $show);
        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Erika Beispiel ' . $this->marker, $html, 'the name stays');
        foreach (['erika_' . $this->marker, 'BADGE-' . $this->marker, 'Notiz ' . $this->marker] as $hidden) {
            self::assertStringNotContainsString($hidden, $html, $hidden . ' shown to a plain account');
        }

        $this->client->request('GET', '/en/person');
        $list = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Erika Beispiel ' . $this->marker, $list);
        self::assertStringNotContainsString('BADGE-' . $this->marker, $list);
        self::assertStringNotContainsString('erika_' . $this->marker, $list);

        $this->client->request('GET', '/en/person', ['q' => 'BADGE-' . $this->marker]);
        self::assertStringNotContainsString('Erika Beispiel ' . $this->marker, (string) $this->client->getResponse()->getContent(), 'searching by a hidden field finds the person');

        foreach (['/en/person/new', '/en/person/' . $this->person->getId() . '/edit'] as $write) {
            $this->client->request('GET', $write);
            self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN, $write);
        }
    }

    #[Test]
    public function aManagerAndThePersonsOwnAccountSeeTheFields(): void
    {
        foreach (['manager', 'own'] as $key) {
            $this->client->loginUser($this->users[$key]);
            $this->client->request('GET', '/en/person/' . $this->person->getId());
            self::assertResponseIsSuccessful();
            $html = (string) $this->client->getResponse()->getContent();
            self::assertStringContainsString('erika_' . $this->marker, $html, $key);
            self::assertStringContainsString('BADGE-' . $this->marker, $html, $key);
        }
    }

    #[Test]
    public function aSupplierPageHidesTheContactAddressFromAPlainAccount(): void
    {
        $show = '/en/supplier/' . $this->supplier->getId();
        $this->client->loginUser($this->users['plain']);
        $this->client->request('GET', $show);
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('lieferant_' . $this->marker, (string) $this->client->getResponse()->getContent());

        $this->client->loginUser($this->users['manager']);
        $this->client->request('GET', $show);
        self::assertStringContainsString('lieferant_' . $this->marker, (string) $this->client->getResponse()->getContent());
    }

    #[Test]
    public function restAnswersFollowTheSameRule(): void
    {
        $tokens = static::getContainer()->get(ApiTokenManager::class);
        $minted = [];
        foreach (array_keys($this->users) as $key) {
            $minted[$key] = $tokens->mint($this->users[$key], 'S37a');
        }
        foreach (['plain' => false, 'own' => true, 'manager' => true] as $key => $sees) {
            $token = $minted[$key];
            $this->client->request('GET', '/api/people/' . $this->person->getId(), server: [
                'HTTP_ACCEPT' => 'application/ld+json',
                'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
            ]);
            self::assertResponseIsSuccessful($key);
            $body = (string) $this->client->getResponse()->getContent();
            self::assertStringContainsString('Erika Beispiel ' . $this->marker, $body, $key);
            self::assertSame($sees, str_contains($body, 'erika_' . $this->marker), $key . ': email in the REST answer');
            self::assertSame($sees, str_contains($body, 'BADGE-' . $this->marker), $key . ': badge in the REST answer');

            $this->client->request('GET', '/api/suppliers/' . $this->supplier->getId(), server: [
                'HTTP_ACCEPT' => 'application/ld+json',
                'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
            ]);
            self::assertSame($key === 'manager', str_contains((string) $this->client->getResponse()->getContent(), 'lieferant_' . $this->marker), $key . ': supplier address in the REST answer');
        }
    }
}
