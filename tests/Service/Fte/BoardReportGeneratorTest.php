<?php

declare(strict_types=1);

namespace App\Tests\Service\Fte;

use App\Entity\Tenant;
use App\Repository\Fte\FteTrackingMetricRepository;
use App\Service\Fte\BoardReportGenerator;
use App\Service\ModuleConfigurationService;
use App\Service\PdfExportService;
use App\Service\RiskQuantSummaryInterface;
use DateInterval;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Twig\Environment;

class BoardReportGeneratorTest extends TestCase
{
    private FteTrackingMetricRepository&Stub $metricRepo;
    private PdfExportService&Stub $pdfExportService;
    private Environment&Stub $twig;
    private RiskQuantSummaryInterface&Stub $riskQuantSummary;
    private ModuleConfigurationService&Stub $moduleConfig;
    private BoardReportGenerator $generator;
    private Tenant $tenant;

    protected function setUp(): void
    {
        $this->metricRepo = $this->createStub(FteTrackingMetricRepository::class);
        $this->pdfExportService = $this->createStub(PdfExportService::class);
        $this->twig = $this->createStub(Environment::class);
        $this->riskQuantSummary = $this->createStub(RiskQuantSummaryInterface::class);
        $this->moduleConfig = $this->createStub(ModuleConfigurationService::class);
        $this->moduleConfig->method('isModuleActive')->willReturn(false);
        $this->riskQuantSummary->method('getRiskQuantSummary')->willReturn(['total_ale_eur' => 0, 'quantified_risk_count' => 0]);
        $this->tenant = $this->createStub(Tenant::class);

        $this->buildGenerator();
    }

    private function buildGenerator(): void
    {
        $this->generator = new BoardReportGenerator(
            $this->metricRepo,
            $this->pdfExportService,
            $this->twig,
            $this->riskQuantSummary,
            $this->moduleConfig,
            $this->englishTranslator(),
            new \App\Twig\AppDateFormatExtension($this->createStub(\App\Repository\SystemSettingsRepository::class)),
        );
    }

    /** The PDF service as a mock (for tests that set expectations); rebuilds the generator. */
    private function pdfExportService(): PdfExportService&MockObject
    {
        if ($this->pdfExportService instanceof MockObject) {
            return $this->pdfExportService;
        }

        $mock = $this->createMock(PdfExportService::class);
        $this->pdfExportService = $mock;
        $this->buildGenerator();

        return $mock;
    }

    /** Twig as a mock (for tests that set expectations); rebuilds the generator. */
    private function twig(): Environment&MockObject
    {
        if ($this->twig instanceof MockObject) {
            return $this->twig;
        }

        $mock = $this->createMock(Environment::class);
        $this->twig = $mock;
        $this->buildGenerator();

        return $mock;
    }

    private function englishTranslator(): \Symfony\Contracts\Translation\TranslatorInterface
    {
        $translator = new \Symfony\Component\Translation\Translator('en');
        $translator->addLoader('yaml', new \Symfony\Component\Translation\Loader\YamlFileLoader());
        $translator->addResource('yaml', \dirname(__DIR__, 3) . '/translations/fte_tracking.en.yaml', 'en', 'fte_tracking');

        return $translator;
    }

    #[Test]
    public function generateMonthlyReturnsStructuredData(): void
    {
        $month = new DateTimeImmutable('2026-05-01');

        $this->metricRepo->method('getSavingsAggregate')->willReturn(300);
        $this->metricRepo->method('getSavingsBySource')->willReturn(['sso_jit' => 180, 'bulk_import' => 120]);
        $this->metricRepo->method('getMonthlyTrend')->willReturn(['2026-04' => 150, '2026-05' => 300]);

        $data = $this->generator->generateMonthly($this->tenant, $month);

        $this->assertArrayHasKey('tenant', $data);
        $this->assertArrayHasKey('month_label', $data);
        $this->assertArrayHasKey('totals', $data);
        $this->assertArrayHasKey('by_source', $data);
        $this->assertArrayHasKey('monthly_trend', $data);
        $this->assertSame(300, $data['totals']['savings_minutes']);
        $this->assertEqualsWithDelta(5.0, $data['totals']['savings_hours'], 0.01);
        $this->assertSame('May 2026', $data['month_label']);
    }

    #[Test]
    public function renderAsCsvProducesRfc4180Format(): void
    {
        $data = [
            'tenant' => $this->tenant,
            'month_label' => 'May 2026',
            'generated_at' => new DateTimeImmutable('2026-05-15 10:00'),
            'totals' => ['savings_minutes' => 300, 'savings_hours' => 5.0],
            'by_source' => ['sso_jit' => 180, 'bulk_import' => 120],
            'monthly_trend' => ['2026-05' => 300],
            'risk_quant_active' => false,
            'risk_quant' => ['total_ale_eur' => 0, 'quantified_risk_count' => 0],
        ];

        $csv = $this->generator->renderAsCsv($data);

        $this->assertStringContainsString('FTE Savings Report', $csv);
        $this->assertStringContainsString('May 2026', $csv);
        $this->assertStringContainsString('300', $csv);
        $this->assertStringContainsString('sso_jit', $csv);
        $this->assertStringContainsString("\r\n", $csv);
    }

    #[Test]
    public function renderAsPdfDelegatesToPdfExportService(): void
    {
        $data = ['tenant' => $this->tenant];

        $this->pdfExportService()
            ->expects($this->once())
            ->method('generatePdf')
            ->with('dashboard/fte_tracking/board_report.html.twig', $data, $this->anything())
            ->willReturn('%PDF-1.4 fake');

        $result = $this->generator->renderAsPdf($data);

        $this->assertSame('%PDF-1.4 fake', $result);
    }

    #[Test]
    public function renderAsHtmlDelegatesToTwig(): void
    {
        $data = ['tenant' => $this->tenant];

        $this->twig()
            ->expects($this->once())
            ->method('render')
            ->with('dashboard/fte_tracking/board_report.html.twig', $data)
            ->willReturn('<html>report</html>');

        $result = $this->generator->renderAsHtml($data);

        $this->assertSame('<html>report</html>', $result);
    }
}
