<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ComplianceFramework;
use App\Entity\ComplianceMapping;
use App\Entity\ComplianceRequirementFulfillment;
use App\Entity\FulfillmentInheritanceLog;
use App\Entity\Tenant;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<FulfillmentInheritanceLog>
 */
class FulfillmentInheritanceLogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FulfillmentInheritanceLog::class);
    }

    public function countPendingReview(Tenant $tenant, ?ComplianceFramework $framework = null): int
    {
        $qb = $this->createQueryBuilder('l')
            ->select('COUNT(l.id)')
            ->where('l.tenant = :tenant')
            ->andWhere('l.reviewStatus IN (:pending)')
            ->setParameter('tenant', $tenant)
            ->setParameter('pending', [
                FulfillmentInheritanceLog::STATUS_PENDING_REVIEW,
                FulfillmentInheritanceLog::STATUS_SOURCE_UPDATED,
            ]);

        if ($framework !== null) {
            $qb->innerJoin('l.fulfillment', 'f')
                ->innerJoin('f.requirement', 'r')
                ->andWhere('r.framework = :framework')
                ->setParameter('framework', $framework);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * Mappings this organisation has accepted (a confirmed suggestion, or one already implemented).
     *
     * @return array<int, true> mapping id => true
     */
    public function confirmedMappingIds(Tenant $tenant): array
    {
        $rows = $this->createQueryBuilder('l')
            ->select('DISTINCT IDENTITY(l.derivedFromMapping) AS id')
            ->where('l.tenant = :tenant')
            ->andWhere('l.reviewStatus IN (:accepted)')
            ->setParameter('tenant', $tenant)
            ->setParameter('accepted', [FulfillmentInheritanceLog::STATUS_CONFIRMED, FulfillmentInheritanceLog::STATUS_IMPLEMENTED])
            ->getQuery()
            ->getScalarResult();

        $ids = [];
        foreach ($rows as $row) {
            $ids[(int) $row['id']] = true;
        }

        return $ids;
    }

    /**
     * Active frameworks that operational pairs derived over ISO 27001 (not yet approved) point at.
     *
     * @return list<\App\Entity\ComplianceFramework>
     */
    public function frameworksTargetedByHeuristicPairs(): array
    {
        $qb = $this->getEntityManager()->createQueryBuilder()
            ->from(ComplianceMapping::class, 'cm')
            ->select('DISTINCT IDENTITY(r.framework) AS fid')
            ->innerJoin('cm.targetRequirement', 'r')
            ->where('cm.provenanceSource = :pivot')
            ->andWhere('cm.reviewStatus <> :approved')
            ->setParameter('pivot', ComplianceMapping::PROVENANCE_DERIVED_PIVOT)
            ->setParameter('approved', 'approved');
        $qb->andWhere('cm.lifecycleState IN (:operationalStates)')->setParameter('operationalStates', ComplianceMapping::OPERATIONAL_STATES);
        $ids = array_map('intval', array_column($qb->getQuery()->getScalarResult(), 'fid'));
        if ($ids === []) {
            return [];
        }

        return $this->getEntityManager()->createQueryBuilder()
            ->select('f')
            ->from(\App\Entity\ComplianceFramework::class, 'f')
            ->where('f.id IN (:ids)')
            ->andWhere('f.active = true')
            ->setParameter('ids', $ids)
            ->setMaxResults(20)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return FulfillmentInheritanceLog[]
     */
    public function findForQueue(Tenant $tenant, ComplianceFramework $framework, ?string $statusFilter = null): array
    {
        $qb = $this->createQueryBuilder('l')
            ->innerJoin('l.fulfillment', 'f')
            ->innerJoin('f.requirement', 'r')
            ->innerJoin('l.derivedFromMapping', 'm')
            ->where('l.tenant = :tenant')
            ->andWhere('r.framework = :framework')
            ->setParameter('tenant', $tenant)
            ->setParameter('framework', $framework)
            ->orderBy('m.confidence', \SortDirection::Descending)
            ->addOrderBy('l.suggestedPercentage', \SortDirection::Descending);

        if ($statusFilter === 'pending') {
            $qb->andWhere('l.reviewStatus IN (:statuses)')
                ->setParameter('statuses', [
                    FulfillmentInheritanceLog::STATUS_PENDING_REVIEW,
                    FulfillmentInheritanceLog::STATUS_SOURCE_UPDATED,
                ]);
        } elseif ($statusFilter === 'source_updated') {
            $qb->andWhere('l.reviewStatus = :status')
                ->setParameter('status', FulfillmentInheritanceLog::STATUS_SOURCE_UPDATED);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return FulfillmentInheritanceLog[]
     */
    public function findByFulfillment(ComplianceRequirementFulfillment $fulfillment): array
    {
        return $this->createQueryBuilder('l')
            ->where('l.fulfillment = :fulfillment')
            ->setParameter('fulfillment', $fulfillment)
            ->orderBy('l.createdAt', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Returns the code of the first ComplianceFramework that has at least one
     * pending-review inheritance suggestion for the given tenant, or null when
     * none exist. Used by DataReuseHubController to build a deep-link CTA.
     */
    public function findFirstFrameworkCodeWithPending(Tenant $tenant): ?string
    {
        $result = $this->createQueryBuilder('l')
            ->select('fw.code')
            ->innerJoin('l.fulfillment', 'f')
            ->innerJoin('f.requirement', 'r')
            ->innerJoin('r.framework', 'fw')
            ->where('l.tenant = :tenant')
            ->andWhere('l.reviewStatus IN (:pending)')
            ->setParameter('tenant', $tenant)
            ->setParameter('pending', [
                FulfillmentInheritanceLog::STATUS_PENDING_REVIEW,
                FulfillmentInheritanceLog::STATUS_SOURCE_UPDATED,
            ])
            ->orderBy('fw.code', \SortDirection::Ascending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $result !== null ? (string) $result['code'] : null;
    }

    /**
     * Logs for fulfillments derived from a specific source-fulfillment.
     * Used by NotifyDerivedFulfillmentsListener when source changes.
     *
     * @return FulfillmentInheritanceLog[]
     */
    public function findDerivedFromSource(ComplianceRequirementFulfillment $sourceFulfillment): array
    {
        return $this->createQueryBuilder('l')
            ->innerJoin('l.derivedFromMapping', 'm')
            ->innerJoin('m.sourceRequirement', 'sr')
            ->innerJoin(
                ComplianceRequirementFulfillment::class,
                'sf',
                'ON',
                'sf.requirement = sr AND sf.tenant = l.tenant'
            )
            ->where('sf = :source')
            ->andWhere('l.reviewStatus NOT IN (:terminal)')
            ->setParameter('source', $sourceFulfillment)
            ->setParameter('terminal', [FulfillmentInheritanceLog::STATUS_REJECTED])
            ->getQuery()
            ->getResult();
    }
}
