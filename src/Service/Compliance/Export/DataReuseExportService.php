<?php

declare(strict_types=1);

namespace App\Service\Compliance\Export;

use App\Attribute\RequiresModule;
use App\Controller\Trait\LocalizedFlashTrait;
use App\Entity\ComplianceFramework;
use App\Entity\ComplianceRequirement;
use App\Entity\Tenant;
use App\Repository\ComplianceFrameworkRepository;
use App\Repository\ComplianceMappingRepository;
use App\Repository\ComplianceRequirementFulfillmentRepository;
use App\Repository\ComplianceRequirementRepository;
use App\Service\ComplianceAssessmentService;
use App\Service\ComplianceMappingService;
use App\Service\ComplianceRequirementFulfillmentService;
use App\Service\ExcelExportService;
use App\Service\PdfExportService;
use App\Service\TenantContext;
use App\Twig\AppDateFormatExtension;
use App\Util\CsvSanitizer;
use DateTime;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use App\Util\Stream;

/**
 * DataReuse compliance exports (CSV, Excel, PDF), moved unchanged from ComplianceExportController (the
 * controller keeps routing, framework lookup and redirects).
 */
final class DataReuseExportService
{
    public function __construct(
        private readonly ComplianceRequirementRepository $complianceRequirementRepository,
        private readonly ComplianceMappingService $complianceMappingService,
        private readonly ExcelExportService $excelExportService,
        private readonly PdfExportService $pdfExportService,
        private readonly AppDateFormatExtension $dateFormat,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function csv(Request $request, ComplianceFramework $framework): Response
    {
        $requirements = $this->complianceRequirementRepository->findApplicableByFramework($framework);
        $dataReuseAnalysis = [];
        $totalTimeSavings = 0;

        foreach ($requirements as $requirement) {
            $analysis = $this->complianceMappingService->getDataReuseAnalysis($requirement);
            $reuseValue = $this->complianceMappingService->calculateDataReuseValue($requirement);

            $dataReuseAnalysis[] = [
                'requirement' => $requirement,
                'analysis' => $analysis,
                'value' => $reuseValue,
            ];

            $totalTimeSavings += $reuseValue['estimated_hours_saved'];
        }

        // Close session to prevent blocking other requests during CSV generation
        $request->getSession()->save();

        $csv = [];
        $tr = $this->translator;

        // CSV Header - Title
        $csv[] = ['Data Reuse Insights - ' . $framework->getName()];
        $csv[] = [];

        // Summary section
        $csv[] = [$tr->trans('export.section.summary', [], 'compliance')];
        $csv[] = [$tr->trans('export.column.framework', [], 'compliance'), $framework->getName() . ' (' . $framework->getCode() . ')'];
        $csv[] = [$tr->trans('export.column.total_time_savings_hours', [], 'compliance'), $totalTimeSavings];
        $csv[] = [$tr->trans('export.column.total_time_savings_days', [], 'compliance'), round($totalTimeSavings / 8, 1)];
        $csv[] = [$tr->trans('export.column.analyzed_requirements', [], 'compliance'), count($dataReuseAnalysis)];
        $csv[] = [];

        // CSV Header - Requirements
        $csv[] = [
            $tr->trans('export.column.requirement_id', [], 'compliance'),
            $tr->trans('export.column.title', [], 'compliance'),
            $tr->trans('export.column.category', [], 'compliance'),
            $tr->trans('export.column.reusable_data', [], 'compliance'),
            $tr->trans('export.column.data_source', [], 'compliance'),
            $tr->trans('export.column.estimated_time_savings_h', [], 'compliance'),
            $tr->trans('export.column.reuse_percentage', [], 'compliance'),
            $tr->trans('export.column.confidence', [], 'compliance'),
        ];

        // CSV Data - Requirements
        foreach ($dataReuseAnalysis as $dataReuseAnalysi) {
            $requirement = $dataReuseAnalysi['requirement'];
            $value = $dataReuseAnalysi['value'];
            $analysis = $dataReuseAnalysi['analysis'];

            $reusableDataSources = [];
            if (!empty($analysis['reusable_data'])) {
                foreach ($analysis['reusable_data'] as $data) {
                    $reusableDataSources[] = $data['source'] ?? 'Unknown';
                }
            }

            $csv[] = [
                $requirement->getRequirementId(),
                $requirement->getTitle(),
                $requirement->getCategory() ?? '-',
                empty($analysis['reusable_data']) ? 0 : count($analysis['reusable_data']),
                $reusableDataSources === [] ? '-' : implode(', ', $reusableDataSources),
                $value['estimated_hours_saved'] ?? 0,
                $value['reuse_percentage'] ?? 0,
                $value['confidence'] ?? 'low',
            ];
        }

        // Generate CSV file
        $filename = sprintf(
            'data_reuse_insights_%s_%s.csv',
            $framework->getCode(),
            date('Y-m-d_His')
        );

        $response = new Response();
        $response->headers->set('Content-Type', 'text/csv; charset=utf-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');

        // Add BOM for Excel UTF-8 support
        $csvContent = "\xEF\xBB\xBF";

        // Create CSV content
        $handle = Stream::open('php://temp', 'r+');
        foreach ($csv as $row) {
            fputcsv($handle, array_map([CsvSanitizer::class, 'sanitize'], $row), ';', escape: '\\');
        }
        rewind($handle);
        $csvContent .= stream_get_contents($handle);
        fclose($handle);

        $response->setContent($csvContent);

        return $response;
    }

    public function excel(Request $request, ComplianceFramework $framework): Response
    {
        $requirements = $this->complianceRequirementRepository->findApplicableByFramework($framework);
        $dataReuseAnalysis = [];
        $totalTimeSavings = 0;

        foreach ($requirements as $requirement) {
            $analysis = $this->complianceMappingService->getDataReuseAnalysis($requirement);
            $reuseValue = $this->complianceMappingService->calculateDataReuseValue($requirement);

            $dataReuseAnalysis[] = [
                'requirement' => $requirement,
                'analysis' => $analysis,
                'value' => $reuseValue,
            ];

            $totalTimeSavings += $reuseValue['estimated_hours_saved'];
        }

        // Close session to prevent blocking other requests during Excel generation
        $request->getSession()->save();

        // Create spreadsheet
        $spreadsheet = $this->excelExportService->createSpreadsheet('Data Reuse Insights Report');
        $te = $this->translator;

        // Tab 1: Summary
        $worksheet = $spreadsheet->getActiveSheet();
        $worksheet->setTitle($te->trans('export.section.summary', [], 'compliance'));

        $metrics = [
            $te->trans('export.column.framework', [], 'compliance') => $framework->getName() . ' (' . $framework->getCode() . ')',
            $te->trans('export.column.analyzed_requirements', [], 'compliance') => count($dataReuseAnalysis),
            $te->trans('export.column.time_savings_hours', [], 'compliance') => round($totalTimeSavings, 1),
            $te->trans('export.column.time_savings_days', [], 'compliance') => round($totalTimeSavings / 8, 1),
            $te->trans('export.column.export_date', [], 'compliance') => $this->dateFormat->formatDateTime(new DateTime()),
        ];

        $this->excelExportService->addSummarySection($worksheet, $metrics, 1, 'Data Reuse Insights');
        $this->excelExportService->autoSizeColumns($worksheet);

        // Tab 2: Details
        $detailsSheet = $this->excelExportService->createSheet($spreadsheet, $te->trans('export.sheet.reuse_details', [], 'compliance'));

        $headers = ['ID', $te->trans('export.column.title', [], 'compliance'), $te->trans('export.column.category', [], 'compliance'), $te->trans('export.column.reusable_data', [], 'compliance'), $te->trans('export.column.sources', [], 'compliance'), $te->trans('export.column.time_savings_h', [], 'compliance'), $te->trans('export.column.reuse_pct', [], 'compliance'), $te->trans('export.column.confidence', [], 'compliance')];
        $this->excelExportService->addFormattedHeaderRow($detailsSheet, $headers, 1, true);

        $data = [];
        foreach ($dataReuseAnalysis as $dataReuseAnalysi) {
            $requirement = $dataReuseAnalysi['requirement'];
            $value = $dataReuseAnalysi['value'];
            $analysis = $dataReuseAnalysi['analysis'];

            $reusableDataSources = [];
            if (!empty($analysis['reusable_data'])) {
                foreach ($analysis['reusable_data'] as $reuseItem) {
                    $reusableDataSources[] = $reuseItem['source'] ?? 'Unknown';
                }
            }

            $data[] = [
                $requirement->getRequirementId(),
                $requirement->getTitle(),
                $requirement->getCategory() ?? '-',
                empty($analysis['reusable_data']) ? 0 : count($analysis['reusable_data']),
                $reusableDataSources === [] ? '-' : implode(', ', array_slice($reusableDataSources, 0, 3)),
                round($value['estimated_hours_saved'] ?? 0, 1),
                round($value['reuse_percentage'] ?? 0, 1),
                $value['confidence'] ?? 'low',
            ];
        }

        // Conditional formatting
        $conditionalFormatting = [
            6 => [ // Reuse %
                '>=80' => $this->excelExportService->getColor('success'),
                '>=50' => $this->excelExportService->getColor('warning'),
                '<50' => ['color' => $this->excelExportService->getColor('danger'), 'bold' => false],
            ],
        ];

        $this->excelExportService->addFormattedDataRows($detailsSheet, $data, 2, $conditionalFormatting);
        $this->excelExportService->autoSizeColumns($detailsSheet);

        $content = $this->excelExportService->generateExcel($spreadsheet);

        $filename = sprintf('data_reuse_insights_%s_%s.xlsx', $framework->getCode(), date('Y-m-d_His'));

        $response = new Response($content);
        $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');

        return $response;
    }

    public function pdf(Request $request, ComplianceFramework $framework): Response
    {
        $requirements = $this->complianceRequirementRepository->findApplicableByFramework($framework);
        $dataReuseAnalysis = [];
        $totalTimeSavings = 0;
        $totalReusePercentage = 0;

        foreach ($requirements as $requirement) {
            $analysis = $this->complianceMappingService->getDataReuseAnalysis($requirement);
            $reuseValue = $this->complianceMappingService->calculateDataReuseValue($requirement);

            $dataReuseAnalysis[] = [
                'requirement' => $requirement,
                'analysis' => $analysis,
                'value' => $reuseValue,
            ];

            $totalTimeSavings += $reuseValue['estimated_hours_saved'];
            $totalReusePercentage += $reuseValue['reuse_percentage'] ?? 0;
        }

        $avgReusePercentage = count($dataReuseAnalysis) > 0 ? $totalReusePercentage / count($dataReuseAnalysis) : 0;

        // Close session to prevent blocking other requests during PDF generation
        $request->getSession()->save();

        // Generate version from generation date (Format: Year.Month.Day)
        $pdfGenerationDate = new DateTime();
        $version = $pdfGenerationDate->format('Y.m.d');

        // Generate PDF
        $pdfContent = $this->pdfExportService->generatePdf('pdf/data_reuse_insights_report.html.twig', [
            'framework' => $framework,
            'data_reuse_analysis' => $dataReuseAnalysis,
            'total_requirements' => count($requirements),
            'total_time_savings' => $totalTimeSavings,
            'total_days_savings' => round($totalTimeSavings / 8, 1),
            'avg_reuse_percentage' => $avgReusePercentage,
            'pdf_generation_date' => $pdfGenerationDate,
            'version' => $version,
        ]);

        $filename = sprintf('data_reuse_insights_%s_%s.pdf', $framework->getCode(), date('Y-m-d_His'));

        $response = new Response($pdfContent);
        $response->headers->set('Content-Type', 'application/pdf');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');
        $response->headers->set('Content-Length', (string) strlen($pdfContent));

        return $response;
    }
}
