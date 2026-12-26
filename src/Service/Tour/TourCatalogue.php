<?php

declare(strict_types=1);

namespace App\Service\Tour;

/**
 * The steps of every guided tour, as one table. A role tour is one working task
 * (overview → record → what to do there) in at most six steps, and every step
 * points at a place on its page: `target` lists `[data-tour]` anchors in order of
 * preference ("|"), the first one visible is used.
 *
 * A step with a `record` opens a real record of the organisation
 * ({@see TourRecordFinder}). Without one it stays on the page of its `route`, points
 * at the empty list and shows `body_empty`.
 *
 * Texts: guided_tour.<tour>.step.<id>.{title,body,body_empty}.
 *
 * @phpstan-type TourRow array{icon: string, route: string, target: string, params?: array<string, string>, module?: string, record?: string, placement?: string}
 */
final class TourCatalogue
{
    /** @var array<string, array<string, TourRow>> */
    public const array TOURS = [
        'junior' => [
            'overview' => ['icon' => 'ui-stars', 'route' => 'app_dashboard', 'target' => 'journey|management-kpis'],
            'menu' => ['icon' => 'nav-grid', 'route' => 'app_dashboard', 'target' => 'mega-menu|menu-button', 'placement' => 'right'],
            'search' => ['icon' => 'ui-search', 'route' => 'app_dashboard', 'target' => 'search'],
            'due' => ['icon' => 'ui-inbox', 'route' => 'app_my_day', 'target' => 'my-day'],
            'asset' => ['icon' => 'nav-boxes', 'route' => 'app_asset_index', 'target' => 'record-status', 'record' => 'asset', 'module' => 'assets'],
            'open_control' => ['icon' => 'nav-clipboard-check', 'route' => 'app_soa_index', 'params' => ['status' => 'not_started'], 'target' => 'list', 'module' => 'controls'],
        ],
        'risk_owner' => [
            'due' => ['icon' => 'ui-inbox', 'route' => 'app_my_day', 'target' => 'my-day'],
            'list' => ['icon' => 'nav-list-ordered', 'route' => 'app_risk_index', 'target' => 'list', 'module' => 'risks'],
            'own_risk' => ['icon' => 'status-warning', 'route' => 'app_risk_index', 'target' => 'record-status', 'record' => 'own_risk', 'module' => 'risks'],
            'confirm' => ['icon' => 'ui-check', 'route' => 'app_risk_index', 'target' => 'review-confirm|record-status', 'record' => 'own_risk', 'module' => 'risks'],
        ],
        'isb' => [
            'due' => ['icon' => 'ui-inbox', 'route' => 'app_my_day', 'target' => 'my-day'],
            'incident' => ['icon' => 'status-critical', 'route' => 'app_incident_index', 'target' => 'record-status', 'record' => 'incident', 'module' => 'incidents'],
            'incident_links' => ['icon' => 'nav-link', 'route' => 'app_incident_index', 'target' => 'record-links|record-status', 'record' => 'incident', 'module' => 'incidents'],
            'top_risk' => ['icon' => 'status-warning', 'route' => 'app_risk_index', 'target' => 'record-status', 'record' => 'risk', 'module' => 'risks'],
            'evidence' => ['icon' => 'nav-list-check', 'route' => 'app_soa_index', 'target' => 'control-evidence', 'record' => 'control', 'module' => 'controls'],
            'duties' => ['icon' => 'ui-calendar', 'route' => 'app_recurring_duty_index', 'target' => 'list'],
        ],
        'isb_setup' => [
            'context' => ['icon' => 'nav-bullseye', 'route' => 'app_context_index', 'target' => 'context|page-actions', 'module' => 'core'],
            'registers' => ['icon' => 'nav-list-ordered', 'route' => 'app_register_index', 'target' => 'list'],
            'soa' => ['icon' => 'nav-clipboard-check', 'route' => 'app_soa_index', 'target' => 'list', 'module' => 'controls'],
            'suggestions' => ['icon' => 'nav-magic', 'route' => 'app_suggestion_index', 'target' => 'list'],
            'workflows' => ['icon' => 'nav-process', 'route' => 'app_workflow_index', 'target' => 'workflows', 'module' => 'core'],
            'audit_log' => ['icon' => 'nav-journal-text', 'route' => 'app_audit_log_index', 'target' => 'list'],
        ],
        'ciso' => [
            'key_figures' => ['icon' => 'nav-heart-pulse', 'route' => 'app_dashboard_ciso', 'target' => 'kpis'],
            'exposure' => ['icon' => 'nav-bar-chart', 'route' => 'app_dashboard_ciso', 'target' => 'risk-exposure|kpis', 'module' => 'risks'],
            'top_risk' => ['icon' => 'status-warning', 'route' => 'app_risk_index', 'target' => 'record-status', 'record' => 'risk', 'module' => 'risks'],
            'due' => ['icon' => 'ui-inbox', 'route' => 'app_dashboard_ciso', 'target' => 'obligations'],
            'board_report' => ['icon' => 'nav-file-earmark-text', 'route' => 'app_management_reports', 'target' => 'report-list'],
        ],
        'board' => [
            'to_decide' => ['icon' => 'regulator', 'route' => 'app_dashboard_board', 'target' => 'board-decisions'],
            'decision' => ['icon' => 'nav-clipboard-check', 'route' => 'app_management_decision_index', 'target' => 'record-status', 'record' => 'decision'],
            'management_review' => ['icon' => 'nav-clipboard-data', 'route' => 'app_management_review_index', 'target' => 'list'],
            'reports' => ['icon' => 'nav-file-earmark-text', 'route' => 'app_dashboard_board', 'target' => 'reports'],
            'due' => ['icon' => 'ui-inbox', 'route' => 'app_my_day', 'target' => 'my-day'],
        ],
        'auditor' => [
            'key_figures' => ['icon' => 'nav-heart-pulse', 'route' => 'app_dashboard_auditor', 'target' => 'kpis'],
            'control' => ['icon' => 'nav-clipboard-check', 'route' => 'app_soa_index', 'target' => 'control-implementation', 'record' => 'control', 'module' => 'controls'],
            'evidence' => ['icon' => 'nav-list-check', 'route' => 'app_soa_index', 'target' => 'control-evidence', 'record' => 'control', 'module' => 'controls'],
            'policy' => ['icon' => 'nav-file-earmark-text', 'route' => 'app_document_index', 'target' => 'record-status', 'record' => 'policy'],
            'package' => ['icon' => 'nav-download', 'route' => 'app_certification_bundle_index', 'target' => 'audit-package'],
        ],
        'cm' => [
            'coverage' => ['icon' => 'nav-grid', 'route' => 'app_dashboard_compliance_manager', 'target' => 'coverage-heatmap', 'module' => 'compliance'],
            'framework' => ['icon' => 'nav-bullseye', 'route' => 'app_compliance_index', 'target' => 'framework-next', 'record' => 'framework', 'module' => 'compliance'],
            'mappings' => ['icon' => 'nav-process', 'route' => 'app_compliance_mapping_hub', 'target' => 'mapping-stats', 'module' => 'compliance'],
            'review' => ['icon' => 'status-ok', 'route' => 'app_compliance_mapping_seed_review', 'target' => 'mapping-review', 'module' => 'compliance'],
            'reuse' => ['icon' => 'util-refresh', 'route' => 'app_data_reuse_hub', 'target' => 'reuse-saved', 'module' => 'compliance'],
        ],
        'risk_manager' => [
            'key_figures' => ['icon' => 'nav-bar-chart', 'route' => 'app_dashboard_risk_manager', 'target' => 'kpis'],
            'appetite' => ['icon' => 'nav-bullseye', 'route' => 'app_risk_appetite_index', 'target' => 'list', 'module' => 'risks'],
            'top_risk' => ['icon' => 'status-warning', 'route' => 'app_risk_index', 'target' => 'record-status', 'record' => 'risk', 'module' => 'risks'],
            'plan' => ['icon' => 'nav-workflow', 'route' => 'app_risk_treatment_plan_index', 'target' => 'record-status', 'record' => 'treatment_plan', 'module' => 'risks'],
            'board_acceptance' => ['icon' => 'nav-clipboard-check', 'route' => 'app_management_decision_index', 'target' => 'list'],
            'duties' => ['icon' => 'ui-calendar', 'route' => 'app_recurring_duty_index', 'target' => 'list'],
        ],
        'bcm' => [
            'key_figures' => ['icon' => 'recovery', 'route' => 'app_dashboard_bcm', 'target' => 'kpis', 'module' => 'bcm'],
            'process' => ['icon' => 'nav-process', 'route' => 'app_business_process_index', 'target' => 'record-status', 'record' => 'process', 'module' => 'bcm'],
            'plan' => ['icon' => 'nav-workflow', 'route' => 'app_bc_plan_index', 'target' => 'record-status', 'record' => 'bc_plan', 'module' => 'bcm'],
            'exercise' => ['icon' => 'nav-stars', 'route' => 'app_bc_exercise_index', 'target' => 'list', 'module' => 'bcm'],
            'crisis_team' => ['icon' => 'nav-people', 'route' => 'app_crisis_team_index', 'target' => 'list', 'module' => 'bcm'],
        ],
        'dpo' => [
            'open_breaches' => ['icon' => 'nav-shield-alert', 'route' => 'app_dashboard_dpo', 'target' => 'open-breaches', 'module' => 'privacy'],
            'breach' => ['icon' => 'status-warning', 'route' => 'app_data_breach_index', 'target' => 'record-status', 'record' => 'breach', 'module' => 'privacy'],
            'activity' => ['icon' => 'nav-list-ordered', 'route' => 'app_processing_activity_index', 'target' => 'record-status', 'record' => 'processing_activity', 'module' => 'privacy'],
            'dpia' => ['icon' => 'compliance-shield', 'route' => 'app_dpia_index', 'target' => 'list', 'module' => 'privacy'],
            'requests' => ['icon' => 'ui-inbox', 'route' => 'app_data_subject_request_index', 'target' => 'list', 'module' => 'privacy'],
            'due' => ['icon' => 'ui-inbox', 'route' => 'app_my_day', 'target' => 'my-day', 'module' => 'privacy'],
        ],
        'mris' => [
            'soa_column' => ['icon' => 'nav-grid', 'route' => 'app_soa_index', 'target' => 'mris-soa-column', 'module' => 'mris'],
            'kpi_score' => ['icon' => 'nav-dashboard', 'route' => 'app_mris_kpis', 'target' => 'mris-score-card', 'module' => 'mris'],
            'mri_disclaimer' => ['icon' => 'status-warning', 'route' => 'app_mris_kpis', 'target' => 'mris-disclaimer', 'module' => 'mris', 'placement' => 'top'],
            'wizards' => ['icon' => 'nav-magic', 'route' => 'app_mris_kpis', 'target' => 'mris-wizards', 'module' => 'mris'],
            'ai_agents' => ['icon' => 'nav-robot', 'route' => 'app_ai_agents_index', 'target' => 'mris-ai-inventory', 'module' => 'mris'],
            'glossar' => ['icon' => 'nav-book', 'route' => 'app_mris_glossar', 'target' => 'mris-glossar', 'module' => 'mris'],
        ],
        'mapping' => [
            'what_is_mapping' => ['icon' => 'nav-process', 'route' => 'app_compliance_mapping_hub', 'target' => 'mapping-intro', 'module' => 'compliance'],
            'seeds' => ['icon' => 'ui-check', 'route' => 'app_compliance_mapping_seed_review', 'target' => 'mapping-review', 'module' => 'compliance'],
            'quality' => ['icon' => 'nav-dashboard', 'route' => 'app_mapping_quality_dashboard', 'target' => 'mapping-quality', 'module' => 'compliance'],
            'gaps' => ['icon' => 'status-warning', 'route' => 'app_mapping_quality_gaps', 'target' => 'mapping-gaps', 'module' => 'compliance', 'placement' => 'top'],
            'inheritance' => ['icon' => 'util-refresh', 'route' => 'app_data_reuse_hub', 'target' => 'reuse-inheritance|reuse-saved', 'module' => 'compliance'],
        ],
    ];
}
