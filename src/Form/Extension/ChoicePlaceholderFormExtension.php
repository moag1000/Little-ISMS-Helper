<?php

declare(strict_types=1);

namespace App\Form\Extension;

use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * An expanded optional choice (radio buttons) gets Symfony's built-in "None" as its empty option. Its label is looked
 * up in the translation domain of the choices, which differs per form: in the German interface the radio showed the
 * English word. One domain for this one word: `messages` (key `None`).
 */
final class ChoicePlaceholderFormExtension extends AbstractTypeExtension
{
    public static function getExtendedTypes(): iterable
    {
        return [ChoiceType::class];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->addNormalizer('placeholder', static fn (Options $options, mixed $placeholder): mixed => $placeholder === 'None'
            ? new TranslatableMessage('None', [], 'messages')
            : $placeholder);
    }
}
