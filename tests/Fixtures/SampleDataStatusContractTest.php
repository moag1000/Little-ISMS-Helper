<?php

declare(strict_types=1);

namespace App\Tests\Fixtures;

use App\Lifecycle\EntityTypeRegistry;
use App\Service\DataImportService;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Every `status` in fixtures/sample_*.yaml must be a place of the record's lifecycle workflow. A value that is
 * not (e.g. `remediated`, `in_review`) shows as a raw "LIFECYCLE.X" label and never counts as done.
 */
final class SampleDataStatusContractTest extends KernelTestCase
{
    #[Test]
    public function everySampleStatusIsAPlaceOfTheLifecycleWorkflow(): void
    {
        self::bootKernel();
        $importer = self::getContainer()->get(DataImportService::class);
        $resolve = new \ReflectionMethod($importer, 'resolveEntityClass');

        $places = [];
        foreach (glob(dirname(__DIR__, 2) . '/config/workflows/*.yaml') ?: [] as $file) {
            foreach ((Yaml::parseFile($file)['framework']['workflows'] ?? []) as $name => $definition) {
                foreach ($definition['places'] ?? [] as $place) {
                    $places[$name][] = is_array($place) ? (string) $place['name'] : (string) $place;
                }
            }
        }

        $checked = 0;
        $wrong = [];
        foreach (glob(dirname(__DIR__, 2) . '/fixtures/sample_*.yaml') ?: [] as $file) {
            foreach (Yaml::parseFile($file) as $type => $rows) {
                $class = $resolve->invoke($importer, $type);
                $workflow = is_string($class) ? EntityTypeRegistry::workflowOfClass($class) : null;
                if ($workflow === null || !isset($places[$workflow])) {
                    continue;
                }
                foreach ($rows as $row) {
                    if (!is_array($row) || !isset($row['status'])) {
                        continue;
                    }
                    ++$checked;
                    if (!in_array((string) $row['status'], $places[$workflow], true)) {
                        $wrong[] = sprintf('%s: %s "%s" is no place of %s', basename($file), $type, $row['status'], $workflow);
                    }
                }
            }
        }

        self::assertGreaterThan(0, $checked, 'The contract found no sample status to check.');
        self::assertSame([], $wrong);
    }
}
