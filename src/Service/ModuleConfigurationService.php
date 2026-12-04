<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Tenant;
use App\Service\TenantContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Yaml\Yaml;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Module Configuration Service
 *
 * Manages ISMS module configuration, dependencies, and validation.
 * Loads module definitions from YAML configuration files.
 *
 * Features:
 * - Module definition management (required vs. optional)
 * - Dependency resolution and validation
 * - Base data and sample data configuration
 * - Module compatibility checking
 * - Automatic inclusion of required modules
 *
 * Module Types:
 * - Required: Core modules always enabled
 * - Optional: Feature modules selectable by user
 *
 * Configuration File: config/modules.yaml
 */
class ModuleConfigurationService
{
    /**
     * Marker written into config/active_modules.yaml once the file knows about
     * {@see self::LATE_GATED_MODULES}. A file without it predates the central
     * module gate.
     */
    public const GATING_BASELINE_KEY = 'gating_baseline';
    public const GATING_BASELINE = 1;

    /**
     * Modules whose pages were reachable for everybody until the central
     * #[RequiresModule] gate was introduced. An instance file written before
     * that (no GATING_BASELINE_KEY) cannot list them, so they count as active
     * there — otherwise an upgrade would silently hide pages that worked before.
     */
    public const LATE_GATED_MODULES = [
        'persons',
        'risk_appetite',
        'risk_treatment_plans',
        'portfolio_reports',
        'scheduled_reports',
        'corrective_actions',
        'interested_parties',
    ];

    private array $modules;
    private array $baseData;
    private array $sampleData;
    private readonly string $configFile;

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        // Optional so the service stays constructible without a container
        // (unit tests, CLI bootstrapping before a tenant exists).
        private readonly ?TenantContext $tenantContext = null,
        private readonly ?EntityManagerInterface $entityManager = null,
    ) {
        $this->configFile = $this->projectDir . '/config/modules.yaml';
        $this->loadConfiguration();
    }

    /**
     * Lädt Modul-Konfiguration
     */
    private function loadConfiguration(): void
    {
        $config = Yaml::parseFile($this->configFile);

        $this->modules = $config['modules'] ?? [];
        $this->baseData = $config['base_data'] ?? [];
        $this->sampleData = $config['sample_data'] ?? [];
    }

    /**
     * Gibt alle verfügbaren Module zurück
     */
    public function getAllModules(): array
    {
        return $this->modules;
    }

    /**
     * Gibt ein spezifisches Modul zurück
     */
    public function getModule(string $moduleKey): ?array
    {
        return $this->modules[$moduleKey] ?? null;
    }

    /**
     * Gibt erforderliche Module zurück
     */
    public function getRequiredModules(): array
    {
        return array_filter($this->modules, fn (array $module) => $module['required'] ?? false);
    }

    /**
     * Gibt optionale Module zurück
     */
    public function getOptionalModules(): array
    {
        return array_filter($this->modules, fn (array $module): bool => !($module['required'] ?? false));
    }

    /**
     * Validiert Modul-Auswahl (prüft Abhängigkeiten)
     */
    public function validateModuleSelection(array $selectedModules): array
    {
        $errors = [];
        $warnings = [];

        // Füge erforderliche Module automatisch hinzu
        foreach ($this->getRequiredModules() as $key => $module) {
            if (!in_array($key, $selectedModules)) {
                $selectedModules[] = $key;
                $warnings[] = "Modul '{$module['name']}' wurde automatisch hinzugefügt (erforderlich)";
            }
        }

        // Prüfe Abhängigkeiten
        foreach ($selectedModules as $selectedModule) {
            $module = $this->getModule($selectedModule);

            if (!$module) {
                $errors[] = "Modul '{$selectedModule}' nicht gefunden";
                continue;
            }

            foreach ($module['dependencies'] ?? [] as $dependency) {
                if (!in_array($dependency, $selectedModules)) {
                    $dependencyModule = $this->getModule($dependency);
                    $errors[] = "Modul '{$module['name']}' benötigt '{$dependencyModule['name']}'";
                }
            }
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
            'warnings' => $warnings,
            'modules' => array_unique($selectedModules),
        ];
    }

    /**
     * Berechnet Abhängigkeiten und fügt fehlende Module hinzu
     */
    public function resolveModuleDependencies(array $selectedModules): array
    {
        $resolved = $selectedModules;
        $added = [];

        // Füge erforderliche Module hinzu
        foreach ($this->getRequiredModules() as $key => $module) {
            if (!in_array($key, $resolved)) {
                $resolved[] = $key;
                $added[] = $key;
            }
        }

        $maxIterations = 10; // Verhindere Endlosschleife
        $iteration = 0;

        do {
            $changed = false;
            $iteration++;

            foreach ($resolved as $moduleKey) {
                $module = $this->getModule($moduleKey);

                foreach ($module['dependencies'] ?? [] as $dependency) {
                    if (!in_array($dependency, $resolved)) {
                        $resolved[] = $dependency;
                        $added[] = $dependency;
                        $changed = true;
                    }
                }
            }
        } while ($changed && $iteration < $maxIterations);

        return [
            'modules' => array_unique($resolved),
            'added' => array_unique($added),
        ];
    }

    /**
     * Speichert aktive Module in Konfigurationsdatei
     */
    public function saveActiveModules(array $modules): void
    {
        // With a tenant in context the selection belongs to that tenant only —
        // writing the shared YAML would switch modules for every other tenant
        // on the instance.
        $tenant = $this->tenantContext?->getCurrentTenant();
        if ($tenant !== null && $this->entityManager !== null) {
            $tenant->setActiveModules(array_values($modules));
            $this->entityManager->flush();

            return;
        }

        $configPath = $this->projectDir . '/config/active_modules.yaml';

        $data = [
            'active_modules' => array_values($modules),
            self::GATING_BASELINE_KEY => self::GATING_BASELINE,
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        file_put_contents($configPath, Yaml::dump($data, 4));
    }

    /**
     * Lädt aktive Module. Required-Module (z.B. core, authentication, objectives)
     * werden immer als aktiv betrachtet — auch wenn sie in active_modules.yaml
     * fehlen (z.B. weil die Prod-Konfiguration vor Aufnahme des Required-Flags
     * deployed wurde).
     */
    public function getActiveModules(): array
    {
        $required = array_keys($this->getRequiredModules());

        // Tenant-scoped activation wins. A tenant that never chose its own set
        // keeps inheriting the instance default, so existing installations are
        // unaffected until someone edits modules for that tenant.
        $tenantModules = $this->tenantContext?->getCurrentTenant()?->getActiveModules();
        if ($tenantModules !== null) {
            return array_values(array_unique(array_merge($required, $tenantModules)));
        }

        return array_values(array_unique(array_merge($required, $this->getInstanceDefaultModules())));
    }

    /**
     * Active modules of an explicit tenant — same resolution as
     * getActiveModules(), for code that acts on a tenant other than the one in
     * context (super-admin targeting another tenant, console commands).
     *
     * @return list<string>
     */
    public function getActiveModulesForTenant(Tenant $tenant): array
    {
        $required = array_keys($this->getRequiredModules());

        return array_values(array_unique(array_merge(
            $required,
            $tenant->getActiveModules() ?? $this->getInstanceDefaultModules(),
        )));
    }

    /**
     * Stores a module selection on an explicit tenant. Never writes the
     * instance-wide file and never touches the tenant in context.
     *
     * @param list<string> $modules
     */
    public function saveActiveModulesForTenant(Tenant $tenant, array $modules): void
    {
        $tenant->setActiveModules($modules);
        $this->entityManager?->flush();
    }

    /**
     * Instance-wide default from config/active_modules.yaml — the fallback for
     * tenants without their own selection, and the value the setup wizard writes
     * before any tenant exists.
     *
     * @return list<string>
     */
    public function getInstanceDefaultModules(): array
    {
        $configPath = $this->projectDir . '/config/active_modules.yaml';
        if (!file_exists($configPath)) {
            return [];
        }

        $config = Yaml::parseFile($configPath);
        $modules = array_values($config['active_modules'] ?? []);

        // Legacy file (written before the module gate): keep the now-gated
        // modules reachable. Once the file is saved again it carries the
        // marker and a deliberate deactivation is respected.
        if (!isset($config[self::GATING_BASELINE_KEY])) {
            $modules = array_values(array_unique(array_merge($modules, self::LATE_GATED_MODULES)));
        }

        return $modules;
    }

    /**
     * True when the current tenant has its own module selection rather than
     * inheriting the instance default.
     */
    public function hasTenantOverride(): bool
    {
        return $this->tenantContext?->getCurrentTenant()?->getActiveModules() !== null;
    }

    /**
     * Prüft ob ein Modul aktiv ist
     */
    public function isModuleActive(string $moduleKey): bool
    {
        return in_array($moduleKey, $this->getActiveModules());
    }

    /**
     * Module check for an explicit tenant — for code that runs outside the
     * request's tenant context (console commands, jobs, per-tenant loops).
     * Same resolution as getActiveModules(): required modules are always on,
     * a tenant without its own selection inherits the instance default.
     */
    public function isModuleActiveForTenant(string $moduleKey, Tenant $tenant): bool
    {
        if (array_key_exists($moduleKey, $this->getRequiredModules())) {
            return true;
        }

        return in_array($moduleKey, $tenant->getActiveModules() ?? $this->getInstanceDefaultModules(), true);
    }

    /**
     * Aktiviert ein Modul (mit Abhängigkeiten)
     */
    public function activateModule(string $moduleKey): array
    {
        $module = $this->getModule($moduleKey);

        if (!$module) {
            return [
                'success' => false,
                'error' => "Modul '{$moduleKey}' nicht gefunden",
            ];
        }

        $activeModules = $this->getActiveModules();

        if (in_array($moduleKey, $activeModules)) {
            return [
                'success' => true,
                'message' => "Modul '{$module['name']}' ist bereits aktiv",
                'already_active' => true,
            ];
        }

        // Füge Modul und Abhängigkeiten hinzu
        $activeModules[] = $moduleKey;
        $resolved = $this->resolveModuleDependencies($activeModules);

        $this->saveActiveModules($resolved['modules']);

        return [
            'success' => true,
            'message' => "Modul '{$module['name']}' wurde aktiviert",
            'added_modules' => $resolved['added'],
        ];
    }

    /**
     * Deaktiviert ein Modul
     */
    public function deactivateModule(string $moduleKey): array
    {
        $module = $this->getModule($moduleKey);

        if (!$module) {
            return [
                'success' => false,
                'error' => "Modul '{$moduleKey}' nicht gefunden",
            ];
        }

        if ($module['required'] ?? false) {
            return [
                'success' => false,
                'error' => "Modul '{$module['name']}' ist erforderlich und kann nicht deaktiviert werden",
            ];
        }

        $activeModules = $this->getActiveModules();

        if (!in_array($moduleKey, $activeModules)) {
            return [
                'success' => true,
                'message' => "Modul '{$module['name']}' ist bereits deaktiviert",
                'already_inactive' => true,
            ];
        }

        // Prüfe ob andere Module von diesem abhängen
        $dependents = [];
        foreach ($activeModules as $activeKey) {
            $activeModule = $this->getModule($activeKey);
            if (in_array($moduleKey, $activeModule['dependencies'] ?? [])) {
                $dependents[] = $activeModule['name'];
            }
        }

        if ($dependents !== []) {
            return [
                'success' => false,
                'error' => "Modul '{$module['name']}' kann nicht deaktiviert werden. Folgende Module sind davon abhängig: " . implode(', ', $dependents),
                'dependents' => $dependents,
            ];
        }

        // Entferne Modul
        $activeModules = array_diff($activeModules, [$moduleKey]);
        $this->saveActiveModules($activeModules);

        return [
            'success' => true,
            'message' => "Modul '{$module['name']}' wurde deaktiviert",
        ];
    }

    /**
     * Gibt Basis-Daten zurück
     */
    public function getBaseData(): array
    {
        return $this->baseData;
    }

    /**
     * Gibt Beispiel-Daten zurück
     */
    public function getSampleData(): array
    {
        return $this->sampleData;
    }

    /**
     * Gibt Beispiel-Daten gefiltert nach aktiven Modulen zurück
     */
    public function getAvailableSampleData(?array $activeModules = null): array
    {
        if ($activeModules === null) {
            $activeModules = $this->getActiveModules();
        }

        return array_filter($this->sampleData, function (array $data) use ($activeModules): bool {
            $requiredModules = $data['required_modules'] ?? [];

            // Prüfe ob alle erforderlichen Module aktiv sind
            foreach ($requiredModules as $requiredModule) {
                if (!in_array($requiredModule, $activeModules)) {
                    return false;
                }
            }

            return true;
        });
    }

    /**
     * Gibt Statistiken zurück
     */
    public function getStatistics(): array
    {
        $activeModules = $this->getActiveModules();
        $allModules = $this->modules;

        return [
            'total_modules' => count($allModules),
            'active_modules' => count($activeModules),
            'inactive_modules' => count($allModules) - count($activeModules),
            'required_modules' => count($this->getRequiredModules()),
            'optional_modules' => count($this->getOptionalModules()),
        ];
    }

    /**
     * Erstellt einen Dependency-Graph
     */
    public function getDependencyGraph(): array
    {

        $graph = array_map(function ($module) {
            return [
                'name' => $module['name'],
                'dependencies' => $module['dependencies'] ?? [],
                'dependents' => [],
                'required' => $module['required'] ?? false,
            ];
        }, $this->modules);

        // Berechne Dependents (umgekehrte Abhängigkeiten)
        foreach ($this->modules as $key => $module) {
            foreach ($module['dependencies'] ?? [] as $dependency) {
                if (isset($graph[$dependency])) {
                    $graph[$dependency]['dependents'][] = $key;
                }
            }
        }

        return $graph;
    }
}
