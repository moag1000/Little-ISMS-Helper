<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Service\Import\Schema\ImportFieldSpec;
use App\Service\Import\Schema\ImportSchemaRegistry;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * A text column with a fixed set of values (a legal basis, a category, a level) is only checked against that
 * set where somebody put a ChoiceType in the form — the REST API, the assistant (MCP), the import and the restore
 * write the same property without the form, and an unknown value reaches the database (production: an invalid
 * `legalBasisSpecialCategories` ended in "Data too long" and a 500 instead of a validation message).
 *
 * The rule lives on the entity (`#[Assert\Choice]` on the property), so every writer is checked alike. This test
 * finds the fields itself: every non-enum text property that an HTML form offers as a fixed list (ChoiceType with
 * static choices) or that the import schema declares as an enum must carry a constraint that refuses an unknown value and
 * accepts every offered one (usually `#[Assert\Choice]`). A new form or import field is covered without anyone adding it to a list.
 */
final class FixedValueFieldsValidatedTest extends KernelTestCase
{
    private const string UNKNOWN_VALUE = 'zz_no_such_value';

    #[Test]
    public function everyFormChoiceOnATextPropertyIsAnEntityConstraint(): void
    {
        [$fields, $unbuildable] = $this->formChoiceFields();

        self::assertGreaterThan(30, \count($fields), 'form discovery found too few choice fields — the discovery is broken');
        $missing = $this->missingConstraints($fields);

        self::assertSame([], $missing, "Fixed-value fields without #[Assert\\Choice] on the entity (add the constraint with the allowed values):\n" . implode("\n", $missing));
        // A form that cannot be built here hides its fields from this test: keep the list short and named.
        self::assertLessThanOrEqual(25, \count($unbuildable), 'forms not introspectable: ' . implode(', ', $unbuildable));
    }

    #[Test]
    public function everyImportEnumOnATextPropertyIsAnEntityConstraint(): void
    {
        $registry = self::getContainer()->get(ImportSchemaRegistry::class);
        $fields = [];
        foreach ($registry->supportedEntityTypes() as $type) {
            $schema = $registry->getSchemaFor($type);
            foreach ($schema?->fields() ?? [] as $spec) {
                if ($spec->type !== ImportFieldSpec::TYPE_ENUM || $spec->enumClass !== null || $spec->enumValues === []) {
                    continue;
                }
                $property = lcfirst(preg_replace('/^set/', '', $spec->setter) ?? $spec->setter);
                $fields[$schema->entityClass . '::$' . $property] = [$schema->entityClass, $property, $spec->enumValues];
            }
        }

        self::assertGreaterThan(10, \count($fields), 'import discovery found too few enum fields');
        $missing = $this->missingConstraints($fields);

        self::assertSame([], $missing, "Import enum fields without #[Assert\\Choice] on the entity:\n" . implode("\n", $missing));
    }

    /**
     * @param array<string, array{0: class-string, 1: string, 2: list<string>}> $fields
     *
     * @return list<string>
     */
    private function missingConstraints(array $fields): array
    {
        $validator = self::getContainer()->get(ValidatorInterface::class);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $missing = [];
        foreach ($fields as $key => [$class, $property, $values]) {
            if ($em->getMetadataFactory()->isTransient($class)) {
                continue;
            }
            $meta = $em->getClassMetadata($class);
            if (!$meta->hasField($property) || $meta->getFieldMapping($property)->enumType !== null) {
                continue; // typed enum: the type already refuses unknown values
            }
            // Behaviour, not constraint class: a value nobody offers is refused, every offered value passes.
            if ($validator->validatePropertyValue($class, $property, self::UNKNOWN_VALUE)->count() === 0) {
                $missing[] = $key . ' — accepts an unknown value (add #[Assert\\Choice] with the allowed values)';
                continue;
            }
            foreach (array_unique($values) as $value) {
                if ($validator->validatePropertyValue($class, $property, $value)->count() > 0) {
                    $missing[] = $key . ' — refuses the offered value "' . $value . '"';
                }
            }
        }

        return $missing;
    }

    /**
     * @return array{0: array<string, array{0: class-string, 1: string, 2: list<string>}>, 1: list<string>}
     */
    private function formChoiceFields(): array
    {
        $factory = self::getContainer()->get(FormFactoryInterface::class);
        $fields = [];
        $unbuildable = [];
        $finder = (new Finder())->files()->in(\dirname(__DIR__, 2) . '/src/Form')->name('*Type.php');
        foreach ($finder as $file) {
            $class = 'App\\Form\\' . str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
            if (!is_a($class, \Symfony\Component\Form\FormTypeInterface::class, true) || (new \ReflectionClass($class))->isAbstract()) {
                continue;
            }
            try {
                $builder = $factory->createBuilder($class, null, ['data' => null]);
                $dataClass = $builder->getOption('data_class');
                if (!\is_string($dataClass)) {
                    continue;
                }
                foreach ($builder->all() as $name => $child) {
                    $config = $child->getFormConfig();
                    if ($config->getType()->getInnerType()::class !== ChoiceType::class
                        || $config->getOption('multiple')
                        || $config->getOption('mapped') === false
                        || !\is_array($config->getOption('choices'))
                    ) {
                        continue;
                    }
                    $values = [];
                    array_walk_recursive($config->getOption('choices'), static function ($value) use (&$values): void {
                        if (\is_string($value) && $value !== '') {
                            $values[] = $value;
                        }
                    });
                    $property = $config->getPropertyPath()?->__toString() ?? (string) $name;
                    if ($values !== []) {
                        $fields[$dataClass . '::$' . $property] = [$dataClass, $property, $values];
                    }
                }
            } catch (\Throwable) {
                $unbuildable[] = $class;
            }
        }

        return [$fields, $unbuildable];
    }
}
