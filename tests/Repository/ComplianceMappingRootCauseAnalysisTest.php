<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\ComplianceRequirement;
use App\Repository\ComplianceMappingRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Requirements without any tenant fulfilment must land in the not_started
 * bucket, and their categories must not be labelled missing_control.
 */
final class ComplianceMappingRootCauseAnalysisTest extends TestCase
{
    #[Test]
    public function untouchedGapsAreReportedAsNotStarted(): void
    {
        $repository = (new \ReflectionClass(ComplianceMappingRepository::class))
            ->newInstanceWithoutConstructor();

        $gap = (new ComplianceRequirement())
            ->setRequirementId('A.5.1')
            ->setTitle('Policies')
            ->setCategory('Organizational')
            ->setPriority('high');
        (new \ReflectionProperty(ComplianceRequirement::class, 'id'))->setValue($gap, 1);

        $analysis = $repository->analyzeGapRootCauses([$gap], null);

        self::assertCount(1, $analysis['root_causes']['not_started']);
        self::assertSame(1, $analysis['summary']['not_started_count']);
        self::assertSame(
            'not_started',
            $analysis['category_patterns']['Organizational']['dominant_root_cause'],
        );
    }
}
