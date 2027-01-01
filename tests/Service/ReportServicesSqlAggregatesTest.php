<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Asset;
use App\Repository\ControlRepository;
use App\Entity\InternalAudit;
use App\Entity\Risk;
use App\Entity\Tenant;
use App\Enum\RiskStatus;
use App\Service\ComplianceAnalyticsService;
use App\Service\DashboardStatisticsService;
use App\Service\ManagementReportService;
use App\Service\ReportBuilderService;
use App\Service\TenantContext;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The report services count in SQL (Gate 101), not by loading every row: the figures must equal what
 * a PHP count over the same rows gives, per organisation and in the organisation's own risk scale.
 * The DAMA test bundle rolls every test back.
 */
final class ReportServicesSqlAggregatesTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private TenantContext $tenantContext;
    private Tenant $tenant;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->em = $container->get(EntityManagerInterface::class);
        $this->tenantContext = $container->get(TenantContext::class);

        $this->tenant = (new Tenant())->setName('Report SQL Tenant')->setCode('report-sql-' . bin2hex(random_bytes(3)));
        $this->em->persist($this->tenant);
    }

    private function risk(RiskStatus $status, int $probability, int $impact, string $category = 'ops'): Risk
    {
        $risk = new Risk();
        $risk->setTitle('R ' . $status->value);
        $risk->setCategory($category);
        $risk->setDescription('d');
        $risk->setProbability($probability);
        $risk->setImpact($impact);
        $risk->setStatus($status);
        $risk->setCreatedAt(new \DateTimeImmutable('now')); // not "yesterday": on the 1st that is last month's column (#1767)
        $risk->setTenant($this->tenant);
        $this->em->persist($risk);

        return $risk;
    }

    /** @param callable(): mixed $fn */
    private function inTenant(callable $fn): mixed
    {
        $this->em->flush();

        return $this->tenantContext->runAs($this->tenant, $fn);
    }

    #[Test]
    public function riskTrendExcludesClosedRisks(): void
    {
        $this->risk(RiskStatus::Assessed, 4, 4);
        $this->risk(RiskStatus::Closed, 4, 4);

        $trend = $this->inTenant(fn () => static::getContainer()->get(ManagementReportService::class)->getRiskTrendData(1));

        self::assertCount(1, $trend);
        self::assertSame(1, $trend[0]['total']);
        self::assertSame(1, $trend[0]['high_critical']);
        self::assertSame(2, $trend[0]['new_risks'], 'new counts every status');
    }

    #[Test]
    public function statusFilterAcceptsBackingValueAndEnum(): void
    {
        $this->risk(RiskStatus::Assessed, 4, 4);
        $this->risk(RiskStatus::Closed, 1, 1);

        [$closed, $assessed, $unknown] = $this->inTenant(function (): array {
            $service = static::getContainer()->get(ManagementReportService::class);

            return [
                $service->getRiskManagementReport(['status' => 'closed']),
                $service->getRiskManagementReport(['status' => RiskStatus::Assessed]),
                $service->getRiskManagementReport(['status' => 'no_such_status']),
            ];
        });

        self::assertSame(1, $closed['total_risks']);
        self::assertSame(1, $assessed['total_risks']);
        self::assertSame(0, $unknown['total_risks']);
    }

    #[Test]
    public function riskReportCountsLevelsAndAverageOverEveryRisk(): void
    {
        $this->risk(RiskStatus::Assessed, 5, 5); // 25 critical
        $this->risk(RiskStatus::Assessed, 4, 3); // 12 high
        $this->risk(RiskStatus::Assessed, 1, 2); // 2 low

        $report = $this->inTenant(fn () => static::getContainer()->get(ManagementReportService::class)->getRiskManagementReport());

        self::assertSame(3, $report['total_risks']);
        self::assertSame(['critical' => 1, 'high' => 1, 'medium' => 0, 'low' => 1], $report['level_counts']);
        self::assertSame(round((25 + 12 + 2) / 3, 2), $report['average_risk_score']);
        self::assertCount(3, $report['risks']);
        self::assertSame(25, $report['risks'][0]->getRiskScore(), 'highest rated first');
        self::assertFalse($report['truncated']);
    }

    #[Test]
    public function executiveSummaryCountsControlsAndRisksInSql(): void
    {
        $this->risk(RiskStatus::Assessed, 5, 5);
        $controls = static::getContainer()->get(ControlRepository::class);
        // Counted in the same organisation context as the report (the tenant filter hides tenant-less rows).
        $expected = $this->inTenant(static fn (): array => [
            'total' => count($controls->findAll()),
            'implemented' => count($controls->findBy(['implementationStatus' => 'implemented'])),
            'in_progress' => count($controls->findBy(['implementationStatus' => 'in_progress'])),
        ]);

        $summary = $this->inTenant(fn () => static::getContainer()->get(ManagementReportService::class)->getExecutiveSummary());

        self::assertSame($expected['total'], $summary['summary']['total_controls']);
        self::assertSame($expected['implemented'], $summary['control_status']['implemented']);
        self::assertSame($expected['in_progress'], $summary['control_status']['in_progress']);
        self::assertSame($expected['total'] - $expected['implemented'] - $expected['in_progress'], $summary['control_status']['not_started']);
        self::assertSame(1, $summary['summary']['total_risks']);
        self::assertSame(1, $summary['risk_distribution']['critical']);
    }

    #[Test]
    public function executiveSummaryCountsOnlyCompletedAuditsOfThisYear(): void
    {
        $year = (int) (new \DateTimeImmutable())->format('Y');
        $audit = static function (string $planned, string $status): InternalAudit {
            $a = new InternalAudit();
            $a->setPlannedDate(new \DateTimeImmutable($planned));
            $a->setStatus($status);

            return $a;
        };
        $dashboard = $this->createStub(DashboardStatisticsService::class);
        $dashboard->method('auditsFor')->willReturn([
            $audit(($year - 1) . '-06-01', 'completed'),
            $audit(($year - 2) . '-06-01', 'completed'),
            $audit($year . '-03-01', 'completed'),
            $audit($year . '-04-01', 'planned'),
        ]);
        $c = static::getContainer();
        $service = new ManagementReportService(
            $c->get(\App\Repository\AssetRepository::class),
            $c->get(\App\Repository\RiskRepository::class),
            $c->get(ControlRepository::class),
            $c->get(\App\Repository\IncidentRepository::class),
            $c->get(\App\Repository\TrainingRepository::class),
            $c->get(\App\Repository\BusinessContinuityPlanRepository::class),
            $c->get(\App\Repository\BCExerciseRepository::class),
            $c->get(\App\Repository\BusinessProcessRepository::class),
            $c->get(\App\Repository\ComplianceFrameworkRepository::class),
            $c->get(\App\Repository\DataBreachRepository::class),
            $c->get(\App\Repository\RiskTreatmentPlanRepository::class),
            $dashboard,
            $this->createStub(\App\Service\Kpi\KpiCatalog::class),
            $this->createStub(\Symfony\Contracts\Translation\TranslatorInterface::class),
        );

        $summary = $service->getExecutiveSummary();

        self::assertSame(1, $summary['audit_summary']['completed_this_year']);
        self::assertSame(4, $summary['audit_summary']['total_audits']);
    }

    #[Test]
    public function widgetsKeepTheirShape(): void
    {
        $this->risk(RiskStatus::Assessed, 5, 5);
        $this->risk(RiskStatus::Assessed, 2, 2);

        $this->inTenant(function (): void {
            $builder = static::getContainer()->get(ReportBuilderService::class);

            $top = $builder->getWidgetData(ReportBuilderService::WIDGET_TABLE_TOP_RISKS, ['limit' => 1], []);
            self::assertCount(1, $top['rows']);
            self::assertSame(25, $top['rows'][0]['score']);

            $rag = $builder->getWidgetData(ReportBuilderService::WIDGET_STATUS_RAG, [], []);
            self::assertArrayHasKey('status', $rag);
            self::assertSame(1, $rag['factors']['high_risks']);

            $byCategory = $builder->getWidgetData(ReportBuilderService::WIDGET_CHART_RISK_BY_CATEGORY, [], []);
            self::assertSame(2, $byCategory['data'][array_search('ops', $byCategory['labels'], true)]);

            $high = $builder->getWidgetData(ReportBuilderService::WIDGET_KPI_HIGH_RISKS, [], []);
            self::assertSame(1, $high['value']);
        });
    }

    #[Test]
    public function everyReportMethodRunsAgainstTheDatabase(): void
    {
        $asset = new Asset();
        $asset->setName('A');
        $asset->setAssetType('software');
        $asset->setConfidentialityValue(4);
        $asset->setIntegrityValue(2);
        $asset->setAvailabilityValue(1);
        $asset->setTenant($this->tenant);
        $this->em->persist($asset);
        $this->risk(RiskStatus::Assessed, 3, 3);

        $this->inTenant(function (): void {
            $c = static::getContainer();
            $reports = $c->get(ManagementReportService::class);

            self::assertSame(1, $reports->getAssetManagementReport()['total_assets']);
            self::assertSame(['software' => 1], $reports->getAssetManagementReport()['by_type']);
            self::assertSame(
                count($c->get(ControlRepository::class)->findBy(['implementationStatus' => 'implemented'])),
                $reports->getComplianceStatusReport()['controls']['implemented'],
            );
            self::assertArrayHasKey('total_processes', $reports->getBIASummary());
            self::assertArrayHasKey('bc_plans', $reports->getBCMReport());
            self::assertArrayHasKey('total_breaches', $reports->getDataBreachReport());
            self::assertCount(3, $reports->getIncidentTrendData(3));
            self::assertArrayHasKey('treatment_data', $reports->getManagementReviewReport('en'));

            $builder = $c->get(ReportBuilderService::class);
            foreach ((new \ReflectionClass(ReportBuilderService::class))->getReflectionConstants() as $constant) {
                $value = $constant->getValue();
                if (is_string($value) && preg_match('/^(kpi|chart|table|status)_/', $value) === 1) {
                    self::assertIsArray($builder->getWidgetData($value, [], []), $value);
                }
            }
            $critical = $builder->getWidgetData(ReportBuilderService::WIDGET_TABLE_CRITICAL_ASSETS, [], []);
            self::assertSame('A', $critical['rows'][0]['name']);
            $matrix = $builder->getWidgetData(ReportBuilderService::WIDGET_CHART_RISK_MATRIX, [], []);
            self::assertSame(1, $matrix['matrix'][3][3]);
            $levels = $builder->getWidgetData(ReportBuilderService::WIDGET_CHART_ASSET_CRITICALITY, [], []);
            self::assertSame([1, 0, 0, 0], $levels['data']);
        });
    }

    #[Test]
    public function controlCoverageMatrixKeepsTheControlsWithRequirements(): void
    {
        $matrix = $this->inTenant(fn () => static::getContainer()->get(ComplianceAnalyticsService::class)->getControlCoverageMatrix());

        self::assertArrayHasKey('matrix', $matrix);
        self::assertArrayHasKey('controls', $matrix);
        $visible = $this->inTenant(static fn (): int => count(static::getContainer()->get(ControlRepository::class)->findAll()));
        self::assertSame($visible, $matrix['total_controls']);
        self::assertLessThanOrEqual(50, count($matrix['controls']));
    }
}
