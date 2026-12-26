<?php

declare(strict_types=1);

namespace App\Tests\Service\Tour;

use App\Entity\Risk;
use App\Entity\Tenant;
use App\Enum\RiskStatus;
use App\Service\TenantContext;
use App\Service\Tour\TourRecordFinder;
use App\Tests\Contract\Support\ContractRecordFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Which record a tour step opens: of the own organisation only, and the one worth showing. */
final class TourRecordFinderTest extends KernelTestCase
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

    /** Every query runs, and without an organisation nothing tenant-owned is found. */
    #[Test]
    public function everyKindCanBeAskedForInAnEmptyOrganisation(): void
    {
        $this->enter($this->tenant());
        foreach (array_keys(TourRecordFinder::KINDS) as $kind) {
            if ($kind !== 'framework') {
                self::assertNull($this->finder()->find($kind), $kind);
            }
        }
        $this->finder()->find('framework');
    }

    #[Test]
    public function theHighestOpenRiskOfTheOwnOrganisationIsShown(): void
    {
        $own = $this->tenant();
        $this->risk($own, 2, RiskStatus::Assessed);
        $high = $this->risk($own, 4, RiskStatus::Assessed);
        $this->risk($own, 5, RiskStatus::Closed);
        $this->risk($this->tenant(), 5, RiskStatus::Assessed);
        $this->em->flush();
        $this->enter($own);

        self::assertSame($high, $this->finder()->find('risk'));
        self::assertNull($this->finder()->find('own_risk'), 'nobody is logged in');
    }

    private function risk(Tenant $tenant, int $level, RiskStatus $status): Risk
    {
        $risk = (new ContractRecordFactory($this->em))->create(Risk::class, $tenant, 'tour' . bin2hex(random_bytes(3)));
        self::assertInstanceOf(Risk::class, $risk);

        return $risk->setResidualProbability($level)->setResidualImpact($level)->setStatus($status);
    }

    private function tenant(): Tenant
    {
        $key = bin2hex(random_bytes(4));
        $tenant = (new Tenant())->setCode('tourf_' . $key)->setName('Tour ' . $key);
        $this->em->persist($tenant);
        $this->em->flush();

        return $tenant;
    }

    private function enter(Tenant $tenant): void
    {
        self::getContainer()->get(TenantContext::class)->setCurrentTenant($tenant);
    }

    private function finder(): TourRecordFinder
    {
        return self::getContainer()->get(TourRecordFinder::class);
    }
}
