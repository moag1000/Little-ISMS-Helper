<?php

declare(strict_types=1);

namespace App\Tests\Fixtures;

use App\Validator\FixedValues;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * A sample incident with a category the form does not offer shows the raw translation key in the list
 * and matches no choice when edited: every category of the sample data is one the entity allows.
 */
final class SampleIncidentCategoriesTest extends TestCase
{
    #[Test]
    public function everySampleIncidentUsesAnAllowedCategory(): void
    {
        $data = Yaml::parseFile(__DIR__ . '/../../fixtures/sample_incidents.yaml');
        self::assertNotEmpty($data['incidents']);
        foreach ($data['incidents'] as $incident) {
            self::assertContains($incident['category'], FixedValues::INCIDENT_CATEGORY, $incident['incidentNumber'] . ' uses a category the form does not offer');
        }
    }
}
