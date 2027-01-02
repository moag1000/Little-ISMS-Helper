<?php

declare(strict_types=1);

namespace App\Service\ComplianceWizard;

/**
 * Wizards of the selection page that cannot run because required modules are inactive, with the
 * missing modules. Moved verbatim from ComplianceWizardController::getUnavailableWizards(); pure.
 */
final readonly class UnavailableWizardCatalogue
{
    /**
     * @param array<array-key, string> $activeModules
     * @return array<string, array<string, mixed>>
     */
    public function unavailable(array $activeModules): array
    {
        $allWizards = [
                'iso27001' => [
                    'code' => 'ISO27001',
                    'name' => 'ISO 27001:2022 Readiness',
                    'icon' => 'shield-check',
                    'color' => 'primary',
                    'required_modules' => ['controls'],
                ],
                'nis2' => [
                    'code' => 'NIS2',
                    'name' => 'NIS2 Compliance',
                    'icon' => 'nav-shield-alert',
                    'color' => 'warning',
                    'required_modules' => ['incidents', 'controls'],
                ],
                'dora' => [
                    'code' => 'DORA',
                    'name' => 'DORA Readiness',
                    'icon' => 'nav-building',
                    'color' => 'info',
                    'required_modules' => ['bcm', 'incidents', 'controls'],
                ],
                'tisax' => [
                    'code' => 'TISAX',
                    'name' => 'TISAX Assessment',
                    'icon' => 'nav-truck',
                    'color' => 'secondary',
                    'required_modules' => ['controls', 'assets'],
                ],
                'gdpr' => [
                    'code' => 'GDPR',
                    'name' => 'GDPR/DSGVO Compliance',
                    'icon' => 'nav-people',
                    'color' => 'success',
                    'required_modules' => ['controls'],
                ],
            ];

        $unavailable = [];

        foreach ($allWizards as $key => $allWizard) {
            $missingModules = [];
            foreach ($allWizard['required_modules'] as $requiredModule) {
                if (!in_array($requiredModule, $activeModules)) {
                    $missingModules[] = $requiredModule;
                }
            }

            if (!empty($missingModules)) {
                $unavailable[$key] = array_merge($allWizard, [
                    'missing_modules' => $missingModules,
                ]);
            }
        }

        return $unavailable;
    }
}
