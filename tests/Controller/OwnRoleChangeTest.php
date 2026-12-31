<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * #1768: whoever changes the roles of their own account is signed out (the session carries the old roles). The page
 * they land on says why, instead of showing the sign-in form without a word.
 */
final class OwnRoleChangeTest extends WebTestCase
{
    #[Test]
    public function theSignInPageSaysThatTheOwnRoleIsSavedAndASignInIsNeeded(): void
    {
        $client = self::createClient();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $tenant = (new Tenant())->setName('Own ' . uniqid())->setCode('own' . uniqid());
        $em->persist($tenant);
        $admin = (new User())->setEmail('own_' . uniqid() . '@example.com')->setFirstName('O')->setLastName('Wn')->setRoles(['ROLE_ADMIN'])->setTenant($tenant)->setIsActive(true);
        $admin->setPassword('x');
        $em->persist($admin);
        $em->flush();

        $client->loginUser($admin);
        $crawler = $client->request('GET', '/de/admin/users/' . $admin->getId() . '/edit');
        $form = $crawler->filter('form[name="user"]')->form();
        foreach ($form['user[roles]'] as $box) {
            if ($box->availableOptionValues() === ['ROLE_AUDITOR']) {
                $box->tick();
            }
        }
        $client->submit($form);
        self::assertResponseRedirects();

        $client->followRedirects();
        $client->request('GET', '/de/admin/users/' . $admin->getId());
        self::assertStringContainsString('/login', $client->getRequest()->getUri(), 'the changed roles end the session');
        self::assertSelectorTextContains('.fa-auth-form', 'Ihre Rolle ist gespeichert');
    }
}
