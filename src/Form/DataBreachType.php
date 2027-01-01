<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\DataBreach;
use App\Entity\Incident;
use App\Entity\Person;
use App\Entity\ProcessingActivity;
use App\Entity\Tenant;
use App\Entity\User;
use App\Form\Type\OwnerUserType;
use App\Repository\IncidentRepository;
use App\Repository\ProcessingActivityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Form type for Data Breach (Art. 33/34 GDPR)
 */
final class DataBreachType extends AbstractType implements SectionMapInterface
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // SLA-Countdown anchor needs an unambiguous start time.
        // GDPR Art. 33 (1) 72h authority-notification deadline is measured from detectedAt.
        // Pre-fill on the form layer only when the bound entity has none (new standalone
        // breach). DataBreachService::createFromIncident() syncs detectedAt from the linked
        // incident before the form is built, so this listener does NOT overwrite that value.
        // Editing an existing persisted DataBreach is also unaffected because detectedAt is
        // non-null after Doctrine load.
        $builder->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event): void {
            $entity = $event->getData();
            if ($entity instanceof DataBreach && $entity->getDetectedAt() === null) {
                $entity->setDetectedAt(new \DateTimeImmutable());
            }
        });

        // A draft (the automatic one from an incident, or a record just started) may be saved without the content of the
        // notification; the entity requires it once the record leaves the draft (DataBreach::getGroupSequence()).
        $bound = $builder->getData();
        $isDraft = $bound instanceof DataBreach && $bound->getStatus() === 'draft';

        $builder
            // ================================================================
            // SECTION 1: Basic Information
            // ================================================================
            ->add('title', TextType::class, [
                'label' => 'data_breach.form.title',
                'required' => true,
                'attr' => [
                    'placeholder' => 'data_breach.placeholder.title',
                ],
            ])
            ->add('detectedAt', DateTimeType::class, [
                'label' => 'data_breach.form.detected_at',
                'widget' => 'single_text',
                'required' => true,
                'input' => 'datetime_immutable',
                'help' => 'data_breach.help.detected_at',
            ])
            ->add('incident', EntityType::class, [
                'label' => 'data_breach.form.incident',
                'class' => Incident::class,
                'choice_label' => fn (Incident $incident): string => sprintf('%s - %s', $incident->getIncidentNumber(), $incident->getTitle()),
                'placeholder' => 'data_breach.placeholder.incident',
                'required' => false,
                'attr' => ['data-controller' => 'tom-select'],
                'help' => 'data_breach.help.incident',
                'query_builder' => function (IncidentRepository $repo) use ($options): QueryBuilder {
                    $qb = $repo->createQueryBuilder('i')->orderBy('i.detectedAt', \SortDirection::Descending);
                    $tenant = $options['tenant'] ?? null;
                    if ($tenant instanceof Tenant) {
                        $qb->where('i.tenant = :tenant')->setParameter('tenant', $tenant);
                    }
                    return $qb;
                },
            ])
            ->add('processingActivity', EntityType::class, [
                'label' => 'data_breach.form.processing_activity',
                'class' => ProcessingActivity::class,
                'choice_label' => 'name',
                'placeholder' => 'data_breach.placeholder.processing_activity',
                'required' => false,
                'attr' => ['data-controller' => 'tom-select'],
                'help' => 'data_breach.help.processing_activity',
                'query_builder' => function (ProcessingActivityRepository $repo) use ($options): QueryBuilder {
                    $qb = $repo->createQueryBuilder('pa')->orderBy('pa.name', \SortDirection::Ascending);
                    $tenant = $options['tenant'] ?? null;
                    if ($tenant instanceof Tenant) {
                        $qb->where('pa.tenant = :tenant')->setParameter('tenant', $tenant);
                    }
                    return $qb;
                },
            ])

            // ================================================================
            // SECTION 2: Art. 33(3) - Content of Notification
            // ================================================================
            ->add('affectedDataSubjects', IntegerType::class, [
                'label' => 'data_breach.form.affected_data_subjects',
                'required' => false,
                'attr' => [
                    'placeholder' => 'data_breach.placeholder.affected_data_subjects',
                    'min' => 0,
                ],
                'help' => 'data_breach.help.affected_data_subjects',
            ])
            ->add('dataCategories', ChoiceType::class, [
                'label' => 'data_breach.form.data_categories',
                'choices' => [
                    'data_breach.data_categories.personal_identification' => 'personal_identification',
                    'data_breach.data_categories.contact_information' => 'contact_information',
                    'data_breach.data_categories.financial_data' => 'financial_data',
                    'data_breach.data_categories.health_data' => 'health_data',
                    'data_breach.data_categories.location_data' => 'location_data',
                    'data_breach.data_categories.online_identifiers' => 'online_identifiers',
                    'data_breach.data_categories.employment_data' => 'employment_data',
                    'data_breach.data_categories.education_data' => 'education_data',
                    'data_breach.data_categories.criminal_convictions' => 'criminal_convictions',
                    'data_breach.data_categories.biometric_data' => 'biometric_data',
                    'data_breach.data_categories.genetic_data' => 'genetic_data',
                    'data_breach.data_categories.other' => 'other',
                ],
                'choice_translation_domain' => 'privacy',
                'multiple' => true,
                'expanded' => false,
                'required' => !$isDraft,
                'attr' => ['class' => 'select2-multiple'],
                'help' => 'data_breach.help.data_categories',
            ])
            ->add('dataSubjectCategories', ChoiceType::class, [
                'label' => 'data_breach.form.data_subject_categories',
                'choices' => [
                    'data_breach.data_subject_categories.customers' => 'customers',
                    'data_breach.data_subject_categories.employees' => 'employees',
                    'data_breach.data_subject_categories.applicants' => 'applicants',
                    'data_breach.data_subject_categories.visitors' => 'visitors',
                    'data_breach.data_subject_categories.patients' => 'patients',
                    'data_breach.data_subject_categories.students' => 'students',
                    'data_breach.data_subject_categories.suppliers' => 'suppliers',
                    'data_breach.data_subject_categories.minors' => 'minors',
                    'data_breach.data_subject_categories.vulnerable' => 'vulnerable',
                    'data_breach.data_subject_categories.other' => 'other',
                ],
                'choice_translation_domain' => 'privacy',
                'multiple' => true,
                'expanded' => false,
                'required' => !$isDraft,
                'attr' => ['class' => 'select2-multiple'],
                'help' => 'data_breach.help.data_subject_categories',
            ])
            ->add('breachNature', TextareaType::class, [
                'label' => 'data_breach.form.breach_nature',
                'required' => !$isDraft,
                'attr' => [
                    'rows' => 5,
                    'placeholder' => 'data_breach.placeholder.breach_nature',
                ],
                'help' => 'data_breach.help.breach_nature',
            ])
            ->add('likelyConsequences', TextareaType::class, [
                'label' => 'data_breach.form.likely_consequences',
                'required' => !$isDraft,
                'attr' => [
                    'rows' => 5,
                    'placeholder' => 'data_breach.placeholder.likely_consequences',
                ],
                'help' => 'data_breach.help.likely_consequences',
            ])
            ->add('measuresTaken', TextareaType::class, [
                'label' => 'data_breach.form.measures_taken',
                'required' => !$isDraft,
                'attr' => [
                    'rows' => 5,
                    'placeholder' => 'data_breach.placeholder.measures_taken',
                ],
                'help' => 'data_breach.help.measures_taken',
            ])
            ->add('mitigationMeasures', TextareaType::class, [
                'label' => 'data_breach.form.mitigation_measures',
                'required' => false,
                'attr' => [
                    'rows' => 4,
                    'placeholder' => 'data_breach.placeholder.mitigation_measures',
                ],
                'help' => 'data_breach.help.mitigation_measures',
            ])

            // ================================================================
            // SECTION 3: Risk Assessment
            // ================================================================
            ->add('severity', ChoiceType::class, [
                'label' => 'data_breach.form.severity',
                'choices' => [
                    'data_breach.severity.low' => 'low',
                    'data_breach.severity.medium' => 'medium',
                    'data_breach.severity.high' => 'high',
                    'data_breach.severity.critical' => 'critical',
                ],
                'choice_translation_domain' => 'privacy',
                'placeholder' => 'data_breach.placeholder.severity',
                'required' => true,
                'help' => 'data_breach.help.severity',
            ])
            ->add('riskLevel', ChoiceType::class, [
                'label' => 'data_breach.form.risk_level',
                'choices' => [
                    'data_breach.risk_level.low' => 'low',
                    'data_breach.risk_level.medium' => 'medium',
                    'data_breach.risk_level.high' => 'high',
                    'data_breach.risk_level.critical' => 'critical',
                ],
                'choice_translation_domain' => 'privacy',
                'placeholder' => 'data_breach.placeholder.risk_level',
                'required' => false,
                'help' => 'data_breach.help.risk_level',
            ])
            ->add('riskAssessment', TextareaType::class, [
                'label' => 'data_breach.form.risk_assessment',
                'required' => false,
                'attr' => [
                    'rows' => 4,
                    'placeholder' => 'data_breach.placeholder.risk_assessment',
                ],
            ])
            ->add('specialCategoriesAffected', CheckboxType::class, [
                'label' => 'data_breach.form.special_categories_affected',
                'required' => false,
                'attr' => ['class' => 'form-check-input'],
                'help' => 'data_breach.help.special_categories_affected',
            ])
            ->add('criminalDataAffected', CheckboxType::class, [
                'label' => 'data_breach.form.criminal_data_affected',
                'required' => false,
                'attr' => ['class' => 'form-check-input'],
                'help' => 'data_breach.help.criminal_data_affected',
            ])

            // ================================================================
            // SECTION 4: Notification Requirements
            // ================================================================
            ->add('requiresAuthorityNotification', CheckboxType::class, [
                'label' => 'data_breach.form.requires_authority_notification',
                'required' => false,
                'data' => true, // Default to checked
                'attr' => ['class' => 'form-check-input'],
                'help' => 'data_breach.help.requires_authority_notification',
            ])
            ->add('requiresSubjectNotification', CheckboxType::class, [
                'label' => 'data_breach.form.requires_subject_notification',
                'required' => false,
                'attr' => ['class' => 'form-check-input'],
                'help' => 'data_breach.help.requires_subject_notification',
            ])
            ->add('noSubjectNotificationReason', TextareaType::class, [
                'label' => 'data_breach.form.no_subject_notification_reason',
                'required' => false,
                'attr' => [
                    'rows' => 3,
                    'placeholder' => 'data_breach.placeholder.no_subject_notification_reason',
                    'data-depends-on' => 'data_breach_requiresSubjectNotification',
                    'data-depends-on-negated' => 'true',
                ],
                'help' => 'data_breach.help.no_subject_notification_reason',
            ])

            // ================================================================
            // SECTION 5: Investigation & Follow-up
            // ================================================================
            ->add('rootCause', TextareaType::class, [
                'label' => 'data_breach.form.root_cause',
                'required' => false,
                'attr' => [
                    'rows' => 4,
                    'placeholder' => 'data_breach.placeholder.root_cause',
                ],
            ])
            ->add('lessonsLearned', TextareaType::class, [
                'label' => 'data_breach.form.lessons_learned',
                'required' => false,
                'attr' => [
                    'rows' => 4,
                    'placeholder' => 'data_breach.placeholder.lessons_learned',
                ],
            ])

            // ================================================================
            // SECTION 6: Responsible Persons
            // ================================================================
            ->add('dataProtectionOfficer', OwnerUserType::class, [
                'label' => 'data_breach.form.data_protection_officer',
                'choice_label' => fn (User $user): string => sprintf('%s %s (%s)', $user->getFirstName(), $user->getLastName(), $user->getEmail()),
                'placeholder' => 'data_breach.placeholder.data_protection_officer',
                'required' => false,
                'attr' => ['data-controller' => 'tom-select'],
                'help' => 'data_breach.help.data_protection_officer',
            ])
            ->add('dataProtectionOfficerPerson', EntityType::class, [
                'label' => 'data_breach.form.data_protection_officer_person',
                'class' => Person::class,
                'choice_label' => fn (Person $p): string => $p->getFullName() ?? '',
                'placeholder' => 'data_breach.placeholder.data_protection_officer_person',
                'required' => false,
                'help' => 'data_breach.help.data_protection_officer_person',
            ])
            ->add('dataProtectionOfficerDeputyPersons', EntityType::class, [
                'label' => 'data_breach.form.data_protection_officer_deputies',
                'class' => Person::class,
                'choice_label' => fn (Person $p): string => $p->getFullName() ?? '',
                'required' => false,
                'multiple' => true,
                'expanded' => false,
                'attr' => [
                    'data-controller' => 'tom-select',
                ],
                'help' => 'data_breach.help.data_protection_officer_deputies',
            ])

            // ================================================================
            // SECTION 7: Assessor (Investigation)
            // ================================================================
            ->add('assessorPerson', EntityType::class, [
                'label' => 'data_breach.form.assessor_person',
                'class' => Person::class,
                'choice_label' => fn (Person $p): string => $p->getFullName() ?? '',
                'placeholder' => 'data_breach.placeholder.assessor_person',
                'required' => false,
                'help' => 'data_breach.help.assessor_person',
            ])
            ->add('assessorDeputyPersons', EntityType::class, [
                'label' => 'data_breach.form.assessor_deputies',
                'class' => Person::class,
                'choice_label' => fn (Person $p): string => $p->getFullName() ?? '',
                'required' => false,
                'multiple' => true,
                'expanded' => false,
                'attr' => [
                    'data-controller' => 'tom-select',
                ],
                'help' => 'data_breach.help.assessor_deputies',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => DataBreach::class,
            'translation_domain' => 'privacy',
            'tenant' => null,
            'attr' => [
                'data-controller' => 'conditional-fields',
            ],
            'constraints' => [
                new Callback([$this, 'validateDpoSlot']),
                new Callback([$this, 'validateAssessorSlot']),
            ],
        ]);

        $resolver->setAllowedTypes('tenant', ['null', Tenant::class]);
    }

    public function validateDpoSlot(?DataBreach $entity, ExecutionContextInterface $context): void
    {
        if ($entity === null) {
            return;
        }
        if ($entity->getDataProtectionOfficer() === null && $entity->getDataProtectionOfficerPerson() === null) {
            $context->buildViolation('privacy.error.dpo_required_user_or_person')
                ->atPath('dataProtectionOfficer')
                ->addViolation();
        }
    }

    public function validateAssessorSlot(?DataBreach $entity, ExecutionContextInterface $context): void
    {
        if ($entity === null) {
            return;
        }
        if ($entity->getAssessor() === null && $entity->getAssessorPerson() === null) {
            $context->buildViolation('privacy.error.assessor_required_user_or_person')
                ->atPath('assessorPerson')
                ->addViolation();
        }
    }

    /**
     * SectionPolicy — GDPR Art. 33/34 structure.
     *
     * Sections follow the Art. 33(3) notification content structure so
     * regulatory-critical fields are visually grouped and not buried in "Sonstiges".
     *
     * @return array<string, list<string>>
     */
    public static function getSectionMap(): array
    {
        return [
            'overview' => [
                'title',
                'detectedAt',
                'incident',
                'processingActivity',
            ],
            'details' => [
                'affectedDataSubjects',
                'dataCategories',
                'dataSubjectCategories',
                'breachNature',
                'likelyConsequences',
                'measuresTaken',
                'mitigationMeasures',
            ],
            'risk_assessment' => [
                'severity',
                'riskLevel',
                'riskAssessment',
                'specialCategoriesAffected',
                'criminalDataAffected',
            ],
            'notification' => [
                'requiresAuthorityNotification',
                'requiresSubjectNotification',
                'noSubjectNotificationReason',
            ],
            'lessons_learned' => [
                'rootCause',
                'lessonsLearned',
            ],
            'contact' => [
                'dataProtectionOfficer',
                'dataProtectionOfficerPerson',
                'dataProtectionOfficerDeputyPersons',
                'assessorPerson',
                'assessorDeputyPersons',
            ],
        ];
    }
}
