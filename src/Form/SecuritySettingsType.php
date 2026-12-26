<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Security Settings Form Type
 *
 * DTO form for system-wide security settings (session, password, 2FA, login).
 * Data is stored in SystemSettings entity as key-value pairs.
 */
final class SecuritySettingsType extends AbstractType
{
    /** Roles an organisation may require a second factor for (MfaEnrollmentEnforcerSubscriber reads them with the role hierarchy). */
    public const array MFA_ROLE_CHOICES = [
        'ROLE_SUPER_ADMIN', 'ROLE_ADMIN', 'ROLE_GROUP_CISO', 'ROLE_CISO', 'ROLE_ISB', 'ROLE_DPO',
        'ROLE_RISK_MANAGER', 'ROLE_COMPLIANCE_MANAGER', 'ROLE_BCM_OFFICER', 'ROLE_TOP_MGMT', 'ROLE_MANAGER', 'ROLE_AUDITOR', 'ROLE_USER',
    ];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            // Password Policy
            ->add('password_min_length', IntegerType::class, [
                'label' => 'admin.settings.security.password_min_length',
                'required' => true,
                'attr' => [
                    'min' => 8,
                    'max' => 128,
                ],
                'help' => 'admin.settings.security.password_min_length_help',
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Range(min: 8, max: 128),
                ],
            ])
            // Second factor: who has to enrol one (NIS2 Art. 21.2 j, ISO 27001 A.8.5). Applies at once after saving, to running
            // sessions too (MfaEnrollmentEnforcerSubscriber checks every request), so each choice shows how many accounts it hits.
            ->add('mfa_required_roles', ChoiceType::class, [
                'label' => 'admin.settings.security.mfa_roles',
                'help' => 'admin.settings.security.mfa_roles_help',
                'choices' => array_combine(self::MFA_ROLE_CHOICES, self::MFA_ROLE_CHOICES),
                'choice_label' => static fn (string $role): TranslatableMessage => new TranslatableMessage(
                    'admin.settings.security.mfa_role_count',
                    [
                        '%role%' => new TranslatableMessage('admin.settings.security.mfa_role.' . $role, [], 'admin'),
                        '%count%' => (int) ($options['mfa_without_factor'][$role] ?? 0),
                    ],
                    'admin',
                ),
                'choice_translation_domain' => 'admin',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'translation_domain' => 'admin',
            // role => active accounts without a second factor (MfaPolicyImpactService)
            'mfa_without_factor' => [],
        ]);
        $resolver->setAllowedTypes('mfa_without_factor', 'array');
    }
}
