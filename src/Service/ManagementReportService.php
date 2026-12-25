<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\IncidentSeverity;
use App\Enum\IncidentStatus;
use App\Enum\RiskStatus;
use App\Enum\RiskTreatmentPlanStatus;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use App\Service\Tisax\TisaxReportSectionBuilder;
use App\Service\Kpi\KpiCatalog;
use DateTime;
use DateTimeImmutable;
use App\Entity\Tenant;
use App\Repository\AssetRepository;
use App\Repository\RiskRepository;
use App\Repository\ControlRepository;
use App\Repository\IncidentRepository;
use App\Repository\TrainingRepository;
use App\Repository\BusinessContinuityPlanRepository;
use App\Repository\BCExerciseRepository;
use App\Repository\BusinessProcessRepository;
use App\Repository\ComplianceFrameworkRepository;
use App\Repository\DataBreachRepository;
use App\Repository\RiskTreatmentPlanRepository;
use Symfony\Contracts\Translation\TranslatorInterface;
use App\Risk\RiskMatrixThresholds;

/**
 * Management Report Service
 *
 * Provides comprehensive management reporting data for executive dashboards,
 * risk management reports, BCM reports, compliance status, and more.
 *
 * Supports:
 * - Executive Dashboard summaries
 * - Risk Management Reports (Risk Register, Trends, Treatment Plans)
 * - BCM Reports (BC Plans, Exercises, BIA)
 * - Audit Management Reports
 * - Compliance Status Reports
 * - Asset Management Reports
 */
final class ManagementReportService
{
    /**
     * Rows a report lists in detail (risk register, plans, exercises, processes, assets, breaches).
     * The figures of a report are SQL aggregates over every row; only the listing is capped, and
     * `truncated` says so (Gate 101).
     */
    public const int DETAIL_LIMIT = 2000;

    public function __construct(
        private readonly AssetRepository $assetRepository,
        private readonly RiskRepository $riskRepository,
        private readonly ControlRepository $controlRepository,
        private readonly IncidentRepository $incidentRepository,
        private readonly TrainingRepository $trainingRepository,
        private readonly BusinessContinuityPlanRepository $bcPlanRepository,
        private readonly BCExerciseRepository $bcExerciseRepository,
        private readonly BusinessProcessRepository $businessProcessRepository,
        private readonly ComplianceFrameworkRepository $complianceFrameworkRepository,
        private readonly DataBreachRepository $dataBreachRepository,
        private readonly RiskTreatmentPlanRepository $riskTreatmentPlanRepository,
        private readonly DashboardStatisticsService $dashboardStatisticsService,
        private readonly KpiCatalog $kpiCatalog,
        private readonly TranslatorInterface $translator,
        private readonly ?TisaxReportSectionBuilder $tisaxReportSection = null,
    ) {
    }

    // ===================== EXECUTIVE DASHBOARD =====================

    /**
     * Get executive summary data for management dashboard
     *
     * @param ?\DateTimeInterface $from Optional start date filter (by creation date)
     * @param ?\DateTimeInterface $to Optional end date filter (by creation date)
     * @return array Executive summary with key metrics
     */
    public function getExecutiveSummary(?\DateTimeInterface $from = null, ?\DateTimeInterface $to = null): array
    {
        // Risk analysis: each risk in its own organisation's scale (ISO 27001 6.1.2 b), counted in SQL.
        $riskFigures = $this->riskFigures($this->riskQuery([], $from, $to));
        $controls = $this->controlCounts();

        // Incident analysis (last 12 months)
        $yearAgo = new DateTimeImmutable('-12 months');
        $recentIncidents = $this->countOf($this->incidentRepository, 'e.detectedAt >= :yearAgo', ['yearAgo' => $yearAgo]);
        $openIncidents = $this->countOf($this->incidentRepository, 'e.detectedAt >= :yearAgo AND e.status IN (:open)', [
            'yearAgo' => $yearAgo,
            'open' => [IncidentStatus::Reported->value, IncidentStatus::InInvestigation->value, IncidentStatus::InResolution->value],
        ]);

        // Compliance calculation (implemented / applicable to match getComplianceStatusReport)
        // Whole percent like the board dashboard (DashboardStatisticsService): one figure, one rounding.
        $compliancePercentage = $controls['applicable'] > 0
            ? (int) round(($controls['implemented'] / $controls['applicable']) * 100)
            : 0;

        // Same tenant-scoped source and calendar-year definition as the audit KPI.
        $audits = $this->dashboardStatisticsService->auditsFor(null);

        return [
            'generated_at' => new DateTime(),
            'summary' => [
                'total_assets' => $this->assetRepository->count([]),
                'total_risks' => $riskFigures['total'],
                'total_controls' => $controls['total'],
                'compliance_percentage' => $compliancePercentage,
            ],
            'risk_distribution' => $riskFigures['levels'],
            'control_status' => [
                'implemented' => $controls['implemented'],
                'in_progress' => $controls['in_progress'],
                'not_started' => $controls['total'] - $controls['implemented'] - $controls['in_progress'],
            ],
            'incident_summary' => [
                'total_12_months' => $recentIncidents,
                'open' => $openIncidents,
                'resolved' => $recentIncidents - $openIncidents,
            ],
            'audit_summary' => [
                'total_audits' => count($audits),
                'completed_this_year' => \App\Service\Audit\AuditProgramFigures::completedInYear($audits),
            ],
            'training_summary' => [
                'total_trainings' => $this->trainingRepository->count([]),
            ],
        ];
    }

    // ===================== RISK MANAGEMENT REPORTS =====================

    /**
     * Get comprehensive risk management report data
     *
     * @param array $filters Optional filters (status, category, owner)
     * @param ?\DateTimeInterface $from Optional start date filter (by creation date)
     * @param ?\DateTimeInterface $to Optional end date filter (by creation date)
     * @return array Risk management report data
     */
    public function getRiskManagementReport(array $filters = [], ?\DateTimeInterface $from = null, ?\DateTimeInterface $to = null): array
    {
        $query = $this->riskQuery($filters, $from, $to);

        // Figures: SQL aggregates over every matching risk.
        $figures = $this->riskFigures($query);

        // Listing: the highest-rated risks first, capped.
        $risks = (clone $query)
            ->addSelect('(COALESCE(r.probability, 0) * COALESCE(r.impact, 0)) AS HIDDEN score')
            ->orderBy('score', \SortDirection::Descending)
            ->addOrderBy('r.id', \SortDirection::Ascending)
            ->setMaxResults(self::DETAIL_LIMIT)
            ->getQuery()->getResult();

        // Group by category
        $byCategory = [];
        foreach ($risks as $risk) {
            $category = $risk->getCategory() ?? 'Uncategorized';
            $byCategory[$category][] = $risk;
        }

        // Group by risk level
        $byLevel = [
            'critical' => [],
            'high' => [],
            'medium' => [],
            'low' => [],
        ];
        foreach ($risks as $risk) {
            $byLevel[RiskMatrixThresholds::classify($risk->getRiskScore(), $risk->getTenant())][] = $risk;
        }

        return [
            'generated_at' => new DateTime(),
            'total_risks' => $figures['total'],
            'truncated' => $figures['total'] > count($risks),
            'risks' => $risks,
            'by_category' => $byCategory,
            'by_level' => $byLevel,
            'level_counts' => $figures['levels'],
            'treatment_plans' => $this->treatmentPlanCounts(),
            'average_risk_score' => $figures['total'] > 0
                ? round($figures['score_sum'] / $figures['total'], 2)
                : 0,
        ];
    }

    /**
     * Get risk trend data for the last N months
     *
     * Shows cumulative risk posture at each month-end: how many risks existed
     * (created before month-end) and how many of those were high/critical.
     * Also includes new_risks as a supplementary metric.
     *
     * @param int $months Number of months to analyze
     * @return array Monthly risk trend data with cumulative posture
     */
    public function getRiskTrendData(int $months = 12): array
    {
        $trends = [];
        $now = new DateTimeImmutable();

        for ($i = $months - 1; $i >= 0; $i--) {
            $monthStart = $now->modify("-{$i} months")->modify('first day of this month')->setTime(0, 0);
            $monthEnd = $monthStart->modify('last day of this month')->setTime(23, 59, 59);

            // Cumulative: risks that EXISTED at month-end (created before it); closed risks no
            // longer represent active exposure.
            $existing = $this->riskRepository->createQueryBuilder('r')
                ->where('r.createdAt <= :monthEnd')
                ->andWhere('(r.status IS NULL OR r.status != :closed)')
                ->setParameter('monthEnd', $monthEnd, Types::DATETIME_IMMUTABLE)
                ->setParameter('closed', RiskStatus::Closed);
            $existingAtMonthEnd = 0;
            $highCriticalAtMonthEnd = 0;
            foreach ($this->riskGroups($existing) as $group) {
                $existingAtMonthEnd += $group['n'];
                if ($group['score'] >= RiskMatrixThresholds::highMin($group['tenant'])) {
                    $highCriticalAtMonthEnd += $group['n'];
                }
            }

            // New: created within this specific month (any status)
            $newInMonth = $this->countOf(
                $this->riskRepository,
                'e.createdAt >= :monthStart AND e.createdAt <= :monthEnd',
                ['monthStart' => $monthStart, 'monthEnd' => $monthEnd],
            );

            $trends[] = [
                'month' => $monthStart->format('Y-m'),
                'month_name' => $monthStart->format('M Y'),
                'total' => $existingAtMonthEnd,
                'high_critical' => $highCriticalAtMonthEnd,
                'new_risks' => $newInMonth,
            ];
        }

        return $trends;
    }

    // ===================== BCM REPORTS =====================

    /**
     * Get Business Continuity Management report data
     *
     * @return array BCM report data
     */
    public function getBCMReport(): array
    {
        $planStatus = $this->countsBy($this->bcPlanRepository, 'status');
        $bcPlans = $this->bcPlanRepository->findBy([], ['id' => 'ASC'], self::DETAIL_LIMIT);
        $exercises = $this->bcExerciseRepository->findBy([], ['id' => 'ASC'], self::DETAIL_LIMIT);
        $processes = $this->businessProcessRepository->findBy([], ['id' => 'ASC'], self::DETAIL_LIMIT);

        // Exercise analysis (last 12 months)
        $yearAgo = new DateTimeImmutable('-12 months');
        $totalExercises = $this->countOf($this->bcExerciseRepository);
        $recentExercises = $this->countOf($this->bcExerciseRepository, 'e.exerciseDate >= :yearAgo', ['yearAgo' => $yearAgo]);

        // Process criticality analysis
        $totalProcesses = $this->countOf($this->businessProcessRepository);
        $criticalProcesses = $this->countOf($this->businessProcessRepository, 'e.criticality IN (:levels)', ['levels' => ['critical', 'high']]);

        return [
            'generated_at' => new DateTime(),
            'bc_plans' => [
                'total' => array_sum($planStatus),
                'active' => ($planStatus['active'] ?? 0) + ($planStatus['approved'] ?? 0),
                'draft' => $planStatus['draft'] ?? 0,
                'review' => $planStatus['review'] ?? 0,
                'plans' => $bcPlans,
            ],
            'exercises' => [
                'total' => $totalExercises,
                'last_12_months' => $recentExercises,
                'exercises' => $exercises,
            ],
            'business_processes' => [
                'total' => $totalProcesses,
                'critical' => $criticalProcesses,
                'processes' => $processes,
            ],
            'truncated' => count($bcPlans) < array_sum($planStatus)
                || count($exercises) < $totalExercises
                || count($processes) < $totalProcesses,
        ];
    }

    /**
     * Get Business Impact Analysis (BIA) summary
     *
     * @return array BIA summary data
     */
    public function getBIASummary(): array
    {
        $total = $this->countOf($this->businessProcessRepository);
        $byLevel = $this->countsBy($this->businessProcessRepository, 'criticality');

        // Group by criticality (no level = medium; unknown levels are not listed)
        $byCriticality = ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0];
        foreach ($byLevel as $level => $n) {
            $level = $level === '' ? 'medium' : $level;
            if (isset($byCriticality[$level])) {
                $byCriticality[$level] += $n;
            }
        }

        // RTO/RPO analysis
        $withRto = $this->countOf($this->businessProcessRepository, 'e.rto IS NOT NULL');
        $withRpo = $this->countOf($this->businessProcessRepository, 'e.rpo IS NOT NULL');

        return [
            'generated_at' => new DateTime(),
            'total_processes' => $total,
            'by_criticality' => $byCriticality,
            'rto_defined' => $withRto,
            'rpo_defined' => $withRpo,
            'coverage' => $total > 0
                ? round(($withRto / $total) * 100, 1)
                : 0,
        ];
    }

    // ===================== COMPLIANCE REPORTS =====================

    /**
     * Get compliance status report across all frameworks
     *
     * @param ?\DateTimeInterface $from Optional start date filter
     * @param ?\DateTimeInterface $to Optional end date filter
     * @return array Compliance status data
     */
    public function getComplianceStatusReport(?\DateTimeInterface $from = null, ?\DateTimeInterface $to = null): array
    {
        // @bounded-load: global catalogue of compliance frameworks (a few dozen rows)
        $frameworks = $this->complianceFrameworkRepository->findAll();
        $controls = $this->controlCounts();

        // Framework compliance summary
        $frameworkStatus = [];
        foreach ($frameworks as $framework) {
            $frameworkStatus[] = [
                'name' => $framework->getName(),
                'code' => $framework->getCode(),
                'active' => $framework->isActive(),
            ];
        }

        return [
            'generated_at' => new DateTime(),
            'overall_compliance' => $controls['applicable'] > 0
                ? round(($controls['implemented'] / $controls['applicable']) * 100, 1)
                : 0,
            'controls' => [
                'total' => $controls['total'],
                'applicable' => $controls['applicable'],
                'implemented' => $controls['implemented'],
                'not_applicable' => $controls['total'] - $controls['applicable'],
            ],
            'frameworks' => $frameworkStatus,
            'active_frameworks' => count(array_filter($frameworks, fn ($f): bool => $f->isActive())),
        ];
    }

    // ===================== AUDIT REPORTS =====================

    /** Audit management report data — an explicit $tenant scopes it (management-review auto-collect). */
    public function getAuditManagementReport(?Tenant $tenant = null): array
    {
        $audits = $this->dashboardStatisticsService->auditsFor($tenant); // same tenant-scoped source as the audit KPI

        // Group by status
        $byStatus = ['planned' => [], 'in_progress' => [], 'completed' => [], 'cancelled' => []];

        foreach ($audits as $audit) {
            $status = $audit->getStatus() ?? 'planned';
            if (isset($byStatus[$status])) {
                $byStatus[$status][] = $audit;
            }
        }

        // Audits with activity this year: actual date (conducted), else planned date
        $thisYear = (new DateTime())->format('Y');
        $auditsThisYear = array_filter($audits, function ($a) use ($thisYear): bool {
            $date = $a->getActualDate() ?? $a->getPlannedDate();
            return $date !== null && $date->format('Y') === $thisYear;
        });

        // Management reviews
        $reviews = $this->dashboardStatisticsService->managementReviewsFor($tenant);
        $thisYearReviews = array_filter($reviews, function ($r) use ($thisYear): bool {
            $date = $r->getReviewDate();
            return $date !== null && $date->format('Y') === $thisYear;
        });

        return [
            'generated_at' => new DateTime(),
            // total/open findings + planned/completed audits (this year) — read by ManagementReviewAutoCollector
            ...\App\Service\Audit\AuditFindingBacklog::count($audits),
            ...\App\Service\Audit\AuditProgramFigures::calendarYear($audits),
            'audits' => [
                'total' => count($audits),
                'with_activity_this_year' => count($auditsThisYear), // conducted (else planned) this year
                'by_status' => [
                    'planned' => count($byStatus['planned']),
                    'in_progress' => count($byStatus['in_progress']),
                    'completed' => count($byStatus['completed']),
                    'cancelled' => count($byStatus['cancelled']),
                ],
            ],
            'management_reviews' => [
                'total' => count($reviews),
                'this_year' => count($thisYearReviews),
            ],
        ];
    }

    // ===================== ASSET REPORTS =====================

    /**
     * Get asset management report data
     *
     * @return array Asset management data
     */
    public function getAssetManagementReport(): array
    {
        $assets = $this->assetRepository->findBy([], ['id' => 'ASC'], self::DETAIL_LIMIT);

        // Group by type / classification (SQL counts over every asset)
        $byType = [];
        foreach ($this->countsBy($this->assetRepository, 'assetType') as $type => $n) {
            $key = $type === '' ? 'Other' : $type;
            $byType[$key] = ($byType[$key] ?? 0) + $n;
        }
        $byClassification = [];
        foreach ($this->countsBy($this->assetRepository, 'dataClassification') as $classification => $n) {
            $key = $classification === '' ? 'Unclassified' : $classification;
            $byClassification[$key] = ($byClassification[$key] ?? 0) + $n;
        }
        $total = array_sum($byType);

        return [
            'generated_at' => new DateTime(),
            'total_assets' => $total,
            'truncated' => count($assets) < $total,
            'by_type' => $byType,
            'by_classification' => $byClassification,
            'assets' => $assets,
        ];
    }

    // ===================== DATA BREACH / GDPR REPORTS =====================

    /**
     * Get data breach summary report
     *
     * @return array Data breach report data
     */
    public function getDataBreachReport(): array
    {
        $breaches = $this->dataBreachRepository->findBy([], ['id' => 'ASC'], self::DETAIL_LIMIT);
        $total = $this->countOf($this->dataBreachRepository);

        // Group by severity (no severity = medium)
        $bySeverity = ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0];
        foreach ($this->countsBy($this->dataBreachRepository, 'severity') as $severity => $n) {
            $severity = $severity === '' ? 'medium' : $severity;
            if (isset($bySeverity[$severity])) {
                $bySeverity[$severity] += $n;
            }
        }

        // Notification status
        $notified = $this->countOf($this->dataBreachRepository, 'e.requiresAuthorityNotification = true AND e.supervisoryAuthorityNotifiedAt IS NOT NULL');
        $pendingNotification = $this->countOf($this->dataBreachRepository, 'e.requiresAuthorityNotification = true AND e.supervisoryAuthorityNotifiedAt IS NULL');

        // This year's breaches
        $yearStart = new DateTimeImmutable('first day of January this year 00:00:00');
        $breachesThisYear = $this->countOf($this->dataBreachRepository, 'e.detectedAt >= :from AND e.detectedAt < :to', [
            'from' => $yearStart,
            'to' => $yearStart->modify('+1 year'),
        ]);

        return [
            'generated_at' => new DateTime(),
            'total_breaches' => $total,
            'truncated' => count($breaches) < $total,
            'this_year' => $breachesThisYear,
            'by_severity' => $bySeverity,
            'notification_status' => [
                'notified' => $notified,
                'pending' => $pendingNotification,
            ],
            'breaches' => $breaches,
        ];
    }

    // ===================== TREND ANALYSIS =====================

    /**
     * Get incident trend data for the last N months
     *
     * @param int $months Number of months to analyze
     * @return array Monthly incident trend data
     */
    public function getIncidentTrendData(int $months = 12): array
    {
        $trends = [];
        $now = new DateTime();
        $highSeverity = [IncidentSeverity::High->value, IncidentSeverity::Critical->value];

        for ($i = $months - 1; $i >= 0; $i--) {
            $monthStart = (clone $now)->modify("-{$i} months")->modify('first day of this month')->setTime(0, 0);
            $monthEnd = (clone $monthStart)->modify('last day of this month')->setTime(23, 59, 59);
            $inMonth = 'e.detectedAt >= :monthStart AND e.detectedAt <= :monthEnd';
            $params = ['monthStart' => $monthStart, 'monthEnd' => $monthEnd];

            $trends[] = [
                'month' => $monthStart->format('Y-m'),
                'month_name' => $monthStart->format('M Y'),
                'total' => $this->countOf($this->incidentRepository, $inMonth, $params),
                'high_critical' => $this->countOf($this->incidentRepository, $inMonth . ' AND e.severity IN (:severities)', $params + ['severities' => $highSeverity]),
            ];
        }

        return $trends;
    }

    // ===================== REPORT METADATA =====================

    /**
     * Get available report categories
     *
     * @return array Report categories with metadata
     */
    public function getReportCategories(): array
    {
        return [
            'executive' => [
                'key' => 'executive',
                'name' => 'Executive Summary',
                'name_de' => 'Executive Summary',
                'icon' => 'nav-speedometer',
                'color' => 'primary',
                'reports' => [
                    ['key' => 'executive_summary', 'name' => 'Executive Dashboard', 'name_de' => 'Executive Dashboard'],
                    ['key' => 'kpi_overview', 'name' => 'KPI Overview', 'name_de' => 'KPI-Übersicht'],
                    ['key' => 'management_kpis', 'name' => 'Management KPIs', 'name_de' => 'Management-Kennzahlen'],
                ],
            ],
            'risk' => [
                'key' => 'risk',
                'name' => 'Risk Management',
                'name_de' => 'Risikomanagement',
                'icon' => 'nav-exclamation-triangle',
                'color' => 'danger',
                'reports' => [
                    ['key' => 'risk_register', 'name' => 'Risk Register', 'name_de' => 'Risikoregister'],
                    ['key' => 'risk_trends', 'name' => 'Risk Trends', 'name_de' => 'Risikotrends'],
                    ['key' => 'treatment_plans', 'name' => 'Treatment Plans', 'name_de' => 'Behandlungspläne'],
                ],
            ],
            'bcm' => [
                'key' => 'bcm',
                'name' => 'Business Continuity',
                'name_de' => 'Business Continuity',
                'icon' => 'nav-shield-check',
                'color' => 'success',
                'reports' => [
                    ['key' => 'bc_plans', 'name' => 'BC Plans Overview', 'name_de' => 'BC-Pläne Übersicht'],
                    ['key' => 'bc_exercises', 'name' => 'BC Exercises', 'name_de' => 'BC-Übungen'],
                    ['key' => 'bia_summary', 'name' => 'BIA Summary', 'name_de' => 'BIA-Zusammenfassung'],
                ],
            ],
            'compliance' => [
                'key' => 'compliance',
                'name' => 'Compliance',
                'name_de' => 'Compliance',
                'icon' => 'nav-clipboard-check',
                'color' => 'info',
                'reports' => [
                    ['key' => 'compliance_status', 'name' => 'Compliance Status', 'name_de' => 'Compliance-Status'],
                    ['key' => 'soa_report', 'name' => 'Statement of Applicability', 'name_de' => 'Statement of Applicability'],
                ],
            ],
            'audit' => [
                'key' => 'audit',
                'name' => 'Audit Management',
                'name_de' => 'Audit-Management',
                'icon' => 'ui-search',
                'color' => 'warning',
                'reports' => [
                    ['key' => 'audit_summary', 'name' => 'Audit Summary', 'name_de' => 'Audit-Zusammenfassung'],
                    ['key' => 'management_reviews', 'name' => 'Management Reviews', 'name_de' => 'Managementbewertungen'],
                ],
            ],
            'assets' => [
                'key' => 'assets',
                'name' => 'Asset Management',
                'name_de' => 'Asset-Management',
                'icon' => 'asset-server',
                'color' => 'secondary',
                'reports' => [
                    ['key' => 'asset_inventory', 'name' => 'Asset Inventory', 'name_de' => 'Asset-Inventar'],
                ],
            ],
            'gdpr' => [
                'key' => 'gdpr',
                'name' => 'Data Protection (GDPR)',
                'name_de' => 'Datenschutz (DSGVO)',
                'icon' => 'nav-shield-lock',
                'color' => 'dark',
                'reports' => [
                    ['key' => 'data_breach_summary', 'name' => 'Data Breach Summary', 'name_de' => 'Datenpannen-Übersicht'],
                ],
            ],
        ];
    }

    // ===================== MANAGEMENT KPIs =====================

    /**
     * Get module-aware management KPIs for reports
     *
     * Returns translated KPIs with their current values, status, and trends.
     * Suitable for inclusion in management reports and executive summaries.
     *
     * @param string $locale The locale for translations (de, en)
     * @return array Translated management KPIs grouped by category
     */
    public function getManagementKPIs(string $locale = 'de'): array
    {
        $rawKpis = $this->kpiCatalog->managementKpis();
        $translatedKpis = [];

        // Category translations
        $categoryTranslations = [
            'core' => $this->translator->trans('dashboard.management_kpis.core.title', [], 'dashboard', $locale),
            'risk_management' => $this->translator->trans('dashboard.management_kpis.risk_management.title', [], 'dashboard', $locale),
            'asset_management' => $this->translator->trans('dashboard.management_kpis.asset_management.title', [], 'dashboard', $locale),
            'incident_management' => $this->translator->trans('dashboard.management_kpis.incident_management.title', [], 'dashboard', $locale),
            'business_continuity' => $this->translator->trans('dashboard.management_kpis.business_continuity.title', [], 'dashboard', $locale),
            'training' => $this->translator->trans('dashboard.management_kpis.training.title', [], 'dashboard', $locale),
            'audits' => $this->translator->trans('dashboard.management_kpis.audits.title', [], 'dashboard', $locale),
            'supplier_management' => $this->translator->trans('dashboard.management_kpis.supplier_management.title', [], 'dashboard', $locale),
            'documentation' => $this->translator->trans('dashboard.management_kpis.documentation.title', [], 'dashboard', $locale),
            'risk_finance' => $this->translator->trans('dashboard.management_kpis.risk_finance.title', [], 'dashboard', $locale),
            'locations' => $this->translator->trans('dashboard.management_kpis.locations.title', [], 'dashboard', $locale),
            'efficiency' => $this->translator->trans('dashboard.management_kpis.efficiency.title', [], 'dashboard', $locale),
        ];

        // Status translations
        $statusTranslations = [
            'good' => $this->translator->trans('dashboard.management_kpis.status.good', [], 'dashboard', $locale),
            'warning' => $this->translator->trans('dashboard.management_kpis.status.warning', [], 'dashboard', $locale),
            'danger' => $this->translator->trans('dashboard.management_kpis.status.danger', [], 'dashboard', $locale),
            'info' => $this->translator->trans('dashboard.management_kpis.status.info', [], 'dashboard', $locale),
        ];

        foreach ($rawKpis as $category => $kpis) {
            if ($category === 'active_modules') {
                continue; // Skip metadata
            }

            if (!is_array($kpis)) {
                continue;
            }

            $translatedCategory = [
                'key' => $category,
                'name' => $categoryTranslations[$category] ?? ucfirst(str_replace('_', ' ', $category)),
                'kpis' => [],
            ];

            foreach ($kpis as $key => $kpi) {
                if (!is_array($kpi)) {
                    continue;
                }

                $translatedCategory['kpis'][] = [
                    'key' => $key,
                    'label' => $this->translator->trans('dashboard.kpi.' . $key, [], 'dashboard', $locale),
                    'value' => $kpi['value'] ?? 0,
                    'unit' => $kpi['unit'] ?? '',
                    'status' => $kpi['status'] ?? 'info',
                    'status_label' => $statusTranslations[$kpi['status'] ?? 'info'] ?? $kpi['status'],
                    'details' => $kpi['details'] ?? null,
                ];
            }

            if (!empty($translatedCategory['kpis'])) {
                $translatedKpis[] = $translatedCategory;
            }
        }

        return [
            'generated_at' => new DateTime(),
            'locale' => $locale,
            'categories' => $translatedKpis,
            'active_modules' => $rawKpis['active_modules'] ?? [],
        ];
    }

    // ===================== MANAGEMENT REVIEW OUTPUT (ISO 27001 Clause 9.3) =====================

    /**
     * Get Management Review Output data per ISO 27001:2022 Clause 9.3
     *
     * Aggregates all required inputs for a management review:
     * - Status of actions from previous reviews
     * - Changes in internal/external issues (risk landscape)
     * - Performance information (KPIs, nonconformities, audit results)
     * - Feedback from interested parties
     * - Risk assessment/treatment results
     * - Opportunities for improvement
     *
     * @param string $locale The locale for KPI translations
     * @return array Complete management review output data
     */
    public function getManagementReviewReport(string $locale = 'en', ?Tenant $tenant = null): array
    {
        $executiveSummary = $this->getExecutiveSummary();
        $riskReport = $this->getRiskManagementReport();
        $auditReport = $this->getAuditManagementReport($tenant);
        $complianceReport = $this->getComplianceStatusReport();
        $kpiSummary = $this->getKPISummaryForReport($locale);

        // Treatment plan data
        $treatmentPlans = $this->treatmentPlanCounts();

        // TISAX per-tier breakdown for PDF report (null when module/framework/data missing)
        $tisaxSection = $this->tisaxReportSection?->build();

        return [
            'generated_at' => new DateTime(),
            'executive_data' => $executiveSummary,
            'risk_data' => $riskReport,
            'audit_data' => $auditReport,
            'compliance_data' => $complianceReport,
            'kpi_summary' => $kpiSummary['summary_kpis'] ?? [],
            'treatment_data' => $treatmentPlans,
            'tisax_section' => $tisaxSection,
        ];
    }

    // ===================== DATE RANGE FILTERING =====================

    // ===================== SQL AGGREGATES =====================

    /**
     * @param array<string, mixed> $params
     * @param EntityRepository<covariant object> $repository
     */
    private function countOf(EntityRepository $repository, string $where = '', array $params = []): int
    {
        $qb = $repository->createQueryBuilder('e')->select('COUNT(e.id)');
        if ($where !== '') {
            $qb->where($where);
            foreach ($params as $name => $value) {
                $qb->setParameter($name, $value, match (true) {
                    $value instanceof DateTimeImmutable => Types::DATETIME_IMMUTABLE,
                    $value instanceof \DateTime => Types::DATETIME_MUTABLE,
                    default => null,
                });
            }
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * Row counts per value of a string column; no value is the key ''.
     *
     * @return array<string, int>
     * @param EntityRepository<covariant object> $repository
     */
    private function countsBy(EntityRepository $repository, string $field): array
    {
        $rows = $repository->createQueryBuilder('e')
            ->select("e.$field AS v", 'COUNT(e.id) AS n')
            ->groupBy("e.$field")
            ->getQuery()->getArrayResult();
        $counts = [];
        foreach ($rows as $row) {
            $key = (string) ($row['v'] ?? '');
            $counts[$key] = ($counts[$key] ?? 0) + (int) $row['n'];
        }

        return $counts;
    }

    /** @return array{total: int, implemented: int, in_progress: int, applicable: int} */
    private function controlCounts(): array
    {
        $row = $this->controlRepository->createQueryBuilder('c')
            ->select(
                'COUNT(c.id) AS total',
                "SUM(CASE WHEN c.implementationStatus = 'implemented' THEN 1 ELSE 0 END) AS implemented",
                "SUM(CASE WHEN c.implementationStatus = 'in_progress' THEN 1 ELSE 0 END) AS in_progress",
                'SUM(CASE WHEN c.applicable = true THEN 1 ELSE 0 END) AS applicable',
            )
            ->getQuery()->getSingleResult();

        return [
            'total' => (int) $row['total'],
            'implemented' => (int) $row['implemented'],
            'in_progress' => (int) $row['in_progress'],
            'applicable' => (int) $row['applicable'],
        ];
    }

    /** @return array{total: int, active: int, overdue: int} */
    private function treatmentPlanCounts(): array
    {
        $repository = $this->riskTreatmentPlanRepository;

        return [
            'total' => $this->countOf($repository),
            'active' => $this->countOf($repository, 'e.status = :s', ['s' => RiskTreatmentPlanStatus::InProgress->value]),
            'overdue' => $this->countOf(
                $repository,
                'e.targetCompletionDate IS NOT NULL AND e.targetCompletionDate < :now AND e.status != :done',
                ['now' => new DateTime(), 'done' => RiskTreatmentPlanStatus::Completed->value],
            ),
        ];
    }

    /**
     * Risks matching the report filters (creation date range, status, category).
     *
     * @param array<string, mixed> $filters
     */
    private function riskQuery(array $filters, ?\DateTimeInterface $from, ?\DateTimeInterface $to): QueryBuilder
    {
        $qb = $this->riskRepository->createQueryBuilder('r');
        // A risk without creation date passes the date range, as before.
        if ($from !== null) {
            $qb->andWhere('(r.createdAt IS NULL OR r.createdAt >= :from)')->setParameter('from', DateTimeImmutable::createFromInterface($from), Types::DATETIME_IMMUTABLE);
        }
        if ($to !== null) {
            $qb->andWhere('(r.createdAt IS NULL OR r.createdAt <= :to)')
                ->setParameter('to', DateTimeImmutable::createFromInterface($to)->setTime(23, 59, 59), Types::DATETIME_IMMUTABLE);
        }
        if (!empty($filters['status'])) {
            // Accept the enum or its backing value (e.g. a query parameter).
            $status = $filters['status'] instanceof RiskStatus
                ? $filters['status']
                : RiskStatus::tryFrom((string) $filters['status']);
            if ($status === null) {
                $qb->andWhere('1 = 0');
            } else {
                $qb->andWhere('r.status = :status')->setParameter('status', $status);
            }
        }
        if (!empty($filters['category'])) {
            $qb->andWhere('r.category = :category')->setParameter('category', $filters['category']);
        }

        return $qb;
    }

    /**
     * Risks of the query grouped by organisation and rating (the band edges are the organisation's,
     * so the band is decided per group in PHP; the counting is SQL).
     *
     * @return list<array{tenant: ?Tenant, score: int, n: int}>
     */
    private function riskGroups(QueryBuilder $query): array
    {
        $qb = (clone $query)
            ->select('IDENTITY(r.tenant) AS tid', 'r.probability AS p', 'r.impact AS i', 'COUNT(r.id) AS n')
            ->groupBy('r.tenant, r.probability, r.impact');
        $em = $qb->getEntityManager();

        $groups = [];
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $groups[] = [
                'tenant' => $row['tid'] !== null ? $em->getReference(Tenant::class, $row['tid']) : null,
                'score' => ((int) $row['p']) * ((int) $row['i']),
                'n' => (int) $row['n'],
            ];
        }

        return $groups;
    }

    /** @return array{total: int, score_sum: int, levels: array{critical: int, high: int, medium: int, low: int}} */
    private function riskFigures(QueryBuilder $query): array
    {
        $levels = ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0];
        $total = 0;
        $scoreSum = 0;
        foreach ($this->riskGroups($query) as $group) {
            $levels[RiskMatrixThresholds::classify($group['score'], $group['tenant'])] += $group['n'];
            $total += $group['n'];
            $scoreSum += $group['score'] * $group['n'];
        }

        return ['total' => $total, 'score_sum' => $scoreSum, 'levels' => $levels];
    }

    /**
     * Get KPI summary for executive report (single-page format)
     *
     * Returns a condensed KPI summary suitable for the first page of an executive report.
     *
     * @param string $locale The locale for translations
     * @return array Summary KPIs
     */
    public function getKPISummaryForReport(string $locale = 'de'): array
    {
        $kpis = $this->getManagementKPIs($locale);

        // Extract key metrics for executive summary
        $summaryKpis = [];

        foreach ($kpis['categories'] as $category) {
            foreach ($category['kpis'] as $kpi) {
                // Include critical KPIs in summary
                if (in_array($kpi['key'], [
                    'control_compliance',
                    'high_risks',
                    'critical_risks',
                    'open_incidents',
                    'overdue_treatments',
                    'training_completion_rate',
                    'bia_coverage',
                    'risk_exposure_eur',
                ])) {
                    $summaryKpis[] = [
                        'category' => $category['name'],
                        'label' => $kpi['label'],
                        'value' => $kpi['unit'] === '€'
                            ? number_format((float) $kpi['value'], 0, ...($locale === 'de' ? [',', '.'] : ['.', ','])) . ' €'
                            : $kpi['value'] . $kpi['unit'],
                        'status' => $kpi['status'],
                        'status_label' => $kpi['status_label'],
                    ];
                }
            }
        }

        return [
            'generated_at' => new DateTime(),
            'summary_kpis' => $summaryKpis,
            'full_kpis' => $kpis,
        ];
    }
}
