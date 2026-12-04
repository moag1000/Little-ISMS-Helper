<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\AuditFinding;
use App\Entity\ComplianceRequirement;
use App\Entity\Control;
use App\Entity\InternalAudit;
use App\Entity\Person;
use App\Entity\User;
use App\Enum\AuditFindingStatus;
use App\Form\Trait\OwnerPickerFormTrait;
use App\Form\Type\JsonStructuredType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use App\Form\SectionMapInterface;
use App\Form\Type\OwnerUserType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class AuditFindingType extends AbstractType implements SectionMapInterface
{
    use OwnerPickerFormTrait;

    public static function getSectionMap(): array
    {
        return [
            'overview'         => ['audit', 'findingNumber', 'title', 'description'],
            'classification'   => ['type', 'severity', 'status', 'source', 'clauseReference'],
            'root_cause'       => ['evidence', 'relatedControls'],
            'corrective_action' => ['assignedTo', 'assignedPerson', 'assignedDeputyPersons', 'dueDate'],
            // CAPA Hybrid JSON fields (ISO 27001 Cl. 10.2 b) + d)).
            // `nonconformityDetails` carries the structured CAPA sub-schema
            // (rootCauseAnalysisMethod + correctiveActions[] + verification*)
            // and is rendered via the `_fa_capa_builder` Stimulus controller,
            // NOT a raw TextareaType — Gate 34 stays clean because the field
            // is wired as JsonStructuredType (data-transformer-bound).
            'nc_capa'          => ['nonconformityDetails', 'ncRootCauseSummary', 'ncCorrectionDueDate', 'ncVerifiedAt', 'ncVerifiedBy'],
            'verification'     => ['reportedByPerson', 'reportedByDeputyPersons', 'linkedRequirements'],
        ];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // When invoked with `audit_locked: true` (pre-linked from audit show-page),
        // render the audit field as disabled so the parent audit is locked and cannot
        // be changed by the user. `mapped: false` on the disabled variant keeps the
        // EntityType out of the form-data bind path; the controller pre-sets the entity
        // on the AuditFinding before form-binding, so the relation is still persisted.
        $auditLocked = $options['audit_locked'] ?? false;

        if ($auditLocked) {
            $builder->add('audit', EntityType::class, [
                'label' => 'audit_finding.field.audit',
                'class' => InternalAudit::class,
                'choice_label' => fn (InternalAudit $a): string => ($a->getAuditNumber() ?? '') . ' — ' . ($a->getTitle() ?? ''),
                'placeholder' => 'audit_finding.placeholder.audit',
                'required' => false,
                'help' => 'audit_finding.help.audit_locked',
                'disabled' => true,
                'mapped' => false,
            ]);
        } else {
            $builder->add('audit', EntityType::class, [
                'label' => 'audit_finding.field.audit',
                'class' => InternalAudit::class,
                'choice_label' => fn (InternalAudit $a): string => ($a->getAuditNumber() ?? '') . ' — ' . ($a->getTitle() ?? ''),
                'placeholder' => 'audit_finding.placeholder.audit_none',
                'required' => false,
                'help' => 'audit_finding.help.audit',
            ]);
        }

        $builder
            ->add('findingNumber', TextType::class, [
                'label' => 'audit_finding.field.finding_number',
                'required' => true,
                'attr' => ['maxlength' => 50, 'placeholder' => 'audit_finding.placeholder.finding_number'],
                'help' => 'audit_finding.help.finding_number',
            ])
            ->add('title', TextType::class, [
                'label' => 'audit_finding.field.title',
                'required' => true,
                'attr' => ['maxlength' => 255],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'audit_finding.field.description',
                'required' => true,
                'attr' => ['rows' => 5],
                'help' => 'audit_finding.help.description',
            ])
            ->add('type', ChoiceType::class, [
                'label' => 'audit_finding.field.type',
                'choices' => [
                    'audit_finding.type.major_nc' => AuditFinding::TYPE_MAJOR_NC,
                    'audit_finding.type.minor_nc' => AuditFinding::TYPE_MINOR_NC,
                    'audit_finding.type.observation' => AuditFinding::TYPE_OBSERVATION,
                    'audit_finding.type.opportunity' => AuditFinding::TYPE_OPPORTUNITY,
                ],
                'choice_translation_domain' => 'audits',
                'required' => true,
                'help' => 'audit_finding.help.type',
            ])
            ->add('severity', ChoiceType::class, [
                'label' => 'audit_finding.field.severity',
                'choices' => [
                    'audit_finding.severity.critical' => AuditFinding::SEVERITY_CRITICAL,
                    'audit_finding.severity.high' => AuditFinding::SEVERITY_HIGH,
                    'audit_finding.severity.medium' => AuditFinding::SEVERITY_MEDIUM,
                    'audit_finding.severity.low' => AuditFinding::SEVERITY_LOW,
                ],
                'choice_translation_domain' => 'audits',
                'required' => true,
                'help' => 'audit_finding.help.severity',
            ])
            // ── Status field is READ-ONLY (Lifecycle-bypass fix) ──────────────
            // Owned by `audit_finding_lifecycle`. Transitions via
            // LifecycleService::transition() only.
            ->add('status', ChoiceType::class, [
                'label' => 'audit_finding.field.status',
                'help' => 'audit_finding.help.status_readonly',
                'choices' => [
                    'audit_finding.status.open' => AuditFindingStatus::Open->value,
                    'audit_finding.status.in_progress' => AuditFindingStatus::InProgress->value,
                    'audit_finding.status.resolved' => AuditFindingStatus::Resolved->value,
                    'audit_finding.status.verified' => AuditFindingStatus::Verified->value,
                    'audit_finding.status.closed' => AuditFindingStatus::Closed->value,
                ],
                'choice_translation_domain' => 'audits',
                'required' => false,
                'disabled' => true,
                // mapped=false: entity status stays untouched regardless of POST value.
                // Status transitions are owned exclusively by LifecycleService.
                'mapped' => false,
            ])
            ->add('source', ChoiceType::class, [
                'label' => 'audits.field.finding_source',
                'required' => false,
                'placeholder' => 'audits.placeholder.finding_source',
                'choices' => [
                    'audits.finding_source.internal_audit' => 'internal_audit',
                    'audits.finding_source.external_audit' => 'external_audit',
                    'audits.finding_source.incident' => 'incident',
                    'audits.finding_source.review' => 'review',
                    'audits.finding_source.customer_complaint' => 'customer_complaint',
                    'audits.finding_source.management_review' => 'management_review',
                ],
                'choice_translation_domain' => 'audits',
                'help' => 'audits.help.finding_source',
            ])
            ->add('clauseReference', TextType::class, [
                'label' => 'audit_finding.field.clause_reference',
                'required' => false,
                'attr' => ['maxlength' => 100, 'placeholder' => 'audit_finding.placeholder.clause_reference'],
                'help' => 'audit_finding.help.clause_reference',
            ])
            ->add('evidence', TextareaType::class, [
                'label' => 'audit_finding.field.evidence',
                'required' => false,
                'attr' => ['rows' => 4],
                'help' => 'audit_finding.help.evidence',
            ])
            // Plural M:N — Findings can hit multiple controls (e.g. logging
            // finding A.8.15 + A.8.16).
            ->add('relatedControls', EntityType::class, [
                'label' => 'audit_finding.field.related_controls',
                'class' => Control::class,
                'choice_label' => fn (Control $c): string => ($c->getControlId() ?? '') . ' — ' . ($c->getName() ?? ''),
                'multiple' => true,
                'expanded' => false,
                'required' => false,
                'attr' => ['data-controller' => 'tom-select'],
                'help' => 'audit_finding.help.related_controls',
            ])
        ;

        // ── Assigned Owner cluster ───────────────────────────
        // Replaces assignedTo / assignedPerson / assignedDeputyPersons. The
        // separate "reportedByPerson" + "reportedByDeputyPersons" slot stays
        // hand-rolled below — it is a different governance role (Reporter,
        // not Owner), so it is not covered by the owner picker.
        $this->addOwnerPicker($builder, [
            'user_field'         => 'assignedTo',
            'person_field'       => 'assignedPerson',
            'deputies_field'     => 'assignedDeputyPersons',
            'translation_prefix' => 'audit_finding',
            'user_label'         => 'audit_finding.field.assigned_to',
            'user_placeholder'   => 'audit_finding.placeholder.assigned_to',
            'user_help'          => 'audit_finding.help.assigned_to',
            'person_label'       => 'audit_finding.field.assigned_person',
            'person_placeholder' => 'audit_finding.placeholder.assigned_person',
            'person_help'        => 'audit_finding.help.assigned_person',
            'deputies_label'     => 'audit_finding.field.assigned_deputy_persons',
            'deputies_help'      => 'audit_finding.help.assigned_deputy_persons',
        ]);

        $builder
            ->add('reportedByPerson', EntityType::class, [
                'label' => 'audit_finding.field.reported_by_person',
                'class' => Person::class,
                'choice_label' => fn (Person $p): string => $p->getFullName() ?? '',
                'placeholder' => 'audit_finding.placeholder.reported_by_person',
                'required' => false,
                'help' => 'audit_finding.help.reported_by_person',
            ])
            ->add('reportedByDeputyPersons', EntityType::class, [
                'label' => 'audit_finding.field.reported_by_deputy_persons',
                'class' => Person::class,
                'choice_label' => fn (Person $p): string => $p->getFullName() ?? '',
                'required' => false,
                'multiple' => true,
                'expanded' => false,
                'attr' => [
                    'data-controller' => 'tom-select',
                ],
                'help' => 'audit_finding.help.reported_by_deputy_persons',
            ])
            ->add('dueDate', DateType::class, [
                'label' => 'audit_finding.field.due_date',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
                'help' => 'audit_finding.help.due_date',
            ])
            ->add('linkedRequirements', EntityType::class, [
                'label' => 'audit_finding.field.linked_requirements',
                'class' => ComplianceRequirement::class,
                'choice_label' => fn (ComplianceRequirement $r): string => ($r->getRequirementId() ?? '') . ' — ' . ($r->getTitle() ?? ''),
                'required' => false,
                'multiple' => true,
                'expanded' => false,
                'by_reference' => false,
                'attr' => [
                    'data-controller' => 'tom-select',
                ],
                'help' => 'audit_finding.help.linked_requirements',
            ])
            // ── CAPA / NC details (ISO 27001 Cl. 10.2 b) + d)) ─────
            // Required for NC types but enforced server-side via validateNcSlot()
            // so non-NC finding types stay lean. Frontend `data-ui-show-if`
            // gating left to a future polish pass.
            ->add('ncRootCauseSummary', TextareaType::class, [
                'label' => 'audit_finding.field.nc_root_cause_summary',
                'required' => false,
                'attr' => ['rows' => 4, 'placeholder' => 'audit_finding.placeholder.nc_root_cause_summary'],
                'help' => 'audit_finding.help.nc_root_cause_summary',
            ])
            ->add('ncCorrectionDueDate', DateType::class, [
                'label' => 'audit_finding.field.nc_correction_due_date',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
                'help' => 'audit_finding.help.nc_correction_due_date',
            ])
            // @intentional-bind: S22 — written by the step that produces it, shown read-only (disabled fields are not submitted)
            ->add('ncVerifiedAt', DateTimeType::class, [
                'disabled' => true,
                'label' => 'audit_finding.field.nc_verified_at',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
                'help' => 'audit_finding.step_evidence.nc_verified_at',
            ])
            // @intentional-bind: S22 — written by the step that produces it, shown read-only (disabled fields are not submitted)
            ->add('ncVerifiedBy', OwnerUserType::class, [
                'disabled' => true,
                'label' => 'audit_finding.field.nc_verified_by',
                'choice_label' => fn (User $u): string => $u->getEmail() ?? (string) $u->getId(),
                'placeholder' => 'audit_finding.placeholder.nc_verified_by',
                'required' => false,
                'help' => 'audit_finding.step_evidence.nc_verified_by',
            ])
            // CAPA Hybrid JSON field. Wired via
            // JsonStructuredType (TextareaType parent w/ JsonArrayTransformer)
            // and rendered by `_fa_capa_builder` macro + Stimulus controller.
            // The form-theme override in
            // `templates/audit_finding/_audit_finding_form_theme.html.twig`
            // replaces the default textarea row with the structured builder.
            // @capa-builder: not a raw-JSON textarea — Gate 34 only catches
            //                 direct TextareaType::class usages, JsonStructured
            //                 carries an explicit JsonArrayTransformer.
            ->add('nonconformityDetails', JsonStructuredType::class, [
                'label' => 'audit_finding.field.nonconformity_details',
                'required' => false,
                'help' => 'audit_finding.help.nonconformity_details',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => AuditFinding::class,
            'translation_domain' => 'audits',
            'constraints' => [
                new Callback([$this, 'validateAssignedSlot']),
                new Callback([$this, 'validateNcSlot']),
            ],
            // When true the audit field is rendered read-only (pre-linked context).
            'audit_locked' => false,
        ]);
        $resolver->setAllowedTypes('audit_locked', 'bool');
    }

    public function validateAssignedSlot(?AuditFinding $entity, ExecutionContextInterface $context): void
    {
        if ($entity === null) {
            return;
        }
        if ($entity->getAssignedTo() === null && $entity->getAssignedPerson() === null) {
            $context->buildViolation('audits.error.owner_required_user_or_person')
                ->atPath('assignedTo')
                ->addViolation();
        }
    }

    /**
     * NC findings (ISO 27001 Cl. 10.2) MUST have a root-cause summary
     * and a correction deadline. We do NOT validate observations / opportunities
     * — those are awareness-only.
     */
    public function validateNcSlot(?AuditFinding $entity, ExecutionContextInterface $context): void
    {
        if ($entity === null || !$entity->isNonconformity()) {
            return;
        }
        if ($entity->getNcRootCauseSummary() === null || trim($entity->getNcRootCauseSummary()) === '') {
            $context->buildViolation('audit_finding.error.nc_root_cause_required')
                ->atPath('ncRootCauseSummary')
                ->addViolation();
        }
        if ($entity->getNcCorrectionDueDate() === null) {
            $context->buildViolation('audit_finding.error.nc_correction_due_date_required')
                ->atPath('ncCorrectionDueDate')
                ->addViolation();
        }
    }
}
