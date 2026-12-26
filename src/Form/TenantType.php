<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Tenant;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class TenantType extends AbstractType implements SectionMapInterface
{
    /**
     * Fields only an instance operator (SUPER_ADMIN) may change — see the operator_fields option.
     * Tenant::$settings is not a form field at all (read-only settings tab).
     */
    public const array OPERATOR_FIELDS = ['code', 'parent', 'isCorporateParent', 'azureTenantId'];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'tenant.field.name',
                'help' => 'tenant.field.name_help',
                'attr' => [
                    'placeholder' => 'tenant.placeholder.name',
                    'maxlength' => 255,
                    'id' => 'tenant_name',
                ],
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Length(max: 255),
                ],
            ])
            ->add('code', TextType::class, [
                'label' => 'tenant.field.code',
                'help' => 'tenant.field.code_help',
                'attr' => [
                    'placeholder' => 'tenant.placeholder.code',
                    'maxlength' => 100,
                    'pattern' => '[a-zA-Z0-9_\-]+',
                    'id' => 'tenant_code',
                    'class' => 'bg-light',
                ],
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Length(max: 100),
                    new Assert\Regex(
                        pattern: '/^[a-zA-Z0-9_-]+$/',
                        message: 'tenant.validation.code_format'
                    ),
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'tenant.field.description',
                'help' => 'tenant.field.description_help',
                'required' => false,
                'attr' => [
                    'rows' => 4,
                    'placeholder' => 'tenant.placeholder.description',
                ],
            ])
            ->add('logoFile', FileType::class, [
                'label' => 'tenant.field.logo',
                'help' => 'tenant.field.logo_help',
                'mapped' => false,
                'required' => false,
                'attr' => [
                    'accept' => 'image/jpeg,image/png,image/gif,image/webp',
                ],
                'constraints' => [
                    new Assert\File(
                        maxSize: '2M',
                        mimeTypes: [
                            'image/jpeg',
                            'image/png',
                            'image/gif',
                            'image/webp',
                        ],
                        mimeTypesMessage: 'file_upload.validation.mime_type_invalid',
                        maxSizeMessage: 'file_upload.validation.max_size_exceeded',
                    ),
                ],
            ])
            ->add('azureTenantId', TextType::class, [
                'label' => 'tenant.field.azure_tenant_id',
                'help' => 'tenant.field.azure_tenant_id_help',
                'required' => false,
                'attr' => [
                    'placeholder' => 'tenant.placeholder.azure_tenant_id',
                    'maxlength' => 255,
                ],
                'constraints' => [
                    new Assert\Length(max: 255),
                    new Assert\Uuid(message: 'tenant.validation.azure_tenant_id_format'),
                ],
            ])
            // No isActive checkbox: active/suspended is the tenant_lifecycle
            // status and changes only through suspend/reactivate (four-eyes).
            // Corporate Structure Fields
            ->add('parent', EntityType::class, [
                'class' => Tenant::class,
                'label' => 'corporate.field.parent',
                'help' => 'corporate.field.parent_help',
                'required' => false,
                'placeholder' => 'corporate.placeholder.parent',
                'choice_label' => fn (Tenant $tenant): string => $tenant->getName() . ' (' . $tenant->getCode() . ')',
                'query_builder' => function ($repository) use ($options) {
                    $qb = $repository->createQueryBuilder('t')
                        ->where('t.isActive = :active')
                        ->setParameter('active', true)
                        ->orderBy('t.name', \SortDirection::Ascending);

                    // Prevent self-selection
                    if ($options['data']->getId()) {
                        $qb->andWhere('t.id != :currentId')
                           ->setParameter('currentId', $options['data']->getId());
                    }

                    return $qb;
                },
            ])
            ->add('isCorporateParent', CheckboxType::class, [
                'label' => 'corporate.field.is_corporate_parent',
                'help' => 'corporate.field.is_corporate_parent_help',
                'required' => false,
            ])
            ->add('corporateNotes', TextareaType::class, [
                'label' => 'corporate.field.corporate_notes',
                'help' => 'corporate.field.corporate_notes_help',
                'required' => false,
                'attr' => [
                    'rows' => 3,
                    'placeholder' => 'corporate.placeholder.corporate_notes',
                ],
            ])
            // NIS2 / legal-entity identification. Per BSIG §28
            // each Rechtsperson carries its own regulatory classification.
            ->add('legalName', TextType::class, [
                'label' => 'corporate.field.legal_name',
                'help' => 'corporate.field.legal_name_help',
                'required' => false,
                'attr' => ['maxlength' => 255],
            ])
            ->add('legalForm', TextType::class, [
                'label' => 'corporate.field.legal_form',
                'help' => 'corporate.field.legal_form_help',
                'required' => false,
                'attr' => ['maxlength' => 50, 'placeholder' => 'GmbH / AG / SE / ...'],
            ])
            // ISO 17442 Legal Entity Identifier.
            //
            // @no-module-gate-required: LEI is used by multiple regulations beyond
            //   DORA (NIS2 supplier register, MiFID II, etc.) and several auditors
            //   request it pre-emptively even when DORA itself is dormant. Always-on.
            ->add('leiCode', TextType::class, [
                'label' => 'tenant.field.lei_code',
                'help' => 'tenant.field.lei_code_help',
                'required' => false,
                'attr' => [
                    'maxlength' => 20,
                    'placeholder' => 'tenant.placeholder.lei_code',
                    // ISO 17442: 18 LOU-prefix [A-Z0-9] + 2 ISO checksum digits.
                    'pattern' => '[A-Z0-9]{18}[0-9]{2}',
                    'title' => 'tenant.help.lei_code_format',
                    'style' => 'text-transform: uppercase;',
                ],
                'constraints' => [
                    new Assert\Length(max: 20),
                    new Assert\Regex(
                        pattern: '/^[A-Z0-9]{18}\d{2}$/',
                        message: 'tenant.validation.lei_code_format',
                    ),
                ],
            ])
            // ISO 4217 reporting currency for DORA RoI XBRL.
            ->add('reportingCurrency', ChoiceType::class, [
                'label' => 'tenant.field.reporting_currency',
                'help' => 'tenant.field.reporting_currency_help',
                'required' => false,
                'placeholder' => false,
                'choices' => [
                    'EUR — Euro' => 'EUR',
                    'USD — US Dollar' => 'USD',
                    'GBP — Pound Sterling' => 'GBP',
                    'CHF — Swiss Franc' => 'CHF',
                    'SEK — Swedish Krona' => 'SEK',
                    'NOK — Norwegian Krone' => 'NOK',
                    'DKK — Danish Krone' => 'DKK',
                    'PLN — Polish Złoty' => 'PLN',
                    'CZK — Czech Koruna' => 'CZK',
                ],
            ])
            // @no-module-gate-required: NACE-Code is a general industry classifier (EU NACE Rev. 2).
            //   It is used to *infer* whether NIS-2 applies — so it must be visible BEFORE the
            //   nis2_dora module is activated.
            ->add('naceCode', TextType::class, [
                'label' => 'corporate.field.nace_code',
                'help' => 'corporate.field.nace_code_help',
                'required' => false,
                'attr' => ['maxlength' => 20, 'placeholder' => '62.03'],
                // NACE Rev. 2 format check.
                // EU 1893/2006 — section letter + 2 digits + optional .NN[.N].
                // Optional letter prefix to accept legacy "62.01" entries without breaking BC.
                'constraints' => [
                    new Assert\Regex(
                        pattern: '/^[A-U]?\d{2}(\.\d{1,2})?$/',
                        message: 'tenant.validation.nace_code_format',
                    ),
                ],
            ])
            // @no-module-gate-required: NIS-2 classification fields drive module activation —
            //   they must be visible on the primary tenant form regardless of module state,
            //   otherwise users could not enable nis2_dora in the first place.
            ->add('nis2Classification', ChoiceType::class, [
                'label' => 'corporate.field.nis2_classification',
                'help' => 'corporate.field.nis2_classification_help',
                'required' => false,
                'placeholder' => 'corporate.placeholder.nis2_classification',
                'choices' => [
                    'corporate.nis2.essential' => Tenant::NIS2_ESSENTIAL,
                    'corporate.nis2.important' => Tenant::NIS2_IMPORTANT,
                    'corporate.nis2.not_regulated' => Tenant::NIS2_NOT_REGULATED,
                    'corporate.nis2.unknown' => Tenant::NIS2_UNKNOWN,
                ],
            ])
            // @no-module-gate-required: see nis2Classification — driver for module activation.
            ->add('nis2Sector', TextType::class, [
                'label' => 'corporate.field.nis2_sector',
                'help' => 'corporate.field.nis2_sector_help',
                'required' => false,
                'attr' => ['maxlength' => 150],
            ])
            // @no-module-gate-required: see nis2Classification — reporting deadline (NIS-2 Art. 23 (4)).
            ->add('nis2TrustServiceProvider', CheckboxType::class, [
                'label' => 'corporate.field.nis2_trust_service_provider',
                'help' => 'corporate.field.nis2_trust_service_provider_help',
                'required' => false,
            ])
            // @no-module-gate-required: see nis2Classification — reporting duty of manufacturers (CRA Art. 14).
            ->add('craManufacturer', CheckboxType::class, [
                'label' => 'corporate.field.cra_manufacturer',
                'help' => 'corporate.field.cra_manufacturer_help',
                'required' => false,
            ])
            // @no-module-gate-required: see nis2Classification — driver for module activation.
            ->add('nis2ContactPoint', TextType::class, [
                'label' => 'corporate.field.nis2_contact_point',
                'help' => 'corporate.field.nis2_contact_point_help',
                'required' => false,
                'attr' => ['maxlength' => 255],
            ])
            // @no-module-gate-required: see nis2Classification — driver for module activation.
            ->add('nis2RegisteredAt', DateType::class, [
                'label' => 'corporate.field.nis2_registered_at',
                'help' => 'corporate.field.nis2_registered_at_help',
                'required' => false,
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            // Tenant::$settings is NOT edited here: it is an internal bag whose
            // parts have dedicated structured editors (organisation context →
            // tenant_management_organisation_context, MRIS KPIs → /mris/kpis and
            // the toggle in the settings tab, TISAX module data). The settings
            // tab shows it read-only via _fa_json_view.
        ;

        // Identity, corporate structure and SSO binding are
        // instance-operator decisions (activation is the operator-only lifecycle
        // toggle, not a form field): an organisation's own admin sees them
        // read-only, and a disabled field ignores whatever is submitted for it.
        if (!$options['operator_fields']) {
            foreach (self::OPERATOR_FIELDS as $field) {
                $builder->get($field)->setDisabled(true);
            }
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Tenant::class,
            'translation_domain' => 'tenant',
            'operator_fields' => true,
        ]);
        $resolver->setAllowedTypes('operator_fields', 'bool');
    }

    /**
     * @return array<string, list<string>>
     */
    public static function getSectionMap(): array
    {
        return [
            'overview'     => ['name', 'code', 'description'],
            'branding'     => ['logoFile'],
            'organisation' => ['legalName', 'legalForm', 'leiCode', 'reportingCurrency', 'naceCode'],
            'relations'    => ['parent', 'isCorporateParent', 'corporateNotes'],
            'registration' => ['nis2Classification', 'nis2Sector', 'nis2TrustServiceProvider', 'craManufacturer', 'nis2ContactPoint', 'nis2RegisteredAt'],
            'advanced'     => ['azureTenantId'],
        ];
    }
}
