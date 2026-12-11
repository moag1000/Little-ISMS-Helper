<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Document;
use App\Entity\ISMSContext;
use App\Form\Util\LegacyFreeTextField;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use App\Form\SectionMapInterface;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class ISMSContextType extends AbstractType implements SectionMapInterface
{
    public static function getSectionMap(): array
    {
        return [
            'overview'               => ['organizationName'],
            'scope_definition'       => ['ismsScope', 'scopeExclusions'],
            'internal_issues'        => ['internalIssues'],
            'external_issues'        => ['externalIssues'],
            'interested_parties_link' => ['interestedPartiesRequirements'],
            'details'                => ['legalRequirements', 'regulatoryRequirements', 'contractualObligations', 'ismsPolicyDocument', 'ismsPolicy', 'rolesAndResponsibilities'],
            'audit_metadata'         => ['lastReviewDate', 'nextReviewDate'],
        ];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('organizationName', TextType::class, [
                'label' => 'context.field.organization_name',
                'attr' => [
                    'placeholder' => 'context.placeholder.organization_name',
                ],
                'help' => 'context.help.organization_name',
                'constraints' => [
                    new Assert\NotBlank(message: 'context.validation.organization_name_required'),
                    new Assert\Length(max: 255, maxMessage: 'context.validation.name_max_length')
                ]
            ])
            ->add('ismsScope', TextareaType::class, [
                'label' => 'context.field.isms_scope',
                'required' => false,
                'attr' => [
                    'rows' => 5,
                    'placeholder' => 'context.placeholder.isms_scope'
                ],
                'help' => 'context.help.isms_scope'
            ])
            ->add('scopeExclusions', TextareaType::class, [
                'label' => 'context.field.scope_exclusions',
                'required' => false,
                'attr' => [
                    'rows' => 3,
                    'placeholder' => 'context.placeholder.scope_exclusions'
                ],
                'help' => 'context.help.scope_exclusions'
            ])
            ->add('externalIssues', TextareaType::class, [
                'label' => 'context.field.external_issues',
                'required' => false,
                'attr' => [
                    'rows' => 4,
                    'placeholder' => 'context.placeholder.external_issues'
                ],
                'help' => 'context.help.external_issues'
            ])
            ->add('internalIssues', TextareaType::class, [
                'label' => 'context.field.internal_issues',
                'required' => false,
                'attr' => [
                    'rows' => 4,
                    'placeholder' => 'context.placeholder.internal_issues'
                ],
                'help' => 'context.help.internal_issues'
            ])
            // Interessierte Parteien werden
            // ausschließlich im strukturierten Modul (/interested-party)
            // gepflegt. Der frühere Freitext im Kontext-Formular führte zu
            // Doppelpflege und wurde entfernt. Bestehende Daten im DB-Feld
            // `interested_parties` bleiben lesbar über getInterestedParties()
            // für Migrations-Zwecke (Legacy-Anzeige in show-Template), werden
            // aber nicht mehr aktiv editiert. Nächster Schritt: optionales
            // Data-Migrations-Command, das Freitext in strukturierte
            // InterestedParty-Zeilen überführt (außerhalb dieses Commits).
            ->add('interestedPartiesRequirements', TextareaType::class, [
                'label' => 'context.field.interested_parties_requirements',
                'required' => false,
                'attr' => [
                    'rows' => 4,
                    'placeholder' => 'context.placeholder.interested_parties_requirements'
                ],
                'help' => 'context.help.interested_parties_requirements'
            ])
            ->add('legalRequirements', TextareaType::class, [
                'label' => 'context.field.legal_requirements',
                'required' => false,
                'attr' => [
                    'rows' => 3,
                    'placeholder' => 'context.placeholder.legal_requirements'
                ],
                'help' => 'context.help.legal_requirements'
            ])
            ->add('regulatoryRequirements', TextareaType::class, [
                'label' => 'context.field.regulatory_requirements',
                'required' => false,
                'attr' => [
                    'rows' => 3,
                    'placeholder' => 'context.placeholder.regulatory_requirements'
                ],
                'help' => 'context.help.regulatory_requirements'
            ])
            ->add('contractualObligations', TextareaType::class, [
                'label' => 'context.field.contractual_obligations',
                'required' => false,
                'attr' => [
                    'rows' => 3,
                    'placeholder' => 'context.placeholder.contractual_obligations'
                ],
                'help' => 'context.help.contractual_obligations'
            ])
            // ISO 27001 5.2: the top-level policy is a managed document (approval,
            // version, acknowledgement), not a text copy in the context.
            ->add('ismsPolicyDocument', EntityType::class, [
                'label' => 'context.field.isms_policy_document',
                'class' => Document::class,
                'choice_label' => static fn (Document $d): string => (string) $d->getOriginalFilename(),
                'required' => false,
                'placeholder' => 'context.placeholder.isms_policy_document',
                'help' => 'context.help.isms_policy_document',
                'attr' => ['data-controller' => 'tom-select'],
            ])
            ->add('ismsPolicy', TextareaType::class, [
                'label' => 'context.field.isms_policy',
                'required' => false,
                'attr' => [
                    'rows' => 6,
                    'placeholder' => 'context.placeholder.isms_policy'
                ],
                'help' => 'context.help.isms_policy'
            ])
            ->add('rolesAndResponsibilities', TextareaType::class, [
                'label' => 'context.field.roles_and_responsibilities',
                'required' => false,
                'attr' => [
                    'rows' => 5,
                    'placeholder' => 'context.placeholder.roles_and_responsibilities'
                ],
                'help' => 'context.help.roles_and_responsibilities'
            ])
            ->add('lastReviewDate', DateType::class, [
                'input' => 'datetime_immutable',
                'label' => 'context.field.last_review_date',
                'required' => false,
                'widget' => 'single_text',
                                'help' => 'context.help.last_review_date'
            ])
            ->add('nextReviewDate', DateType::class, [
                'input' => 'datetime_immutable',
                'label' => 'context.field.next_review_date',
                'required' => false,
                'widget' => 'single_text',
                                'help' => 'context.help.next_review_date'
            ])
        ;

        // Dynamically set organizationName to readonly if tenant is assigned
        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $formEvent): void {
            $context = $formEvent->getData();
            $form = $formEvent->getForm();

            if ($context && $context->getTenant() !== null) {
                // Re-add organizationName field with readonly attribute
                $form->add('organizationName', TextType::class, [
                    'label' => 'context.field.organization_name',
                    'attr' => [
                        'placeholder' => 'context.placeholder.organization_name',
                        'readonly' => true,
                    ],
                    'help' => 'context.help.organization_name',
                    'constraints' => [
                        new Assert\NotBlank(message: 'context.validation.organization_name_required'),
                        new Assert\Length(max: 255, maxMessage: 'context.validation.name_max_length')
                    ]
                ]);
            }
        });

        // Paket 9: issues, roles, legal requirements and the policy live in the
        // registers now; an empty legacy text field is no longer offered.
        foreach (['externalIssues', 'internalIssues', 'interestedPartiesRequirements', 'legalRequirements', 'regulatoryRequirements',
            'contractualObligations', 'ismsPolicy', 'rolesAndResponsibilities'] as $legacy) {
            LegacyFreeTextField::hideWhenEmpty($builder, $legacy);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ISMSContext::class,
            'translation_domain' => 'context',
        ]);
    }
}
