<?php

declare(strict_types=1);

namespace App\Form\Extension;

use App\Entity\User;
use App\Security\PersonalDataVisibility;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A picker of persons shows a plain account only their names: e-mail addresses are contact fields, which
 * lists and search keep for the manager scope ({@see PersonalDataVisibility::mayReadContactFields()}). The
 * one rule sits here, on every EntityType over User, so a form that builds its label with the address does
 * not hand it over (#1600 follow-up). Whoever may read contact fields gets the label the form built.
 */
final class UserPickerLabelFormExtension extends AbstractTypeExtension
{
    public function __construct(private readonly PersonalDataVisibility $visibility)
    {
    }

    public static function getExtendedTypes(): iterable
    {
        return [EntityType::class];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->addNormalizer('choice_label', function (Options $options, mixed $label): mixed {
            if (($options['class'] ?? null) !== User::class || $this->visibility->mayReadContactFields()) {
                return $label;
            }

            return static fn (User $user): string => trim($user->getFullName()) !== '' ? trim($user->getFullName()) : 'Benutzer #' . $user->getId();
        });
    }
}
