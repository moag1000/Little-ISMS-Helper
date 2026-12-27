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
 * Conditional rules (`when`, own groups) are not unconditional and get no star.
 */
final class SaveRequiredFormExtension extends AbstractTypeExtension
{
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
