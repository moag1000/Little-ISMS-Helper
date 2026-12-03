<?php

declare(strict_types=1);

namespace App\Service;

use App\Service\Perf\RequestMemo;
use App\Service\Compliance\Fulfillment\FulfillmentRuleEngine;
use App\Entity\ComplianceMapping;
use App\Entity\ComplianceRequirement;
use App\Enum\InternalAuditStatus;
use App\Repository\AssetRepository;
use App\Repository\BusinessProcessRepository;
use App\Repository\IncidentRepository;
use App\Repository\InternalAuditRepository;

/**
 * Service for mapping ISMS data to various compliance frameworks
 * Maximizes data value by reusing existing information
 *
 * Architecture: Tenant-aware data reuse analysis
 * - Analyzes tenant-specific fulfillment data from ComplianceRequirementFulfillment
 */
class ComplianceMappingService
{
    private readonly RequestMemo $memo;

    public function __construct(
        private readonly AssetRepository $assetRepository,
        private readonly BusinessProcessRepository $businessProcessRepository,
        private readonly IncidentRepository $incidentRepository,
        private readonly InternalAuditRepository $internalAuditRepository,
        private readonly ComplianceRequirementFulfillmentService $complianceRequirementFulfillmentService,
        private readonly TenantContext $tenantContext,
        private readonly MappingQualityAnalysisService $mappingQualityAnalysisService,
        private readonly FulfillmentRuleEngine $fulfillmentRuleEngine,
        ?RequestMemo $memo = null,
    ) {
        $this->memo = $memo ?? new RequestMemo();
    }

    /**
     * The current organisation's controls behind a requirement. Never
     * getMappedControls() of the global requirement: that collection spans every
     * organisation once the Doctrine tenant filter is not armed.
     *
     * @return list<\App\Entity\Control>
     */
    public function controlsFor(ComplianceRequirement $complianceRequirement): array
    {
        $tenant = $this->tenantContext->getCurrentTenant();

        return $tenant === null ? [] : $this->fulfillmentRuleEngine->controlsFor($complianceRequirement, $tenant);
    }

    /**
     * Get data reuse analysis for a requirement
     * Shows which existing ISMS data contributes to fulfilling this requirement
     *
     * Architecture: Tenant-aware analysis
     * - Returns tenant-specific fulfillment percentage from ComplianceRequirementFulfillment
     */
    public function getDataReuseAnalysis(ComplianceRequirement $complianceRequirement, bool $withFulfillment = true): array
    {
        // An account without organisation (instance operator) has no fulfilment to show — 0 %,
        // not a TypeError. getOrCreateFulfillment() only builds an unsaved row; nothing is written.
        $tenant = $this->tenantContext->getCurrentTenant();
        $percentage = $tenant === null || !$withFulfillment
            ? 0
            : $this->complianceRequirementFulfillmentService->getOrCreateFulfillment($tenant, $complianceRequirement)->getFulfillmentPercentage();

        $analysis = [
            'requirement_id' => $complianceRequirement->getRequirementId(),
            'title' => $complianceRequirement->getTitle(),
            'sources' => [],
            'confidence' => 'unknown',
            'fulfillment_percentage' => $percentage,
        ];

        $mapping = $complianceRequirement->getDataSourceMapping() ?? [];

        // Analyze mapped controls
        if ($this->controlsFor($complianceRequirement) !== []) {
            $controlsAnalysis = $this->analyzeControlsContribution($complianceRequirement);
            $analysis['sources']['controls'] = $controlsAnalysis;
        }

        // Analyze asset-related evidence
        if (isset($mapping['asset_types']) && is_array($mapping['asset_types'])) {
            $assetsAnalysis = $this->memo->remember('mapping.assets.' . $tenant?->getId() . '.' . md5(serialize($mapping['asset_types'])), fn (): array => $this->analyzeAssetsContribution($mapping['asset_types']));
            $analysis['sources']['assets'] = $assetsAnalysis;
        }

        // Analyze BCM data
        if (isset($mapping['bcm_required']) && $mapping['bcm_required'] === true) {
            $bcmAnalysis = $this->memo->remember('mapping.bcm.' . $tenant?->getId(), fn (): array => $this->analyzeBCMContribution());
            $analysis['sources']['bcm'] = $bcmAnalysis;
        }

        // Analyze incident data
        if (isset($mapping['incident_management']) && $mapping['incident_management'] === true) {
            $incidentAnalysis = $this->memo->remember('mapping.incidents.' . $tenant?->getId(), fn (): array => $this->analyzeIncidentContribution());
            $analysis['sources']['incidents'] = $incidentAnalysis;
        }

        // Analyze audit evidence
        if (isset($mapping['audit_evidence']) && $mapping['audit_evidence'] === true) {
            $auditAnalysis = $this->memo->remember('mapping.audits.' . $tenant?->getId(), fn (): array => $this->analyzeAuditContribution());
            $analysis['sources']['audits'] = $auditAnalysis;
        }

        // Calculate overall confidence
        $analysis['confidence'] = $this->calculateConfidence($analysis['sources']);

        return $analysis;
    }

    /**
     * Analyze how controls contribute to requirement fulfillment
     */
    private function analyzeControlsContribution(ComplianceRequirement $complianceRequirement): array
    {
        $mappedControls = $this->controlsFor($complianceRequirement);
        $totalImplementation = 0;
        $implementedCount = 0;
        $controlDetails = [];

        foreach ($mappedControls as $mappedControl) {
            $implementation = $mappedControl->getImplementationPercentage() ?? 0;
            $totalImplementation += $implementation;

            if ($mappedControl->getImplementationStatus() === 'implemented') {
                $implementedCount++;
            }

            $controlDetails[] = [
                'id' => $mappedControl->getControlId(),
                'name' => $mappedControl->getName(),
                'status' => $mappedControl->getImplementationStatus(),
                'implementation' => $implementation,
            ];
        }

        $avgImplementation = count($mappedControls) > 0 ? $totalImplementation / count($mappedControls) : 0;

        return [
            'count' => count($mappedControls),
            'implemented' => $implementedCount,
            'average_implementation' => round($avgImplementation, 2),
            'controls' => $controlDetails,
            'contribution' => round($avgImplementation, 0),
        ];
    }

    /**
     * Analyze asset inventory contribution
     */
    private function analyzeAssetsContribution(array $assetTypes): array
    {
        $totalAssets = $this->assetRepository->count([]);
        $typedAssets = 0;

        foreach ($assetTypes as $assetType) {
            $typedAssets += $this->assetRepository->count(['assetType' => $assetType]);
        }

        return [
            'total_assets' => $totalAssets,
            'relevant_assets' => $typedAssets,
            'asset_types' => $assetTypes,
            'contribution' => $typedAssets > 0 ? 100 : 0,
        ];
    }

    /**
     * Analyze BCM data contribution
     */
    private function analyzeBCMContribution(): array
    {
        $processCount = $this->businessProcessRepository->count([]);
        $criticalProcesses = $this->businessProcessRepository->findCriticalProcesses();

        return [
            'total_processes' => $processCount,
            'critical_processes' => count($criticalProcesses),
            'has_bia_data' => $processCount > 0,
            'contribution' => $processCount > 0 ? 100 : 0,
        ];
    }

    /**
     * Analyze incident management contribution
     */
    private function analyzeIncidentContribution(): array
    {
        $incidentCount = $this->incidentRepository->count([]);
        $resolvedIncidents = $this->incidentRepository->count(['status' => 'resolved']);

        return [
            'total_incidents' => $incidentCount,
            'resolved_incidents' => $resolvedIncidents,
            'has_incident_process' => $incidentCount > 0,
            'contribution' => $incidentCount > 0 ? 100 : 0,
        ];
    }

    /**
     * Analyze audit evidence contribution
     */
    private function analyzeAuditContribution(): array
    {
        $auditCount = $this->internalAuditRepository->count([]);
        $completedAudits = $this->internalAuditRepository->count(['status' => InternalAuditStatus::Completed->value]);

        return [
            'total_audits' => $auditCount,
            'completed_audits' => $completedAudits,
            'has_audit_program' => $auditCount > 0,
            'contribution' => $completedAudits > 0 ? 100 : 0,
        ];
    }

    /**
     * Calculate overall confidence based on available data sources
     */
    private function calculateConfidence(array $sources): string
    {
        if ($sources === []) {
            return 'low';
        }

        $totalSources = count($sources);
        $contributingSources = 0;

        foreach ($sources as $source) {
            if (isset($source['contribution']) && $source['contribution'] > 0) {
                $contributingSources++;
            }
        }

        $ratio = $contributingSources / $totalSources;
        if ($ratio >= 0.8) {
            return 'high';
        }

        if ($ratio >= 0.5) {
            return 'medium';
        }
        return 'low';
    }

    /**
     * Calculate potential time savings from data reuse
     */
    public function calculateDataReuseValue(ComplianceRequirement $complianceRequirement): array
    {
        // only the sources count here: no fulfilment lookup per requirement over a whole catalogue
        $analysis = $this->getDataReuseAnalysis($complianceRequirement, withFulfillment: false);
        $sourceCount = count($analysis['sources']);

        // Estimate hours saved per data source reused (conservative estimate)
        $hoursPerSource = 4; // Average time to gather evidence from scratch
        $hoursSaved = $sourceCount * $hoursPerSource;

        return [
            'requirement_id' => $complianceRequirement->getRequirementId(),
            'data_sources_reused' => $sourceCount,
            'estimated_hours_saved' => $hoursSaved,
            'confidence' => $analysis['confidence'],
        ];
    }

    /**
     * Analyze mapping quality (delegates to MappingQualityAnalysisService)
     *
     * @return array Analysis results
     */
    public function analyzeMappingQuality(ComplianceMapping $complianceMapping): array
    {
        return $this->mappingQualityAnalysisService->analyzeMappingQuality($complianceMapping);
    }
}
