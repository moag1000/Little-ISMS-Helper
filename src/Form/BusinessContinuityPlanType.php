<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Asset;
use App\Entity\BusinessContinuityPlan;
use App\Entity\BusinessProcess;
use App\Entity\CrisisTeam;
use App\Form\Trait\OwnerPickerFormTrait;
use App\Form\Type\JsonStructuredType;
use App\Repository\CrisisTeamRepository;
use App\Service\TenantContext;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

// SectionMap not applicable — templates (new.html.twig, edit.html.twig) pass
// their own 'sections' data directly to _auto_form, overriding any SectionMap.
// The templates also use a custom form_theme (_bc_plan_form_theme.html.twig)
// which overrides responseTeamMembers/requiredResources/escalationLevels rendering.
final class BusinessContinuityPlanType extends AbstractType implements SectionMapInterface
{
    use OwnerPickerFormTrait;

    public function __construct(private readonly TenantContext $tenantContext)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'bc_plans.field.name',
                'required' => true,
                'attr' => ['maxlength' => 255],
                'help' => 'bc_plans.help.name',
            ])
            ->add('businessProcess', EntityType::class, [
                'label' => 'bc_plans.field.business_process',
                'class' => BusinessProcess::class,
                'choice_label' => 'name',
                'required' => true,
                'help' => 'bc_plans.help.business_process',
            ])
            ->add('description', TextareaType::class, [
                'label' => 'bc_plans.field.description',
                'required' => false,
                'attr' => ['rows' => 3],
                'help' => 'bc_plans.help.description',
            ])
            // Doppelpflege-Deprecation.
            // Freetext BC-team superseded by structured `responseTeamMembers`
            // (ISO 22301 §8.5.3 builder) for per-plan team and `crisisTeams`
            // (ISO 22301 §8.4.2 M2M) for cross-plan reusable crisis teams.
            // Disabled in the Form; the show-page renders the value
            // read-only as "Legacy" only when non-empty. Column kept until S14
            // cleanup migration so Bestandsdaten remain accessible.
            ->add('bcTeam', TextareaType::class, [
                'label' => 'bc_plans.field.bc_team',
                'required' => false,
                'disabled' => true,
                'attr' => [
                    'rows' => 3,
                    'readonly' => true,
                ],
                'help' => 'bc_plans.help.bc_team_deprecated',
            ])
            // ── Status field is READ-ONLY (Lifecycle-bypass fix, ) ──
            // Owned by `business_continuity_plan_lifecycle`. ISO 22301 Cl. 8.4
            // 4-eyes auf `activate`. Transitions via LifecycleService only.
            ->add('status', ChoiceType::class, [
                'label' => 'bc_plans.field.status',
                'help' => 'bc_plans.help.status_readonly',
                'choices' => [
                    'bc_plans.status.draft' => 'draft',
                    'bc_plans.status.under_review' => 'under_review',
                    'bc_plans.status.active' => 'active',
                    'bc_plans.status.archived' => 'archived',
                ],
                'choice_translation_domain' => 'bc_plans',
                'required' => false,
                'disabled' => true,
                // mapped=false: entity status stays untouched regardless of POST value.
                // Status transitions are owned exclusively by LifecycleService.
                'mapped' => false,
            ])
            ->add('activationCriteria', TextareaType::class, [
                'label' => 'bc_plans.field.activation_criteria',
                'required' => false,
                'attr' => ['rows' => 4],
                'help' => 'bc_plans.help.activation_criteria',
            ])
            ->add('rolesAndResponsibilities', TextareaType::class, [
                'label' => 'bc_plans.field.roles_and_responsibilities',
                'required' => false,
                'attr' => ['rows' => 4],
            ])
            ->add('recoveryProcedures', TextareaType::class, [
                'label' => 'bc_plans.field.recovery_procedures',
                'required' => false,
                'attr' => ['rows' => 6],
                'help' => 'bc_plans.help.recovery_procedures',
            ])
            // ISO 22301 Cl. 8.2.2 — Recovery targets.
            ->add('rto', IntegerType::class, [
                'label' => 'bc_plans.field.rto',
                'required' => false,
                'attr' => ['min' => 0, 'max' => 8760],
                'help' => 'bc_plans.help.rto',
            ])
            ->add('rpo', IntegerType::class, [
                'label' => 'bc_plans.field.rpo',
                'required' => false,
                'attr' => ['min' => 0, 'max' => 8760],
                'help' => 'bc_plans.help.rpo',
            ])
            ->add('criticalAssets', EntityType::class, [
                'label' => 'bc_plans.field.critical_assets',
                'class' => Asset::class,
                'choice_label' => 'name',
                'multiple' => true,
                'expanded' => false,
                'required' => false,
                'attr' => [
                    'data-controller' => 'tom-select',
                ],
                'help' => 'bc_plans.help.critical_assets',
            ])
            ->add('communicationPlan', TextareaType::class, [
                'label' => 'bc_plans.field.communication_plan',
                'required' => false,
                'attr' => ['rows' => 4],
                'help' => 'bc_plans.help.communication_plan',
            ])
            ->add('internalCommunication', TextareaType::class, [
                'label' => 'bc_plans.field.internal_communication',
                'required' => false,
                'attr' => ['rows' => 3],
                'help' => 'bc_plans.help.internal_communication',
            ])
            ->add('externalCommunication', TextareaType::class, [
                'label' => 'bc_plans.field.external_communication',
                'required' => false,
                'attr' => ['rows' => 3],
                'help' => 'bc_plans.help.external_communication',
            ])
            ->add('alternativeSite', TextareaType::class, [
                'label' => 'bc_plans.field.alternative_site',
                'required' => false,
                'attr' => ['rows' => 2],
                'help' => 'bc_plans.help.alternative_site',
            ])
            ->add('alternativeSiteAddress', TextareaType::class, [
                'label' => 'bc_plans.field.alternative_site_address',
                'required' => false,
                'attr' => ['rows' => 2],
            ])
            ->add('alternativeSiteCapacity', TextareaType::class, [
                'label' => 'bc_plans.field.alternative_site_capacity',
                'required' => false,
                'attr' => ['rows' => 2],
                'help' => 'bc_plans.help.alternative_site_capacity',
            ])
            ->add('backupProcedures', TextareaType::class, [
                'label' => 'bc_plans.field.backup_procedures',
                'required' => false,
                'attr' => ['rows' => 3],
                'help' => 'bc_plans.help.backup_procedures',
            ])
            ->add('restoreProcedures', TextareaType::class, [
                'label' => 'bc_plans.field.restore_procedures',
                'required' => false,
                'attr' => ['rows' => 3],
                'help' => 'bc_plans.help.restore_procedures',
            ])
            ->add('version', TextType::class, [
                'label' => 'bc_plans.field.version',
                'required' => true,
                'attr' => ['maxlength' => 20],
                'help' => 'bc_plans.help.version',
            ])
            // @intentional-bind: S12 — written when an exercise testing this plan is completed, shown read-only
            ->add('lastTested', DateType::class, [
                'input' => 'datetime_immutable',
                'label' => 'bc_plans.field.last_tested',
                'widget' => 'single_text',
                'required' => false,
                'disabled' => true,
                'help' => 'bc_plans.help.last_tested_from_exercise',
            ])
            ->add('nextTestDate', DateType::class, [
                'input' => 'datetime_immutable',
                'label' => 'bc_plans.field.next_test_date',
                'widget' => 'single_text',
                'required' => false,
                'help' => 'bc_plans.help.next_test_date',
            ])
            ->add('lastReviewDate', DateType::class, [
                'input' => 'datetime_immutable',
                'label' => 'bc_plans.field.last_review_date',
                'widget' => 'single_text',
                'required' => false,
                'help' => 'bc_plans.help.last_review_date',
            ])
            ->add('nextReviewDate', DateType::class, [
                'input' => 'datetime_immutable',
                'label' => 'bc_plans.field.next_review_date',
                'widget' => 'single_text',
                'required' => false,
                'help' => 'bc_plans.help.next_review_date',
            ])
            ->add('reviewNotes', TextareaType::class, [
                'label' => 'bc_plans.field.review_notes',
                'required' => false,
                'attr' => ['rows' => 3],
                'help' => 'bc_plans.help.review_notes',
            ])
            // JsonStructuredType applies JsonArrayTransformer automatically
            // so invalid JSON surfaces as TransformationFailedException.
            ->add('responseTeamMembers', JsonStructuredType::class, [
                'label' => 'bc_plans.field.response_team_members',
                'required' => false,
                'attr' => [
                    'rows' => 6,
                    'placeholder' => 'bc_plans.placeholder.response_team_members',
                ],
                'help' => 'bc_plans.help.response_team_members_json',
            ])
            ->add('requiredResources', JsonStructuredType::class, [
                'label' => 'bc_plans.field.required_resources',
                'required' => false,
                'attr' => ['rows' => 4],
                'help' => 'bc_plans.help.required_resources_json',
            ])
            ->add('escalationLevels', JsonStructuredType::class, [
                'label' => 'bc_plans.field.escalation_levels',
                'required' => false,
                'attr' => ['rows' => 5],
                'help' => 'bc_plans.help.escalation_levels_json',
            ])
            // 3-team-worlds consolidation —
            // optional reusable verlinkung for cross-plan crisis teams.
            // Per-plan team-roster lives in `responseTeamMembers` (canonical).
            ->add('crisisTeams', EntityType::class, [
                'class' => CrisisTeam::class,
                'choice_label' => 'teamName',
                'multiple' => true,
                'expanded' => false,
                'required' => false,
                'label' => 'bc_plans.field.crisis_teams_reusable',
                'help' => 'bc_plans.help.crisis_teams_reusable',
                'attr' => [
                    'data-controller' => 'tom-select',
                ],
                'query_builder' => function (CrisisTeamRepository $r) {
                    return $r->createQueryBuilder('ct')
                        ->where('ct.tenant = :tenant')
                        ->setParameter('tenant', $this->tenantContext->getCurrentTenant())
                        ->orderBy('ct.teamName', \SortDirection::Ascending);
                },
            ])
        ;

        // Plan-Owner compound slot. Replaces the inline
        // 4-field block (planOwnerUser + planOwnerPerson +
        // planOwnerDeputyPersons + planOwner legacy text).
        // Legacy free-text `planOwner` is preserved as read-only Migration-Hint
        // (rendered only when populated — see _fa_owner_picker macro).
        $this->addOwnerPicker($builder, [
            'translation_prefix' => 'bc_plans',
            'user_field'         => 'planOwnerUser',
            'person_field'       => 'planOwnerPerson',
            'deputies_field'     => 'planOwnerDeputyPersons',
            'user_label'         => 'bc_plans.field.plan_owner',
            'person_label'       => 'bc_plans.field.plan_owner_person',
            'deputies_label'     => 'bc_plans.field.plan_owner_deputies',
            'user_placeholder'   => 'bc_plans.placeholder.plan_owner_user',
            'person_placeholder' => 'bc_plans.placeholder.plan_owner_person',
            'user_help'          => 'bc_plans.help.plan_owner_user',
            'person_help'        => 'bc_plans.help.plan_owner_person',
            'deputies_help'      => 'bc_plans.help.plan_owner_deputies',
        ]);

        // JsonArrayTransformer now applied automatically by JsonStructuredType.

        // ISO 22301 8.2.2 → 8.4: the plan's recovery targets come from the
        // BIA of its business process unless the plan sets its own.
        $builder->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event): void {
            $plan = $event->getData();
            if ($plan instanceof BusinessContinuityPlan) {
                self::takeTargetsFromBia($plan);
            }
        });
        $builder->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event): void {
            $plan = $event->getData();
            if ($plan instanceof BusinessContinuityPlan) {
                self::takeTargetsFromBia($plan);
            }
        }, 10);
    }

    /** Empty RTO/RPO of the plan take the values of the business process's BIA. */
    public static function takeTargetsFromBia(BusinessContinuityPlan $plan): void
    {
        $process = $plan->getBusinessProcess();
        if ($process === null) {
            return;
        }
        if ($plan->getRto() === null && $process->getRto() !== null) {
            $plan->setRto($process->getRto());
        }
        if ($plan->getRpo() === null && $process->getRpo() !== null) {
            $plan->setRpo($process->getRpo());
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => BusinessContinuityPlan::class,
            'translation_domain' => 'bc_plans',
            'label_translation_parameters' => [
                '%business_process%' => '{{ businessProcess.name }}',
            ],
            'attr' => [
                'novalidate' => 'novalidate',
            ],
            'empty_data' => 'new',
            'constraints' => [
                new Callback([$this, 'validatePlanOwnerSlot']),
                new Callback([$this, 'validateTeamSlot']),
            ],
        ]);
    }

    public function validatePlanOwnerSlot(?BusinessContinuityPlan $entity, ExecutionContextInterface $context): void
    {
        if ($entity === null) {
            return;
        }
        if ($entity->getPlanOwnerUser() === null && $entity->getPlanOwnerPerson() === null) {
            $context->buildViolation('bc_plans.error.owner_required_user_or_person')
                ->atPath('planOwnerUser')
                ->addViolation();
        }
    }

    /**
     * Cross-field validator — at least ONE of
     * (responseTeamMembers non-empty) OR (crisisTeams.count >= 1) is required for
     * a `published` plan. ISO 22301 Cl. 8.4.2 — a BC plan without an identified
     * response team is non-conformant.
     */
    public function validateTeamSlot(?BusinessContinuityPlan $entity, ExecutionContextInterface $context): void
    {
        if ($entity === null) {
            return;
        }
        // Only enforce on plans that have moved past draft (published or active
        // require an identified team). Drafts may still be in the team-design
        // phase.
        if (!in_array($entity->getStatus(), ['active', 'under_review', 'published'], true)) {
            return;
        }
        $hasResponseTeam = is_array($entity->getResponseTeamMembers())
            && count($entity->getResponseTeamMembers()) > 0;
        $hasCrisisTeams = $entity->getCrisisTeams()->count() >= 1;
        if (!$hasResponseTeam && !$hasCrisisTeams) {
            $context->buildViolation('bc_plan.validation.team_required')
                ->atPath('responseTeamMembers')
                ->addViolation();
        }
    }


    /**
     * @return array<string, list<string>>
     */
    public static function getSectionMap(): array
    {
        return [
            'overview'      => ['name', 'businessProcess', 'description', 'status', 'version'],
            'owner'          => ['planOwnerUser', 'planOwnerPerson', 'planOwnerDeputyPersons'],
            'activation'    => ['activationCriteria', 'escalationLevels'],
            'team'          => ['bcTeam', 'rolesAndResponsibilities', 'responseTeamMembers', 'crisisTeams'],
            'recovery'      => ['recoveryProcedures', 'rto', 'rpo', 'criticalAssets', 'backupProcedures', 'restoreProcedures'],
            'communication' => ['communicationPlan', 'internalCommunication', 'externalCommunication'],
            'resources'     => ['alternativeSite', 'alternativeSiteAddress', 'alternativeSiteCapacity', 'requiredResources'],
            'testing'       => ['lastTested', 'nextTestDate'],
            'review'        => ['lastReviewDate', 'nextReviewDate', 'reviewNotes'],
        ];
    }
}
