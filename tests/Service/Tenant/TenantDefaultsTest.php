<?php

declare(strict_types=1);

namespace App\Tests\Service\Tenant;

use App\Entity\IncidentSlaConfig;
use App\Entity\SupplierCriticalityLevel;
use App\Entity\Tenant;
use App\Service\Tenant\TenantDefaults;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * T14: the default rows of an organisation (supplier criticality levels, incident SLAs) come from one writer —
 * at creation and once for existing organisations — never from viewing an admin page.
 */
final class TenantDefaultsTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    #[Test]
    public function aNewOrganisationGetsItsDefaultsAtCreation(): void
    {
        $tenant = $this->newTenant('t14-new');

        self::assertCount(4, $this->em->getRepository(SupplierCriticalityLevel::class)->findBy(['tenant' => $tenant]));
        self::assertCount(count(IncidentSlaConfig::DEFAULTS), $this->em->getRepository(IncidentSlaConfig::class)->findBy(['tenant' => $tenant]));
    }

    #[Test]
    public function theUpdateStepFillsWhatAnExistingOrganisationLacksAndIsIdempotent(): void
    {
        $tenant = $this->newTenant('t14-old');
        // An organisation from before the change: no rows at all.
        $this->em->createQuery('DELETE FROM ' . SupplierCriticalityLevel::class . ' x WHERE x.tenant = :t')->setParameter('t', $tenant)->execute();
        $this->em->createQuery('DELETE FROM ' . IncidentSlaConfig::class . ' x WHERE x.tenant = :t')->setParameter('t', $tenant)->execute();
        $this->em->clear();

        /** @var TenantDefaults $defaults */
        $defaults = self::getContainer()->get(TenantDefaults::class);
        $created = $defaults->seedAll();

        self::assertGreaterThanOrEqual(4 + count(IncidentSlaConfig::DEFAULTS), $created);
        $tenant = $this->em->getRepository(Tenant::class)->findOneBy(['code' => 't14-old']);
        self::assertCount(4, $this->em->getRepository(SupplierCriticalityLevel::class)->findBy(['tenant' => $tenant]));
        self::assertSame(0, $defaults->seedAll(), 'a second run changes nothing');
    }

    private function newTenant(string $code): Tenant
    {
        $tenant = new Tenant();
        $tenant->setCode($code);
        $tenant->setName($code);
        $tenant->setStatus(Tenant::STATUS_ACTIVE); // @phpstan-ignore lifecycle.directSetStatus (test fixture: initial state of an unpersisted tenant)
        $this->em->persist($tenant);
        $this->em->flush();

        return $tenant;
    }
}
