<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** #1769: "Risk: update" and "Risk updated" stood in the German activity feed of the dashboard. */
final class HomeActivityFeedLanguageTest extends WebTestCase
{
    #[Test]
    public function theFeedReadsInTheLanguageOfThePage(): void
    {
        $client = self::createClient();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $tenant = (new Tenant())->setName('Feed ' . uniqid())->setCode('feed' . uniqid());
        $em->persist($tenant);
        $admin = (new User())->setEmail('feed_' . uniqid() . '@example.com')->setFirstName('F')->setLastName('Eed')->setRoles(['ROLE_ADMIN'])->setTenant($tenant)->setIsActive(true);
        $admin->setPassword('x');
        $em->persist($admin);
        $em->flush();

        $client->loginUser($admin);
        $client->request('GET', '/de/dashboard');
        self::assertResponseIsSuccessful();
        $feed = $client->getCrawler()->filter('.activity-feed')->text();
        self::assertNotSame('', trim($feed), 'the creation of the account above is in the feed');
        self::assertDoesNotMatchRegularExpression('/: (create|update|delete)\b/', $feed, 'action codes are words of the page');
        self::assertDoesNotMatchRegularExpression('/\b\w+ (created|updated|deleted)\b/', $feed, 'the stored English wording is not shown');
        self::assertStringContainsString('Angelegt', $feed);
    }
}
