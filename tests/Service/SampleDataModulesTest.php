<?php

declare(strict_types=1);

namespace App\Tests\Service;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/** A sample that requires a module key nobody defines can never be imported ("audit" instead of "audits"). */
final class SampleDataModulesTest extends TestCase
{
    #[Test]
    public function samplesRequireOnlyExistingModules(): void
    {
        $config = Yaml::parseFile(dirname(__DIR__, 2) . '/config/modules.yaml');
        $unknown = [];
        foreach ($config['sample_data'] as $sample) {
            foreach (array_diff($sample['required_modules'] ?? [], array_keys($config['modules'])) as $module) {
                $unknown[] = $sample['name'] . ': ' . $module;
            }
        }

        self::assertNotEmpty($config['sample_data']);
        self::assertSame([], $unknown);
    }
}
