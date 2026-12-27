<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Asset;
use App\Entity\BusinessProcess;
use App\Entity\Control;
use App\Entity\Incident;
use App\Entity\Person;
use App\Entity\User;
use App\Enum\IncidentSeverity;
use App\Enum\IncidentStatus;
use App\Form\Trait\ModuleAwareFormTrait;
use App\Form\Trait\OwnerPickerFormTrait;
use App\Repository\TenantPolicySettingRepository;
use App\Service\ModuleConfigurationService;
use App\Service\TenantContext;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class IncidentType extends AbstractType implements SectionMapInterface
{
    use ModuleAwareFormTrait;
    use OwnerPickerFormTrait;

    public function __construct(
        private readonly ModuleConfigurationService $moduleConfiguration,
        private readonly TenantContext $tenantContext,
        private readonly TenantPolicySettingRepository $tenantPolicySettingRepository,
        private readonly Security $security,
    ) {
    }

    // Owner pre-fill — UX-Polish
    protected function getSecurityForOwnerPicker(): ?Security
    {
        return $this->security;
    }

    /**
     * Module-Gate-Polish (T11.7).
     *
     * Returns true when the current tenant is flagged as a KRITIS-operator
     * via the tenant-policy-setting `org.is_kritis_operator`. KRITIS is a
     * BSI-Kritis-V regulatory designation (essential service operator),
     * not a feature-module — it lives as a per-tenant setting per
     * KritisOperatorReadinessRule. Used to decide whether to show an
     * "activate KRITIS-operator-status for full NIS2 detection" hint
     * in the NIS2 reporting section.
     */
    private function isKritisOperator(): bool
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if ($tenant === null) {
            return false;
        }
        $setting = $this->tenantPolicySettingRepository->findOneByTenantAndKey(
            $tenant,
            'org.is_kritis_operator',
        );
        if ($setting === null) {
            return false;
        }
        $value = $setting->getValue();
        if (is_array($value) && array_key_exists('value', $value)) {
            $value = $value['value'];
        }
        return $value === true || $value === 'true' || $value === 1 || $value === '1';
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // SLA-Countdown anchor needs an unambiguous start time.
        // GDPR Art. 33 (1) / NIS2 Art. 23 (4) 72h notification deadlines are measured from
        // detectedAt. Incident::__construct() already sets a default; this form-layer listener
        // is a defence-in-depth so the SLA contract is explicit and survives any future entity
        // refactor. Only fires when detectedAt is null on the bound entity — editing an
        // existing incident does NOT overwrite the persisted value.
        $builder->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event): void {
            $entity = $event->getData();
            if ($entity instanceof Incident && $entity->getDetectedAt() === null) {
                $entity->setDetectedAt(new \DateTimeImmutable());
            }
        });

        $builder
            ->add('title', TextType::class, [
                'label' => 'incident.field.title',
                'required' => true,
                'attr' => [
                    'maxlength' => 255,
                    'placeholder' => 'incident.placeholder.title',
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'incident.field.description',
                'required' => true,
                'attr' => [
                    'rows' => 5,
                    'placeholder' => 'incident.placeholder.description',
                ],
            ])
            ->add('category', ChoiceType::class, [
                'label' => 'incident.field.category',
                'choices' => [
                    'incident.category.data_breach' => 'data_breach',
                    'incident.category.security_incident' => 'security_incident',
                    'incident.category.system_outage' => 'system_outage',
                    'incident.category.compliance_violation' => 'compliance_violation',
                    'incident.category.physical_security' => 'physical_security',
                    'incident.category.other' => 'other',
                ],
                'required' => true,
                // No silent first value: a reporter who skips the field would file a phishing mail as a data breach.
                'placeholder' => 'incident.placeholder.category',
                    'choice_translation_domain' => 'incident',
            ])
            ->add('severity', EnumType::class, [
                'label' => 'incident.field.severity',
                'class' => IncidentSeverity::class,
                'choice_label' => fn (IncidentSeverity $s): string => 'incident.severity.' . $s->value,
                'required' => true,
                'help' => 'incident.help.severity',
                'choice_translation_domain' => 'incident',
            ])
            ->add('dataBreachOccurred', ChoiceType::class, [
                'label' => 'incident.field.data_breach_occurred',
                'choices' => [
                    'common.yes' => true,
                    'common.no' => false,
                ],
                'expanded' => true,
                'required' => true,
                'help' => 'incident.help.data_breach_occurred',
                    'choice_translation_domain' => 'messages',
            ])
            ->add('detectedAt', DateTimeType::class, [
                'label' => 'incident.field.detected_at',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => true,
            ])
            ->add('occurredAt', DateTimeType::class, [
                'label' => 'incident.field.occurred_at',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
            ])
        ;

        // ── ReportedBy cluster ───────────────────────────────
        // Replaces 4 hand-rolled add() calls (reportedByUser / reportedByPerson
        // / reportedByDeputyPersons / reportedBy). The "responsiblePerson"
        // slot stays separate (Governance Role) and is not covered by the
        // owner picker — an Incident has BOTH a Reporter AND a Responsible.
        $this->addOwnerPicker($builder, [
            'user_field'         => 'reportedByUser',
            'person_field'       => 'reportedByPerson',
            'deputies_field'     => 'reportedByDeputyPersons',
            'translation_prefix' => 'incident',
            'user_label'         => 'incident.field.reported_by',
            'user_placeholder'   => 'incident.placeholder.reported_by_user',
            'user_help'          => 'incident.help.reported_by_user',
            'person_label'       => 'incident.field.reported_by_person',
            'person_placeholder' => 'incident.placeholder.reported_by_person',
            'person_help'        => 'incident.help.reported_by_person',
            'deputies_label'     => 'incident.field.reported_by_deputies',
            'deputies_help'      => 'incident.help.reported_by_deputies',
            // Owner pre-fill — UX-Polish
            'default_to_current_user' => true,
        ]);

        $builder
            ->add('responsiblePerson', EntityType::class, [
                'label' => 'incident.field.responsible_person',
                'class' => Person::class,
                'choice_label' => fn (Person $p): string => $p->getFullName() ?? '',
                'required' => false,
                'placeholder' => 'incident.placeholder.responsible_person',
                'help' => 'incident.help.responsible_person',
                'attr' => [
                    'data-controller' => 'tom-select',
                ],
            ])
            // ── Status field is READ-ONLY (Lifecycle-bypass fix) ──────────────
            // Owned by `incident_lifecycle`. YAML 4-eyes on `close`.
            // Transitions via LifecycleService::transition() only.
            ->add('status', EnumType::class, [
                'label' => 'incident.field.status',
                'help' => 'incident.help.status_readonly',
                'class' => IncidentStatus::class,
                'choice_label' => fn (IncidentStatus $s): string => 'incident.status.' . $s->value,
                'required' => false,
                'disabled' => true,
                // mapped=false: entity status stays untouched regardless of POST value.
                // Status transitions are owned exclusively by LifecycleService.
                'mapped' => false,
                'choice_translation_domain' => 'incident',
            ])
            // Doppelpflege-Deprecation.
            // Freetext superseded by structured `affectedAssets` (Asset entity
            // multi-select). Disabled in the Form; Show-pages render the value
            // read-only as "Legacy" only when non-empty. Column kept until S14
            // cleanup migration so Bestandsdaten remain accessible.
            ->add('affectedSystems', TextareaType::class, [
                'label' => 'incident.field.affected_systems',
                'required' => false,
                'disabled' => true,
                'attr' => [
                    'rows' => 3,
                    'placeholder' => 'incident.placeholder.affected_systems',
                    'readonly' => true,
                ],
                'help' => 'incident.help.affected_systems_deprecated',
            ])
            ->add('rootCause', TextareaType::class, [
                'label' => 'incident.field.root_cause',
                'required' => false,
                'attr' => [
                    'rows' => 3,
                    'placeholder' => 'incident.placeholder.root_cause',
                ],
                // T11.9 (UX-P1): differentiate root-cause vs corrective-action
                // help so juniors see the distinction (Doppelpflege-trap).
                'help' => 'incident.help.root_cause_vs_corrective',
            ])
            ->add('correctiveActions', TextareaType::class, [
                'label' => 'incident.field.corrective_actions',
                'required' => false,
                'attr' => [
                    'rows' => 3,
                    'placeholder' => 'incident.placeholder.corrective_actions',
                ],
                'help' => 'incident.help.resolution_after_investigation',
            ])
            ->add('lessonsLearned', TextareaType::class, [
                'label' => 'incident.field.lessons_learned',
                'required' => false,
                'attr' => [
                    'rows' => 3,
                    'placeholder' => 'incident.placeholder.lessons_learned',
                ],
                'help' => 'incident.help.resolution_after_investigation',
            ])
            // @intentional-bind: S12 — evidence written by the action that produces it, shown read-only
            ->add('closedAt', DateTimeType::class, [
                'label' => 'incident.field.closed_date',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
                'disabled' => true,
                'help' => 'incident.help.closed_by_lifecycle',
            ])
            // Opt-out of cross-posting to the Group-CISO
            // in a holding subtree. Default true; operators of a Tochter
            // uncheck only for genuinely confidential incidents.
            ->add('visibleToHolding', CheckboxType::class, [
                'label' => 'incident.field.visible_to_holding',
                'help' => 'incident.help.visible_to_holding',
                'required' => false,
            ])
            ->add('affectedAssets', EntityType::class, [
                'label' => 'incident.field.affected_assets',
                'class' => Asset::class,
                'choice_label' => 'name',
                'multiple' => true,
                'required' => false,
                'help' => 'incident.help.affected_assets',
                'attr' => [
                    'size' => 5,
                    'data-controller' => 'tom-select',
                ],
            ])

            // ISO 27001 A.5.24-A.5.28 — always-active fields (T31.2.2)
            ->add('incidentClassification', ChoiceType::class, [
                'label' => 'incident.field.incident_classification',
                'choices' => [
                    'incident.classification.event' => 'event',
                    'incident.classification.incident' => 'incident',
                ],
                'required' => false,
                'placeholder' => 'incident.placeholder.classification',
                'help' => 'incident.help.incident_classification',
                'choice_translation_domain' => 'incident',
            ])
            ->add('containmentActions', TextareaType::class, [
                'label' => 'incident.field.containment_actions',
                'required' => false,
                'attr' => ['rows' => 3, 'placeholder' => 'incident.placeholder.containment_actions'],
                'help' => 'incident.help.containment_actions',
            ])
            ->add('evidencePreserved', CheckboxType::class, [
                'label' => 'incident.field.evidence_preserved',
                'required' => false,
                'help' => 'incident.help.evidence_preserved',
            ])
        ;

        // NIS2 Art. 23 + DORA Art. 17-19 — both sit behind nis2_dora module-gate
        // (T31.2.2 + S2-P6). NIS2 reporting timeline fields used to be unconditional
        // — moved here to keep the form Aurora-clean for tenants without an EU-cyber
        // reporting obligation. Templates already wrap the corresponding fieldset in
        // {% if is_module_active('nis2_dora') %}.
        //
        // Module-Gate-Polish (T11.7).
        // When nis2_dora is active but the tenant has NOT flagged itself as a
        // KRITIS-operator (`org.is_kritis_operator`), the help-text on the entry
        // field guides the user to set the KRITIS flag for sector-specific
        // mandatory-field detection. See isKritisOperator() above.
        // ISO 27001 9.1 / A.5.27: controls that did not prevent the incident feed
        // the effectiveness proposal (ControlEffectivenessKind).
        if ($this->isModuleActive('controls')) {
            $builder->add('failedControls', EntityType::class, [
                'label' => 'incident.field.failed_controls',
                'class' => Control::class,
                'choice_label' => static fn (Control $c): string => trim(($c->getControlId() ?? '') . ' ' . ($c->getName() ?? '')),
                'multiple' => true,
                'required' => false,
                'help' => 'incident.help.failed_controls',
                'attr' => ['data-controller' => 'tom-select'],
            ]);
        }

        $nis2CategoryHelp = $this->isModuleActive('nis2_dora') && !$this->isKritisOperator()
            ? 'incident.help.nis2_category_kritis_hint'
            : 'incident.help.nis2_category';
        if ($this->isModuleActive('nis2_dora')) {
            $builder
                // NIS2 Article 23 - Reporting Timeline Fields
                ->add('nis2Category', ChoiceType::class, [
                    'label' => 'incident.field.nis2_category',
                    'choices' => [
                        'incident.nis2_category.operational' => 'operational',
                        'incident.nis2_category.security' => 'security',
                        'incident.nis2_category.privacy' => 'privacy',
                        'incident.nis2_category.availability' => 'availability',
                    ],
                    'required' => false,
                    'placeholder' => 'incident.placeholder.nis2_category',
                    'help' => $nis2CategoryHelp,
                    'choice_translation_domain' => 'incident',
                ])
                // NIS-2 Art. 23 (4) (a): the early warning says whether
                // unlawful or malicious acts are suspected.
                ->add('nis2SuspectedMalicious', ChoiceType::class, [
                    'label' => 'incident.field.nis2_suspected_malicious',
                    'choices' => [
                        'incident.suspected_malicious.suspected' => true,
                        'incident.suspected_malicious.not_suspected' => false,
                    ],
                    'required' => false,
                    'placeholder' => 'incident.placeholder.nis2_suspected_malicious',
                    'help' => 'incident.help.nis2_suspected_malicious',
                    'choice_translation_domain' => 'incident',
                ])
                // NIS-2 Art. 23 (3): the organisation assesses whether the
                // incident is significant; until then the pre-check applies.
                ->add('notificationRequired', ChoiceType::class, [
                    'label' => 'incident.field.nis2_notification_required',
                    'choices' => [
                        'incident.nis2_assessment.reportable' => true,
                        'incident.nis2_assessment.not_reportable' => false,
                    ],
                    'required' => false,
                    'placeholder' => 'incident.nis2_assessment.not_assessed',
                    'help' => 'incident.help.nis2_notification_required',
                    'choice_translation_domain' => 'incident',
                ])
                // NIS-2 Art. 23 (4) / DORA Art. 19: the text that goes to the
                // authority; "Entwurf vorschlagen" on the incident drafts it.
                ->add('reportSummary', TextareaType::class, [
                    'label' => 'incident.field.report_summary',
                    'required' => false,
                    'attr' => ['rows' => 5],
                    'help' => 'incident.help.report_summary',
                ])
                // @intentional-bind: S12 — evidence written by the action that produces it, shown read-only
                ->add('earlyWarningReportedAt', DateTimeType::class, [
                    'label' => 'incident.field.early_warning_reported_at',
                    'widget' => 'single_text',
                    'input' => 'datetime_immutable',
                    'required' => false,
                    'disabled' => true,
                    'help' => 'incident.help.reported_via_mark',
                ])
                // @intentional-bind: S12 — evidence written by the action that produces it, shown read-only
                ->add('detailedNotificationReportedAt', DateTimeType::class, [
                    'label' => 'incident.field.detailed_notification_reported_at',
                    'widget' => 'single_text',
                    'input' => 'datetime_immutable',
                    'required' => false,
                    'disabled' => true,
                    'help' => 'incident.help.reported_via_mark',
                ])
                // @intentional-bind: S12 — evidence written by the action that produces it, shown read-only
                ->add('finalReportSubmittedAt', DateTimeType::class, [
                    'label' => 'incident.field.final_report_submitted_at',
                    'widget' => 'single_text',
                    'input' => 'datetime_immutable',
                    'required' => false,
                    'disabled' => true,
                    'help' => 'incident.help.reported_via_mark',
                ])
                ->add('crossBorderImpact', ChoiceType::class, [
                    'label' => 'incident.field.cross_border_impact',
                    'choices' => [
                        'common.yes' => true,
                        'common.no' => false,
                    ],
                    'expanded' => true,
                    'required' => false,
                    'help' => 'incident.help.cross_border_impact',
                    'choice_translation_domain' => 'messages',
                ])
                ->add('affectedUsersCount', IntegerType::class, [
                    'label' => 'incident.field.affected_users_count',
                    'required' => false,
                    'attr' => [
                        'min' => 0,
                        'placeholder' => '0',
                    ],
                    'help' => 'incident.help.affected_users_count',
                ])
                ->add('estimatedFinancialImpact', MoneyType::class, [
                    'label' => 'incident.field.estimated_financial_impact',
                    'currency' => 'EUR',
                    'required' => false,
                ])
                ->add('nationalAuthorityNotified', TextType::class, [
                    'label' => 'incident.field.national_authority_notified',
                    'required' => false,
                    'attr' => [
                        'maxlength' => 255,
                        'placeholder' => 'incident.placeholder.national_authority',
                    ],
                    'help' => 'incident.help.national_authority',
                ])
                ->add('authorityReferenceNumber', TextType::class, [
                    'label' => 'incident.field.authority_reference_number',
                    'required' => false,
                    'attr' => [
                        'maxlength' => 100,
                        'placeholder' => 'incident.placeholder.authority_reference',
                    ],
                ])
                // DORA Art. 17-19 — ICT-Incident-Reporting fields
                ->add('ictIncidentClassification', ChoiceType::class, [
                    'label' => 'incident.field.ict_incident_classification',
                    'choices' => [
                        'incident.dora_classification.major' => 'major_ict_incident',
                        'incident.dora_classification.significant' => 'significant_cyber_threat',
                    ],
                    'required' => false,
                    'placeholder' => 'incident.placeholder.ict_classification',
                    'help' => 'incident.help.ict_incident_classification',
                    'choice_translation_domain' => 'incident',
                ])
                ->add('dataLossOccurred', CheckboxType::class, [
                    'label' => 'incident.field.data_loss_occurred',
                    'required' => false,
                ])
                ->add('dataLeakageOccurred', CheckboxType::class, [
                    'label' => 'incident.field.data_leakage_occurred',
                    'required' => false,
                ])
                ->add('reputationalImpact', ChoiceType::class, [
                    'label' => 'incident.field.reputational_impact',
                    'choices' => [
                        'incident.impact.minimal' => 1,
                        'incident.impact.minor' => 2,
                        'incident.impact.moderate' => 3,
                        'incident.impact.major' => 4,
                        'incident.impact.severe' => 5,
                    ],
                    'required' => false,
                    'placeholder' => 'incident.placeholder.reputational_impact',
                    'choice_translation_domain' => 'incident',
                ])
                ->add('criticalServicesAffected', EntityType::class, [
                    'label' => 'incident.field.critical_services_affected',
                    'class' => BusinessProcess::class,
                    'choice_label' => 'name',
                    'multiple' => true,
                    'required' => false,
                    'help' => 'incident.help.critical_services_affected',
                    'attr' => [
                        'data-controller' => 'tom-select',
                    ],
                ])
                ->add('recurringIncident', CheckboxType::class, [
                    'label' => 'incident.field.recurring_incident',
                    'required' => false,
                ])
                ->add('clientsAffected', IntegerType::class, [
                    'label' => 'incident.field.clients_affected',
                    'required' => false,
                    'attr' => ['min' => 0],
                ])
                ->add('clientsAffectedFinancialVolume', NumberType::class, [
                    'label' => 'incident.field.clients_affected_financial_volume',
                    'required' => false,
                    'scale' => 2,
                    'attr' => ['min' => 0, 'step' => '0.01'],
                    'help' => 'incident.help.clients_affected_financial_volume',
                ])
                ->add('criticalFunctionsAffected', ChoiceType::class, [
                    'label' => 'incident.field.critical_functions_affected',
                    'choices' => ['common.yes' => true, 'common.no' => false],
                    'required' => false,
                    'placeholder' => 'incident.dora_impact.not_recorded',
                    'choice_translation_domain' => 'messages',
                ])
                ->add('clientsSharePercent', NumberType::class, [
                    'label' => 'incident.field.clients_share_percent',
                    'required' => false,
                    'scale' => 2,
                    'attr' => ['min' => 0, 'max' => 100, 'step' => '0.01'],
                ])
                ->add('counterpartsSharePercent', NumberType::class, [
                    'label' => 'incident.field.counterparts_share_percent',
                    'required' => false,
                    'scale' => 2,
                    'attr' => ['min' => 0, 'max' => 100, 'step' => '0.01'],
                ])
                ->add('transactionsCountSharePercent', NumberType::class, [
                    'label' => 'incident.field.transactions_count_share_percent',
                    'required' => false,
                    'scale' => 2,
                    'attr' => ['min' => 0, 'max' => 100, 'step' => '0.01'],
                ])
                ->add('transactionsValueSharePercent', NumberType::class, [
                    'label' => 'incident.field.transactions_value_share_percent',
                    'required' => false,
                    'scale' => 2,
                    'attr' => ['min' => 0, 'max' => 100, 'step' => '0.01'],
                ])
                ->add('serviceDowntimeMinutes', IntegerType::class, [
                    'label' => 'incident.field.service_downtime_minutes',
                    'required' => false,
                    'attr' => ['min' => 0],
                ])
                ->add('memberStatesAffected', IntegerType::class, [
                    'label' => 'incident.field.member_states_affected',
                    'required' => false,
                    'attr' => ['min' => 0],
                ])
                ->add('unauthorisedAccessSucceeded', ChoiceType::class, [
                    'label' => 'incident.field.unauthorised_access_succeeded',
                    'choices' => ['common.yes' => true, 'common.no' => false],
                    'required' => false,
                    'placeholder' => 'incident.dora_impact.not_recorded',
                    'choice_translation_domain' => 'messages',
                ])
                ->add('relevantClientsAffected', ChoiceType::class, [
                    'label' => 'incident.field.relevant_clients_affected',
                    'choices' => ['common.yes' => true, 'common.no' => false],
                    'required' => false,
                    'placeholder' => 'incident.dora_impact.not_recorded',
                    'choice_translation_domain' => 'messages',
                ])
                ->add('publicOrClientReaction', ChoiceType::class, [
                    'label' => 'incident.field.public_or_client_reaction',
                    'choices' => ['common.yes' => true, 'common.no' => false],
                    'required' => false,
                    'placeholder' => 'incident.dora_impact.not_recorded',
                    'choice_translation_domain' => 'messages',
                ])
                ->add('replicationOfImpact', CheckboxType::class, [
                    'label' => 'incident.field.replication_of_impact',
                    'required' => false,
                ])
                // @intentional-bind: S12 — evidence written by the action that produces it, shown read-only
                ->add('initialReportSubmittedAt', DateTimeType::class, [
                    'widget' => 'single_text',
                    'input' => 'datetime_immutable',
                    'label' => 'incident.field.initial_report_submitted_at',
                    'required' => false,
                    'disabled' => true,
                    'help' => 'incident.help.reported_via_mark',
                ])
                // @intentional-bind: S12 — evidence written by the action that produces it, shown read-only
                ->add('intermediateReportSubmittedAt', DateTimeType::class, [
                    'widget' => 'single_text',
                    'input' => 'datetime_immutable',
                    'label' => 'incident.field.intermediate_report_submitted_at',
                    'required' => false,
                    'disabled' => true,
                    'help' => 'incident.help.reported_via_mark',
                ])
                // @intentional-bind: S12 — evidence written by the action that produces it, shown read-only
                ->add('doraFinalReportSubmittedAt', DateTimeType::class, [
                    'widget' => 'single_text',
                    'input' => 'datetime_immutable',
                    'label' => 'incident.field.dora_final_report_submitted_at',
                    'required' => false,
                    'disabled' => true,
                    'help' => 'incident.help.reported_via_mark',
                ])
                ->add('dataRecoveryStrategy', TextareaType::class, [
                    'label' => 'incident.field.data_recovery_strategy',
                    'required' => false,
                    'attr' => ['rows' => 3],
                    'help' => 'incident.help.data_recovery_strategy',
                ]);

            // Facts for the major-incident suggestion: only organisations with a DORA category.
            if ($this->tenantContext->getCurrentTenant()?->isDoraObligated() !== true) {
                foreach (self::DORA_IMPACT_FIELDS as $field) {
                    $builder->remove($field);
                }
            }
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Incident::class,
            'translation_domain' => 'incident',
            'constraints' => [
                new Callback([$this, 'validateReportedBySlot']),
            ],
        ]);
    }

    public function validateReportedBySlot(?Incident $entity, ExecutionContextInterface $context): void
    {
        if ($entity === null) {
            return;
        }
        if ($entity->getReportedByUser() === null && $entity->getReportedByPerson() === null) {
            $context->buildViolation('incident.error.owner_required_user_or_person')
                ->atPath('reportedByUser')
                ->addViolation();
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public static function getSectionMap(): array
    {
        return [
            'overview'          => ['title', 'description', 'category', 'severity', 'status', 'detectedAt', 'occurredAt', 'closedAt'],
            'responsibility'    => ['responsiblePerson', 'reportedByUser', 'reportedByPerson', 'reportedByDeputyPersons', 'visibleToHolding'],
            'affected_assets'   => ['affectedSystems', 'affectedAssets', 'criticalServicesAffected'],
            'classification'    => ['incidentClassification', 'nis2Category', 'nis2SuspectedMalicious', 'notificationRequired', 'ictIncidentClassification'],
            'impact_assessment' => ['crossBorderImpact', 'affectedUsersCount', 'estimatedFinancialImpact', 'reputationalImpact', 'clientsAffected', 'clientsAffectedFinancialVolume', 'criticalFunctionsAffected', 'clientsSharePercent', 'counterpartsSharePercent', 'transactionsCountSharePercent', 'transactionsValueSharePercent', 'serviceDowntimeMinutes', 'memberStatesAffected', 'unauthorisedAccessSucceeded', 'relevantClientsAffected', 'publicOrClientReaction', 'replicationOfImpact', 'recurringIncident'],
            'privacy'           => ['dataBreachOccurred', 'dataLossOccurred', 'dataLeakageOccurred'],
            'notification'      => ['reportSummary', 'nationalAuthorityNotified', 'authorityReferenceNumber', 'earlyWarningReportedAt', 'detailedNotificationReportedAt', 'finalReportSubmittedAt', 'initialReportSubmittedAt', 'intermediateReportSubmittedAt', 'doraFinalReportSubmittedAt'],
            'corrective_action' => ['containmentActions', 'correctiveActions', 'dataRecoveryStrategy'],
            'root_cause'        => ['rootCause', 'failedControls', 'evidencePreserved'],
            'lessons_learned'   => ['lessonsLearned'],
        ];
    }

    /** Inputs of the DORA major-incident suggestion (CDR 2024/1772 Art. 6, 9). */
    private const array DORA_IMPACT_FIELDS = [
        'criticalFunctionsAffected', 'clientsSharePercent', 'counterpartsSharePercent', 'transactionsCountSharePercent',
        'transactionsValueSharePercent', 'serviceDowntimeMinutes', 'memberStatesAffected', 'unauthorisedAccessSucceeded',
        'relevantClientsAffected', 'publicOrClientReaction',
    ];
}
