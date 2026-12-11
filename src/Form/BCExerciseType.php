<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\BCExercise;
use App\Entity\Person;
use App\Entity\User;
use App\Entity\BusinessContinuityPlan;
use App\Enum\BCExerciseStatus;
use App\Form\Entry\EvidenceArtifactEntryType;
use App\Form\Util\DerivedField;
use App\Form\Type\OwnerUserType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

// SectionMap not applicable — templates (new.html.twig, edit.html.twig) pass
// their own 'sections' data directly to _auto_form, overriding any SectionMap.
// The templates also use a custom form_theme (bc_exercise/_bc_exercise_form_theme.html.twig)
// which overrides successCriteria/evidenceArtifacts field rendering.
final class BCExerciseType extends AbstractType implements SectionMapInterface
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // S12/S34, ISO 22301 8.5: once completed, the result fields (`#[FrozenInEndState]`) are read-only;
        // a manager corrects them with a reason (REST/MCP: X-Correction-Reason).
        foreach (['actualRtoAchieved', 'actualRpoAchieved', 'results', 'whatWentWell', 'areasForImprovement', 'findings', 'successRating'] as $field) {
            DerivedField::readOnlyWhen($builder, $field, static fn (BCExercise $e): ?array => $e->getStatus() === BCExerciseStatus::Completed->value
                ? ['bc_exercises.help.result_frozen_after_completion', []]
                : null);
        }

        $builder
            ->add('name', TextType::class, [
                'label' => 'bc_exercises.field.name',
                'help' => 'bc_exercises.help.name',
                'required' => true,
                'attr' => ['maxlength' => 255],
            ])
            ->add('exerciseType', ChoiceType::class, [
                'label' => 'bc_exercises.field.exercise_type',
                'help' => 'bc_exercises.help.exercise_type',
                'choices' => [
                    'bc_exercises.exercise_type.tabletop' => 'tabletop',
                    'bc_exercises.exercise_type.walkthrough' => 'walkthrough',
                    'bc_exercises.exercise_type.simulation' => 'simulation',
                    'bc_exercises.exercise_type.full_test' => 'full_test',
                    'bc_exercises.exercise_type.component_test' => 'component_test',
                ],
                'choice_translation_domain' => 'bc_exercises',
                'required' => true,
            ])
            ->add('description', TextareaType::class, [
                'label' => 'bc_exercises.field.description',
                'help' => 'bc_exercises.help.description',
                'required' => false,
                'attr' => ['rows' => 3],
            ])
            ->add('scope', TextareaType::class, [
                'label' => 'bc_exercises.field.scope',
                'help' => 'bc_exercises.help.scope',
                'required' => true,
                'attr' => ['rows' => 3],
            ])
            ->add('objectives', TextareaType::class, [
                'label' => 'bc_exercises.field.objectives',
                'help' => 'bc_exercises.help.objectives',
                'required' => true,
                'attr' => ['rows' => 4],
            ])
            ->add('scenario', TextareaType::class, [
                'label' => 'bc_exercises.field.scenario',
                'help' => 'bc_exercises.help.scenario',
                'required' => false,
                'attr' => ['rows' => 4],
            ])
            ->add('exerciseDate', DateType::class, [
                'input' => 'datetime_immutable',
                'label' => 'bc_exercises.field.exercise_date',
                'widget' => 'single_text',
                'required' => true,
            ])
            ->add('durationHours', IntegerType::class, [
                'label' => 'bc_exercises.field.duration_hours',
                'help' => 'bc_exercises.help.duration_hours',
                'required' => false,
                'attr' => ['min' => 1, 'max' => 168],
            ])
            // Typed participantPersons Multi-Select replaces
            // free-text participants textarea (kept read-only for legacy).
            ->add('participantPersons', EntityType::class, [
                'label' => 'bc_exercises.field.participant_persons',
                'help' => 'bc_exercises.help.participant_persons',
                'class' => Person::class,
                'choice_label' => fn (Person $p): string => $p->getFullName() ?? '',
                'multiple' => true,
                'expanded' => false,
                'required' => false,
                'attr' => ['data-controller' => 'tom-select'],
            ])
            ->add('participants', TextareaType::class, [
                'label' => 'bc_exercises.field.participants_legacy',
                'help' => 'bc_exercises.help.participants_legacy',
                'required' => false,
                'attr' => ['rows' => 3],
            ])
            // Facilitator: User or Person.
            ->add('facilitatorUser', OwnerUserType::class, [
                'label' => 'bc_exercises.field.facilitator_user',
                'choice_label' => fn (User $u): string => trim(($u->getFirstName() ?? '') . ' ' . ($u->getLastName() ?? '')) ?: ($u->getEmail() ?? ''),
                'placeholder' => 'bc_exercises.placeholder.facilitator_user',
                'required' => false,
            ])
            ->add('facilitatorPerson', EntityType::class, [
                'label' => 'bc_exercises.field.facilitator_person',
                'help' => 'bc_exercises.help.facilitator_person',
                'class' => Person::class,
                'choice_label' => fn (Person $p): string => $p->getFullName() ?? '',
                'placeholder' => 'bc_exercises.placeholder.facilitator_person',
                'required' => false,
            ])
            ->add('exerciseLeaderUser', OwnerUserType::class, [
                'label' => 'bc_exercises.field.exercise_leader_user',
                'help' => 'bc_exercises.help.exercise_leader_user',
                'choice_label' => fn (User $u): string => trim(($u->getFirstName() ?? '') . ' ' . ($u->getLastName() ?? '')) ?: ($u->getEmail() ?? ''),
                'placeholder' => 'bc_exercises.placeholder.exercise_leader_user',
                'required' => false,
            ])
            ->add('exerciseLeaderPerson', EntityType::class, [
                'label' => 'bc_exercises.field.exercise_leader_person',
                'help' => 'bc_exercises.help.exercise_leader_person',
                'class' => Person::class,
                'choice_label' => fn (Person $p): string => $p->getFullName() ?? '',
                'placeholder' => 'bc_exercises.placeholder.exercise_leader_person',
                'required' => false,
            ])
            // Typed observerPersons Multi-Select.
            ->add('observerPersons', EntityType::class, [
                'label' => 'bc_exercises.field.observer_persons',
                'help' => 'bc_exercises.help.observer_persons',
                'class' => Person::class,
                'choice_label' => fn (Person $p): string => $p->getFullName() ?? '',
                'multiple' => true,
                'expanded' => false,
                'required' => false,
                'attr' => ['data-controller' => 'tom-select'],
            ])
            ->add('observers', TextareaType::class, [
                'label' => 'bc_exercises.field.observers_legacy',
                'help' => 'bc_exercises.help.observers_legacy',
                'required' => false,
                'attr' => ['rows' => 2],
            ])
            // ── Status field is READ-ONLY (Lifecycle-bypass fix, ) ──
            // Owned by `bc_exercise_lifecycle`. ISO 22301 Cl. 8.5 — 4-eyes
            // auf `complete` (Audit-Evidenz). Transitions via LifecycleService.
            ->add('status', ChoiceType::class, [
                'label' => 'bc_exercises.field.status',
                'help' => 'bc_exercises.help.status_readonly',
                'choices' => [
                    'bc_exercises.status.planned' => 'planned',
                    'bc_exercises.status.in_progress' => 'in_progress',
                    'bc_exercises.status.completed' => 'completed',
                    'bc_exercises.status.cancelled' => 'cancelled',
                ],
                'choice_translation_domain' => 'bc_exercises',
                'required' => false,
                'disabled' => true,
                // mapped=false: entity status stays untouched regardless of POST value.
                // Status transitions are owned exclusively by LifecycleService.
                'mapped' => false,
            ])
            ->add('results', TextareaType::class, [
                'label' => 'bc_exercises.field.results',
                'help' => 'bc_exercises.help.results',
                'required' => false,
                'attr' => ['rows' => 4],
            ])
            ->add('whatWentWell', TextareaType::class, [
                'label' => 'bc_exercises.field.what_went_well',
                'help' => 'bc_exercises.help.what_went_well',
                'required' => false,
                'attr' => ['rows' => 3],
            ])
            ->add('areasForImprovement', TextareaType::class, [
                'label' => 'bc_exercises.field.areas_for_improvement',
                'help' => 'bc_exercises.help.areas_for_improvement',
                'required' => false,
                'attr' => ['rows' => 3],
            ])
            ->add('findings', TextareaType::class, [
                'label' => 'bc_exercises.field.findings',
                'help' => 'bc_exercises.help.findings',
                'required' => false,
                'attr' => ['rows' => 3],
            ])
            ->add('actionItems', TextareaType::class, [
                'label' => 'bc_exercises.field.action_items',
                'help' => 'bc_exercises.help.action_items',
                'required' => false,
                'attr' => ['rows' => 4],
            ])
            ->add('lessonsLearned', TextareaType::class, [
                'label' => 'bc_exercises.field.lessons_learned',
                'help' => 'bc_exercises.help.lessons_learned',
                'required' => false,
                'attr' => ['rows' => 4],
            ])
            ->add('planUpdatesRequired', TextareaType::class, [
                'label' => 'bc_exercises.field.plan_updates_required',
                'help' => 'bc_exercises.help.plan_updates_required',
                'required' => false,
                'attr' => ['rows' => 3],
            ])
            ->add('successRating', IntegerType::class, [
                'label' => 'bc_exercises.field.success_rating',
                'help' => 'bc_exercises.help.success_rating',
                'required' => false,
                'attr' => ['min' => 1, 'max' => 5],
            ])
            // @intentional-bind: S12 — derived (BCExercise::deriveReportCompleted), shown read-only
            ->add('reportCompleted', CheckboxType::class, [
                'label' => 'bc_exercises.field.report_completed',
                'help' => 'bc_exercises.help.report_completed_derived',
                'required' => false,
                'disabled' => true,
            ])
            ->add('reportDate', DateType::class, [
                'input' => 'datetime_immutable',
                'label' => 'bc_exercises.field.report_date',
                'help' => 'bc_exercises.help.report_date',
                'widget' => 'single_text',
                'required' => false,
            ])
            // S5 Bucket 5 (item 5.3) — proper FormType wraps the Stimulus
            // JsonBuilder. Shape-normalisation moved into
            // `SuccessCriteriaShapeTransformer` so call-sites no longer have
            // to know about the legacy flat map vs rich list shapes (ISO
            // 22301 §8.6 c). The visual builder stays (UX win), but is now
            // behind a real FormType.
            ->add('successCriteria', BcExerciseSuccessCriteriaType::class, [
                'label' => 'bc_exercises.field.success_criteria',
                'required' => false,
                'help' => 'bc_exercises.help.success_criteria_json',
            ])
            ->add('actualRtoAchieved', NumberType::class, [
                'label' => 'bc_exercises.field.actual_rto_achieved',
                'required' => false,
                'scale' => 2,
                'attr' => ['step' => '0.01', 'min' => '0'],
                'help' => 'bc_exercises.help.actual_rto_achieved',
            ])
            ->add('actualRpoAchieved', NumberType::class, [
                'label' => 'bc_exercises.field.actual_rpo_achieved',
                'required' => false,
                'scale' => 2,
                'attr' => ['step' => '0.01', 'min' => '0'],
                'help' => 'bc_exercises.help.actual_rpo_achieved',
            ])
            ->add('testedPlans', EntityType::class, [
                'class' => BusinessContinuityPlan::class,
                'choice_label' => 'name',
                'multiple' => true,
                'expanded' => false,
                'required' => false,
                'label' => 'bc_exercises.field.bc_plans_tested',
                'help' => 'bc_exercises.help.bc_plans_tested',
                'attr' => [
                    'data-controller' => 'tom-select',
                ],
            ])
            // S5 Bucket 5 — structured per-row evidence artifacts.
            // Shape: {type, name, url, capturedAt}. Legacy keys
            // (reference, description) survive on round-trip via
            // data_class=null PropertyAccess merging.
            ->add('evidenceArtifacts', CollectionType::class, [
                'label' => 'bc_exercises.field.evidence_artifacts',
                'required' => false,
                'entry_type' => EvidenceArtifactEntryType::class,
                'entry_options' => ['label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'prototype' => true,
                'prototype_name' => '__evidence_index__',
                'attr' => [
                    'class' => 'fa-collection fa-collection--evidence',
                    'data-collection-prototype-name' => '__evidence_index__',
                ],
                'help' => 'bc_exercises.help.evidence_artifacts',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => BCExercise::class,
            'translation_domain' => 'bc_exercises',
            'constraints' => [
                // ISO 22301 Cl. 8.5 — every BC-exercise needs a named
                // facilitator. Pattern A dual-state means EITHER
                // facilitatorUser OR facilitatorPerson must be set.
                // Implemented via the validateFacilitatorSlot callback below.
                new Callback([$this, 'validateFacilitatorSlot']),
            ],
        ]);
    }

    public function validateFacilitatorSlot(?BCExercise $entity, ExecutionContextInterface $context): void
    {
        if ($entity === null) {
            return;
        }
        if ($entity->getFacilitatorUser() === null && $entity->getFacilitatorPerson() === null) {
            $context->buildViolation('bc_exercises.error.facilitator_required_user_or_person')
                ->atPath('facilitatorUser')
                ->addViolation();
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public static function getSectionMap(): array
    {
        return [
            'overview'        => ['name', 'exerciseType', 'description', 'status'],
            'exercise_scope'  => ['scope', 'objectives', 'scenario'],
            'schedule'        => ['exerciseDate', 'durationHours'],
            'team'            => ['participantPersons', 'participants', 'facilitatorUser', 'facilitatorPerson', 'exerciseLeaderUser', 'exerciseLeaderPerson', 'observerPersons', 'observers'],
            'results'         => ['results', 'successCriteria', 'successRating', 'actualRtoAchieved', 'actualRpoAchieved', 'whatWentWell', 'areasForImprovement'],
            'lessons_learned' => ['findings', 'actionItems', 'lessonsLearned', 'planUpdatesRequired'],
            'references'      => ['testedPlans', 'evidenceArtifacts'],
            'review'          => ['reportCompleted', 'reportDate'],
        ];
    }
}
