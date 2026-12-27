<?php

declare(strict_types=1);

namespace App\Form\Authority;

use App\Entity\Authority\Nis2RegistrationProfile;
use App\Entity\User;
use App\Form\SectionMapInterface;
use App\Form\Type\OwnerUserType;
use App\Service\Nis2\Nis2Applicability;
use App\Service\Nis2\Nis2ApplicabilityAssessor;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Positive;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Form for NIS-2 BSI-Portal registration profile.
 *
 * All mandatory BSI-Portal fields are collected here.
 * Translation domain: eu_authorities
 * Contact fields use EntityType for User selection.
 */
final class Nis2RegistrationProfileType extends AbstractType implements SectionMapInterface
{
    public function __construct(
        private readonly Nis2ApplicabilityAssessor $assessor,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public static function getSectionMap(): array
    {
        return [
            'overview'              => ['organizationLegalName', 'organizationLegalForm'],
            'registration'         => ['commercialRegisterCity', 'commercialRegisterNumber', 'vatId'],
            'entity_classification' => ['nis2EntityType', 'operatesCriticalFacility', 'affectedHeadcount', 'affectedAnnualTurnoverEur', 'affectedBalanceSheetEur', 'nis2EntityCategory', 'ictDependencyDescription'],
            'contact'              => ['incidentReportingContact', 'securityResponsibleContact', 'backupSecurityContact'],
        ];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // Entity types of BSIG Anlage 1 and 2, grouped by annex; the type fixes the sector of the registration.
        $typeChoices = [];
        foreach (Nis2ApplicabilityAssessor::TYPES as $code => $entry) {
            $group = 'nis2_applicability.annex.' . $entry['annex'];
            $typeChoices[$group]['nis2_applicability.type.' . $code] = $code;
        }
        $typeChoices['nis2_applicability.annex.none']['nis2_applicability.type.none'] = Nis2ApplicabilityAssessor::TYPE_NONE;

        $categoryChoices = [];
        foreach (Nis2RegistrationProfile::CLASSIFICATIONS as $category) {
            $categoryChoices['eu_authorities.nis2_registration.category.' . $category] = $category;
        }

        // The thresholds of BSIG § 28 propose the category; the value itself is the
        // organisation's classification, confirmed here by a person (one place).
        $profile = $options['data'] ?? null;
        $proposal = $profile instanceof Nis2RegistrationProfile ? $profile->applicability($this->assessor) : null;

        $builder
            ->add('organizationLegalName', TextType::class, [
                'label' => 'eu_authorities.nis2_registration.field.legal_name',
                'required' => true,
                'constraints' => [new NotBlank()],
                'attr' => ['maxlength' => 255],
                'translation_domain' => 'eu_authorities',
            ])
            ->add('organizationLegalForm', TextType::class, [
                'label' => 'eu_authorities.nis2_registration.field.legal_form',
                'required' => true,
                'constraints' => [new NotBlank()],
                'help' => 'eu_authorities.nis2_registration.help.legal_form',
                'attr' => ['maxlength' => 100, 'placeholder' => 'eu_authorities.nis2_registration.placeholder.legal_form'],
                'translation_domain' => 'eu_authorities',
            ])
            ->add('commercialRegisterCity', TextType::class, [
                'label' => 'eu_authorities.nis2_registration.field.register_city',
                'required' => true,
                'constraints' => [new NotBlank()],
                'attr' => ['maxlength' => 255],
                'translation_domain' => 'eu_authorities',
            ])
            ->add('commercialRegisterNumber', TextType::class, [
                'label' => 'eu_authorities.nis2_registration.field.register_number',
                'required' => true,
                'constraints' => [new NotBlank()],
                'help' => 'eu_authorities.nis2_registration.help.register_number',
                'attr' => ['maxlength' => 100],
                'translation_domain' => 'eu_authorities',
            ])
            ->add('vatId', TextType::class, [
                'label' => 'eu_authorities.nis2_registration.field.vat_id',
                'required' => false,
                'attr' => ['maxlength' => 50],
                'translation_domain' => 'eu_authorities',
            ])
            // @no-module-gate-required: whole Nis2RegistrationProfileType form is NIS-2-scoped
            //   (only rendered behind nis2_dora module). Per-field gating would be redundant.
            ->add('nis2EntityType', ChoiceType::class, [
                'label' => 'eu_authorities.nis2_registration.field.entity_type',
                'choices' => $typeChoices,
                'required' => true,
                'constraints' => [new NotBlank()],
                'placeholder' => 'eu_authorities.nis2_registration.placeholder.entity_type',
                'help' => 'eu_authorities.nis2_registration.help.entity_type',
                'choice_translation_domain' => 'nis2_applicability',
                'translation_domain' => 'eu_authorities',
            ])
            ->add('operatesCriticalFacility', CheckboxType::class, [
                'label' => 'eu_authorities.nis2_registration.field.critical_facility',
                'required' => false,
                'help' => 'eu_authorities.nis2_registration.help.critical_facility',
                'translation_domain' => 'eu_authorities',
            ])
            // @no-module-gate-required: see above — form is NIS-2-scoped.
            ->add('nis2EntityCategory', ChoiceType::class, [
                'label' => 'eu_authorities.nis2_registration.field.category',
                'choices' => $categoryChoices,
                'required' => true,
                'constraints' => [new NotBlank()],
                'help' => 'eu_authorities.nis2_registration.help.category',
                'help_translation_parameters' => ['%proposal%' => $this->describe($proposal)],
                'choice_translation_domain' => 'eu_authorities',
                'translation_domain' => 'eu_authorities',
            ])
            ->add('affectedHeadcount', IntegerType::class, [
                'label' => 'eu_authorities.nis2_registration.field.headcount',
                'required' => true,
                'constraints' => [new NotBlank(), new Positive()],
                'translation_domain' => 'eu_authorities',
            ])
            ->add('affectedAnnualTurnoverEur', NumberType::class, [
                'label' => 'eu_authorities.nis2_registration.field.turnover',
                'required' => false,
                'scale' => 2,
                'grouping' => true,
                'help' => 'eu_authorities.nis2_registration.help.turnover',
                'translation_domain' => 'eu_authorities',
            ])
            ->add('affectedBalanceSheetEur', NumberType::class, [
                'label' => 'eu_authorities.nis2_registration.field.balance_sheet',
                'required' => false,
                'scale' => 2,
                'grouping' => true,
                'help' => 'eu_authorities.nis2_registration.help.balance_sheet',
                'translation_domain' => 'eu_authorities',
            ])
            ->add('ictDependencyDescription', TextareaType::class, [
                'label' => 'eu_authorities.nis2_registration.field.ict_dependency',
                'required' => true,
                'constraints' => [new NotBlank()],
                'help' => 'eu_authorities.nis2_registration.help.ict_dependency',
                'attr' => ['rows' => 5],
                'translation_domain' => 'eu_authorities',
            ])
            ->add('incidentReportingContact', OwnerUserType::class, [
                'label' => 'eu_authorities.nis2_registration.field.incident_contact',
                'required' => true,
                'choice_label' => fn (User $u): string => $u->getFullName() . ' (' . $u->getEmail() . ')',
                'constraints' => [new NotBlank()],
                'translation_domain' => 'eu_authorities',
            ])
            ->add('securityResponsibleContact', OwnerUserType::class, [
                'label' => 'eu_authorities.nis2_registration.field.security_contact',
                'required' => true,
                'choice_label' => fn (User $u): string => $u->getFullName() . ' (' . $u->getEmail() . ')',
                'constraints' => [new NotBlank()],
                'translation_domain' => 'eu_authorities',
            ])
            ->add('backupSecurityContact', OwnerUserType::class, [
                'label' => 'eu_authorities.nis2_registration.field.backup_contact',
                'required' => false,
                'choice_label' => fn (User $u): string => $u->getFullName() . ' (' . $u->getEmail() . ')',
                'placeholder' => 'eu_authorities.nis2_registration.placeholder.backup_contact',
                'translation_domain' => 'eu_authorities',
            ])
        ;
    }

    /** The proposal in one sentence: category and citation, or what is missing. */
    private function describe(?Nis2Applicability $proposal): string
    {
        if ($proposal === null || !$proposal->isDetermined()) {
            $missing = array_map(
                fn (string $key): string => $this->translator->trans('nis2_applicability.input.' . $key, [], 'nis2_applicability'),
                $proposal->missing ?? ['entity_type'],
            );

            return $this->translator->trans('nis2_applicability.undetermined', ['%missing%' => implode(', ', $missing)], 'nis2_applicability');
        }

        return $this->translator->trans('eu_authorities.nis2_registration.category.' . $proposal->category, [], 'eu_authorities')
            . ' (' . implode('; ', array_map(static fn (array $r): string => $r[1], $proposal->reasons)) . ')';
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Nis2RegistrationProfile::class,
            'translation_domain' => 'eu_authorities',
        ]);
    }
}
