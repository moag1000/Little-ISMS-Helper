<?php

declare(strict_types=1);

namespace App\Service\Authority;

use App\Entity\ProcessingActivity;
use App\Entity\Tenant;
use App\Service\PdfExportService;
use App\Service\Privacy\Art30Register;
use App\Util\CsvSanitizer;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * VVT-BfDI-Exporter — Art. 30 DSGVO / BfDI-Muster
 *
 * Generates the Record of Processing Activities (Verfahrensverzeichnis) in the
 * format recommended by the German Federal Commissioner for Data Protection and
 * Freedom of Information (BfDI) for regulatory reporting.
 *
 * Formats: XLSX (multi-tab), CSV (BfDI column order), PDF (via Twig/DomPDF).
 * What a cell says comes from {@see Art30Register} (the same source as the VVT PDF);
 * wording is always German (the BfDI template is the form for the German authority).
 *
 * Only published activities are part of the register (drafts, activities in review
 * and archived ones are not). Activities carried out for another controller form the
 * processor register of Art. 30(2) — own tab / own section, not mixed into Art. 30(1).
 *
 * @see https://www.bfdi.bund.de/DE/Datenschutz/Ueberblick/MeineRechte/Artikel/DatenschutzbeauftragterAufgaben.html
 */
final class VvtBfdiExporter
{
    /** Header fill colour (BfDI uses blue tones in the official template). */
    private const HEADER_BG = 'E8F0FE';

    /** The BfDI format goes to the German supervisory authority: always German (I18N-7). */
    private const LOCALE = 'de';

    private readonly Art30Register $register;

    public function __construct(
        Art30Register $register,
        private readonly PdfExportService $pdfExportService,
    ) {
        $this->register = $register->inLocale(self::LOCALE);
    }

    // ─── XLSX Export ─────────────────────────────────────────────────────────

    /**
     * Generate a BfDI-conformant XLSX workbook with multiple tabs: cover (controller block),
     * main list (Art. 30(1)), recipients, TOM mapping, processor register (Art. 30(2), only
     * when there are such activities), auditor notes.
     */
    public function exportXlsx(Tenant $tenant): Spreadsheet
    {
        $t = $this->register->t(...);
        $activities = $this->register->controllerActivities($tenant);
        $processorActivities = $this->register->processorActivities($tenant);
        $header = $this->register->header($tenant);

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setTitle($t('art30.title'))
            ->setSubject($t('art30.subtitle'))
            ->setCreator($header['controller'] ?? 'ISMS-Helper')
            ->setCompany($header['controller'] ?? 'ISMS-Helper')
            ->setDescription($t('art30.title'));

        // ─── Tab 1: Cover — the controller block of Art. 30(1)(a) ─────────────
        $cover = $spreadsheet->getActiveSheet();
        $cover->setTitle($t('art30.sheet.cover'));
        $cover->setCellValue('A1', $t('art30.title'));
        $cover->setCellValue('A2', $t('art30.subtitle'));
        $row = 4;
        foreach ($header as $key => $value) {
            $cover->setCellValue('A' . $row, $t('art30.header.' . $key) . ':');
            $cover->setCellValue('B' . $row, CsvSanitizer::sanitize($value ?? '—'));
            ++$row;
        }
        $cover->setCellValue('A' . $row, $t('art30.exported_at') . ':');
        $cover->setCellValue('B' . $row, (new \DateTimeImmutable())->format('d.m.Y H:i'));
        $cover->setCellValue('A' . ($row + 1), $t('art30.count') . ':');
        $cover->setCellValue('B' . ($row + 1), count($activities));
        if ($processorActivities !== []) {
            $cover->setCellValue('A' . ($row + 2), $t('art30.processor.count') . ':');
            $cover->setCellValue('B' . ($row + 2), count($processorActivities));
        }
        $cover->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $cover->getStyle('A2')->getFont()->setSize(11)->setItalic(true);
        $cover->getStyle('A4:A' . ($row + 2))->getFont()->setBold(true);
        $cover->getColumnDimension('A')->setWidth(42);
        $cover->getColumnDimension('B')->setWidth(60);

        // ─── Tab 2: main list ────────────────────────────────────────────────
        $main = $spreadsheet->createSheet();
        $main->setTitle($t('art30.sheet.main'));
        $this->writeTable(
            $main,
            $this->register->bfdiColumns(),
            array_map(fn (ProcessingActivity $a): array => $this->register->bfdiRow($a, $tenant), $activities),
        );

        // ─── Tab 3: recipients ───────────────────────────────────────────────
        $recipients = $spreadsheet->createSheet();
        $recipients->setTitle($t('art30.sheet.recipients'));
        $rows = [];
        foreach ($activities as $activity) {
            if (empty($activity->getRecipientDetails())) {
                continue;
            }
            $rows[] = [
                $activity->getName(),
                $activity->getRecipientDetails(),
                implode(', ', $activity->getRecipientCategories() ?? []),
                $this->register->thirdCountry($activity),
            ];
        }
        $this->writeTable($recipients, [
            $t('art30.col.activity'), $t('art30.col.recipient'), $t('art30.col.category'), $t('art30.col.third_country'),
        ], $rows);

        // ─── Tab 4: TOM mapping ──────────────────────────────────────────────
        $toms = $spreadsheet->createSheet();
        $toms->setTitle($t('art30.sheet.toms'));
        $rows = [];
        foreach ($activities as $activity) {
            $text = (string) $activity->getTechnicalOrganizationalMeasures();
            $controls = $this->register->controls($activity);
            if ($controls === [] && $text !== '') {
                $rows[] = [$activity->getName(), '—', '—', $text];
            }
            foreach ($controls as $control) {
                $rows[] = [$activity->getName(), $control['id'], $control['name'], $text !== '' ? $text : '—'];
            }
        }
        $this->writeTable($toms, [
            $t('art30.col.activity'), $t('art30.col.control_id'), $t('art30.col.control_name'), $t('art30.col.tom_text'),
        ], $rows);

        // ─── Tab 5: processor register, Art. 30(2) ───────────────────────────
        if ($processorActivities !== []) {
            $processors = $spreadsheet->createSheet();
            $processors->setTitle($t('art30.sheet.processors'));
            $this->writeTable(
                $processors,
                array_values($this->register->processorColumns()),
                array_map(
                    fn (ProcessingActivity $a): array => array_values($this->register->processorRow($a, $tenant)),
                    $processorActivities,
                ),
            );
        }

        // ─── Last tab: auditor notes ─────────────────────────────────────────
        $audit = $spreadsheet->createSheet();
        $audit->setTitle($t('art30.sheet.audit'));
        foreach (['reviewed_by', 'reviewed_on', 'result', 'remarks'] as $i => $key) {
            $audit->setCellValue('A' . ($i + 1), $t('art30.audit.' . $key));
        }
        $audit->getStyle('A1:A4')->getFont()->setBold(true);
        $audit->getColumnDimension('A')->setWidth(30);
        $audit->getColumnDimension('B')->setWidth(60);

        $spreadsheet->setActiveSheetIndex(1);

        return $spreadsheet;
    }

    // ─── CSV Export ───────────────────────────────────────────────────────────

    /**
     * Generate a BfDI-conformant CSV in UTF-8 with BOM (Art. 30(1) rows; the processor
     * register has its own table in the XLSX and PDF).
     */
    public function exportCsv(Tenant $tenant): string
    {
        $handle = fopen('php://temp', 'wb+');

        if ($handle === false) {
            throw new \App\Exception\Io\IoException('Could not open temp stream for CSV export.');
        }

        // UTF-8 BOM for Excel compatibility
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, array_map(CsvSanitizer::sanitize(...), $this->register->bfdiColumns()), ';', '"', '\\');

        foreach ($this->register->controllerActivities($tenant) as $activity) {
            fputcsv(
                $handle,
                array_map(CsvSanitizer::sanitize(...), $this->register->bfdiRow($activity, $tenant)),
                ';',
                '"',
                '\\',
            );
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv !== false ? $csv : '';
    }

    // ─── PDF Export ───────────────────────────────────────────────────────────

    /** Generate the PDF through the one PdfExportService; returns the raw bytes. */
    public function exportPdf(Tenant $tenant): string
    {
        return $this->pdfExportService->generatePdf('processing_activity/vvt_bfdi_export.html.twig', $this->pdfContext($tenant));
    }

    /**
     * What the PDF template renders; public so the completeness test can render the template itself.
     *
     * @return array<string, mixed>
     */
    public function pdfContext(Tenant $tenant): array
    {
        $activities = $this->register->controllerActivities($tenant);

        return [
            'tenant' => $tenant,
            'header' => $this->register->header($tenant),
            'columns' => $this->register->bfdiColumns(),
            'rows' => array_map(fn (ProcessingActivity $a): array => [
                'name' => $a->getName(),
                'cells' => $this->register->bfdiRow($a, $tenant),
            ], $activities),
            'processor_columns' => $this->register->processorColumns(),
            'processor_rows' => array_map(
                fn (ProcessingActivity $a): array => $this->register->processorRow($a, $tenant),
                $this->register->processorActivities($tenant),
            ),
            'count' => count($activities),
            'exportedAt' => new \DateTimeImmutable(),
        ];
    }

    // ─── Private helpers ──────────────────────────────────────────────────────

    /**
     * Header row plus rows; every value goes through CsvSanitizer (formula injection).
     *
     * @param list<string> $columns
     * @param list<list<mixed>> $rows
     */
    private function writeTable(Worksheet $sheet, array $columns, array $rows): void
    {
        $letters = array_map(
            static fn (int $i): string => Coordinate::stringFromColumnIndex($i + 1),
            array_keys($columns),
        );

        foreach ($columns as $i => $title) {
            $sheet->setCellValue($letters[$i] . '1', CsvSanitizer::sanitize($title));
        }
        $style = $sheet->getStyle('A1:' . end($letters) . '1');
        $style->getFont()->setBold(true);
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::HEADER_BG);
        $style->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

        foreach ($rows as $r => $values) {
            foreach ($values as $i => $value) {
                $cell = $letters[$i] . ($r + 2);
                $sheet->setCellValue($cell, CsvSanitizer::sanitize((string) $value));
                $sheet->getStyle($cell)->getAlignment()->setWrapText(true);
            }
        }

        foreach ($letters as $letter) {
            $sheet->getColumnDimension($letter)->setAutoSize(true);
        }
    }
}
