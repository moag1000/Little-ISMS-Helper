<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\User;
use App\Entity\Role;
use App\Entity\Tenant;
use App\Security\TopManagementSelfGrant;
use App\Security\UserAdministrationGuard;
use App\Service\PasswordPolicyResolver;
use App\Service\TenantContext;
use App\Twig\RoleLabelExtension;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Doctrine\Common\Collections\Collection;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use App\Form\Entry\CompetencyEntryType;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * User Form Type
 *
 * Form for creating and editing User entities with role management.
 * Supports both Symfony security roles and custom Role entities.
 */
final class UserType extends AbstractType implements SectionMapInterface
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly PasswordPolicyResolver $passwordPolicyResolver,
        private readonly TenantContext $tenantContext,
        private readonly UserAdministrationGuard $userAdministrationGuard,
        private readonly RoleLabelExtension $roleLabels,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isEdit = $options['is_edit'];
        $isProfileEdit = $options['is_profile_edit'];
        $mustChangePassword = $isProfileEdit && $options['password_change_required'];

        $builder
            // Basic Information
            ->add('firstName', TextType::class, [
                'label' => 'user.field.first_name',
                'required' => true,
                'constraints' => [
                    new Assert\NotBlank(message: 'user.validation.first_name.required'),
                    new Assert\Length(max: 100, maxMessage: 'user.validation.first_name.max_length'),
                ],
            ])
            ->add('lastName', TextType::class, [
                'label' => 'user.field.last_name',
                'required' => true,
                'constraints' => [
                    new Assert\NotBlank(message: 'user.validation.last_name.required'),
                    new Assert\Length(max: 100, maxMessage: 'user.validation.last_name.max_length'),
                ],
            ])
            ->add('email', EmailType::class, [
                'label' => 'user.field.email',
                'required' => true,
                'help' => 'user.help.email',
                'constraints' => [
                    new Assert\NotBlank(message: 'user.validation.email.required'),
                    new Assert\Email(message: 'user.validation.email.invalid'),
                ],
            ])
            ->add('department', TextType::class, [
                'label' => 'user.field.department',
                'required' => false,
            ])
            ->add('jobTitle', TextType::class, [
                'label' => 'user.field.job_title',
                'required' => false,
            ])
            ->add('phoneNumber', TelType::class, [
                'label' => 'user.field.phone_number',
                'required' => false,
            ])
            ->add('avatarFile', FileType::class, [
                'label' => 'user.field.avatar',
                'help' => 'user.field.avatar_help',
                'mapped' => false,
                'required' => false,
                'attr' => [
                    'accept' => 'image/jpeg,image/png,image/gif,image/webp',
                ],
                'constraints' => [
                    new Assert\File(
                        maxSize: '1M',
                        mimeTypes: [
                            'image/jpeg',
                            'image/png',
                            'image/gif',
                            'image/webp',
                        ],
                        mimeTypesMessage: 'file_upload.validation.mime_type_invalid',
                        maxSizeMessage: 'file_upload.validation.max_size_exceeded',
                    ),
                ],
            ])

            // Authentication
            ->add('plainPassword', PasswordType::class, [
                'label' => 'user.field.password',
                'mapped' => false,
                'required' => $mustChangePassword,
                'attr' => [
                    'autocomplete' => 'new-password',
                    'spellcheck' => 'false',
                ],
                'help' => $this->translator->trans(
                    $mustChangePassword ? 'user.help.password_change_required' : ($isEdit ? ($isProfileEdit ? 'user.help.password_change' : 'user.help.password_change_foreign') : 'user.help.password_create'),
                    ['%min%' => $this->resolvePasswordMinLength()],
                    'user',
                ),
                'constraints' => [
                    ...($mustChangePassword ? [new Assert\NotBlank(message: $this->translator->trans('user.validation.password_change_required', [], 'user'))] : []),
                    new Assert\When(
                        expression: 'value !== null and value !== ""',
                        constraints: [
                            new Assert\Length(
                                min: max(0, $this->resolvePasswordMinLength()),
                                minMessage: $this->translator->trans(
                                    'user.validation.password_min_length',
                                    [],
                                    'user',
                                ),
                            ),
                        ],
                    ),
                ],
            ])
        ;

        // S45: changing the own password needs the current password or a second-factor code
        if ($isEdit && ($isProfileEdit || $options['self_edit'])) {
            $builder
                ->add('currentPassword', PasswordType::class, [
                    'label' => 'user.field.current_password',
                    'mapped' => false,
                    'required' => false,
                    'attr' => ['autocomplete' => 'current-password', 'spellcheck' => 'false'],
                    'help' => 'user.help.current_password',
                ])
                ->add('mfaCode', TextType::class, [
                    'label' => 'user.field.mfa_code',
                    'mapped' => false,
                    'required' => false,
                    'attr' => ['autocomplete' => 'one-time-code', 'inputmode' => 'numeric'],
                    'help' => 'user.help.mfa_code',
                ]);
        }

        // Only add admin fields if not in profile edit mode
        if (!$isProfileEdit) {
            // Role descriptions for tooltips (translated)
            $roleDescriptions = [
                'ROLE_USER' => $this->translator->trans('user.role_description.user', [], 'user'),
                'ROLE_AUDITOR' => $this->translator->trans('user.role_description.auditor', [], 'user'),
                'ROLE_MANAGER' => $this->translator->trans('user.role_description.manager', [], 'user'),
                'ROLE_ADMIN' => $this->translator->trans('user.role_description.admin', [], 'user'),
                'ROLE_SUPER_ADMIN' => $this->translator->trans('user.role_description.super_admin', [], 'user'),
                // Persona-roles for dashboard gating.
                'ROLE_CISO' => $this->translator->trans('user.role_description.ciso', [], 'user'),
                'ROLE_RISK_MANAGER' => $this->translator->trans('user.role_description.risk_manager', [], 'user'),
                'ROLE_DPO' => $this->translator->trans('user.role_description.dpo', [], 'user'),
                'ROLE_COMPLIANCE_MANAGER' => $this->translator->trans('user.role_description.compliance_manager', [], 'user'),
                'ROLE_ISB' => $this->translator->trans('user.role_description.isb', [], 'user'),
                'ROLE_BCM_OFFICER' => $this->translator->trans('user.role_description.bcm_officer', [], 'user'),
                'ROLE_TOP_MGMT' => $this->translator->trans('user.role_description.top_mgmt', [], 'user'),
            ];

            $rolesOptions = [
                'label' => 'user.field.system_roles',
                'choices' => [
                    'user.role.user' => 'ROLE_USER',
                    'user.role.auditor' => 'ROLE_AUDITOR',
                    'user.role.manager' => 'ROLE_MANAGER',
                    'user.role.admin' => 'ROLE_ADMIN',
                    'user.role.super_admin' => 'ROLE_SUPER_ADMIN',
                    // persona-roles
                    'user.role.ciso' => 'ROLE_CISO',
                    'user.role.risk_manager' => 'ROLE_RISK_MANAGER',
                    'user.role.dpo' => 'ROLE_DPO',
                    'user.role.compliance_manager' => 'ROLE_COMPLIANCE_MANAGER',
                    'user.role.isb' => 'ROLE_ISB',
                    'user.role.bcm_officer' => 'ROLE_BCM_OFFICER',
                    'user.role.top_mgmt' => 'ROLE_TOP_MGMT',
                ],
                // Symfony skips the write when the submitted array equals what getRoles() returns, and getRoles()
                // adds ROLE_USER to every account: a new account that kept the preselected role was saved without
                // any role (#1781). So the form reads the stored roles (what the boxes show is what is saved) and
                // always writes what was submitted.
                'getter' => static fn (User $user): array => $user->getStoredRoles(),
                'by_reference' => false,
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'choice_translation_domain' => 'user',
                'help' => $options['self_edit'] ? 'user.roles_info.self_edit_note' : 'user.roles_info.system_note',
                'help_translation_parameters' => [],
                'choice_attr' => function (string $choice) use ($roleDescriptions): array {
                    return [
                        'data-bs-toggle' => 'tooltip',
                        'data-bs-placement' => 'right',
                        'title' => $roleDescriptions[$choice] ?? '',
                        'class' => 'form-check-input role-checkbox',
                    ];
                },
            ];
            // Only set default for new users — omitting 'data' in edit mode lets
            // Symfony read the value from the mapped entity property instead of
            // overriding it with an explicit null, which would blank every checkbox.
            if (!$isEdit) {
                $rolesOptions['data'] = ['ROLE_USER'];
            }
            // Role ceiling (S14): only roles the actor may grant to this
            // account are offered (privileged ones to SUPER_ADMIN only, never
            // ROLE_TOP_MGMT to oneself). The controller enforces it server-side
            // and carries hidden roles the account already holds over.
            $canManagePrivileged = $this->userAdministrationGuard->canManagePrivilegedRoles();
            $upperRoleNames = array_values($rolesOptions['choices']);
            $target = $builder->getData();
            $rolesOptions['choices'] = $this->userAdministrationGuard->grantableRoles(
                $rolesOptions['choices'],
                $target instanceof User && $target->getId() !== null ? $target : null,
            );
            // Non-SUPER_ADMIN actors may only assign tenants of their own tree.
            $assignableTenantIds = $canManagePrivileged ? null : ($this->userAdministrationGuard->assignableTenantIds() ?: [0]);

            // #1753: on one's own account the reason why Leitung is not offered; where the
            // one-person rule allows it, the statement the person confirms to take it.
            if ($options['self_edit'] && $target instanceof User) {
                $selfRefusal = $this->userAdministrationGuard->selfGrantRefusal($target);
                $rolesOptions['help'] = match ($selfRefusal) {
                    null => 'user.roles_info.self_edit_note_alone',
                    'user.validation.self_grant_no_organisation' => 'user.roles_info.self_edit_note_no_organisation',
                    default => 'user.roles_info.self_edit_note',
                };
                if ($selfRefusal === null && !in_array(TopManagementSelfGrant::ROLE, $target->getStoredRoles(), true)) {
                    $builder->add(TopManagementSelfGrant::CONFIRM_FIELD, CheckboxType::class, [
                        'label' => TopManagementSelfGrant::STATEMENT,
                        'mapped' => false,
                        'required' => false,
                    ]);
                }
            }

            $offersCustomRole = fn (?Role $role): bool => $role instanceof Role
                && !($role->isSystemRole() && in_array($role->getName(), $upperRoleNames, true))
                && ($canManagePrivileged || $this->userAdministrationGuard->mayOfferCustomRole($role));

            $builder
                // Roles & Permissions
                ->add('roles', ChoiceType::class, $rolesOptions)
            ->add('customRoles', EntityType::class, [
                'label' => 'user.field.custom_roles',
                'class' => Role::class,
                'choice_label' => fn (Role $role): string => $this->roleLabels->label($role->getName()) . ' - ' . $this->roleLabels->description($role->getName(), $role->getDescription()),
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                // Security hotfix: hide privileged / reserved-name custom roles
                // from non-SUPER_ADMIN actors (server rejects them anyway).
                // One role choice (#1745): a system role the list above offers is
                // chosen there, its permission set follows (see the guard). Holding
                // roles, which only this list offers, stay.
                'choice_filter' => $offersCustomRole,
            ])

            // Tenant Assignment
            ->add('tenant', EntityType::class, [
                'label' => 'user.field.tenant',
                'class' => Tenant::class,
                'choice_label' => fn (Tenant $tenant): string => $tenant->getName() . ' (' . $tenant->getCode() . ')',
                'placeholder' => 'user.placeholder.tenant',
                'required' => false,
                'help' => 'user.field.tenant_help',
                'query_builder' => static function ($repository) use ($assignableTenantIds) {
                    $qb = $repository->createQueryBuilder('t')
                        ->where('t.isActive = :active')
                        ->setParameter('active', true)
                        ->orderBy('t.name', \SortDirection::Ascending);
                    if ($assignableTenantIds !== null) {
                        $qb->andWhere('t.id IN (:assignableTenantIds)')
                            ->setParameter('assignableTenantIds', $assignableTenantIds);
                    }

                    return $qb;
                },
            ])

            // Status — omit 'data' in edit mode so Symfony reads the entity value;
            // setting 'data' => null explicitly overrides the mapped property to null.
            ->add('isActive', CheckboxType::class, $isEdit ? [
                'label' => 'user.field.active',
                'required' => false,
                'help' => 'Nur aktive Benutzer können sich anmelden',
                'attr' => ['class' => 'form-check-input'],
            ] : [
                'label' => 'user.field.active',
                'required' => false,
                'data' => true,
                'help' => 'Nur aktive Benutzer können sich anmelden',
                'attr' => ['class' => 'form-check-input'],
            ])
            ->add('accessExpiresAt', DateTimeType::class, [
                'label' => 'user.field.access_expires_at',
                'required' => false,
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'help' => 'user.field.access_expires_at_help',
            ])
            ->add('isVerified', CheckboxType::class, [
                'label' => 'user.field.email_verified',
                'required' => false,
                'help' => 'Gibt an, ob die E-Mail-Adresse bestätigt wurde',
                'attr' => ['class' => 'form-check-input'],
            ]);

            // #1765: a form never removes what it does not offer. The permission sets of the roles in the upper list
            // are not offered here (#1745), so an empty submission made Doctrine's collection listener clear the whole
            // collection and a flush deleted every row of `user_roles`. What the list hides stays in the submission.
            $builder->get('customRoles')->addEventListener(FormEvents::SUBMIT, static function (FormEvent $event) use ($offersCustomRole): void {
                $held = $event->getForm()->getData();
                $submitted = $event->getData();
                if (!$held instanceof Collection || !$submitted instanceof Collection) {
                    return;
                }
                foreach ($held as $role) {
                    if ($role instanceof Role && !$offersCustomRole($role) && !$submitted->contains($role)) {
                        $submitted->add($role);
                    }
                }
            }, 10);
        }

        // ISO 27001 §7.2 Competence — structured per-row sub-form (S5 Bucket 5).
        // {name, framework, level, certifiedAt} — additional legacy keys
        // (category, certifiedBy, expiresAt) are preserved by data_class=null
        // round-tripping the column as a plain associative array.
        $builder->add('competencies', CollectionType::class, [
            'label' => 'user.field.competencies',
            'required' => false,
            'entry_type' => CompetencyEntryType::class,
            'entry_options' => ['label' => false],
            'allow_add' => true,
            'allow_delete' => true,
            'by_reference' => false,
            'prototype' => true,
            'prototype_name' => '__competency_index__',
            'attr' => [
                'class' => 'fa-collection fa-collection--competencies',
                'data-collection-prototype-name' => '__competency_index__',
            ],
            'help' => 'user.help.competencies',
        ]);

        // Previous QM-System background (drives Norm-Bridge visibility).
        // Available in every edit mode so an admin can set this for a user during
        // onboarding without forcing the user to revisit their profile-edit screen.
        $builder->add('previousQmsBackground', ChoiceType::class, [
            'label' => 'user.field.previous_qms_background',
            'help' => 'user.help.previous_qms_background',
            'required' => false,
            'placeholder' => 'user.placeholder.previous_qms_background',
            'choices' => [
                'user.qms_background.iso_9001' => 'iso_9001',
                'user.qms_background.iso_14001' => 'iso_14001',
                'user.qms_background.other' => 'other',
                'user.qms_background.none' => 'none',
            ],
            'choice_translation_domain' => 'user',
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'is_edit' => false,
            'is_profile_edit' => false,
            'password_change_required' => false,
            'self_edit' => false,
            'attr' => ['novalidate' => 'novalidate'], // Use HTML5 validation
            'translation_domain' => 'user',
        ]);
    }

    /**
     * Resolve the effective password minimum length via PasswordPolicyResolver.
     * Falls back to 8 when no tenant context is available (CLI / early-boot).
     */
    private function resolvePasswordMinLength(): int
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if ($tenant instanceof Tenant) {
            return $this->passwordPolicyResolver->resolveFor($tenant);
        }
        return 8;
    }

    /**
     * @return array<string, list<string>>
     */
    public static function getSectionMap(): array
    {
        return [
            'overview'         => ['firstName', 'lastName', 'email'],
            'organisation'     => ['department', 'jobTitle', 'tenant'],
            'contact'          => ['phoneNumber'],
            'branding'         => ['avatarFile'],
            'access_control'   => ['plainPassword', 'currentPassword', 'mfaCode', 'roles', 'customRoles'],
            'lifecycle_status' => ['isActive', 'accessExpiresAt', 'isVerified'],
            'details'          => ['competencies', 'previousQmsBackground'],
        ];
    }
}
