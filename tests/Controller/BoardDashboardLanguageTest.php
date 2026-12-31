<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** #1769: the status cards of the Leitung dashboard spoke German in the English page and wrote "65.4%" in the German one. */
final class BoardDashboardLanguageTest extends WebTestCase
{
    #[Test]
    public function theStatusCardsAreWordedAndFormattedInTheLanguageOfThePage(): void
    {
        $client = self::createClient();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $tenant = (new Tenant())->setName('Board ' . uniqid())->setCode('board' . uniqid());
        $em->persist($tenant);
        $leitung = (new User())->setEmail('board_' . uniqid() . '@example.com')->setFirstName('B')->setLastName('Oard')->setRoles(['ROLE_TOP_MGMT'])->setTenant($tenant)->setIsActive(true);
        $leitung->setPassword('x');
        $em->persist($leitung);
        $em->flush();
        $client->loginUser($leitung);

        $client->request('GET', '/en/dashboards/board');
        self::assertResponseIsSuccessful();
        $en = $client->getCrawler()->filter('main')->text();
        self::assertStringNotContainsString('implementiert', $en);
        self::assertStringNotContainsString('konform', $en);
        self::assertMatchesRegularExpression('/\d+(\.\d)?% implemented/', $en);
        self::assertMatchesRegularExpression('/\d+ open incidents?/', $en);

        $client->request('GET', '/de/dashboards/board');
        $de = $client->getCrawler()->filter('main')->text();
        self::assertMatchesRegularExpression('/\d+(,\d)?\x{a0}% implementiert/u', $de);
        self::assertStringNotContainsString('implemented', $de);
    }
}
