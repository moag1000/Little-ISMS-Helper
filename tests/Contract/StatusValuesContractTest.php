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
 * Auto-discovers the fields from the Doctrine metadata (a text column named like a status, state, phase,
 * severity, priority, level or outcome), so a new entity with a free-text status is red the day it is added.
 */
final class StatusValuesContractTest extends KernelTestCase
{
    private const string STATE_LIKE = '/^(status|lifecycleState|\w*(Status|Phase|Severity|Priority|Level|Outcome|Result))$/';

    /** Entity::field => why the value set is not fixed (reviewed; the list only shrinks) */
    private const OPEN_VOCABULARY = [
        'App\\Entity\\BusinessContinuityPlan::bsiPhase' => 'German phase names in the doc, no code uses them: vocabulary to be confirmed with the BCM module owner',
        'App\\Entity\\ComplianceMapping::reviewStatus' => 'the doc lists four values, code sets a fifth (needs_review): vocabulary to be settled first',
        'App\\Entity\\ComplianceMapping::lifecycleState' => 'the doc path (draft, review, approved, published, deprecated) is not what the code writes: vocabulary to be settled first',
        'App\\Entity\\ImportRowEvent::beforeState' => 'a log of what an imported row held, free by design',
        'App\\Entity\\ImportRowEvent::afterState' => 'a log of what an imported row held, free by design',
        'App\\Entity\\PhysicalAccessLog::alertLevel' => 'no vocabulary written anywhere yet',
        'App\\Entity\\PrototypeProtectionAssessment::overallResult' => 'computed, may be overridden by hand, vocabulary not fixed',
        'App\\Entity\\Supplier::bcmAssessmentResult' => 'no vocabulary written anywhere yet',
    ];

    /** @return iterable<string, array{class-string}> */
    public static function entitiesWithTextStatus(): iterable
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        foreach ($em->getMetadataFactory()->getAllMetadata() as $meta) {
            \assert($meta instanceof ClassMetadata);
            foreach ($meta->fieldMappings as $field => $mapping) {
                if (!preg_match(self::STATE_LIKE, (string) $field) || null !== ($mapping->enumType ?? null) || 'string' !== $mapping->type) {
                    continue;
                }
                $key = $meta->getName() . '::' . $field;
                if (isset(self::OPEN_VOCABULARY[$key])) {
                    continue;
                }
                yield $key => [$meta->getName(), (string) $field];
            }
        }
        self::ensureKernelShutdown();
    }

    /** @param class-string $class */
    #[DataProvider('entitiesWithTextStatus')]
    public function testStatusNamesItsAllowedValues(string $class, string $field): void
    {
        self::bootKernel();
        $validator = self::getContainer()->get(ValidatorInterface::class);
        $constraints = $validator->getMetadataFor($class)->getPropertyMetadata($field);

        $choice = null;
        foreach ($constraints as $property) {
            foreach ($property->getConstraints() as $constraint) {
                if ($constraint instanceof Choice) {
                    $choice = $constraint;
                }
            }
        }

        self::assertNotNull($choice, $class . '::$' . $field . ' has no Assert\\Choice: list its values (derive them from the enum).');

        $object = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        $property = new \ReflectionProperty($class, $field);
        if ($property->hasDefaultValue() && null !== $property->getDefaultValue()) {
            $default = $property->getDefaultValue();
            $values = $choice->callback ? \call_user_func($choice->callback) : $choice->choices;
            self::assertContains($default, $values, $class . '::$' . $field . ': the default is not an allowed value.');
        }
        unset($object);
    }
}
