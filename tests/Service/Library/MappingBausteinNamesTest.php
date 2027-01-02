<?php

declare(strict_types=1);

namespace App\Tests\Service\Library;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * A Baustein named in the rationale of a mapping ("Baustein OPS.2.3 'Nutzung von Outsourcing'") must exist in
 * the shipped IT-Grundschutz catalogue under exactly that title. Found by the NIS-2 Art. 21(2)(d),(e) review:
 * the supply-chain pair for OPS.2.3 spoke of "OPS.2.1 'Outsourcing für Kunden'", a Baustein the 2023 edition no
 * longer has.
 *
 * Scope: the pairs of NIS-2 Art. 21(2)(d),(e). Unit-level: no DB, no kernel.
 */
final class MappingBausteinNamesTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    private const FILES = [
        'nis2-art21_to_bsi-it-grundschutz_v1.0.yaml',
        'bsi-it-grundschutz_to_nis2-art21_v1.0.yaml',
    ];

    #[Test]
    public function everyBausteinNamedInARationaleExistsUnderThatTitle(): void
    {
        $titles = [];
        foreach (glob(self::ROOT . '/fixtures/library/catalogues/bsi-it-grundschutz-2023/*.yml') ?: [] as $file) {
            foreach (Yaml::parseFile($file)['bausteine'] ?? [] as $baustein) {
                $titles[$baustein['id']] = $baustein['title'];
            }
        }
        self::assertArrayHasKey('OPS.2.3', $titles);

        $problems = [];
        foreach (self::FILES as $name) {
            $data = Yaml::parseFile(self::ROOT . '/fixtures/library/mappings/' . $name);
            foreach ($data['mappings'] as $entry) {
                // Art. 21(2)(d),(e) only: the other letters carry the same spelling drift and are not reviewed yet.
                if (!\in_array('21.2.d', [$entry['source'], $entry['target'] ?? null], true) && !\in_array('21.2.e', [$entry['source'], $entry['target'] ?? null], true)) {
                    continue;
                }
                $text = (string) ($entry['rationale'] ?? '');
                if (preg_match_all("/\\b([A-Z]{2,4}(?:\\.\\d+)+) '([^']+)'/u", $text, $hits, PREG_SET_ORDER) === 0) {
                    continue;
                }
                foreach ($hits as [, $id, $title]) {
                    if (($titles[$id] ?? null) !== $title) {
                        $problems[] = "{$name}: {$id} '{$title}' (catalogue: " . ($titles[$id] ?? 'no such Baustein') . ')';
                    }
                }
            }
        }

        self::assertSame([], array_values(array_unique($problems)), implode("\n", array_unique($problems)));
    }
}
