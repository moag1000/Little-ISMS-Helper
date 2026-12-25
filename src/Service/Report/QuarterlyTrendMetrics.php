<?php

declare(strict_types=1);

namespace App\Service\Report;

use App\Repository\KpiSnapshotRepository;
use App\Service\Kpi\KpiCatalog;
use App\Service\ManagementReportService;
use DateTimeImmutable;
use Symfony\Bundle\SecurityBundle\Security;

/** Builds the quarter-over-quarter KPI rows (moved verbatim from ManagementReportController). */
final readonly class QuarterlyTrendMetrics
{
    public function __construct(
        private Security $security,
        private KpiSnapshotRepository $kpiSnapshotRepository,
        private KpiCatalog $kpiCatalog,
        private ManagementReportService $reportService,
    ) {
    }

    /**
     * Build quarterly trend comparison metrics.
     *
     * Uses KpiSnapshotRepository to get historical data for the previous quarter.
     * Falls back to showing current data only when no snapshots are available.
     *
     * @return array{metrics: array, has_historical_data: bool}
     */
    public function build(): array
    {
        $tenant = $this->security->getUser()?->getTenant();
        $hasHistoricalData = false;
        $previousSnapshot = null;

        // Try to find a snapshot from ~3 months ago (previous quarter)
        if ($tenant !== null) {
            $threeMonthsAgo = new DateTimeImmutable('-3 months');
            $previousSnapshot = $this->kpiSnapshotRepository->findClosestBefore($tenant, $threeMonthsAgo);
            if ($previousSnapshot !== null) {
                $hasHistoricalData = true;
            }
        }

        $previousData = $previousSnapshot?->getKpiData() ?? [];

        // Get current data from existing services
        $executiveSummary = $this->reportService->getExecutiveSummary();
        $riskReport = $this->reportService->getRiskManagementReport();
        $complianceReport = $this->reportService->getComplianceStatusReport();

        // Treatment plan completion
        $treatmentTotal = $riskReport['treatment_plans']['total'];
        $treatmentActive = $riskReport['treatment_plans']['active'];
        $treatmentCompletion = $treatmentTotal > 0
            ? round((($treatmentTotal - $treatmentActive) / $treatmentTotal) * 100)
            : 100;

        // Build metrics array
        $metrics = [];

        // 1. Compliance %
        $currentCompliance = (int) round($complianceReport['overall_compliance']);
        $prevCompliance = isset($previousData['control_compliance']) ? (int) $previousData['control_compliance'] : null;
        $metrics[] = $this->buildMetricRow(
            'management_reports.quarterly_trend.compliance_pct',
            $currentCompliance,
            $prevCompliance,
            '%',
            true,
            100
        );

        // 2. Risk count
        $currentRisks = $riskReport['total_risks'];
        $prevRisks = $previousData['total_risks'] ?? null;
        $metrics[] = $this->buildMetricRow(
            'management_reports.quarterly_trend.risk_count',
            $currentRisks,
            $prevRisks !== null ? (int) $prevRisks : null,
            '',
            false,
            max($currentRisks, ($prevRisks ?? 0), 1)
        );

        // 3. High risks
        $currentHighRisks = $riskReport['level_counts']['critical'] + $riskReport['level_counts']['high'];
        $prevHighRisks = isset($previousData['high_risks']) ? (int) $previousData['high_risks'] : null;
        if ($prevHighRisks === null && isset($previousData['critical_risks'])) {
            $prevHighRisks = (int) ($previousData['high_risks'] ?? 0) + (int) $previousData['critical_risks'];
        }
        $metrics[] = $this->buildMetricRow(
            'management_reports.quarterly_trend.high_risks',
            $currentHighRisks,
            $prevHighRisks,
            '',
            false,
            max($currentHighRisks, ($prevHighRisks ?? 0), 1)
        );

        // 4. Open incidents
        $currentOpenIncidents = $executiveSummary['incident_summary']['open'];
        $prevOpenIncidents = isset($previousData['open_incidents']) ? (int) $previousData['open_incidents'] : null;
        $metrics[] = $this->buildMetricRow(
            'management_reports.quarterly_trend.open_incidents',
            $currentOpenIncidents,
            $prevOpenIncidents,
            '',
            false,
            max($currentOpenIncidents, ($prevOpenIncidents ?? 0), 1)
        );

        // 5. Treatment plan completion
        $prevTreatment = isset($previousData['risk_treatment_rate']) ? (int) $previousData['risk_treatment_rate'] : null;
        $metrics[] = $this->buildMetricRow(
            'management_reports.quarterly_trend.treatment_completion',
            $treatmentCompletion,
            $prevTreatment,
            '%',
            true,
            100
        );

        // 6. Training completion
        $currentTraining = isset($previousData['training_completion']) ? (int) $previousData['training_completion'] : 0;
        $kpis = $this->kpiCatalog->managementKpis();
        if (isset($kpis['training']['training_completion_rate'])) {
            $currentTraining = (int) $kpis['training']['training_completion_rate']['value'];
        }
        $prevTraining = isset($previousData['training_completion']) ? (int) $previousData['training_completion'] : null;
        $metrics[] = $this->buildMetricRow(
            'management_reports.quarterly_trend.training_completion',
            $currentTraining,
            $prevTraining,
            '%',
            true,
            100
        );

        return [
            'metrics' => $metrics,
            'has_historical_data' => $hasHistoricalData,
        ];
    }

    /**
     * Build a single metric row for the quarterly trend comparison.
     *
     * @param string $label Translation key for the metric label
     * @param int|float $current Current quarter value
     * @param int|float|null $previous Previous quarter value (null if no data)
     * @param string $unit Unit suffix (e.g., '%', '')
     * @param bool $higherIsBetter Whether a higher value is an improvement
     * @param int|float $maxValue Maximum value for progress bar scaling
     * @return array Metric row data
     */
    private function buildMetricRow(
        string $label,
        int|float $current,
        int|float|null $previous,
        string $unit,
        bool $higherIsBetter,
        int|float $maxValue
    ): array {
        $delta = $previous !== null ? $current - $previous : null;
        $trend = 'stable';

        if ($delta !== null && $delta != 0) {
            if ($higherIsBetter) {
                $trend = $delta > 0 ? 'better' : 'worse';
            } else {
                $trend = $delta < 0 ? 'better' : 'worse';
            }
        }

        return [
            'label' => $label,
            'current' => $current,
            'previous' => $previous,
            'delta' => $delta,
            'unit' => $unit,
            'trend' => $trend,
            'higher_is_better' => $higherIsBetter,
            'max_value' => $maxValue,
        ];
    }
}
