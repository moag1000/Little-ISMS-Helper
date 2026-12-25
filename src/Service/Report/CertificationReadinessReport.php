<?php

declare(strict_types=1);

namespace App\Service\Report;

use App\Repository\ControlRepository;
use App\Service\ComplianceWizardService;
use App\Service\Kpi\KpiCatalog;
use Symfony\Bundle\SecurityBundle\Security;

/** Assembles the certification-readiness report data (moved verbatim from ManagementReportController). */
final readonly class CertificationReadinessReport
{
    public function __construct(
        private Security $security,
        private ComplianceWizardService $complianceWizardService,
        private ControlRepository $controlRepository,
        private KpiCatalog $kpiCatalog,
    ) {
    }

    /**
     * Assemble certification readiness data from multiple sources
     */
    public function build(): array
    {
        $tenant = $this->security->getUser()?->getTenant();

        // Section 1: Clause compliance via ComplianceWizardService
        $clauseCompliance = [];
        $isoAssessment = null;
        if ($this->complianceWizardService->isWizardAvailable('iso27001')) {
            $isoAssessment = $this->complianceWizardService->runAssessment('iso27001');
            if ($isoAssessment['success']) {
                foreach ($isoAssessment['categories'] as $key => $category) {
                    $clauseCompliance[$key] = [
                        'name' => $category['name'] ?? $key,
                        'score' => $category['score'] ?? 0,
                        'status' => match (true) {
                            ($category['score'] ?? 0) >= 90 => 'complete',
                            ($category['score'] ?? 0) >= 40 => 'partial',
                            default => 'not_started',
                        },
                        'gaps' => $category['gaps'] ?? [],
                        'items' => $category['items'] ?? [],
                    ];
                }
            }
        }

        // Section 2: Annex A control coverage
        $controlStats = ['total' => 0, 'implemented' => 0, 'in_progress' => 0, 'not_started' => 0, 'not_applicable' => 0];
        $controlsNotStarted = [];
        $controlsInProgress = [];
        if ($tenant) {
            $controlStats = $this->controlRepository->getImplementationStats($tenant);
            $allControls = $this->controlRepository->findByTenant($tenant);
            foreach ($allControls as $control) {
                if (!$control->isApplicable()) {
                    continue;
                }
                $status = $control->getImplementationStatus();
                if ($status === 'not_started') {
                    $controlsNotStarted[] = [
                        'id' => $control->getControlId(),
                        'title' => $control->getName(),
                    ];
                } elseif ($status === 'in_progress') {
                    $controlsInProgress[] = [
                        'id' => $control->getControlId(),
                        'title' => $control->getName(),
                    ];
                }
            }
        }

        $applicableTotal = $controlStats['total'];
        $controlPercentage = $applicableTotal > 0
            ? round(($controlStats['implemented'] / $applicableTotal) * 100, 1)
            : 0;

        // Section 3: Readiness score
        $clauseScore = $isoAssessment && $isoAssessment['success']
            ? $isoAssessment['overall_score']
            : 0;
        // Weighted: 60% clause compliance + 40% control implementation
        $overallScore = round(($clauseScore * 0.6) + ($controlPercentage * 0.4), 1);

        $recommendation = match (true) {
            $overallScore >= 85 => 'READY',
            $overallScore >= 70 => 'CONDITIONAL',
            default => 'NOT_READY',
        };

        // Section 4: Gap list
        $criticalGaps = $isoAssessment && $isoAssessment['success']
            ? $isoAssessment['critical_gaps']
            : [];
        $recommendedImprovements = [];
        if ($isoAssessment && $isoAssessment['success']) {
            foreach ($isoAssessment['categories'] as $category) {
                foreach ($category['gaps'] ?? [] as $gap) {
                    if (($gap['priority'] ?? 'medium') !== 'critical') {
                        $recommendedImprovements[] = $gap;
                    }
                }
            }
        }

        // Dashboard KPIs for additional context
        $kpis = $this->kpiCatalog->managementKpis();

        return [
            'clause_compliance' => $clauseCompliance,
            'clause_score' => $clauseScore,
            'control_stats' => $controlStats,
            'control_percentage' => $controlPercentage,
            'controls_not_started' => $controlsNotStarted,
            'controls_in_progress' => $controlsInProgress,
            'overall_score' => $overallScore,
            'recommendation' => $recommendation,
            'critical_gaps' => $criticalGaps,
            'recommended_improvements' => $recommendedImprovements,
            'kpis' => $kpis,
        ];
    }
}
