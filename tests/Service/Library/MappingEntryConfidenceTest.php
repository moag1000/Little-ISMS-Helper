<?php

declare(strict_types=1);

namespace App\Tests\Service\Library;

use App\Service\MappingValidatorService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Every mapping entry of every shipped library states its own `confidence`.
 *
 * Without the key the importer silently fell back to the entity default ('medium'), so two
 * libraries (TISAX -> ISO 27001, TISAX -> NIS-2) carried a value nobody had chosen. The
 * `provenance.confidence` of the library header is a different thing (source class) and
 * does not count here.
 *
 * Unit-level: no DB, no kernel.
 */
final class MappingEntryConfidenceTest extends TestCase
{
    private const MAPPING_DIR = __DIR__ . '/../../../fixtures/library/mappings';

    #[Test]
    public function everyEntryStatesAnAllowedConfidence(): void
    {
        $problems = [];
        foreach (glob(self::MAPPING_DIR . '/*.yaml') ?: [] as $file) {
            $data = Yaml::parseFile($file);
            foreach ($data['mappings'] ?? [] as $i => $entry) {
                if (!\is_array($entry)) {
                    continue;
                }
                $conf = $entry['confidence'] ?? null;
                if (!\in_array($conf, MappingValidatorService::ALLOWED_CONFIDENCES, true)) {
                    $problems[] = basename($file) . " entry #{$i} (" . ($entry['source'] ?? '?') . '): confidence ' . var_export($conf, true);
                }
            }
        }

        self::assertSame([], $problems, implode("\n", \array_slice($problems, 0, 20)));
    }

    #[Test]
    public function tisaxCoverageOfNis2IsTheMostCautiousValue(): void
    {
        // ENX names the controls that "help fulfil" an article; that is a contribution, not an equivalence.
        $data = Yaml::parseFile(self::MAPPING_DIR . '/tisax_to_nis2_v1.0.yaml');
        foreach ($data['mappings'] as $entry) {
            self::assertSame('low', $entry['confidence'], 'source ' . $entry['source']);
        }
    }
}
