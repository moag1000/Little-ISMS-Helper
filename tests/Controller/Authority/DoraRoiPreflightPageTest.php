<?php

declare(strict_types=1);

namespace App\Tests\Controller\Authority;

use App\Entity\Supplier;
use App\Entity\SupplierDoraContract;
use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The register page lists what is missing and links each gap to the page where it is maintained, rendered with real data.
 */
final class DoraRoiPreflightPageTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    /** @var list<object> */
    private array $created = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->created) as $entity) {
            try {
                $found = $this->em->find($entity::class, $entity->getId());
                if ($found !== null) {
                    $this->em->remove($found);
                }
                $this->em->flush();
            } catch (\Throwable) {
            }
        }
        parent::tearDown();
    }

    #[Test]
    public function gapsLinkToTheRecordThatNeedsTheEntry(): void
    {
        $uid = substr(md5(uniqid('', true)), 0, 10);
        $tenant = (new Tenant())->setName('Bank ' . $uid)->setCode('roi_' . $uid);
        $tenant->setDoraEntityCategory(Tenant::DORA_FINANCIAL_ENTITY);
        $this->persist($tenant);
        $supplier = new Supplier();
        $supplier->setTenant($tenant)->setName('Cloud ' . $uid)->setEmail('c@example.test')->setAddress('Weg 1')
            ->setCriticality('high')->setServiceProvided('Hosting')->setLeiCode('5493001KJTIIGC8Y1R12')->setIsDoraRelevant(true);
        $supplier->setStatus('active');
        $this->persist($supplier);
        $user = new User();
        $user->setEmail(uniqid('roi_', true) . '@example.test')->setFirstName('Max')->setLastName('Muster')
            ->setRoles(['ROLE_MANAGER'])->setPassword('hashed')->setTenant($tenant)->setIsActive(true);
        $this->persist($user);
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/en/authority/dora-roi');

        self::assertResponseIsSuccessful();
        $links = $crawler->filter('#dora-roi-gaps a')->each(static fn ($a): string => (string) $a->attr('href'));
        self::assertContains('/en/supplier/' . $supplier->getId() . '/edit', $links, 'the contract gap links to the supplier');
        self::assertSame([], array_filter($links, static fn (string $h): bool => str_contains($h, 'tenant-compliance-settings')), 'a manager is not sent to a page that answers 403 (#1669)');
        self::assertStringContainsString('maintained by the administration', $crawler->filter('#dora-roi-gaps')->text(), 'the gap says who maintains it');
        self::assertStringContainsString('Cloud ' . $uid, $crawler->filter('#dora-roi-gaps')->text());
    }

    #[Test]
    public function theSupplierFormListsEveryContractAndCanAddOne(): void
    {
        $uid = substr(md5(uniqid('', true)), 0, 10);
        $tenant = (new Tenant())->setName('Bank ' . $uid)->setCode('roi_' . $uid);
        $tenant->setDoraEntityCategory(Tenant::DORA_FINANCIAL_ENTITY);
        $this->persist($tenant);
        $supplier = new Supplier();
        $supplier->setTenant($tenant)->setName('Cloud ' . $uid)->setEmail('c@example.test')->setAddress('Weg 1')
            ->setCriticality('high')->setServiceProvided('Hosting')->setLeiCode('5493001KJTIIGC8Y1R12')->setIsDoraRelevant(true);
        $supplier->setStatus('active');
        $supplier->addDoraContract((new SupplierDoraContract())->setReference('C-' . $uid))
            ->addDoraContract((new SupplierDoraContract())->setReference('D-' . $uid));
        $this->persist($supplier);
        $user = new User();
        $user->setEmail(uniqid('roi_', true) . '@example.test')->setFirstName('Max')->setLastName('Muster')
            ->setRoles(['ROLE_MANAGER'])->setPassword('hashed')->setTenant($tenant)->setIsActive(true);
        $this->persist($user);
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/en/supplier/' . $supplier->getId() . '/edit');

        self::assertResponseIsSuccessful();
        $references = $crawler->filter('[data-controller="form-collection"] input[name$="[reference]"]')->each(static fn ($i): string => (string) $i->attr('value'));
        self::assertSame(['C-' . $uid, 'D-' . $uid], $references);
        self::assertNotEmpty($crawler->filter('[data-controller="form-collection"][data-prototype]'), 'the row template for the add button');
        self::assertSame('Add contract', $crawler->filter('[data-controller="form-collection"]')->attr('data-form-collection-add-label-value'));
    }

    private function persist(object $entity): void
    {
        $this->em->persist($entity);
        $this->em->flush();
        $this->created[] = $entity;
    }
}
