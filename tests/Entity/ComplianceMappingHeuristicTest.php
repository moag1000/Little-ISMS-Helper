<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\ComplianceMapping;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ComplianceMappingHeuristicTest extends TestCase
{
    #[Test]
    public function pivotDerivedPairsAreHeuristic(): void
    {
        $mapping = (new ComplianceMapping())->setProvenanceSource('derived_iso27001_pivot');

        self::assertTrue($mapping->isHeuristic());
    }

    #[Test]
    public function expertReviewSupplementPairsAreHeuristicUntilApproved(): void
    {
        $mapping = (new ComplianceMapping())->setProvenanceSource('derived_expert_review');

        self::assertTrue($mapping->isHeuristic());
        self::assertFalse($mapping->setReviewStatus('approved')->isHeuristic());
    }

    #[Test]
    public function aPivotPairStopsBeingHeuristicOnceApproved(): void
    {
        $mapping = (new ComplianceMapping())->setProvenanceSource('derived_iso27001_pivot')->setReviewStatus('approved');

        self::assertFalse($mapping->isHeuristic());
    }

    #[Test]
    public function officialAndUnknownProvenanceIsNotHeuristic(): void
    {
        self::assertFalse((new ComplianceMapping())->setProvenanceSource('official_bsi_crosswalk')->isHeuristic());
        self::assertFalse((new ComplianceMapping())->isHeuristic());
    }
}
