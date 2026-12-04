<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ComplianceFramework;
use App\Entity\Tenant;
use App\Repository\ComplianceFrameworkRepository;

/**
 * Validates that every active ComplianceFramework has all of its
 * required modules enabled in the current tenant/configuration.
 *
 * Surfaces a warning list that the admin-UI and dashboards can render,
 * plus a CLI entry point for CI / scheduled checks.
 */
final class FrameworkModuleValidator
{
    public function __construct(
        private readonly ComplianceFrameworkRepository $frameworkRepository,
        private readonly ModuleConfigurationService $moduleConfigurationService,
    ) {
    }

    /**
     * @return list<array{framework_code: string, framework_name: string, missing_modules: list<string>}>
     */
    public function findFrameworksWithMissingModules(): array
    {
        $active = $this->frameworkRepository->findBy(['active' => true]);
        $activeModules = $this->moduleConfigurationService->getActiveModules();
        $issues = [];

        foreach ($active as $framework) {
            $required = $framework->getRequiredModules();
            if ($required === []) {
                continue;
            }
            $missing = array_values(array_diff($required, $activeModules));
            if ($missing === []) {
                continue;
            }
            $issues[] = [
                'framework_code' => (string) $framework->getCode(),
                'framework_name' => (string) $framework->getName(),
                'missing_modules' => $missing,
            ];
        }
        return $issues;
    }

    /**
     * The framework is one the organisation runs: switched on in the catalogue and every
     * module it needs active for that organisation (not for whoever is logged in —
     * jobs and listeners have no request tenant).
     */
    public function isFrameworkOperationalFor(ComplianceFramework $framework, Tenant $tenant): bool
    {
        if ($framework->isActive() !== true) {
            return false;
        }
        $required = $framework->getRequiredModules();

        return $required === []
            || array_diff($required, $this->moduleConfigurationService->getActiveModulesForTenant($tenant)) === [];
    }

    public function isFrameworkOperational(ComplianceFramework $framework): bool
    {
        $required = $framework->getRequiredModules();
        if ($required === []) {
            return true;
        }
        $active = $this->moduleConfigurationService->getActiveModules();
        return array_diff($required, $active) === [];
    }
}
