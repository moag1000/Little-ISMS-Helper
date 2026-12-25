<?php

declare(strict_types=1);

namespace App\Tests\Fixtures;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * A derived pair counts in the fulfilment only with a central review and a citation. The generated libraries
 * and the review file must agree: no approval without quotes, approvals come in both directions.
 */
final class DerivedMappingReviewFixtureTest extends TestCase
{
    private const DIR = __DIR__ . '/../../fixtures/library/mappings/';

    #[Test]
    public function everyApprovedDerivedPairCarriesACitation(): void
    {
        $approved = 0;
        foreach (glob(self::DIR . '*_derived_v1.yaml') ?: [] as $file) {
            $library = Yaml::parseFile($file);
            foreach ($library['mappings'] as $entry) {
                if (($entry['review_status'] ?? null) !== 'approved') {
                    continue;
                }
                ++$approved;
                self::assertStringContainsString('Beleg', $entry['rationale'], 'approved pair without citation');
            }
        }
        self::assertGreaterThan(0, $approved);

        $review = json_decode((string) file_get_contents(self::DIR . 'derived_review_v1.json'), true, 512, JSON_THROW_ON_ERROR);
        $inFile = count(array_filter($review['pairs'], static fn (array $p): bool => $p['status'] === 'approved'));
        self::assertSame($inFile * 2, $approved, 'review file and generated libraries disagree (rerun derive_gspp_pivot_mappings.py)');
    }

    #[Test]
    public function aRejectedPairIsInNeitherDirection(): void
    {
        $review = json_decode((string) file_get_contents(self::DIR . 'derived_review_v1.json'), true, 512, JSON_THROW_ON_ERROR);
        $rejected = array_filter($review['pairs'], static fn (array $p): bool => $p['status'] === 'rejected');
        self::assertNotSame([], $rejected);
        $first = array_values($rejected)[0];
        $library = Yaml::parseFile(self::DIR . $first['framework'] . '_to_bsi-gspp_derived_v1.yaml');
        foreach ($library['mappings'] as $entry) {
            self::assertFalse($entry['source'] === $first['source'] && $entry['target'] === $first['target']);
        }
    }
}
