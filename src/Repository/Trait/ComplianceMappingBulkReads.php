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
     * @param array<\App\Entity\ComplianceFramework> $frameworks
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

    /**
     * The operational cross-framework mappings of all pairs as plain rows (no entities): the report page needs
     * the best percentage per target requirement for the coverage numbers, and full records only for the few
     * mappings it lists. Strongest first.
     *
     * @param array<\App\Entity\ComplianceFramework> $frameworks
     * @return array<int, array<int, list<array{id: int, target: int, pct: int}>>> source framework id => target framework id => rows
     */
    public function findCrossFrameworkPairRows(array $frameworks): array
    {
        if ($frameworks === []) {
            return [];
        }

        $qb = $this->createQueryBuilder('cm')
            ->select('cm.id AS id', 'IDENTITY(sr.framework) AS sf', 'IDENTITY(tr.framework) AS tf', 'tr.id AS target', 'cm.mappingPercentage AS pct')
            ->join('cm.sourceRequirement', 'sr')
            ->join('cm.targetRequirement', 'tr')
            ->where('sr.framework IN (:frameworks)')
            ->andWhere('tr.framework IN (:frameworks)')
            ->andWhere('sr.framework != tr.framework')
            ->setParameter('frameworks', $frameworks)
            ->orderBy('cm.mappingPercentage', \SortDirection::Descending)
            ->addOrderBy('cm.id', \SortDirection::Ascending);
        $this->applyOperationalStateFilter($qb);

        $result = [];
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $result[(int) $row['sf']][(int) $row['tf']][] = [
                'id' => (int) $row['id'],
                'target' => (int) $row['target'],
                'pct' => (int) $row['pct'],
            ];
        }

        return $result;
    }

    /**
     * Mappings by id with both requirements loaded, in the order of $ids.
     *
     * @param list<int> $ids
     * @return list<\App\Entity\ComplianceMapping>
     */
    public function findWithRequirementsByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var list<\App\Entity\ComplianceMapping> $mappings */
        $mappings = $this->createQueryBuilder('cm')
            ->addSelect('sr', 'tr')
            ->join('cm.sourceRequirement', 'sr')
            ->join('cm.targetRequirement', 'tr')
            ->where('cm.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();

        $byId = [];
        foreach ($mappings as $mapping) {
            $byId[$mapping->getId()] = $mapping;
        }

        return array_values(array_filter(array_map(static fn (int $id): ?\App\Entity\ComplianceMapping => $byId[$id] ?? null, $ids)));
    }
}
