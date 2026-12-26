<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Tenant;
use App\Entity\User;
use App\Http\PageAccess;
use App\Repository\GuidedTourStepOverrideRepository;
use App\Repository\RiskRepository;
use App\Security\Persona\Persona;
use App\Security\Persona\PersonaResolver;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Optional-Dependency-Sicht: ModuleConfigurationService wird injiziert,
 * wenn verfügbar — andernfalls werden Modul-Zusatz-Stopps übersprungen
 * (Tests + frische Installationen brauchen den Service nicht).
 *
 * Analog optional: GuidedTourStepOverrideRepository für P5 Tenant-Override.
 */

/**
 * GuidedTour-Service.
 *
 * Liefert rollenbasierte Tour-Definitionen (Step-Listen) an den
 * Frontend-Stimulus-Controller als JSON. Steps referenzieren
 * Translation-Keys (`guided_tour.<role>.step.<n>.title/body`),
 * Target-Selektoren (DOM-Anker) und optionale URLs für
 * Mehr-Seiten-Touren.
 *
 * Auto-Zuordnung: die Tour der Persona ({@see Persona::tour()}).
 *
 * Der User kann im Banner die Auto-Zuordnung überschreiben.
 *
 * Modul-Awareness (Phase C): BSI/GDPR/BCM-spezifische Zusatz-Stopps
 * werden dynamisch an Junior-/ISB-Touren angehängt.
 */
final class GuidedTourService
{
    public const TOUR_JUNIOR = 'junior';
    public const TOUR_CM = 'cm';
    public const TOUR_CISO = 'ciso';
    public const TOUR_ISB = 'isb';
    public const TOUR_RISK_OWNER = 'risk_owner';
    public const TOUR_AUDITOR = 'auditor';
    /** Top management (ROLE_TOP_MGMT) and group CISO — ISO 27001 5.1/9.3, NIS-2 Art. 20. */
    public const TOUR_BOARD = 'board';
    /** Risk manager — criteria, register, treatment, acceptance (ISO 27001 6.1.2/6.1.3, 8.2/8.3). */
    public const TOUR_RISK_MANAGER = 'risk_manager';
    /** BCM officer — BIA, plans, exercises, crisis team (ISO 22301 8.2–8.5). */
    public const TOUR_BCM = 'bcm';
    /** Data protection officer — records of processing, DPIA, breaches, requests (GDPR Art. 30, 33–35, 15–22). */
    public const TOUR_DPO = 'dpo';
    /**
     * Topic-Tour MRIS — themenbezogen, nicht rollenbezogen. Wird zusätzlich
     * zur Auto-Detect-Rollentour angeboten (ROLE_USER, nicht ROLE_AUDITOR).
     */
    public const TOUR_MRIS = 'mris';
    /**
     * Topic-Tour MAPPING — themenbezogen, nicht rollenbezogen. Erklärt
     * beginners (IT-/9001-Hintergrund) das Mapping-Konzept: Brücke,
     * Data-Reuse/Vererbung, Coverage, Confidence/MQS, Lifecycle.
     */
    public const TOUR_MAPPING = 'mapping';

    /** @var list<string> */
    public const ALL_TOURS = [
        self::TOUR_JUNIOR,
        self::TOUR_CM,
        self::TOUR_CISO,
        self::TOUR_ISB,
        self::TOUR_RISK_OWNER,
        self::TOUR_AUDITOR,
        self::TOUR_BOARD,
        self::TOUR_RISK_MANAGER,
        self::TOUR_BCM,
        self::TOUR_DPO,
        self::TOUR_MRIS,
        self::TOUR_MAPPING,
    ];

    public function __construct(
        private readonly PersonaResolver $personaResolver,
        private readonly ?ModuleConfigurationService $moduleConfig = null,
        private readonly ?GuidedTourStepOverrideRepository $overrideRepository = null,
        private readonly ?TenantContext $tenantContext = null,
        private readonly ?UrlGeneratorInterface $urlGenerator = null,
        private readonly ?RequestStack $requestStack = null,
        private readonly ?RiskRepository $riskRepository = null,
        private readonly ?PageAccess $pageAccess = null,
    ) {
    }

    /**
     * Generiere Locale-aware URL aus Route-Name. Fallback null wenn
     * UrlGenerator nicht verfügbar (Tests ohne volle Router-Wiring).
     */
    private function urlFor(?string $routeName, array $params = []): ?string
    {
        if ($routeName === null || $this->urlGenerator === null) {
            return null;
        }
        $locale = $this->requestStack?->getCurrentRequest()?->getLocale() ?? 'de';
        try {
            return $this->urlGenerator->generate($routeName, array_merge(['_locale' => $locale], $params));
        } catch (\Symfony\Component\Routing\Exception\ExceptionInterface) {
            return null;
        }
    }

    /**
     * Prüft Override-Repository für einen gegebenen Step. Gibt Override-
     * Texte zurück oder null wenn Default gelten sollen.
     *
     * @return array{title: string, body: string}|null
     */
    public function resolveOverride(string $tourId, string $stepId, string $locale): ?array
    {
        if ($this->overrideRepository === null) {
            return null;
        }
        $tenant = $this->tenantContext?->getCurrentTenant();
        $override = $this->overrideRepository->findEffective($tenant, $tourId, $stepId, $locale);
        if ($override === null) {
            return null;
        }
        return [
            'title' => $override->getTitleOverride() ?? '',
            'body' => $override->getBodyOverride() ?? '',
        ];
    }

    /**
     * Die Tour der Persona des Nutzers ({@see PersonaResolver}). Der Nutzer
     * kann im Banner und im Nutzermenü eine andere wählen.
     */
    public function autoDetectTour(User $user): string
    {
        $persona = $this->personaResolver->primaryOf($user);
        // A risk owner is whoever owns a risk, not only who holds ROLE_FUNCTION_OWNER.
        if ($persona === Persona::USER && ($this->riskRepository?->countOwnedBy($user) ?? 0) > 0) {
            return self::TOUR_RISK_OWNER;
        }

        return $persona->tour();
    }

    /**
     * Step-Definition für eine Tour. Jeder Step referenziert
     * Translation-Keys, nicht ausformulierten Text.
     *
     * @return list<array{
     *   id: string,
     *   target: string|null,
     *   title_key: string,
     *   body_key: string,
     *   url: string|null,
     *   placement: string
     * }>
     */
    public function stepsFor(string $tourId): array
    {
        $base = match ($tourId) {
            self::TOUR_JUNIOR => $this->juniorSteps(),
            self::TOUR_CM => $this->cmSteps(),
            self::TOUR_CISO => $this->cisoSteps(),
            self::TOUR_ISB => $this->isbSteps(),
            self::TOUR_RISK_OWNER => $this->riskOwnerSteps(),
            self::TOUR_AUDITOR => $this->auditorSteps(),
            self::TOUR_BOARD => $this->boardSteps(),
            self::TOUR_RISK_MANAGER => $this->riskManagerSteps(),
            self::TOUR_BCM => $this->bcmSteps(),
            self::TOUR_DPO => $this->dpoSteps(),
            // The whole tour belongs to the module: a step that forgot its `module` key must not stay behind.
            self::TOUR_MRIS => array_map(static fn (array $step): array => $step + ['module' => 'mris'], $this->mrisSteps()),
            self::TOUR_MAPPING => $this->mappingSteps(),
            default => [],
        };

        // Modul-bedingte Zusatz-Stopps — nur für Junior und ISB sinnvoll
        // (operative Rollen, die mit den Domain-Modulen arbeiten).
        if (in_array($tourId, [self::TOUR_JUNIOR, self::TOUR_ISB], true)) {
            $base = array_merge($base, $this->moduleAddonSteps());
        }

        // Concern C fix (2026-05-27): Filter out steps that require a module
        // which is not active for this tenant.  Steps declare an optional
        // `module` key — if the module key is present and the module is NOT
        // active, the step is silently dropped.  This prevents the tour from
        // pointing at empty-state pages or "access denied" screens.
        if ($this->moduleConfig !== null) {
            $base = array_values(array_filter(
                $base,
                fn (array $step): bool =>
                    !isset($step['module']) || $this->moduleConfig->isModuleActive($step['module'])
            ));
        }

        return $base;
    }

    /**
     * The steps the logged-in person can walk: a step whose page would answer
     * "access denied" is left out ({@see PageAccess}). Every tour can be started
     * by everyone (/help/tour), so the filter is here and not in the menus.
     *
     * @return list<array{id: string, target: string|null, title_key: string, body_key: string, url: string|null, placement: string}>
     */
    public function walkableStepsFor(string $tourId): array
    {
        return array_values(array_filter(
            $this->stepsFor($tourId),
            fn (array $step): bool => $step['url'] === null || ($this->pageAccess?->allows($step['url']) ?? true),
        ));
    }

    /**
     * What to do after the last step: the first task of the list the person may
     * open. My Day closes every list, it is open to everybody.
     *
     * @return array{label_key: string, url: string}|null
     */
    public function nextActionFor(string $tourId): ?array
    {
        $tasks = match ($tourId) {
            self::TOUR_JUNIOR => [['first_asset', 'app_asset_new', 'assets']],
            self::TOUR_CM, self::TOUR_MAPPING => [['review_mappings', 'app_compliance_mapping_seed_review', 'compliance']],
            self::TOUR_CISO => [['board_report', 'app_management_reports', null]],
            self::TOUR_AUDITOR => [['audit_package', 'app_certification_bundle_index', null]],
            self::TOUR_BOARD => [['decisions', 'app_management_decision_index', null]],
            self::TOUR_RISK_MANAGER => [['new_risk', 'app_risk_new', 'risks']],
            self::TOUR_BCM => [['processes', 'app_business_process_index', 'bcm']],
            self::TOUR_DPO => [['records', 'app_processing_activity_index', 'privacy']],
            self::TOUR_MRIS => [['mris_kpis', 'app_mris_kpis', 'mris']],
            default => [],
        };
        foreach ([...$tasks, ['my_day', 'app_my_day', null]] as [$key, $route, $module]) {
            $url = $this->urlFor($route);
            if ($url !== null
                && ($module === null || ($this->moduleConfig?->isModuleActive($module) ?? true))
                && ($this->pageAccess?->allows($url) ?? true)
            ) {
                return ['label_key' => 'guided_tour.next.' . $key, 'url' => $url];
            }
        }

        return null;
    }

    /**
     * Extra-Stopps die nur hinzugefügt werden, wenn das jeweilige Modul
     * aktiv ist. Translation-Keys liegen unter `guided_tour.modules.*`.
     *
     * @return list<array{id: string, target: string|null, title_key: string, body_key: string, url: string|null, placement: string}>
     */
    private function moduleAddonSteps(): array
    {
        if ($this->moduleConfig === null) {
            return [];
        }

        $addons = [];
        if ($this->moduleConfig->isModuleActive('privacy')) {
            $addons[] = [
                'id' => 'module-gdpr', 'icon' => 'nav-people', 'target' => null,
                'title_key' => 'guided_tour.modules.gdpr.title', 'body_key' => 'guided_tour.modules.gdpr.body',
                'url' => null, 'placement' => 'center',
            ];
        }
        if ($this->moduleConfig->isModuleActive('bcm')) {
            $addons[] = [
                'id' => 'module-bcm', 'icon' => 'recovery', 'target' => null,
                'title_key' => 'guided_tour.modules.bcm.title', 'body_key' => 'guided_tour.modules.bcm.body',
                'url' => null, 'placement' => 'center',
            ];
        }
        return $addons;
    }

    /** @return list<array{id: string, target: string|null, title_key: string, body_key: string, url: string|null, placement: string}> */
    private function juniorSteps(): array
    {
        $dashboard = $this->urlFor('app_dashboard');
        $assets = $this->urlFor('app_asset_index');
        $nextControl = $this->urlFor('app_soa_index', ['status' => 'not_started']);
        return [
            ['id' => 'welcome', 'icon' => 'ui-stars', 'target' => null, 'title_key' => 'guided_tour.junior.step.welcome.title', 'body_key' => 'guided_tour.junior.step.welcome.body', 'url' => $dashboard, 'placement' => 'center'],
            ['id' => 'mega-menu', 'icon' => 'nav-grid', 'target' => '[data-tour="mega-menu"]', 'title_key' => 'guided_tour.junior.step.mega_menu.title', 'body_key' => 'guided_tour.junior.step.mega_menu.body', 'url' => $dashboard, 'placement' => 'bottom'],
            ['id' => 'kpis', 'icon' => 'nav-dashboard', 'target' => '[data-tour="management-kpis"]', 'title_key' => 'guided_tour.junior.step.kpis.title', 'body_key' => 'guided_tour.junior.step.kpis.body', 'url' => $dashboard, 'placement' => 'top'],
            ['id' => 'iso9001-bridge', 'icon' => 'nav-link', 'target' => null, 'title_key' => 'guided_tour.junior.step.iso9001_bridge.title', 'body_key' => 'guided_tour.junior.step.iso9001_bridge.body', 'url' => $dashboard, 'placement' => 'center'],
            ['id' => 'command-palette', 'icon' => 'ui-magic', 'target' => null, 'title_key' => 'guided_tour.junior.step.command_palette.title', 'body_key' => 'guided_tour.junior.step.command_palette.body', 'url' => $dashboard, 'placement' => 'center'],
            ['id' => 'first-asset', 'icon' => 'nav-boxes', 'target' => null, 'title_key' => 'guided_tour.junior.step.first_asset.title', 'body_key' => 'guided_tour.junior.step.first_asset.body', 'url' => $assets, 'placement' => 'center'],
            ['id' => 'next-control', 'module' => 'controls', 'icon' => 'nav-clipboard-check', 'target' => null, 'title_key' => 'guided_tour.junior.step.next_control.title', 'body_key' => 'guided_tour.junior.step.next_control.body', 'url' => $nextControl, 'placement' => 'center'],
            ['id' => 'shortcuts-hint', 'icon' => 'cpu', 'target' => null, 'title_key' => 'guided_tour.junior.step.shortcuts.title', 'body_key' => 'guided_tour.junior.step.shortcuts.body', 'url' => $dashboard, 'placement' => 'center'],
        ];
    }

    /** @return list<array{id: string, target: string|null, title_key: string, body_key: string, url: string|null, placement: string}> */
    private function cmSteps(): array
    {
        $dashboard = $this->urlFor('app_dashboard');
        $frameworks = $this->urlFor('app_compliance_index');
        $mapping = $this->urlFor('app_compliance_mapping_hub');
        $reuse = $this->urlFor('app_data_reuse_hub');
        $seedReview = $this->urlFor('app_compliance_mapping_seed_review');
        return [
            ['id' => 'welcome', 'icon' => 'ui-stars', 'target' => null, 'title_key' => 'guided_tour.cm.step.welcome.title', 'body_key' => 'guided_tour.cm.step.welcome.body', 'url' => $dashboard, 'placement' => 'center'],
            // module: compliance — framework-dashboard only meaningful when compliance module active
            ['id' => 'framework-dashboard', 'module' => 'compliance', 'icon' => 'nav-dashboard', 'target' => null, 'title_key' => 'guided_tour.cm.step.framework_dashboard.title', 'body_key' => 'guided_tour.cm.step.framework_dashboard.body', 'url' => $frameworks, 'placement' => 'center'],
            // module: compliance — mapping-hub requires compliance module
            ['id' => 'mapping-hub', 'module' => 'compliance', 'icon' => 'nav-process', 'target' => null, 'title_key' => 'guided_tour.cm.step.mapping_hub.title', 'body_key' => 'guided_tour.cm.step.mapping_hub.body', 'url' => $mapping, 'placement' => 'center'],
            // module: compliance — data-reuse-hub requires compliance module
            ['id' => 'reuse-hub', 'module' => 'compliance', 'icon' => 'util-refresh', 'target' => null, 'title_key' => 'guided_tour.cm.step.reuse_hub.title', 'body_key' => 'guided_tour.cm.step.reuse_hub.body', 'url' => $reuse, 'placement' => 'center'],
            ['id' => 'seed-review', 'module' => 'compliance', 'icon' => 'status-ok', 'target' => null, 'title_key' => 'guided_tour.cm.step.seed_review.title', 'body_key' => 'guided_tour.cm.step.seed_review.body', 'url' => $seedReview, 'placement' => 'center'],
        ];
    }

    /** @return list<array{id: string, icon: string|null, target: string|null, title_key: string, body_key: string, url: string|null, placement: string}> */
    private function cisoSteps(): array
    {
        $cisoDash = $this->urlFor('app_dashboard_ciso');
        $managementReports = $this->urlFor('app_management_reports');
        $frameworks = $this->urlFor('app_analytics_compliance_frameworks');
        return [
            ['id' => 'welcome', 'icon' => 'nav-shield-lock', 'target' => null, 'title_key' => 'guided_tour.ciso.step.welcome.title', 'body_key' => 'guided_tour.ciso.step.welcome.body', 'url' => $cisoDash, 'placement' => 'center'],
            ['id' => 'board-export', 'icon' => 'nav-file-earmark-text', 'target' => null, 'title_key' => 'guided_tour.ciso.step.board_export.title', 'body_key' => 'guided_tour.ciso.step.board_export.body', 'url' => $managementReports, 'placement' => 'center'],
            ['id' => 'key-figures', 'icon' => 'nav-heart-pulse', 'target' => null, 'title_key' => 'guided_tour.ciso.step.key_figures.title', 'body_key' => 'guided_tour.ciso.step.key_figures.body', 'url' => $cisoDash, 'placement' => 'center'],
            // module: analytics — framework matrix is gated behind the analytics module
            ['id' => 'framework-matrix', 'module' => 'analytics', 'icon' => 'nav-grid', 'target' => null, 'title_key' => 'guided_tour.ciso.step.framework_matrix.title', 'body_key' => 'guided_tour.ciso.step.framework_matrix.body', 'url' => $frameworks, 'placement' => 'center'],
        ];
    }

    /** @return list<array{id: string, icon: string|null, target: string|null, title_key: string, body_key: string, url: string|null, placement: string}> */
    private function isbSteps(): array
    {
        $dashboard = $this->urlFor('app_dashboard');
        $soa = $this->urlFor('app_soa_index');
        $risks = $this->urlFor('app_risk_index');
        $incidents = $this->urlFor('app_incident_index');
        $workflows = $this->urlFor('app_workflow_index');
        $auditLog = $this->urlFor('app_audit_log_index');
        $myDay = $this->urlFor('app_my_day');
        $context = $this->urlFor('app_context_index');
        $registers = $this->urlFor('app_register_index');
        $duties = $this->urlFor('app_recurring_duty_index');
        $suggestions = $this->urlFor('app_suggestion_index');
        return [
            ['id' => 'welcome', 'icon' => 'ui-stars', 'target' => null, 'title_key' => 'guided_tour.isb.step.welcome.title', 'body_key' => 'guided_tour.isb.step.welcome.body', 'url' => $dashboard, 'placement' => 'center'],
            // module: controls — SoA requires the controls module
            ['id' => 'soa', 'module' => 'controls', 'icon' => 'nav-clipboard-check', 'target' => null, 'title_key' => 'guided_tour.isb.step.soa.title', 'body_key' => 'guided_tour.isb.step.soa.body', 'url' => $soa, 'placement' => 'center'],
            // module: risks — the risk register is the ISB's daily core artefact (ISO 27001 Cl. 6.1.2)
            ['id' => 'risk', 'module' => 'risks', 'icon' => 'status-warning', 'target' => null, 'title_key' => 'guided_tour.isb.step.risk.title', 'body_key' => 'guided_tour.isb.step.risk.body', 'url' => $risks, 'placement' => 'center'],
            // module: incidents — incident management requires the incidents module
            ['id' => 'incidents', 'module' => 'incidents', 'icon' => 'status-warning', 'target' => null, 'title_key' => 'guided_tour.isb.step.incidents.title', 'body_key' => 'guided_tour.isb.step.incidents.body', 'url' => $incidents, 'placement' => 'center'],
            // workflows module: core (workflows are always available with core)
            ['id' => 'workflows', 'module' => 'core', 'icon' => 'nav-process', 'target' => null, 'title_key' => 'guided_tour.isb.step.workflows.title', 'body_key' => 'guided_tour.isb.step.workflows.body', 'url' => $workflows, 'placement' => 'center'],
            // audit-log: no module gate (ROLE_ADMIN only: walkableStepsFor() leaves it out for everybody else)
            ['id' => 'audit-log', 'icon' => 'nav-journal-text', 'target' => null, 'title_key' => 'guided_tour.isb.step.audit_log.title', 'body_key' => 'guided_tour.isb.step.audit_log.body', 'url' => $auditLog, 'placement' => 'center'],
            // Wave-1 pages: what is due (My Day), context + registers (4.1–7.4), recurring duties, suggestions
            ['id' => 'my-day', 'icon' => 'ui-inbox', 'target' => null, 'title_key' => 'guided_tour.isb.step.my_day.title', 'body_key' => 'guided_tour.isb.step.my_day.body', 'url' => $myDay, 'placement' => 'center'],
            ['id' => 'context', 'module' => 'core', 'icon' => 'nav-process', 'target' => null, 'title_key' => 'guided_tour.isb.step.context.title', 'body_key' => 'guided_tour.isb.step.context.body', 'url' => $context, 'placement' => 'center'],
            ['id' => 'registers', 'icon' => 'nav-list-ordered', 'target' => null, 'title_key' => 'guided_tour.isb.step.registers.title', 'body_key' => 'guided_tour.isb.step.registers.body', 'url' => $registers, 'placement' => 'center'],
            ['id' => 'duties', 'icon' => 'ui-calendar', 'target' => null, 'title_key' => 'guided_tour.isb.step.duties.title', 'body_key' => 'guided_tour.isb.step.duties.body', 'url' => $duties, 'placement' => 'center'],
            ['id' => 'suggestions', 'icon' => 'nav-magic', 'target' => null, 'title_key' => 'guided_tour.isb.step.suggestions.title', 'body_key' => 'guided_tour.isb.step.suggestions.body', 'url' => $suggestions, 'placement' => 'center'],
        ];
    }

    /** @return list<array{id: string, icon: string|null, target: string|null, title_key: string, body_key: string, url: string|null, placement: string}> */
    private function riskOwnerSteps(): array
    {
        $dashboard = $this->urlFor('app_dashboard');
        $risks = $this->urlFor('app_risk_index');
        $myDay = $this->urlFor('app_my_day');
        return [
            ['id' => 'welcome', 'icon' => 'ui-stars', 'target' => null, 'title_key' => 'guided_tour.risk_owner.step.welcome.title', 'body_key' => 'guided_tour.risk_owner.step.welcome.body', 'url' => $dashboard, 'placement' => 'center'],
            ['id' => 'my-risks', 'icon' => 'status-warning', 'target' => null, 'title_key' => 'guided_tour.risk_owner.step.my_risks.title', 'body_key' => 'guided_tour.risk_owner.step.my_risks.body', 'url' => $risks, 'placement' => 'center'],
            ['id' => 'my-day', 'icon' => 'ui-inbox', 'target' => null, 'title_key' => 'guided_tour.risk_owner.step.my_day.title', 'body_key' => 'guided_tour.risk_owner.step.my_day.body', 'url' => $myDay, 'placement' => 'center'],
        ];
    }

    /** @return list<array{id: string, icon: string|null, target: string|null, title_key: string, body_key: string, url: string|null, placement: string}> */
    private function auditorSteps(): array
    {
        $auditorDash = $this->urlFor('app_dashboard_auditor');
        $documents = $this->urlFor('app_document_index');
        $auditPackage = $this->urlFor('app_certification_bundle_index');
        return [
            ['id' => 'welcome', 'icon' => 'ui-search', 'target' => null, 'title_key' => 'guided_tour.auditor.step.welcome.title', 'body_key' => 'guided_tour.auditor.step.welcome.body', 'url' => $auditorDash, 'placement' => 'center'],
            ['id' => 'documents', 'icon' => 'nav-file-earmark-text', 'target' => null, 'title_key' => 'guided_tour.auditor.step.documents.title', 'body_key' => 'guided_tour.auditor.step.documents.body', 'url' => $documents, 'placement' => 'center'],
            ['id' => 'audit-package', 'icon' => 'nav-download', 'target' => null, 'title_key' => 'guided_tour.auditor.step.audit_package.title', 'body_key' => 'guided_tour.auditor.step.audit_package.body', 'url' => $auditPackage, 'placement' => 'center'],
        ];
    }

    /**
     * Risikomanagement: Kriterien, Register, Behandlung, Akzeptanz.
     *
     * @return list<array{id: string, icon: string|null, target: string|null, title_key: string, body_key: string, url: string|null, placement: string}>
     */
    private function riskManagerSteps(): array
    {
        $dash = $this->urlFor('app_dashboard_risk_manager');
        $appetite = $this->urlFor('app_risk_appetite_index');
        $risks = $this->urlFor('app_risk_index');
        $plans = $this->urlFor('app_risk_treatment_plan_index');
        $decisions = $this->urlFor('app_management_decision_index');
        $duties = $this->urlFor('app_recurring_duty_index');
        return [
            ['id' => 'welcome', 'icon' => 'nav-bar-chart', 'target' => null, 'title_key' => 'guided_tour.risk_manager.step.welcome.title', 'body_key' => 'guided_tour.risk_manager.step.welcome.body', 'url' => $dash, 'placement' => 'center'],
            ['id' => 'criteria', 'module' => 'risks', 'icon' => 'status-warning', 'target' => null, 'title_key' => 'guided_tour.risk_manager.step.criteria.title', 'body_key' => 'guided_tour.risk_manager.step.criteria.body', 'url' => $appetite, 'placement' => 'center'],
            ['id' => 'register', 'module' => 'risks', 'icon' => 'status-warning', 'target' => null, 'title_key' => 'guided_tour.risk_manager.step.register.title', 'body_key' => 'guided_tour.risk_manager.step.register.body', 'url' => $risks, 'placement' => 'center'],
            ['id' => 'treatment', 'module' => 'risks', 'icon' => 'nav-workflow', 'target' => null, 'title_key' => 'guided_tour.risk_manager.step.treatment.title', 'body_key' => 'guided_tour.risk_manager.step.treatment.body', 'url' => $plans, 'placement' => 'center'],
            ['id' => 'acceptance', 'icon' => 'nav-clipboard-check', 'target' => null, 'title_key' => 'guided_tour.risk_manager.step.acceptance.title', 'body_key' => 'guided_tour.risk_manager.step.acceptance.body', 'url' => $decisions, 'placement' => 'center'],
            ['id' => 'duties', 'icon' => 'ui-calendar', 'target' => null, 'title_key' => 'guided_tour.risk_manager.step.duties.title', 'body_key' => 'guided_tour.risk_manager.step.duties.body', 'url' => $duties, 'placement' => 'center'],
        ];
    }

    /**
     * BCM: BIA, Pläne, Übungen, Krisenstab (ISO 22301 8.2–8.5).
     *
     * @return list<array{id: string, icon: string|null, target: string|null, title_key: string, body_key: string, url: string|null, placement: string}>
     */
    private function bcmSteps(): array
    {
        $dash = $this->urlFor('app_dashboard_bcm');
        $processes = $this->urlFor('app_business_process_index');
        $plans = $this->urlFor('app_bc_plan_index');
        $exercises = $this->urlFor('app_bc_exercise_index');
        $crisis = $this->urlFor('app_crisis_team_index');
        return [
            ['id' => 'welcome', 'module' => 'bcm', 'icon' => 'recovery', 'target' => null, 'title_key' => 'guided_tour.bcm.step.welcome.title', 'body_key' => 'guided_tour.bcm.step.welcome.body', 'url' => $dash, 'placement' => 'center'],
            ['id' => 'bia', 'module' => 'bcm', 'icon' => 'nav-process', 'target' => null, 'title_key' => 'guided_tour.bcm.step.bia.title', 'body_key' => 'guided_tour.bcm.step.bia.body', 'url' => $processes, 'placement' => 'center'],
            ['id' => 'plans', 'module' => 'bcm', 'icon' => 'nav-workflow', 'target' => null, 'title_key' => 'guided_tour.bcm.step.plans.title', 'body_key' => 'guided_tour.bcm.step.plans.body', 'url' => $plans, 'placement' => 'center'],
            ['id' => 'exercises', 'module' => 'bcm', 'icon' => 'nav-stars', 'target' => null, 'title_key' => 'guided_tour.bcm.step.exercises.title', 'body_key' => 'guided_tour.bcm.step.exercises.body', 'url' => $exercises, 'placement' => 'center'],
            ['id' => 'crisis-team', 'module' => 'bcm', 'icon' => 'nav-people', 'target' => null, 'title_key' => 'guided_tour.bcm.step.crisis_team.title', 'body_key' => 'guided_tour.bcm.step.crisis_team.body', 'url' => $crisis, 'placement' => 'center'],
        ];
    }

    /**
     * Datenschutz: Verzeichnis, DSFA, Datenpannen, Betroffenenanfragen.
     *
     * @return list<array{id: string, icon: string|null, target: string|null, title_key: string, body_key: string, url: string|null, placement: string}>
     */
    private function dpoSteps(): array
    {
        $dash = $this->urlFor('app_dashboard_dpo');
        $vvt = $this->urlFor('app_processing_activity_index');
        $dpia = $this->urlFor('app_dpia_index');
        $breaches = $this->urlFor('app_data_breach_index');
        $requests = $this->urlFor('app_data_subject_request_index');
        return [
            ['id' => 'welcome', 'module' => 'privacy', 'icon' => 'nav-people', 'target' => null, 'title_key' => 'guided_tour.dpo.step.welcome.title', 'body_key' => 'guided_tour.dpo.step.welcome.body', 'url' => $dash, 'placement' => 'center'],
            ['id' => 'records', 'module' => 'privacy', 'icon' => 'nav-list-ordered', 'target' => null, 'title_key' => 'guided_tour.dpo.step.records.title', 'body_key' => 'guided_tour.dpo.step.records.body', 'url' => $vvt, 'placement' => 'center'],
            ['id' => 'dpia', 'module' => 'privacy', 'icon' => 'compliance-shield', 'target' => null, 'title_key' => 'guided_tour.dpo.step.dpia.title', 'body_key' => 'guided_tour.dpo.step.dpia.body', 'url' => $dpia, 'placement' => 'center'],
            ['id' => 'breaches', 'module' => 'privacy', 'icon' => 'status-warning', 'target' => null, 'title_key' => 'guided_tour.dpo.step.breaches.title', 'body_key' => 'guided_tour.dpo.step.breaches.body', 'url' => $breaches, 'placement' => 'center'],
            ['id' => 'requests', 'module' => 'privacy', 'icon' => 'ui-inbox', 'target' => null, 'title_key' => 'guided_tour.dpo.step.requests.title', 'body_key' => 'guided_tour.dpo.step.requests.body', 'url' => $requests, 'placement' => 'center'],
        ];
    }

    /**
     * Leitung: Lage, One-Pager, Managementbewertung, Freigaben in My Day.
     *
     * @return list<array{id: string, icon: string|null, target: string|null, title_key: string, body_key: string, url: string|null, placement: string}>
     */
    private function boardSteps(): array
    {
        $boardDash = $this->urlFor('app_dashboard_board');
        $managementReports = $this->urlFor('app_management_reports');
        $managementReview = $this->urlFor('app_management_review_index');
        $myDay = $this->urlFor('app_my_day');
        $decisions = $this->urlFor('app_management_decision_index');
        return [
            ['id' => 'welcome', 'icon' => 'nav-building', 'target' => null, 'title_key' => 'guided_tour.board.step.welcome.title', 'body_key' => 'guided_tour.board.step.welcome.body', 'url' => $boardDash, 'placement' => 'center'],
            ['id' => 'one-pager', 'icon' => 'nav-file-earmark-text', 'target' => null, 'title_key' => 'guided_tour.board.step.one_pager.title', 'body_key' => 'guided_tour.board.step.one_pager.body', 'url' => $managementReports, 'placement' => 'center'],
            ['id' => 'management-review', 'icon' => 'nav-clipboard-check', 'target' => null, 'title_key' => 'guided_tour.board.step.management_review.title', 'body_key' => 'guided_tour.board.step.management_review.body', 'url' => $managementReview, 'placement' => 'center'],
            ['id' => 'decisions', 'icon' => 'nav-clipboard-check', 'target' => null, 'title_key' => 'guided_tour.board.step.decisions.title', 'body_key' => 'guided_tour.board.step.decisions.body', 'url' => $decisions, 'placement' => 'center'],
            ['id' => 'my-day', 'icon' => 'nav-dashboard', 'target' => null, 'title_key' => 'guided_tour.board.step.my_day.title', 'body_key' => 'guided_tour.board.step.my_day.body', 'url' => $myDay, 'placement' => 'center'],
        ];
    }

    /**
     * MRIS-Topic-Tour — themenbezogen, nicht rollenbezogen.
     * 8 Stopps durch Mythos-Resilience-Indikator-System (MRIS v1.5 nach
     * Peddi 2026, CC BY 4.0). Führt durch SoA-Spalte → Reibung-Warnung →
     * MHC-Reifegrad → KPI-Dashboard → MRI-Disclaimer → AI-Inventar →
     * Wizards → Glossar.
     *
     * Routen sind locale-aware via urlFor(). Selektoren auf bestehende
     * UI-Elemente (Filter, Tabellen-Header, Alert, Disclaimer-Box).
     *
     * @return list<array{id: string, icon: string|null, target: string|null, title_key: string, body_key: string, url: string|null, placement: string}>
     */
    private function mrisSteps(): array
    {
        $soaIndex = $this->urlFor('app_soa_index');
        $kpis = $this->urlFor('app_mris_kpis');
        $aiAgents = $this->urlFor('app_ai_agents_index');
        $glossar = $this->urlFor('app_mris_glossar');

        // All MRIS steps are gated behind the 'mris' module (off by default).
        // The stepsFor() filter will drop these when mris module is inactive.
        return [
            [
                'id' => 'soa-mris-column', 'module' => 'mris', 'icon' => 'nav-grid',
                'target' => '[data-tour="mris-soa-column"]',
                'title_key' => 'guided_tour.mris.step.soa_column.title',
                'body_key' => 'guided_tour.mris.step.soa_column.body',
                'url' => $soaIndex, 'placement' => 'bottom',
            ],
            [
                'id' => 'reibung-warning', 'icon' => 'nav-shield-alert',
                'target' => null,
                'title_key' => 'guided_tour.mris.step.reibung_warning.title',
                'body_key' => 'guided_tour.mris.step.reibung_warning.body',
                'url' => $soaIndex, 'placement' => 'center',
            ],
            [
                'id' => 'mhc-maturity', 'icon' => 'nav-bar-chart',
                'target' => null,
                'title_key' => 'guided_tour.mris.step.mhc_maturity.title',
                'body_key' => 'guided_tour.mris.step.mhc_maturity.body',
                'url' => $soaIndex, 'placement' => 'center',
            ],
            [
                'id' => 'kpi-score-card', 'icon' => 'nav-dashboard',
                'target' => '[data-tour="mris-score-card"]',
                'title_key' => 'guided_tour.mris.step.kpi_score.title',
                'body_key' => 'guided_tour.mris.step.kpi_score.body',
                'url' => $kpis, 'placement' => 'center',
            ],
            [
                'id' => 'mri-disclaimer', 'icon' => 'status-warning',
                'target' => '[data-tour="mris-disclaimer"]',
                'title_key' => 'guided_tour.mris.step.mri_disclaimer.title',
                'body_key' => 'guided_tour.mris.step.mri_disclaimer.body',
                'url' => $kpis, 'placement' => 'top',
            ],
            [
                'id' => 'ai-agents', 'icon' => 'nav-robot',
                'target' => '[data-tour="mris-ai-inventory"]',
                'title_key' => 'guided_tour.mris.step.ai_agents.title',
                'body_key' => 'guided_tour.mris.step.ai_agents.body',
                'url' => $aiAgents, 'placement' => 'center',
            ],
            [
                'id' => 'wizards', 'icon' => 'nav-magic',
                'target' => '[data-tour="mris-wizards"]',
                'title_key' => 'guided_tour.mris.step.wizards.title',
                'body_key' => 'guided_tour.mris.step.wizards.body',
                'url' => $kpis, 'placement' => 'bottom',
            ],
            [
                'id' => 'glossar', 'icon' => 'nav-book',
                'target' => '[data-tour="mris-glossar"]',
                'title_key' => 'guided_tour.mris.step.glossar.title',
                'body_key' => 'guided_tour.mris.step.glossar.body',
                'url' => $glossar, 'placement' => 'center',
            ],
        ];
    }

    /**
     * MAPPING-Topic-Tour — themenbezogen, nicht rollenbezogen.
     * 9 Stopps, die das Mapping-Konzept für beginners (IT-/9001-Hintergrund)
     * von Grund auf erklären und alle 4 Hub-Workflow-Ziele abdecken:
     *   1. what-is-mapping  → Hub (Einstieg)
     *   2. why-reuse        → Hub (Vererbungs-Nutzen)
     *   3. seeds            → app_compliance_mapping_seed_review (Prüfen)
     *   4. read-coverage    → app_mapping_quality_dashboard (Coverage lesen)
     *   5. quality          → app_mapping_quality_dashboard (Confidence vs. MQS)
     *   6. gaps             → app_mapping_quality_gaps (Mappen / Lücken)
     *   7. lifecycle        → app_mapping_quality_dashboard (draft→published)
     *   8. cross-framework  → app_compliance_cross_framework (Wiederverwenden)
     *   9. where-used       → Hub (Abschluss)
     * Alle Stopps sind hinter dem `compliance`-Modul gegated.
     *
     * Selektoren zeigen auf `data-tour`-Anker in den Mapping-Templates; bei
     * fehlendem Anker fällt der Controller auf zentriertes Popover zurück.
     *
     * @return list<array{id: string, module?: string, icon: string|null, target: string|null, title_key: string, body_key: string, url: string|null, placement: string}>
     */
    private function mappingSteps(): array
    {
        $hub        = $this->urlFor('app_compliance_mapping_hub');
        $seeds      = $this->urlFor('app_compliance_mapping_seed_review');
        $quality    = $this->urlFor('app_mapping_quality_dashboard');
        $gaps       = $this->urlFor('app_mapping_quality_gaps');
        $cross      = $this->urlFor('app_compliance_cross_framework');
        $inheritance = $this->urlFor('app_data_reuse_hub');

        return [
            [
                'id' => 'what-is-mapping', 'module' => 'compliance', 'icon' => 'nav-process',
                'target' => '[data-tour="mapping-intro"]',
                'title_key' => 'guided_tour.mapping.step.what_is_mapping.title',
                'body_key' => 'guided_tour.mapping.step.what_is_mapping.body',
                'url' => $hub, 'placement' => 'bottom',
            ],
            [
                'id' => 'why-reuse', 'module' => 'compliance', 'icon' => 'util-refresh',
                'target' => '[data-tour="mapping-reuse"]',
                'title_key' => 'guided_tour.mapping.step.why_reuse.title',
                'body_key' => 'guided_tour.mapping.step.why_reuse.body',
                'url' => $hub, 'placement' => 'center',
            ],
            [
                'id' => 'inheritance-suggest', 'module' => 'compliance', 'icon' => 'nav-collapse',
                'target' => null,
                'title_key' => 'guided_tour.mapping.step.inheritance_suggest.title',
                'body_key' => 'guided_tour.mapping.step.inheritance_suggest.body',
                'url' => $inheritance, 'placement' => 'center',
            ],
            [
                'id' => 'seeds', 'module' => 'compliance', 'icon' => 'ui-check',
                'target' => null,
                'title_key' => 'guided_tour.mapping.step.seeds.title',
                'body_key' => 'guided_tour.mapping.step.seeds.body',
                'url' => $seeds, 'placement' => 'center',
            ],
            [
                'id' => 'read-coverage', 'module' => 'compliance', 'icon' => 'nav-grid',
                'target' => '[data-tour="mapping-coverage"]',
                'title_key' => 'guided_tour.mapping.step.read_coverage.title',
                'body_key' => 'guided_tour.mapping.step.read_coverage.body',
                'url' => $quality, 'placement' => 'top',
            ],
            [
                'id' => 'quality', 'module' => 'compliance', 'icon' => 'ui-check',
                'target' => '[data-tour="mapping-quality"]',
                'title_key' => 'guided_tour.mapping.step.quality.title',
                'body_key' => 'guided_tour.mapping.step.quality.body',
                'url' => $quality, 'placement' => 'center',
            ],
            [
                'id' => 'gaps', 'module' => 'compliance', 'icon' => 'status-warning',
                'target' => null,
                'title_key' => 'guided_tour.mapping.step.gaps.title',
                'body_key' => 'guided_tour.mapping.step.gaps.body',
                'url' => $gaps, 'placement' => 'center',
            ],
            [
                'id' => 'lifecycle', 'module' => 'compliance', 'icon' => 'nav-workflow',
                'target' => '[data-tour="mapping-lifecycle"]',
                'title_key' => 'guided_tour.mapping.step.lifecycle.title',
                'body_key' => 'guided_tour.mapping.step.lifecycle.body',
                'url' => $quality, 'placement' => 'center',
            ],
            [
                'id' => 'cross-framework', 'module' => 'compliance', 'icon' => 'nav-link',
                'target' => null,
                'title_key' => 'guided_tour.mapping.step.cross_framework.title',
                'body_key' => 'guided_tour.mapping.step.cross_framework.body',
                'url' => $cross, 'placement' => 'center',
            ],
            [
                'id' => 'where-used', 'module' => 'compliance', 'icon' => 'nav-book',
                'target' => '[data-tour="mapping-where-used"]',
                'title_key' => 'guided_tour.mapping.step.where_used.title',
                'body_key' => 'guided_tour.mapping.step.where_used.body',
                'url' => $hub, 'placement' => 'center',
            ],
        ];
    }

    /**
     * Prüft ob ein User für die MRIS-Topic-Tour-Auto-Suggestion berechtigt
     * ist. Nur ROLE_USER (Standard-User), explizit nicht ROLE_AUDITOR
     * (zu viele Re-Suggestions im Read-only-Workflow).
     */
    /**
     * MRIS-Topic-Tour für alle, die das ISMS bearbeiten — nicht für
     * lesende Personas (Auditoren, Leitung).
     */
    public function isEligibleForMrisSuggestion(User $user): bool
    {
        return !in_array($this->personaResolver->primaryOf($user), [
            Persona::AUDITOR, Persona::KONZERN_AUDITOR, Persona::TOP_MANAGEMENT, Persona::GROUP_CISO,
        ], true);
    }

    /**
     * Metadaten für eine Tour (Anzahl Steps, ungefähre Dauer).
     * Für Banner, Launcher, Completion-Report. step_count zählt alle Schritte
     * (Handzettel, Administration), walkable_count die, die der angemeldete
     * Nutzer gehen kann ({@see walkableStepsFor()}).
     *
     * @return array{id: string, label_key: string, description_key: string, step_count: int, walkable_count: int, duration_min: int}
     */
    public function metaFor(string $tourId): array
    {
        $steps = $this->stepsFor($tourId);
        return [
            'id' => $tourId,
            'label_key' => "guided_tour.{$tourId}.meta.label",
            'description_key' => "guided_tour.{$tourId}.meta.description",
            'step_count' => count($steps),
            'walkable_count' => count($this->walkableStepsFor($tourId)),
            'duration_min' => match ($tourId) {
                self::TOUR_JUNIOR => 5,
                self::TOUR_CM => 3,
                self::TOUR_CISO => 2,
                self::TOUR_ISB => 4,
                self::TOUR_RISK_OWNER => 1,
                self::TOUR_AUDITOR => 2,
                self::TOUR_BOARD => 2,
                self::TOUR_RISK_MANAGER => 3,
                self::TOUR_BCM => 3,
                self::TOUR_DPO => 3,
                self::TOUR_MRIS => 6,
                self::TOUR_MAPPING => 5,
                default => 3,
            },
        ];
    }

    /**
     * Liste aller verfügbaren Touren mit Meta — für Role-Picker.
     *
     * @return list<array{id: string, label_key: string, description_key: string, step_count: int, walkable_count: int, duration_min: int}>
     */
    public function allMeta(): array
    {
        $out = [];
        foreach (self::ALL_TOURS as $tourId) {
            $out[] = $this->metaFor($tourId);
        }
        return $out;
    }
}
