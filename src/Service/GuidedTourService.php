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
use App\Service\Tour\TourCatalogue;
use App\Service\Tour\TourRecordFinder;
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
 * Guided tours: hands the steps of {@see TourCatalogue} to the Stimulus controller,
 * filtered by active modules and by what the person may open.
 *
 * {@see stepsFor()} is the tour as such (handout, text administration),
 * {@see walkableStepsFor()} what the logged-in person walks, with real records.
 *
 * Which tour: the one of the persona ({@see Persona::tour()}); the person may pick
 * another in the user menu or under /help/tour.
 */
final class GuidedTourService
{
    public const TOUR_JUNIOR = 'junior';
    public const TOUR_CM = 'cm';
    public const TOUR_CISO = 'ciso';
    public const TOUR_ISB = 'isb';
    /** Second ISB tour: context, registers, SoA, suggestions — what is set up once and then kept (4.1–7.4). */
    public const TOUR_ISB_SETUP = 'isb_setup';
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
        self::TOUR_ISB_SETUP,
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
        private readonly ?TourRecordFinder $recordFinder = null,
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
     * The steps of a tour in the active modules. A step with a `record` carries the
     * list page as its URL here; {@see walkableStepsFor()} replaces it by the record.
     *
     * @return list<array{id: string, icon: string, target: string, title_key: string, body_key: string, url: string|null, placement: string, record: string|null, module: string|null}>
     */
    public function stepsFor(string $tourId): array
    {
        $steps = [];
        foreach (TourCatalogue::TOURS[$tourId] ?? [] as $id => $row) {
            $module = $row['module'] ?? null;
            if ($module !== null && $this->moduleConfig !== null && !$this->moduleConfig->isModuleActive($module)) {
                continue;
            }
            $key = 'guided_tour.' . $tourId . '.step.' . $id;
            $steps[] = [
                'id' => $id,
                'icon' => $row['icon'],
                'target' => self::selector($row['target']),
                'title_key' => $key . '.title',
                'body_key' => $key . '.body',
                'url' => $this->urlFor($row['route'], $row['params'] ?? []),
                'placement' => $row['placement'] ?? 'bottom',
                'record' => $row['record'] ?? null,
                'module' => $module,
            ];
        }

        return $steps;
    }

    /**
     * The steps the logged-in person walks. A step about a record opens that record;
     * without one the first such step explains the empty list and the next ones about
     * the same record are left out. A page that would answer "access denied" is left
     * out too ({@see PageAccess}): every tour can be started by everyone (/help/tour),
     * so the filter is here and not in the menus.
     *
     * @return list<array{id: string, icon: string, target: string, title_key: string, body_key: string, url: string|null, placement: string, record: string|null, module: string|null}>
     */
    public function walkableStepsFor(string $tourId): array
    {
        $steps = [];
        /** @var array<string, string|null> $records kind => URL of its record */
        $records = [];
        foreach ($this->stepsFor($tourId) as $step) {
            $kind = $step['record'];
            if ($kind !== null && $this->recordFinder !== null) {
                $first = !array_key_exists($kind, $records);
                if ($first) {
                    $records[$kind] = $this->recordUrl($kind);
                }
                if ($records[$kind] !== null) {
                    $step['url'] = $records[$kind]; // access checked with the record
                    $steps[] = $step;
                    continue;
                }
                if (!$first) {
                    continue;
                }
                $step['body_key'] .= '_empty';
                $step['target'] = self::selector('list|page-actions');
            }
            if ($step['url'] === null || ($this->pageAccess?->allows($step['url']) ?? true)) {
                $steps[] = $step;
            }
        }

        return $steps;
    }

    private function recordUrl(string $kind): ?string
    {
        $record = $this->recordFinder?->find($kind);
        if ($record === null || !method_exists($record, 'getId')) {
            return null;
        }
        $url = $this->urlFor(TourRecordFinder::KINDS[$kind]['route'], ['id' => $record->getId()]);

        return $url !== null && ($this->pageAccess?->allows($url, $record) ?? true) ? $url : null;
    }

    /** "a|b" → selectors in order of preference; the browser lights the first visible one. */
    private static function selector(string $anchors): string
    {
        return implode(', ', array_map(
            static fn (string $anchor): string => '[data-tour="' . $anchor . '"]',
            explode('|', $anchors),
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
            // About half a minute per stop: read, look, go on.
            'duration_min' => max(1, (int) ceil(count($steps) / 2)),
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
