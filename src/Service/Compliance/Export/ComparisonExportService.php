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
 * Comparison compliance exports (CSV, Excel, PDF), moved unchanged from ComplianceExportController (the
 * controller keeps routing, framework lookup and redirects).
 */
final class ComparisonExportService
{
    public function __construct(
        private readonly ComplianceMappingRepository $complianceMappingRepository,
        private readonly ExcelExportService $excelExportService,
        private readonly PdfExportService $pdfExportService,
        private readonly AppDateFormatExtension $dateFormat,
        private readonly \App\Service\Compliance\Pairs\CrossFrameworkPairLoader $pairLoader,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function csv(Request $request, ComplianceFramework $framework1, ComplianceFramework $framework2): Response
    {
        // Build detailed comparison data
        $comparisonDetails = [];

        // S31: one mapping query for the pair instead of two per requirement.
        $pairs = $this->pairLoader->load([$framework1, $framework2], null);
        foreach ($framework1->requirements as $requirement) {
            $counterpart = $pairs->counterpart($requirement, $framework2);
            $isMapped = $counterpart !== null;
            $mappedRequirement = $counterpart['requirement'] ?? null;
            $matchQuality = $counterpart['quality'] ?? null;

            $comparisonDetails[] = [
                'framework1Requirement' => $requirement,
                'mapped' => $isMapped,
                'framework2Requirement' => $mappedRequirement,
                'matchQuality' => $matchQuality,
            ];
        }

        // Close session to prevent blocking other requests during CSV generation
        $request->getSession()->save();

        // Create CSV content
        $csv = [];
        $tc = $this->translator;
        $mappedLabel = $tc->trans('export.label.mapped', [], 'compliance');
        $notMappedLabel = $tc->trans('export.label.not_mapped', [], 'compliance');

        // CSV Header
        $csv[] = [
            $framework1->getName() . ' - ID',
            $framework1->getName() . ' - ' . $tc->trans('export.column.title', [], 'compliance'),
            $framework1->getName() . ' - ' . $tc->trans('export.column.category', [], 'compliance'),
            $tc->trans('export.column.mapping_status', [], 'compliance'),
            $tc->trans('export.column.match_quality_pct', [], 'compliance'),
            $framework2->getName() . ' - ID',
            $framework2->getName() . ' - ' . $tc->trans('export.column.title', [], 'compliance'),
            $framework2->getName() . ' - ' . $tc->trans('export.column.category', [], 'compliance'),
        ];

        // CSV Data
        foreach ($comparisonDetails as $comparisonDetail) {
            $csv[] = [
                $comparisonDetail['framework1Requirement']->getRequirementId(),
                $comparisonDetail['framework1Requirement']->getTitle(),
                $comparisonDetail['framework1Requirement']->getCategory() ?? '-',
                $comparisonDetail['mapped'] ? $mappedLabel : $notMappedLabel,
                $comparisonDetail['matchQuality'] ?? '-',
                $comparisonDetail['framework2Requirement'] instanceof ComplianceRequirement ? $comparisonDetail['framework2Requirement']->getRequirementId() : '-',
                $comparisonDetail['framework2Requirement'] instanceof ComplianceRequirement ? $comparisonDetail['framework2Requirement']->getTitle() : '-',
                $comparisonDetail['framework2Requirement'] instanceof ComplianceRequirement ? ($comparisonDetail['framework2Requirement']->getCategory() ?? '-') : '-',
            ];
        }

        // Generate CSV file
        $filename = sprintf(
            'framework_comparison_%s_vs_%s_%s.csv',
            $framework1->getCode(),
            $framework2->getCode(),
            date('Y-m-d')
        );

        $response = new Response();
        $response->headers->set('Content-Type', 'text/csv; charset=utf-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');

        // Add BOM for Excel UTF-8 support
        $csvContent = "\xEF\xBB\xBF";

        // Create CSV content
        $handle = Stream::open('php://temp', 'r+');
        foreach ($csv as $row) {
            fputcsv($handle, array_map([CsvSanitizer::class, 'sanitize'], $row), ';', escape: '\\'); // Use semicolon as delimiter for Excel compatibility
        }
        rewind($handle);
        $csvContent .= stream_get_contents($handle);
        fclose($handle);

        $response->setContent($csvContent);

        return $response;
    }

    public function excel(Request $request, ComplianceFramework $framework1, ComplianceFramework $framework2): Response
    {
        // Build detailed comparison data
        $comparisonDetails = [];
        $mappedCount = 0;

        // S31: one mapping query for the pair instead of two per requirement.
        $pairs = $this->pairLoader->load([$framework1, $framework2], null);
        foreach ($framework1->requirements as $requirement) {
            $counterpart = $pairs->counterpart($requirement, $framework2);
            $isMapped = $counterpart !== null;
            $mappedRequirement = $counterpart['requirement'] ?? null;
            $matchQuality = $counterpart['quality'] ?? null;
            if ($isMapped) {
                $mappedCount++;
            }

            $comparisonDetails[] = [
                'framework1Requirement' => $requirement,
                'mapped' => $isMapped,
                'framework2Requirement' => $mappedRequirement,
                'matchQuality' => $matchQuality,
            ];
        }

        // Close session to prevent blocking other requests during Excel generation
        $request->getSession()->save();

        // Create spreadsheet
        $spreadsheet = $this->excelExportService->createSpreadsheet('Framework Comparison Report');
        $tce = $this->translator;
        $mappedLabelExcel = $tce->trans('export.label.mapped', [], 'compliance');
        $notMappedLabelExcel = $tce->trans('export.label.not_mapped', [], 'compliance');

        // === TAB 1: Summary ===
        $worksheet = $spreadsheet->getActiveSheet();
        $worksheet->setTitle($tce->trans('export.section.summary', [], 'compliance'));

        $framework1Count = count($framework1->requirements);
        $framework2Count = count($framework2->requirements);
        $overlapPercentage = $framework1Count > 0 ? round(($mappedCount / $framework1Count) * 100, 1) : 0;

        $metrics = [
            'Framework 1' => $framework1->getName() . ' (' . $framework1->getCode() . ')',
            'Framework 2' => $framework2->getName() . ' (' . $framework2->getCode() . ')',
            $tce->trans('export.column.framework1_requirements', [], 'compliance') => $framework1Count,
            $tce->trans('export.column.framework2_requirements', [], 'compliance') => $framework2Count,
            $tce->trans('export.column.mapped_requirements', [], 'compliance') => $mappedCount,
            $tce->trans('export.column.overlap_percentage', [], 'compliance') => $overlapPercentage . '%',
            $tce->trans('export.column.export_date', [], 'compliance') => $this->dateFormat->formatDateTime(new DateTime()),
        ];

        $this->excelExportService->addSummarySection($worksheet, $metrics, 1, $tce->trans('export.section.framework_comparison', [], 'compliance'));
        $this->excelExportService->autoSizeColumns($worksheet);

        // === TAB 2: Detailed Comparison ===
        $detailsSheet = $this->excelExportService->createSheet($spreadsheet, $tce->trans('export.sheet.detailed_comparison', [], 'compliance'));

        $headers = [
            $framework1->getName() . ' ID',
            $framework1->getName() . ' ' . $tce->trans('export.column.title', [], 'compliance'),
            $framework1->getName() . ' ' . $tce->trans('export.column.category', [], 'compliance'),
            $tce->trans('export.column.mapping_status', [], 'compliance'),
            $tce->trans('export.column.match_quality_pct', [], 'compliance'),
            $framework2->getName() . ' ID',
            $framework2->getName() . ' ' . $tce->trans('export.column.title', [], 'compliance'),
            $framework2->getName() . ' ' . $tce->trans('export.column.category', [], 'compliance'),
        ];

        $this->excelExportService->addFormattedHeaderRow($detailsSheet, $headers, 1, true);

        $data = [];
        foreach ($comparisonDetails as $detail) {
            $data[] = [
                $detail['framework1Requirement']->getRequirementId(),
                $detail['framework1Requirement']->getTitle(),
                $detail['framework1Requirement']->getCategory() ?? '-',
                $detail['mapped'] ? $mappedLabelExcel : $notMappedLabelExcel,
                $detail['matchQuality'] ?? '-',
                $detail['framework2Requirement'] instanceof ComplianceRequirement ? $detail['framework2Requirement']->getRequirementId() : '-',
                $detail['framework2Requirement'] instanceof ComplianceRequirement ? $detail['framework2Requirement']->getTitle() : '-',
                $detail['framework2Requirement'] instanceof ComplianceRequirement ? ($detail['framework2Requirement']->getCategory() ?? '-') : '-',
            ];
        }

        // Conditional formatting for mapping status and match quality
        $conditionalFormatting = [
            3 => [ // Mapping Status
                $mappedLabelExcel => $this->excelExportService->getColor('success'),
                $notMappedLabelExcel => ['color' => $this->excelExportService->getColor('warning'), 'bold' => false],
            ],
            4 => [ // Match Quality
                '>=80' => $this->excelExportService->getColor('success'),
                '>=60' => $this->excelExportService->getColor('warning'),
                '<60' => $this->excelExportService->getColor('danger'),
            ],
        ];

        $this->excelExportService->addFormattedDataRows($detailsSheet, $data, 2, $conditionalFormatting);
        $this->excelExportService->autoSizeColumns($detailsSheet);

        // === TAB 3: Framework 1 Unique ===
        $framework1Unique = array_filter($comparisonDetails, fn (array $d): bool => !$d['mapped']);
        if ($framework1Unique !== []) {
            $unique1Sheet = $this->excelExportService->createSheet($spreadsheet, 'Unique ' . substr((string) $framework1->getCode(), 0, 10));

            $uniqueHeaders = ['ID', $tce->trans('export.column.title', [], 'compliance'), $tce->trans('export.column.category', [], 'compliance'), $tce->trans('export.column.description', [], 'compliance')];
            $this->excelExportService->addFormattedHeaderRow($unique1Sheet, $uniqueHeaders, 1, true);

            $uniqueData = [];
            foreach ($framework1Unique as $detail) {
                $req = $detail['framework1Requirement'];
                $uniqueData[] = [
                    $req->getRequirementId(),
                    $req->getTitle(),
                    $req->getCategory() ?? '-',
                    substr($req->getDescription() ?? '-', 0, 200), // Limit description length
                ];
            }

            $this->excelExportService->addFormattedDataRows($unique1Sheet, $uniqueData, 2);
            $this->excelExportService->autoSizeColumns($unique1Sheet);
        }

        // Generate Excel file
        $content = $this->excelExportService->generateExcel($spreadsheet);

        $filename = sprintf(
            'framework_comparison_%s_vs_%s_%s.xlsx',
            $framework1->getCode(),
            $framework2->getCode(),
            date('Y-m-d_His')
        );

        $response = new Response($content);
        $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');
        $response->headers->set('Content-Length', (string) strlen($content));

        return $response;
    }

    public function pdf(Request $request, ComplianceFramework $framework1, ComplianceFramework $framework2): Response
    {
        // Build detailed comparison data
        $comparisonDetails = [];
        $mappedCount = 0;
        $highQualityMappings = 0;

        // S31: one mapping query for the pair instead of two per requirement.
        $pairs = $this->pairLoader->load([$framework1, $framework2], null);
        foreach ($framework1->requirements as $requirement) {
            $counterpart = $pairs->counterpart($requirement, $framework2);
            $isMapped = $counterpart !== null;
            $mappedRequirement = $counterpart['requirement'] ?? null;
            $matchQuality = $counterpart['quality'] ?? null;
            if ($isMapped) {
                $mappedCount++;
                if ($matchQuality >= 80) {
                    $highQualityMappings++;
                }
            }

            $comparisonDetails[] = [
                'framework1Requirement' => $requirement,
                'mapped' => $isMapped,
                'framework2Requirement' => $mappedRequirement,
                'matchQuality' => $matchQuality,
            ];
        }

        // Calculate metrics
        $framework1Count = count($framework1->requirements);
        $framework2Count = count($framework2->requirements);
        $overlapPercentage = $framework1Count > 0 ? round(($mappedCount / $framework1Count) * 100, 1) : 0;
        $unmapped = $framework1Count - $mappedCount;

        // Find unique requirements
        $uniqueFramework1 = array_filter($comparisonDetails, fn (array $d): bool => !$d['mapped']);

        // Calculate bidirectional coverage
        $bidirectionalCoverage = $this->complianceMappingRepository->calculateBidirectionalCoverage($framework1, $framework2);

        // Calculate category-specific coverage (both directions)
        $categoryCoverageF1toF2 = $this->complianceMappingRepository->calculateCategoryCoverage($framework1, $framework2);
        $categoryCoverageF2toF1 = $this->complianceMappingRepository->calculateCategoryCoverage($framework2, $framework1);

        // Calculate mapping quality distribution
        $qualityDistribution = [
            'excellent' => 0,  // 90-100%
            'good' => 0,       // 70-89%
            'medium' => 0,     // 50-69%
            'weak' => 0,       // <50%
        ];
        $qualitySum = 0;
        $qualityCount = 0;

        foreach ($comparisonDetails as $comparisonDetail) {
            if ($comparisonDetail['mapped'] && $comparisonDetail['matchQuality'] !== null) {
                $quality = $comparisonDetail['matchQuality'];
                $qualitySum += $quality;
                $qualityCount++;

                if ($quality >= 90) {
                    $qualityDistribution['excellent']++;
                } elseif ($quality >= 70) {
                    $qualityDistribution['good']++;
                } elseif ($quality >= 50) {
                    $qualityDistribution['medium']++;
                } else {
                    $qualityDistribution['weak']++;
                }
            }
        }

        $avgMappingQuality = $qualityCount > 0 ? round($qualitySum / $qualityCount, 1) : 0;

        // Close session to prevent blocking other requests during PDF generation
        $request->getSession()->save();

        // Generate version from generation date (Format: Year.Month.Day)
        $pdfGenerationDate = new DateTime();
        $version = $pdfGenerationDate->format('Y.m.d');

        // Generate PDF
        $pdfContent = $this->pdfExportService->generatePdf('pdf/framework_comparison_report.html.twig', [
            'framework1' => $framework1,
            'framework2' => $framework2,
            'comparison_details' => $comparisonDetails,
            'framework1_count' => $framework1Count,
            'framework2_count' => $framework2Count,
            'mapped_count' => $mappedCount,
            'overlap_percentage' => $overlapPercentage,
            'high_quality_mappings' => $highQualityMappings,
            'unmapped' => $unmapped,
            'unique_framework1' => $uniqueFramework1,
            // New bidirectional coverage metrics
            'bidirectional_coverage' => $bidirectionalCoverage,
            'coverage_f1_to_f2' => $bidirectionalCoverage['framework1_to_framework2']['coverage_percentage'],
            'coverage_f2_to_f1' => $bidirectionalCoverage['framework2_to_framework1']['coverage_percentage'],
            'bidirectional_overlap' => $bidirectionalCoverage['bidirectional_overlap'],
            'symmetric_coverage' => $bidirectionalCoverage['symmetric_coverage'],
            // Category coverage
            'category_coverage_f1_to_f2' => $categoryCoverageF1toF2,
            'category_coverage_f2_to_f1' => $categoryCoverageF2toF1,
            // Mapping quality distribution
            'quality_distribution' => $qualityDistribution,
            'avg_mapping_quality' => $avgMappingQuality,
            'pdf_generation_date' => $pdfGenerationDate,
            'version' => $version,
        ]);

        $filename = sprintf(
            'framework_comparison_%s_vs_%s_%s.pdf',
            $framework1->getCode(),
            $framework2->getCode(),
            date('Y-m-d_His')
        );

        $response = new Response($pdfContent);
        $response->headers->set('Content-Type', 'application/pdf');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');
        $response->headers->set('Content-Length', (string) strlen($pdfContent));

        return $response;
    }
}
