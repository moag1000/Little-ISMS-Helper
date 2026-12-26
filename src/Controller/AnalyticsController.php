<?php

declare(strict_types=1);

namespace App\Controller;

use App\Attribute\RequiresModule;
use App\Enum\IncidentSeverity;
use App\Entity\Risk;
use App\Repository\AssetRepository;
use App\Repository\ControlRepository;
use App\Repository\IncidentRepository;
use App\Repository\KpiSnapshotRepository;
use App\Repository\RiskRepository;
use App\Risk\RiskMatrixThresholds;
use App\Job\ExportAnalyticsJob;
use App\Service\AssetCriticalityService;
use App\Service\ComplianceAnalyticsService;
use App\Service\ControlEffectivenessService;
use App\Service\RiskForecastService;
use App\Service\TenantContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use App\Util\BoundedQuery;
use App\Util\CsvSanitizer;
use App\Util\Stream;

/**
 * Analytics Controller
 *
 * Advanced Analytics Dashboards with multi-framework compliance,
 * control effectiveness, and predictive risk analytics.
 */
// @no-methods-required — class-level path prefix, methods declared per action
#[Route('/analytics')]
#[RequiresModule('analytics')]
class AnalyticsController extends AbstractController
{
    /** Longest trend period in months (S31: the period sizes loops and queries). */
    public const int MAX_TREND_MONTHS = 36;
    /** Risks listed per heat-map cell popup (counts are exact, lists are cut here). */
    private const int MAX_HEAT_MAP_RISKS = 1000;

    public function __construct(
        private readonly AssetRepository $assetRepository,
        private readonly RiskRepository $riskRepository,
        private readonly IncidentRepository $incidentRepository,
        private readonly ControlRepository $controlRepository,
        private readonly ComplianceAnalyticsService $complianceAnalyticsService,
        private readonly ControlEffectivenessService $controlEffectivenessService,
        private readonly RiskForecastService $riskForecastService,
        private readonly AssetCriticalityService $assetCriticalityService,
        private readonly KpiSnapshotRepository $kpiSnapshotRepository,
        private readonly TenantContext $tenantContext,
    ) {
    }
    #[Route('', name: 'app_analytics_dashboard', methods: ['GET'])]
    public function dashboard(): Response
    {
        // Heat-map cells use the scale of the organisation whose risks it shows (ISO 27001 6.1.2 b).
        return $this->render('analytics/dashboard.html.twig', [
            'scaleTenant' => $this->tenantContext->getCurrentTenant(),
        ]);
    }

    /**
     * Advanced Analytics Hub with tabbed navigation
     */
    #[Route('/advanced', name: 'app_analytics_advanced', methods: ['GET'])]
    #[IsGranted('ROLE_MANAGER')]
    public function advancedDashboard(): Response
    {
        return $this->render('analytics/advanced.html.twig', [
            'compliance_summary' => $this->complianceAnalyticsService->getExecutiveSummary(),
            'control_metrics' => $this->controlEffectivenessService->getEffectivenessDashboard()['metrics'],
            'risk_velocity' => $this->riskForecastService->getRiskVelocity(),
        ]);
    }

    /**
     * Multi-Framework Compliance Dashboard
     */
    #[Route('/compliance/frameworks', name: 'app_analytics_compliance_frameworks', methods: ['GET'])]
    #[IsGranted('ROLE_MANAGER')]
    public function complianceFrameworks(): Response
    {
        return $this->render('analytics/compliance_frameworks.html.twig', [
            'comparison' => $this->complianceAnalyticsService->getFrameworkComparison(),
            'overlap' => $this->complianceAnalyticsService->getFrameworkOverlap(),
            'roadmap' => $this->complianceAnalyticsService->getComplianceRoadmap(),
        ]);
    }

    /**
     * Control Effectiveness Dashboard
     */
    #[Route('/controls/effectiveness', name: 'app_analytics_control_effectiveness', methods: ['GET'])]
    #[IsGranted('ROLE_MANAGER')]
    public function controlEffectiveness(): Response
    {
        return $this->render('analytics/control_effectiveness.html.twig', [
            'dashboard' => $this->controlEffectivenessService->getEffectivenessDashboard(),
            'category_performance' => $this->controlEffectivenessService->getCategoryPerformance(),
            'risk_matrix' => $this->controlEffectivenessService->getControlRiskMatrix(),
        ]);
    }

    /**
     * Risk Forecast Dashboard
     */
    #[Route('/risk/forecast', name: 'app_analytics_risk_forecast', methods: ['GET'])]
    #[IsGranted('ROLE_MANAGER')]
    public function riskForecast(): Response
    {
        return $this->render('analytics/risk_forecast.html.twig', [
            'forecast' => $this->riskForecastService->getRiskForecast(6),
            'velocity' => $this->riskForecastService->getRiskVelocity(),
            'appetite' => $this->riskForecastService->getRiskAppetiteCompliance(),
            'anomalies' => $this->riskForecastService->getAnomalyDetection(),
        ]);
    }

    /**
     * Asset Criticality Dashboard
     */
    #[Route('/assets/criticality', name: 'app_analytics_asset_criticality', methods: ['GET'])]
    #[IsGranted('ROLE_MANAGER')]
    public function assetCriticality(): Response
    {
        return $this->render('analytics/asset_criticality.html.twig', [
            'incident_probability' => $this->assetCriticalityService->getAssetIncidentProbability(),
            'dashboard' => $this->assetCriticalityService->getCriticalityDashboard(),
            'vulnerability_matrix' => $this->assetCriticalityService->getVulnerabilityMatrix(),
            'type_analysis' => $this->assetCriticalityService->getTypeAnalysis(),
        ]);
    }

    // ========== API Endpoints for Charts ==========

    #[Route('/api/heat-map', name: 'app_analytics_heat_map_data', methods: ['GET'])]
    public function getHeatMapData(): JsonResponse
    {
        // Aurora-rework Risk-Heatmap
        // Emits `band` (low/medium/high/critical) per cell so the frontend can
        // drive Aurora .isms-risk-cell[data-level] styling — replaces hand-rolled
        // hex colors. SSoT: App\Risk\RiskMatrixThresholds (ISO 27001 Cl. 6.1.2 b).
        // Counts per cell in SQL; the per-cell risk lists come from one bounded scalar query.
        $matrix = array_fill(1, 5, array_fill(1, 5, []));
        $counts = [];
        $inRange = fn () => $this->riskRepository->createQueryBuilder('r')
            ->where('r.probability BETWEEN 1 AND 5')->andWhere('r.impact BETWEEN 1 AND 5');
        foreach ($inRange()->select('r.probability AS p, r.impact AS i, COUNT(r.id) AS n')
            ->groupBy('r.probability, r.impact')->getQuery()->getScalarResult() as $row) {
            $counts[(int) $row['i']][(int) $row['p']] = (int) $row['n'];
        }
        foreach ($inRange()->select('r.id AS id, r.title AS title, r.probability AS p, r.impact AS i')
            ->orderBy('r.id')->setMaxResults(self::MAX_HEAT_MAP_RISKS)->getQuery()->getScalarResult() as $row) {
            $matrix[(int) $row['i']][(int) $row['p']][] = [
                'id' => (int) $row['id'],
                'title' => $row['title'],
                'level' => (int) $row['p'] * (int) $row['i'],
            ];
        }
        $totalRisks = (int) $this->riskRepository->createQueryBuilder('r')->select('COUNT(r.id)')->getQuery()->getSingleScalarResult();

        // Calculate counts for each cell
        $heatMapData = [];
        $tenant = $this->tenantContext->getCurrentTenant(); // the matrix shown is this organisation's
        for ($impact = 5; $impact >= 1; $impact--) {
            for ($probability = 1; $probability <= 5; $probability++) {
                $cellRisks = $matrix[$impact][$probability];
                $count = $counts[$impact][$probability] ?? 0;
                $score = $probability * $impact;
                $band = RiskMatrixThresholds::classify($score, $tenant);

                $heatMapData[] = [
                    'x' => $probability,
                    'y' => $impact,
                    'count' => $count,
                    'score' => $score,
                    'band' => $band,
                    'risks' => $cellRisks,
                ];
            }
        }

        return new JsonResponse([
            'matrix' => $heatMapData,
            'total_risks' => $totalRisks,
        ]);
    }
    #[Route('/api/compliance-radar', name: 'app_analytics_compliance_radar_data', methods: ['GET'])]
    public function getComplianceRadarData(): JsonResponse
    {
        // Scalar rows (controlId + status) of the organisation's controls, grouped by annex here.
        $annexGroups = [];
        $rows = $this->controlRepository->createQueryBuilder('c')
            ->select('c.controlId AS controlId, c.implementationStatus AS status')
            ->getQuery()->getScalarResult();
        foreach ($rows as $row) {
            $annex = $this->extractAnnex((string) $row['controlId']);
            $annexGroups[$annex] ??= ['total' => 0, 'implemented' => 0];
            $annexGroups[$annex]['total']++;
            if ($row['status'] === 'implemented') {
                $annexGroups[$annex]['implemented']++;
            }
        }

        // Calculate percentages
        $radarData = [];
        foreach ($annexGroups as $annex => $data) {
            $percentage = $data['total'] > 0
                ? round(($data['implemented'] / $data['total']) * 100)
                : 0;

            $radarData[] = [
                'label' => $annex,
                'value' => $percentage,
                'implemented' => $data['implemented'],
                'total' => $data['total']
            ];
        }

        // Sort by annex number
        usort($radarData, fn (array $a, array $b): int => strcmp($a['label'], $b['label']));

        return new JsonResponse([
            'data' => $radarData,
            'overall_compliance' => $this->calculateOverallCompliance($radarData)
        ]);
    }
    #[Route('/api/trends', name: 'app_analytics_trends_data', methods: ['GET'])]
    public function getTrendsData(Request $request): JsonResponse
    {
        // Months; bounded (S31): the period sizes three loops and queries.
        $period = BoundedQuery::int($request, 'period', 12, 1, self::MAX_TREND_MONTHS);

        $riskTrend = $this->getRiskTrend($period);
        $assetTrend = $this->getAssetTrend($period);
        $incidentTrend = $this->getIncidentTrend($period);

        return new JsonResponse([
            'risks' => $riskTrend,
            'assets' => $assetTrend,
            'incidents' => $incidentTrend
        ]);
    }
    /**
     * Async wrapper around {@see self::exportData()}: dispatches an
     * {@see \App\Job\ExportAnalyticsJob} that writes the analytics CSV
     * (risks / assets / compliance slice) to var/exports/<jobId>.csv in
     * the background and renders a polling progress page with a Download
     * CTA once the worker reports succeeded.
     *
     * The legacy sync GET route is kept for back-compat (bookmarks, links
     * embedded in saved reports). New UI traffic should use this dispatch
     * endpoint to avoid PHP-FPM timeouts on large datasets.
     */
    #[Route('/export/{type}/dispatch', name: 'app_analytics_export_dispatch', methods: ['POST'])]
    #[IsGranted('ROLE_AUDITOR')]
    #[IsCsrfTokenValid('analytics_export_dispatch')]
    public function exportDataDispatch(
        Request $request,
        string $type,
        \App\Service\Job\AsyncJobDispatcher $asyncJobDispatcher,
        \App\Service\Job\JobTenantScope $jobTenantScope,
        TranslatorInterface $translator,
    ): Response {
        if (!in_array($type, ['risks', 'assets', 'compliance'], true)) {
            throw $this->createNotFoundException(sprintf('Unsupported analytics export type "%s".', $type));
        }

        return $asyncJobDispatcher->dispatchWithProgress(
            request: $request,
            jobClass: \App\Job\ExportAnalyticsJob::class,
            jobArgs: ['type' => $type] + $jobTenantScope->argsForCurrentUser(),
            jobName: 'analytics.export',
            payload: [
                'type' => $type,
                '_label' => $translator->trans('analytics.export.progress_title', [], 'analytics'),
                '_subtitle' => $translator->trans('analytics.export.progress_subtitle', [], 'analytics'),
                '_download_label' => $translator->trans('analytics.export.download_button', [], 'analytics'),
            ],
            returnUrl: $this->generateUrl('app_analytics_dashboard'),
            downloadRoute: 'app_analytics_export_download',
            downloadRouteParams: ['type' => $type],
        );
    }

    /**
     * Streams the file produced by {@see \App\Job\ExportAnalyticsJob} and
     * removes it from disk afterwards. The job ID UUID-v4 is the canonical
     * filename stem so we can derive the path without any user-controlled
     * string.
     */
    #[Route('/export/{type}/download/{id}', name: 'app_analytics_export_download', methods: ['GET'])]
    #[IsGranted('ROLE_AUDITOR')]
    #[IsGranted(\App\Security\Voter\AsyncJobVoter::ACCESS, subject: 'id')]
    public function exportDownload(
        string $type,
        string $id,
        \App\Service\Job\JobStatusService $jobStatusService,
        KernelInterface $kernel,
        TranslatorInterface $translator,
    ): Response {
        if (!in_array($type, ['risks', 'assets', 'compliance'], true)) {
            throw $this->createNotFoundException('Unsupported analytics export type.');
        }
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $id)) {
            throw $this->createNotFoundException('Invalid export ID.');
        }
        if (!$jobStatusService->exists($id)) {
            throw $this->createNotFoundException(
                $translator->trans('analytics.export.file_not_found', [], 'analytics'),
            );
        }
        $record = $jobStatusService->read($id);
        if (($record['status'] ?? '') !== 'succeeded') {
            throw $this->createNotFoundException(
                $translator->trans('analytics.export.file_not_found', [], 'analytics'),
            );
        }

        $path = $kernel->getProjectDir() . '/var/exports/' . $id . '.csv';
        if (!is_file($path)) {
            throw $this->createNotFoundException(
                $translator->trans('analytics.export.file_not_found', [], 'analytics'),
            );
        }

        $filename = sprintf('analytics_%s_%s.csv', $type, date('Y-m-d'));

        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', 'text/csv; charset=utf-8');
        $response->setContentDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $filename,
        );
        $response->deleteFileAfterSend(true);

        return $response;
    }

    #[Route('/api/export/{type}', name: 'app_analytics_export', methods: ['GET'])]
    #[IsGranted('ROLE_AUDITOR')]
    public function exportData(
        Request $request,
        string $type,
        ExportAnalyticsJob $exportAnalyticsJob,
        \App\Service\Job\JobTenantScope $jobTenantScope,
    ): Response {
        if (!in_array($type, ExportAnalyticsJob::ALLOWED_TYPES, true)) {
            throw $this->createNotFoundException(); // never echo the route text into a header (S32)
        }
        $filename = 'analytics_' . $type . '_' . date('Y-m-d') . '.csv';
        // Same organisation scope as the async export; denied without one unless SUPER_ADMIN.
        $data = $exportAnalyticsJob->rows($type, $jobTenantScope->currentUserScope());

        // Close session to prevent blocking other requests during CSV generation
        $request->getSession()->save();

        $csv = $this->generateCSV($data);

        $response = new Response($csv);
        $response->headers->set('Content-Type', 'text/csv');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '"');

        return $response;
    }
    // Helper methods
    // Aurora-rework Risk-Heatmap removed
    // getRiskColor() hex helper — frontend now uses Aurora .isms-risk-cell[data-level].
    private function extractAnnex(string $controlId): string
    {
        // Extract annex from control ID (e.g., "A.5.1" -> "A.5")
        if (preg_match('/^(A\.\d+)/', $controlId, $matches)) {
            return $matches[1];
        }
        return 'Other';
    }
    private function calculateOverallCompliance(array $radarData): float
    {
        if ($radarData === []) {
            return 0;
        }

        $total = 0;
        foreach ($radarData as $item) {
            $total += $item['value'];
        }

        return round($total / count($radarData), 1);
    }
    /**
     * Real historical risk trend from the monthly KpiSnapshot — replaces the
     * old fabricated history that recounted today's risks at TODAY's severity
     * for every past month. Months without a snapshot are absent (honest gap).
     */
    private function getRiskTrend(int $months): array
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if ($tenant === null) {
            return [];
        }
        $trend = [];
        foreach ($this->kpiSnapshotRepository->findMonthlySnapshots($tenant, $months) as $snapshot) {
            $data = $snapshot->getKpiData();
            $total = (int) ($data['total_risks'] ?? 0);
            $critical = (int) ($data['critical_risks'] ?? 0);
            $high = (int) ($data['high_risks'] ?? 0);
            $trend[] = [
                'month' => $snapshot->getSnapshotDate()->format('M Y'),
                'critical' => $critical,
                'high' => $high,
                'medium_low' => max(0, $total - $high - $critical), // snapshot has no finer split
                'total' => $total,
            ];
        }
        return $trend;
    }
    /**
     * Assets that existed at the end of each month — one query for the whole
     * period (the tenant filter scopes it), counted per month in PHP.
     */
    private function getAssetTrend(int $months): array
    {
        $created = array_map(
            static fn (array $row): ?\DateTimeInterface => $row['createdAt'] ?? null,
            $this->assetRepository->createQueryBuilder('a')->select('a.createdAt')->getQuery()->getArrayResult(),
        );

        $trend = [];
        foreach (self::monthsBack($months) as [$monthStart, $monthEnd]) {
            $trend[] = [
                'month' => $monthStart->format('M Y'),
                'count' => count(array_filter($created, static fn (?\DateTimeInterface $at): bool => $at !== null && $at <= $monthEnd)),
            ];
        }

        return $trend;
    }
    /**
     * Incidents per month and severity — one query for the period.
     */
    private function getIncidentTrend(int $months): array
    {
        $periodStart = self::monthsBack($months)[0][0];
        $rows = $this->incidentRepository->createQueryBuilder('i')
            ->select('i.occurredAt', 'i.severity')
            ->andWhere('i.occurredAt >= :start')
            ->setParameter('start', $periodStart)
            ->getQuery()
            ->getArrayResult();

        $trend = [];
        foreach (self::monthsBack($months) as [$monthStart, $monthEnd]) {
            $month = array_values(array_filter($rows, static fn (array $row): bool => ($row['occurredAt'] ?? null) instanceof \DateTimeInterface
                && $row['occurredAt'] >= $monthStart && $row['occurredAt'] <= $monthEnd));
            $countBySeverity = static fn (IncidentSeverity $severity): int => count(array_filter(
                $month,
                static fn (array $row): bool => ($row['severity'] instanceof IncidentSeverity
                    ? $row['severity']
                    : IncidentSeverity::tryFrom((string) $row['severity'])) === $severity,
            ));

            $trend[] = [
                'month' => $monthStart->format('M Y'),
                'low' => $countBySeverity(IncidentSeverity::Low),
                'medium' => $countBySeverity(IncidentSeverity::Medium),
                'high' => $countBySeverity(IncidentSeverity::High),
                'critical' => $countBySeverity(IncidentSeverity::Critical),
                'total' => count($month),
            ];
        }

        return $trend;
    }
    /**
     * The last $months calendar months, oldest first, as [first second, last second].
     * "first day of" keeps the 31st from skipping a month.
     *
     * @return list<array{0: \DateTimeImmutable, 1: \DateTimeImmutable}>
     */
    private static function monthsBack(int $months): array
    {
        $now = new \DateTimeImmutable('first day of this month 00:00');
        $list = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $start = $now->modify(sprintf('-%d months', $i));
            $list[] = [$start, $start->modify('last day of this month')->setTime(23, 59, 59)];
        }

        return $list;
    }
    // ========== Private Helper Methods ==========


    private function generateCSV(array $data): string
    {
        $output = Stream::open('php://temp', 'r+');

        foreach ($data as $row) {
            fputcsv($output, array_map([CsvSanitizer::class, 'sanitize'], $row), escape: '\\');
        }

        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);

        return $csv;
    }
}
