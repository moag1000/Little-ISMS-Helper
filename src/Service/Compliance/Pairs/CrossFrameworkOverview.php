<?php

declare(strict_types=1);

namespace App\Service\Compliance\Pairs;

use App\Entity\ComplianceFramework;
use App\Entity\ComplianceMapping;
use App\Repository\ComplianceMappingRepository;
use App\Repository\ComplianceRequirementRepository;

/**
 * What the cross-framework page shows: the coverage matrix and, per framework pair, the strongest mappings.
 *
 * Plain rows for every pair in one query (was two full loads per pair: with the real catalogues that is hundreds
 * of loads and every mapping as an entity); entities only for the few the page lists. The coverage rule stays
 * {@see CrossFrameworkPairSet::coverageOfBest()}.
 */
final readonly class CrossFrameworkOverview
{
    /** Mappings listed per framework pair (the counts above cover all of them). */
    public const LISTED_PER_PAIR = 20;

    public function __construct(
        private ComplianceMappingRepository $mappings,
        private ComplianceRequirementRepository $requirements,
    ) {
    }

    /**
     * @param array<ComplianceFramework> $frameworks
     * @return array{
     *   cross_mappings: list<array{source: ComplianceFramework, target: ComplianceFramework, mappings: list<ComplianceMapping>, total: int, coverage: array<string, mixed>}>,
     *   coverage_matrix: array<string, array<string, array<string, mixed>>>
     * }
     */
    public function build(array $frameworks): array
    {
        $pairRows = $this->mappings->findCrossFrameworkPairRows($frameworks);
        $topLevelCounts = [];
        foreach ($frameworks as $framework) {
            $topLevelCounts[(int) $framework->getId()] = $this->requirements->countTopLevelByFramework($framework);
        }

        $coverageMatrix = [];
        $listedIds = [];
        $pairs = [];
        foreach ($frameworks as $framework) {
            foreach ($frameworks as $targetFramework) {
                if ($framework->getId() === $targetFramework->getId()) {
                    continue;
                }

                $rows = $pairRows[(int) $framework->getId()][(int) $targetFramework->getId()] ?? [];
                $best = [];
                foreach ($rows as $row) {
                    $best[$row['target']] = max($best[$row['target']] ?? 0, $row['pct']);
                }
                $coverage = CrossFrameworkPairSet::coverageOfBest(
                    $framework,
                    $targetFramework,
                    $best,
                    $topLevelCounts[(int) $targetFramework->getId()] ?? 0,
                );
                $coverageMatrix[(string) $framework->getCode()][(string) $targetFramework->getCode()] = $coverage;

                if ($rows !== []) {
                    $shownIds = array_column(array_slice($rows, 0, self::LISTED_PER_PAIR), 'id');
                    $pairs[] = [$framework, $targetFramework, $shownIds, count($rows), $coverage];
                    array_push($listedIds, ...$shownIds);
                }
            }
        }

        $listed = [];
        foreach ($this->mappings->findWithRequirementsByIds($listedIds) as $mapping) {
            $listed[$mapping->getId()] = $mapping;
        }

        $crossMappings = [];
        foreach ($pairs as [$framework, $targetFramework, $ids, $count, $coverage]) {
            $crossMappings[] = [
                'source' => $framework,
                'target' => $targetFramework,
                'mappings' => array_values(array_filter(array_map(static fn (int $id): ?ComplianceMapping => $listed[$id] ?? null, $ids))),
                'total' => $count,
                'coverage' => $coverage,
            ];
        }

        return ['cross_mappings' => $crossMappings, 'coverage_matrix' => $coverageMatrix];
    }
}
