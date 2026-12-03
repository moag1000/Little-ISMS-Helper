<?php

declare(strict_types=1);

namespace App\Tests\EventListener;

use App\Entity\DataBreach;
use App\Entity\Incident;
use App\Entity\Tenant;
use App\Enum\IncidentSeverity;
use App\Enum\IncidentStatus;
use App\Service\TenantContext;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * S43: an incident flagged "data breach occurred" with only its required fields (no description, no
 * measures) answered 500: the draft insert hit NOT NULL columns (likely_consequences, …), the failed
 * flush closed the EntityManager. The draft must exist whatever the incident leaves empty — the 72 h
 * duty hangs on it. Real database, real listener chain; the columns are discovered from the mapping.
 */
final class IncidentDataBreachDraftListenerDbTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private Connection $conn;
    private ?Tenant $tenant = null;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->conn = $this->em->getConnection();

        $uid = uniqid('', true);
        $this->tenant = new Tenant();
        $this->tenant->setName('Breach draft ' . $uid);
        $this->tenant->setCode('bd_' . $uid);
        $this->em->persist($this->tenant);
        $this->em->flush();
        self::getContainer()->get(TenantContext::class)->setCurrentTenant($this->tenant);
    }

    protected function tearDown(): void
    {
        $tenantId = $this->tenant?->getId();
        if ($tenantId !== null) {
            $this->conn->executeStatement('DELETE FROM workflow_instances WHERE tenant_id = ?', [$tenantId]);
            $this->conn->executeStatement('DELETE FROM data_breach WHERE tenant_id = ?', [$tenantId]);
            $this->conn->executeStatement('DELETE FROM incident WHERE tenant_id = ?', [$tenantId]);
            $this->conn->executeStatement('DELETE FROM tenant WHERE id = ?', [$tenantId]);
        }
        $this->tenant = null;

        parent::tearDown();
    }

    #[Test]
    public function bareIncidentStillGetsItsDraftAndTheRequestKeepsWorking(): void
    {
        $incident = $this->bareIncident();
        $this->em->persist($incident);
        $this->em->flush();

        self::assertTrue($this->em->isOpen(), 'the EntityManager stays open');
        self::assertSame(1, (int) $this->conn->fetchOne(
            'SELECT COUNT(*) FROM data_breach WHERE incident_id = ?',
            [$incident->getId()],
        ), 'the draft exists');

        // A further write of the same request works.
        $incident->setTitle('Renamed ' . uniqid());
        $this->em->flush();
        self::assertTrue($this->em->isOpen());
        self::assertSame($incident->getTitle(), $this->conn->fetchOne('SELECT title FROM incident WHERE id = ?', [$incident->getId()]));
    }

    #[Test]
    public function draftHoldsNothingBeyondWhatTheIncidentStates(): void
    {
        $incident = $this->bareIncident();
        $this->em->persist($incident);
        $this->em->flush();

        $this->em->clear();
        $breach = $this->em->getRepository(DataBreach::class)->findOneBy(['incident' => $incident->getId()]);
        self::assertInstanceOf(DataBreach::class, $breach);
        self::assertFalse($breach->isComplete(), 'an empty draft is honestly incomplete');
        self::assertNull($breach->getLikelyConsequences());
    }

    /**
     * Discovery: every NOT NULL column of the draft is either nullable-by-design, has a default on a new
     * entity, or is set by prefill from a bare incident — a column added later without one fails here.
     */
    #[Test]
    public function everyNotNullColumnIsCoveredByADraftFromABareIncident(): void
    {
        $incident = $this->bareIncident();
        $this->em->persist($incident);
        $this->em->flush();
        $this->em->clear();

        $breach = $this->em->getRepository(DataBreach::class)->findOneBy(['incident' => $incident->getId()]);
        self::assertInstanceOf(DataBreach::class, $breach);

        $meta = $this->em->getClassMetadata(DataBreach::class);
        self::assertInstanceOf(ClassMetadata::class, $meta);
        foreach ($meta->fieldMappings as $field => $mapping) {
            if (($mapping->nullable ?? false) || ($mapping->id ?? false) || $mapping->notInsertable ?? false) {
                continue;
            }
            self::assertNotNull($meta->getFieldValue($breach, $field), sprintf('NOT NULL column %s is filled', $field));
        }
    }

    private function bareIncident(): Incident
    {
        $incident = new Incident();
        $incident->setTenant($this->tenant);
        $incident->setIncidentNumber('INC-' . uniqid());
        $incident->setTitle('Bare breach ' . uniqid());
        $incident->setDescription('Mailbox exposed');
        $incident->setCategory('data_breach');
        $incident->setSeverity(IncidentSeverity::High);
        $incident->setStatus(IncidentStatus::Reported);
        $incident->setDetectedAt(new \DateTimeImmutable());
        $incident->setDataBreachOccurred(true);

        return $incident;
    }
}
