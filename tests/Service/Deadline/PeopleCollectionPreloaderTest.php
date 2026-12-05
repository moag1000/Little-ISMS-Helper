<?php

declare(strict_types=1);

namespace App\Tests\Service\Deadline;

use App\Entity\DataBreach;
use App\Entity\Person;
use App\Entity\Tenant;
use App\Service\Deadline\PeopleCollectionPreloader;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * My Day read a deputy list and an assessor per record: one query each (197 statements, budget 150). The preloader
 * answers a whole list with one query per association (all to-one holders in one), also for records whose
 * deputy list is empty.
 */
final class PeopleCollectionPreloaderTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private int $tenantId;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $uid = substr(uniqid('', true), -10);
        $tenant = (new Tenant())->setName('Preload ' . $uid)->setCode('preload_' . $uid);
        $this->em->persist($tenant);
        $deputy = (new Person())->setFullName('Deputy ' . $uid)->setTenant($tenant);
        $this->em->persist($deputy);
        for ($i = 0; $i < 4; ++$i) {
            $person = (new Person())->setFullName('Assessor ' . $i . ' ' . $uid)->setTenant($tenant);
            $this->em->persist($person);
            // two of four breaches have a deputy, two have none
            $breach = (new DataBreach())->setTenant($tenant)->setReferenceNumber("PRE-" . $uid . "-" . $i)->setTitle("Breach " . $i)->setSeverity("medium")->setAssessorPerson($person);
            if ($i % 2 === 0) {
                $breach->addAssessorDeputyPerson($deputy);
            }
            $this->em->persist($breach);
        }
        $this->em->flush();
        $this->tenantId = (int) $tenant->getId();
        $this->em->clear();
    }

    protected function tearDown(): void
    {
        $conn = $this->em->getConnection();
        foreach ([
            'DELETE FROM data_breach_assessor_deputy WHERE data_breach_id IN (SELECT id FROM data_breach WHERE tenant_id = ?)',
            'DELETE FROM data_breach WHERE tenant_id = ?',
            'DELETE FROM person WHERE tenant_id = ?',
            'DELETE FROM tenant WHERE id = ?',
        ] as $sql) {
            try {
                $conn->executeStatement($sql, [$this->tenantId]);
            } catch (\Throwable) {
                // best effort
            }
        }
        parent::tearDown();
    }

    #[Test]
    public function readingTheHoldersAfterPreloadingCostsNoQueryPerRecord(): void
    {
        $tenant = $this->em->getReference(Tenant::class, $this->tenantId);
        $breaches = $this->em->getRepository(DataBreach::class)->findBy(['tenant' => $tenant]);
        self::assertCount(4, $breaches);

        $debug = self::getContainer()->get('doctrine.debug_data_holder');
        $count = static fn (): int => array_sum(array_map('count', $debug->getData()));
        $before = $count();
        $this->em->getRepository(DataBreach::class)->find($breaches[0]->getId())->getAssessorDeputyPersons()->count();
        self::assertGreaterThan($before, $count(), 'the counter sees no query: the test below would prove nothing');

        (new PeopleCollectionPreloader($this->em))->preload($breaches, ['assessorPerson', 'assessorDeputyPersons']);

        $before = $count();
        $deputies = 0;
        foreach ($breaches as $breach) {
            $breach->getAssessorPerson()?->getFullName();
            $deputies += count($breach->getAssessorDeputyPersons()); // two of the four lists are empty
        }
        $queries = $count() - $before;

        self::assertSame(2, $deputies);
        self::assertSame(0, $queries, 'a holder or an empty deputy list still costs a query per record');
    }
}
