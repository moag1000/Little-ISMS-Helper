<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\AuditFinding;
use App\Entity\Control;
use App\Entity\CorrectiveAction;
use App\Entity\Person;
use App\Entity\User;
use App\Enum\CorrectiveActionStatus;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use App\Form\SectionMapInterface;
use App\Form\Type\OwnerUserType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class CorrectiveActionType extends AbstractType implements SectionMapInterface
{
    public static function getSectionMap(): array
    {
        return [
            'overview'       => ['finding', 'title', 'description', 'actionType', 'status'],
            'root_cause'     => ['rootCauseAnalysis', 'relatedControls'],
            'action_plan'    => ['responsiblePersonUser', 'responsiblePerson', 'responsibleDeputyPersons', 'plannedCompletionDate', 'actualCompletionDate'],
            'verification'   => ['effectivenessReviewDate', 'effectivenessNotes', 'effectivenessEvidence'],
        ];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('finding', EntityType::class, [
                'label' => 'corrective_action.field.finding',
                'class' => AuditFinding::class,
                'choice_label' => fn (AuditFinding $f): string => ($f->getFindingNumber() ?? '#' . $f->getId()) . ' — ' . ($f->getTitle() ?? ''),
                'placeholder' => 'corrective_action.placeholder.finding',
                'required' => true,
                'disabled' => $options['finding_locked'],
            ])
            ->add('title', TextType::class, [
                'label' => 'corrective_action.field.title',
                'required' => true,
                'attr' => ['maxlength' => 255],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'corrective_action.field.description',
                'required' => true,
                'attr' => ['rows' => 4],
                'help' => 'corrective_action.help.description',
            ])
            ->add('rootCauseAnalysis', TextareaType::class, [
                'label' => 'corrective_action.field.root_cause_analysis',
                'required' => false,
                'attr' => ['rows' => 4],
                'help' => 'corrective_action.help.root_cause_analysis',
            ])
            // Multi-control linkage.
            // ISO 27001 Cl. 10.1 + A.8.15/A.8.16: a corrective action
            // routinely touches >1 control. Multiple-EntityType keeps
            // the user from silently dropping context.
            ->add('relatedControls', EntityType::class, [
                'label' => 'corrective_action.field.related_controls',
                'class' => Control::class,
                'choice_label' => fn (Control $c): string => ($c->getControlId() ?? '') . ' — ' . ($c->getName() ?? ''),
                'multiple' => true,
                'required' => false,
                'help' => 'corrective_action.help.related_controls',
            ])
            // ── Status field is READ-ONLY (Lifecycle-bypass fix) ──────────────
            // Owned by `corrective_action_lifecycle`. YAML 4-eyes on
            // `verify_effective`. Transitions via LifecycleService only.
            ->add('status', ChoiceType::class, [
                'label' => 'corrective_action.field.status',
                'help' => 'corrective_action.help.status_readonly',
                'choices' => [
                    'corrective_action.status.planned' => CorrectiveActionStatus::Planned->value,
                    'corrective_action.status.in_progress' => CorrectiveActionStatus::InProgress->value,
                    'corrective_action.status.completed' => CorrectiveActionStatus::Completed->value,
                    'corrective_action.status.verified_effective' => CorrectiveActionStatus::VerifiedEffective->value,
                    'corrective_action.status.verified_ineffective' => CorrectiveActionStatus::VerifiedIneffective->value,
                ],
                'choice_translation_domain' => 'audits',
                'required' => false,
                'disabled' => true,
                // mapped=false: entity status stays untouched regardless of POST value.
                // Status transitions are owned exclusively by LifecycleService.
                'mapped' => false,
            ])
            ->add('actionType', ChoiceType::class, [
                'label' => 'audits.field.action_type',
                'required' => false,
                'placeholder' => 'audits.placeholder.action_type',
                'choices' => [
                    'audits.action_type.corrective' => CorrectiveAction::ACTION_TYPE_CORRECTIVE,
                    'audits.action_type.preventive' => CorrectiveAction::ACTION_TYPE_PREVENTIVE,
                    'audits.action_type.improvement' => CorrectiveAction::ACTION_TYPE_IMPROVEMENT,
                ],
                'choice_translation_domain' => 'audits',
                'help' => 'audits.help.action_type',
            ])
            ->add('responsiblePersonUser', OwnerUserType::class, [
                'label' => 'corrective_action.field.responsible_person_user',
                'choice_label' => fn (User $u): string => $u->getFullName() . ' (' . $u->getEmail() . ')',
                'placeholder' => 'corrective_action.placeholder.responsible_person_user',
                'required' => false,
            ])
            ->add('responsiblePerson', EntityType::class, [
                'label' => 'corrective_action.field.responsible_person',
                'class' => Person::class,
                'choice_label' => 'fullName',
                'placeholder' => 'corrective_action.placeholder.responsible_person',
                'required' => false,
            ])
            ->add('responsibleDeputyPersons', EntityType::class, [
                'label' => 'corrective_action.field.responsible_deputy_persons',
                'class' => Person::class,
                'choice_label' => 'fullName',
                'multiple' => true,
                'required' => false,
            ])
            ->add('plannedCompletionDate', DateType::class, [
                'label' => 'corrective_action.field.planned_completion_date',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
            ])
            // @intentional-bind: S22 — written by the step that produces it, shown read-only (disabled fields are not submitted)
            ->add('actualCompletionDate', DateType::class, [
                'disabled' => true,
                'label' => 'corrective_action.field.actual_completion_date',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
                'help' => 'corrective_action.step_evidence.actual_completion_date',
            ])
            // @intentional-bind: S22 — written by the step that produces it, shown read-only (disabled fields are not submitted)
            ->add('effectivenessReviewDate', DateType::class, [
                'disabled' => true,
                'label' => 'corrective_action.field.effectiveness_review_date',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
                'help' => 'corrective_action.step_evidence.effectiveness_review_date',
            ])
            ->add('effectivenessNotes', TextareaType::class, [
                'label' => 'corrective_action.field.effectiveness_notes',
                'required' => false,
                'attr' => ['rows' => 3],
                'help' => 'corrective_action.help.effectiveness_notes',
            ])
            // Pflicht-Beleg der Wirksamkeitsbewertung. Form-required wird
            // server-side im Lifecycle-Service erzwungen; auf dem Form selbst bleibt
            // das Feld optional, damit Draft-States ohne Evidence speicherbar sind.
            ->add('effectivenessEvidence', TextareaType::class, [
                'label' => 'corrective_action.field.effectiveness_evidence',
                'required' => false,
                'attr' => ['rows' => 3],
                'help' => 'corrective_action.help.effectiveness_evidence',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => CorrectiveAction::class,
            'translation_domain' => 'audits',
            'finding_locked' => false,
            'constraints' => [
                new Callback([$this, 'validateResponsibleSlot']),
            ],
        ]);
        $resolver->setAllowedTypes('finding_locked', 'bool');
    }

    public function validateResponsibleSlot(?CorrectiveAction $entity, ExecutionContextInterface $context): void
    {
        if ($entity === null) {
            return;
        }
        if ($entity->getResponsiblePersonUser() === null && $entity->getResponsiblePerson() === null) {
            $context->buildViolation('audits.error.owner_required_user_or_person')
                ->atPath('responsiblePersonUser')
                ->addViolation();
        }

        // When the form is saved with a verified_* status, the
        // effectiveness evidence becomes mandatory (Cl. 10.1). The
        // LifecycleService also enforces this on programmatic transitions;
        // duplicating the guard at the form level makes the error visible
        // inline instead of as a 500.
        $verifyStatuses = [
            CorrectiveActionStatus::VerifiedEffective->value,
            CorrectiveActionStatus::VerifiedIneffective->value,
        ];
        if (in_array($entity->getStatus(), $verifyStatuses, true)) {
            $evidence = $entity->getEffectivenessEvidence();
            if ($evidence === null || trim($evidence) === '') {
                $context->buildViolation('corrective_action.error.evidence_required')
                    ->atPath('effectivenessEvidence')
                    ->addViolation();
            }
        }
    }
}
