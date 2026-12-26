<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Asset;
use App\Entity\BusinessProcess;
use App\Entity\Supplier;
use App\Form\DataTransformer\CommaOrLinesListTransformer;
use App\Form\Trait\ModuleAwareFormTrait;
use App\Form\Type\JsonOrLinesTextareaType;
use App\Repository\AssetRepository;
use App\Repository\BusinessProcessRepository;
use App\Service\Authority\DoraRoiCodeLists;
use App\Service\Supplier\SupplierCriticalityLabels;
use App\Service\ModuleConfigurationService;
use App\Service\TenantContext;
use App\Form\Trait\OwnerPickerFormTrait;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CountryType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class SupplierType extends AbstractType implements SectionMapInterface
{
    use OwnerPickerFormTrait;

    use ModuleAwareFormTrait;

    public function __construct(
        private readonly SupplierCriticalityLabels $criticalityLabels,
        private readonly TenantContext $tenantContext,
        private readonly ModuleConfigurationService $moduleConfiguration,
        private readonly DoraRoiCodeLists $doraCodeLists,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // Legacy free text: shown only while it still holds a value (UI wave F).
        // Build dynamic criticality choices from tenant-specific levels.
        $tenant = $this->tenantContext->getCurrentTenant();
        $criticalityChoices = $this->criticalityLabels->choices($tenant);

        // A new supplier starts on the level the admin marked as default (Admin > Lieferanten-Kritikalität);
        // the entity's own default 'medium' applies only without configured levels.
        $defaultCriticality = $this->criticalityLabels->defaultCode($tenant);
        if ($defaultCriticality !== null) {
            $builder->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event) use ($defaultCriticality): void {
                $supplier = $event->getData();
                if ($supplier instanceof Supplier && $supplier->getId() === null && $supplier->getCriticality() === 'medium') {
                    $supplier->setCriticality($defaultCriticality);
                }
            });
        }
        $builder
            ->add('name', TextType::class, [
                'label' => 'supplier.field.name',
                'help' => 'supplier.help.name',
                'required' => true,
                'attr' => [
                    'maxlength' => 255,
                    'placeholder' => 'supplier.placeholder.name',
                ],
            ])
            ->add('inIsmsScope', CheckboxType::class, [
                'label' => 'supplier.field.in_isms_scope',
                'help' => 'supplier.help.in_isms_scope',
                'required' => false,
            ])
            ->add('description', TextareaType::class, [
                'label' => 'supplier.field.description',
                'help' => 'supplier.help.description',
                'required' => false,
                'attr' => [
                    'rows' => 3,
                    'placeholder' => 'supplier.placeholder.description',
                ],
            ]);

        // Owner cluster (User + Person + deputies) via the shared trait.
        $this->addOwnerPicker($builder, [
            'translation_prefix' => 'supplier',
            'user_field'         => 'contactPersonUser',
            'person_field'       => 'contactPersonRef',
            'deputies_field'     => 'contactDeputyPersons',
            'user_label'         => 'supplier.field.contact_person_user',
            'person_label'       => 'supplier.field.contact_person_ref',
            'deputies_label'     => 'supplier.field.contact_deputies',
            'user_placeholder'   => 'supplier.placeholder.contact_person_user',
            'person_placeholder' => 'supplier.placeholder.contact_person_ref',
            'user_help'          => 'supplier.help.contact_person_user',
            'person_help'        => 'supplier.help.contact_person_ref',
            'deputies_help'      => 'supplier.help.contact_deputies',
        ]);

        $builder
            ->add('email', EmailType::class, [
                'label' => 'supplier.field.email',
                'help' => 'supplier.help.email',
                'required' => false,
                'attr' => [
                    'placeholder' => 'supplier.placeholder.email',
                ],
            ])
            ->add('phone', TextType::class, [
                'label' => 'supplier.field.phone',
                'help' => 'supplier.help.phone',
                'required' => false,
                'attr' => [
                    'maxlength' => 50,
                    'placeholder' => 'supplier.placeholder.phone',
                ],
            ])
            ->add('address', TextareaType::class, [
                'label' => 'supplier.field.address',
                'help' => 'supplier.help.address',
                'required' => false,
                'attr' => [
                    'rows' => 2,
                    'placeholder' => 'supplier.placeholder.address',
                ],
            ])
            ->add('serviceProvided', TextareaType::class, [
                'label' => 'supplier.field.service_provided',
                'help' => 'supplier.help.service_provided',
                'required' => true,
                'attr' => [
                    'rows' => 3,
                    'placeholder' => 'supplier.placeholder.service_provided',
                ],
            ])
            ->add('criticality', ChoiceType::class, [
                'label' => 'supplier.field.criticality',
                'help' => 'supplier.help.criticality',
                'choices' => $criticalityChoices,
                'choice_translation_domain' => false, // Labels already translated via getLabel()
                'required' => true,
            ])
            // ── Status field is READ-ONLY (Lifecycle-bypass fix, ) ──
            // Owned by `supplier_lifecycle`. ISO 27001 A.5.19-A.5.22, 4-eyes
            // on `terminate`. Transitions via LifecycleService only.
            ->add('status', ChoiceType::class, [
                'label' => 'supplier.field.status',
                'help' => 'supplier.help.status_readonly',
                'choices' => [
                    'supplier.status.active' => 'active',
                    'supplier.status.inactive' => 'inactive',
                    'supplier.status.evaluation' => 'evaluation',
                    'supplier.status.terminated' => 'terminated',
                ],
                'choice_translation_domain' => 'suppliers',
                'required' => false,
                'disabled' => true,
                // mapped=false: entity status stays untouched regardless of POST value.
                // Status transitions are owned exclusively by LifecycleService.
                'mapped' => false,
            ])
            // @intentional-bind: S22 — written by the step that produces it, shown read-only (disabled fields are not submitted)
            ->add('securityScore', IntegerType::class, [
                'disabled' => true,
                'label' => 'supplier.field.security_score',
                'help' => 'supplier.step_evidence.security_score',
                'required' => false,
                'attr' => [
                    'min' => 0,
                    'max' => 100,
                    'placeholder' => 'supplier.placeholder.security_score',
                ],
            ])
            // @intentional-bind: S22 — written by the step that produces it, shown read-only (disabled fields are not submitted)
            ->add('lastSecurityAssessment', DateType::class, [
                'input' => 'datetime_immutable',
                'disabled' => true,
                'label' => 'supplier.field.last_security_assessment',
                'widget' => 'single_text',
                'required' => false,
                'help' => 'supplier.step_evidence.last_security_assessment',
            ])
            ->add('nextAssessmentDate', DateType::class, [
                'input' => 'datetime_immutable',
                'label' => 'supplier.field.next_assessment_date',
                'help' => 'supplier.help.next_assessment',
                'widget' => 'single_text',
                'required' => false,
            ])
            ->add('assessmentFindings', TextareaType::class, [
                'label' => 'supplier.field.assessment_findings',
                'help' => 'supplier.help.assessment_findings',
                'required' => false,
                'attr' => [
                    'rows' => 4,
                    'placeholder' => 'supplier.placeholder.assessment_findings',
                ],
            ])
            ->add('nonConformities', TextareaType::class, [
                'label' => 'supplier.field.non_conformities',
                'help' => 'supplier.help.non_conformities',
                'required' => false,
                'attr' => [
                    'rows' => 3,
                    'placeholder' => 'supplier.placeholder.non_conformities',
                ],
            ])
            ->add('contractStartDate', DateType::class, [
                'input' => 'datetime_immutable',
                'label' => 'supplier.field.contract_start_date',
                'help' => 'supplier.help.contract_start',
                'widget' => 'single_text',
                'required' => false,
            ])
            ->add('contractEndDate', DateType::class, [
                'input' => 'datetime_immutable',
                'label' => 'supplier.field.contract_end_date',
                'help' => 'supplier.help.contract_end',
                'widget' => 'single_text',
                'required' => false,
            ])
            ->add('securityRequirements', TextareaType::class, [
                'label' => 'supplier.field.security_requirements',
                'help' => 'supplier.help.security_requirements',
                'required' => false,
                'attr' => [
                    'rows' => 4,
                    'placeholder' => 'supplier.placeholder.security_requirements',
                ],
            ])
            ->add('hasISO27001', CheckboxType::class, [
                'label' => 'supplier.field.has_iso27001',
                'required' => false,
            ])
            ->add('hasISO22301', CheckboxType::class, [
                'label' => 'supplier.field.has_iso22301',
                'help' => 'supplier.help.has_iso22301',
                'required' => false,
            ])
            ->add('certifications', TextareaType::class, [
                'label' => 'supplier.field.certifications',
                'help' => 'supplier.help.certifications',
                'required' => false,
                'attr' => [
                    'rows' => 2,
                    'placeholder' => 'supplier.placeholder.certifications',
                ],
            ])
            // ISO 27001 A.5.23: cloud services in use need assessment, security requirements and an exit plan.
            ->add('isCloudService', CheckboxType::class, [
                'label' => 'supplier.field.is_cloud_service',
                'help' => 'supplier.help.is_cloud_service',
                'required' => false,
            ])
            // ISO 27001 A.5.23 / DORA Art. 28 (8): exit strategy — core field, not DORA-only.
            ->add('hasExitStrategy', CheckboxType::class, [
                'label' => 'supplier.field.has_exit_strategy',
                'help' => 'supplier.help.has_exit_strategy',
                'required' => false,
            ])
            // S14 Cluster A C1-05 — expose the existing supportedAssets M2M.
            // Tenant-scoped; tom-select for searchable multi-select UX.
            // ISO 27001 A.5.21 / DORA Art. 28 — supplier-asset linkage.
            ->add('supportedAssets', EntityType::class, [
                'class'         => Asset::class,
                'choice_label'  => 'name',
                'multiple'      => true,
                'expanded'      => false,
                'required'      => false,
                'by_reference'  => false,
                'label'         => 'supplier.field.supported_assets',
                'help'          => 'supplier.help.supported_assets',
                'attr'          => [
                    'data-controller' => 'tom-select',
                ],
                'query_builder' => function ($r) {
                    /** @var AssetRepository $r */
                    $qb = $r->createQueryBuilder('a')->orderBy('a.name', \SortDirection::Ascending);
                    $tenant = $this->tenantContext->getCurrentTenant();
                    if ($tenant !== null) {
                        $qb->andWhere('a.tenant = :tenant')->setParameter('tenant', $tenant);
                    }
                    return $qb;
                },
            ])
        ;

        // ── DSGVO / GDPR processor fields (Art. 28) — privacy module gate ──
        // GDPR Art. 28 (Auftragsverarbeitung / DPA), Art. 44-49 (Drittland-Transfer)
        if ($this->isModuleActive('privacy')) {
            $this->addPrivacyFields($builder);
        }

        // ── DORA ROI (Register of Information) — nis2_dora module gate ─────
        // DORA Art. 28 (Third-Party-Risk), Art. 30 (Sub-Contracting), RTS 2024/1773
        if ($this->isModuleActive('nis2_dora')) {
            $this->addDoraFields($builder);
            // The register of information is the financial entity's own: only organisations with a DORA category maintain the contract.
            if ($tenant?->isDoraObligated() === true) {
                $this->addDoraContractFields($builder, $tenant);
            }
        }

        // ── LkSG fields — lksg module gate (Lieferkettensorgfaltspflicht) ──
        // German Supply Chain Due Diligence Act (LkSG §§ 4-10)
        if ($this->isModuleActive('lksg')) {
            $this->addLksgFields($builder);
        }

        // ── MaRisk outsourcing fields — marisk module gate ────────────────
        // BaFin MaRisk AT 9 (Auslagerungen), non-ICT-Banken-Compliance
        if ($this->isModuleActive('marisk')) {
            $this->addMariskFields($builder);
        }

        // processingLocations is a mapped JSON field with a DataTransformer. The
        // subcontractor chain is no field any more: it is the DoraSubcontractor list (P5).
        if ($builder->has('processingLocations')) {
            $builder->get('processingLocations')->addModelTransformer(new CommaOrLinesListTransformer());
        }
    }

    /**
     * Contract data of the DORA register of information (B_02.01 to B_04.01). Codes come from the EBA lists
     * (English labels); start and end date are the supplier's own contract dates above.
     */
    private function addDoraContractFields(FormBuilderInterface $builder, \App\Entity\Tenant $tenant): void
    {
        $list = fn (string $column): array => array_flip($this->doraCodeLists->allowedValues('B_02.02', $column));
        $country = static fn (string $key): array => [
            'label' => 'supplier.field.' . $key,
            'required' => false,
            'placeholder' => 'supplier.placeholder.dora_not_stated',
            'attr' => ['data-controller' => 'tom-select'],
        ];
        $builder
            // @no-module-gate-required: built only inside the nis2_dora block, for organisations with a DORA category.
            ->add('doraContractReference', TextType::class, ['label' => 'supplier.field.dora_contract_reference', 'help' => 'supplier.help.dora_contract_reference', 'required' => false, 'attr' => ['maxlength' => 50]])
            // @no-module-gate-required: see above.
            ->add('doraArrangementType', ChoiceType::class, ['label' => 'supplier.field.dora_arrangement_type', 'choices' => array_flip($this->doraCodeLists->allowedValues('B_02.01', 'c0020')), 'placeholder' => 'supplier.placeholder.dora_not_stated', 'required' => false])
            // @no-module-gate-required: see above.
            ->add('doraServiceType', ChoiceType::class, ['label' => 'supplier.field.dora_service_type', 'choices' => $list('c0060'), 'placeholder' => 'supplier.placeholder.dora_not_stated', 'required' => false, 'attr' => ['data-controller' => 'tom-select']])
            // @no-module-gate-required: see above.
            ->add('doraAnnualCost', NumberType::class, ['label' => 'supplier.field.dora_annual_cost', 'help' => 'supplier.help.dora_annual_cost', 'required' => false, 'scale' => 2, 'html5' => true])
            // @no-module-gate-required: see above.
            ->add('doraTerminationReason', ChoiceType::class, ['label' => 'supplier.field.dora_termination_reason', 'help' => 'supplier.help.dora_termination_reason', 'choices' => $list('c0090'), 'placeholder' => 'supplier.placeholder.dora_not_stated', 'required' => false])
            // @no-module-gate-required: see above.
            ->add('doraNoticeDaysEntity', IntegerType::class, ['label' => 'supplier.field.dora_notice_days_entity', 'required' => false, 'attr' => ['min' => 0]])
            // @no-module-gate-required: see above.
            ->add('doraNoticeDaysProvider', IntegerType::class, ['label' => 'supplier.field.dora_notice_days_provider', 'required' => false, 'attr' => ['min' => 0]])
            // @no-module-gate-required: see above.
            ->add('doraGoverningLawCountry', CountryType::class, $country('dora_governing_law_country'))
            // @no-module-gate-required: see above.
            ->add('doraServiceCountry', CountryType::class, $country('dora_service_country'))
            // @no-module-gate-required: see above.
            ->add('doraDataStored', ChoiceType::class, ['label' => 'supplier.field.dora_data_stored', 'choices' => ['supplier.choice.yes' => true, 'supplier.choice.no' => false], 'placeholder' => 'supplier.placeholder.dora_not_stated', 'required' => false])
            // @no-module-gate-required: see above.
            ->add('doraDataStorageCountry', CountryType::class, $country('dora_data_storage_country'))
            // @no-module-gate-required: see above.
            ->add('doraDataManagementCountry', CountryType::class, $country('dora_data_management_country'))
            // @no-module-gate-required: see above.
            ->add('doraDataSensitivity', ChoiceType::class, ['label' => 'supplier.field.dora_data_sensitivity', 'choices' => ['supplier.dora_level.low' => 'low', 'supplier.dora_level.medium' => 'medium', 'supplier.dora_level.high' => 'high'], 'placeholder' => 'supplier.placeholder.dora_not_stated', 'required' => false])
            // @no-module-gate-required: see above.
            ->add('doraReliance', ChoiceType::class, ['label' => 'supplier.field.dora_reliance', 'choices' => ['supplier.dora_reliance.not_significant' => 'not_significant', 'supplier.dora_reliance.low' => 'low', 'supplier.dora_reliance.material' => 'material', 'supplier.dora_reliance.full' => 'full'], 'placeholder' => 'supplier.placeholder.dora_not_stated', 'required' => false])
            // @no-module-gate-required: see above.
            ->add('doraSubstitutability', ChoiceType::class, ['label' => 'supplier.field.dora_substitutability', 'help' => 'supplier.help.dora_substitutability', 'choices' => array_flip($this->doraCodeLists->allowedValues('B_07.01', 'c0050')), 'placeholder' => 'supplier.placeholder.dora_not_stated', 'required' => false])
            // @no-module-gate-required: see above.
            ->add('doraSubstitutabilityReason', ChoiceType::class, ['label' => 'supplier.field.dora_substitutability_reason', 'choices' => array_flip($this->doraCodeLists->allowedValues('B_07.01', 'c0060')), 'placeholder' => 'supplier.placeholder.dora_not_stated', 'required' => false])
            // @no-module-gate-required: see above.
            ->add('doraReintegration', ChoiceType::class, ['label' => 'supplier.field.dora_reintegration', 'choices' => array_flip($this->doraCodeLists->allowedValues('B_07.01', 'c0090')), 'placeholder' => 'supplier.placeholder.dora_not_stated', 'required' => false])
            // @no-module-gate-required: see above.
            ->add('doraAlternativesIdentified', ChoiceType::class, ['label' => 'supplier.field.dora_alternatives_identified', 'choices' => ['supplier.choice.yes' => true, 'supplier.choice.no' => false], 'placeholder' => 'supplier.placeholder.dora_not_assessed', 'required' => false])
            // @no-module-gate-required: see above.
            ->add('doraAlternatives', TextType::class, ['label' => 'supplier.field.dora_alternatives', 'required' => false, 'attr' => ['maxlength' => 255]])
            // @no-module-gate-required: see above.
            ->add('doraSupportedFunctions', EntityType::class, [
                'class' => BusinessProcess::class,
                'choice_label' => 'name',
                'multiple' => true,
                'required' => false,
                'label' => 'supplier.field.dora_supported_functions',
                'help' => 'supplier.help.dora_supported_functions',
                'attr' => ['data-controller' => 'tom-select'],
                'query_builder' => static fn (BusinessProcessRepository $r) => $r->createQueryBuilder('p')
                    ->where('p.tenant = :tenant')->andWhere('p.doraFunction = true')
                    ->setParameter('tenant', $tenant)->orderBy('p.name', \SortDirection::Ascending),
            ]);
    }

    /**
     * DSGVO / GDPR fields (Art. 28 processor, Art. 44-49 transfer).
     * Gated by 'privacy' module. Includes the classic DPA fields plus
     * the WS-3 Art. 28 processor-status / transfer-mechanism fields.
     */
    private function addPrivacyFields(FormBuilderInterface $builder): void
    {
        $builder
            ->add('hasDPA', CheckboxType::class, [
                'label' => 'supplier.field.has_dpa',
                'help' => 'supplier.help.has_dpa',
                'required' => false,
            ])
            ->add('dpaSignedDate', DateType::class, [
                'input' => 'datetime_immutable',
                'label' => 'supplier.field.dpa_signed_date',
                'help' => 'supplier.help.dpa_signed',
                'widget' => 'single_text',
                'required' => false,
            ])
            ->add('gdprProcessorStatus', ChoiceType::class, [
                'label' => 'supplier.field.gdpr_processor_status',
                'help' => 'supplier.help.gdpr_processor_status',
                'required' => false,
                'placeholder' => 'supplier.value.na',
                'choices' => [
                    'supplier.gdpr_processor_status.controller' => 'controller',
                    'supplier.gdpr_processor_status.processor' => 'processor',
                    'supplier.gdpr_processor_status.joint_controller' => 'joint_controller',
                    'supplier.gdpr_processor_status.none' => 'none',
                ],
                'choice_translation_domain' => 'suppliers',
            ])
            ->add('gdprTransferMechanism', TextType::class, [
                'label' => 'supplier.field.gdpr_transfer_mechanism',
                'help' => 'supplier.help.gdpr_transfer_mechanism',
                'required' => false,
                'attr' => ['maxlength' => 50, 'placeholder' => 'supplier.placeholder.gdpr_transfer_mechanism'],
            ])
        ;
    }

    /**
     * DORA Register-of-Information (RoI) fields per RTS 2024/1773.
     * Gated by 'nis2_dora' module. Covers DORA Art. 28 third-party-risk
     * + Art. 30 sub-contracting + exit-strategy reporting.
     */
    private function addDoraFields(FormBuilderInterface $builder): void
    {
        $builder
            ->add('isDoraRelevant', CheckboxType::class, [
                'label'    => 'supplier.field.is_dora_relevant',
                'help'     => 'supplier.help.is_dora_relevant',
                'required' => false,
            ])
            ->add('leiCode', TextType::class, [
                'label' => 'supplier.field.lei_code',
                'help' => 'supplier.help.lei_code',
                'required' => false,
                // S14+ §19: HTML5 `pattern` + `title` give browser-native inline
                // validation tooltip on hover and block submission with the
                // native message. Server-side Regex below is the authoritative
                // gate; pattern attr is a UX enhancement only.
                'attr' => [
                    'maxlength' => 20,
                    'placeholder' => 'supplier.placeholder.lei_code',
                    'pattern' => '[A-Z0-9]{18}[0-9]{2}',
                    'title' => 'supplier.help.lei_code_format',
                ],
                // T10.10 — LEI: ISO 17442 — 20 chars, [A-Z0-9]{18}[0-9]{2} checksum.
                'constraints' => [
                    new \Symfony\Component\Validator\Constraints\Regex(
                        pattern: '/^[A-Z0-9]{18}[0-9]{2}$/',
                        message: 'supplier.validation.lei_code.format',
                    ),
                ],
            ])
            ->add('naceCode', TextType::class, [
                'label' => 'supplier.field.nace_code',
                'help' => 'supplier.help.nace_code',
                'required' => false,
                'attr' => [
                    'maxlength' => 10,
                    'placeholder' => 'supplier.placeholder.nace_code',
                    'pattern' => '[0-9]{2}(\.[0-9]{1,2})?',
                    'title' => 'supplier.help.nace_code_format',
                ],
                // T10.10 — NACE Rev.2: 1-2 digits section, optional . + 1-2 digits subclass.
                'constraints' => [
                    new \Symfony\Component\Validator\Constraints\Regex(
                        pattern: '/^[0-9]{2}(\.[0-9]{1,2})?$/',
                        message: 'supplier.validation.nace_code.format',
                    ),
                ],
            ])
            ->add('countryOfHeadOffice', TextType::class, [
                'label' => 'supplier.field.country_of_head_office',
                'help' => 'supplier.help.country_of_head_office',
                'required' => false,
                'attr' => ['maxlength' => 2, 'placeholder' => 'supplier.placeholder.country_of_head_office'],
            ])
            // GDPR Art. 44–49 — third-country transfer safeguards at processor level (M-7)
            ->add('thirdCountryTransfer', CheckboxType::class, [
                'label' => 'supplier.field.third_country_transfer',
                'help' => 'supplier.help.third_country_transfer',
                'required' => false,
            ])
            ->add('transferSafeguards', ChoiceType::class, [
                'label' => 'supplier.field.transfer_safeguards',
                'help' => 'supplier.help.transfer_safeguards',
                'required' => false,
                'placeholder' => 'supplier.value.na',
                'choices' => [
                    'supplier.transfer_safeguards.adequacy_decision' => 'adequacy_decision',
                    'supplier.transfer_safeguards.scc' => 'scc',
                    'supplier.transfer_safeguards.bcr' => 'bcr',
                    'supplier.transfer_safeguards.certification' => 'certification',
                    'supplier.transfer_safeguards.derogation' => 'derogation',
                    'supplier.transfer_safeguards.none' => 'none',
                ],
            ])
            ->add('ictCriticality', ChoiceType::class, [
                'label' => 'supplier.field.ict_criticality',
                'help' => 'supplier.help.ict_criticality',
                'required' => false,
                'placeholder' => 'supplier.value.na',
                'choices' => [
                    'supplier.ict_criticality.non_ict' => 'non_ict',
                    'supplier.ict_criticality.important' => 'important',
                    'supplier.ict_criticality.critical' => 'critical',
                ],
                'choice_translation_domain' => 'suppliers',
            ])
            ->add('ictFunctionType', TextType::class, [
                'label' => 'supplier.field.ict_function_type',
                'help' => 'supplier.help.ict_function_type',
                'required' => false,
                'attr' => ['maxlength' => 100, 'placeholder' => 'supplier.placeholder.ict_function_type'],
            ])
            ->add('substitutability', ChoiceType::class, [
                'label' => 'supplier.field.substitutability',
                'help' => 'supplier.help.substitutability',
                'required' => false,
                'placeholder' => 'supplier.value.na',
                'choices' => [
                    'supplier.substitutability.easy' => 'easy',
                    'supplier.substitutability.medium' => 'medium',
                    'supplier.substitutability.hard' => 'hard',
                ],
                'choice_translation_domain' => 'suppliers',
            ])
            ->add('hasSubcontractors', CheckboxType::class, [
                'label' => 'supplier.field.has_subcontractors',
                'help' => 'supplier.help.has_subcontractors',
                'required' => false,
            ])
            // Mapped JSON field — CommaOrLinesListTransformer handles
            // comma/semicolon/newline-delimited input.
            ->add('processingLocations', JsonOrLinesTextareaType::class, [
                'label' => 'supplier.field.processing_locations',
                'help' => 'supplier.help.processing_locations',
                'required' => false,
                'attr' => ['rows' => 2, 'placeholder' => 'supplier.placeholder.processing_locations'],
            ])
            ->add('lastDoraAuditDate', DateType::class, [
                'input' => 'datetime_immutable',
                'label' => 'supplier.field.last_dora_audit_date',
                'help' => 'supplier.help.last_dora_audit_date',
                'widget' => 'single_text',
                'required' => false,
            ])
        ;
    }

    /**
     * LkSG (Lieferkettensorgfaltspflichtengesetz) fields.
     * Gated by 'lksg' module. Covers German Supply Chain Due Diligence Act
     * §§ 4-10 (risk analysis, complaint mechanism, prevention measures).
     */
    private function addLksgFields(FormBuilderInterface $builder): void
    {
        $builder
            ->add('lksgReportingObligation', CheckboxType::class, [
                'label' => 'supplier.field.lksg_reporting_obligation',
                'help' => 'supplier.help.lksg_reporting_obligation',
                'required' => false,
            ])
            ->add('lksgRiskCategory', ChoiceType::class, [
                'label' => 'supplier.field.lksg_risk_category',
                'help' => 'supplier.help.lksg_risk_category',
                'required' => false,
                'placeholder' => 'supplier.placeholder.lksg_risk_category',
                'choices' => [
                    'supplier.lksg_risk.low' => 'low',
                    'supplier.lksg_risk.medium' => 'medium',
                    'supplier.lksg_risk.high' => 'high',
                    'supplier.lksg_risk.critical' => 'critical',
                ],
                'choice_translation_domain' => 'suppliers',
            ])
            ->add('lksgHumanRightsRiskScore', IntegerType::class, [
                'label' => 'supplier.field.lksg_human_rights_risk_score',
                'help' => 'supplier.help.lksg_human_rights_risk_score',
                'required' => false,
                'attr' => ['min' => 0, 'max' => 100],
            ])
            ->add('lksgEnvironmentalRiskScore', IntegerType::class, [
                'label' => 'supplier.field.lksg_environmental_risk_score',
                'help' => 'supplier.help.lksg_environmental_risk_score',
                'required' => false,
                'attr' => ['min' => 0, 'max' => 100],
            ])
            ->add('lksgRiskAnalysisDate', DateType::class, [
                'input' => 'datetime_immutable',
                'label' => 'supplier.field.lksg_risk_analysis_date',
                'help' => 'supplier.help.lksg_risk_analysis_date',
                'widget' => 'single_text',
                'required' => false,
            ])
            ->add('lksgComplaintMechanism', TextareaType::class, [
                'label' => 'supplier.field.lksg_complaint_mechanism',
                'help' => 'supplier.help.lksg_complaint_mechanism',
                'required' => false,
                'attr' => ['rows' => 3],
            ])
            ->add('lksgPreventionMeasures', TextareaType::class, [
                'label' => 'supplier.field.lksg_prevention_measures',
                'help' => 'supplier.help.lksg_prevention_measures',
                'required' => false,
                'attr' => ['rows' => 3],
            ])
        ;
    }

    private function addMariskFields(FormBuilderInterface $builder): void
    {
        $builder
            ->add('outsourcingClassification', ChoiceType::class, [
                'choices' => [
                    'supplier.marisk.outsourcing_classification.substantial' => 'substantial',
                    'supplier.marisk.outsourcing_classification.non_substantial' => 'non_substantial',
                ],
                'choice_translation_domain' => 'suppliers',
                'label' => 'supplier.marisk.field.outsourcing_classification',
                'required' => false,
                'placeholder' => 'supplier.marisk.placeholder.outsourcing_classification',
                'help' => 'supplier.marisk.help.outsourcing_classification',
            ])
            ->add('outsourcingDueDiligenceCompleted', CheckboxType::class, [
                'label' => 'supplier.marisk.field.outsourcing_due_diligence_completed',
                'required' => false,
                'help' => 'supplier.marisk.help.outsourcing_due_diligence_completed',
            ])
            ->add('outsourcingDueDiligenceDate', DateType::class, [
                'label' => 'supplier.marisk.field.outsourcing_due_diligence_date',
                'widget' => 'single_text',
                'required' => false,
                'help' => 'supplier.marisk.help.outsourcing_due_diligence_date',
            ])
            ->add('outsourcingExitStrategy', TextareaType::class, [
                'label' => 'supplier.marisk.field.outsourcing_exit_strategy',
                'required' => false,
                'attr' => ['rows' => 4],
                'help' => 'supplier.marisk.help.outsourcing_exit_strategy',
            ])
            ->add('bafinNotificationRequired', CheckboxType::class, [
                'label' => 'supplier.marisk.field.bafin_notification_required',
                'required' => false,
                'help' => 'supplier.marisk.help.bafin_notification_required',
            ])
            ->add('bafinNotificationDate', DateType::class, [
                'label' => 'supplier.marisk.field.bafin_notification_date',
                'widget' => 'single_text',
                'required' => false,
            ])
            ->add('riskBearingCapacityImpact', TextareaType::class, [
                'label' => 'supplier.marisk.field.risk_bearing_capacity_impact',
                'required' => false,
                'attr' => ['rows' => 3],
            ])
            // @intentional-bind: S12 — set only by an approved Leitungsentscheidung (ManagementDecisionService), shown read-only
            ->add('boardLevelRiskAcceptance', CheckboxType::class, [
                'label' => 'supplier.marisk.field.board_level_risk_acceptance',
                'required' => false,
                'disabled' => true,
                'help' => 'supplier.marisk.help.board_level_risk_acceptance_decision',
            ])
            ->add('complianceFunctionInvolvement', CheckboxType::class, [
                'label' => 'supplier.marisk.field.compliance_function_involvement',
                'required' => false,
            ])
            ->add('internalAuditFunctionInvolvement', CheckboxType::class, [
                'label' => 'supplier.marisk.field.internal_audit_function_involvement',
                'required' => false,
            ])
        ;
    }

    /**
     * SectionPolicy — covers ALL fields including module-gated ones.
     * Module-gated fields (privacy, nis2_dora, lksg, marisk) are listed here so the
     * section-map is always complete. Fields not built by buildForm() are silently
     * ignored by _auto_form.html.twig.
     *
     * Sections map (DORA Art. 28 · Lieferanten-Management):
     * - overview:           core identification
     * - contact:            contact information
     * - risk_assessment:    security scoring + assessment schedule
     * - contract:           contract dates + requirements + certifications
     * - privacy:            GDPR Art. 28 — processor fields (privacy module)
     * - tier_classification: DORA Art. 28 ROI fields (nis2_dora module)
     * - lksg:               German Supply Chain Due Diligence Act (lksg module)
     * - marisk:             BaFin MaRisk AT 9 outsourcing fields (marisk module)
     *
     * @return array<string, list<string>>
     */
    public static function getSectionMap(): array
    {
        return [
            'overview' => [
                'name',
                'inIsmsScope',
                'description',
                'criticality',
                'status',
                'serviceProvided',
            ],
            'contact' => [
                'contactPersonUser',
                'contactPersonRef',
                'contactDeputyPersons',
                'email',
                'phone',
                'address',
            ],
            'risk_assessment' => [
                'securityScore',
                'lastSecurityAssessment',
                'nextAssessmentDate',
                'assessmentFindings',
                'nonConformities',
            ],
            'contract' => [
                'contractStartDate',
                'contractEndDate',
                'securityRequirements',
                'hasISO27001',
                'hasISO22301',
                'certifications',
                'isCloudService',
                'hasExitStrategy',
            ],
            // S14 Cluster A C1-05 — supplier ↔ asset linkage (ISO 27001 A.5.21).
            'linkage' => [
                'supportedAssets',
            ],
            'privacy' => [
                'hasDPA',
                'dpaSignedDate',
                'gdprProcessorStatus',
                'gdprTransferMechanism',
            ],
            'tier_classification' => [
                'isDoraRelevant',
                'leiCode',
                'naceCode',
                'countryOfHeadOffice',
                'thirdCountryTransfer',
                'transferSafeguards',
                'ictCriticality',
                'ictFunctionType',
                'substitutability',
                'hasSubcontractors',
                'processingLocations',
                'lastDoraAuditDate',
            ],
            'dora_contract' => [
                'doraContractReference', 'doraArrangementType', 'doraServiceType', 'doraAnnualCost', 'doraTerminationReason',
                'doraNoticeDaysEntity', 'doraNoticeDaysProvider', 'doraGoverningLawCountry', 'doraServiceCountry',
                'doraDataStored', 'doraDataStorageCountry', 'doraDataManagementCountry', 'doraDataSensitivity', 'doraReliance',
                'doraSubstitutability', 'doraSubstitutabilityReason', 'doraReintegration', 'doraAlternativesIdentified', 'doraAlternatives',
                'doraSupportedFunctions',
            ],
            'lksg' => [
                'lksgReportingObligation',
                'lksgRiskCategory',
                'lksgHumanRightsRiskScore',
                'lksgEnvironmentalRiskScore',
                'lksgRiskAnalysisDate',
                'lksgComplaintMechanism',
                'lksgPreventionMeasures',
            ],
            'marisk' => [
                'outsourcingClassification',
                'outsourcingDueDiligenceCompleted',
                'outsourcingDueDiligenceDate',
                'outsourcingExitStrategy',
                'bafinNotificationRequired',
                'bafinNotificationDate',
                'riskBearingCapacityImpact',
                'boardLevelRiskAcceptance',
                'complianceFunctionInvolvement',
                'internalAuditFunctionInvolvement',
            ],
        ];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Supplier::class,
            'translation_domain' => 'suppliers',
        ]);
    }
}
