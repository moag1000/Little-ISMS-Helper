<?php

declare(strict_types=1);

namespace App\Tests\Service\Compliance\Pairs;

use App\Entity\ComplianceFramework;
use App\Entity\ComplianceMapping;
use App\Entity\ComplianceRequirement;
use App\Service\Compliance\Pairs\CrossFrameworkPairSet;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The cross-framework page reads plain rows (best percentage per target requirement) instead of entities;
 * the coverage rule must stay this one: best mapping per target, capped at 100 %, over the top-level count.
 */
final class CrossFrameworkPairSetCoverageTest extends TestCase
{
    #[Test]
    public function entityAndRowPathGiveTheSameCoverage(): void
    {
        $source = (new ComplianceFramework())->setName('Source')->setCode('S');
        $target = (new ComplianceFramework())->setName('Target')->setCode('T');

        $mappings = [];
        foreach ([[1, 60], [1, 100], [2, 30], [3, 150]] as [$targetId, $percentage]) {
            $requirement = $this->createStub(ComplianceRequirement::class);
            $requirement->method('getId')->willReturn($targetId);
            $mappings[] = $this->mapping($requirement, $percentage);
        }

        $viaEntities = CrossFrameworkPairSet::coverageOf($source, $target, $mappings, 4);
        $viaRows = CrossFrameworkPairSet::coverageOfBest($source, $target, [1 => 100, 2 => 30, 3 => 150], 4);

        self::assertSame($viaEntities, $viaRows);
        self::assertSame(3, $viaRows['covered_requirements']);
        self::assertSame(57.5, $viaRows['coverage_percentage']); // (100 + 30 + 100) / 4
        self::assertSame(2, $viaRows['strong_mappings']);
        self::assertSame(1, $viaRows['weak_mappings']);
    }

    private function mapping(ComplianceRequirement $target, int $percentage): ComplianceMapping
    {
        $mapping = $this->createStub(ComplianceMapping::class);
        $mapping->method('getTargetRequirement')->willReturn($target);
        $mapping->method('getMappingPercentage')->willReturn($percentage);

        return $mapping;
    }
}
