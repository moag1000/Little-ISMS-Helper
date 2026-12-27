<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Tenant;
use App\Entity\User;
use App\Service\ModuleConfigurationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class KritisThresholdPageTest extends WebTestCase
{
    #[Test]
    public function pageShowsCriteriaAndProposesFromTheValues(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $uid = str_replace('.', '', uniqid('kr', true));
        $tenant = (new Tenant())->setName('K ' . $uid)->setCode('k_' . $uid);
        $tenant->setActiveModules([...static::getContainer()->get(ModuleConfigurationService::class)->getInstanceDefaultModules(), 'nis2_dora']);
        $em->persist($tenant);
        $user = (new User())->setEmail('kr_' . $uid . '@example.com')->setFirstName('K')->setLastName('R')
            ->setRoles(['ROLE_MANAGER'])->setPassword('x')->setTenant($tenant)->setIsActive(true);
        $em->persist($user);
        $em->flush();
        $client->loginUser($user);

        $crawler = $client->request('GET', '/de/kritis-schwellenpruefung');
        self::assertResponseIsSuccessful();
        self::assertCount(9, $crawler->filter('optgroup'));
        self::assertStringNotContainsString('Schwellenwert erreicht', (string) $client->getResponse()->getContent());

        $client->request('GET', '/de/kritis-schwellenpruefung?category=a5_1_1');
        self::assertSelectorTextContains('body', 'Vollstationäre Fallzahl');
        self::assertSelectorTextContains('body', '30 000');
        self::assertStringNotContainsString('Schwellenwert erreicht', (string) $client->getResponse()->getContent());

        $client->request('GET', '/de/kritis-schwellenpruefung?category=a5_1_1&v[0]=31%20000');
        self::assertSelectorTextContains('body', 'Schwellenwert erreicht');
        self::assertSelectorTextContains('body', 'Anhang 5 Teil 3 Nr. 1.1 BSI-KritisV');

        $client->request('GET', '/de/kritis-schwellenpruefung?category=a5_1_1&v[0]=100');
        self::assertSelectorTextContains('body', 'Schwellenwert nicht erreicht');

        $crawler = $client->request('GET', '/de/kritis-schwellenpruefung?category=a7_1_2_4&v[0]=1');
        self::assertCount(1, $crawler->filter('select[name="v[0]"] option[selected][value="1"]'));
        self::assertSelectorTextContains('body', 'Schwellenwert erreicht');
    }
}
