<?php

declare(strict_types=1);

namespace App\Form\Extension;

use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * An empty field is submitted as null. An entity property that cannot hold null (`string`, `DateTimeInterface`) throws a
 * TypeError in its setter, and the user gets an "Internal server error" for a blank, whitespace-only or missing value.
 *
 * - Text, textarea, choice on a `string` property: the empty value becomes '' and the entity's own constraint
 *   (NotBlank, Choice) answers with a form error.
 * - Number or integer field on a non-nullable `int`/`float` property: a "should not be blank" error on the field,
 *   the property gets 0 only so that mapping works.
 * - Date on a non-nullable date property: a "should not be blank" error on the field; the property gets today only so
 *   that mapping works, the form is invalid and is never saved.
 *
 * Nullable properties keep null; nothing changes for them.
 */
final class NonNullablePropertyEmptyDataExtension extends AbstractTypeExtension
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public static function getExtendedTypes(): iterable
    {
        return [TextType::class, TextareaType::class, ChoiceType::class, DateType::class, DateTimeType::class, NumberType::class, IntegerType::class];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // empty_data cannot do this: it only takes '' literally, not per property. When the field is submitted its
        // parent form is known, so the property type can be asked there; the parent maps the children afterwards
        // (SUBMIT may change the data, POST_SUBMIT may not).
        $builder->addEventListener(FormEvents::SUBMIT, function (FormEvent $event): void {
            if ($event->getData() !== null) {
                return;
            }
            $type = self::propertyType($event->getForm());
            if (!$type instanceof \ReflectionNamedType || $type->allowsNull()) {
                return;
            }
            if ($type->getName() === 'string') {
                $event->setData('');
            } elseif (in_array($type->getName(), ['int', 'float'], true)) {
                // A number field left empty: a form error on the field, never a TypeError in the setter.
                $event->getForm()->addError(new FormError($this->translator->trans('This value should not be blank.', [], 'validators')));
                $event->setData($type->getName() === 'int' ? 0 : 0.0);
            } elseif (is_a($type->getName(), \DateTimeInterface::class, true)) {
                $event->getForm()->addError(new FormError($this->translator->trans('This value should not be blank.', [], 'validators')));
                $event->setData($type->getName() === \DateTime::class ? new \DateTime('today') : new \DateTimeImmutable('today'));
            }
        });
    }

    private static function propertyType(FormInterface $form): ?\ReflectionType
    {
        $class = $form->getParent()?->getConfig()->getDataClass();
        $path = $form->getPropertyPath()?->__toString() ?? $form->getName();
        if (!is_string($class) || !class_exists($class) || !property_exists($class, $path)) {
            return null;
        }

        return (new \ReflectionProperty($class, $path))->getType();
    }
}
