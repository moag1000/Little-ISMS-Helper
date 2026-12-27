<?php

declare(strict_types=1);

namespace App\Tests\Service\Kritis;

use App\Service\Kritis\KritisThresholdAssessor;
use App\Service\Kritis\KritisThresholdResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class KritisThresholdAssessorTest extends TestCase
{
    private function assessor(): KritisThresholdAssessor
    {
        return new KritisThresholdAssessor(dirname(__DIR__, 3));
    }

    /** @return iterable<string, array{string, array<int, int|float|null>, string}> */
    public static function cases(): iterable
    {
        // Anhang 5 Nr. 1.1 Krankenhaus: 30 000 vollstationäre Fälle/Jahr
        yield 'hospital at threshold' => ['a5_1_1', [30000], KritisThresholdResult::REACHED];
        yield 'hospital below' => ['a5_1_1', [29999], KritisThresholdResult::NOT_REACHED];
        yield 'hospital without value' => ['a5_1_1', [], KritisThresholdResult::OPEN];
        // Anhang 1 Nr. 1.1.1: 104 MW or black start (0) or primary control (36)
        yield 'power plant one criterion enough' => ['a1_1_1_1', [null, null, 36], KritisThresholdResult::REACHED];
        yield 'power plant characteristic' => ['a1_1_1_1', [null, 50, null], KritisThresholdResult::REACHED];
        yield 'zero is no characteristic' => ['a1_1_1_1', [10, 0.0, 20], KritisThresholdResult::NOT_REACHED];
        yield 'flag yes' => ['a7_1_2_4', [1], KritisThresholdResult::REACHED];
        yield 'flag no' => ['a7_1_2_4', [0], KritisThresholdResult::NOT_REACHED];
        yield 'flag open' => ['a7_1_2_4', [], KritisThresholdResult::OPEN];
        yield 'finance at threshold' => ['a6_1_1_1', [15000000], KritisThresholdResult::REACHED];
        yield 'finance below' => ['a6_1_1_1', [14999999], KritisThresholdResult::NOT_REACHED];
        yield 'waste alternative criterion' => ['a8_1_1', [null, null, 33500], KritisThresholdResult::REACHED];
        yield 'social insurance' => ['a9_1_1_2', [null, 500000, null], KritisThresholdResult::REACHED];
        yield 'power plant below and open' => ['a1_1_1_1', [10, null, null], KritisThresholdResult::OPEN];
        yield 'negative value is not a value' => ['a5_1_1', [-5], KritisThresholdResult::OPEN];
    }

    /**
     * @param array<int, int|float|null> $values
     */
    #[Test]
    #[DataProvider('cases')]
    public function statusFollowsThresholdsAndMissingValues(string $id, array $values, string $expected): void
    {
        self::assertSame($expected, $this->assessor()->assess($id, $values)?->status);
    }

    #[Test]
    public function unknownCategoryHasNoAnswer(): void
    {
        self::assertNull($this->assessor()->assess('a9_9_9', [1]));
    }

    #[Test]
    public function citationNamesAnnexAndNumber(): void
    {
        self::assertSame('Anhang 5 Teil 3 Nr. 1.1 BSI-KritisV', $this->assessor()->assess('a5_1_1', [1])?->citation);
    }

    #[Test]
    public function annexNineCitesPartTwo(): void
    {
        self::assertSame('Anhang 9 Teil 2 Nr. 1.1.1 BSI-KritisV', $this->assessor()->assess('a9_1_1_1', [1])?->citation);
    }

    #[Test]
    public function catalogueCoversAnnexesOneToFiveFromAllNineAnnexes(): void
    {
        $assessor = $this->assessor();
        $ids = array_column($assessor->categories(), 'id');
        self::assertCount(133, $ids);
        self::assertSame(range(1, 9), array_values(array_unique(array_column($assessor->categories(), 'annex'))));
        self::assertContains('a1_2_3', $ids, 'Gasverteilernetz has no third level in the annex');
        self::assertSame(420000, $assessor->category('a1_3_1_2')['criteria'][0]['threshold']);
        foreach ($assessor->categories() as $category) {
            self::assertNotSame([], $category['criteria'], $category['id']);
            self::assertLessThanOrEqual(9, $category['annex']);
        }
    }
}
