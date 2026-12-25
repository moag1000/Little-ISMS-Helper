<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Attribute\AsTwigFunction;
use Exception;
use App\Repository\ComplianceFrameworkRepository;
use App\Repository\ComplianceRequirementRepository;
use App\Service\ModuleConfigurationService;
use App\Service\TenantContext;
use Psr\Cache\InvalidArgumentException;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Twig Extension for Compliance Navigation
 *
 * Provides quick access to compliance frameworks for navigation menus.
 * This enables direct links to frameworks from the sidebar without extra clicks.
 */
final class ComplianceExtension
{
    public function __construct(
        private readonly ComplianceFrameworkRepository $complianceFrameworkRepository,
        private readonly ComplianceRequirementRepository $complianceRequirementRepository,
        private readonly ModuleConfigurationService $moduleConfigurationService,
        private readonly TenantContext $tenantContext,
        private readonly CacheInterface $cache
    ) {
    }

    /**
     * Check if NIS2 framework is installed and active
     *
     * @return bool True if NIS2 framework exists and is active
     * @throws Exception|InvalidArgumentException If cache fails
     */
    #[AsTwigFunction('is_nis2_active')]
    public function isNis2Active(): bool
    {
        // NIS2 views need the compliance module (framework data) and the
        // nis2_dora module (NIS2/DORA feature gate, MODULE_GATING_GUIDE).
        if (
            !$this->moduleConfigurationService->isModuleActive('compliance')
            || !$this->moduleConfigurationService->isModuleActive('nis2_dora')
        ) {
            return false;
        }

        try {
            return $this->cache->get('nis2_framework_active', function (ItemInterface $item): bool {
                $item->expiresAfter(300); // Cache for 5 minutes

                $nis2Framework = $this->complianceFrameworkRepository->findOneBy(['code' => 'NIS2']);

                return $nis2Framework && $nis2Framework->isActive();
            });
        } catch (Exception) {
            // On cache failure, fallback to direct database query (no cache)
            // This ensures the application continues to work even if cache fails
            $nis2Framework = $this->complianceFrameworkRepository->findOneBy(['code' => 'NIS2']);
            return $nis2Framework && $nis2Framework->isActive();
        }
    }

    /**
     * Get all active compliance frameworks for navigation
     * Note: This is heavier than getComplianceFrameworksQuick() as it calculates compliance %
     *
     * @return array Array of frameworks with id, code, name, and mandatory status
     * @throws Exception|InvalidArgumentException If cache fails
     */
    #[AsTwigFunction('get_compliance_frameworks')]
    public function getComplianceFrameworks(): array
    {
        // Return empty if compliance module is not active
        if (!$this->moduleConfigurationService->isModuleActive('compliance')) {
            return [];
        }

        $tenant = $this->tenantContext->getCurrentTenant();

        return $this->cache->get('compliance_nav_frameworks', function (ItemInterface $item) use ($tenant): array {
            $item->expiresAfter(300); // Cache for 5 minutes

            $frameworks = $this->complianceFrameworkRepository->findActiveFrameworks();
            $result = [];
            // One query for all frameworks instead of four per framework (a cold cache cost ~11 reads per framework).
            $all = $tenant === null ? [] : $this->complianceRequirementRepository->getFrameworkStatisticsForTenantBulk($frameworks, $tenant);

            foreach ($frameworks as $framework) {
                // Calculate tenant-specific compliance percentage
                $stats = $all[(int) $framework->id] ?? ['total' => 0, 'applicable' => 0, 'fulfilled' => 0, 'critical_gaps' => 0];
                $compliancePercentage = $stats['applicable'] > 0
                    ? round(($stats['fulfilled'] / $stats['applicable']) * 100, 2)
                    : 0;

                $result[] = [
                    'id' => $framework->id ?? 0,
                    'code' => $framework->getCode() ?? 'N/A',
                    'name' => $framework->getName() ?? 'Unknown',
                    'mandatory' => $framework->isMandatory() ?? false,
                    'compliance_percentage' => $compliancePercentage,
                ];
            }

            return $result;
        });
    }

    /**
     * Get a quick list of framework codes and IDs for navigation
     * Lightweight version for sidebar menus - NO compliance calculation
     *
     * @return array Array with id, code, name (short version)
     * @throws Exception|InvalidArgumentException If cache fails
     */
    #[AsTwigFunction('get_compliance_frameworks_quick')]
    public function getComplianceFrameworksQuick(): array
    {
        // Return empty if compliance module is not active
        if (!$this->moduleConfigurationService->isModuleActive('compliance')) {
            return [];
        }

        return $this->cache->get('compliance_nav_quick', function (ItemInterface $item): array {
            $item->expiresAfter(300); // Cache for 5 minutes

            $frameworks = $this->complianceFrameworkRepository->findActiveFrameworks();
            $result = [];

            foreach ($frameworks as $framework) {
                $name = $framework->getName() ?? 'Unknown';
                // Shorten long names for menu display
                if (strlen($name) > 30) {
                    $name = substr($name, 0, 27) . '...';
                }

                $result[] = [
                    'id' => $framework->id ?? 0,
                    'code' => $framework->getCode() ?? 'N/A',
                    'name' => $name,
                    'mandatory' => $framework->isMandatory() ?? false,
                ];
            }

            return $result;
        });
    }
}
