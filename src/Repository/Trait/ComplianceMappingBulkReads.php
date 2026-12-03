<?php

declare(strict_types=1);

namespace App\Repository\Trait;

/**
 * Grouped reads of ComplianceMappingRepository for pages that loop over frameworks.
 *
 * @phpstan-require-extends \Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository
 */
trait ComplianceMappingBulkReads
{
    /**
     * Cross-framework mappings that start or end at a top-level requirement of each framework (a mapping between
     * two requirements of the same framework counts twice, as the per-framework count always did):
     * framework id => number.
     *
     * @param list<\App\Entity\ComplianceFramework> $frameworks
     * @return array<int, int>
     */
    public function countTouchingTopLevel(array $frameworks): array
    {
        if ($frameworks === []) {
            return [];
        }

        $counts = [];
        foreach (['sourceRequirement', 'targetRequirement'] as $side) {
            $rows = $this->createQueryBuilder('m')
                ->select('IDENTITY(r.framework) AS fid', 'COUNT(m.id) AS cnt')
                ->join('m.' . $side, 'r')
                ->where('r.framework IN (:frameworks)')
                ->andWhere('r.parentRequirement IS NULL')
                ->andWhere("r.requirementType IN ('core', 'detailed')")
                ->groupBy('r.framework')
                ->setParameter('frameworks', $frameworks)
                ->getQuery()
                ->getScalarResult();
            foreach ($rows as $row) {
                $counts[(int) $row['fid']] = ($counts[(int) $row['fid']] ?? 0) + (int) $row['cnt'];
            }
        }

        return $counts;
    }
}
