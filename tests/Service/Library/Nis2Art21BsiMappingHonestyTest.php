<?php

declare(strict_types=1);

namespace App\Tests\Service\Library;

use App\Entity\ComplianceMapping;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * NIS2 Art. 21(2)(d),(e) against BSI (check against the primary text, ROADMAP section 4):
 *  - C5:2026 SSO-01 and DEV-01 cover only part of (d) and (e) (Art. 21(3), vulnerability handling and disclosure),
 *    so they are `subset`, not `equivalent`;
 *  - OIS-08 (general risk assessment) to (d) is not `high`: no supplier reference in the control;
 *  - the IT-Grundschutz <-> NIS2 pairs are the maintainers' own mapping; no official BSI source could be verified,
 *    so they must not be labelled `published_official_mapping` and carry the provenance that keeps unreviewed
 *    pairs out of the fulfilment figures.
 * Pure YAML, no kernel.
 */
final class Nis2Art21BsiMappingHonestyTest extends TestCase
{
    private const DIR = __DIR__ . '/../../../fixtures/library/mappings/';

    /** @return array<string, mixed> */
    private function load(string $file): array
    {
        return Yaml::parseFile(self::DIR . $file);
    }

    /** @return array<string, mixed>|null */
    private function pair(string $file, string $source, string $target): ?array
    {
        foreach ($this->load($file)['mappings'] as $m) {
            if ($m['source'] === $source && ($m['target'] ?? null) === $target) {
                return $m;
            }
        }

        return null;
    }

    #[Test]
    #[DataProvider('partialCoverPairs')]
    public function c5ControlsThatCoverOnlyPartOfTheLetterAreSubset(string $source, string $target): void
    {
        $pair = $this->pair('bsi-c5-2026_to_nis2-art21_v1.0.yaml', $source, $target);
        self::assertNotNull($pair, "{$source} -> {$target} missing");
        self::assertSame('subset', $pair['relationship']);
        self::assertStringContainsString('Teilmenge', $pair['rationale']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function partialCoverPairs(): iterable
    {
        yield 'SSO-01 -> (d)' => ['SSO-01', '21.2.d'];
        yield 'DEV-01 -> (e)' => ['DEV-01', '21.2.e'];
    }

    #[Test]
    public function generalRiskAssessmentToSupplyChainIsNotHighConfidence(): void
    {
        $pairs = array_filter(
            $this->load('bsi-c5-2026_to_nis2-art21_v1.0.yaml')['mappings'],
            static fn (array $m): bool => $m['source'] === 'OIS-08' && ($m['target'] ?? null) === '21.2.d',
        );
        self::assertNotEmpty($pairs);
        foreach ($pairs as $pair) {
            self::assertSame('medium', $pair['confidence']);
            self::assertStringContainsString('primary text', $pair['rationale']);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function grundschutzLibraries(): iterable
    {
        yield 'NIS2 -> Grundschutz' => ['nis2-art21_to_bsi-it-grundschutz_v1.0.yaml'];
        yield 'Grundschutz -> NIS2' => ['bsi-it-grundschutz_to_nis2-art21_v1.0.yaml'];
    }

    #[Test]
    #[DataProvider('grundschutzLibraries')]
    public function grundschutzNis2PairsAreNotLabelledOfficial(string $file): void
    {
        $lib = $this->load($file)['library'];
        self::assertNotSame('published_official_mapping', $lib['methodology']['type']);
        self::assertSame(ComplianceMapping::PROVENANCE_DERIVED_EXPERT_REVIEW, $lib['provenance']['provenanceSource']);
        self::assertArrayNotHasKey('primary_source_url', $lib['provenance'], 'no URL for a source that could not be verified');
        self::assertStringNotContainsStringIgnoringCase('Implementierungsleitfaden', $lib['provenance']['primary_source']);
    }

    #[Test]
    #[DataProvider('grundschutzLibraries')]
    public function unreviewedGrundschutzNis2PairsDoNotCountInFulfilment(string $file): void
    {
        foreach ($this->load($file)['mappings'] as $m) {
            self::assertNotSame('approved', $m['review_status'] ?? null, 'approval needs a central review with citation, not a label');
        }
        $mapping = (new ComplianceMapping())->setProvenanceSource(ComplianceMapping::PROVENANCE_DERIVED_EXPERT_REVIEW);
        self::assertTrue($mapping->isHeuristic());
    }

    #[Test]
    #[DataProvider('partialCoverReverse')]
    public function reverseDirectionIsNotEquivalentEither(string $source, string $target): void
    {
        $pair = $this->pair('nis2-art21_to_bsi-c5-2026_v1.0.yaml', $source, $target);
        self::assertNotNull($pair);
        self::assertSame('subset', $pair['relationship']);
        self::assertSame('medium', $pair['confidence']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function partialCoverReverse(): iterable
    {
        yield '(d) -> SSO-01' => ['21.2.d', 'SSO-01'];
        yield '(e) -> DEV-01' => ['21.2.e', 'DEV-01'];
    }

    /** @return iterable<string, array{string}> */
    public static function cleanedLibraries(): iterable
    {
        foreach (['nis2-art21_to_bsi-it-grundschutz_v1.0', 'bsi-it-grundschutz_to_nis2-art21_v1.0', 'bsi-it-grundschutz_to_iso27001-2022_v1.0',
            'iso27001-2022_to_bsi-it-grundschutz_v1.0', 'bsi-it-grundschutz_to_bsi-c5-2020_v1.0', 'bsi-c5-2020_to_bsi-it-grundschutz_v1.0',
            'iso27001-2022_to_bsi-grundschutz-2024_v2.0', 'bsi-grundschutz-2024_to_tisax_v1.0', 'bsi-c5-2026_to_nis2-art21_v1.0',
            'nis2-art21_to_bsi-c5-2026_v1.0'] as $f) {
            yield $f => [$f . '.yaml'];
        }
    }

    #[Test]
    #[DataProvider('cleanedLibraries')]
    public function stateHistoryClaimsNoReviewNobodyRecorded(string $file): void
    {
        foreach ($this->load($file)['library']['lifecycle']['state_history'] ?? [] as $step) {
            self::assertNotContains($step['state'], ['review', 'approved'], 'no recorded review behind this library');
            self::assertSame('maintainer', $step['actor']);
        }
    }
}
