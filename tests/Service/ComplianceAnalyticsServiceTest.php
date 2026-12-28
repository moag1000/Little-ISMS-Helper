<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\ComplianceFramework;
use App\Entity\ComplianceRequirement;
use App\Entity\ComplianceRequirementFulfillment;
use App\Entity\Control;
use App\Entity\KpiSnapshot;
use App\Repository\KpiSnapshotRepository;
use App\Entity\Tenant;
use App\Repository\ComplianceFrameworkRepository;
use App\Repository\ComplianceMappingRepository;
use App\Repository\ComplianceRequirementFulfillmentRepository;
use App\Repository\ComplianceRequirementRepository;
use App\Repository\ControlRepository;
use App\Service\ComplianceAnalyticsService;
use App\Service\ComplianceAssessmentService;
use App\Service\TenantContext;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;

/**
 * Tests for ComplianceAnalyticsService
 *
 * Phase 7B: Tests for multi-framework compliance analytics
 */
#[AllowMockObjectsWithoutExpectations]
class ComplianceAnalyticsServiceTest extends TestCase
{
    private MockObject $frameworkRepository;
    private MockObject $requirementRepository;
    private MockObject $mappingRepository;
    private MockObject $controlRepository;
    private MockObject $tenantContext;
    private MockObject $assessmentService;
    private ComplianceAnalyticsService $service;

    protected function setUp(): void
    {
        $this->frameworkRepository = $this->createMock(ComplianceFrameworkRepository::class);
        $this->requirementRepository = $this->createMock(ComplianceRequirementRepository::class);
        $this->mappingRepository = $this->createMock(ComplianceMappingRepository::class);
        $this->controlRepository = $this->createMock(ControlRepository::class);
        $this->tenantContext = $this->createMock(TenantContext::class);
        $this->assessmentService = $this->createMock(ComplianceAssessmentService::class);

        $this->service = new ComplianceAnalyticsService(
            $this->frameworkRepository,
            $this->requirementRepository,
            $this->mappingRepository,
            $this->controlRepository,
            $this->tenantContext,
            $this->assessmentService,
        );
    }

    // ==================== getFrameworkComparison() Tests ====================

    #[Test]
    public function testGetFrameworkComparisonWithData(): void
    {
        $tenant = $this->createTenant(1, 'Test Tenant');
        $framework = $this->createFramework(1, 'ISO 27001', 'ISO27001', true);

        $this->tenantContext->method('getCurrentTenant')->willReturn($tenant);
        $this->frameworkRepository->method('findActiveFrameworks')->willReturn([$framework]);
        $this->requirementRepository->method('getFrameworkStatisticsForTenantBulk')
            ->willReturnCallback(fn (array $frameworks): array => array_fill_keys(array_map(static fn ($f): int => (int) $f->id, $frameworks), [
                'total' => 100,
                'applicable' => 80,
                'fulfilled' => 60,
                'in_progress' => 10,
            ]));

        $result = $this->service->getFrameworkComparison();

        $this->assertArrayHasKey('frameworks', $result);
        $this->assertArrayHasKey('summary', $result);
        $this->assertCount(1, $result['frameworks']);

        $framework = $result['frameworks'][0];
        $this->assertEquals('ISO 27001', $framework['name']);
        $this->assertEquals(75.0, $framework['compliance_percentage']); // 60/80 * 100
        $this->assertEquals(60, $framework['fulfilled']);
        $this->assertEquals(10, $framework['not_started']); // 80 - 60 - 10
    }

    #[Test]
    public function testGetFrameworkComparisonWithNoTenant(): void
    {
        $framework = $this->createFramework(1, 'ISO 27001', 'ISO27001', false);

        $this->tenantContext->method('getCurrentTenant')->willReturn(null);
        $this->frameworkRepository->method('findActiveFrameworks')->willReturn([$framework]);

        $result = $this->service->getFrameworkComparison();

        $this->assertArrayHasKey('frameworks', $result);
        $this->assertCount(1, $result['frameworks']);
        $this->assertEquals(0, $result['frameworks'][0]['compliance_percentage']);
    }

    #[Test]
    public function testGetFrameworkComparisonWithEmptyFrameworks(): void
    {
        $tenant = $this->createTenant(1, 'Test');

        $this->tenantContext->method('getCurrentTenant')->willReturn($tenant);
        $this->frameworkRepository->method('findActiveFrameworks')->willReturn([]);

        $result = $this->service->getFrameworkComparison();

        $this->assertArrayHasKey('frameworks', $result);
        $this->assertCount(0, $result['frameworks']);
        $this->assertEquals(0, $result['summary']['average_compliance']);
    }

    #[Test]
    public function testGetFrameworkComparisonSortsDescending(): void
    {
        $tenant = $this->createTenant(1, 'Test');
        $fw1 = $this->createFramework(1, 'Low', 'LOW', false);
        $fw2 = $this->createFramework(2, 'High', 'HIGH', false);

        $this->tenantContext->method('getCurrentTenant')->willReturn($tenant);
        $this->frameworkRepository->method('findActiveFrameworks')->willReturn([$fw1, $fw2]);

        $this->requirementRepository->method('getFrameworkStatisticsForTenantBulk')
            ->willReturnCallback(function (array $frameworks) {
                $stats = [];
                foreach ($frameworks as $fw) {
                    $stats[(int) $fw->id] = $fw->getCode() === 'HIGH'
                        ? ['total' => 10, 'applicable' => 10, 'fulfilled' => 9, 'in_progress' => 0]
                        : ['total' => 10, 'applicable' => 10, 'fulfilled' => 3, 'in_progress' => 0];
                }

                return $stats;
            });

        $result = $this->service->getFrameworkComparison();

        $this->assertEquals('High', $result['frameworks'][0]['name']);
        $this->assertEquals('Low', $result['frameworks'][1]['name']);
    }

    /** #1744: "gefährdet" is one count — every framework below the threshold, mandatory or not, in the KPI and the summary alike. */
    #[Test]
    public function atRiskCountsEveryFrameworkBelowTheThresholdOnce(): void
    {
        $tenant = $this->createTenant(1, 'Test');
        $frameworks = [
            $this->createFramework(1, 'Mandatory low', 'A', true),
            $this->createFramework(2, 'Optional low', 'B', false),
            $this->createFramework(3, 'Optional fine', 'C', false),
        ];
        $this->tenantContext->method('getCurrentTenant')->willReturn($tenant);
        $this->frameworkRepository->method('findActiveFrameworks')->willReturn($frameworks);
        $this->requirementRepository->method('getFrameworkStatisticsForTenantBulk')
            ->willReturnCallback(function (array $list): array {
                $fulfilled = ['A' => 5, 'B' => 7, 'C' => 9];
                $stats = [];
                foreach ($list as $fw) {
                    $stats[(int) $fw->id] = ['total' => 10, 'applicable' => 10, 'fulfilled' => $fulfilled[$fw->getCode()], 'in_progress' => 0];
                }

                return $stats;
            });

        $result = $this->service->getFrameworkComparison();
        $below = count(array_filter($result['frameworks'], static fn (array $f): bool => $f['compliance_percentage'] < ComplianceAnalyticsService::AT_RISK_BELOW));

        $this->assertSame(2, $below);
        $this->assertSame($below, $result['summary']['at_risk']);
    }

    // getControlCoverageMatrix() runs one SQL query: tests/Service/ReportServicesSqlAggregatesTest.php

    // ==================== getFrameworkOverlap() Tests ====================

    #[Test]
    public function testGetFrameworkOverlapWithTwoFrameworks(): void
    {
        $fw1 = $this->createFramework(1, 'ISO 27001', 'ISO', false);
        $fw2 = $this->createFramework(2, 'TISAX', 'TISAX', false);

        $this->frameworkRepository->method('findActiveFrameworks')->willReturn([$fw1, $fw2]);
        $this->requirementRepository->method('findByFramework')
            ->willReturn([]);

        $result = $this->service->getFrameworkOverlap();

        $this->assertArrayHasKey('overlaps', $result);
        $this->assertArrayHasKey('frameworks', $result);
    }

    #[Test]
    public function testGetFrameworkOverlapWithSingleFramework(): void
    {
        $fw = $this->createFramework(1, 'ISO 27001', 'ISO', false);

        $this->frameworkRepository->method('findActiveFrameworks')->willReturn([$fw]);
        $this->requirementRepository->method('findByFramework')->willReturn([]);

        $result = $this->service->getFrameworkOverlap();

        $this->assertCount(0, $result['overlaps']); // No overlap possible with single framework
    }

    #[Test]
    public function testGapAnalysisShowsTenantFulfillmentNotControlDerived(): void
    {
        $tenant = $this->createTenant(1, 'T');
        $framework = $this->createFramework(1, 'ISO', 'ISO', false);

        $gap = $this->createMock(ComplianceRequirement::class);
        $gap->method('getId')->willReturn(42);
        $gap->method('getRequirementId')->willReturn('A.5.1');
        $gap->method('getTitle')->willReturn('Gap');
        $gap->method('getCategory')->willReturn('Test');
        $gap->method('getPriority')->willReturn('high');
        $gap->method('getMappedControls')->willReturn(new ArrayCollection());

        $crf = $this->createMock(ComplianceRequirementFulfillment::class);
        $crf->method('getRequirement')->willReturn($gap);
        $crf->method('getFulfillmentPercentage')->willReturn(20); // tenant fulfillment

        $fulfillmentRepo = $this->createMock(ComplianceRequirementFulfillmentRepository::class);
        $fulfillmentRepo->method('percentagesByRequirement')->willReturn([$gap->getId() => 20]);

        $this->tenantContext->method('getCurrentTenant')->willReturn($tenant);
        $this->frameworkRepository->method('findActiveFrameworks')->willReturn([$framework]);
        $this->requirementRepository->method('findGapsByFrameworks')->willReturn([$framework->getId() => [$gap]]);

        $service = new ComplianceAnalyticsService(
            $this->frameworkRepository,
            $this->requirementRepository,
            $this->mappingRepository,
            $this->controlRepository,
            $this->tenantContext,
            $this->assessmentService,
            null,
            $fulfillmentRepo,
        );

        $highGaps = $service->getGapAnalysis()['by_priority']['high'];

        self::assertCount(1, $highGaps);
        self::assertSame(20, $highGaps[0]['fulfillment']); // tenant value, not 80
        self::assertSame(80, $highGaps[0]['gap_size']);     // 100 - 20
    }

    // ==================== getGapAnalysis() Tests ====================

    #[Test]
    public function testGetGapAnalysisGroupsByPriority(): void
    {
        $framework = $this->createFramework(1, 'ISO', 'ISO', false);
        $gap1 = $this->createRequirementWithPriority('1', 'Critical Gap', 'critical', 20.0);
        $gap2 = $this->createRequirementWithPriority('2', 'High Gap', 'high', 50.0);

        $this->frameworkRepository->method('findActiveFrameworks')->willReturn([$framework]);
        $this->requirementRepository->method('findGapsByFrameworks')->willReturn([$framework->getId() => [$gap1, $gap2]]);

        $result = $this->service->getGapAnalysis();

        $this->assertArrayHasKey('by_priority', $result);
        $this->assertArrayHasKey('critical', $result['by_priority']);
        $this->assertArrayHasKey('high', $result['by_priority']);
        $this->assertEquals(2, $result['summary']['total_gaps']);
    }

    #[Test]
    public function testGetGapAnalysisWithNoGaps(): void
    {
        $this->frameworkRepository->method('findActiveFrameworks')->willReturn([]);

        $result = $this->service->getGapAnalysis();

        $this->assertEquals(0, $result['summary']['total_gaps']);
    }

    // ==================== getTransitiveCompliance() Tests ====================

    #[Test]
    public function testGetTransitiveComplianceFindsMultiFrameworkControls(): void
    {
        $control = $this->createControl('A.5.1', 'Test', 'implemented');
        $fw1 = $this->createFramework(1, 'ISO', 'ISO', false);
        $fw2 = $this->createFramework(2, 'TISAX', 'TISAX', false);
        $req1 = $this->createRequirement('1', 'Req 1', $fw1);
        $req2 = $this->createRequirement('2', 'Req 2', $fw2);

        $this->controlRepository->method('findBy')
            ->willReturn([$control]);
        $this->requirementRepository->method('findByControl')
            ->willReturn([$req1, $req2]);

        $result = $this->service->getTransitiveCompliance();

        $this->assertArrayHasKey('controls', $result);
        $this->assertArrayHasKey('summary', $result);
        $this->assertGreaterThanOrEqual(1, $result['summary']['multi_framework_controls']);
    }

    #[Test]
    public function testGetTransitiveComplianceWithNoImplementedControls(): void
    {
        $this->controlRepository->method('findBy')->willReturn([]);

        $result = $this->service->getTransitiveCompliance();

        $this->assertEquals(0, $result['summary']['multi_framework_controls']);
    }

    // ==================== getComplianceRoadmap() Tests ====================

    #[Test]
    public function testGetComplianceRoadmapWithFrameworks(): void
    {
        $tenant = $this->createTenant(1, 'Test');
        $framework = $this->createFramework(1, 'ISO', 'ISO', true);

        $this->tenantContext->method('getCurrentTenant')->willReturn($tenant);
        $this->frameworkRepository->method('findActiveFrameworks')->willReturn([$framework]);
        $this->requirementRepository->method('getFrameworkStatisticsForTenantBulk')
            ->willReturnCallback(fn (array $frameworks): array => array_fill_keys(array_map(static fn ($f): int => (int) $f->id, $frameworks), ['total' => 100, 'applicable' => 50, 'fulfilled' => 25]));

        $result = $this->service->getComplianceRoadmap();

        $this->assertArrayHasKey('roadmap', $result);
        $this->assertArrayHasKey('summary', $result);
        $this->assertEquals(50.0, $result['roadmap'][0]['current_compliance']);
    }

    #[Test]
    public function testGetComplianceRoadmapWithNoTenant(): void
    {
        $framework = $this->createFramework(1, 'ISO', 'ISO', false);

        $this->tenantContext->method('getCurrentTenant')->willReturn(null);
        $this->frameworkRepository->method('findActiveFrameworks')->willReturn([$framework]);

        $result = $this->service->getComplianceRoadmap();

        $this->assertArrayHasKey('roadmap', $result);
        $this->assertEquals(0, $result['roadmap'][0]['current_compliance']);
    }

    // ==================== getExecutiveSummary() Tests ====================

    #[Test]
    public function testGetExecutiveSummaryReturnsAllMetrics(): void
    {
        $tenant = $this->createTenant(1, 'Test');
        $framework = $this->createFramework(1, 'ISO', 'ISO', false);

        $this->tenantContext->method('getCurrentTenant')->willReturn($tenant);
        $this->frameworkRepository->method('findActiveFrameworks')->willReturn([$framework]);
        $this->requirementRepository->method('getFrameworkStatisticsForTenantBulk')
            ->willReturnCallback(fn (array $frameworks): array => array_fill_keys(array_map(static fn ($f): int => (int) $f->id, $frameworks), ['total' => 10, 'applicable' => 10, 'fulfilled' => 8, 'in_progress' => 1]));
        $this->requirementRepository->method('findGapsByFrameworks')->willReturn([]);
        $this->controlRepository->method('findBy')->willReturn([]);

        $result = $this->service->getExecutiveSummary();

        $this->assertArrayHasKey('overall_compliance', $result);
        $this->assertArrayHasKey('frameworks', $result);
        $this->assertArrayHasKey('gaps', $result);
        $this->assertArrayHasKey('efficiency', $result);
        $this->assertArrayHasKey('trend', $result);
    }

    #[Test]
    public function testComplianceTrendIsHonestUnknownWithoutSnapshotHistory(): void
    {
        $tenant = $this->createTenant(1, 'Test');
        $framework = $this->createFramework(1, 'ISO', 'ISO', false);

        $this->tenantContext->method('getCurrentTenant')->willReturn($tenant);
        $this->frameworkRepository->method('findActiveFrameworks')->willReturn([$framework]);
        $this->requirementRepository->method('getFrameworkStatisticsForTenantBulk')
            ->willReturnCallback(fn (array $frameworks): array => array_fill_keys(array_map(static fn ($f): int => (int) $f->id, $frameworks), ['total' => 10, 'applicable' => 10, 'fulfilled' => 8, 'in_progress' => 1]));
        $this->requirementRepository->method('findGapsByFrameworks')->willReturn([]);
        $this->controlRepository->method('findBy')->willReturn([]);

        // No KpiSnapshotRepository wired → no comparable history.
        $trend = $this->service->getExecutiveSummary()['trend'];

        self::assertFalse($trend['available']);
        self::assertNull($trend['change']); // the old code fabricated +2.5 here
        self::assertSame('stable', $trend['direction']);
    }

    #[Test]
    public function testComplianceTrendUsesRealSnapshotDelta(): void
    {
        $tenant = $this->createTenant(1, 'Test');
        $framework = $this->createFramework(1, 'ISO', 'ISO', false);

        $this->tenantContext->method('getCurrentTenant')->willReturn($tenant);
        $this->frameworkRepository->method('findActiveFrameworks')->willReturn([$framework]);
        $this->requirementRepository->method('getFrameworkStatisticsForTenantBulk')
            ->willReturnCallback(fn (array $frameworks): array => array_fill_keys(array_map(static fn ($f): int => (int) $f->id, $frameworks), ['total' => 10, 'applicable' => 10, 'fulfilled' => 8, 'in_progress' => 1]));
        $this->requirementRepository->method('findGapsByFrameworks')->willReturn([]);
        $this->controlRepository->method('findBy')->willReturn([]);

        $snapshot = $this->createMock(KpiSnapshot::class);
        $snapshot->method('getKpiData')->willReturn(['average_compliance' => 70]);
        $snapshotRepo = $this->createMock(KpiSnapshotRepository::class);
        $snapshotRepo->method('findClosestBefore')->willReturn($snapshot);

        $service = new ComplianceAnalyticsService(
            $this->frameworkRepository,
            $this->requirementRepository,
            $this->mappingRepository,
            $this->controlRepository,
            $this->tenantContext,
            $this->assessmentService,
            $snapshotRepo,
        );

        $trend = $service->getExecutiveSummary()['trend'];

        // current 80% (8/10) - previous 70% = +10
        self::assertTrue($trend['available']);
        self::assertSame(10.0, $trend['change']);
        self::assertSame('up', $trend['direction']);
    }

    // ==================== Helper Methods ====================

    private function createTenant(int $id, string $name): Tenant
    {
        $tenant = $this->createMock(Tenant::class);
        $tenant->method('getId')->willReturn($id);
        $tenant->method('getName')->willReturn($name);
        return $tenant;
    }

    private function createFramework(int $id, string $name, string $code, bool $mandatory): ComplianceFramework
    {
        $framework = $this->createMock(ComplianceFramework::class);
        $framework->id = $id;
        $framework->method('getId')->willReturn($id);
        $framework->method('getName')->willReturn($name);
        $framework->method('getCode')->willReturn($code);
        $framework->method('getVersion')->willReturn('1.0');
        $framework->method('isMandatory')->willReturn($mandatory);
        return $framework;
    }

    private function createControl(string $controlId, string $name, string $status): Control
    {
        $control = $this->createMock(Control::class);
        $control->method('getId')->willReturn(1);
        $control->method('getControlId')->willReturn($controlId);
        $control->method('getName')->willReturn($name);
        $control->method('getImplementationStatus')->willReturn($status);
        $control->method('getCategory')->willReturn('A.5');
        return $control;
    }

    private function createRequirement(string $reqId, string $title, ComplianceFramework $framework): ComplianceRequirement
    {
        $requirement = $this->createMock(ComplianceRequirement::class);
        $requirement->method('getRequirementId')->willReturn($reqId);
        $requirement->method('getTitle')->willReturn($title);
        $requirement->method('getFramework')->willReturn($framework);
        $requirement->method('getMappedControls')->willReturn(new ArrayCollection());
        return $requirement;
    }

    private function createRequirementWithPriority(string $reqId, string $title, string $priority, float $fulfillment): ComplianceRequirement
    {
        $requirement = $this->createMock(ComplianceRequirement::class);
        $requirement->method('getRequirementId')->willReturn($reqId);
        $requirement->method('getTitle')->willReturn($title);
        $requirement->method('getCategory')->willReturn('Test');
        $requirement->method('getPriority')->willReturn($priority);
        $requirement->method('getMappedControls')->willReturn(new ArrayCollection());
        return $requirement;
    }
}
