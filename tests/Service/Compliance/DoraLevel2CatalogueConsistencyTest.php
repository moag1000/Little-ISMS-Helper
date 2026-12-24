<?php

declare(strict_types=1);

namespace App\Tests\Service\Compliance;

use App\Service\Compliance\DoraLevel2Rekey;
use App\Service\Compliance\DoraRtsItsCatalogueLoader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Keeps the DORA Level-2 catalogue, its re-key table and the mapping files together:
 * every act number the code or a mapping cites is in the binding table
 * (config/dora_level2_acts.yaml, mirrored in the isms-specialist DORA_REFERENCE.md), every mapped
 * source id is a catalogue row, and no retired id is silently reused.
 */
final class DoraLevel2CatalogueConsistencyTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    private const MAPPING_FILES = [
        'fixtures/library/mappings/dora-rts-its_to_iso27001-2022_v1.0.yaml',
        'fixtures/library/mappings/dora_to_nis2_lex-specialis_v2.0.yaml',
    ];

    /** @return list<string> */
    private function bindingActs(): array
    {
        $table = Yaml::parseFile(self::ROOT . '/config/dora_level2_acts.yaml');

        return array_map('strval', array_keys($table['acts']));
    }

    /** @return array<string, true> */
    private function catalogueIds(): array
    {
        $ids = [];
        foreach (DoraRtsItsCatalogueLoader::blocks() as $block) {
            foreach (array_keys($block['items']) as $id) {
                $ids[(string) $id] = true;
            }
        }

        return $ids;
    }

    #[Test]
    public function every_cited_act_number_is_in_the_binding_table(): void
    {
        $known = $this->bindingActs();
        $sources = [
            'src/Service/Compliance/DoraRtsItsCatalogueLoader.php',
            'src/Service/Compliance/DoraLevel2Rekey.php',
            'migrations/Version20261204010000_DoraLevel2ArticleNumbers.php',
            'migrations/Version20261204020000_DoraLevel2ArticleNumbersWave2.php',
            'src/Service/Compliance/DoraLevel2Renumbering.php',
            ...self::MAPPING_FILES,
            'fixtures/library/mappings/bafin-bait_to_dora_v1.0.yaml',
            'fixtures/library/mappings/dora_to_bafin-bait_v1.0.yaml',
        ];
        $unknown = [];
        foreach ($sources as $file) {
            $text = (string) file_get_contents(self::ROOT . '/' . $file);
            // "(EU) 2025/301", "CDR 2024/1772", "CIR 2025/302" — a number after an act word
            preg_match_all('~\b(?:CDR|CIR|Regulation|Verordnung)\s*(?:\((?:EU|Euratom)\)\s*)?(20\d\d/\d{1,4})\b~', $text, $m);
            foreach (array_unique($m[1]) as $number) {
                if (in_array($number, ['2022/2554', '2022/2555', '2024/2847'], true)) {
                    continue; // DORA itself, NIS 2, CRA: not Level-2 acts
                }
                if (!in_array($number, $known, true)) {
                    $unknown[] = $file . ' cites ' . $number;
                }
            }
        }
        self::assertSame([], $unknown, 'Act number not in config/dora_level2_acts.yaml (read the EUR-Lex page first)');
    }

    #[Test]
    public function the_binding_table_matches_the_skill_reference(): void
    {
        $reference = (string) file_get_contents(self::ROOT . '/.claude/skills/isms-specialist/DORA_REFERENCE.md');
        foreach ($this->bindingActs() as $number) {
            self::assertStringContainsString($number, $reference, "Act {$number} missing in DORA_REFERENCE.md");
        }
    }

    #[Test]
    public function every_act_has_its_primary_text_in_the_source_folder(): void
    {
        $folder = self::ROOT . '/docs/compliance/rechtstexte';
        $readme = (string) file_get_contents($folder . '/README.md');
        $problems = [];
        foreach (Yaml::parseFile(self::ROOT . '/config/dora_level2_acts.yaml')['acts'] as $number => $act) {
            $file = (string) ($act['file'] ?? '');
            if ($file === '') {
                $problems[] = "{$number}: no `file`";
                continue;
            }
            if (!is_file($folder . '/' . $file)) {
                $problems[] = "{$number}: {$file} is not in docs/compliance/rechtstexte/";
            }
            if (!str_contains($readme, '`' . $file . '`')) {
                $problems[] = "{$number}: {$file} is not listed in docs/compliance/rechtstexte/README.md";
            }
        }
        self::assertSame([], $problems, 'A Level-2 act needs its primary text in the source folder (README lists it with CELEX and SHA-256)');
    }

    #[Test]
    public function every_mapped_source_is_a_catalogue_row(): void
    {
        $ids = $this->catalogueIds();
        $missing = [];
        foreach (self::MAPPING_FILES as $file) {
            $data = Yaml::parseFile(self::ROOT . '/' . $file);
            foreach ($data['mappings'] as $row) {
                $source = (string) ($row['source'] ?? '');
                if (preg_match('~^(RTS|ITS|CDR)-~', $source) === 1 && !isset($ids[$source])) {
                    $missing[] = $file . ': ' . $source;
                }
            }
        }
        self::assertSame([], $missing, 'Mapping source that is no catalogue row (renumbered or invented article?)');
    }

    #[Test]
    public function rekey_targets_exist_and_are_unique(): void
    {
        $ids = $this->catalogueIds();
        $problems = [];
        foreach ([1 => DoraLevel2Rekey::MAP, 2 => DoraLevel2Rekey::MAP_WAVE2] as $wave => $map) {
            foreach ($map as $old => $new) {
                if ($new !== null && !isset($ids[$new])) {
                    $problems[] = "wave {$wave}: {$old} -> {$new}: target is no catalogue row";
                }
            }
            $targets = array_filter($map, static fn ($n) => $n !== null);
            self::assertSame(count($targets), count(array_unique($targets)), "Wave {$wave}: two old ids move to the same article");
        }
        // A migration applies exactly its own wave: the two tables never share an old id.
        self::assertSame([], array_keys(array_intersect_key(DoraLevel2Rekey::MAP, DoraLevel2Rekey::MAP_WAVE2)));
        self::assertSame([], $problems);
    }

    #[Test]
    public function checked_blocks_name_their_act_and_unchecked_blocks_say_so(): void
    {
        $checked = [];
        foreach (Yaml::parseFile(self::ROOT . '/config/dora_level2_acts.yaml')['acts'] as $number => $act) {
            $checked[(string) $number] = (bool) $act['articles_checked'];
        }
        $problems = [];
        foreach (DoraRtsItsCatalogueLoader::blocks() as $name => $block) {
            if (preg_match_all('~(20\d\d/\d{1,4})~', $name, $m) < 1) {
                continue;
            }
            foreach ($m[1] as $number) {
                $verified = $checked[$number] ?? false;
                $flagged = (bool) ($block['unverified'] ?? false);
                if ($verified === $flagged) {
                    $problems[] = "{$name}: articles_checked={$verified} but unverified={$flagged}";
                }
            }
        }
        self::assertSame([], $problems);
    }

    #[Test]
    public function every_block_belongs_to_the_wave_of_its_migration(): void
    {
        $problems = [];
        $waveOfPrefix = [];
        foreach ([1 => DoraLevel2Rekey::MAP, 2 => DoraLevel2Rekey::MAP_WAVE2] as $wave => $map) {
            foreach (array_keys($map) as $old) {
                $waveOfPrefix[(string) preg_replace('~(Art\.|RT\.).*$~', '', $old)] = $wave;
            }
        }
        foreach (DoraRtsItsCatalogueLoader::blocks() as $name => $block) {
            $wave = $block['wave'] ?? 1;
            foreach (array_keys($block['items']) as $id) {
                $prefix = (string) preg_replace('~(Art\.|RT\.|B_).*$~', '', (string) $id);
                if (isset($waveOfPrefix[$prefix]) && $waveOfPrefix[$prefix] !== $wave) {
                    $problems[] = "{$name}: {$id} sits in wave {$wave}, the re-key table of {$prefix} is wave {$waveOfPrefix[$prefix]}";
                }
            }
        }
        self::assertSame([], $problems);
    }
}
