<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Asset;
use App\Entity\Person;
use App\Entity\ThreatIntelligence;
use App\Entity\User;
use App\Form\Entry\IocEntryType;
use App\Form\SectionMapInterface;
use App\Form\Trait\ModuleAwareFormTrait;
use App\Form\Type\JsonTagsType;
use App\Form\Type\OwnerUserType;
use App\Service\ModuleConfigurationService;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Form type for ThreatIntelligence.
 *
 * Note: ThreatIntelligence is primarily managed via API Platform (REST).
 * This FormType is provided for future web-controller integration and
 * covers all user-editable fields including the Tri-State assignee slot.
 */
final class ThreatIntelligenceType extends AbstractType implements SectionMapInterface
{
    use ModuleAwareFormTrait;

    public function __construct(
        private readonly ModuleConfigurationService $moduleConfiguration,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => 'field.title',
                'required' => true,
                'attr' => [
                    'maxlength' => 255,
                    'placeholder' => 'placeholder.title',
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'field.description',
                'required' => true,
                'attr' => [
                    'rows' => 4,
                    'placeholder' => 'placeholder.description',
                ],
            ])
            ->add('threatType', ChoiceType::class, [
                'label' => 'field.threat_type',
                'choices' => [
                    'type.malware' => 'malware',
                    'type.phishing' => 'phishing',
                    'type.ransomware' => 'ransomware',
                    'type.ddos' => 'ddos',
                    'type.zero_day' => 'zero_day',
                    'type.apt' => 'apt',
                    'type.insider_threat' => 'insider_threat',
                    'type.social_engineering' => 'social_engineering',
                    'type.data_breach' => 'data_breach',
                    'type.vulnerability' => 'vulnerability',
                    'type.other' => 'other',
                ],
                'required' => true,
                'choice_translation_domain' => 'threat',
            ])
            ->add('severity', ChoiceType::class, [
                'label' => 'field.severity',
                'choices' => [
                    'severity.critical' => 'critical',
                    'severity.high' => 'high',
                    'severity.medium' => 'medium',
                    'severity.low' => 'low',
                    'severity.informational' => 'informational',
                ],
                'required' => true,
                'choice_translation_domain' => 'threat',
            ])
            ->add('source', TextType::class, [
                'label' => 'field.source',
                'required' => false,
                'attr' => [
                    'maxlength' => 255,
                    'placeholder' => 'placeholder.source',
                ],
            ])
            ->add('cveId', TextType::class, [
                'label' => 'field.cve_id',
                'required' => false,
                'attr' => [
                    'maxlength' => 255,
                    'placeholder' => 'placeholder.cve_id',
                ],
            ])
            // ── Status field is READ-ONLY (Lifecycle-bypass fix, ) ──
            // Owned by `threat_intelligence_lifecycle`. NIS2 Art. 21(2)e +
            // ISO 27001 A.5.7. Transitions via LifecycleService only.
            ->add('status', ChoiceType::class, [
                'label' => 'field.status',
                'help' => 'field.status_readonly',
                'choices' => [
                    'status_type.new' => 'new',
                    'status_type.analyzing' => 'analyzing',
                    'status_type.mitigated' => 'mitigated',
                    'status_type.monitoring' => 'monitoring',
                    'status_type.closed' => 'closed',
                ],
                'required' => false,
                'disabled' => true,
                // mapped=false: entity status stays untouched regardless of POST value.
                // Status transitions are owned exclusively by LifecycleService.
                'mapped' => false,
                'choice_translation_domain' => 'threat',
            ])
            ->add('detectionDate', DateType::class, [
                'input' => 'datetime_immutable',
                'label' => 'field.detection_date',
                'required' => true,
                'widget' => 'single_text',
            ])
            ->add('mitigationDate', DateType::class, [
                'input' => 'datetime_immutable',
                'label' => 'field.mitigation_date',
                'required' => false,
                'widget' => 'single_text',
            ])
            ->add('cvssScore', IntegerType::class, [
                'label' => 'field.cvss_score',
                'required' => false,
                'attr' => [
                    'min' => 0,
                    'max' => 10,
                    'placeholder' => '0–10',
                ],
                'help' => 'help.cvss_score',
            ])
            ->add('mitigationRecommendations', TextareaType::class, [
                'label' => 'field.mitigation_recommendations',
                'required' => false,
                'attr' => ['rows' => 4],
            ])
            ->add('actionsTaken', TextareaType::class, [
                'label' => 'field.actions_taken',
                'required' => false,
                'attr' => ['rows' => 3],
            ])
            ->add('references', TextareaType::class, [
                'label' => 'field.references',
                'required' => false,
                'attr' => ['rows' => 3],
            ])
            ->add('affectsOrganization', ChoiceType::class, [
                'label' => 'field.affects_organization',
                'required' => true,
                'choices' => [
                    'choice.yes' => true,
                    'choice.no' => false,
                ],
                'choice_translation_domain' => 'threat',
                'expanded' => true,
            ])
            ->add('affectedAssets', EntityType::class, [
                'label' => 'field.affected_assets',
                'class' => Asset::class,
                'choice_label' => 'name',
                'required' => false,
                'multiple' => true,
                'expanded' => false,
                'attr' => [
                    'data-controller' => 'tom-select',
                ],
                'help' => 'help.affected_assets',
            ])
            // Tri-State assignee fields
            ->add('assignedTo', OwnerUserType::class, [
                'label' => 'field.assigned_to_user',
                'choice_label' => fn (User $u): string => $u->getFullName() . ' (' . $u->getEmail() . ')',
                'required' => false,
                'placeholder' => 'placeholder.assigned_to_user',
                'help' => 'help.assigned_to_user',
            ])
            ->add('assignedPerson', EntityType::class, [
                'label' => 'field.assigned_person',
                'class' => Person::class,
                'choice_label' => fn (Person $p): string => $p->getFullName() ?? '',
                'required' => false,
                'placeholder' => 'placeholder.assigned_person',
                'help' => 'help.assigned_person',
            ])
            ->add('assignedDeputyPersons', EntityType::class, [
                'label' => 'field.assigned_deputy_persons',
                'class' => Person::class,
                'choice_label' => fn (Person $p): string => $p->getFullName() ?? '',
                'required' => false,
                'multiple' => true,
                'expanded' => false,
                'attr' => [
                    'data-controller' => 'tom-select',
                ],
                'help' => 'help.assigned_deputy_persons',
            ])
        ;

        // ── vulnerability_intel module: TLP / MITRE / IOCs / Confidence ───────
        if ($this->isModuleActive('vulnerability_intel')) {
            $builder
                ->add('tlpClassification', ChoiceType::class, [
                    'label' => 'threat_intelligence.field.tlp_classification',
                    'required' => false,
                    'placeholder' => 'threat_intelligence.placeholder.tlp_classification',
                    'choices' => [
                        'threat_intelligence.tlp.red' => 'red',
                        'threat_intelligence.tlp.amber' => 'amber',
                        'threat_intelligence.tlp.green' => 'green',
                        'threat_intelligence.tlp.white' => 'white',
                    ],
                    'help' => 'threat_intelligence.help.tlp_classification',
                ])
                ->add('threatActorAttribution', TextType::class, [
                    'label' => 'threat_intelligence.field.threat_actor_attribution',
                    'required' => false,
                    'attr' => [
                        'maxlength' => 255,
                        'placeholder' => 'threat_intelligence.placeholder.threat_actor_attribution',
                    ],
                    'help' => 'threat_intelligence.help.threat_actor_attribution',
                ])
                ->add('mitreAttackTactics', JsonTagsType::class, [
                    'label' => 'threat_intelligence.field.mitre_attack_tactics',
                    'required' => false,
                    'placeholder' => 'threat_intelligence.placeholder.mitre_attack_tactics',
                    'help' => 'threat_intelligence.help.mitre_attack_tactics',
                ])
                ->add('mitreAttackTechniques', JsonTagsType::class, [
                    'label' => 'threat_intelligence.field.mitre_attack_techniques',
                    'required' => false,
                    'placeholder' => 'threat_intelligence.placeholder.mitre_attack_techniques',
                    'help' => 'threat_intelligence.help.mitre_attack_techniques',
                ])
                // S5 Bucket 5 — structured per-row entry via IocEntryType
                // (STIX 2.1 shape: [{type:ip|domain|hash|url|email, value, confidence}]).
                ->add('iocsList', CollectionType::class, [
                    'label' => 'threat_intelligence.field.iocs_list',
                    'required' => false,
                    'entry_type' => IocEntryType::class,
                    'entry_options' => ['label' => false],
                    'allow_add' => true,
                    'allow_delete' => true,
                    'by_reference' => false,
                    'prototype' => true,
                    'prototype_name' => '__ioc_index__',
                    'attr' => [
                        'class' => 'fa-collection fa-collection--iocs',
                        'data-collection-prototype-name' => '__ioc_index__',
                    ],
                    'help' => 'threat_intelligence.help.iocs_list',
                ])
                ->add('confidenceLevel', ChoiceType::class, [
                    'label' => 'threat_intelligence.field.confidence_level',
                    'required' => false,
                    'placeholder' => 'threat_intelligence.placeholder.confidence_level',
                    'choices' => [
                        'threat_intelligence.confidence.low' => 'low',
                        'threat_intelligence.confidence.medium' => 'medium',
                        'threat_intelligence.confidence.high' => 'high',
                    ],
                ])
                ->add('sharedExternally', CheckboxType::class, [
                    'label' => 'threat_intelligence.field.shared_externally',
                    'required' => false,
                    'help' => 'threat_intelligence.help.shared_externally',
                ])
            ;
        }
    }

    /**
     * SectionPolicy — ISO 27001 A.5.7 · Threat Intelligence.
     * Module-gated fields (vulnerability_intel) listed to ensure complete coverage.
     *
     * @return array<string, list<string>>
     */
    public static function getSectionMap(): array
    {
        return [
            'overview' => [
                'title',
                'description',
                'threatType',
                'severity',
                'status',
            ],
            'intelligence_source' => [
                'source',
                'cveId',
                'cvssScore',
                'detectionDate',
                'mitigationDate',
            ],
            'threat_classification' => [
                'affectsOrganization',
                'tlpClassification',
                'threatActorAttribution',
                'confidenceLevel',
                'mitreAttackTactics',
                'mitreAttackTechniques',
                'iocsList',
                'sharedExternally',
            ],
            'affected_assets' => [
                'affectedAssets',
            ],
            'mitigations' => [
                'mitigationRecommendations',
                'actionsTaken',
                'references',
            ],
            'audit_metadata' => [
                'assignedTo',
                'assignedPerson',
                'assignedDeputyPersons',
            ],
        ];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ThreatIntelligence::class,
            'translation_domain' => 'threat',
            'constraints' => [
                new Callback([$this, 'validateAssigneeSlot']),
            ],
        ]);
    }

    public function validateAssigneeSlot(?ThreatIntelligence $entity, ExecutionContextInterface $context): void
    {
        if ($entity === null) {
            return;
        }
        if ($entity->getAssignedTo() === null && $entity->getAssignedPerson() === null) {
            $context->buildViolation('error.assignee_required_user_or_person')
                ->atPath('assignedTo')
                ->addViolation();
        }
    }
}
