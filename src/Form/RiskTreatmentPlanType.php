<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Control;
use App\Entity\Person;
use App\Entity\Risk;
use App\Entity\RiskTreatmentPlan;
use App\Entity\User;
use Doctrine\ORM\PersistentCollection;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use App\Form\SectionMapInterface;
use App\Form\Util\DerivedField;
use App\Form\Util\ReadOnlyField;
use App\Security\Voter\RiskVoter;
use App\Form\Type\OwnerUserType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class RiskTreatmentPlanType extends AbstractType implements SectionMapInterface
{
    public function __construct(
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public static function getSectionMap(): array
    {
        return [
            'overview'        => ['risk', 'title', 'description'],
            'treatment_option' => ['status', 'priority', 'completionPercentage'],
            'details'         => ['startDate', 'targetCompletionDate', 'actualCompletionDate', 'budget'],
            'responsibility'  => ['responsiblePersonUser', 'responsiblePerson', 'responsibleDeputyPersons'],
            'controls'        => ['controls'],
            'residual_risk'   => ['implementationNotes'],
        ];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('risk', EntityType::class, [
                'label' => 'risk_treatment_plan.field.risk',
                'class' => Risk::class,
                'choice_label' => 'title',
                'placeholder' => 'risk_treatment_plan.placeholder.risk',
                'required' => true,
                                'help' => 'risk_treatment_plan.help.risk',
                'constraints' => [
                    new Assert\NotNull(message: 'risk_treatment_plan.validation.risk_required')
                ],
                'choice_translation_domain' => 'risk',
            ])
            ->add('title', TextType::class, [
                'label' => 'risk_treatment_plan.field.title',
                'required' => true,
                'attr' => [
                    'maxlength' => 255,
                    'placeholder' => 'risk_treatment_plan.placeholder.title'
                ],
                'constraints' => [
                    new Assert\NotBlank(message: 'risk_treatment_plan.validation.title_required'),
                    new Assert\Length(max: 255, maxMessage: 'risk_treatment_plan.validation.title_max_length')
                ]
            ])
            ->add('description', TextareaType::class, [
                'label' => 'risk_treatment_plan.field.description',
                'required' => true,
                'attr' => [
                    'rows' => 4,
                    'placeholder' => 'risk_treatment_plan.placeholder.description'
                ],
                'help' => 'risk_treatment_plan.help.description',
                'constraints' => [
                    new Assert\NotBlank(message: 'risk_treatment_plan.validation.description_required')
                ]
            ])
            // ── Status field is READ-ONLY (Lifecycle-bypass fix, ) ──
            // Owned by `risk_treatment_plan_lifecycle`. ISO 27001 Cl. 6.1.3
            // 4-eyes auf `complete`. Transitions via LifecycleService only.
            ->add('status', ChoiceType::class, [
                'label' => 'risk_treatment_plan.field.status',
                'help' => 'risk_treatment_plan.help.status_readonly',
                'choices' => [
                    'risk_treatment_plan.status.planned' => 'planned',
                    'risk_treatment_plan.status.in_progress' => 'in_progress',
                    'risk_treatment_plan.status.completed' => 'completed',
                    'risk_treatment_plan.status.cancelled' => 'cancelled',
                    'risk_treatment_plan.status.on_hold' => 'on_hold',
                ],
                'required' => false,
                'disabled' => true,
                // mapped=false: entity status stays untouched regardless of POST value.
                // Status transitions are owned exclusively by LifecycleService.
                'mapped' => false,
                'choice_translation_domain' => 'risk_treatment_plan',
            ])
            ->add('priority', ChoiceType::class, [
                'label' => 'risk_treatment_plan.field.priority',
                'choices' => [
                    'risk_treatment_plan.priority.low' => 'low',
                    'risk_treatment_plan.priority.medium' => 'medium',
                    'risk_treatment_plan.priority.high' => 'high',
                    'risk_treatment_plan.priority.critical' => 'critical',
                ],
                'required' => true,
                                'help' => 'risk_treatment_plan.help.priority',
                    'choice_translation_domain' => 'risk_treatment_plan',
            ])
            ->add('startDate', DateType::class, [
                'input' => 'datetime_immutable',
                'label' => 'risk_treatment_plan.field.start_date',
                'widget' => 'single_text',
                'required' => false,
                                'help' => 'risk_treatment_plan.help.start_date'
            ])
            ->add('targetCompletionDate', DateType::class, [
                'input' => 'datetime_immutable',
                'label' => 'risk_treatment_plan.field.target_completion_date',
                'widget' => 'single_text',
                'required' => true,
                'constraints' => [
                    new Assert\NotNull(message: 'risk_treatment_plan.validation.target_completion_date_required')
                ]
            ])
            ->add('actualCompletionDate', DateType::class, [
                'input' => 'datetime_immutable',
                'label' => 'risk_treatment_plan.field.actual_completion_date',
                'widget' => 'single_text',
                'required' => false,
                                'help' => 'risk_treatment_plan.help.actual_completion_date'
            ])
            ->add('budget', NumberType::class, [
                'label' => 'risk_treatment_plan.field.budget',
                'required' => false,
                'attr' => [
                    'step' => '0.01',
                    'min' => '0',
                    'placeholder' => '0.00'
                ],
                'help' => 'risk_treatment_plan.help.budget',
                'constraints' => [
                    new Assert\PositiveOrZero(message: 'risk_treatment_plan.validation.budget_positive')
                ]
            ])
            ->add('responsiblePersonUser', OwnerUserType::class, [
                'label' => 'risk_treatment_plan.field.responsible_person_user',
                'choice_label' => fn (User $user): string => $user->getFullName() . ' (' . $user->getEmail() . ')',
                'placeholder' => 'risk_treatment_plan.placeholder.responsible_person_user',
                'required' => false,
                                'help' => 'risk_treatment_plan.help.responsible_person_user'
            ])
            ->add('responsiblePerson', EntityType::class, [
                'label' => 'risk_treatment_plan.field.responsible_person',
                'class' => Person::class,
                'choice_label' => 'fullName',
                'placeholder' => 'risk_treatment_plan.placeholder.responsible_person',
                'required' => false,
                                'help' => 'risk_treatment_plan.help.responsible_person'
            ])
            ->add('responsibleDeputyPersons', EntityType::class, [
                'label' => 'risk_treatment_plan.field.responsible_deputy_persons',
                'class' => Person::class,
                'choice_label' => 'fullName',
                'multiple' => true,
                'required' => false,
                                'help' => 'risk_treatment_plan.help.responsible_deputy_persons'
            ])
            ->add('controls', EntityType::class, [
                'label' => 'risk_treatment_plan.field.controls',
                'class' => Control::class,
                'choice_label' => fn (Control $control): string => $control->getControlId() . ': ' . $control->getName(),
                'multiple' => true,
                'required' => false,
                // One list with the risk (P5): writes go through addControl()/removeControl().
                'by_reference' => false,
                'attr' => [
                    'size' => 8
                ],
                'help' => 'risk_treatment_plan.help.controls'
            ])
            ->add('completionPercentage', IntegerType::class, [
                'label' => 'risk_treatment_plan.field.completion_percentage',
                'required' => true,
                'attr' => [
                    'min' => 0,
                    'max' => 100,
                    'placeholder' => '0-100'
                ],
                'help' => 'risk_treatment_plan.help.completion_percentage',
                'constraints' => [
                    new Assert\Range(notInRangeMessage: 'risk_treatment_plan.validation.completion_percentage_range', min: 0, max: 100)
                ]
            ])
            ->add('implementationNotes', TextareaType::class, [
                'label' => 'risk_treatment_plan.field.implementation_notes',
                'required' => false,
                'attr' => [
                    'rows' => 5,
                    'placeholder' => 'risk_treatment_plan.placeholder.implementation_notes'
                ],
                'help' => 'risk_treatment_plan.help.implementation_notes'
            ])
        ;
        // P5: with controls the progress is their implementation share (suggestion
        // "Fortschritt aus Maßnahmen"), so the field is read-only.
        DerivedField::readOnlyWhen($builder, 'completionPercentage', static fn (RiskTreatmentPlan $plan): ?array =>
            $plan->getControls()->count() > 0
                ? ['risk_treatment_plan.help.completion_derived', ['%count%' => $plan->getControls()->count()]]
                : null);

        // S22 (H2): the plan's controls ARE the risk's controls (P5). Whoever may not edit
        // the risk (RiskVoter: manager, risk.edit or the risk owner) does not change them
        // through the plan either — shown read-only, and refused when the risk is chosen anew.
        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event): void {
            $plan = $event->getData();
            $risk = $plan instanceof RiskTreatmentPlan ? $plan->getRisk() : null;
            if ($risk !== null && !$this->authorization->isGranted(RiskVoter::EDIT, $risk)) {
                ReadOnlyField::apply($event->getForm(), 'controls', $this->translator->trans('risk_treatment_plan.help.controls_risk_owner', [], 'risk_treatment_plan'));
            }
        }, -50);
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $plan = $event->getData();
            $form = $event->getForm();
            $risk = $plan instanceof RiskTreatmentPlan ? $plan->getRisk() : null;
            if ($risk === null || !$form->has('controls') || !self::controlsChanged($risk)) {
                return;
            }
            if (!$this->authorization->isGranted(RiskVoter::EDIT, $risk)) {
                $form->get('controls')->addError(new FormError($this->translator->trans('risk_treatment_plan.error.controls_risk_owner', [], 'risk_treatment_plan')));
            }
        });
    }

    /** Whether the risk's stored control list differs from what the form left in it. */
    private static function controlsChanged(Risk $risk): bool
    {
        $controls = $risk->getControls();
        if (!$controls instanceof PersistentCollection || !$controls->isDirty()) {
            return false;
        }
        $ids = static function (array $list): array {
            $ids = array_map(static fn (Control $c): int => $c->getId() ?? spl_object_id($c), array_values($list));
            sort($ids);

            return $ids;
        };

        return $ids($controls->getSnapshot()) !== $ids($controls->toArray());
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => RiskTreatmentPlan::class,
            'translation_domain' => 'risk_treatment_plan',
            'constraints' => [
                new Callback([$this, 'validateResponsibleSlot']),
            ],
        ]);
    }

    public function validateResponsibleSlot(?RiskTreatmentPlan $entity, ExecutionContextInterface $context): void
    {
        if ($entity === null) {
            return;
        }
        if ($entity->getResponsiblePersonUser() === null && $entity->getResponsiblePerson() === null) {
            $context->buildViolation('risk_treatment_plan.error.owner_required_user_or_person')
                ->atPath('responsiblePersonUser')
                ->addViolation();
        }
    }
}
