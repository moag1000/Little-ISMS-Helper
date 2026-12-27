<?php

declare(strict_types=1);

namespace App\Tests\Service\Library;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/** BSI-RRM mappings: only pairs both reviewers named, identical UUIDs are equivalent, IDs exist, reverse file matches. */
final class BsiRiskManagementMappingTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../fixtures/library/';

    /** @return array<string, mixed> */
    private static function json(string $path): array
    {
        return json_decode((string) file_get_contents(self::ROOT . $path), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return list<array<string, string>> */
    private static function pairs(string $file): array
    {
        return Yaml::parseFile(self::ROOT . 'mappings/' . $file)['mappings'];
    }

    #[Test]
    public function every_pair_was_named_by_both_reviewers_and_ids_exist(): void
    {
        $review = self::json('mappings/panel_verdicts/bsi-rrm_review_v1.json')['reviewers'];
        $named = [];
        foreach (['a', 'b'] as $who) {
            foreach ($review[$who]['pairs'] as $p) {
                $named[$p['rrm'] . '|' . $p['target']][$who] = true;
            }
        }
        $rrm = array_column(self::json('catalogues/bsi-risikomanagement/catalogue.json')['requirements'], 'id');
        $gspp = array_column(self::json('catalogues/bsi-grundschutz-plusplus/catalogue.json')['requirements'], 'id');

        foreach (['bsi-rrm_to_iso27001-2022_v1.yaml', 'bsi-rrm_to_bsi-gspp_v1.yaml'] as $file) {
            $pairs = self::pairs($file);
            self::assertNotSame([], $pairs, $file);
            foreach ($pairs as $p) {
                self::assertContains($p['source'], $rrm, $file);
                self::assertSame(['a' => true, 'b' => true], $named[$p['source'] . '|' . $p['target']] ?? [], $file . ' ' . $p['source'] . ' → ' . $p['target']);
                if (str_contains($file, 'gspp')) {
                    self::assertContains($p['target'], $gspp, $file);
                }
            }
        }
    }

    #[Test]
    public function identical_requirements_are_equivalent_with_high_confidence(): void
    {
        $rrm = array_column(self::json('catalogues/bsi-risikomanagement/catalogue.json')['requirements'], 'uuid', 'id');
        $gspp = array_column(self::json('catalogues/bsi-grundschutz-plusplus/catalogue.json')['requirements'], 'uuid', 'id');
        $identical = 0;
        foreach (self::pairs('bsi-rrm_to_bsi-gspp_v1.yaml') as $p) {
            if ($rrm[$p['source']] === $gspp[$p['target']]) {
                ++$identical;
                self::assertSame('equivalent', $p['relationship']);
                self::assertSame('high', $p['confidence']);
            } else {
                self::assertNotSame('high', $p['confidence']);
            }
        }
        self::assertSame(4, $identical, 'RRM.4, RRM.5, RRM.10 and RBT.6 are part of Grundschutz++');
    }

    #[Test]
    public function reverse_files_hold_the_same_pairs(): void
    {
        foreach (['iso27001-2022' => 'iso27001-2022', 'bsi-gspp' => 'bsi-gspp'] as $slug => $_) {
            $forward = array_map(static fn (array $p): string => $p['source'] . '|' . $p['target'], self::pairs("bsi-rrm_to_{$slug}_v1.yaml"));
            $back = array_map(static fn (array $p): string => $p['target'] . '|' . $p['source'], self::pairs("{$slug}_to_bsi-rrm_v1.yaml"));
            sort($forward);
            sort($back);
            self::assertSame($forward, $back, $slug);
        }
    }
}
