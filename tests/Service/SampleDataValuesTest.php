<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\BusinessProcess;
use App\Entity\Training;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\Yaml\Yaml;

/** The sample data import does not validate: values outside the form's scale showed up as "8/5" and raw keys. */
final class SampleDataValuesTest extends KernelTestCase
{
    /** @return iterable<string, array{string, class-string, list<string>}> */
    public static function samples(): iterable
    {
        yield 'BIA impact' => [
            'sample_business_processes.yaml',
            BusinessProcess::class,
            ['reputationalImpact', 'regulatoryImpact', 'operationalImpact'],
        ];
        yield 'training type' => ['sample_trainings.yaml', Training::class, ['trainingType']];
    }

    /**
     * @param class-string $class
     * @param list<string> $fields
     */
    #[Test]
    #[DataProvider('samples')]
    public function sampleValuesAreOnesTheFormKnows(string $file, string $class, array $fields): void
    {
        self::bootKernel();
        $validator = self::getContainer()->get(ValidatorInterface::class);
        $rows = array_merge(...array_values(Yaml::parseFile(dirname(__DIR__, 2) . '/fixtures/' . $file)));
        self::assertNotEmpty($rows);

        foreach ($rows as $row) {
            foreach ($fields as $field) {
                self::assertArrayHasKey($field, $row);
                $violations = $validator->validatePropertyValue($class, $field, $row[$field]);
                self::assertCount(0, $violations, sprintf('%s: %s = %s', $row['name'] ?? $row['title'], $field, $row[$field]));
            }
        }
    }
}
