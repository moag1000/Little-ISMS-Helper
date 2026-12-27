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

    #[Test]
    public function aValueSurvivesBeingSentAgainAndABadInputIsSaid(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $uid = str_replace('.', '', uniqid('kn', true));
        $tenant = (new Tenant())->setName('K ' . $uid)->setCode('k_' . $uid);
        $tenant->setActiveModules([...static::getContainer()->get(ModuleConfigurationService::class)->getInstanceDefaultModules(), 'nis2_dora']);
        $em->persist($tenant);
        $user = (new User())->setEmail('kn_' . $uid . '@example.com')->setFirstName('K')->setLastName('N')
            ->setRoles(['ROLE_MANAGER'])->setPassword('x')->setTenant($tenant)->setIsActive(true);
        $em->persist($user);
        $em->flush();
        $client->loginUser($user);

        // 1.1.1 power plant, threshold 104 MW: 20,5 is below it, and stays below when the page is sent again.
        $url = '/de/kritis-schwellenpruefung?category=a1_1_1_1&v[0]=';
        $crawler = $client->request('GET', $url . '20,5');
        $shown = $crawler->filter('input[name="v[0]"]')->attr('value');
        self::assertSame('20,5', $shown);
        self::assertStringNotContainsString('Schwellenwert erreicht', (string) $client->getResponse()->getContent());
        $crawler = $client->request('GET', $url . urlencode((string) $shown));
        self::assertSame('20,5', $crawler->filter('input[name="v[0]"]')->attr('value'));
        self::assertStringNotContainsString('Schwellenwert erreicht', (string) $client->getResponse()->getContent());

        // Typed with a point, 20.5 is 20,5 — not 205.
        $client->request('GET', $url . '20.5');
        self::assertStringNotContainsString('Schwellenwert erreicht', (string) $client->getResponse()->getContent());

        foreach (['abc', '-5', '3,000,000'] as $bad) {
            $crawler = $client->request('GET', $url . urlencode($bad));
            self::assertSame($bad, $crawler->filter('input[name="v[0]"]')->attr('value'), $bad);
            self::assertCount(1, $crawler->filter('.invalid-feedback'), $bad);
            self::assertStringNotContainsString('Noch offen', (string) $client->getResponse()->getContent(), $bad);
        }
    }

    #[Test]
    public function anEnglishThousandsCommaIsNotReadAsADecimal(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $uid = str_replace('.', '', uniqid('ke', true));
        $tenant = (new Tenant())->setName('K ' . $uid)->setCode('k_' . $uid);
        $tenant->setActiveModules([...static::getContainer()->get(ModuleConfigurationService::class)->getInstanceDefaultModules(), 'nis2_dora']);
        $em->persist($tenant);
        $user = (new User())->setEmail('ke_' . $uid . '@example.com')->setFirstName('K')->setLastName('E')
            ->setRoles(['ROLE_MANAGER'])->setPassword('x')->setTenant($tenant)->setIsActive(true);
        $em->persist($user);
        $em->flush();
        $client->loginUser($user);

        // 104 MW is the threshold: "1,000" is a thousand (reached), not 1 (not reached).
        $client->request('GET', '/en/kritis-schwellenpruefung?category=a1_1_1_1&v[0]=1%2C000');
        self::assertStringContainsString('Threshold reached', (string) $client->getResponse()->getContent());

        $crawler = $client->request('GET', '/en/kritis-schwellenpruefung?category=a1_1_1_1&v[0]=20%2C5');
        self::assertCount(1, $crawler->filter('.invalid-feedback'));
    }
}
