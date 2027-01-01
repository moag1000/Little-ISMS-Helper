<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Constraints\Choice;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Invalid states are unrepresentable: every entity with a text `status` column names its allowed
 * values in a `Choice` constraint (or stores an enum), so no path that validates — form, REST,
 * MCP, import — can write a value the application does not know.
 *
 * Auto-discovers the entities from the Doctrine metadata, so a new entity with a free-text
 * status is red the day it is added.
 */
final class StatusValuesContractTest extends KernelTestCase
{
    /** @return iterable<string, array{class-string}> */
    public static function entitiesWithTextStatus(): iterable
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        foreach ($em->getMetadataFactory()->getAllMetadata() as $meta) {
            \assert($meta instanceof ClassMetadata);
            $mapping = $meta->fieldMappings['status'] ?? null;
            if (null === $mapping) {
                continue;
            }
            if (null !== ($mapping->enumType ?? null)) {
                continue;
            }
            yield $meta->getName() => [$meta->getName()];
        }
        self::ensureKernelShutdown();
    }

    /** @param class-string $class */
    #[DataProvider('entitiesWithTextStatus')]
    public function testStatusNamesItsAllowedValues(string $class): void
    {
        self::bootKernel();
        $validator = self::getContainer()->get(ValidatorInterface::class);
        $constraints = $validator->getMetadataFor($class)->getPropertyMetadata('status');

        $choice = null;
        foreach ($constraints as $property) {
            foreach ($property->getConstraints() as $constraint) {
                if ($constraint instanceof Choice) {
                    $choice = $constraint;
                }
            }
        }

        self::assertNotNull($choice, $class . '::$status has no Assert\\Choice: list its values (derive them from the enum).');

        $object = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        $property = new \ReflectionProperty($class, 'status');
        if ($property->hasDefaultValue()) {
            $default = $property->getDefaultValue();
            $values = $choice->callback ? \call_user_func($choice->callback) : $choice->choices;
            self::assertContains($default, $values, $class . ': the default status is not an allowed value.');
        }
        unset($object);
    }
}
