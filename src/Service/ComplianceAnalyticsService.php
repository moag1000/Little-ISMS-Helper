<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ComplianceFramework;
use App\Entity\Control;
use App\Repository\ComplianceFrameworkRepository;
use App\Service\Compliance\Fulfillment\FulfillmentRuleEngine;
use App\Repository\ComplianceMappingRepository;
use App\Repository\ComplianceRequirementRepository;
use App\Repository\ComplianceRequirementFulfillmentRepository;
use App\Repository\ControlRepository;
use App\Repository\KpiSnapshotRepository;

/**
 * Compliance Analytics Service
 *
 * Advanced analytics for multi-framework compliance analysis.
 * Provides data for dashboards, charts, and comparative analysis.
 */
class ComplianceAnalyticsService
{
    /** A framework below this coverage (percent) is "gefährdet" (at risk), mandatory or not. */
    public const int AT_RISK_BELOW = 80;

    public function __construct(
        private readonly ComplianceFrameworkRepository $frameworkRepository,
        private readonly ComplianceRequirementRepository $requirementRepository,
        private readonly ComplianceMappingRepository $mappingRepository,
        private readonly ControlRepository $controlRepository,
        private readonly TenantContext $tenantContext,
        private readonly ComplianceAssessmentService $assessmentService,
        private readonly ?KpiSnapshotRepository $kpiSnapshotRepository = null,
        private readonly ?ComplianceRequirementFulfillmentRepository $fulfillmentRepository = null,
        private readonly ?FulfillmentRuleEngine $ruleEngine = null,
    ) {
    }

    /**
     * Get multi-framework comparison data for visualization
     *
     * @return array Data for stacked bar charts
     */
    public function getFrameworkComparison(): array
    {
        $frameworks = $this->frameworkRepository->findActiveFrameworks();
        $tenant = $this->tenantContext->getCurrentTenant();
        $comparison = [];
        // One query for all frameworks (W12); no tenant context (admin without tenant) = zeros.
        $all = $tenant === null ? [] : $this->requirementRepository->getFrameworkStatisticsForTenantBulk($frameworks, $tenant);

        foreach ($frameworks as $framework) {
            $stats = $all[(int) $framework->id] ?? ['total' => 0, 'applicable' => 0, 'fulfilled' => 0, 'in_progress' => 0];

            $comparison[] = [
                'id' => $framework->id,
                'name' => $framework->getName(),
                'code' => $framework->getCode(),
                'version' => $framework->getVersion(),
                'mandatory' => $framework->isMandatory(),
                'total' => $stats['total'],
                'applicable' => $stats['applicable'],
                'fulfilled' => $stats['fulfilled'],
                'in_progress' => $stats['in_progress'] ?? 0,
                'not_started' => $stats['applicable'] - ($stats['fulfilled'] + ($stats['in_progress'] ?? 0)),
                'compliance_percentage' => $stats['applicable'] > 0
                    ? round(($stats['fulfilled'] / $stats['applicable']) * 100, 1)
                    : 0,
            ];
        }

        // Sort by compliance percentage descending
        usort($comparison, fn ($a, $b) => $b['compliance_percentage'] <=> $a['compliance_percentage']);

        return [
            'frameworks' => $comparison,
            'summary' => $this->calculateComplianceSummary($comparison),
        ];
    }

    /**
     * Calculate control coverage matrix
     * Shows which controls cover which frameworks
     *
     * @return array Matrix data for heat map visualization
     */
    public function getControlCoverageMatrix(): array
    {
        $frameworks = $this->frameworkRepository->findActiveFrameworks();
        $matrix = [];
        $controlCoverage = [];

        // One query for every (control, framework) pair, not one per control.
        $rows = $this->requirementRepository->createQueryBuilder('cr')
            ->select('DISTINCT c.id AS id', 'c.controlId AS controlId', 'c.name AS name', 'c.category AS category', 'c.implementationStatus AS status', 'f.code AS code', 'f.id AS fid')
            ->join('cr.mappedControls', 'c')
            ->join('cr.framework', 'f')
            ->orderBy('c.id', \SortDirection::Ascending)
            ->addOrderBy('f.id', \SortDirection::Ascending)
            ->getQuery()->getArrayResult();

        foreach ($rows as $row) {
            $key = $row['controlId'];
            if (!isset($controlCoverage[$key])) {
                $controlCoverage[$key] = [
                    'control_id' => $row['controlId'],
                    'name' => $row['name'],
                    'category' => $row['category'],
                    'status' => $row['status'],
                    'frameworks_covered' => [],
                    'coverage_count' => 0,
                ];
            }
            if (!in_array($row['code'], $controlCoverage[$key]['frameworks_covered'], true)) {
                $controlCoverage[$key]['frameworks_covered'][] = $row['code'];
                $controlCoverage[$key]['coverage_count']++;
            }
        }

        // Sort by coverage count descending
        uasort($controlCoverage, fn ($a, $b) => $b['coverage_count'] <=> $a['coverage_count']);

        // Create matrix for visualization
        foreach ($frameworks as $framework) {
            $frameworkControls = [];
            foreach ($controlCoverage as $control) {
                if (in_array($framework->getCode(), $control['frameworks_covered'], true)) {
                    $frameworkControls[] = $control['control_id'];
                }
            }
            $matrix[$framework->getCode()] = [
                'framework' => $framework->getName(),
                'controls' => $frameworkControls,
                'count' => count($frameworkControls),
            ];
        }

        return [
            'matrix' => $matrix,
            'controls' => array_values(array_slice($controlCoverage, 0, 50)), // Top 50 multi-framework controls
            'total_controls' => $this->controlRepository->count([]),
            'multi_framework_controls' => count(array_filter($controlCoverage, fn ($c) => $c['coverage_count'] > 1)),
        ];
    }

    /**
     * Get framework overlap analysis
     * Data for Venn diagram visualization
     *
     * @return array Overlap data between frameworks
     */
    public function getFrameworkOverlap(): array
    {
        $frameworks = $this->frameworkRepository->findActiveFrameworks();
        $overlaps = [];

        // Calculate pairwise overlaps
        for ($i = 0; $i < count($frameworks); $i++) {
            for ($j = $i + 1; $j < count($frameworks); $j++) {
                $fw1 = $frameworks[$i];
                $fw2 = $frameworks[$j];

                $overlap = $this->calculateFrameworkOverlap($fw1, $fw2);
                if ($overlap['shared_controls'] > 0) {
                    $overlaps[] = [
                        'framework1' => $fw1->getCode(),
                        'framework2' => $fw2->getCode(),
                        'framework1_name' => $fw1->getName(),
                        'framework2_name' => $fw2->getName(),
                        'shared_controls' => $overlap['shared_controls'],
                        'overlap_percentage' => $overlap['overlap_percentage'],
                        'controls' => $overlap['controls'],
                    ];
                }
            }
        }

        // Sort by overlap percentage descending
        usort($overlaps, fn ($a, $b) => $b['overlap_percentage'] <=> $a['overlap_percentage']);

        return [
            'overlaps' => $overlaps,
            'frameworks' => array_map(fn ($f) => [
                'code' => $f->getCode(),
                'name' => $f->getName(),
                'requirement_count' => $this->requirementRepository->countTopLevelByFramework($f),
            ], $frameworks),
        ];
    }

    /**
     * Calculate overlap between two frameworks
     */
    private function calculateFrameworkOverlap(ComplianceFramework $fw1, ComplianceFramework $fw2): array
    {
        $controls1 = $this->getFrameworkControls($fw1);
        $controls2 = $this->getFrameworkControls($fw2);

        $sharedControls = array_intersect($controls1, $controls2);
        $unionControls = array_unique(array_merge($controls1, $controls2));

        $overlapPercentage = count($unionControls) > 0
            ? round((count($sharedControls) / count($unionControls)) * 100, 1)
            : 0;

        return [
            'shared_controls' => count($sharedControls),
            'overlap_percentage' => $overlapPercentage,
            'controls' => array_values($sharedControls),
        ];
    }

    /**
     * The organisation's controls behind a global requirement (fulfilment engine) — never the
     * requirement's getMappedControls(), which holds every organisation's controls.
     *
     * @return list<\App\Entity\Control>
     */
    private function controlsOf(\App\Entity\ComplianceRequirement $requirement): array
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if ($tenant === null || $this->ruleEngine === null) {
            return [];
        }

        return $this->ruleEngine->controlsFor($requirement, $tenant);
    }

    /**
     * Get all controls mapped to a framework
     */
    private function getFrameworkControls(ComplianceFramework $framework): array
    {
        $requirements = $this->requirementRepository->findByFramework($framework);
        $controls = [];

        foreach ($requirements as $requirement) {
            foreach ($this->controlsOf($requirement) as $control) {
                $controls[] = $control->getControlId();
            }
        }

        return array_unique($controls);
    }

    /**
     * Get gap analysis across all frameworks
     *
     * @return array Gaps grouped by severity and framework
     */
    public function getGapAnalysis(): array
    {
        $frameworks = $this->frameworkRepository->findActiveFrameworks();
        $allGaps = [];

        $tenant = $this->tenantContext->getCurrentTenant();

        // One query each for gaps, fulfilments and mapped controls over all frameworks — not three per framework.
        $gapsByFramework = $this->requirementRepository->findGapsByFrameworks($frameworks, tenant: $tenant);
        $this->requirementRepository->preloadMappedControls(array_merge(...array_values($gapsByFramework ?: [[]])));

        // Tenant fulfillment map (requirementId => %). This is the SAME source the gap selection uses
        // (ComplianceRequirementFulfillment ≤ 75 %) and that getFrameworkComparison() reports — so the displayed
        // fulfillment is consistent with both, not the control-mapping-derived figure from
        // ComplianceRequirement::getFulfillmentPercentage(), which could show e.g. 80 % next to a requirement
        // listed as a 0 % gap.
        $fulfillmentMap = $tenant !== null && $this->fulfillmentRepository !== null
            ? $this->fulfillmentRepository->percentagesByRequirement($frameworks, $tenant)
            : [];

        foreach ($frameworks as $framework) {
            foreach ($gapsByFramework[(int) $framework->getId()] ?? [] as $gap) {
                // Tenant fulfillment for this requirement; no record = 0 % (real gap).
                $gapId = $gap->getId();
                $percentage = $gapId !== null ? ($fulfillmentMap[$gapId] ?? 0) : 0;
                $controlCount = count($this->controlsOf($gap));

                $allGaps[] = [
                    'framework' => $framework->getCode(),
                    'framework_name' => $framework->getName(),
                    'requirement_id' => $gap->getRequirementId(),
                    'title' => $gap->getTitle(),
                    'category' => $gap->getCategory(),
                    'priority' => $gap->getPriority(),
                    'fulfillment' => $percentage,
                    'gap_size' => 100 - $percentage,
                    'has_mapped_controls' => $controlCount > 0,
                    'control_count' => $controlCount,
                ];
            }
        }

        // Group by priority
        $byPriority = [
            'critical' => [],
            'high' => [],
            'medium' => [],
            'low' => [],
        ];

        foreach ($allGaps as $gap) {
            $priority = $gap['priority'] ?? 'medium';
            if (isset($byPriority[$priority])) {
                $byPriority[$priority][] = $gap;
            }
        }

        // Sort each priority group by gap size descending
        foreach ($byPriority as &$gaps) {
            usort($gaps, fn ($a, $b) => $b['gap_size'] <=> $a['gap_size']);
        }

        return [
            'by_priority' => $byPriority,
            'summary' => [
                'total_gaps' => count($allGaps),
                'critical' => count($byPriority['critical']),
                'high' => count($byPriority['high']),
                'medium' => count($byPriority['medium']),
                'low' => count($byPriority['low']),
            ],
            'by_framework' => $this->groupGapsByFramework($allGaps),
        ];
    }

    /**
     * Group gaps by framework
     */
    private function groupGapsByFramework(array $gaps): array
    {
        $byFramework = [];

        foreach ($gaps as $gap) {
            $code = $gap['framework'];
            if (!isset($byFramework[$code])) {
                $byFramework[$code] = [
                    'framework' => $gap['framework_name'],
                    'code' => $code,
                    'gaps' => [],
                    'total' => 0,
                ];
            }
            $byFramework[$code]['gaps'][] = $gap;
            $byFramework[$code]['total']++;
        }

        return array_values($byFramework);
    }

    /**
     * Calculate transitive compliance
     * If a control satisfies ISO 27001 and is mapped to DORA,
     * implementing the control provides compliance for both
     *
     * @return array Transitive compliance data
     */
    public function getTransitiveCompliance(): array
    {
        $controls = $this->controlRepository->findBy(['implementationStatus' => 'implemented']);
        $transitiveData = [];

        foreach ($controls as $control) {
            $requirements = $this->requirementRepository->findByControl($control->getId());
            $satisfiedRequirements = [];

            foreach ($requirements as $requirement) {
                $framework = $requirement->getFramework();
                $satisfiedRequirements[] = [
                    'framework' => $framework ? $framework->getCode() : 'Unknown',
                    'requirement_id' => $requirement->getRequirementId(),
                    'title' => $requirement->getTitle(),
                ];
            }

            if (count($satisfiedRequirements) > 1) {
                $transitiveData[] = [
                    'control_id' => $control->getControlId(),
                    'control_name' => $control->getName(),
                    'implementation_status' => $control->getImplementationStatus(),
                    'frameworks_satisfied' => array_unique(array_column($satisfiedRequirements, 'framework')),
                    'requirements_satisfied' => $satisfiedRequirements,
                    'transitive_value' => count($satisfiedRequirements),
                ];
            }
        }

        // Sort by transitive value descending
        usort($transitiveData, fn ($a, $b) => $b['transitive_value'] <=> $a['transitive_value']);

        // Calculate total transitive compliance value
        $totalTransitiveRequirements = 0;
        foreach ($transitiveData as $item) {
            $totalTransitiveRequirements += $item['transitive_value'];
        }

        return [
            'controls' => $transitiveData,
            'summary' => [
                'multi_framework_controls' => count($transitiveData),
                'total_requirements_satisfied' => $totalTransitiveRequirements,
                'efficiency_score' => count($transitiveData) > 0
                    ? round($totalTransitiveRequirements / count($transitiveData), 1)
                    : 0,
            ],
        ];
    }

    /**
     * Get compliance roadmap data
     * Timeline of compliance targets and current status
     *
     * @return array Roadmap data for timeline visualization
     */
    public function getComplianceRoadmap(): array
    {
        $frameworks = $this->frameworkRepository->findActiveFrameworks();
        $tenant = $this->tenantContext->getCurrentTenant();
        $roadmap = [];
        $all = $tenant === null ? [] : $this->requirementRepository->getFrameworkStatisticsForTenantBulk($frameworks, $tenant);

        foreach ($frameworks as $framework) {
            $stats = $all[(int) $framework->id] ?? ['total' => 0, 'applicable' => 0, 'fulfilled' => 0];
            $compliance = $stats['applicable'] > 0
                ? round(($stats['fulfilled'] / $stats['applicable']) * 100, 1)
                : 0;

            // Estimate time to completion based on current progress
            $remainingGaps = $stats['applicable'] - $stats['fulfilled'];
            $estimatedWeeks = $this->estimateTimeToCompletion($remainingGaps);

            $roadmap[] = [
                'framework' => $framework->getName(),
                'code' => $framework->getCode(),
                'mandatory' => $framework->isMandatory(),
                'current_compliance' => $compliance,
                'target_compliance' => 100,
                'gaps_remaining' => $remainingGaps,
                'estimated_weeks' => $estimatedWeeks,
                'status' => $this->determineRoadmapStatus($compliance, $framework->isMandatory()),
                'priority' => $framework->isMandatory() ? 'high' : 'medium',
            ];
        }

        // Sort by priority (mandatory first) then by compliance
        usort($roadmap, function ($a, $b) {
            if ($a['mandatory'] !== $b['mandatory']) {
                return $b['mandatory'] <=> $a['mandatory'];
            }
            return $a['current_compliance'] <=> $b['current_compliance'];
        });

        return [
            'roadmap' => $roadmap,
            'summary' => [
                'frameworks_compliant' => count(array_filter($roadmap, fn ($r) => $r['current_compliance'] >= 100)),
                'frameworks_in_progress' => count(array_filter($roadmap, fn ($r) => $r['current_compliance'] > 0 && $r['current_compliance'] < 100)),
                'frameworks_not_started' => count(array_filter($roadmap, fn ($r) => $r['current_compliance'] === 0.0)),
                'average_compliance' => count($roadmap) > 0
                    ? round(array_sum(array_column($roadmap, 'current_compliance')) / count($roadmap), 1)
                    : 0,
            ],
        ];
    }

    /**
     * Estimate weeks to completion
     */
    private function estimateTimeToCompletion(int $remainingGaps): int
    {
        if ($remainingGaps === 0) {
            return 0;
        }

        // Assume 2-5 requirements per week based on complexity
        $requirementsPerWeek = match (true) {
            $remainingGaps <= 10 => 5,
            $remainingGaps <= 50 => 3,
            default => 2,
        };

        return (int) ceil($remainingGaps / $requirementsPerWeek);
    }

    /**
     * Determine roadmap status
     */
    private function determineRoadmapStatus(float $compliance, bool $mandatory): string
    {
        if ($compliance >= 100) {
            return 'completed';
        }
        if ($compliance >= 80) {
            return 'on_track';
        }
        if ($compliance >= 50) {
            return $mandatory ? 'at_risk' : 'in_progress';
        }
        return $mandatory ? 'critical' : 'planning';
    }

    /**
     * Calculate compliance summary statistics
     */
    private function calculateComplianceSummary(array $comparison): array
    {
        if (count($comparison) === 0) {
            return [
                'average_compliance' => 0,
                'highest_compliance' => null,
                'lowest_compliance' => null,
                'mandatory_compliance' => 0,
                // Keys consumed by Compliance-Manager-Dashboard KPIs.
                'at_risk' => 0,
                'cross_mapping_coverage' => 0,
                'total_frameworks' => 0,
                'total_requirements' => 0,
                'total_fulfilled' => 0,
            ];
        }

        $mandatoryFrameworks = array_filter($comparison, fn ($f) => $f['mandatory']);
        $mandatoryCompliance = count($mandatoryFrameworks) > 0
            ? round(array_sum(array_column($mandatoryFrameworks, 'compliance_percentage')) / count($mandatoryFrameworks), 1)
            : 0;

        // At-risk = frameworks below AT_RISK_BELOW coverage; the one count every
        // dashboard, the table pills and the executive summary show.
        $atRisk = count(array_filter(
            $comparison,
            static fn ($f) => ($f['compliance_percentage'] ?? 0) < self::AT_RISK_BELOW,
        ));

        // Cross-framework mapping coverage = % of frameworks with
        // at least one fulfilled requirement (rough but stable proxy).
        $withFulfilled = count(array_filter(
            $comparison,
            static fn ($f) => ($f['fulfilled'] ?? 0) > 0,
        ));
        $crossMappingCoverage = count($comparison) > 0
            ? (int) round(($withFulfilled / count($comparison)) * 100)
            : 0;

        return [
            'average_compliance' => round(array_sum(array_column($comparison, 'compliance_percentage')) / count($comparison), 1),
            'highest_compliance' => $comparison[0] ?? null,
            'lowest_compliance' => end($comparison) ?: null,
            'mandatory_compliance' => $mandatoryCompliance,
            'total_frameworks' => count($comparison),
            'total_requirements' => array_sum(array_column($comparison, 'total')),
            'total_fulfilled' => array_sum(array_column($comparison, 'fulfilled')),
            // Keys consumed by Compliance-Manager-Dashboard KPIs.
            'at_risk' => $atRisk,
            'cross_mapping_coverage' => $crossMappingCoverage,
        ];
    }

    /**
     * Get executive compliance summary
     * High-level overview for management dashboards
     *
     * @return array Executive summary data
     */
    public function getExecutiveSummary(): array
    {
        $comparison = $this->getFrameworkComparison();
        $gapAnalysis = $this->getGapAnalysis();
        $transitiveCompliance = $this->getTransitiveCompliance();

        return [
            'overall_compliance' => $comparison['summary']['average_compliance'],
            'mandatory_compliance' => $comparison['summary']['mandatory_compliance'],
            'frameworks' => [
                'total' => $comparison['summary']['total_frameworks'],
                'compliant' => count(array_filter($comparison['frameworks'], fn ($f) => $f['compliance_percentage'] >= 100)),
                'at_risk' => $comparison['summary']['at_risk'],
            ],
            'gaps' => [
                'total' => $gapAnalysis['summary']['total_gaps'],
                'critical' => $gapAnalysis['summary']['critical'],
                'high' => $gapAnalysis['summary']['high'],
            ],
            'efficiency' => [
                'multi_framework_controls' => $transitiveCompliance['summary']['multi_framework_controls'],
                'transitive_satisfaction' => $transitiveCompliance['summary']['total_requirements_satisfied'],
            ],
            'trend' => $this->calculateComplianceTrend($comparison['summary']['average_compliance']),
        ];
    }

    /**
     * Compliance trend vs the ~30-day-old KpiSnapshot (key `average_compliance`).
     *
     * Returns a REAL signed delta when a comparable snapshot exists. When no
     * history is available yet, `change` is null and `available` is false —
     * an honest "no comparison data" instead of a fabricated movement. The
     * snapshot key is written by app:kpi:snapshot once per day.
     *
     * @return array{direction: string, change: float|null, period: string, available: bool}
     */
    private function calculateComplianceTrend(float $currentCompliance): array
    {
        $tenant = $this->tenantContext->getCurrentTenant();

        if ($tenant !== null && $this->kpiSnapshotRepository !== null) {
            $snapshot = $this->kpiSnapshotRepository->findClosestBefore($tenant, new \DateTimeImmutable('-30 days'));
            $previous = $snapshot?->getKpiData()['average_compliance'] ?? null;

            if (is_numeric($previous)) {
                $delta = round($currentCompliance - (float) $previous, 1);

                return [
                    'direction' => abs($delta) < 0.05 ? 'stable' : ($delta > 0 ? 'up' : 'down'),
                    'change' => $delta,
                    'period' => 'last_month',
                    'available' => true,
                ];
            }
        }

        return [
            'direction' => 'stable',
            'change' => null,
            'period' => 'last_month',
            'available' => false,
        ];
    }

    /**
     * V4-EF-7 CM-Bucket — Frameworks with coverage below $thresholdPct (default 60 %).
     * Returns enriched framework data shaped for the MyDay aggregator bucket.
     *
     * @param float $thresholdPct Percentage below which a framework is considered critically under-covered
     * @return array<int, array{id: int, name: string, code: string, compliance_percentage: float, mandatory: bool, link: ?string}>
     */
    public function findFrameworkGapsCritical(float $thresholdPct = 60.0): array
    {
        $comparison = $this->getFrameworkComparison();
        $critical = [];

        foreach ($comparison['frameworks'] as $f) {
            if ((float) $f['compliance_percentage'] < $thresholdPct) {
                $critical[] = $f;
            }
        }

        return $critical;
    }
}
