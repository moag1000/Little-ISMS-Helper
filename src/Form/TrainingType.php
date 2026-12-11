<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\ComplianceFramework;
use App\Entity\Training;
use App\Entity\Control;
use App\Entity\ComplianceRequirement;
use App\Entity\User;
use App\Entity\Person;
use App\Form\Trait\OwnerPickerFormTrait;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use App\Form\SectionMapInterface;
use App\Form\Util\LegacyFreeTextField;
use App\Form\Type\OwnerUserType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\All;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class TrainingType extends AbstractType implements SectionMapInterface
{
    use OwnerPickerFormTrait;

    public static function getSectionMap(): array
    {
        return [
            'overview'     => ['title', 'description', 'trainingType', 'deliveryMethod'],
            'schedule'     => ['scheduledDate', 'durationMinutes', 'completionDate', 'recurrenceMonths'],
            // AttendeeCount no longer in form
            // (derived from participantUsers / TrainingParticipation Collection).
            'audience'     => ['targetAudience', 'participantUsers', 'participants'],
            'team'         => ['trainerUser', 'trainerPerson', 'trainerDeputyPersons'],
            'verification' => ['status', 'mandatory', 'coveredControls', 'complianceRequirements'],
            // MaterialFiles (File-Upload) replaces
            // the verbose Freitext `materials` textarea on the canonical data path.
            // Legacy `materials` field is kept read-only for migration display.
            'resources'    => ['materialFiles', 'materials', 'feedback'],
        ];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // P5: the old participant text only while filled; participants are users/participations.
        LegacyFreeTextField::hideWhenEmpty($builder, 'participants');
        $builder
            ->add('title', TextType::class, [
                'label' => 'training.field.title',
                'attr' => [
                    'placeholder' => 'training.placeholder.title',
                ],
                'constraints' => [
                    new NotBlank(message: 'training.validation.title_required'),
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'training.field.description',
                'required' => false,
                'attr' => [
                    'rows' => 4,
                    'placeholder' => 'training.placeholder.description',
                ],
            ])
            ->add('trainingType', ChoiceType::class, [
                'label' => 'training.field.training_type',
                'choices' => [
                    'training.types.security_awareness' => 'security_awareness',
                    'training.types.technical' => 'technical',
                    'training.types.compliance' => 'compliance',
                    'training.types.emergency_drill' => 'emergency_drill',
                    'training.types.phishing_simulation' => 'phishing_simulation',
                    'training.types.data_protection' => 'data_protection',
                    'training.types.cyber_security' => 'cyber_security',
                    'training.types.other' => 'other',
                ],
                'constraints' => [
                    new NotBlank(),
                ],
                'choice_translation_domain' => 'training',
            ])
            ->add('deliveryMethod', ChoiceType::class, [
                'label' => 'training.field.delivery_method',
                'choices' => [
                    'training.delivery_methods.in_person' => 'in_person',
                    'training.delivery_methods.online_live' => 'online_live',
                    'training.delivery_methods.e_learning' => 'e_learning',
                    'training.delivery_methods.hybrid' => 'hybrid',
                    'training.delivery_methods.workshop' => 'workshop',
                ],
                'choice_translation_domain' => 'training',
            ])
            ->add('scheduledDate', DateType::class, [
                'input' => 'datetime_immutable',
                'label' => 'training.field.scheduled_date',
                'widget' => 'single_text',
                'constraints' => [
                    new NotBlank(message: 'training.validation.date_required'),
                ],
            ])
            ->add('durationMinutes', IntegerType::class, [
                'label' => 'training.field.duration',
                'required' => false,
                'attr' => [
                    'min' => 15,
                    'placeholder' => 'training.placeholder.duration',
                ],
                'constraints' => [
                    new Range(min: 15, max: 480),
                ],
                'help' => 'training.help.duration',
            ])
            ->add('targetAudience', TextType::class, [
                'label' => 'training.field.target_audience',
                'required' => false,
                'attr' => [
                    'placeholder' => 'training.placeholder.target_audience',
                ],
                'help' => 'training.help.target_audience',
            ])
            // Structured participantUsers Multi-Select.
            // Persisting flows through TrainingController which creates
            // TrainingParticipation rows on save (status=pending,
            // assignmentSource=manual:edit_form). Legacy `participants`
            // textarea kept read-only for migration data.
            ->add('participantUsers', OwnerUserType::class, [
                'label' => 'training.field.participant_users',
                'choice_label' => fn (User $u): string => $u->getFullName() . ' (' . $u->getEmail() . ')',
                'multiple' => true,
                'expanded' => false,
                'required' => false,
                'mapped' => true,
                'by_reference' => false,
                'attr' => [
                    'data-controller' => 'tom-select',
                ],
                'help' => 'training.help.participant_users',
            ])
            ->add('participants', TextareaType::class, [
                'label' => 'training.field.participants_legacy',
                'required' => false,
                'attr' => [
                    'rows' => 3,
                    'placeholder' => 'training.placeholder.participants',
                ],
                'help' => 'training.help.participants_legacy',
            ])
            // AttendeeCount derived from participants Collection.
            // The integer form field has been removed — the count is now computed
            // from {@see Training::getParticipations()} (count of TrainingParticipation
            // rows). The legacy stored column survives in the entity for backfill
            // backwards compatibility but is no longer user-editable.
            // ── Status field is READ-ONLY (Lifecycle-bypass fix, ) ──
            // Owned by `training_lifecycle`. Transitions via
            // LifecycleService::transition() only.
            ->add('status', ChoiceType::class, [
                'label' => 'training.field.status',
                'help' => 'training.help.status_readonly',
                'choices' => [
                    'training.statuses.planned' => 'planned',
                    'training.statuses.scheduled' => 'scheduled',
                    'training.statuses.in_progress' => 'in_progress',
                    'training.statuses.completed' => 'completed',
                    'training.statuses.cancelled' => 'cancelled',
                ],
                'required' => false,
                'disabled' => true,
                // mapped=false: entity status stays untouched regardless of POST value.
                // Status transitions are owned exclusively by LifecycleService.
                'mapped' => false,
                'choice_translation_domain' => 'training',
            ])
            ->add('mandatory', ChoiceType::class, [
                'label' => 'training.field.mandatory',
                'choices' => [
                    'common.yes' => true,
                    'common.no' => false,
                ],
                'expanded' => true,
                'choice_translation_domain' => 'messages',
            ])
            ->add('coveredControls', EntityType::class, [
                'label' => 'training.field.covered_controls',
                'class' => Control::class,
                'choice_label' => fn (Control $control): string => $control->getControlId() . ' - ' . $control->getName(),
                'multiple' => true,
                'required' => false,
                'attr' => [
                    'size' => 5,
                    'data-controller' => 'tom-select',
                ],
                'help' => 'training.help.covered_controls',
            ])
            ->add('complianceRequirements', EntityType::class, [
                'label' => 'training.field.compliance_requirements',
                'class' => ComplianceRequirement::class,
                'choice_label' => function (ComplianceRequirement $complianceRequirement): string {
                    $framework = $complianceRequirement->getFramework();
                    $frameworkName = $framework instanceof ComplianceFramework ? $framework->getName() : 'N/A';
                    return $frameworkName . ' - ' . $complianceRequirement->getRequirementId() . ': ' . $complianceRequirement->getTitle();
                },
                'multiple' => true,
                'required' => false,
                'attr' => [
                    'data-controller' => 'tom-select',
                ],
                'help' => 'training.help.compliance_requirements',
            ])
            // File-Upload statt Freitext-Pfade.
            // Multi-file upload widget. Files are validated via
            // FileUploadSecurityService inside the controller, moved to
            // var/uploads/training-materials/ (ProtectedUploads) and tracked as JSON metadata
            // in Training.materialFiles. The 'mapped' => false flag keeps the
            // form clean of Doctrine concerns — the controller is responsible
            // for invoking ->addMaterialFile() after a successful upload.
            ->add('materialFiles', FileType::class, [
                'label' => 'training.field.material_files',
                'required' => false,
                'mapped' => false,
                'multiple' => true,
                'help' => 'training.help.material_files',
                'attr' => [
                    'accept' => '.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.jpg,.jpeg,.png,.gif,.webp,.zip,.7z',
                    'multiple' => 'multiple',
                ],
                'constraints' => [
                    new All(constraints: [
                        new File(
                            maxSize: '10M',
                            mimeTypes: [
                                'application/pdf',
                                'application/msword',
                                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                                'application/vnd.ms-excel',
                                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                                'application/vnd.ms-powerpoint',
                                'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                                'text/plain',
                                'text/csv',
                                'image/jpeg',
                                'image/png',
                                'image/gif',
                                'image/webp',
                                'application/zip',
                                'application/x-zip-compressed',
                                'application/x-7z-compressed',
                            ],
                            mimeTypesMessage: 'file_upload.validation.mime_type_invalid',
                            maxSizeMessage: 'file_upload.validation.max_size_exceeded',
                        ),
                    ]),
                ],
            ])
            // Legacy free-text retained as
            // read-only migration display. New content MUST land in
            // `materialFiles` above.
            ->add('materials', TextareaType::class, [
                'label' => 'training.field.materials_legacy',
                'required' => false,
                'disabled' => true,
                'attr' => [
                    'rows' => 3,
                    'readonly' => true,
                ],
                'help' => 'training.help.materials_legacy',
            ])
            ->add('feedback', TextareaType::class, [
                'label' => 'training.field.feedback',
                'required' => false,
                'attr' => [
                    'rows' => 4,
                ],
                'help' => 'training.help.feedback',
            ])
            // @intentional-bind: S22 — written by the step that produces it, shown read-only (disabled fields are not submitted)
            ->add('completionDate', DateType::class, [
                'input' => 'datetime_immutable',
                'disabled' => true,
                'label' => 'training.field.completion_date',
                'widget' => 'single_text',
                'required' => false,
                'help' => 'training.step_evidence.completion_date',
            ])
            // Awareness recurrence
            // (ISO 27001 A.6.3). NULL = one-off, integer >=1 = months cadence
            // the trainer is reminded on My Day / digest (TrainingRefreshSource).
            ->add('recurrenceMonths', IntegerType::class, [
                'label' => 'training.field.recurrence_months',
                'required' => false,
                'attr' => [
                    'min' => 1,
                    'max' => 60,
                    'step' => 1,
                    'placeholder' => 'training.placeholder.recurrence_months',
                ],
                'help' => 'training.help.recurrence_months',
            ]);

        // Trainer compound slot. Replaces the inline
        // 4-field block (trainerUser + trainerPerson + trainerDeputyPersons
        // + trainer legacy text). Legacy free-text `trainer` is preserved
        // as read-only Migration-Hint when populated.
        $this->addOwnerPicker($builder, [
            'translation_prefix' => 'training',
            'user_field'         => 'trainerUser',
            'person_field'       => 'trainerPerson',
            'deputies_field'     => 'trainerDeputyPersons',
            'user_label'         => 'training.field.trainer',
            'person_label'       => 'training.field.trainer_person',
            'deputies_label'     => 'training.field.trainer_deputy_persons',
            'user_placeholder'   => 'training.placeholder.trainer_user',
            'person_placeholder' => 'training.placeholder.trainer_person',
            'user_help'          => 'training.help.trainer_user',
            'person_help'        => 'training.help.trainer_person',
            'deputies_help'      => 'training.help.trainer_deputy_persons',
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Training::class,
            'translation_domain' => 'training',
            'constraints' => [
                new Callback([$this, 'validateTrainerSlot']),
            ],
        ]);
    }

    public function validateTrainerSlot(?Training $entity, ExecutionContextInterface $context): void
    {
        if ($entity === null) {
            return;
        }
        if ($entity->getTrainerUser() === null && $entity->getTrainerPerson() === null) {
            $context->buildViolation('training.error.owner_required_user_or_person')
                ->atPath('trainerUser')
                ->addViolation();
        }
    }
}
