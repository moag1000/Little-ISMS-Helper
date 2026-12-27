<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Asset;
use App\Entity\ElementaryThreat;
use App\Entity\Location;
use App\Entity\Person;
use App\Entity\Risk;
use App\Entity\Supplier;
use App\Entity\ThreatIntelligence;
use App\Entity\User;
use App\Entity\Vulnerability;
use App\Enum\RiskStatus;
use App\Enum\TreatmentStrategy;
use App\Form\Trait\ModuleAwareFormTrait;
use App\Form\Trait\OwnerPickerFormTrait;
use App\Form\Type\OwnerUserType;
use App\Form\Util\DerivedField;
use App\Form\Util\LegacyFreeTextField;
use App\Risk\RiskMatrixThresholds;
use App\Risk\RiskScaleProvider;
use App\Security\FieldVisibilityResolver;
use App\Service\ModuleConfigurationService;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

final class RiskType extends AbstractType implements SectionMapInterface
{
    use ModuleAwareFormTrait;
    use OwnerPickerFormTrait;

    public function __construct(
        private readonly ModuleConfigurationService $moduleConfiguration,
        private readonly Security $security,
        private readonly RiskScaleProvider $riskScale,
        private readonly TranslatorInterface $translator,
        private readonly FieldVisibilityResolver $fieldVisibility,
    ) {
    }

    /**
     * A 1–5 level select: "3 – Möglich · einmal im Jahr" (generic label plus
     * what the level means in this organisation, when defined).
     *
     * @return array<string, mixed>
     */
    private function levelField(string $axis, string $label, string $help, bool $required): array
    {
        $criteria = $this->riskScale->criteria()[$axis];
        $prefix = $axis === 'impact' ? 'risk.matrix.impact_label.' : 'risk.matrix.likelihood.';
        $choices = [];
        for ($level = 1; $level <= RiskMatrixThresholds::LEVELS; ++$level) {
            $text = sprintf('%d – %s', $level, $this->translator->trans($prefix . $level, [], 'risk'));
            if (($criteria[$level] ?? '') !== '') {
                $text .= ' · ' . $criteria[$level];
            }
            $choices[$text] = $level;
        }

        return [
            'label' => $label,
            'required' => $required,
            'choices' => $choices,
            'choice_translation_domain' => false,
            'placeholder' => $required ? 'risk.placeholder.level' : 'risk.placeholder.level_optional',
            'help' => $help,
        ];
    }

    /** One rule for form, detail page and API: {@see FieldVisibilityResolver}. */
    private function mayView(string $fieldKey): bool
    {
        return $this->fieldVisibility->mayView('Risk', $fieldKey, $this->security->getUser());
    }

    // Owner pre-fill — UX-Polish
    protected function getSecurityForOwnerPicker(): ?Security
    {
        return $this->security;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => 'risk.field.title',
                'required' => true,
                'attr' => [
                    'maxlength' => 255,
                    'placeholder' => 'risk.placeholder.title',
                ],
            ])
            ->add('category', ChoiceType::class, [
                'label' => 'risk.field.category',
                'choices' => [
                    'risk.category.financial' => 'financial',
                    'risk.category.operational' => 'operational',
                    'risk.category.compliance' => 'compliance',
                    'risk.category.strategic' => 'strategic',
                    'risk.category.reputational' => 'reputational',
                    'risk.category.security' => 'security',
                ],
                'placeholder' => 'risk.placeholder.category',
                'required' => true,
                'help' => 'risk.help.category',
                                    'choice_translation_domain' => 'risk',
            ])
            ->add('description', TextareaType::class, [
                'label' => 'risk.field.description',
                'required' => true,
                'attr' => [
                    'rows' => 4,
                    'placeholder' => 'risk.placeholder.description',
                ],
                'help' => 'risk.help.description',
            ])
            ->add('threat', TextareaType::class, [
                'label' => 'risk.field.threat',
                'required' => false,
                'attr' => [
                    'rows' => 3,
                    'placeholder' => 'risk.placeholder.threat',
                ],
                'help' => 'risk.help.threat',
            ])
            ->add('vulnerability', TextareaType::class, [
                'label' => 'risk.field.vulnerability',
                'required' => false,
                'attr' => [
                    'rows' => 3,
                    'placeholder' => 'risk.placeholder.vulnerability',
                ],
                'help' => 'risk.help.vulnerability',
            ])
            // Risk Subject - At least one must be selected (Asset, Person, Location, or Supplier)
            ->add('asset', EntityType::class, [
                'label' => 'risk.field.asset',
                'class' => Asset::class,
                'choice_label' => 'name',
                'placeholder' => 'risk.placeholder.asset',
                'required' => false,
                'help' => 'risk.help.asset',
                'attr' => [
                    'class' => 'risk-subject-field',
                ],
            ])
            ->add('person', EntityType::class, [
                'label' => 'risk.field.person',
                'class' => Person::class,
                'choice_label' => fn (Person $person): ?string => $person->getFullName(),
                'placeholder' => 'risk.placeholder.person',
                'required' => false,
                'attr' => [
                    'class' => 'risk-subject-field',
                ],
            ])
            ->add('location', EntityType::class, [
                'label' => 'risk.field.location',
                'class' => Location::class,
                'choice_label' => 'name',
                'placeholder' => 'risk.placeholder.location',
                'required' => false,
                'attr' => [
                    'class' => 'risk-subject-field',
                ],
            ])
            ->add('supplier', EntityType::class, [
                'label' => 'risk.field.supplier',
                'class' => Supplier::class,
                'choice_label' => 'name',
                'placeholder' => 'risk.placeholder.supplier',
                'required' => false,
                'attr' => [
                    'class' => 'risk-subject-field',
                ],
            ])
            // ISO 27001 6.1.2 b/d: levels carry the organisation's meaning
            // (Risikokriterien), so two assessors pick the same level.
            ->add('probability', ChoiceType::class, $this->levelField('probability', 'risk.field.probability', 'risk.help.probability', true))
            ->add('impact', ChoiceType::class, $this->levelField('impact', 'risk.field.impact', 'risk.help.impact', true))
            ->add('residualProbability', ChoiceType::class, $this->levelField('probability', 'risk.field.residual_probability', 'risk.help.residual_probability', false))
            ->add('residualImpact', ChoiceType::class, $this->levelField('impact', 'risk.field.residual_impact', 'risk.help.residual_impact', false))
        ;
        // S12 / ISO 27001 6.1.3 f, 8.3: the residual risk is what the approver accepted. While the
        // acceptance stands it does not change by editing; a new rating goes through a new
        // acceptance request (re-evaluation ends the old acceptance).
        foreach (['residualProbability', 'residualImpact'] as $field) {
            DerivedField::readOnlyWhen($builder, $field, static fn (Risk $risk): ?array => $risk->isFormallyAccepted()
                ? ['risk.help.residual_frozen_while_accepted', []]
                : null);
        }

        // ── Risk Owner cluster ───────────────────────────────
        // Replaces 3 hand-rolled add() calls (riskOwner / riskOwnerPerson /
        // riskOwnerDeputyPersons). Risk has no legacy free-text field.
        // #1600: owner and deputies identify persons (FIELD_ROLE_MAP, ROLE_MANAGER); an edit form that shows them
        // to somebody the detail page and the REST API withhold them from would read what is closed. A NEW risk
        // has nothing to read, and a plain user must name its owner (S28: not themselves), so creation keeps them.
        $isNew = !($options['data'] ?? null) instanceof Risk || $options['data']->getId() === null;
        if ($isNew || ($this->mayView('owner') && $this->mayView('ownerPerson') && $this->mayView('ownerDeputies'))) {
            $this->addOwnerPicker($builder, [
                'user_field'         => 'riskOwner',
                'person_field'       => 'riskOwnerPerson',
                'deputies_field'     => 'riskOwnerDeputyPersons',
                'translation_prefix' => 'risk',
                'user_label'         => 'risk.field.risk_owner',
                'user_placeholder'   => 'risk.placeholder.risk_owner',
                'user_help'          => 'risk.help.risk_owner',
                'person_label'       => 'risk.field.risk_owner_person',
                'person_placeholder' => 'risk.placeholder.risk_owner_person',
                'person_help'        => 'risk.help.risk_owner_person',
                'deputies_label'     => 'risk.field.risk_owner_deputies',
                'deputies_help'      => 'risk.help.risk_owner_deputies',
                // Owner pre-fill — UX-Polish
                'default_to_current_user' => true,
            ]);
        }

        $builder
            ->add('treatmentStrategy', EnumType::class, [
                'label' => 'risk.field.treatment_strategy',
                'class' => TreatmentStrategy::class,
                'choice_label' => fn (TreatmentStrategy $t): string => 'risk.treatment.' . $t->value,
                'placeholder' => 'risk.placeholder.treatment_strategy',
                'required' => false,
                'help' => 'risk.help.treatment',
                'choice_translation_domain' => 'risk',
            ])
            ->add('treatmentDescription', TextareaType::class, [
                'label' => 'risk.field.treatment_description',
                'required' => false,
                'attr' => [
                    'rows' => 4,
                    'placeholder' => 'risk.placeholder.treatment_description',
                ],
            ])
            // Who accepted and when is written by RiskAcceptanceWorkflowService
            // (approval by the level's role, ISO 27005 / 27001 6.1.3 f) and only
            // shown here — typing an approval by hand would forge the evidence.
            // @intentional-bind: shown read-only, disabled fields are not submitted, the workflow's value stays
            ->add('acceptanceApprovedByUser', OwnerUserType::class, [
                'label' => 'risk.field.acceptance_approved_by',
                'choice_label' => fn (User $u): string => $u->getFullName() . ' (' . $u->getEmail() . ')',
                'required' => false,
                'disabled' => true,
                'help' => 'risk.help.acceptance_set_by_workflow',
                'placeholder' => 'risk.placeholder.acceptance_approved_by_user',
            ])
            // @intentional-bind: shown read-only, disabled fields are not submitted, the workflow's value stays
            ->add('acceptanceApprovedBy', TextType::class, [
                'label' => 'risk.field.acceptance_approved_by_legacy',
                'required' => false,
                'attr' => [
                    'maxlength' => 100,
                    'placeholder' => 'risk.placeholder.acceptance_approved_by',
                ],
                'disabled' => true,
                'help' => 'risk.help.acceptance_set_by_workflow',
            ])
            // @intentional-bind: shown read-only, disabled fields are not submitted, the workflow's value stays
            ->add('acceptanceApprovedAt', DateType::class, [
                'input' => 'datetime_immutable',
                'label' => 'risk.field.acceptance_approved_at',
                'widget' => 'single_text',
                'required' => false,
                'disabled' => true,
                'help' => 'risk.help.acceptance_set_by_workflow',
            ])
            // S12: reason and expiry belong to the acceptance request ("Akzeptanz beantragen")
            // and are approved with it — typing them here faked a pending request or moved the
            // expiry of a granted acceptance without a new approval.
            // @intentional-bind: shown read-only, disabled fields are not submitted, the request's value stays
            ->add('acceptanceJustification', TextareaType::class, [
                'label' => 'risk.field.acceptance_justification',
                'required' => false,
                'disabled' => true,
                'attr' => ['rows' => 3],
                'help' => 'risk.help.acceptance_set_by_request',
            ])
            // ISO 27001 Cl. 8.3: acceptance must carry an
            // expiry / re-evaluation date so accepted risks do not "expire
            // silent" after the approver leaves the org or threat changes.
            // @intentional-bind: shown read-only, disabled fields are not submitted, the request's value stays
            ->add('acceptanceExpiryDate', DateType::class, [
                'input' => 'datetime_immutable',
                'label' => 'risk.field.acceptance_expiry_date',
                'widget' => 'single_text',
                'required' => false,
                'disabled' => true,
                'help' => 'risk.help.acceptance_set_by_request',
            ])
            // ── Risk-Decision Audit-Trail (ISO 27001 Cl. 6.1.3) ──────────────
            // 5 entity-fields. Required for full
            // decision-rationale documentation distinct from "acceptance"
            // (acceptance = WHO/WHEN agreed; decision = WHY likelihood/impact
            // ratings + WHY overall decision were chosen).
            ->add('likelihoodJustification', TextareaType::class, [
                'label' => 'risk.field.likelihood_justification',
                'required' => false,
                'help' => 'risk.help.likelihood_justification',
                'attr' => ['rows' => 3],
            ])
            ->add('impactJustification', TextareaType::class, [
                'label' => 'risk.field.impact_justification',
                'required' => false,
                'help' => 'risk.help.impact_justification',
                'attr' => ['rows' => 3],
            ])
            ->add('decisionRationale', TextareaType::class, [
                'label' => 'risk.field.decision_rationale',
                'required' => false,
                'help' => 'risk.help.decision_rationale',
                'attr' => ['rows' => 3],
            ])
            // S12 / ISO 27001 6.1.3 f: the treatment decision is approved with the action
            // "Behandlung freigeben" on the risk page (who + when from the login), never picked here.
            // @intentional-bind: shown read-only, disabled fields are not submitted, the action's value stays
            ->add('decisionApprovedByUser', OwnerUserType::class, [
                'label' => 'risk.field.decision_approved_by_user',
                'choice_label' => fn (User $u) => $u->getFullName() ?: $u->getEmail(),
                'required' => false,
                'disabled' => true,
                'help' => 'risk.help.decision_approved_by_action',
                'placeholder' => '—',
            ])
            // @intentional-bind: shown read-only, disabled fields are not submitted, the action's value stays
            ->add('decisionApprovalDate', DateType::class, [
                'label' => 'risk.field.decision_approval_date',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
                'disabled' => true,
                'help' => 'risk.help.decision_approved_by_action',
            ])
            // ── Status field is READ-ONLY (Lifecycle-bypass fix) ──────────────
            // Owned by `risk_lifecycle`. YAML 4-eyes on `accept`.
            // Transitions via LifecycleService::transition() only.
            ->add('status', EnumType::class, [
                'label' => 'risk.field.status',
                'help' => 'risk.help.status_readonly',
                'class' => RiskStatus::class,
                'choice_label' => fn (RiskStatus $s): string => 'risk.status.' . $s->value,
                'required' => false,
                'disabled' => true,
                // mapped=false: entity status stays untouched regardless of POST value.
                // Status transitions are owned exclusively by LifecycleService.
                'mapped' => false,
                'choice_translation_domain' => 'risk',
            ])
            ->add('reviewDate', DateType::class, [
                'input' => 'datetime_immutable',
                'label' => 'risk.field.review_date',
                'widget' => 'single_text',
                'required' => false,
                'help' => 'risk.help.review_date',
            ])
        ;

        // ── DSGVO/GDPR Risk Assessment Extension — only when 'privacy' module active.
        // DSGVO Art. 24 + Art. 32 + Art. 35 — risk-of-rights-and-freedoms-of-natural-persons
        // assessment. Without privacy-module these fields would be noise.
        if ($this->isModuleActive('privacy')) {
            $this->addGdprFields($builder);
        }

        // ── Vulnerability & Threat-Intel cross-link — only when 'vulnerability_intel'
        // module is active. CVE/CVSS pivoting + threat-intel correlation is a
        // niche capability (NIS2 Art. 21.2(e) + DORA Art. 22 use-case).
        if ($this->isModuleActive('vulnerability_intel')) {
            $this->addVulnerabilityIntelFields($builder);
            // P5: with the threat catalogue and the vulnerability register at hand, the
            // free texts stay only while filled — one list, not two.
            LegacyFreeTextField::hideWhenEmpty($builder, 'threat');
            LegacyFreeTextField::hideWhenEmpty($builder, 'vulnerability');
        }

        // ── BSI 200-3: elementary threat (G 0.x) this risk assesses — only with the BSI module.
        if ($this->isModuleActive('bsi_grundschutz')) {
            $builder->add('elementaryThreat', EntityType::class, [
                'label' => 'risk.field.elementary_threat',
                'class' => ElementaryThreat::class,
                'choice_label' => static fn (ElementaryThreat $t): string => $t->getThreatId() . ' ' . $t->getName(),
                'query_builder' => static fn (\Doctrine\ORM\EntityRepository $r) => $r->createQueryBuilder('t')->orderBy('t.id', \SortDirection::Ascending),
                'required' => false,
                'placeholder' => 'risk.placeholder.elementary_threat',
                'help' => 'risk.help.elementary_threat',
            ]);
        }

        // ── Quantitative Risk (SLE/ARO/ALE) — only when 'risk_quant' module active.
        // NIST SP 800-30 / ISO 27005 monetary quantification. Supplementary only —
        // qualitative probability×impact stays the default primary scoring.
        if ($this->isModuleActive('risk_quant') && $this->mayView('sle') && $this->mayView('aro')) {
            $this->addQuantitativeFields($builder);
        }
    }

    /**
     * DSGVO Art. 35 (DPIA) / Art. 32 (Risk-of-Processing) fields.
     * Only added when 'privacy' module is active.
     */
    private function addGdprFields(FormBuilderInterface $builder): void
    {
        $builder
            ->add('involvesPersonalData', CheckboxType::class, [
                'label' => 'risk.field.involves_personal_data',
                'required' => false,
                'help' => 'risk.help.involves_personal_data',
            ])
            ->add('involvesSpecialCategoryData', CheckboxType::class, [
                'label' => 'risk.field.involves_special_category_data',
                'required' => false,
                'help' => 'risk.help.involves_special_category_data',
            ])
            ->add('legalBasis', ChoiceType::class, [
                'label' => 'risk.field.legal_basis',
                'choices' => [
                    'risk.legal_basis.consent' => 'consent',
                    'risk.legal_basis.contract' => 'contract',
                    'risk.legal_basis.legal_obligation' => 'legal_obligation',
                    'risk.legal_basis.vital_interests' => 'vital_interests',
                    'risk.legal_basis.public_task' => 'public_task',
                    'risk.legal_basis.legitimate_interests' => 'legitimate_interests',
                ],
                'placeholder' => 'risk.placeholder.legal_basis',
                'required' => false,
                'help' => 'risk.help.legal_basis',
                'choice_translation_domain' => 'risk',
            ])
            ->add('processingScale', ChoiceType::class, [
                'label' => 'risk.field.processing_scale',
                'choices' => [
                    'risk.processing_scale.small' => 'small',
                    'risk.processing_scale.medium' => 'medium',
                    'risk.processing_scale.large_scale' => 'large_scale',
                ],
                'placeholder' => 'risk.placeholder.processing_scale',
                'required' => false,
                'help' => 'risk.help.processing_scale',
                'choice_translation_domain' => 'risk',
            ])
            ->add('requiresDPIA', CheckboxType::class, [
                'label' => 'risk.field.requires_dpia',
                'required' => false,
                'help' => 'risk.help.requires_dpia',
            ])
            ->add('dataSubjectImpact', TextareaType::class, [
                'label' => 'risk.field.data_subject_impact',
                'required' => false,
                'attr' => [
                    'rows' => 3,
                    'placeholder' => 'risk.placeholder.data_subject_impact',
                ],
                'help' => 'risk.help.data_subject_impact',
            ])
        ;
    }

    /**
     * Monetary quantitative risk fields (SLE/ARO).
     * ALE = SLE × ARO is computed on the entity (not stored), shown on the show-page.
     * Only added when 'risk_quant' module is active.
     */
    private function addQuantitativeFields(FormBuilderInterface $builder): void
    {
        $builder
            ->add('singleLossExpectancy', IntegerType::class, [
                'label' => 'risk.quant.field.sle',
                'required' => false,
                'attr' => [
                    'min' => 0,
                    'placeholder' => 'risk.quant.placeholder.sle',
                ],
                'help' => 'risk.quant.help.sle',
            ])
            ->add('annualRateOfOccurrence', NumberType::class, [
                'label' => 'risk.quant.field.aro',
                'required' => false,
                'scale' => 4,
                'attr' => [
                    'min' => '0',
                    'step' => '0.01',
                    'placeholder' => 'risk.quant.placeholder.aro',
                ],
                'help' => 'risk.quant.help.aro',
            ])
        ;
    }

    /**
     * CVE/CVSS Vulnerability + MITRE/STIX Threat-Intelligence cross-links.
     * Only added when 'vulnerability_intel' module is active.
     */
    private function addVulnerabilityIntelFields(FormBuilderInterface $builder): void
    {
        $builder
            ->add('threatIntelligence', EntityType::class, [
                'label' => 'risk.field.threat_intelligence',
                'class' => ThreatIntelligence::class,
                'choice_label' => fn (ThreatIntelligence $t): string => (string) ($t->getTitle() ?? ''),
                'required' => false,
                'placeholder' => 'risk.placeholder.threat_intelligence',
                'help' => 'risk.help.threat_intelligence',
            ])
            ->add('linkedVulnerability', EntityType::class, [
                'label' => 'risk.field.linked_vulnerability',
                'class' => Vulnerability::class,
                'choice_label' => fn (Vulnerability $v): string => ($v->getCveId() ?? '') . ' — ' . ($v->getTitle() ?? ''),
                'required' => false,
                'placeholder' => 'risk.placeholder.linked_vulnerability',
                'help' => 'risk.help.linked_vulnerability',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        // Form-level Callback
        // constraints removed — entity-level Assert\Callback methods
        // validateOwnerEitherOr() + validateSubjectBound() on App\Entity\Risk
        // now own these rules so both the form-submit path AND the
        // API Platform write-paths (POST/PUT) hit the same gate.
        $resolver->setDefaults([
            'data_class' => Risk::class,
            'translation_domain' => 'risk',
        ]);
    }

    /**
     * SectionPolicy — ISO 27001 Cl. 6.1.2 structure.
     *
     * Module-conditional fields are included (privacy, vulnerability_intel)
     * to prevent Sonstiges-leakage when those modules are active.
     *
     * @return array<string, list<string>>
     */
    public static function getSectionMap(): array
    {
        return [
            'overview' => [
                'title',
                'category',
                'description',
                'threat',
                'vulnerability',
            ],
            'details' => [
                'asset',
                'person',
                'location',
                'supplier',
            ],
            'risk_assessment' => [
                'probability',
                'impact',
                'residualProbability',
                'residualImpact',
                // vulnerability_intel module fields (NIS2/DORA — conditional)
                'threatIntelligence',
                'linkedVulnerability',
                // bsi_grundschutz module field
                'elementaryThreat',
            ],
            'treatment' => [
                'treatmentStrategy',
                'treatmentDescription',
            ],
            'acceptance' => [
                'acceptanceApprovedByUser',
                'acceptanceApprovedBy',
                'acceptanceApprovedAt',
                'acceptanceJustification',
                'acceptanceExpiryDate',
            ],
            // Decision-trail audit fields.
            // ISO 27001 Cl. 6.1.2.d (likelihood/impact justifications) +
            // Cl. 6.1.3 e + Cl. 8.3 (treatment decision rationale +
            // approver + approval date), grouped into a dedicated section.
            'decision_trail' => [
                'likelihoodJustification',
                'impactJustification',
                'decisionRationale',
                'decisionApprovedByUser',
                'decisionApprovalDate',
            ],
            // privacy module fields (DSGVO Art. 24/32/35 — conditional)
            'privacy' => [
                'involvesPersonalData',
                'involvesSpecialCategoryData',
                'legalBasis',
                'processingScale',
                'requiresDPIA',
                'dataSubjectImpact',
            ],
            // Quantitative risk fields (risk_quant module — conditional)
            'risk_quant' => [
                'singleLossExpectancy',
                'annualRateOfOccurrence',
            ],
            'audit_metadata' => [
                'riskOwner',
                'riskOwnerPerson',
                'riskOwnerDeputyPersons',
                'status',
                'reviewDate',
            ],
        ];
    }
}
