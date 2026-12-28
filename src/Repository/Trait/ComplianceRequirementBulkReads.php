<?php

declare(strict_types=1);

namespace App\Repository\Trait;

use App\Entity\ComplianceFramework;
use App\Entity\ComplianceRequirement;
use App\Entity\ComplianceRequirementFulfillment;
use App\Entity\Tenant;

/**
 * Reads of ComplianceRequirementRepository that serve several frameworks (or a whole catalogue) in one query —
 * for pages that loop over frameworks (dashboard, compliance overview, gap analysis).
 *
 * @phpstan-require-extends \Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository
 */
trait ComplianceRequirementBulkReads
{
    /**
     * {@see findApplicableByFramework()} for several frameworks in one query: all their requirements, ordered by
     * requirement id, in one list (the caller loops over them, it does not need them apart).
     *
     * @param array<ComplianceFramework> $frameworks
     * @return list<ComplianceRequirement>
     */
    public function findApplicableByFrameworks(array $frameworks): array
    {
        if ($frameworks === []) {
            return [];
        }

        return $this->createQueryBuilder('cr')
            ->where('cr.framework IN (:frameworks)')
            ->setParameter('frameworks', $frameworks)
            ->orderBy('cr.requirementId', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * {@see findGapsByFramework()} for several frameworks in one query: framework id => gaps, each list in the same
     * order the single-framework query returns (priority ascending).
     *
     * @param array<ComplianceFramework> $frameworks
     * @return array<int, list<ComplianceRequirement>>
     */
    public function findGapsByFrameworks(array $frameworks, int $maxFulfillment = self::GAP_MAX_FULFILLMENT, ?Tenant $tenant = null): array
    {
        if ($frameworks === []) {
            return [];
        }

        $qb = $this->createQueryBuilder('cr')
            ->where('cr.framework IN (:frameworks)')
            ->andWhere('cr.parentRequirement IS NULL')
            ->andWhere("cr.requirementType IN ('core', 'detailed')")
            ->setParameter('frameworks', $frameworks);

        if ($tenant !== null) {
            $qb->leftJoin(
                ComplianceRequirementFulfillment::class,
                'crf',
                'ON',
                'crf.requirement = cr AND crf.tenant = :tenant'
            )
                ->setParameter('tenant', $tenant)
                ->andWhere('crf.fulfillmentPercentage IS NULL OR crf.fulfillmentPercentage <= :maxFulfillment')
                ->setParameter('maxFulfillment', $maxFulfillment);
        }

        $byFramework = [];
        foreach ($qb->orderBy('cr.priority', \SortDirection::Ascending)->addOrderBy('cr.id', \SortDirection::Ascending)->getQuery()->getResult() as $requirement) {
            $byFramework[(int) $requirement->getFramework()?->getId()][] = $requirement;
        }

        return $byFramework;
    }

    /**
     * Loads the mapped controls of these requirements in one query, so that getMappedControls() of each
     * does not run its own (the controls come through the tenant filter like the lazy load does).
     *
     * @param list<ComplianceRequirement> $requirements
     */
    public function preloadMappedControls(array $requirements): void
    {
        if ($requirements === []) {
            return;
        }

        $this->createQueryBuilder('cr')
            ->select('PARTIAL cr.{id}', 'mc')
            ->leftJoin('cr.mappedControls', 'mc')
            ->where('cr IN (:requirements)')
            ->setParameter('requirements', $requirements)
            ->getQuery()
            ->getResult();
    }

    /**
     * The organisation's controls behind each requirement (hand-set mapping), requirement id => controls — one
     * query for the whole catalogue instead of one lazy load per requirement.
     *
     * @return array<int, list<\App\Entity\Control>>
     */
    public function mappedControlsByRequirement(Tenant $tenant): array
    {
        $pairs = $this->getEntityManager()->createQuery(
            'SELECT r.id AS rid, c.id AS cid FROM ' . ComplianceRequirement::class . ' r JOIN r.mappedControls c WHERE c.tenant = :tenant'
        )->setParameter('tenant', $tenant)->getScalarResult();
        if ($pairs === []) {
            return [];
        }

        $controls = [];
        foreach ($this->getEntityManager()->getRepository(\App\Entity\Control::class)->findBy(['id' => array_values(array_unique(array_column($pairs, 'cid')))]) as $control) {
            $controls[(int) $control->getId()] = $control;
        }

        $map = [];
        foreach ($pairs as $pair) {
            if (isset($controls[(int) $pair['cid']])) {
                $map[(int) $pair['rid']][] = $controls[(int) $pair['cid']];
            }
        }

        return $map;
    }

    /**
     * Ids of the top-level requirements of several frameworks in one query (same scope as
     * {@see findTopLevelByFramework()}): framework id => requirement ids.
     *
     * @param list<ComplianceFramework> $frameworks
     * @return array<int, list<int>>
     */
    public function topLevelIdsByFramework(array $frameworks): array
    {
        if ($frameworks === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('cr')
            ->select('IDENTITY(cr.framework) AS fid', 'cr.id AS rid')
            ->where('cr.framework IN (:frameworks)')
            ->andWhere('cr.parentRequirement IS NULL')
            ->andWhere("cr.requirementType IN ('core', 'detailed')")
            ->setParameter('frameworks', $frameworks)
            ->getQuery()
            ->getScalarResult();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['fid']][] = (int) $row['rid'];
        }

        return $map;
    }
}
