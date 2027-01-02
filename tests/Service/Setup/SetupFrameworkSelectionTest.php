<?php

declare(strict_types=1);

namespace App\Tests\Service\Setup;

use App\Service\FrameworkApplicabilityService;
use App\Service\Setup\SetupFrameworkSelection;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SetupFrameworkSelectionTest extends TestCase
{
    private SetupFrameworkSelection $selection;

    protected function setUp(): void
    {
        $this->selection = new SetupFrameworkSelection(new FrameworkApplicabilityService());
    }

    #[Test]
    public function classifyGroupsCodesAndPreselectsMandatoryAndRecommended(): void
    {
        $result = $this->selection->classify(['other'], '1-10', 'DE');

        $buckets = array_column($result['classification'], 'bucket');
        self::assertContains('mandatory', $buckets);
        foreach ($result['mandatory'] as $code) {
            self::assertSame('mandatory', $result['classification'][$code]['bucket']);
        }
        foreach ($result['optional'] as $code) {
            self::assertSame('optional', $result['classification'][$code]['bucket']);
        }
        self::assertSame(
            array_values(array_unique([...$result['mandatory'], ...$result['recommended']])),
            $result['preselected'],
        );
        self::assertSame([], array_intersect($result['optional'], $result['preselected']));
    }

    #[Test]
    public function finalizeAddsMandatoryCodesAndIso27001WhenTampered(): void
    {
        self::assertSame(
            ['TISAX', 'NIS2', 'BDSG', 'ISO27001'],
            $this->selection->finalize(['TISAX'], ['NIS2', 'BDSG']),
        );
    }

    #[Test]
    public function finalizeKeepsExistingSelectionWithoutDuplicates(): void
    {
        self::assertSame(
            ['ISO27001', 'NIS2'],
            $this->selection->finalize(['ISO27001', 'NIS2'], ['NIS2']),
        );
    }
}
