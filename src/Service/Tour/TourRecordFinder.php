<?php

declare(strict_types=1);

namespace App\Service\Tour;

use App\Entity\Asset;
use App\Entity\BusinessContinuityPlan;
use App\Entity\BusinessProcess;
use App\Entity\ComplianceFramework;
use App\Entity\Control;
use App\Entity\DataBreach;
use App\Entity\Document;
use App\Entity\Incident;
use App\Entity\ManagementDecision;
use App\Entity\ProcessingActivity;
use App\Entity\Risk;
use App\Entity\RiskTreatmentPlan;
use App\Entity\User;
use App\Service\TenantContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * The record of the current organisation a tour step opens: the one worth
 * showing (open incident, highest risk, own risk that is due next), or null
 * when there is none the person may see.
 */
class TourRecordFinder
{
    /**
     * kind => entity, page, DQL condition, DQL rank (highest first).
     *
     * @var array<string, array{class: class-string, route: string, where: string|null, rank: string}>
     */
    public const array KINDS = [
        'asset' => ['class' => Asset::class, 'route' => 'app_asset_show', 'where' => null, 'rank' => "CASE WHEN e.status = 'active' THEN 1 ELSE 0 END"],
        'risk' => ['class' => Risk::class, 'route' => 'app_risk_show', 'where' => "e.status <> 'closed'", 'rank' => 'e.residualProbability * e.residualImpact'],
        'own_risk' => ['class' => Risk::class, 'route' => 'app_risk_show', 'where' => "e.status <> 'closed' AND (e.riskOwner = :user OR ownerPerson.linkedUser = :user)", 'rank' => 'e.residualProbability * e.residualImpact'],
        'treatment_plan' => ['class' => RiskTreatmentPlan::class, 'route' => 'app_risk_treatment_plan_show', 'where' => null, 'rank' => "CASE WHEN e.status IN ('planned', 'in_progress') THEN 1 ELSE 0 END"],
        'incident' => ['class' => Incident::class, 'route' => 'app_incident_show', 'where' => null, 'rank' => 'CASE WHEN e.closedAt IS NULL THEN 1 ELSE 0 END'],
        'control' => ['class' => Control::class, 'route' => 'app_soa_show', 'where' => 'e.applicable = true', 'rank' => 'SIZE(e.evidenceDocuments)'],
        'policy' => ['class' => Document::class, 'route' => 'app_document_show', 'where' => "e.status IN ('approved', 'published')", 'rank' => "CASE WHEN e.category = 'policy' THEN 1 ELSE 0 END"],
        'decision' => ['class' => ManagementDecision::class, 'route' => 'app_management_decision_show', 'where' => null, 'rank' => "CASE WHEN e.status = 'pending' THEN 1 ELSE 0 END"],
        'process' => ['class' => BusinessProcess::class, 'route' => 'app_business_process_show', 'where' => null, 'rank' => "CASE WHEN e.criticality = 'critical' THEN 2 WHEN e.criticality = 'high' THEN 1 ELSE 0 END"],
        'bc_plan' => ['class' => BusinessContinuityPlan::class, 'route' => 'app_bc_plan_show', 'where' => null, 'rank' => "CASE WHEN e.status = 'active' THEN 1 ELSE 0 END"],
        'breach' => ['class' => DataBreach::class, 'route' => 'app_data_breach_show', 'where' => null, 'rank' => "CASE WHEN e.status = 'closed' THEN 0 ELSE 1 END"],
        'processing_activity' => ['class' => ProcessingActivity::class, 'route' => 'app_processing_activity_show', 'where' => null, 'rank' => "CASE WHEN e.status = 'active' THEN 1 ELSE 0 END"],
        'framework' => ['class' => ComplianceFramework::class, 'route' => 'app_compliance_framework', 'where' => 'e.active = true', 'rank' => "CASE WHEN e.code = 'ISO27001' THEN 1 ELSE 0 END"],
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TenantContext $tenantContext,
        private readonly Security $security,
    ) {
    }

    public function find(string $kind): ?object
    {
        ['class' => $class, 'where' => $where, 'rank' => $rank] = self::KINDS[$kind];
        $query = $this->entityManager->createQueryBuilder()
            ->select('e', '(' . $rank . ') AS HIDDEN tourRank')
            ->from($class, 'e')
            ->orderBy('tourRank', \SortDirection::Descending)
            ->addOrderBy('e.id', \SortDirection::Descending)
            ->setMaxResults(1);

        // The framework catalogue is global; everything else belongs to an organisation.
        if ($class !== ComplianceFramework::class) {
            $tenant = $this->tenantContext->getCurrentTenant();
            if ($tenant === null) {
                return null;
            }
            $query->andWhere('e.tenant = :tenant')->setParameter('tenant', $tenant);
        }
        if ($where !== null) {
            $query->andWhere($where);
        }
        if ($kind === 'own_risk') {
            $user = $this->security->getUser();
            if (!$user instanceof User) {
                return null;
            }
            $query->leftJoin('e.riskOwnerPerson', 'ownerPerson')->setParameter('user', $user);
        }

        $record = $query->getQuery()->getOneOrNullResult();
        // The document page checks its voter inside the action, where PageAccess does not see it.
        if (!is_object($record) || ($record instanceof Document && !$this->security->isGranted('view', $record))) {
            return null;
        }

        return $record;
    }
}
