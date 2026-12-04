<?php

declare(strict_types=1);

namespace App\Controller;

use App\Attribute\RequiresModule;
use App\Enum\BCExerciseStatus;
use App\Enum\IncidentStatus;
use DateTime;
use DateTimeImmutable;
use Doctrine\ORM\QueryBuilder;
use App\Entity\BusinessContinuityPlan;
use App\Enum\AssetStatus;
use App\Entity\Incident;
use App\Risk\RiskMatrixThresholds;
use App\Repository\AssetRepository;
use App\Repository\BCExerciseRepository;
use App\Repository\BusinessContinuityPlanRepository;
use App\Repository\BusinessProcessRepository;
use App\Repository\ComplianceFrameworkRepository;
use App\Repository\ControlRepository;
use App\Repository\IncidentRepository;
use App\Repository\RiskRepository;
use App\Repository\RiskTreatmentPlanRepository;
use App\Repository\SupplierRepository;
use App\Repository\TrainingRepository;
use App\Service\PdfExportService;
use App\Service\TenantContext;
use App\Enum\SlaDeadlineType;
use App\Service\Incident\ReportingPlanner;
use App\Util\LikePattern;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * DORA Compliance Dashboard Controller
 *
 * Provides real-time compliance monitoring for the Digital Operational Resilience Act (EU 2022/2554)
 *
 * DORA's 5 Pillars:
 * 1. ICT Risk Management (Articles 5-16)
 * 2. ICT Incident Management (Articles 17-23)
 * 3. Digital Operational Resilience Testing (Articles 24-27)
 * 4. ICT Third-Party Risk Management (Articles 28-44)
 * 5. Information Sharing (Articles 45)
 *
 * Note: This dashboard is only available when the DORA framework is installed and active.
 * DORA is mandatory for financial entities (banks, insurance, investment firms, etc.)
 */
#[IsGranted('ROLE_MANAGER')]
#[RequiresModule('nis2_dora')]
class DoraComplianceController extends AbstractController
{
    public function __construct(
        private readonly ComplianceFrameworkRepository $complianceFrameworkRepository,
        private readonly IncidentRepository $incidentRepository,
        private readonly RiskRepository $riskRepository,
        private readonly AssetRepository $assetRepository,
        private readonly ControlRepository $controlRepository,
        private readonly SupplierRepository $supplierRepository,
        private readonly BusinessProcessRepository $businessProcessRepository,
        private readonly BusinessContinuityPlanRepository $bcPlanRepository,
        private readonly BCExerciseRepository $bcExerciseRepository,
        private readonly RiskTreatmentPlanRepository $treatmentPlanRepository,
        private readonly TrainingRepository $trainingRepository,
        private readonly PdfExportService $pdfExportService,
        private readonly Security $security,
        private readonly TranslatorInterface $translator,
        private readonly TenantContext $tenantContext,
        private readonly ReportingPlanner $reportingPlanner,
    ) {
    }

    #[Route('/dora-compliance', name: 'app_dora_compliance_dashboard', methods: ['GET'])]
    public function dashboard(): Response
    {
        // Tenant-level DORA gate: redirect non-DORA-obligated tenants away.
        $tenant = $this->tenantContext->getCurrentTenant();
        if ($tenant !== null && !$tenant->isDoraObligated()) {
            $this->addFlash('info', $this->translator->trans(
                'dora.not_applicable_to_tenant',
                [],
                'dora'
            ));
            return $this->redirectToRoute('app_dashboard');
        }

        // Check if DORA framework exists and is active
        $doraFramework = $this->complianceFrameworkRepository->findOneBy(['code' => 'DORA']);

        if (!$doraFramework) {
            $this->addFlash('info', $this->translator->trans(
                'dora.not_installed',
                [],
                'dora'
            ));

            return $this->redirectToRoute('app_compliance_index');
        }

        if (!$doraFramework->isActive()) {
            $this->addFlash('warning', $this->translator->trans(
                'dora.not_active',
                [],
                'dora'
            ));

            return $this->redirectToRoute('app_compliance_index');
        }

        // === PILLAR 1: ICT Risk Management (Art. 5-16) ===
        $ictRiskMetrics = $this->getIctRiskManagementMetrics();

        // === PILLAR 2: ICT Incident Management (Art. 17-23) ===
        $incidentMetrics = $this->getIctIncidentManagementMetrics();

        // === PILLAR 3: Digital Operational Resilience Testing (Art. 24-27) ===
        $testingMetrics = $this->getResilienceTestingMetrics();

        // === PILLAR 4: ICT Third-Party Risk Management (Art. 28-44) ===
        $thirdPartyMetrics = $this->getThirdPartyRiskMetrics();

        // === PILLAR 5: Information Sharing (Art. 45) ===
        $sharingMetrics = $this->getInformationSharingMetrics();

        // Calculate overall compliance score
        $overallScore = $this->calculateOverallComplianceScore(
            $ictRiskMetrics,
            $incidentMetrics,
            $testingMetrics,
            $thirdPartyMetrics
        );

        return $this->render('dora_compliance/dashboard.html.twig', [
            'framework' => $doraFramework,
            'ict_risk' => $ictRiskMetrics,
            'incidents' => $incidentMetrics,
            'testing' => $testingMetrics,
            'third_party' => $thirdPartyMetrics,
            'information_sharing' => $sharingMetrics,
            'overall_score' => $overallScore,
        ]);
    }

    /**
     * AND-condition: one of the keywords occurs (case-insensitive) in one of the string fields.
     *
     * @param list<string> $fields
     * @param list<string> $keywords
     */
    private function matching(QueryBuilder $qb, array $fields, array $keywords): QueryBuilder
    {
        $or = $qb->expr()->orX();
        foreach ($keywords as $i => $keyword) {
            foreach ($fields as $field) {
                $or->add('LOWER(' . $field . ') LIKE :kw' . $i);
            }
            $qb->setParameter('kw' . $i, LikePattern::contains($keyword));
        }

        return $qb->andWhere($or);
    }

    /** COUNT of the query's root rows (the doctrine tenant filter applies like for findAll()). */
    private function countRows(QueryBuilder $qb): int
    {
        return (int) (clone $qb)->select('COUNT(' . $qb->getRootAliases()[0] . '.id)')->getQuery()->getSingleScalarResult();
    }

    /**
     * PILLAR 1: ICT Risk Management Metrics (Art. 5-16)
     */
    private function getIctRiskManagementMetrics(): array
    {
        $totalRisks = $this->countRows($this->riskRepository->createQueryBuilder('r'));

        // ICT-related risks (filter by category or name containing ICT/IT/Cyber)
        $ictRisks = $this->matching(
            $this->riskRepository->createQueryBuilder('r'),
            ['r.category', 'r.title', 'r.description'],
            ['ict', 'it ', 'cyber', 'digital', 'system', 'network', 'data', 'software', 'hardware'],
        );
        $totalIctRisks = $this->countRows($ictRisks);

        // Risk bands are the organisation's (RiskMatrixThresholds): group by tenant + score inputs
        $highIctRisks = 0;
        $criticalIctRisks = 0;
        $bands = (clone $ictRisks)
            ->select('t AS tenant, r.probability AS p, r.impact AS i, COUNT(r.id) AS n')
            ->leftJoin('r.tenant', 't')
            ->groupBy('t.id, r.probability, r.impact')
            ->getQuery()->getResult();
        foreach ($bands as $band) {
            $level = (int) $band['p'] * (int) $band['i'];
            $highIctRisks += $level >= RiskMatrixThresholds::highMin($band['tenant']) ? (int) $band['n'] : 0;
            $criticalIctRisks += $level >= RiskMatrixThresholds::criticalMin($band['tenant']) ? (int) $band['n'] : 0;
        }
        $treatedIctRisks = $this->countRows((clone $ictRisks)->andWhere('r.treatmentStrategy IS NOT NULL'));
        $treatmentRate = $totalIctRisks > 0 ? round(($treatedIctRisks / $totalIctRisks) * 100) : 0;

        // ICT Assets inventory (Art. 8)
        $tenant = $this->getUser()?->getTenant();
        $totalIctAssets = 0;
        $classifiedIctAssets = 0;
        if ($tenant) {
            $ictAssets = $this->matching(
                $this->assetRepository->createQueryBuilder('a')
                    ->where('a.tenant = :tenant')->andWhere('a.status = :status')
                    ->setParameter('tenant', $tenant)->setParameter('status', AssetStatus::Active->value),
                ['a.assetType', 'a.name'],
                ['hardware', 'software', 'network', 'server', 'database', 'application', 'system', 'ict'],
            );
            $totalIctAssets = $this->countRows($ictAssets);
            $classifiedIctAssets = $this->countRows((clone $ictAssets)->andWhere(
                'a.confidentialityValue > 0 OR a.integrityValue > 0 OR a.availabilityValue > 0'
            ));
        }
        $assetClassificationRate = $totalIctAssets > 0 ? round(($classifiedIctAssets / $totalIctAssets) * 100) : 0;

        // Critical business functions (Art. 8)
        $criticalProcesses = $this->businessProcessRepository->createQueryBuilder('p')
            ->where('p.criticality IN (:levels)')->setParameter('levels', ['critical', 'high']);
        $criticalProcessCount = $this->countRows($criticalProcesses);
        $processesWithRto = $this->countRows((clone $criticalProcesses)->andWhere('p.rto IS NOT NULL'));
        $rtoCoverage = $criticalProcessCount > 0 ? round(($processesWithRto / $criticalProcessCount) * 100) : 0;

        // Controls implementation (Art. 9)
        $ictControls = $this->controlRepository->createQueryBuilder('c')
            ->where('c.category IN (:categories)')
            ->setParameter('categories', ['access_control', 'cryptography', 'network_security', 'operations_security', 'system_acquisition']);
        if ($this->countRows($ictControls) === 0) {
            // Fallback: all applicable controls
            $ictControls = $this->controlRepository->createQueryBuilder('c')
                ->where('c.tenant = :tenant')->andWhere('c.applicable = :applicable')
                ->setParameter('tenant', $tenant)->setParameter('applicable', true);
            $controlTotal = $tenant ? $this->countRows($ictControls) : 0;
        } else {
            $controlTotal = $this->countRows($ictControls);
        }
        $implementedControls = $controlTotal > 0
            ? $this->countRows((clone $ictControls)->andWhere('c.implementationStatus = :implemented')->setParameter('implemented', 'implemented'))
            : 0;
        $controlImplementationRate = $controlTotal > 0 ? round(($implementedControls / $controlTotal) * 100) : 0;

        return [
            'total_risks' => $totalRisks,
            'ict_risks' => $totalIctRisks,
            'high_ict_risks' => $highIctRisks,
            'critical_ict_risks' => $criticalIctRisks,
            'treatment_rate' => $treatmentRate,
            'ict_assets' => $totalIctAssets,
            'asset_classification_rate' => $assetClassificationRate,
            'critical_processes' => $criticalProcessCount,
            'rto_coverage' => $rtoCoverage,
            'control_implementation_rate' => $controlImplementationRate,
            'score' => round(($treatmentRate + $assetClassificationRate + $rtoCoverage + $controlImplementationRate) / 4),
        ];
    }

    /**
     * PILLAR 2: ICT Incident Management Metrics (Art. 17-23)
     */
    private function getIctIncidentManagementMetrics(): array
    {
        $yearStart = new DateTimeImmutable('first day of january this year midnight');
        $yearEnd = $yearStart->modify('+1 year');
        $openStates = [IncidentStatus::Reported->value, IncidentStatus::InInvestigation->value, IncidentStatus::InResolution->value];

        // Filter for ICT-related incidents (no keyword match = not ICT-related)
        $ictIncidents = $this->matching(
            $this->incidentRepository->createQueryBuilder('i'),
            ['i.category', 'i.title'],
            ['ict', 'cyber', 'system', 'network', 'data', 'security', 'malware', 'breach', 'outage'],
        );
        $totalIctIncidents = $this->countRows($ictIncidents);

        // Major ICT-related incidents: the DORA Art. 18 classification, not the severity.
        $major = (clone $ictIncidents)->andWhere('i.ictIncidentClassification = :major')->setParameter('major', ReportingPlanner::DORA_MAJOR);
        $totalMajorIncidents = $this->countRows($major);

        $thisYear = static fn (QueryBuilder $qb): QueryBuilder => (clone $qb)
            ->andWhere('i.detectedAt >= :yearStart')->andWhere('i.detectedAt < :yearEnd')
            ->setParameter('yearStart', $yearStart)->setParameter('yearEnd', $yearEnd);
        $majorIncidentsYtd = $this->countRows($thisYear($major));

        $open = static fn (QueryBuilder $qb): QueryBuilder => (clone $qb)->andWhere('i.status IN (:open)')->setParameter('open', $openStates);
        $openIncidents = $this->countRows($open($ictIncidents));
        $openMajorIncidents = $this->countRows($open($major));

        // Initial notification in time (Art. 19 (4) (a)), from the DORA reporting duties: needs the major rows
        $reportedIn4h = 0;
        if ($totalMajorIncidents > 0) {
            foreach ((clone $major)->setMaxResults(1000)->getQuery()->getResult() as $incident) {
                if ($this->reportingPlanner->duty($incident, SlaDeadlineType::DoraInitialNotification4h)?->isReportedInTime() === true) {
                    ++$reportedIn4h;
                }
            }
        }
        $reportingComplianceRate = $totalMajorIncidents > 0 ? round(($reportedIn4h / $totalMajorIncidents) * 100) : 0;

        // Mean Time To Resolve (MTTR): only the two dates of this year's resolved incidents
        $resolved = $thisYear($ictIncidents)->andWhere('i.resolvedAt IS NOT NULL')
            ->select('i.detectedAt AS detected, i.resolvedAt AS resolved')->getQuery()->getScalarResult();
        $mttrHours = 0;
        if (count($resolved) > 0) {
            $totalHours = 0;
            foreach ($resolved as $row) {
                $diff = (new DateTimeImmutable($row['detected']))->diff(new DateTimeImmutable($row['resolved']));
                $totalHours += ($diff->days * 24) + $diff->h;
            }
            $mttrHours = round($totalHours / count($resolved));
        }

        // Incident classification compliance
        $classifiedIncidents = $this->countRows((clone $ictIncidents)->andWhere('i.severity IS NOT NULL'));
        $classificationRate = $totalIctIncidents > 0 ? round(($classifiedIncidents / $totalIctIncidents) * 100) : 0;

        return [
            'total_incidents' => $totalIctIncidents,
            'major_incidents' => $totalMajorIncidents,
            'major_incidents_ytd' => $majorIncidentsYtd,
            'open_incidents' => $openIncidents,
            'open_major_incidents' => $openMajorIncidents,
            'reporting_compliance_rate' => $reportingComplianceRate,
            'mttr_hours' => $mttrHours,
            'classification_rate' => $classificationRate,
            'score' => round(($reportingComplianceRate + $classificationRate + min(100, max(0, 100 - ($mttrHours / 24)))) / 3),
        ];
    }

    /**
     * PILLAR 3: Digital Operational Resilience Testing Metrics (Art. 24-27)
     */
    private function getResilienceTestingMetrics(): array
    {
        $yearStart = new DateTimeImmutable('first day of january this year midnight');

        // BC Exercises / Resilience Tests
        $exercisesThisYear = $this->bcExerciseRepository->createQueryBuilder('e')
            ->where('e.exerciseDate >= :yearStart')->andWhere('e.exerciseDate < :yearEnd')
            ->setParameter('yearStart', $yearStart)->setParameter('yearEnd', $yearStart->modify('+1 year'));
        $exercisesPlanned = $this->countRows($exercisesThisYear);
        $exercisesCompleted = $this->countRows((clone $exercisesThisYear)
            ->andWhere('e.status = :completed')->setParameter('completed', BCExerciseStatus::Completed->value));

        // BC Plans coverage
        $activePlans = $this->bcPlanRepository->createQueryBuilder('p')
            ->where('p.status IN (:active)')->setParameter('active', ['approved', 'active']);
        $activePlanCount = $this->countRows($activePlans);

        // Critical processes with BC plans (the relation is owned by BusinessContinuityPlan)
        $criticalProcesses = $this->businessProcessRepository->createQueryBuilder('bp')
            ->where('bp.criticality = :critical')->setParameter('critical', 'critical');
        $criticalCount = $this->countRows($criticalProcesses);
        $withPlan = $this->countRows((clone $criticalProcesses)->andWhere(
            'EXISTS (SELECT 1 FROM ' . BusinessContinuityPlan::class . ' pl WHERE pl.businessProcess = bp)'
        ));
        $bcPlanCoverage = $criticalCount > 0 ? round(($withPlan / $criticalCount) * 100) : 0;

        // Training / awareness for resilience
        $resilienceTrainings = $this->countRows($this->matching(
            $this->trainingRepository->createQueryBuilder('t'),
            ['t.title', 't.description', 't.trainingType'],
            ['resilience', 'continuity', 'disaster', 'recovery', 'backup', 'incident'],
        ));

        // Minimum 1 exercise per year requirement
        $exerciseCompliance = $exercisesCompleted >= 1 ? 100 : ($exercisesPlanned > 0 ? 50 : 0);

        return [
            'exercises_planned' => $exercisesPlanned,
            'exercises_completed' => $exercisesCompleted,
            'active_bc_plans' => $activePlanCount,
            'bc_plan_coverage' => $bcPlanCoverage,
            'resilience_trainings' => $resilienceTrainings,
            'exercise_compliance' => $exerciseCompliance,
            'score' => round(($exerciseCompliance + $bcPlanCoverage) / 2),
        ];
    }

    /**
     * PILLAR 4: ICT Third-Party Risk Management Metrics (Art. 28-44)
     */
    private function getThirdPartyRiskMetrics(): array
    {
        // ICT third-party providers (Supplier has no generic "type"; use ictFunctionType + serviceProvided)
        $ictProviders = $this->matching(
            $this->supplierRepository->createQueryBuilder('s'),
            ['s.ictFunctionType', 's.serviceProvided'],
            ['ict', 'it ', 'cloud', 'software', 'hosting', 'data', 'network', 'saas', 'iaas', 'paas'],
        );
        $totalIctProviders = $this->countRows($ictProviders);

        // Critical ICT providers
        $criticalProviders = (clone $ictProviders)->andWhere('s.criticality IN (:critical)')->setParameter('critical', ['critical', 'high']);
        $totalCriticalProviders = $this->countRows($criticalProviders);

        // Assessed providers
        $assessed = $this->countRows((clone $criticalProviders)->andWhere('s.lastSecurityAssessment IS NOT NULL'));
        $assessmentRate = $totalCriticalProviders > 0 ? round(($assessed / $totalCriticalProviders) * 100) : 0;

        // Overdue assessments (more than 365 full days ago, or never)
        $overdueAssessments = $this->countRows((clone $criticalProviders)
            ->andWhere('s.lastSecurityAssessment IS NULL OR s.lastSecurityAssessment <= :overdue')
            ->setParameter('overdue', new DateTimeImmutable('-366 days')));

        // Concentration risk
        $highDependencyProviders = $this->countRows((clone $ictProviders)
            ->andWhere('s.ictCriticality IN (:dependency)')->setParameter('dependency', ['critical', 'important']));

        // Exit strategies
        $withExitStrategy = $this->countRows((clone $criticalProviders)->andWhere('s.hasExitStrategy = true'));
        $exitStrategyRate = $totalCriticalProviders > 0 ? round(($withExitStrategy / $totalCriticalProviders) * 100) : 0;

        return [
            'total_ict_providers' => $totalIctProviders,
            'critical_providers' => $totalCriticalProviders,
            'assessment_rate' => $assessmentRate,
            'overdue_assessments' => $overdueAssessments,
            'high_dependency_providers' => $highDependencyProviders,
            'exit_strategy_rate' => $exitStrategyRate,
            'score' => round(($assessmentRate + $exitStrategyRate) / 2),
        ];
    }

    /**
     * PILLAR 5: Information Sharing Metrics (Art. 45)
     */
    private function getInformationSharingMetrics(): array
    {
        // Information sharing is mostly organizational/process based, tracked through controls
        $tenant = $this->getUser()?->getTenant();
        $controls = $this->controlRepository->createQueryBuilder('c')
            ->where('c.category = :category')->setParameter('category', 'information_sharing');
        if ($this->countRows($controls) === 0) {
            // Look for applicable controls with information sharing in the name
            $controls = $this->matching(
                $this->controlRepository->createQueryBuilder('c')
                    ->where('c.tenant = :tenant')->andWhere('c.applicable = :applicable')
                    ->setParameter('tenant', $tenant)->setParameter('applicable', true),
                ['c.name'],
                ['information sharing', 'threat intelligence'],
            );
            $total = $tenant ? $this->countRows($controls) : 0;
        } else {
            $total = $this->countRows($controls);
        }

        $implemented = $total > 0
            ? $this->countRows((clone $controls)->andWhere('c.implementationStatus = :implemented')->setParameter('implemented', 'implemented'))
            : 0;
        $implementationRate = $total > 0 ? round(($implemented / $total) * 100) : 0;

        return [
            'controls_total' => $total,
            'controls_implemented' => $implemented,
            'implementation_rate' => $implementationRate,
            'score' => $implementationRate,
        ];
    }

    /**
     * Generate a structured DORA Art. 19 ICT incident report PDF.
     *
     * Produces a report conforming to DORA RTS requirements:
     * - Header with organization, LEI, reporting date, reference number
     * - Classification: major/non-major ICT incident with criteria
     * - Details: description, timeline, affected services, financial impact
     * - DORA reporting timeline: Detection -> Initial (4h) -> Intermediate (72h) -> Final (1 month)
     */
    #[Route('/dora/ict-incident-report/{id}/pdf', name: 'app_dora_ict_incident_report_pdf', methods: ['GET'])]
    #[IsGranted('ROLE_MANAGER')]
    public function ictIncidentReportPdf(Incident $incident): Response
    {
        $generatedAt = new DateTime();
        $user = $this->security->getUser();
        $organizationName = $user?->getTenant()?->getName() ?? 'Organization';

        $pdf = $this->pdfExportService->generatePdf('dora/ict_incident_report_pdf.html.twig', [
            'incident' => $incident,
            'generated_at' => $generatedAt,
            'organization_name' => $organizationName,
        ]);

        $filename = sprintf(
            'dora-ict-incident-report_%s_%s.pdf',
            $incident->getIncidentNumber(),
            $generatedAt->format('Y-m-d')
        );

        return new Response($pdf, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * Calculate overall DORA compliance score
     */
    private function calculateOverallComplianceScore(array $ictRisk, array $incidents, array $testing, array $thirdParty): array
    {
        // Weight the pillars (ICT Risk and Third-Party are most critical under DORA)
        $weights = [
            'ict_risk' => 30,
            'incidents' => 25,
            'testing' => 20,
            'third_party' => 25,
        ];

        $weightedScore = (
            ($ictRisk['score'] * $weights['ict_risk']) +
            ($incidents['score'] * $weights['incidents']) +
            ($testing['score'] * $weights['testing']) +
            ($thirdParty['score'] * $weights['third_party'])
        ) / array_sum($weights);

        $status = match (true) {
            $weightedScore >= 90 => 'compliant',
            $weightedScore >= 70 => 'partial',
            $weightedScore >= 50 => 'in_progress',
            default => 'non_compliant',
        };

        return [
            'score' => round($weightedScore),
            'status' => $status,
            'pillar_scores' => [
                'ict_risk' => $ictRisk['score'],
                'incidents' => $incidents['score'],
                'testing' => $testing['score'],
                'third_party' => $thirdParty['score'],
            ],
        ];
    }
}
