<?php

declare(strict_types=1);

namespace App\Tests\Service\Library;

use App\Command\LoadAic4FullCatalogueCommand;
use App\Service\Catalog\FrameworkCode;
use App\Service\Catalog\RequirementIdPrefixes;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * BSI AIC4 (January 2021): the catalogue file, the loader code and the C5:2020 mapping
 * must agree. The mapping holds only the C5 references the AIC4 text itself names
 * (`c5_refs`), so a criterion without such a reference has no mapping row.
 */
final class Aic4CatalogueTest extends TestCase
{
    private const CATALOGUE = __DIR__ . '/../../../fixtures/library/catalogues/bsi-aic4-2021-en/catalogue.json';

    private const C5_INVENTORY = __DIR__ . '/../../../fixtures/library/catalogues/bsi-c5-2020-de/inventory.json';

    private const MAPPING = __DIR__ . '/../../../fixtures/library/mappings/bsi-c5-2020_to_bsi-aic4_v1.0.yaml';

    /** @return array<string, mixed> */
    private function catalogue(): array
    {
        return json_decode((string) file_get_contents(self::CATALOGUE), true, 512, JSON_THROW_ON_ERROR);
    }

    #[Test]
    public function catalogue_has_the_41_criteria_of_the_eight_areas(): void
    {
        $catalogue = $this->catalogue();
        $ids = array_column($catalogue['criteria'], 'id');

        self::assertCount(41, $ids);
        self::assertSame($ids, array_values(array_unique($ids)), 'criterion ids are unique');
        self::assertSame(['PC', 'SR', 'PF', 'RE', 'DQ', 'DM', 'EX', 'BI'], array_keys($catalogue['areas']));
        foreach ($catalogue['criteria'] as $criterion) {
            self::assertMatchesRegularExpression('/^[A-Z]{2}-\d{2}$/', $criterion['id']);
            self::assertSame(substr($criterion['id'], 0, 2), $criterion['area'], $criterion['id']);
            self::assertNotSame('', trim($criterion['title']), $criterion['id']);
            self::assertNotSame('', trim($criterion['summary']), $criterion['id'] . ' needs a summary');
        }
        self::assertNotEmpty($catalogue['edition'], 'the catalogue names its edition');
        self::assertNotEmpty($catalogue['source_url'], 'the catalogue names its source');
    }

    #[Test]
    public function framework_code_is_known_everywhere_the_loader_registry_looks(): void
    {
        self::assertSame('BSI-AIC4', (new \ReflectionClass(LoadAic4FullCatalogueCommand::class))->newInstanceWithoutConstructor()->getFrameworkCode());
        self::assertTrue(FrameworkCode::isCanonical('BSI-AIC4'));
        self::assertContains('AIC4', RequirementIdPrefixes::forFramework('BSI-AIC4'));
    }

    #[Test]
    public function mapping_is_exactly_the_c5_references_the_catalogue_names(): void
    {
        $inventory = json_decode((string) file_get_contents(self::C5_INVENTORY), true, 512, JSON_THROW_ON_ERROR);
        $expected = [];
        foreach ($this->catalogue()['criteria'] as $criterion) {
            foreach ($criterion['c5_refs'] as $ref) {
                self::assertArrayHasKey($ref, $inventory, "{$criterion['id']} names C5 criterion {$ref}, which is not in C5:2020");
                $expected[$ref . '>' . $criterion['id']] = true;
            }
        }

        $mapping = Yaml::parseFile(self::MAPPING);
        self::assertSame('BSI-C5', $mapping['library']['source_framework']);
        self::assertSame('BSI-AIC4', $mapping['library']['target_framework']);
        $actual = [];
        foreach ($mapping['mappings'] as $row) {
            $actual[$row['source'] . '>' . $row['target']] = true;
            self::assertSame('related', $row['relationship'], 'a C5 criterion is part of the AIC4 criterion, never its replacement');
        }

        self::assertSame(array_keys($expected), array_keys($actual));
    }
}
