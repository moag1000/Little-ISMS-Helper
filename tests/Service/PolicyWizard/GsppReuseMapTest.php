<?php

declare(strict_types=1);

namespace App\Tests\Service\PolicyWizard;

use App\Service\Bsi\GsppReuseMap;
use App\Service\PolicyWizard\NormMap\PolicyNormMap;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Guards the generated Grundschutz++ reuse map (scripts/library/build_gspp_reuse_map.py) against
 * drift from the official BSI mapping, and the Grundschutz++ rows of the policy norm map against
 * requirement IDs the catalogue does not know.
 */
final class GsppReuseMapTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    private GsppReuseMap $map;

    protected function setUp(): void
    {
        $this->map = new GsppReuseMap(self::ROOT);
    }

    #[Test]
    public function policy_norm_map_names_only_catalogue_requirements(): void
    {
        $catalogue = json_decode(
            (string) file_get_contents(self::ROOT . '/fixtures/library/catalogues/bsi-grundschutz-plusplus/catalogue.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $known = array_flip(array_column($catalogue['requirements'], 'id'));
        $normMap = new PolicyNormMap(self::ROOT . '/config/policy_norm_map.yaml');

        $topics = $normMap->topicsFor('gspp');
        self::assertNotSame([], $topics);
        foreach ($topics as $topic) {
            foreach (array_keys($normMap->rowsFor($topic, ['gspp'])['gspp']) as $id) {
                self::assertArrayHasKey($id, $known, "{$topic}: {$id}");
            }
        }
    }

    /**
     * The practice → ISO control map must be exactly what the official BSI mapping yields,
     * because the compliance wizard scores GS++ kernel practices from those controls.
     */
    #[Test]
    public function practice_controls_match_the_official_bsi_mapping(): void
    {
        $catalogue = json_decode(
            (string) file_get_contents(self::ROOT . '/fixtures/library/catalogues/bsi-grundschutz-plusplus/catalogue.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $practiceOf = array_column($catalogue['requirements'], 'practice', 'id');
        $mapping = Yaml::parseFile(self::ROOT . '/fixtures/library/mappings/iso27001-2022_to_bsi-gspp_official_v1.yaml');

        $expected = [];
        foreach ($mapping['mappings'] as $entry) {
            foreach ($entry['targets'] ?? [$entry['target']] as $target) {
                $expected[$practiceOf[$target]][substr((string) $entry['source'], 2)] = true;
            }
        }

        foreach ($expected as $practice => $controls) {
            self::assertEqualsCanonicalizing(array_keys($controls), $this->map->isoControlsFor([$practice]), $practice);
        }
        self::assertSame([], $this->map->isoControlsFor(['NOPE']));
    }
}
