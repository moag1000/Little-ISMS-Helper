<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The preflight page answered 500 as soon as the readiness check had a warning, i.e. exactly when it had
 * something to say. An organisation without any record always has warnings (no risks, no review).
 */
final class CertificationPreflightPageTest extends WebTestCase
{
    #[Test]
    public function pageRendersWithWarningsAndShowsTheirHint(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $organisation = (new Tenant())->setCode('pf_' . uniqid())->setName('Preflight');
        $em->persist($organisation);
        $user = (new User())->setEmail('pf_' . uniqid() . '@example.com')->setFirstName('Pre')->setLastName('Flight')
            ->setRoles(['ROLE_AUDITOR'])->setPassword('hashed_password')->setTenant($organisation)
            ->setAuthProvider('local')->setIsActive(true);
        $em->persist($user);
        $em->flush();

        try {
            $client->loginUser($user);
            $client->request('GET', '/de/certification-bundle/preflight');

            self::assertResponseIsSuccessful();
            self::assertStringContainsString('ISO 27001 Clause 6.1.2', (string) $client->getResponse()->getContent());
        } finally {
            $connection = $em->getConnection();
            $connection->delete('users', ['id' => $user->getId()]);
            $connection->delete('tenant', ['id' => $organisation->getId()]);
        }
    }
}
