<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Tenant;
use App\Repository\BCExerciseRepository;
use App\Repository\IncidentRepository;
use App\Service\MrisKpiService;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Result;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Test;

final class MrisKpiServiceTest extends TestCase
{
    private function makeTenant(int $id = 1): Tenant
    {
        $tenant = new Tenant();
        (new \ReflectionProperty(Tenant::class, 'id'))->setValue($tenant, $id);
        return $tenant;
    }

    private function makeService(?Connection $conn = null): MrisKpiService
    {
        $conn ??= $this->createStub(Connection::class);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($conn);
        return new MrisKpiService(
            $em,
            $this->createStub(IncidentRepository::class),
            $this->createStub(BCExerciseRepository::class),
            $this->createStub(\App\Service\AuditLogger::class),
        );
    }

    #[Test]
    public function testComputeAllReturnsEightKpis(): void
    {
        $conn = $this->createStub(Connection::class);
        $result = $this->createStub(Result::class);
        $result->method('fetchOne')->willReturn(0);
        $result->method('fetchAssociative')->willReturn(['total' => 0, 'passing' => 0]);
        $conn->method('executeQuery')->willReturn($result);

        $kpis = $this->makeService($conn)->computeAll($this->makeTenant());

        self::assertCount(8, $kpis);
        $ids = array_column($kpis, 'id');
        self::assertSame([
            'mttc',
            'phishing_resistant_mfa_share',
            'sbom_coverage',
            'kev_patch_latency',
            'restore_test_success_rate',
            'ccm_coverage',
            'crypto_inventory_coverage',
            'tlpt_findings_closure',
        ], $ids);
    }

    #[Test]
    public function phishingResistantMfaHasNoValueBecauseNoSecurityKeyLoginExists(): void
    {
        $conn = $this->createStub(Connection::class);
        $kpi = array_values(array_filter(
            $this->makeService($conn)->computeAll($this->makeTenant()),
            static fn (array $k): bool => $k['id'] === 'phishing_resistant_mfa_share',
        ))[0];

        self::assertNull($kpi['value'], 'no data, not 0 %');
        self::assertTrue($kpi['computable'], 'stays a computed KPI, not a manual input');
    }

    #[Test]
    public function testEachKpiHasMandatoryFields(): void
    {
        $conn = $this->createStub(Connection::class);
        $result = $this->createStub(Result::class);
        $result->method('fetchOne')->willReturn(0);
        $result->method('fetchAssociative')->willReturn(['total' => 0, 'passing' => 0]);
        $conn->method('executeQuery')->willReturn($result);

        $kpis = $this->makeService($conn)->computeAll($this->makeTenant());

        foreach ($kpis as $kpi) {
            self::assertArrayHasKey('id', $kpi);
            self::assertArrayHasKey('name', $kpi);
            self::assertArrayHasKey('value', $kpi);
            self::assertArrayHasKey('unit', $kpi);
            self::assertArrayHasKey('source', $kpi);
            self::assertArrayHasKey('computable', $kpi);
            self::assertArrayHasKey('mhc', $kpi);
            self::assertMatchesRegularExpression('/^MHC-\d{2}$/', $kpi['mhc']);
        }
    }

    #[Test]
    public function testComputableKpisAreThree(): void
    {
        $conn = $this->createStub(Connection::class);
        $result = $this->createStub(Result::class);
        $result->method('fetchOne')->willReturn(0);
        $result->method('fetchAssociative')->willReturn(['total' => 0, 'passing' => 0]);
        $conn->method('executeQuery')->willReturn($result);

        $kpis = $this->makeService($conn)->computeAll($this->makeTenant());
        $computable = array_filter($kpis, static fn (array $k): bool => $k['computable']);

        self::assertCount(3, $computable, 'Drei KPIs sollten automatisch berechnet werden: MTTC, MFA-Share, Restore-Test-Quote.');
    }

    #[Test]
    public function testManualKpisCarrySourceHint(): void
    {
        $conn = $this->createStub(Connection::class);
        $result = $this->createStub(Result::class);
        $result->method('fetchOne')->willReturn(0);
        $result->method('fetchAssociative')->willReturn(['total' => 0, 'passing' => 0]);
        $conn->method('executeQuery')->willReturn($result);

        $kpis = $this->makeService($conn)->computeAll($this->makeTenant());
        $manual = array_filter($kpis, static fn (array $k): bool => $k['computable'] === false);

        self::assertCount(5, $manual);
        foreach ($manual as $kpi) {
            self::assertNull($kpi['value']);
            self::assertStringContainsString('manuell', $kpi['source']);
        }
    }

    #[Test]
    public function testMttcReturnsHoursWhenIncidentDataPresent(): void
    {
        $conn = $this->createStub(Connection::class);
        $result = $this->createStub(Result::class);
        // One resolved incident, detected 6 hours before it was resolved
        $result->method('fetchAllAssociative')->willReturn([['detected_at' => '2026-01-01 08:00:00', 'resolved_at' => '2026-01-01 14:00:00']]);
        $result->method('fetchOne')->willReturn(0);
        $result->method('fetchAssociative')->willReturn(['total' => 0, 'passing' => 0]);
        $conn->method('executeQuery')->willReturn($result);

        $kpis = $this->makeService($conn)->computeAll($this->makeTenant());
        $mttc = array_values(array_filter($kpis, static fn (array $k): bool => $k['id'] === 'mttc'))[0];

        self::assertSame(6.0, $mttc['value']);
        self::assertSame('Stunden', $mttc['unit']);
    }

    #[Test]
    public function testRestoreTestRateComputesCorrectPercentage(): void
    {
        $conn = $this->createStub(Connection::class);
        $result = $this->createStub(Result::class);
        $result->method('fetchOne')->willReturn(0);
        // 8 of 10 tests passed (rating>=4) → 80%
        $result->method('fetchAssociative')->willReturn(['total' => 10, 'passing' => 8]);
        $conn->method('executeQuery')->willReturn($result);

        $kpis = $this->makeService($conn)->computeAll($this->makeTenant());
        $rate = array_values(array_filter($kpis, static fn (array $k): bool => $k['id'] === 'restore_test_success_rate'))[0];

        self::assertSame(80.0, $rate['value']);
    }

    #[Test]
    public function testManualKpiReadsValueFromTenantSettings(): void
    {
        $conn = $this->createStub(Connection::class);
        $result = $this->createStub(Result::class);
        $result->method('fetchOne')->willReturn(0);
        $result->method('fetchAssociative')->willReturn(['total' => 0, 'passing' => 0]);
        $conn->method('executeQuery')->willReturn($result);

        $tenant = $this->makeTenant();
        $tenant->setSettings([
            'mris' => [
                'manual_kpis' => [
                    'sbom_coverage' => 67.5,
                    'tlpt_findings_closure' => 92,
                ],
            ],
        ]);

        $kpis = $this->makeService($conn)->computeAll($tenant);
        $sbom = array_values(array_filter($kpis, static fn (array $k): bool => $k['id'] === 'sbom_coverage'))[0];
        $tlpt = array_values(array_filter($kpis, static fn (array $k): bool => $k['id'] === 'tlpt_findings_closure'))[0];

        self::assertSame(67.5, $sbom['value']);
        self::assertSame(92.0, $tlpt['value']);
    }

    #[Test]
    public function testSetManualKpisStoresValuesAndSkipsEmpties(): void
    {
        $conn = $this->createStub(Connection::class);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($conn);

        $service = new \App\Service\MrisKpiService(
            $em,
            $this->createStub(\App\Repository\IncidentRepository::class),
            $this->createStub(\App\Repository\BCExerciseRepository::class),
            $this->createStub(\App\Service\AuditLogger::class),
        );

        $tenant = $this->makeTenant();
        $service->setManualKpis($tenant, [
            'sbom_coverage' => '67.5',
            'kev_patch_latency' => 14,
            'ccm_coverage' => '',           // skip
            'crypto_inventory_coverage' => null, // skip
        ]);

        $stored = $tenant->getSettings()['mris']['manual_kpis'] ?? [];
        self::assertSame(67.5, $stored['sbom_coverage']);
        self::assertSame(14.0, $stored['kev_patch_latency']);
        self::assertArrayNotHasKey('ccm_coverage', $stored);
        self::assertArrayNotHasKey('crypto_inventory_coverage', $stored);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function refusedManualKpis(): iterable
    {
        yield 'unknown id' => [['evil_key' => 5]];
        yield 'infinite (1e999 is numeric)' => [['sbom_coverage' => '1e999']];
        yield 'percent above 100' => [['sbom_coverage' => 101]];
        yield 'negative' => [['kev_patch_latency' => -1]];
        yield 'not a number' => [['ccm_coverage' => 'abc']];
    }

    /** @param array<string, mixed> $values */
    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('refusedManualKpis')]
    public function testSetManualKpisRefusesUnknownIdsAndOutOfRangeValues(array $values): void
    {
        $tenant = $this->makeTenant();
        $this->expectException(\App\Exception\InvalidArgument\InvalidArgumentException::class);
        try {
            $this->makeService()->setManualKpis($tenant, $values);
        } finally {
            self::assertArrayNotHasKey('mris', $tenant->getSettings() ?? [], 'nothing is stored when a value is refused');
        }
    }

    #[Test]
    public function testSetManualKpisWritesAnAuditEntryWithBeforeAndAfter(): void
    {
        $audit = $this->createMock(\App\Service\AuditLogger::class);
        $audit->expects(self::once())->method('logUpdate')->with(
            'Tenant',
            self::anything(),
            ['mris_manual_kpis' => []],
            ['mris_manual_kpis' => ['sbom_coverage' => 50.0]],
            self::anything(),
        );
        $em = $this->createStub(EntityManagerInterface::class);
        $service = new MrisKpiService($em, $this->createStub(IncidentRepository::class), $this->createStub(BCExerciseRepository::class), $audit);

        $service->setManualKpis($this->makeTenant(), ['sbom_coverage' => 50]);
    }
}
