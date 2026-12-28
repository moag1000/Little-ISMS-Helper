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
 * Gaps compliance exports (CSV, Excel, PDF), moved unchanged from ComplianceExportController (the
 * controller keeps routing, framework lookup and redirects).
 */
final class GapsExportService
{
    public function __construct(
        private readonly ComplianceRequirementRepository $complianceRequirementRepository,
        private readonly ComplianceMappingRepository $complianceMappingRepository,
        private readonly ComplianceAssessmentService $complianceAssessmentService,
        private readonly ExcelExportService $excelExportService,
        private readonly PdfExportService $pdfExportService,
        private readonly ComplianceRequirementFulfillmentService $complianceRequirementFulfillmentService,
        private readonly TenantContext $tenantContext,
        private readonly ComplianceRequirementFulfillmentRepository $complianceRequirementFulfillmentRepository,
        private readonly AppDateFormatExtension $dateFormat,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function csv(Request $request, ComplianceFramework $framework): Response
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        $gaps = $this->complianceRequirementRepository->findGapsByFramework($framework, tenant: $tenant);
        $requirements = $this->complianceRequirementRepository->findTopLevelByFramework($framework);
        $metRequirements = count($requirements) - count($gaps);
        $gapPercentages = $tenant ? $this->complianceRequirementFulfillmentRepository->percentagesFor($tenant, $gaps) : [];

        // Analyze each gap
        $gapAnalysis = [];
        foreach ($gaps as $gap) {
            $analysis = $this->complianceAssessmentService->assessRequirement($gap);
            $gapAnalysis[] = [
                'requirement' => $gap,
                'analysis' => $analysis,
            ];
        }

        // Close session to prevent blocking other requests during CSV generation
        $request->getSession()->save();

        // Create CSV content
        $csv = [];
        $tg = $this->translator;

        // Priority and status maps for data rows
        $priorityMap = [
            'critical' => $tg->trans('export.label.critical', [], 'compliance'),
            'high'     => $tg->trans('export.label.high', [], 'compliance'),
            'medium'   => $tg->trans('export.label.medium', [], 'compliance'),
            'low'      => $tg->trans('export.label.low', [], 'compliance'),
        ];
        $statusMap = [
            'not_applicable'       => $tg->trans('export.status.not_applicable', [], 'compliance'),
            'not_implemented'      => $tg->trans('export.status.not_implemented', [], 'compliance'),
            'partially_implemented' => $tg->trans('export.status.partially_implemented', [], 'compliance'),
            'implemented'          => $tg->trans('export.status.implemented', [], 'compliance'),
            'not_assessed'         => $tg->trans('export.status.not_assessed', [], 'compliance'),
        ];

        // CSV Header - Title
        $csv[] = ['Gap Analysis - ' . $framework->getName()];
        $csv[] = [];

        // Summary section
        $csv[] = [$tg->trans('export.section.summary', [], 'compliance')];
        $csv[] = [$tg->trans('export.column.framework', [], 'compliance'), $framework->getName() . ' (' . $framework->getCode() . ')'];
        $csv[] = [$tg->trans('export.column.total_requirements', [], 'compliance'), count($requirements)];
        $csv[] = [$tg->trans('export.column.met_requirements', [], 'compliance'), $metRequirements];
        $csv[] = [$tg->trans('export.column.identified_gaps', [], 'compliance'), count($gaps)];
        $complianceScore = count($requirements) > 0 ? round(($metRequirements / count($requirements)) * 100, 2) : 0;
        $csv[] = [$tg->trans('export.column.compliance_score_pct', [], 'compliance'), $complianceScore];
        $csv[] = [];

        // Gap severity breakdown
        $criticalCount = 0;
        $highCount = 0;
        $mediumCount = 0;
        $lowCount = 0;

        foreach ($gapAnalysis as $item) {
            $priority = $item['requirement']->getPriority() ?? 'low';
            match ($priority) {
                'critical' => $criticalCount++,
                'high' => $highCount++,
                'medium' => $mediumCount++,
                default => $lowCount++,
            };
        }

        $csv[] = [$tg->trans('export.section.gaps_by_severity', [], 'compliance')];
        $csv[] = [$tg->trans('export.label.critical', [], 'compliance'), $criticalCount];
        $csv[] = [$tg->trans('export.label.high', [], 'compliance'), $highCount];
        $csv[] = [$tg->trans('export.label.medium', [], 'compliance'), $mediumCount];
        $csv[] = [$tg->trans('export.label.low', [], 'compliance'), $lowCount];
        $csv[] = [];

        // CSV Header - Gaps
        $csv[] = [
            $tg->trans('export.column.requirement_id', [], 'compliance'),
            $tg->trans('export.column.title', [], 'compliance'),
            $tg->trans('export.column.category', [], 'compliance'),
            $tg->trans('export.column.description', [], 'compliance'),
            $tg->trans('export.column.priority_severity', [], 'compliance'),
            $tg->trans('export.column.status', [], 'compliance'),
            $tg->trans('export.column.fulfillment_pct', [], 'compliance'),
            $tg->trans('export.column.gap_reason', [], 'compliance'),
        ];

        // CSV Data - Gaps
        foreach ($gapAnalysis as $gapAnalysi) {
            $requirement = $gapAnalysi['requirement'];
            $analysis = $gapAnalysi['analysis'];

            $csv[] = [
                $requirement->getRequirementId(),
                $requirement->getTitle(),
                $requirement->getCategory() ?? '-',
                $requirement->getDescription() ?? '-',
                $priorityMap[$requirement->getPriority() ?? 'low'] ?? $tg->trans('export.label.low', [], 'compliance'),
                $statusMap[ComplianceRequirementFulfillmentRepository::exportStatusFor($gapPercentages[$requirement->getId()] ?? 0)] ?? $tg->trans('export.status.not_assessed', [], 'compliance'),
                $gapPercentages[$requirement->getId()] ?? 0,
                $analysis['gap_reason'] ?? $tg->trans('export.label.not_met', [], 'compliance'),
            ];
        }

        // Generate CSV file
        $filename = sprintf(
            'gap_analysis_%s_%s.csv',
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
        $tenant = $this->tenantContext->getCurrentTenant();
        $gaps = $this->complianceRequirementRepository->findGapsByFramework($framework, tenant: $tenant);
        $requirements = $this->complianceRequirementRepository->findTopLevelByFramework($framework);
        $metRequirements = count($requirements) - count($gaps);
        $gapPercentages = $tenant ? $this->complianceRequirementFulfillmentRepository->percentagesFor($tenant, $gaps) : [];

        // Analyze gaps
        $gapAnalysis = [];
        $severityCounts = ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0];

        foreach ($gaps as $gap) {
            $analysis = $this->complianceAssessmentService->assessRequirement($gap);
            $priority = $gap->getPriority() ?? 'low';
            $severityCounts[$priority] = ($severityCounts[$priority] ?? 0) + 1;

            $gapAnalysis[] = [
                'requirement' => $gap,
                'analysis' => $analysis,
            ];
        }

        // Close session to prevent blocking other requests during Excel generation
        $request->getSession()->save();

        // Create spreadsheet
        $spreadsheet = $this->excelExportService->createSpreadsheet('Gap Analysis Report');
        $tge = $this->translator;

        // Priority and status maps (outside loop for performance)
        $priorityMapExcel = [
            'critical' => $tge->trans('export.label.critical', [], 'compliance'),
            'high'     => $tge->trans('export.label.high', [], 'compliance'),
            'medium'   => $tge->trans('export.label.medium', [], 'compliance'),
            'low'      => $tge->trans('export.label.low', [], 'compliance'),
        ];
        $statusMapExcel = [
            'not_applicable'        => $tge->trans('export.status.not_applicable', [], 'compliance'),
            'not_implemented'       => $tge->trans('export.status.not_implemented', [], 'compliance'),
            'partially_implemented' => $tge->trans('export.status.partially_implemented_short', [], 'compliance'),
            'implemented'           => $tge->trans('export.status.implemented', [], 'compliance'),
            'not_assessed'          => $tge->trans('export.status.not_assessed', [], 'compliance'),
        ];

        // Tab 1: Summary
        $worksheet = $spreadsheet->getActiveSheet();
        $worksheet->setTitle($tge->trans('export.section.summary', [], 'compliance'));

        $complianceScore = count($requirements) > 0 ? round(($metRequirements / count($requirements)) * 100, 1) : 0;

        $metrics = [
            $tge->trans('export.column.framework', [], 'compliance') => $framework->getName() . ' (' . $framework->getCode() . ')',
            $tge->trans('export.column.total_requirements', [], 'compliance') => count($requirements),
            $tge->trans('export.column.met_requirements', [], 'compliance') => $metRequirements,
            $tge->trans('export.column.identified_gaps', [], 'compliance') => count($gaps),
            $tge->trans('export.column.compliance_score', [], 'compliance') => $complianceScore . '%',
            $tge->trans('export.column.export_date', [], 'compliance') => $this->dateFormat->formatDateTime(new DateTime()),
        ];

        $nextRow = $this->excelExportService->addSummarySection($worksheet, $metrics, 1, 'Gap Analysis');

        // Severity breakdown
        $severityMetrics = [
            $tge->trans('export.label.critical_gaps', [], 'compliance') => $severityCounts['critical'],
            $tge->trans('export.label.high_gaps', [], 'compliance') => $severityCounts['high'],
            $tge->trans('export.label.medium_gaps', [], 'compliance') => $severityCounts['medium'],
            $tge->trans('export.label.low_gaps', [], 'compliance') => $severityCounts['low'],
        ];
        $this->excelExportService->addSummarySection($worksheet, $severityMetrics, $nextRow, 'Severity Breakdown');
        $this->excelExportService->autoSizeColumns($worksheet);

        // Tab 2: Gap Details
        $detailsSheet = $this->excelExportService->createSheet($spreadsheet, $tge->trans('export.sheet.gap_details', [], 'compliance'));

        $headers = ['ID', $tge->trans('export.column.title', [], 'compliance'), $tge->trans('export.column.category', [], 'compliance'), $tge->trans('export.column.priority_severity', [], 'compliance'), $tge->trans('export.column.status', [], 'compliance'), $tge->trans('export.column.fulfillment_pct', [], 'compliance'), $tge->trans('export.column.gap_reason', [], 'compliance')];
        $this->excelExportService->addFormattedHeaderRow($detailsSheet, $headers, 1, true);

        $data = [];
        foreach ($gapAnalysis as $gapAnalysi) {
            $requirement = $gapAnalysi['requirement'];
            $analysis = $gapAnalysi['analysis'];

            $data[] = [
                $requirement->getRequirementId(),
                $requirement->getTitle(),
                $requirement->getCategory() ?? '-',
                $priorityMapExcel[$requirement->getPriority() ?? 'low'] ?? $tge->trans('export.label.low', [], 'compliance'),
                $statusMapExcel[ComplianceRequirementFulfillmentRepository::exportStatusFor($gapPercentages[$requirement->getId()] ?? 0)] ?? '-',
                $gapPercentages[$requirement->getId()] ?? 0,
                substr($analysis['gap_reason'] ?? $tge->trans('export.label.not_met', [], 'compliance'), 0, 100),
            ];
        }

        // Conditional formatting
        $conditionalFormatting = [
            3 => [ // Priority
                $tge->trans('export.label.critical', [], 'compliance') => $this->excelExportService->getColor('critical'),
                $tge->trans('export.label.high', [], 'compliance') => $this->excelExportService->getColor('high'),
                $tge->trans('export.label.medium', [], 'compliance') => $this->excelExportService->getColor('medium'),
                $tge->trans('export.label.low', [], 'compliance') => $this->excelExportService->getColor('low'),
            ],
            5 => [ // Fulfillment %
                '>=80' => $this->excelExportService->getColor('success'),
                '>=50' => $this->excelExportService->getColor('warning'),
                '<50' => $this->excelExportService->getColor('danger'),
            ],
        ];

        $this->excelExportService->addFormattedDataRows($detailsSheet, $data, 2, $conditionalFormatting);
        $this->excelExportService->autoSizeColumns($detailsSheet);

        // Generate
        $content = $this->excelExportService->generateExcel($spreadsheet);

        $filename = sprintf('gap_analysis_%s_%s.xlsx', $framework->getCode(), date('Y-m-d_His'));

        $response = new Response($content);
        $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');

        return $response;
    }

    public function pdf(Request $request, ComplianceFramework $framework): Response
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        $gaps = $this->complianceRequirementRepository->findGapsByFramework($framework, tenant: $tenant);
        $requirements = $this->complianceRequirementRepository->findTopLevelByFramework($framework);
        $metRequirements = count($requirements) - count($gaps);
        if (!$tenant && !$this->authorizationChecker->isGranted('ROLE_ADMIN')) {
            throw new AccessDeniedException('No tenant assigned to user. Please contact administrator.');
        }

        // Analyze gaps and get fulfillment data
        // For SUPER_ADMIN without tenant, skip fulfillment data
        $gapAnalysis = [];
        $gapFulfillments = [];
        $severityCounts = ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0];

        foreach ($gaps as $gap) {
            $analysis = $this->complianceAssessmentService->assessRequirement($gap);
            $priority = $gap->getPriority() ?? 'low';
            $severityCounts[$priority] = ($severityCounts[$priority] ?? 0) + 1;

            // Get tenant-specific fulfillment for this gap (only if tenant exists)
            $fulfillment = null;
            if ($tenant instanceof Tenant) {
                $fulfillment = $this->complianceRequirementFulfillmentService->getOrCreateFulfillment($tenant, $gap);
                $gapFulfillments[$gap->getId()] = $fulfillment;
            }

            $gapAnalysis[] = [
                'requirement' => $gap,
                'analysis' => $analysis,
                'fulfillment' => $fulfillment,
            ];
        }

        $complianceScore = count($requirements) > 0 ? round(($metRequirements / count($requirements)) * 100, 1) : 0;

        // Calculate priority-weighted gap analysis
        $priorityWeightedAnalysis = $this->complianceMappingRepository->calculatePriorityWeightedGaps($framework, $gaps, $tenant);

        // Perform root cause analysis for gaps
        $rootCauseAnalysis = $this->complianceMappingRepository->analyzeGapRootCauses($gaps, $tenant);

        // Calculate weighted compliance score (how well critical/high requirements are met)
        $totalRequirements = count($requirements);
        $weightedScore = 0;
        if ($totalRequirements > 0) {
            $priorityWeights = ['critical' => 4.0, 'high' => 2.0, 'medium' => 1.0, 'low' => 0.5];
            $totalPossibleWeight = 0;
            $achievedWeight = 0;

            // BACKLOG: Refactor to use tenant-specific fulfillment percentages.
            // Currently assumes 0% fulfillment for gap requirements and 100% for met ones.
            // A proper implementation would query ComplianceRequirementFulfillment records
            // per tenant and use their actual fulfillmentPercentage values in the weighting.
            // This requires a ComplianceRequirementFulfillmentRepository with tenant scoping.
            foreach ($requirements as $requirement) {
                $priority = $requirement->getPriority() ?? 'medium';
                $weight = $priorityWeights[$priority] ?? 1.0;
                $totalPossibleWeight += $weight;
                // Simplified: assume 0% fulfillment for gaps, 100% for met requirements
                $isGap = in_array($requirement, $gaps, true);
                $achievedWeight += $isGap ? 0 : $weight;
            }

            $weightedScore = round(($achievedWeight / $totalPossibleWeight) * 100, 1);
        }

        // Close session to prevent blocking other requests during PDF generation
        $request->getSession()->save();

        // Generate version from generation date (Format: Year.Month.Day)
        $pdfGenerationDate = new DateTime();
        $version = $pdfGenerationDate->format('Y.m.d');

        // Generate PDF
        $pdfContent = $this->pdfExportService->generatePdf('pdf/gap_analysis_report.html.twig', [
            'framework' => $framework,
            'gaps' => $gapAnalysis,
            'total_requirements' => count($requirements),
            'met_requirements' => $metRequirements,
            'total_gaps' => count($gaps),
            'compliance_score' => $complianceScore,
            'severity_counts' => $severityCounts,
            // Priority-weighted analysis
            'priority_weighted_analysis' => $priorityWeightedAnalysis,
            'weighted_compliance_score' => $weightedScore,
            'risk_score' => $priorityWeightedAnalysis['risk_score'],
            'uncovered_critical' => $priorityWeightedAnalysis['uncovered_critical'],
            'uncovered_high' => $priorityWeightedAnalysis['uncovered_high'],
            'priority_distribution' => $priorityWeightedAnalysis['priority_distribution'],
            'gap_recommendations' => $priorityWeightedAnalysis['recommendations'],
            // Root cause analysis
            'root_cause_analysis' => $rootCauseAnalysis,
            'root_causes' => $rootCauseAnalysis['root_causes'],
            'root_cause_summary' => $rootCauseAnalysis['summary'],
            'category_patterns' => $rootCauseAnalysis['category_patterns'],
            'root_cause_recommendations' => $rootCauseAnalysis['recommendations'],
            'pdf_generation_date' => $pdfGenerationDate,
            'version' => $version,
        ]);

        $filename = sprintf('gap_analysis_%s_%s.pdf', $framework->getCode(), date('Y-m-d_His'));

        $response = new Response($pdfContent);
        $response->headers->set('Content-Type', 'application/pdf');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');
        $response->headers->set('Content-Length', (string) strlen($pdfContent));

        return $response;
    }
}
