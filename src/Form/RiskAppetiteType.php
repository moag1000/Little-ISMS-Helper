<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\RiskAppetite;
use App\Entity\User;
use App\Form\Type\OwnerUserType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class RiskAppetiteType extends AbstractType implements SectionMapInterface
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('category', TextType::class, [
                'label' => 'risk_appetite.field.category',
                'required' => false,
                'attr' => [
                    'maxlength' => 100,
                    'placeholder' => 'risk_appetite.placeholder.category'
                ],
                'help' => 'risk_appetite.help.category',
                'constraints' => [
                    new Assert\Length(max: 100, maxMessage: 'risk_appetite.validation.category_max_length')
                ]
            ])
            ->add('maxAcceptableRisk', IntegerType::class, [
                'label' => 'risk_appetite.field.max_acceptable_risk',
                'required' => true,
                'attr' => [
                    'min' => 1,
                    'max' => 25,
                    'placeholder' => '1-25'
                ],
                'help' => 'risk_appetite.help.max_acceptable_risk',
                'constraints' => [
                    new Assert\NotBlank(message: 'risk_appetite.validation.max_acceptable_risk_required'),
                    new Assert\Range(notInRangeMessage: 'risk_appetite.validation.max_acceptable_risk_range', min: 1, max: 25)
                ]
            ])
            ->add('description', TextareaType::class, [
                'label' => 'risk_appetite.field.description',
                'required' => true,
                'attr' => [
                    'rows' => 5,
                    'placeholder' => 'risk_appetite.placeholder.description'
                ],
                'help' => 'risk_appetite.help.description',
                'constraints' => [
                    new Assert\NotBlank(message: 'risk_appetite.validation.description_required')
                ]
            ])
            ->add('isActive', CheckboxType::class, [
                'label' => 'risk_appetite.field.is_active',
                'required' => false,
                'attr' => [
                    'class' => 'form-check-input'
                ],
                'label_attr' => [
                    'class' => 'form-check-label'
                ],
                'help' => 'risk_appetite.help.is_active'
            ])
            ->add('reviewBufferMultiplier', NumberType::class, [
                'label' => 'risk_appetite.field.review_buffer_multiplier',
                'required' => true,
                'scale' => 1,
                'attr' => [
                    'min' => '1.0',
                    'max' => '3.0',
                    'step' => '0.1',
                ],
                'help' => 'risk_appetite.help.review_buffer_multiplier',
                'constraints' => [
                    new Assert\NotNull(),
                    new Assert\Range(
                        notInRangeMessage: 'risk_appetite.validation.review_buffer_multiplier_range',
                        min: 1.0,
                        max: 3.0,
                    ),
                ],
            ])
            // @intentional-bind: stamped by the approve action, shown read-only (S34)
            ->add('approvedBy', OwnerUserType::class, [
                'label' => 'risk_appetite.field.approved_by',
                'choice_label' => fn (User $user): string => $user->getFullName() . ' (' . $user->getEmail() . ')',
                'placeholder' => 'risk_appetite.placeholder.approved_by',
                'required' => false,
                'disabled' => true, // S34: stamped by the "Freigeben" action only
                                'help' => 'risk_appetite.help.approved_by'
            ])
            // @intentional-bind: stamped by the approve action, shown read-only (S34)
            ->add('approvedAt', DateTimeType::class, [
                'label' => 'risk_appetite.field.approved_at',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
                'disabled' => true, // S34: stamped by the "Freigeben" action only
                                'help' => 'risk_appetite.help.approved_at'
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => RiskAppetite::class,
            'translation_domain' => 'risk_appetite',
        ]);
    }

    /**
     * @return array<string, list<string>>
     */
    public static function getSectionMap(): array
    {
        return [
            'overview'         => ['category', 'description'],
            'acceptance'       => ['maxAcceptableRisk', 'reviewBufferMultiplier'],
            'approval'         => ['approvedBy', 'approvedAt'],
            'lifecycle_status' => ['isActive'],
        ];
    }
}
