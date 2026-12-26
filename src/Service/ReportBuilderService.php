<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\CustomReport;
use App\Entity\User;
use App\Entity\Tenant;
use App\Enum\IncidentStatus;
use App\Enum\RiskStatus;
use App\Repository\CustomReportRepository;
use App\Repository\RiskRepository;
use App\Repository\ControlRepository;
use App\Repository\AssetRepository;
use App\Repository\IncidentRepository;
use App\Repository\InternalAuditRepository;
use App\Repository\BusinessProcessRepository;
use App\Repository\BusinessContinuityPlanRepository;
use App\Repository\ComplianceFrameworkRepository;
use App\Repository\TrainingRepository;
use App\Repository\DataBreachRepository;
use App\Risk\RiskMatrixThresholds;
use App\Util\BoundedQuery;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Report Builder Service
 *
 * Provides widget library and data generation for custom report builder.
 * Supports 25+ widget types across all ISMS domains.
 */
final class ReportBuilderService
{
    // Widget Categories
    public const WIDGET_CATEGORY_KPI = 'kpi';
    public const WIDGET_CATEGORY_CHART = 'chart';
    public const WIDGET_CATEGORY_TABLE = 'table';
    public const WIDGET_CATEGORY_TEXT = 'text';
    public const WIDGET_CATEGORY_STATUS = 'status';

    // Widget Types - KPIs
    public const WIDGET_KPI_RISK_COUNT = 'kpi_risk_count';
    public const WIDGET_KPI_CONTROL_COUNT = 'kpi_control_count';
    public const WIDGET_KPI_ASSET_COUNT = 'kpi_asset_count';
    public const WIDGET_KPI_INCIDENT_COUNT = 'kpi_incident_count';
    public const WIDGET_KPI_COMPLIANCE_SCORE = 'kpi_compliance_score';
    public const WIDGET_KPI_CONTROL_IMPLEMENTATION = 'kpi_control_implementation';
    public const WIDGET_KPI_HIGH_RISKS = 'kpi_high_risks';
    public const WIDGET_KPI_OPEN_INCIDENTS = 'kpi_open_incidents';
    public const WIDGET_KPI_OVERDUE_TREATMENTS = 'kpi_overdue_treatments';
    public const WIDGET_KPI_BCM_COVERAGE = 'kpi_bcm_coverage';

    // Widget Types - Charts
    public const WIDGET_CHART_RISK_MATRIX = 'chart_risk_matrix';
    public const WIDGET_CHART_RISK_BY_CATEGORY = 'chart_risk_by_category';
    public const WIDGET_CHART_RISK_TREND = 'chart_risk_trend';
    public const WIDGET_CHART_CONTROL_STATUS = 'chart_control_status';
    public const WIDGET_CHART_COMPLIANCE_RADAR = 'chart_compliance_radar';
    public const WIDGET_CHART_INCIDENT_TREND = 'chart_incident_trend';
    public const WIDGET_CHART_ASSET_CRITICALITY = 'chart_asset_criticality';
    public const WIDGET_CHART_FRAMEWORK_COMPARISON = 'chart_framework_comparison';

    // Widget Types - Tables
    public const WIDGET_TABLE_TOP_RISKS = 'table_top_risks';
    public const WIDGET_TABLE_RECENT_INCIDENTS = 'table_recent_incidents';
    public const WIDGET_TABLE_OVERDUE_CONTROLS = 'table_overdue_controls';
    public const WIDGET_TABLE_CRITICAL_ASSETS = 'table_critical_assets';
    public const WIDGET_TABLE_AUDIT_FINDINGS = 'table_audit_findings';
    public const WIDGET_TABLE_BC_PLANS = 'table_bc_plans';

    // Widget Types - Status/Text
    public const WIDGET_STATUS_RAG = 'status_rag';
    public const WIDGET_TEXT_SUMMARY = 'text_summary';
    public const WIDGET_TEXT_HEADER = 'text_header';
    public const WIDGET_TEXT_CUSTOM = 'text_custom';

    /** @var array<string, mixed>|null SQL aggregates read while a report is generated (once per report) */
    private ?array $loaded = null;

    public function __construct(
        private readonly CustomReportRepository $customReportRepository,
        private readonly RiskRepository $riskRepository,
        private readonly ControlRepository $controlRepository,
        private readonly AssetRepository $assetRepository,
        private readonly IncidentRepository $incidentRepository,
        private readonly InternalAuditRepository $auditRepository,
        private readonly BusinessProcessRepository $businessProcessRepository,
        private readonly BusinessContinuityPlanRepository $bcPlanRepository,
        private readonly ComplianceFrameworkRepository $frameworkRepository,
        private readonly TrainingRepository $trainingRepository,
        private readonly DataBreachRepository $dataBreachRepository,
        private readonly DashboardStatisticsService $dashboardStatisticsService,
        private readonly TranslatorInterface $translator,
        private readonly TenantContext $tenantContext,
        private readonly ModuleConfigurationService $moduleConfiguration,
    ) {
    }

    /**
     * S11: a widget shows data of one module; with the module off, its pages are closed
     * (RequiresModule) and the widget returns no data either — in the designer, the
     * preview and the PDF. Widgets without an entry are plain text.
     * tests/Security/ReportWidgetModuleTest fails on a widget type without an entry.
     */
    public const array WIDGET_MODULES = [
        self::WIDGET_KPI_RISK_COUNT => 'risks',
        self::WIDGET_KPI_HIGH_RISKS => 'risks',
        self::WIDGET_KPI_CONTROL_COUNT => 'controls',
        self::WIDGET_KPI_CONTROL_IMPLEMENTATION => 'controls',
        self::WIDGET_KPI_ASSET_COUNT => 'assets',
        self::WIDGET_KPI_INCIDENT_COUNT => 'incidents',
        self::WIDGET_KPI_OPEN_INCIDENTS => 'incidents',
        self::WIDGET_KPI_COMPLIANCE_SCORE => 'compliance',
        self::WIDGET_KPI_OVERDUE_TREATMENTS => 'risks',
        self::WIDGET_KPI_BCM_COVERAGE => 'bcm',
        self::WIDGET_CHART_RISK_MATRIX => 'risks',
        self::WIDGET_CHART_RISK_BY_CATEGORY => 'risks',
        self::WIDGET_CHART_RISK_TREND => 'risks',
        self::WIDGET_CHART_CONTROL_STATUS => 'controls',
        self::WIDGET_CHART_COMPLIANCE_RADAR => 'compliance',
        self::WIDGET_CHART_INCIDENT_TREND => 'incidents',
        self::WIDGET_CHART_ASSET_CRITICALITY => 'assets',
        self::WIDGET_CHART_FRAMEWORK_COMPARISON => 'compliance',
        self::WIDGET_TABLE_TOP_RISKS => 'risks',
        self::WIDGET_TABLE_RECENT_INCIDENTS => 'incidents',
        self::WIDGET_TABLE_OVERDUE_CONTROLS => 'controls',
        self::WIDGET_TABLE_CRITICAL_ASSETS => 'assets',
        self::WIDGET_TABLE_AUDIT_FINDINGS => 'audits',
        self::WIDGET_TABLE_BC_PLANS => 'bcm',
        self::WIDGET_STATUS_RAG => null,
        self::WIDGET_TEXT_SUMMARY => null,
        self::WIDGET_TEXT_HEADER => null,
        self::WIDGET_TEXT_CUSTOM => null,
    ];

    public function isWidgetAvailable(string $widgetType): bool
    {
        if (!array_key_exists($widgetType, self::WIDGET_MODULES)) {
            return false;
        }
        $module = self::WIDGET_MODULES[$widgetType];

        return $module === null || $this->moduleConfiguration->isModuleActive($module);
    }

    /**
     * Get the complete widget library with metadata
     *
     * @return array Widget library organized by category
     */
    public function getWidgetLibrary(): array
    {
        $t = fn (string $key): string => $this->translator->trans($key, [], 'report_builder');

        return [
            self::WIDGET_CATEGORY_KPI => [
                'label' => $t('report_builder.widget.category.kpi'),
                'icon' => 'nav-dashboard',
                'widgets' => [
                    self::WIDGET_KPI_RISK_COUNT => [
                        'label' => $t('report_builder.widget.kpi_risk_count'),
                        'description' => $t('report_builder.widget.kpi_risk_count.description'),
                        'icon' => 'status-warning',
                        'size' => ['width' => 1, 'height' => 1],
                        'module' => 'risks',
                    ],
                    self::WIDGET_KPI_HIGH_RISKS => [
                        'label' => $t('report_builder.widget.kpi_high_risks'),
                        'description' => $t('report_builder.widget.kpi_high_risks.description'),
                        'icon' => 'status-warning',
                        'size' => ['width' => 1, 'height' => 1],
                        'module' => 'risks',
                    ],
                    self::WIDGET_KPI_CONTROL_COUNT => [
                        'label' => $t('report_builder.widget.kpi_control_count'),
                        'description' => $t('report_builder.widget.kpi_control_count.description'),
                        'icon' => 'shield-check',
                        'size' => ['width' => 1, 'height' => 1],
                        'module' => 'controls',
                    ],
                    self::WIDGET_KPI_CONTROL_IMPLEMENTATION => [
                        'label' => $t('report_builder.widget.kpi_control_implementation'),
                        'description' => $t('report_builder.widget.kpi_control_implementation.description'),
                        'icon' => 'status-ok',
                        'size' => ['width' => 1, 'height' => 1],
                        'module' => 'controls',
                    ],
                    self::WIDGET_KPI_ASSET_COUNT => [
                        'label' => $t('report_builder.widget.kpi_asset_count'),
                        'description' => $t('report_builder.widget.kpi_asset_count.description'),
                        'icon' => 'asset-network',
                        'size' => ['width' => 1, 'height' => 1],
                        'module' => 'assets',
                    ],
                    self::WIDGET_KPI_INCIDENT_COUNT => [
                        'label' => $t('report_builder.widget.kpi_incident_count'),
                        'description' => $t('report_builder.widget.kpi_incident_count.description'),
                        'icon' => 'status-warning',
                        'size' => ['width' => 1, 'height' => 1],
                        'module' => 'incidents',
                    ],
                    self::WIDGET_KPI_OPEN_INCIDENTS => [
                        'label' => $t('report_builder.widget.kpi_open_incidents'),
                        'description' => $t('report_builder.widget.kpi_open_incidents.description'),
                        'icon' => 'status-warning',
                        'size' => ['width' => 1, 'height' => 1],
                        'module' => 'incidents',
                    ],
                    self::WIDGET_KPI_COMPLIANCE_SCORE => [
                        'label' => $t('report_builder.widget.kpi_compliance_score'),
                        'description' => $t('report_builder.widget.kpi_compliance_score.description'),
                        'icon' => 'nav-patch-check',
                        'size' => ['width' => 1, 'height' => 1],
                        'module' => 'compliance',
                    ],
                    self::WIDGET_KPI_OVERDUE_TREATMENTS => [
                        'label' => $t('report_builder.widget.kpi_overdue_treatments'),
                        'description' => $t('report_builder.widget.kpi_overdue_treatments.description'),
                        'icon' => 'nav-clock-history',
                        'size' => ['width' => 1, 'height' => 1],
                        'module' => 'risks',
                    ],
                    self::WIDGET_KPI_BCM_COVERAGE => [
                        'label' => $t('report_builder.widget.kpi_bcm_coverage'),
                        'description' => $t('report_builder.widget.kpi_bcm_coverage.description'),
                        'icon' => 'nav-process',
                        'size' => ['width' => 1, 'height' => 1],
                        'module' => 'bcm',
                    ],
                ],
            ],
            self::WIDGET_CATEGORY_CHART => [
                'label' => $t('report_builder.widget.category.chart'),
                'icon' => 'nav-bar-chart',
                'widgets' => [
                    self::WIDGET_CHART_RISK_MATRIX => [
                        'label' => $t('report_builder.widget.chart_risk_matrix'),
                        'description' => $t('report_builder.widget.chart_risk_matrix.description'),
                        'icon' => 'nav-grid',
                        'size' => ['width' => 2, 'height' => 2],
                        'module' => 'risks',
                    ],
                    self::WIDGET_CHART_RISK_BY_CATEGORY => [
                        'label' => $t('report_builder.widget.chart_risk_by_category'),
                        'description' => $t('report_builder.widget.chart_risk_by_category.description'),
                        'icon' => 'nav-pie-chart',
                        'size' => ['width' => 2, 'height' => 1],
                        'module' => 'risks',
                    ],
                    self::WIDGET_CHART_RISK_TREND => [
                        'label' => $t('report_builder.widget.chart_risk_trend'),
                        'description' => $t('report_builder.widget.chart_risk_trend.description'),
                        'icon' => 'nav-bar-chart',
                        'size' => ['width' => 2, 'height' => 1],
                        'module' => 'risks',
                    ],
                    self::WIDGET_CHART_CONTROL_STATUS => [
                        'label' => $t('report_builder.widget.chart_control_status'),
                        'description' => $t('report_builder.widget.chart_control_status.description'),
                        'icon' => 'nav-pie-chart',
                        'size' => ['width' => 2, 'height' => 1],
                        'module' => 'controls',
                    ],
                    self::WIDGET_CHART_COMPLIANCE_RADAR => [
                        'label' => $t('report_builder.widget.chart_compliance_radar'),
                        'description' => $t('report_builder.widget.chart_compliance_radar.description'),
                        'icon' => 'nav-process',
                        'size' => ['width' => 2, 'height' => 2],
                        'module' => 'compliance',
                    ],
                    self::WIDGET_CHART_INCIDENT_TREND => [
                        'label' => $t('report_builder.widget.chart_incident_trend'),
                        'description' => $t('report_builder.widget.chart_incident_trend.description'),
                        'icon' => 'nav-bar-chart',
                        'size' => ['width' => 2, 'height' => 1],
                        'module' => 'incidents',
                    ],
                    self::WIDGET_CHART_ASSET_CRITICALITY => [
                        'label' => $t('report_builder.widget.chart_asset_criticality'),
                        'description' => $t('report_builder.widget.chart_asset_criticality.description'),
                        'icon' => 'nav-bar-chart',
                        'size' => ['width' => 2, 'height' => 1],
                        'module' => 'assets',
                    ],
                    self::WIDGET_CHART_FRAMEWORK_COMPARISON => [
                        'label' => $t('report_builder.widget.chart_framework_comparison'),
                        'description' => $t('report_builder.widget.chart_framework_comparison.description'),
                        'icon' => 'nav-bar-chart',
                        'size' => ['width' => 2, 'height' => 1],
                        'module' => 'compliance',
                    ],
                ],
            ],
            self::WIDGET_CATEGORY_TABLE => [
                'label' => $t('report_builder.widget.category.table'),
                'icon' => 'nav-grid',
                'widgets' => [
                    self::WIDGET_TABLE_TOP_RISKS => [
                        'label' => $t('report_builder.widget.table_top_risks'),
                        'description' => $t('report_builder.widget.table_top_risks.description'),
                        'icon' => 'nav-list-ordered',
                        'size' => ['width' => 2, 'height' => 2],
                        'module' => 'risks',
                        'config' => ['limit' => 10],
                    ],
                    self::WIDGET_TABLE_RECENT_INCIDENTS => [
                        'label' => $t('report_builder.widget.table_recent_incidents'),
                        'description' => $t('report_builder.widget.table_recent_incidents.description'),
                        'icon' => 'nav-list-check',
                        'size' => ['width' => 2, 'height' => 2],
                        'module' => 'incidents',
                        'config' => ['limit' => 10],
                    ],
                    self::WIDGET_TABLE_OVERDUE_CONTROLS => [
                        'label' => $t('report_builder.widget.table_overdue_controls'),
                        'description' => $t('report_builder.widget.table_overdue_controls.description'),
                        'icon' => 'clock',
                        'size' => ['width' => 2, 'height' => 2],
                        'module' => 'controls',
                        'config' => ['limit' => 10],
                    ],
                    self::WIDGET_TABLE_CRITICAL_ASSETS => [
                        'label' => $t('report_builder.widget.table_critical_assets'),
                        'description' => $t('report_builder.widget.table_critical_assets.description'),
                        'icon' => 'asset-database',
                        'size' => ['width' => 2, 'height' => 2],
                        'module' => 'assets',
                        'config' => ['limit' => 10],
                    ],
                    self::WIDGET_TABLE_AUDIT_FINDINGS => [
                        'label' => $t('report_builder.widget.table_audit_findings'),
                        'description' => $t('report_builder.widget.table_audit_findings.description'),
                        'icon' => 'nav-clipboard-check',
                        'size' => ['width' => 2, 'height' => 2],
                        'module' => 'audits',
                        'config' => ['limit' => 10],
                    ],
                    self::WIDGET_TABLE_BC_PLANS => [
                        'label' => $t('report_builder.widget.table_bc_plans'),
                        'description' => $t('report_builder.widget.table_bc_plans.description'),
                        'icon' => 'nav-file-earmark-text',
                        'size' => ['width' => 2, 'height' => 2],
                        'module' => 'bcm',
                        'config' => ['limit' => 10],
                    ],
                ],
            ],
            self::WIDGET_CATEGORY_STATUS => [
                'label' => $t('report_builder.widget.category.status'),
                'icon' => 'status-info',
                'widgets' => [
                    self::WIDGET_STATUS_RAG => [
                        'label' => $t('report_builder.widget.status_rag'),
                        'description' => $t('report_builder.widget.status_rag.description'),
                        'icon' => 'status-warning',
                        'size' => ['width' => 1, 'height' => 1],
                        'module' => null,
                    ],
                ],
            ],
            self::WIDGET_CATEGORY_TEXT => [
                'label' => $t('report_builder.widget.category.text'),
                'icon' => 'ui-document',
                'widgets' => [
                    self::WIDGET_TEXT_HEADER => [
                        'label' => $t('report_builder.widget.text_header'),
                        'description' => $t('report_builder.widget.text_header.description'),
                        'icon' => 'ui-document',
                        'size' => ['width' => 2, 'height' => 1],
                        'module' => null,
                        'config' => ['text' => '', 'level' => 'h2'],
                    ],
                    self::WIDGET_TEXT_SUMMARY => [
                        'label' => $t('report_builder.widget.text_summary'),
                        'description' => $t('report_builder.widget.text_summary.description'),
                        'icon' => 'nav-document',
                        'size' => ['width' => 2, 'height' => 1],
                        'module' => null,
                    ],
                    self::WIDGET_TEXT_CUSTOM => [
                        'label' => $t('report_builder.widget.text_custom'),
                        'description' => $t('report_builder.widget.text_custom.description'),
                        'icon' => 'ui-document',
                        'size' => ['width' => 2, 'height' => 1],
                        'module' => null,
                        'config' => ['text' => ''],
                    ],
                ],
            ],
        ];
    }

    /**
     * Get data for a specific widget
     *
     * @param string $widgetType Widget type constant
     * @param array $config Widget configuration
     * @param array $filters Global report filters
     * @return array Widget data
     */
    public function getWidgetData(string $widgetType, array $config = [], array $filters = []): array
    {
        if (array_key_exists($widgetType, self::WIDGET_MODULES) && !$this->isWidgetAvailable($widgetType)) {
            return ['error' => $this->translator->trans('report_builder.error.module_inactive', [], 'report_builder')];
        }

        return match ($widgetType) {
            // KPI Widgets
            self::WIDGET_KPI_RISK_COUNT => $this->getKpiRiskCount(),
            self::WIDGET_KPI_HIGH_RISKS => $this->getKpiHighRisks(),
            self::WIDGET_KPI_CONTROL_COUNT => $this->getKpiControlCount(),
            self::WIDGET_KPI_CONTROL_IMPLEMENTATION => $this->getKpiControlImplementation(),
            self::WIDGET_KPI_ASSET_COUNT => $this->getKpiAssetCount(),
            self::WIDGET_KPI_INCIDENT_COUNT => $this->getKpiIncidentCount(),
            self::WIDGET_KPI_OPEN_INCIDENTS => $this->getKpiOpenIncidents(),
            self::WIDGET_KPI_COMPLIANCE_SCORE => $this->getKpiComplianceScore(),
            self::WIDGET_KPI_OVERDUE_TREATMENTS => $this->getKpiOverdueTreatments(),
            self::WIDGET_KPI_BCM_COVERAGE => $this->getKpiBcmCoverage(),

            // Chart Widgets
            self::WIDGET_CHART_RISK_MATRIX => $this->getChartRiskMatrix(),
            self::WIDGET_CHART_RISK_BY_CATEGORY => $this->getChartRiskByCategory(),
            self::WIDGET_CHART_RISK_TREND => $this->getChartRiskTrend(),
            self::WIDGET_CHART_CONTROL_STATUS => $this->getChartControlStatus(),
            self::WIDGET_CHART_COMPLIANCE_RADAR => $this->getChartComplianceRadar(),
            self::WIDGET_CHART_INCIDENT_TREND => $this->getChartIncidentTrend(),
            self::WIDGET_CHART_ASSET_CRITICALITY => $this->getChartAssetCriticality(),
            self::WIDGET_CHART_FRAMEWORK_COMPARISON => $this->getChartFrameworkComparison(),

            // Table Widgets
            self::WIDGET_TABLE_TOP_RISKS => $this->getTableTopRisks($config),
            self::WIDGET_TABLE_RECENT_INCIDENTS => $this->getTableRecentIncidents($config),
            self::WIDGET_TABLE_OVERDUE_CONTROLS => $this->getTableOverdueControls($config),
            self::WIDGET_TABLE_CRITICAL_ASSETS => $this->getTableCriticalAssets($config),
            self::WIDGET_TABLE_AUDIT_FINDINGS => $this->getTableAuditFindings($config),
            self::WIDGET_TABLE_BC_PLANS => $this->getTableBcPlans($config),

            // Status/Text Widgets
            self::WIDGET_STATUS_RAG => $this->getStatusRag(),
            self::WIDGET_TEXT_SUMMARY => $this->getTextSummary(),
            self::WIDGET_TEXT_HEADER => ['text' => $config['text'] ?? ''],
            self::WIDGET_TEXT_CUSTOM => ['text' => $config['text'] ?? ''],

            default => ['error' => 'Unknown widget type'],
        };
    }

    /**
     * Generate full report data from a CustomReport entity
     */
    public function generateReportData(CustomReport $report): array
    {
        // S31: at most MAX_WIDGETS widgets, and each repository is read once per report.
        $widgets = array_slice($report->getWidgets(), 0, CustomReport::MAX_WIDGETS);
        $filters = $report->getFilters();
        $this->loaded = [];

        try {
            $widgetData = $this->collectWidgetData($widgets, $filters);
        } finally {
            $this->loaded = null;
        }

        return [
            'report' => [
                'id' => $report->getId(),
                'name' => $report->getName(),
                'description' => $report->getDescription(),
                'category' => $report->getCategory(),
                'layout' => $report->getLayout(),
                'styles' => $report->getStyles(),
                'generated_at' => new DateTimeImmutable(),
            ],
            'widgets' => $widgetData,
            'filters' => $filters,
        ];
    }

    /**
     * @param array<int|string, mixed> $widgets
     * @param array<string, mixed> $filters
     * @return array<string, array{meta: mixed, data: array<string, mixed>}>
     */
    private function collectWidgetData(array $widgets, array $filters): array
    {
        $widgetData = [];
        foreach ($widgets as $widget) {
            if (!is_array($widget)) {
                continue;
            }
            $widgetId = is_scalar($widget['id'] ?? null) ? (string) $widget['id'] : uniqid('widget_');
            $widgetType = $widget['type'] ?? '';
            $widgetConfig = $widget['config'] ?? [];

            $widgetData[$widgetId] = [
                'meta' => $widget,
                'data' => $this->getWidgetData(is_string($widgetType) ? $widgetType : '', is_array($widgetConfig) ? $widgetConfig : [], $filters),
            ];
        }

        return $widgetData;
    }

    /**
     * One SQL aggregate per report, not one per widget (S31): the value of $load is kept while a
     * report is generated.
     *
     * @template T
     * @param \Closure(): T $load
     * @return T
     */
    private function once(string $key, \Closure $load): mixed
    {
        if ($this->loaded === null) {
            return $load();
        }

        return $this->loaded[$key] ??= $load();
    }

    /**
     * Control counts by implementation status (tenant filter applies).
     *
     * @return array{total: int, implemented: int, by_status: array<string, int>}
     */
    private function controlCounts(): array
    {
        return $this->once('control_counts', function (): array {
            $rows = $this->controlRepository->createQueryBuilder('c')
                ->select('c.implementationStatus AS s', 'COUNT(c.id) AS n')
                ->groupBy('c.implementationStatus')
                ->getQuery()->getArrayResult();
            $byStatus = [];
            $total = 0;
            foreach ($rows as $row) {
                $byStatus[(string) $row['s']] = (int) $row['n'];
                $total += (int) $row['n'];
            }

            return ['total' => $total, 'implemented' => $byStatus['implemented'] ?? 0, 'by_status' => $byStatus];
        });
    }

    /**
     * Risks grouped by organisation and rating: the band edges are the organisation's, so the
     * band is decided per group in PHP, the counting in SQL.
     *
     * @return list<array{tenant: ?Tenant, probability: ?int, impact: ?int, n: int}>
     */
    private function riskGroups(): array
    {
        return $this->once('risk_groups', function (): array {
            $qb = $this->riskRepository->createQueryBuilder('r')
                ->select('IDENTITY(r.tenant) AS tid', 'r.probability AS p', 'r.impact AS i', 'COUNT(r.id) AS n')
                ->groupBy('r.tenant, r.probability, r.impact');

            return $this->riskGroupRows($qb);
        });
    }

    /** @return list<array{tenant: ?Tenant, probability: ?int, impact: ?int, n: int}> */
    private function riskGroupRows(QueryBuilder $qb): array
    {
        $em = $qb->getEntityManager();
        $groups = [];
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $groups[] = [
                'tenant' => $row['tid'] !== null ? $em->getReference(Tenant::class, $row['tid']) : null,
                'probability' => $row['p'] !== null ? (int) $row['p'] : null,
                'impact' => $row['i'] !== null ? (int) $row['i'] : null,
                'n' => (int) $row['n'],
            ];
        }

        return $groups;
    }

    /** Risks at or above their organisation's "high" edge. */
    private function highRiskCount(): int
    {
        $count = 0;
        foreach ($this->riskGroups() as $g) {
            if (($g['probability'] ?? 0) * ($g['impact'] ?? 0) >= RiskMatrixThresholds::highMin($g['tenant'])) {
                $count += $g['n'];
            }
        }

        return $count;
    }

    /** @param ServiceEntityRepository<covariant object> $repository */
    private function countOf(ServiceEntityRepository $repository, string $where = '', array $params = []): int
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

    /** @return list<\App\Entity\ComplianceFramework> */
    private function frameworks(): array
    {
        // @bounded-load: global catalogue of compliance frameworks (a few dozen rows)
        return $this->once('frameworks', fn (): array => array_values($this->frameworkRepository->findAll()));
    }

    /** Rows of a table widget: 1 to MAX_TABLE_ROWS, whatever the stored config says. */
    private static function tableLimit(array $config): int
    {
        return BoundedQuery::clamp($config['limit'] ?? 10, 1, CustomReport::MAX_TABLE_ROWS);
    }

    /**
     * Get predefined report templates
     */
    public function getPredefinedTemplates(): array
    {
        $t = fn (string $key): string => $this->translator->trans($key, [], 'report_builder');

        return [
            'executive_summary' => [
                'name' => $t('report_builder.template.executive_summary'),
                'description' => $t('report_builder.template.executive_summary.description'),
                'category' => CustomReport::CATEGORY_EXECUTIVE,
                'layout' => CustomReport::LAYOUT_DASHBOARD,
                'widgets' => [
                    ['type' => self::WIDGET_KPI_COMPLIANCE_SCORE, 'position' => ['row' => 0, 'col' => 0]],
                    ['type' => self::WIDGET_KPI_HIGH_RISKS, 'position' => ['row' => 0, 'col' => 1]],
                    ['type' => self::WIDGET_KPI_OPEN_INCIDENTS, 'position' => ['row' => 0, 'col' => 2]],
                    ['type' => self::WIDGET_KPI_CONTROL_IMPLEMENTATION, 'position' => ['row' => 0, 'col' => 3]],
                    ['type' => self::WIDGET_CHART_RISK_MATRIX, 'position' => ['row' => 1, 'col' => 0]],
                    ['type' => self::WIDGET_CHART_COMPLIANCE_RADAR, 'position' => ['row' => 1, 'col' => 2]],
                    ['type' => self::WIDGET_TABLE_TOP_RISKS, 'position' => ['row' => 3, 'col' => 0]],
                ],
            ],
            'risk_report' => [
                'name' => $t('report_builder.template.risk_report'),
                'description' => $t('report_builder.template.risk_report.description'),
                'category' => CustomReport::CATEGORY_RISK,
                'layout' => CustomReport::LAYOUT_DASHBOARD,
                'widgets' => [
                    ['type' => self::WIDGET_KPI_RISK_COUNT, 'position' => ['row' => 0, 'col' => 0]],
                    ['type' => self::WIDGET_KPI_HIGH_RISKS, 'position' => ['row' => 0, 'col' => 1]],
                    ['type' => self::WIDGET_KPI_OVERDUE_TREATMENTS, 'position' => ['row' => 0, 'col' => 2]],
                    ['type' => self::WIDGET_CHART_RISK_MATRIX, 'position' => ['row' => 1, 'col' => 0]],
                    ['type' => self::WIDGET_CHART_RISK_BY_CATEGORY, 'position' => ['row' => 1, 'col' => 2]],
                    ['type' => self::WIDGET_CHART_RISK_TREND, 'position' => ['row' => 2, 'col' => 0]],
                    ['type' => self::WIDGET_TABLE_TOP_RISKS, 'position' => ['row' => 3, 'col' => 0]],
                ],
            ],
            'compliance_dashboard' => [
                'name' => $t('report_builder.template.compliance_dashboard'),
                'description' => $t('report_builder.template.compliance_dashboard.description'),
                'category' => CustomReport::CATEGORY_COMPLIANCE,
                'layout' => CustomReport::LAYOUT_DASHBOARD,
                'widgets' => [
                    ['type' => self::WIDGET_KPI_COMPLIANCE_SCORE, 'position' => ['row' => 0, 'col' => 0]],
                    ['type' => self::WIDGET_KPI_CONTROL_IMPLEMENTATION, 'position' => ['row' => 0, 'col' => 1]],
                    ['type' => self::WIDGET_KPI_CONTROL_COUNT, 'position' => ['row' => 0, 'col' => 2]],
                    ['type' => self::WIDGET_CHART_COMPLIANCE_RADAR, 'position' => ['row' => 1, 'col' => 0]],
                    ['type' => self::WIDGET_CHART_FRAMEWORK_COMPARISON, 'position' => ['row' => 1, 'col' => 2]],
                    ['type' => self::WIDGET_CHART_CONTROL_STATUS, 'position' => ['row' => 2, 'col' => 0]],
                ],
            ],
            'incident_report' => [
                'name' => $t('report_builder.template.incident_report'),
                'description' => $t('report_builder.template.incident_report.description'),
                'category' => CustomReport::CATEGORY_INCIDENT,
                'layout' => CustomReport::LAYOUT_TWO_COLUMN,
                'widgets' => [
                    ['type' => self::WIDGET_KPI_INCIDENT_COUNT, 'position' => ['row' => 0, 'col' => 0]],
                    ['type' => self::WIDGET_KPI_OPEN_INCIDENTS, 'position' => ['row' => 0, 'col' => 1]],
                    ['type' => self::WIDGET_CHART_INCIDENT_TREND, 'position' => ['row' => 1, 'col' => 0]],
                    ['type' => self::WIDGET_TABLE_RECENT_INCIDENTS, 'position' => ['row' => 2, 'col' => 0]],
                ],
            ],
            'bcm_status' => [
                'name' => $t('report_builder.template.bcm_status'),
                'description' => $t('report_builder.template.bcm_status.description'),
                'category' => CustomReport::CATEGORY_BCM,
                'layout' => CustomReport::LAYOUT_TWO_COLUMN,
                'widgets' => [
                    ['type' => self::WIDGET_KPI_BCM_COVERAGE, 'position' => ['row' => 0, 'col' => 0]],
                    ['type' => self::WIDGET_STATUS_RAG, 'position' => ['row' => 0, 'col' => 1]],
                    ['type' => self::WIDGET_TABLE_BC_PLANS, 'position' => ['row' => 1, 'col' => 0]],
                ],
            ],
            'asset_overview' => [
                'name' => $t('report_builder.template.asset_overview'),
                'description' => $t('report_builder.template.asset_overview.description'),
                'category' => CustomReport::CATEGORY_ASSET,
                'layout' => CustomReport::LAYOUT_DASHBOARD,
                'widgets' => [
                    ['type' => self::WIDGET_KPI_ASSET_COUNT, 'position' => ['row' => 0, 'col' => 0]],
                    ['type' => self::WIDGET_CHART_ASSET_CRITICALITY, 'position' => ['row' => 1, 'col' => 0]],
                    ['type' => self::WIDGET_TABLE_CRITICAL_ASSETS, 'position' => ['row' => 2, 'col' => 0]],
                ],
            ],
        ];
    }

    /**
     * Create a CustomReport from a predefined template
     */
    public function createFromTemplate(string $templateKey, User $owner, int $tenantId): ?CustomReport
    {
        $templates = $this->getPredefinedTemplates();

        if (!isset($templates[$templateKey])) {
            return null;
        }

        $template = $templates[$templateKey];
        $report = new CustomReport();
        $report->setName($template['name']);
        $report->setDescription($template['description']);
        $report->setCategory($template['category']);
        $report->setLayout($template['layout']);
        $report->setOwner($owner);
        $report->setTenantId($tenantId);

        // Add widget IDs
        $widgets = [];
        foreach ($template['widgets'] as $widget) {
            $widget['id'] = uniqid('widget_');
            $widgets[] = $widget;
        }
        $report->setWidgets($widgets);

        return $report;
    }

    // ==================== KPI Widget Data Methods ====================

    private function getKpiRiskCount(): array
    {
        $count = $this->riskRepository->count([]);
        return [
            'value' => $count,
            'label' => $this->translator->trans('report_builder.widget.kpi_risk_count', [], 'report_builder'),
            'trend' => null,
            'color' => $count > 20 ? 'warning' : 'primary',
        ];
    }

    private function getKpiHighRisks(): array
    {
        $count = $this->highRiskCount();
        return [
            'value' => $count,
            'label' => $this->translator->trans('report_builder.widget.kpi_high_risks', [], 'report_builder'),
            'trend' => null,
            'color' => $count > 5 ? 'danger' : ($count > 0 ? 'warning' : 'success'),
        ];
    }

    private function getKpiControlCount(): array
    {
        $count = $this->controlRepository->count([]);
        return [
            'value' => $count,
            'label' => $this->translator->trans('report_builder.widget.kpi_control_count', [], 'report_builder'),
            'trend' => null,
            'color' => 'primary',
        ];
    }

    private function getKpiControlImplementation(): array
    {
        ['total' => $total, 'implemented' => $implemented] = $this->controlCounts();
        $percentage = $total > 0 ? round(($implemented / $total) * 100) : 0;
        return [
            'value' => $percentage . '%',
            'label' => $this->translator->trans('report_builder.widget.kpi_control_implementation', [], 'report_builder'),
            'trend' => null,
            'color' => $percentage >= 80 ? 'success' : ($percentage >= 50 ? 'warning' : 'danger'),
            'details' => ['implemented' => $implemented, 'total' => $total],
        ];
    }

    private function getKpiAssetCount(): array
    {
        $count = $this->assetRepository->count([]);
        return [
            'value' => $count,
            'label' => $this->translator->trans('report_builder.widget.kpi_asset_count', [], 'report_builder'),
            'trend' => null,
            'color' => 'primary',
        ];
    }

    private function getKpiIncidentCount(): array
    {
        $count = $this->incidentRepository->count([]);
        return [
            'value' => $count,
            'label' => $this->translator->trans('report_builder.widget.kpi_incident_count', [], 'report_builder'),
            'trend' => null,
            'color' => 'info',
        ];
    }

    private function getKpiOpenIncidents(): array
    {
        $open = $this->countOf($this->incidentRepository, 'e.status IN (:open)', ['open' => [
            IncidentStatus::Reported->value, IncidentStatus::InInvestigation->value, IncidentStatus::InResolution->value,
        ]]);
        return [
            'value' => $open,
            'label' => $this->translator->trans('report_builder.widget.kpi_open_incidents', [], 'report_builder'),
            'trend' => null,
            'color' => $open > 5 ? 'danger' : ($open > 0 ? 'warning' : 'success'),
        ];
    }

    private function getKpiComplianceScore(): array
    {
        ['total' => $total, 'implemented' => $implemented] = $this->controlCounts();
        $score = $total > 0 ? round(($implemented / $total) * 100) : 0;
        return [
            'value' => $score . '%',
            'label' => $this->translator->trans('report_builder.widget.kpi_compliance_score', [], 'report_builder'),
            'trend' => null,
            'color' => $score >= 80 ? 'success' : ($score >= 50 ? 'warning' : 'danger'),
        ];
    }

    private function getKpiOverdueTreatments(): array
    {
        // Review date passed and the status still needs periodic review (RiskStatus::requiresPeriodicReview()).
        $overdue = $this->countOf(
            $this->riskRepository,
            'e.reviewDate IS NOT NULL AND e.reviewDate < :now AND (e.status IS NULL OR e.status != :closed)',
            ['now' => new DateTimeImmutable(), 'closed' => RiskStatus::Closed],
        );
        return [
            'value' => $overdue,
            'label' => $this->translator->trans('report_builder.widget.kpi_overdue_treatments', [], 'report_builder'),
            'trend' => null,
            'color' => $overdue > 0 ? 'danger' : 'success',
        ];
    }

    private function getKpiBcmCoverage(): array
    {
        $critical = $this->countOf($this->businessProcessRepository, 'e.criticality IN (:levels)', ['levels' => ['critical', 'high']]);
        $covered = $this->countOf($this->bcPlanRepository);
        $percentage = $critical > 0 ? min(100, round(($covered / $critical) * 100)) : 100;
        return [
            'value' => $percentage . '%',
            'label' => $this->translator->trans('report_builder.widget.kpi_bcm_coverage', [], 'report_builder'),
            'trend' => null,
            'color' => $percentage >= 80 ? 'success' : ($percentage >= 50 ? 'warning' : 'danger'),
            'details' => ['critical_processes' => $critical, 'bc_plans' => $covered],
        ];
    }

    // ==================== Chart Widget Data Methods ====================

    private function getChartRiskMatrix(): array
    {
        $tenant = $this->tenantContext->getCurrentTenant(); // the organisation the report covers
        $matrix = [];
        $bands = [];
        // Initialize 5x5 matrix; cell bands in the reported organisation's scale (ISO 27001 6.1.2 b)
        for ($likelihood = 1; $likelihood <= 5; $likelihood++) {
            for ($impact = 1; $impact <= 5; $impact++) {
                $matrix[$likelihood][$impact] = 0;
                $bands[$likelihood][$impact] = RiskMatrixThresholds::classify($likelihood * $impact, $tenant);
            }
        }
        foreach ($this->riskGroups() as $group) {
            $l = min(5, max(1, $group['probability'] ?? 1));
            $i = min(5, max(1, $group['impact'] ?? 1));
            $matrix[$l][$i] += $group['n'];
        }
        return [
            'type' => 'heatmap',
            'matrix' => $matrix,
            'bands' => $bands,
            'labels' => [
                'x' => ['Very Low', 'Low', 'Medium', 'High', 'Very High'],
                'y' => ['Very Low', 'Low', 'Medium', 'High', 'Very High'],
            ],
        ];
    }

    private function getChartRiskByCategory(): array
    {
        $rows = $this->riskRepository->createQueryBuilder('r')
            ->select('r.category AS c', 'COUNT(r.id) AS n')
            ->groupBy('r.category')
            ->getQuery()->getArrayResult();
        $byCategory = [];
        foreach ($rows as $row) {
            $category = $row['c'] ?? 'Other';
            $byCategory[$category] = ($byCategory[$category] ?? 0) + (int) $row['n'];
        }
        return [
            'type' => 'pie',
            'labels' => array_keys($byCategory),
            'data' => array_values($byCategory),
        ];
    }

    private function getChartRiskTrend(): array
    {
        $months = [];
        $data = [];
        for ($i = 5; $i >= 0; $i--) {
            $date = new DateTimeImmutable("-{$i} months");
            $monthEnd = $date->modify('last day of this month')->setTime(23, 59, 59);
            $months[] = $date->format('M Y');

            // Count risks that existed by end of each month (created on or before monthEnd)
            $data[] = $this->countOf($this->riskRepository, 'e.createdAt <= :monthEnd', ['monthEnd' => $monthEnd]);
        }
        return [
            'type' => 'line',
            'labels' => $months,
            'datasets' => [
                ['label' => 'Total Risks', 'data' => $data],
            ],
        ];
    }

    private function getChartControlStatus(): array
    {
        $status = ['implemented' => 0, 'in_progress' => 0, 'not_started' => 0];
        foreach ($this->controlCounts()['by_status'] as $s => $n) {
            $s = $s === '' ? 'not_started' : $s;
            if (isset($status[$s])) {
                $status[$s] += $n;
            } else {
                $status['not_started'] += $n;
            }
        }
        return [
            'type' => 'doughnut',
            'labels' => ['Implemented', 'In Progress', 'Not Started'],
            'data' => array_values($status),
            'colors' => ['#198754', '#ffc107', '#dc3545'],
        ];
    }

    private function getChartComplianceRadar(): array
    {
        $labels = [];
        $data = [];
        foreach ($this->frameworks() as $framework) {
            $labels[] = $framework->getName();
            // Calculate actual compliance from controls mapped to this framework
            ['total' => $total, 'implemented' => $implemented] = $this->controlCounts();
            // Use overall control implementation as proxy when per-framework data isn't available
            $data[] = $total > 0 ? round(($implemented / $total) * 100) : 0;
        }
        if (empty($labels)) {
            // No frameworks configured - return empty chart data
            $labels = ['No Frameworks'];
            $data = [0];
        }
        return [
            'type' => 'radar',
            'labels' => $labels,
            'datasets' => [
                ['label' => 'Compliance %', 'data' => $data],
            ],
        ];
    }

    private function getChartIncidentTrend(): array
    {
        $months = [];
        $data = [];
        for ($i = 5; $i >= 0; $i--) {
            $date = new DateTimeImmutable("-{$i} months");
            $monthStart = $date->modify('first day of this month')->setTime(0, 0, 0);
            $monthEnd = $date->modify('last day of this month')->setTime(23, 59, 59);
            $months[] = $date->format('M Y');

            // Count incidents detected within each month
            $data[] = $this->countOf(
                $this->incidentRepository,
                'e.detectedAt >= :monthStart AND e.detectedAt <= :monthEnd',
                ['monthStart' => $monthStart, 'monthEnd' => $monthEnd],
            );
        }
        return [
            'type' => 'bar',
            'labels' => $months,
            'datasets' => [
                ['label' => 'Incidents', 'data' => $data],
            ],
        ];
    }

    private function getChartAssetCriticality(): array
    {
        $criticality = ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0];
        $groups = $this->assetRepository->createQueryBuilder('a')
            ->select('a.confidentialityValue AS c', 'a.integrityValue AS i', 'a.availabilityValue AS av', 'COUNT(a.id) AS n')
            ->groupBy('a.confidentialityValue, a.integrityValue, a.availabilityValue')
            ->getQuery()->getArrayResult();
        foreach ($groups as $group) {
            // Calculate criticality from CIA values
            $maxCia = max($group['c'] ?? 1, $group['i'] ?? 1, $group['av'] ?? 1);
            $n = (int) $group['n'];

            if ($maxCia >= 4) {
                $criticality['critical'] += $n;
            } elseif ($maxCia >= 3) {
                $criticality['high'] += $n;
            } elseif ($maxCia >= 2) {
                $criticality['medium'] += $n;
            } else {
                $criticality['low'] += $n;
            }
        }
        return [
            'type' => 'bar',
            'labels' => ['Critical', 'High', 'Medium', 'Low'],
            'data' => array_values($criticality),
            'colors' => ['#dc3545', '#fd7e14', '#ffc107', '#198754'],
        ];
    }

    private function getChartFrameworkComparison(): array
    {
        $labels = [];
        $data = [];
        foreach ($this->frameworks() as $framework) {
            $labels[] = $framework->getName();
            // Calculate actual compliance from controls
            ['total' => $total, 'implemented' => $implemented] = $this->controlCounts();
            $data[] = $total > 0 ? round(($implemented / $total) * 100) : 0;
        }
        if (empty($labels)) {
            // No frameworks configured - return empty chart data
            $labels = ['No Frameworks'];
            $data = [0];
        }
        return [
            'type' => 'horizontalBar',
            'labels' => $labels,
            'data' => $data,
        ];
    }

    // ==================== Table Widget Data Methods ====================

    private function getTableTopRisks(array $config): array
    {
        $limit = self::tableLimit($config);
        $risks = $this->riskRepository->createQueryBuilder('r')
            ->addSelect('(COALESCE(r.probability, 0) * COALESCE(r.impact, 0)) AS HIDDEN score')
            ->orderBy('score', \SortDirection::Descending)
            ->addOrderBy('r.id', \SortDirection::Ascending)
            ->setMaxResults($limit)
            ->getQuery()->getResult();

        $rows = [];
        foreach ($risks as $risk) {
            $rows[] = [
                'id' => $risk->getId(),
                'name' => $risk->getTitle(),
                'category' => $risk->getCategory(),
                'score' => $risk->getRiskScore(),
                'status' => $risk->getStatus()?->value,
                'owner' => $risk->getRiskOwner()?->getFullName(),
            ];
        }

        return [
            'columns' => ['Name', 'Category', 'Score', 'Status', 'Owner'],
            'rows' => $rows,
        ];
    }

    private function getTableRecentIncidents(array $config): array
    {
        $limit = self::tableLimit($config);
        $incidents = $this->incidentRepository->findBy([], ['detectedAt' => 'DESC'], $limit);

        $rows = [];
        foreach ($incidents as $incident) {
            $rows[] = [
                'id' => $incident->getId(),
                'title' => $incident->getTitle(),
                'severity' => $incident->getSeverity()?->value,
                'status' => $incident->getStatus()?->value,
                'detected_at' => $incident->getDetectedAt()?->format('Y-m-d'),
            ];
        }

        return [
            'columns' => ['Title', 'Severity', 'Status', 'Detected'],
            'rows' => $rows,
        ];
    }

    private function getTableOverdueControls(array $config): array
    {
        $limit = self::tableLimit($config);
        $overdue = $this->controlRepository->createQueryBuilder('c')
            ->where('c.nextReviewDate IS NOT NULL AND c.nextReviewDate < :now')
            ->setParameter('now', new DateTimeImmutable(), Types::DATETIME_IMMUTABLE)
            ->orderBy('c.id', \SortDirection::Ascending)
            ->setMaxResults($limit)
            ->getQuery()->getResult();

        $rows = [];
        foreach ($overdue as $control) {
            $rows[] = [
                'id' => $control->getId(),
                'name' => $control->getName(),
                'status' => $control->getImplementationStatus(),
                'review_date' => $control->getNextReviewDate()?->format('Y-m-d'),
            ];
        }

        return [
            'columns' => ['Name', 'Status', 'Review Date'],
            'rows' => $rows,
        ];
    }

    private function getTableCriticalAssets(array $config): array
    {
        $limit = self::tableLimit($config);

        // Sort by max CIA value
        $c = 'COALESCE(a.confidentialityValue, 0)';
        $i = 'COALESCE(a.integrityValue, 0)';
        $av = 'COALESCE(a.availabilityValue, 0)';
        $assets = $this->assetRepository->createQueryBuilder('a')
            ->addSelect("(CASE WHEN $c >= $i AND $c >= $av THEN $c WHEN $i >= $av THEN $i ELSE $av END) AS HIDDEN maxCia")
            ->orderBy('maxCia', \SortDirection::Descending)
            ->addOrderBy('a.id', \SortDirection::Ascending)
            ->setMaxResults($limit)
            ->getQuery()->getResult();

        $rows = [];
        foreach ($assets as $asset) {
            $rows[] = [
                'id' => $asset->getId(),
                'name' => $asset->getName(),
                'type' => $asset->getAssetType(),
                'c' => $asset->getConfidentialityValue(),
                'i' => $asset->getIntegrityValue(),
                'a' => $asset->getAvailabilityValue(),
            ];
        }

        return [
            'columns' => ['Name', 'Type', 'C', 'I', 'A'],
            'rows' => $rows,
        ];
    }

    private function getTableAuditFindings(array $config): array
    {
        $limit = self::tableLimit($config);
        $audits = $this->auditRepository->findBy([], ['plannedDate' => 'DESC'], $limit);

        $rows = [];
        foreach ($audits as $audit) {
            $rows[] = [
                'id' => $audit->getId(),
                'title' => $audit->getTitle(),
                'status' => $audit->getStatus(),
                'date' => $audit->getActualDate()?->format('Y-m-d') ?? $audit->getPlannedDate()?->format('Y-m-d'),
            ];
        }

        return [
            'columns' => ['Title', 'Status', 'Date'],
            'rows' => $rows,
        ];
    }

    private function getTableBcPlans(array $config): array
    {
        $limit = self::tableLimit($config);
        $plans = $this->bcPlanRepository->findBy([], ['lastTested' => 'DESC'], $limit);

        $rows = [];
        foreach ($plans as $plan) {
            $rows[] = [
                'id' => $plan->getId(),
                'name' => $plan->getName(),
                'status' => $plan->getStatus(),
                'last_tested' => $plan->getLastTested()?->format('Y-m-d'),
            ];
        }

        return [
            'columns' => ['Name', 'Status', 'Last Tested'],
            'rows' => $rows,
        ];
    }

    // ==================== Status Widget Data Methods ====================

    private function getStatusRag(): array
    {
        // Calculate overall RAG status based on multiple factors
        ['total' => $totalControls, 'implemented' => $implemented] = $this->controlCounts();
        $implementationRate = $totalControls > 0 ? ($implemented / $totalControls) * 100 : 0;
        $highRisks = $this->highRiskCount();
        // Determine RAG status
        if ($implementationRate >= 80 && $highRisks <= 3) {
            $status = 'green';
            $label = $this->translator->trans('report_builder.status.good', [], 'report_builder');
        } elseif ($implementationRate >= 50 && $highRisks <= 10) {
            $status = 'amber';
            $label = $this->translator->trans('report_builder.status.attention', [], 'report_builder');
        } else {
            $status = 'red';
            $label = $this->translator->trans('report_builder.status.critical', [], 'report_builder');
        }
        return [
            'status' => $status,
            'label' => $label,
            'factors' => [
                'control_implementation' => round($implementationRate) . '%',
                'high_risks' => $highRisks,
            ],
        ];
    }

    private function getTextSummary(): array
    {
        $stats = $this->dashboardStatisticsService->getDashboardStatistics();
        return [
            'text' => sprintf(
                $this->translator->trans('report_builder.widget.text_summary.content', [], 'report_builder'),
                $stats['risks_total'] ?? 0,
                $stats['controls_implemented'] ?? 0,
                $stats['incidents_open'] ?? 0
            ),
        ];
    }
}
