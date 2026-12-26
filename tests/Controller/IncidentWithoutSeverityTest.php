<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Incident;
use App\Entity\Tenant;
use App\Entity\User;
use App\Enum\IncidentStatus;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The severity column is nullable (old rows, rows that bypassed the form's validation): such an incident
 * must still open, and the list must show a name instead of a raw translation key.
 */
final class IncidentWithoutSeverityTest extends WebTestCase
{
    #[Test]
    public function anIncidentWithoutSeverityOpensAndTheListNamesTheGap(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $uid = str_replace('.', '', uniqid('iws', true));
        $tenant = (new Tenant())->setName('IWS ' . $uid)->setCode('iws_' . $uid);
        $em->persist($tenant);
        $user = (new User())->setEmail('iws_' . $uid . '@example.com')->setFirstName('I')->setLastName('W')
            ->setRoles(['ROLE_MANAGER'])->setPassword('hashed_password')->setTenant($tenant)->setAuthProvider('local')->setIsActive(true);
        $em->persist($user);
        $incident = (new Incident())->setTitle('Ohne Schweregrad ' . $uid)->setIncidentNumber('INC-' . $uid)
            ->setDescription('Altdaten')->setCategory('other')->setStatus(IncidentStatus::Reported)->setTenant($tenant);
        $incident->setDetectedAt(new DateTimeImmutable('-2 days'));
        $em->persist($incident);
        $em->flush();

        try {
            $client->loginUser($user);
            $client->request('GET', '/de/incident/' . $incident->getId());
            self::assertResponseIsSuccessful();

            $list = $client->request('GET', '/de/incident');
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('Ohne Schweregrad', $list->text());
            self::assertStringNotContainsString('incident.severity.', $list->html());
        } finally {
            $conn = $em->getConnection();
            $conn->delete('incident', ['id' => $incident->getId()]);
            $conn->delete('users', ['id' => $user->getId()]);
            $conn->delete('tenant', ['id' => $tenant->getId()]);
        }
    }
}
