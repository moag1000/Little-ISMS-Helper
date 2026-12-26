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
 * Transitive compliance exports (CSV, Excel, PDF), moved unchanged from ComplianceExportController (the
 * controller keeps routing, framework lookup and redirects).
 */
final class TransitiveExportService
{
    public function __construct(
        private readonly ComplianceFrameworkRepository $complianceFrameworkRepository,
        private readonly ComplianceMappingRepository $complianceMappingRepository,
        private readonly ExcelExportService $excelExportService,
        private readonly PdfExportService $pdfExportService,
        private readonly TenantContext $tenantContext,
        private readonly AppDateFormatExtension $dateFormat,
        private readonly \App\Service\Compliance\Pairs\CrossFrameworkPairLoader $pairLoader,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function csv(Request $request): Response
    {
        $frameworks = $this->complianceFrameworkRepository->findActiveFrameworks();
        $transitiveAnalysis = [];
        $frameworkRelationships = [];
        // S31: every pair from data loaded once (was ~6 queries per pair).
        $pairs = $this->pairLoader->load($frameworks, $this->tenantContext->getCurrentTenant());

        foreach ($frameworks as $framework) {
            foreach ($frameworks as $targetFramework) {
                if ($framework->id === $targetFramework->id) {
                    continue;
                }

                $coverage = $pairs->coverage($framework, $targetFramework);
                $transitive = $pairs->transitive($framework, $targetFramework);

                if (($transitive['requirements_helped'] ?? 0) > 0) {
                    $transitiveAnalysis[] = $transitive;
                }

                $mappings = $pairs->mappings($framework, $targetFramework);

                if ($mappings !== [] && ($coverage['coverage_percentage'] ?? 0) > 0) {
                    $frameworkRelationships[] = [
                        'sourceFramework' => $framework,
                        'targetFramework' => $targetFramework,
                        'mappedRequirements' => $coverage['covered_requirements'],
                        'totalRequirements' => $coverage['total_target_requirements'],
                        'coveragePercentage' => round($coverage['coverage_percentage'], 2),
                    ];
                }
            }
        }

        // Close session to prevent blocking other requests during CSV generation
        $request->getSession()->save();

        // Create CSV content
        $csv = [];
        $tt = $this->translator;

        // CSV Header - Framework Relationships
        $csv[] = [$tt->trans('export.section.framework_relationships', [], 'compliance')];
        $csv[] = [];
        $csv[] = [
            $tt->trans('export.column.source_framework', [], 'compliance'),
            $tt->trans('export.column.target_framework', [], 'compliance'),
            $tt->trans('export.column.mapped_requirements', [], 'compliance'),
            $tt->trans('export.column.total_requirements', [], 'compliance'),
            'Coverage (%)',
        ];

        // CSV Data - Framework Relationships
        foreach ($frameworkRelationships as $frameworkRelationship) {
            $csv[] = [
                $frameworkRelationship['sourceFramework']->getName() . ' (' . $frameworkRelationship['sourceFramework']->getCode() . ')',
                $frameworkRelationship['targetFramework']->getName() . ' (' . $frameworkRelationship['targetFramework']->getCode() . ')',
                $frameworkRelationship['mappedRequirements'],
                $frameworkRelationship['totalRequirements'],
                $frameworkRelationship['coveragePercentage'],
            ];
        }

        // Add summary section
        $csv[] = [];
        $csv[] = [$tt->trans('export.section.summary', [], 'compliance')];
        $csv[] = [];
        $csv[] = [$tt->trans('export.column.metric', [], 'compliance'), $tt->trans('export.column.value', [], 'compliance')];
        $csv[] = [$tt->trans('export.column.active_frameworks', [], 'compliance'), count($frameworks)];
        $csv[] = [$tt->trans('export.column.framework_relations', [], 'compliance'), count($frameworkRelationships)];
        $csv[] = [$tt->trans('export.column.transitive_opportunities', [], 'compliance'), count($transitiveAnalysis)];

        if ($transitiveAnalysis !== []) {
            $totalRequirementsHelped = array_sum(array_column($transitiveAnalysis, 'requirements_helped'));
            $csv[] = [$tt->trans('export.column.total_supported_requirements', [], 'compliance'), $totalRequirementsHelped];
        }

        // Generate CSV file
        $filename = sprintf(
            'transitive_compliance_export_%s.csv',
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
            fputcsv($handle, array_map([CsvSanitizer::class, 'sanitize'], $row), ';', escape: '\\'); // Use semicolon as delimiter for Excel compatibility
        }
        rewind($handle);
        $csvContent .= stream_get_contents($handle);
        fclose($handle);

        $response->setContent($csvContent);

        return $response;
    }

    public function excel(Request $request): Response
    {
        $frameworks = $this->complianceFrameworkRepository->findActiveFrameworks();
        $transitiveAnalysis = [];
        $frameworkRelationships = [];
        $pairs = $this->pairLoader->load($frameworks, $this->tenantContext->getCurrentTenant());

        foreach ($frameworks as $framework) {
            foreach ($frameworks as $targetFramework) {
                if ($framework->id === $targetFramework->id) {
                    continue;
                }

                $coverage = $pairs->coverage($framework, $targetFramework);
                $transitive = $pairs->transitive($framework, $targetFramework);

                if (($transitive['requirements_helped'] ?? 0) > 0) {
                    $transitiveAnalysis[] = $transitive;
                }

                $mappings = $pairs->mappings($framework, $targetFramework);

                if ($mappings !== [] && ($coverage['coverage_percentage'] ?? 0) > 0) {
                    $frameworkRelationships[] = [
                        'source' => $framework,
                        'target' => $targetFramework,
                        'mapped' => $coverage['covered_requirements'],
                        'total' => $coverage['total_target_requirements'],
                        'coverage' => round($coverage['coverage_percentage'], 1),
                    ];
                }
            }
        }

        // Close session to prevent blocking other requests during Excel generation
        $request->getSession()->save();

        // Create spreadsheet
        $spreadsheet = $this->excelExportService->createSpreadsheet('Transitive Compliance Report');
        $tx = $this->translator;

        // Tab 1: Summary
        $worksheet = $spreadsheet->getActiveSheet();
        $worksheet->setTitle($tx->trans('export.section.summary', [], 'compliance'));

        $totalHelped = $transitiveAnalysis === [] ? 0 : array_sum(array_column($transitiveAnalysis, 'requirements_helped'));

        $metrics = [
            $tx->trans('export.column.active_frameworks', [], 'compliance') => count($frameworks),
            $tx->trans('export.column.framework_relations', [], 'compliance') => count($frameworkRelationships),
            $tx->trans('export.column.transitive_opportunities', [], 'compliance') => count($transitiveAnalysis),
            $tx->trans('export.column.supported_requirements', [], 'compliance') => $totalHelped,
            $tx->trans('export.column.export_date', [], 'compliance') => $this->dateFormat->formatDateTime(new DateTime()),
        ];

        $this->excelExportService->addSummarySection($worksheet, $metrics, 1, 'Transitive Compliance');
        $this->excelExportService->autoSizeColumns($worksheet);

        // Tab 2: Framework Relationships
        $relationshipsSheet = $this->excelExportService->createSheet($spreadsheet, $tx->trans('export.sheet.framework_relations', [], 'compliance'));

        $headers = [$tx->trans('export.column.source_framework', [], 'compliance'), $tx->trans('export.column.target_framework', [], 'compliance'), $tx->trans('export.label.mapped', [], 'compliance'), $tx->trans('export.column.total', [], 'compliance'), $tx->trans('export.column.coverage_pct', [], 'compliance')];
        $this->excelExportService->addFormattedHeaderRow($relationshipsSheet, $headers, 1, true);

        $data = [];
        foreach ($frameworkRelationships as $frameworkRelationship) {
            $data[] = [
                $frameworkRelationship['source']->getName() . ' (' . $frameworkRelationship['source']->getCode() . ')',
                $frameworkRelationship['target']->getName() . ' (' . $frameworkRelationship['target']->getCode() . ')',
                $frameworkRelationship['mapped'],
                $frameworkRelationship['total'],
                $frameworkRelationship['coverage'],
            ];
        }

        // Conditional formatting for coverage
        $conditionalFormatting = [
            4 => [ // Coverage %
                '>=80' => $this->excelExportService->getColor('success'),
                '>=50' => $this->excelExportService->getColor('warning'),
                '<50' => ['color' => $this->excelExportService->getColor('danger'), 'bold' => false],
            ],
        ];

        $this->excelExportService->addFormattedDataRows($relationshipsSheet, $data, 2, $conditionalFormatting);
        $this->excelExportService->autoSizeColumns($relationshipsSheet);

        // Generate
        $content = $this->excelExportService->generateExcel($spreadsheet);

        $filename = sprintf('transitive_compliance_%s.xlsx', date('Y-m-d_His'));

        $response = new Response($content);
        $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');

        return $response;
    }

    public function pdf(Request $request): Response
    {
        $frameworks = $this->complianceFrameworkRepository->findActiveFrameworks();
        $transitiveAnalysis = [];
        $frameworkRelationships = [];
        $totalHelped = 0;
        $pairs = $this->pairLoader->load($frameworks, $this->tenantContext->getCurrentTenant());

        // Build data with impact scoring
        $quickWins = [];
        $highImpactRelationships = [];
        $totalImpactScore = 0;

        // Calculate mapping quality distribution across all framework relationships
        $qualityDistribution = [
            'excellent' => 0,  // 90-100%
            'good' => 0,       // 70-89%
            'medium' => 0,     // 50-69%
            'weak' => 0,       // <50%
        ];
        $qualitySum = 0;
        $qualityCount = 0;

        foreach ($frameworks as $framework) {
            foreach ($frameworks as $targetFramework) {
                if ($framework->id === $targetFramework->id) {
                    continue;
                }

                $coverage = $pairs->coverage($framework, $targetFramework);
                $transitive = $pairs->transitive($framework, $targetFramework);

                if ($transitive['requirements_helped'] > 0) {
                    $transitiveAnalysis[] = $transitive;
                    $totalHelped += $transitive['requirements_helped'];
                }

                $mappings = $pairs->mappings($framework, $targetFramework);

                // Calculate quality distribution for these mappings
                foreach ($mappings as $mapping) {
                    $quality = $mapping->getMappingPercentage();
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

                if ($mappings !== [] && ($coverage['coverage_percentage'] ?? 0) > 0) {
                    $coveragePercentage = round($coverage['coverage_percentage'], 1);

                    // Calculate impact score and ROI
                    $impactAnalysis = $this->complianceMappingRepository->calculateFrameworkImpactScore(
                        $framework,
                        $targetFramework,
                        $coveragePercentage,
                        $pairs->topLevelCount($framework),
                        $pairs->topLevelCount($targetFramework),
                    );

                    $relationship = [
                        'source' => $framework,
                        'target' => $targetFramework,
                        'mapped' => $coverage['covered_requirements'],
                        'total' => $coverage['total_target_requirements'],
                        'coverage' => $coveragePercentage,
                        'impact_score' => $impactAnalysis['impact_score'],
                        'roi' => $impactAnalysis['roi'],
                        'is_quick_win' => $impactAnalysis['is_quick_win'],
                        'effort_estimate' => $impactAnalysis['effort_estimate'],
                        'priority_multiplier' => $impactAnalysis['factors']['priority_multiplier'],
                    ];

                    $frameworkRelationships[] = $relationship;
                    $totalImpactScore += $impactAnalysis['impact_score'];

                    // Track quick wins
                    if ($impactAnalysis['is_quick_win']) {
                        $quickWins[] = $relationship;
                    }

                    // Track high impact relationships (top tier)
                    if ($impactAnalysis['impact_score'] >= 50) {
                        $highImpactRelationships[] = $relationship;
                    }
                }
            }
        }

        $avgMappingQuality = $qualityCount > 0 ? round($qualitySum / $qualityCount, 1) : 0;

        // Sort framework relationships by impact score (highest first)
        usort($frameworkRelationships, fn (array $a, array $b): int => $b['impact_score'] <=> $a['impact_score']);
        usort($quickWins, fn (array $a, array $b): int => $b['roi'] <=> $a['roi']);
        usort($highImpactRelationships, fn (array $a, array $b): int => $b['impact_score'] <=> $a['impact_score']);

        // Calculate average coverage and impact
        $avgCoverage = 0;
        $avgImpactScore = 0;
        if ($frameworkRelationships !== []) {
            $totalCoverage = array_sum(array_column($frameworkRelationships, 'coverage'));
            $avgCoverage = $totalCoverage / count($frameworkRelationships);
            $avgImpactScore = $totalImpactScore / count($frameworkRelationships);
        }

        // Close session to prevent blocking other requests during PDF generation
        $request->getSession()->save();

        // Generate version from generation date (Format: Year.Month.Day)
        $pdfGenerationDate = new DateTime();
        $version = $pdfGenerationDate->format('Y.m.d');

        // Generate PDF
        $pdfContent = $this->pdfExportService->generatePdf('pdf/transitive_compliance_report.html.twig', [
            'frameworks' => $frameworks,
            'framework_relationships' => $frameworkRelationships,
            'transitive_analysis' => $transitiveAnalysis,
            'total_frameworks' => count($frameworks),
            'total_relationships' => count($frameworkRelationships),
            'transitive_count' => count($transitiveAnalysis),
            'total_helped' => $totalHelped,
            'avg_coverage' => $avgCoverage,
            'avg_impact_score' => round($avgImpactScore, 1),
            'total_impact_score' => round($totalImpactScore, 1),
            'quick_wins' => $quickWins,
            'high_impact_relationships' => $highImpactRelationships,
            'quick_win_count' => count($quickWins),
            'high_impact_count' => count($highImpactRelationships),
            // Mapping quality distribution
            'quality_distribution' => $qualityDistribution,
            'avg_mapping_quality' => $avgMappingQuality,
            'total_mappings' => $qualityCount,
            'pdf_generation_date' => $pdfGenerationDate,
            'version' => $version,
        ]);

        $filename = sprintf('transitive_compliance_report_%s.pdf', date('Y-m-d_His'));

        $response = new Response($pdfContent);
        $response->headers->set('Content-Type', 'application/pdf');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');
        $response->headers->set('Content-Length', (string) strlen($pdfContent));

        return $response;
    }
}
