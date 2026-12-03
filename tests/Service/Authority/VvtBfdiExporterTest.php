<?php

declare(strict_types=1);

namespace App\Tests\Service\Authority;

use App\Entity\ProcessingActivity;
use App\Entity\Tenant;
use App\Repository\ProcessingActivityRepository;
use App\Service\Authority\VvtBfdiExporter;
use App\Service\PdfExportService;
use App\Service\Privacy\Art30Register;
use Symfony\Contracts\Translation\TranslatorInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
final class VvtBfdiExporterTest extends TestCase
{
    private MockObject $processingActivityRepository;
    private MockObject $pdfExportService;
    private VvtBfdiExporter $exporter;

    protected function setUp(): void
    {
        $this->processingActivityRepository = $this->createMock(ProcessingActivityRepository::class);
        $this->pdfExportService             = $this->createMock(PdfExportService::class);

        // The translator answers with the message id: these tests check structure, not wording
        // (wording and mandatory items: tests/Service/Privacy/Art30CompletenessTest).
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => $id);

        $this->exporter = new VvtBfdiExporter(
            new Art30Register($this->processingActivityRepository, $translator),
            $this->pdfExportService,
        );
    }

    // ─── Fixture helpers ──────────────────────────────────────────────────────

    private function buildTenant(string $name = 'Test AG'): Tenant
    {
        $tenant = new Tenant();
        $tenant->setName($name);
        $tenant->setCode('test-ag');
        $tenant->setDpoContactName('Dr. Datenschutz');
        $tenant->setDpoContactEmail('dpo@test.example.com');

        return $tenant;
    }

    /**
     * Build a minimal ProcessingActivity with required fields populated.
     */
    private function buildActivity(string $activityName = 'Kundenverwaltung'): ProcessingActivity
    {
        $tenant = $this->buildTenant();

        $activity = new ProcessingActivity();
        // Use reflection to bypass private setters where needed, or use setters
        $activity->setName($activityName);
        $activity->setPurposes(['Vertragserfüllung', 'Kundendienst']);
        $activity->setDataSubjectCategories(['customers', 'employees']);
        $activity->setPersonalDataCategories(['identification', 'contact', 'financial']);
        $activity->setLegalBasis('contract');
        $activity->setRetentionPeriod('10 Jahre nach Vertragsende (§257 HGB)');
        $activity->setHasThirdCountryTransfer(false);
        $activity->setTenant($tenant);
        $activity->setStatus('published');

        return $activity;
    }

    // ─── exportXlsx ───────────────────────────────────────────────────────────

    #[Test]
    public function exportXlsxReturnsSpreadsheetWithExpectedSheets(): void
    {
        $tenant    = $this->buildTenant();
        $activity1 = $this->buildActivity('Kundenverwaltung');
        $activity2 = $this->buildActivity('Lieferantenverwaltung');
        $activity3 = $this->buildActivity('Personalabrechnung');

        $this->processingActivityRepository
            ->method('findActiveByTenant')
            ->willReturn([$activity1, $activity2, $activity3]);

        $spreadsheet = $this->exporter->exportXlsx($tenant);

        // Cover, register, recipients, TOM mapping, auditor notes (no processor tab without processor activities)
        self::assertCount(5, $spreadsheet->getAllSheets());

        $sheetTitles = array_map(
            fn ($s) => $s->getTitle(),
            $spreadsheet->getAllSheets(),
        );

        foreach (['cover', 'main', 'recipients', 'toms', 'audit'] as $key) {
            self::assertContains('art30.sheet.' . $key, $sheetTitles);
        }
    }

    #[Test]
    public function exportXlsxMainSheetHasCorrectHeaders(): void
    {
        $tenant = $this->buildTenant();

        $this->processingActivityRepository
            ->method('findActiveByTenant')
            ->willReturn([$this->buildActivity()]);

        $spreadsheet = $this->exporter->exportXlsx($tenant);

        // Find the VVT-Hauptliste sheet
        $mainSheet = $spreadsheet->getSheetByName('art30.sheet.main');
        self::assertNotNull($mainSheet);

        // Verify first header column
        $firstHeader = $mainSheet->getCell('A1')->getValue();
        self::assertSame('art30.col.controller', $firstHeader);
    }

    #[Test]
    public function exportXlsxCoverContainsTenantInfo(): void
    {
        $tenant = $this->buildTenant('My Test AG');

        $this->processingActivityRepository
            ->method('findActiveByTenant')
            ->willReturn([$this->buildActivity()]);

        $spreadsheet = $this->exporter->exportXlsx($tenant);

        $coverSheet = $spreadsheet->getSheetByName('art30.sheet.cover');
        self::assertNotNull($coverSheet);

        // B4 is the controller line of the Art. 30(1)(a) block
        self::assertSame('My Test AG', $coverSheet->getCell('B4')->getValue());
    }

    #[Test]
    public function exportXlsxMainSheetHasOneRowPerActivity(): void
    {
        $tenant = $this->buildTenant();

        $activities = [
            $this->buildActivity('Activity 1'),
            $this->buildActivity('Activity 2'),
            $this->buildActivity('Activity 3'),
        ];

        $this->processingActivityRepository
            ->method('findActiveByTenant')
            ->willReturn($activities);

        $spreadsheet = $this->exporter->exportXlsx($tenant);

        $mainSheet = $spreadsheet->getSheetByName('art30.sheet.main');
        self::assertNotNull($mainSheet);

        // Row 1 = headers, rows 2-4 = data
        self::assertSame(4, $mainSheet->getHighestRow());
    }

    // ─── exportCsv ────────────────────────────────────────────────────────────

    #[Test]
    public function exportCsvReturnsStringWithBom(): void
    {
        $tenant = $this->buildTenant();

        $this->processingActivityRepository
            ->method('findActiveByTenant')
            ->willReturn([$this->buildActivity()]);

        $csv = $this->exporter->exportCsv($tenant);

        // UTF-8 BOM
        self::assertStringStartsWith("\xEF\xBB\xBF", $csv);
    }

    #[Test]
    public function exportCsvContainsBfdiColumnHeaders(): void
    {
        $tenant = $this->buildTenant();

        $this->processingActivityRepository
            ->method('findActiveByTenant')
            ->willReturn([$this->buildActivity()]);

        $csv = $this->exporter->exportCsv($tenant);

        foreach (['controller', 'dpo', 'purposes', 'retention', 'tom', 'legal_basis'] as $key) {
            self::assertStringContainsString('art30.col.' . $key, $csv);
        }
    }

    #[Test]
    public function exportCsvContainsActivityData(): void
    {
        $tenant   = $this->buildTenant('Test Org GmbH');
        $activity = $this->buildActivity('Kundenbestellung');

        $this->processingActivityRepository
            ->method('findActiveByTenant')
            ->willReturn([$activity]);

        $csv = $this->exporter->exportCsv($tenant);

        // Verantwortlicher column contains tenant name
        self::assertStringContainsString('Test Org GmbH', $csv);
        // Purposes data should appear in the CSV
        self::assertStringContainsString('Vertragserfüllung', $csv);
        // Retention period should be in the CSV
        self::assertStringContainsString('10 Jahre', $csv);
    }

    // ─── exportPdf ────────────────────────────────────────────────────────────

    #[Test]
    public function exportPdfDelegatesToPdfExportService(): void
    {
        $tenant = $this->buildTenant();

        $this->processingActivityRepository
            ->method('findActiveByTenant')
            ->willReturn([$this->buildActivity()]);

        $this->pdfExportService
            ->expects(self::once())
            ->method('generatePdf')
            ->with('processing_activity/vvt_bfdi_export.html.twig', self::callback(
                fn ($data) => isset($data['tenant'], $data['header'], $data['rows'], $data['processor_rows'], $data['exportedAt']),
            ))
            ->willReturn('%PDF-1.4 ...');

        $result = $this->exporter->exportPdf($tenant);

        self::assertStringStartsWith('%PDF', $result);
    }
}
