<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\ComplianceMapping;
use App\Entity\ComplianceRequirement;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** A mapping from a requirement to itself says nothing; it was saved by an empty form submit. */
final class ComplianceMappingSelfReferenceTest extends KernelTestCase
{
    #[Test]
    public function aRequirementCannotBeMappedToItself(): void
    {
        $validator = self::getContainer()->get(ValidatorInterface::class);
        $requirement = new ComplianceRequirement();

        $mapping = new ComplianceMapping();
        $mapping->setSourceRequirement($requirement)->setTargetRequirement($requirement)->setMappingType('weak');
        $messages = array_map(static fn ($v): string => (string) $v->getMessage(), iterator_to_array($validator->validate($mapping)));
        self::assertNotEmpty(array_filter($messages, static fn (string $m): bool => str_contains($m, 'different') || str_contains($m, 'verschieden')), implode('|', $messages));

        $other = (new ComplianceMapping())->setSourceRequirement($requirement)->setTargetRequirement(new ComplianceRequirement())->setMappingType('weak');
        $messages = array_map(static fn ($v): string => (string) $v->getMessage(), iterator_to_array($validator->validate($other)));
        self::assertSame([], array_filter($messages, static fn (string $m): bool => str_contains($m, 'different') || str_contains($m, 'verschieden')));
    }
}
