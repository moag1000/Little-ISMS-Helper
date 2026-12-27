<?php

declare(strict_types=1);

namespace App\Form\Extension;

use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Mapping\ClassMetadataInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * A field that the record's own rules refuse to save without gets the star, whatever the form says (#1701). Forms
 * set `required: false` to keep the browser from blocking a wizard step; the star must not depend on that. The rule
 * is read from the entity (NotBlank, NotNull, Count of at least one) and from the form's own `constraints` — one
 * source, not a list per form. Only the label shows it (`save_required`): the widget keeps its own `required`.
 * Conditional rules (`when`, own groups) are not unconditional and get no star. Callback rules (either-or) count
 * when they fire on a new, empty record.
 */
final class SaveRequiredFormExtension extends AbstractTypeExtension
{
    /** @var array<string, list<string>> */
    private array $refusedWhenEmpty = [];

    public function __construct(private readonly ValidatorInterface $metadata)
    {
    }

    public static function getExtendedTypes(): iterable
    {
        return [FormType::class];
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        if (($view->vars['required'] ?? false) === true || $form->getParent() === null || $form->isRoot()) {
            return;
        }
        $constraints = $options['constraints'] ?? [];
        $class = $form->getParent()->getConfig()->getDataClass();
        // The form's own path (`getPropertyPath()`), not the config's: the config holds one only when the form sets
        // `property_path` itself, which almost none does. A field the record never receives (`mapped: false`, the
        // workflow sets it) or the person cannot change (`disabled`) is not something they must fill in.
        $property = $form->getConfig()->getMapped() && !$form->isDisabled() ? $form->getPropertyPath() : null;
        if (is_string($class) && class_exists($class) && $property !== null && $this->metadata->hasMetadataFor($class)) {
            $classMetadata = $this->metadata->getMetadataFor($class);
            $name = (string) $property;
            if ($classMetadata instanceof ClassMetadataInterface && $classMetadata->hasPropertyMetadata($name)) {
                foreach ($classMetadata->getPropertyMetadata($name) as $propertyMetadata) {
                    $constraints = [...$constraints, ...$propertyMetadata->getConstraints()];
                }
            }
        }
        foreach ($constraints as $constraint) {
            if ($constraint instanceof Constraint && self::refusesEmpty($constraint)) {
                $view->vars['save_required'] = true;

                return;
            }
        }
        // Rules written as a callback (either-or, "at least one of") name their field only when they fire.
        if (is_string($class) && class_exists($class) && $property !== null && in_array((string) $property, $this->refusedWhenEmptyFor($class, $form->getRoot()), true)) {
            $view->vars['save_required'] = true;
        }
    }

    /**
     * Fields the record refuses when it is new and empty: the property paths of the violations of a fresh instance.
     * A rule that depends on another value (a status, a role) does not fire on an empty record and gets no star.
     *
     * The rules of the entity and the callback rules the form itself carries on its root.
     *
     * @param class-string $class
     * @return list<string>
     */
    private function refusedWhenEmptyFor(string $class, FormInterface $root): array
    {
        $key = $class . '|' . $root->getConfig()->getType()->getInnerType()::class;
        if (isset($this->refusedWhenEmpty[$key])) {
            return $this->refusedWhenEmpty[$key];
        }
        $rootConstraints = array_values(array_filter(
            (array) $root->getConfig()->getOption('constraints', []),
            static fn ($c): bool => $c instanceof Constraint,
        ));
        $paths = [];
        try {
            $reflection = new \ReflectionClass($class);
            if ($reflection->isInstantiable() && ($reflection->getConstructor()?->getNumberOfRequiredParameters() ?? 0) === 0
                && $this->metadata->hasMetadataFor($class)) {
                $record = new $class(); // @dynamic-call-ok: a fresh, unsaved instance of the form's own data class, only validated, never persisted
                $violations = [...$this->metadata->validate($record)];
                if ($rootConstraints !== []) {
                    $violations = [...$violations, ...$this->metadata->validate($record, $rootConstraints)];
                }
                foreach ($violations as $violation) {
                    $paths[] = explode('.', explode('[', $violation->getPropertyPath())[0])[0];
                }
            }
        } catch (\Throwable) {
            $paths = [];
        }

        return $this->refusedWhenEmpty[$key] = array_values(array_unique($paths));
    }

    private static function refusesEmpty(Constraint $constraint): bool
    {
        if (($constraint->groups ?? ['Default']) !== ['Default'] && !in_array('Default', $constraint->groups ?? [], true)) {
            return false;
        }
        if (property_exists($constraint, 'when') && $constraint->when !== null) {
            return false;
        }

        return $constraint instanceof NotBlank
            || $constraint instanceof NotNull
            || ($constraint instanceof Count && is_int($constraint->min) && $constraint->min >= 1);
    }
}
