<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Form\SectionMapInterface;
use App\Entity\Tenant;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use App\Controller\Admin\SystemSettings\DataRetentionController;
use App\Form\Type\JsonBuilderType;
use App\Service\Reminder\ReminderSettings;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Tier-1 Compliance Settings on the Tenant entity (locale, timezone,
 * financial year, TLP, DPO contact). The JSON configuration columns
 * (authorities, retention, notifications, CSIRT endpoints, on-call rota) are
 * edited with the structured JsonBuilderType — shapes per Tenant docblocks.
 */
// SectionMap replaced by fa-tabs in edit.html.twig (JSON-config fields + sidebar preserved).
// Tabs: Defaults/Frameworks/Modules/Contact/Advanced (structured JSON builders).
// Global-settings sidebar is a sibling col-lg-4 alongside the form col-lg-8.
final class TenantComplianceSettingsType extends AbstractType implements SectionMapInterface
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('locale', ChoiceType::class, [
                'label' => 'admin.tenant_settings.locale',
                'choices' => [
                    'Deutsch (Deutschland)' => 'de_DE',
                    'Deutsch (Österreich)' => 'de_AT',
                    'Deutsch (Schweiz)' => 'de_CH',
                    'English (United States)' => 'en_US',
                    'English (United Kingdom)' => 'en_GB',
                    'Français (France)' => 'fr_FR',
                ],
                'required' => true,
                'translation_domain' => 'admin',
            ])
            ->add('timezone', ChoiceType::class, [
                'label' => 'admin.tenant_settings.timezone',
                'choices' => array_combine(
                    \DateTimeZone::listIdentifiers(\DateTimeZone::EUROPE),
                    \DateTimeZone::listIdentifiers(\DateTimeZone::EUROPE),
                ),
                'required' => true,
                'translation_domain' => 'admin',
            ])
            // Stored in the tenant's notification preferences (ReminderSettings), see the listeners below.
            ->add('reminderDigestHour', ChoiceType::class, [
                'mapped' => false,
                'label' => 'admin.tenant_settings.reminder_digest_hour',
                'help' => 'admin.tenant_settings.reminder_digest_hour_help',
                'choices' => array_combine(
                    array_map(static fn (int $h): string => sprintf('%02d:00', $h), range(0, 23)),
                    range(0, 23),
                ),
                'choice_translation_domain' => false,
                'required' => true,
                'translation_domain' => 'admin',
            ])
            // Stored in Tenant::settings['audit'], see the listeners below. Default off: IP and user agent stay in full.
            ->add('auditMinimizeClientData', CheckboxType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'admin.tenant_settings.audit_minimize_client_data',
                'help' => 'admin.tenant_settings.audit_minimize_client_data_help',
                'translation_domain' => 'admin',
            ])
            ->add('tlpDefault', ChoiceType::class, [
                'label' => 'admin.tenant_settings.tlp_default',
                'help' => 'admin.tenant_settings.tlp_default_help',
                'choices' => [
                    'TLP:CLEAR (öffentlich teilbar)' => 'clear',
                    'TLP:GREEN (Community)' => 'green',
                    'TLP:AMBER (Need-to-Know, Empfohlen)' => 'amber',
                    'TLP:AMBER+STRICT' => 'amber+strict',
                    'TLP:RED (nur Empfänger)' => 'red',
                ],
                'required' => true,
                'translation_domain' => 'admin',
            ])
            ->add('dpoContactName', TextType::class, [
                'label' => 'admin.tenant_settings.dpo_name',
                'help' => 'admin.tenant_settings.dpo_help',
                'required' => false,
                'translation_domain' => 'admin',
                'constraints' => [new Assert\Length(max: 255)],
            ])
            ->add('dpoContactEmail', EmailType::class, [
                'label' => 'admin.tenant_settings.dpo_email',
                'required' => false,
                'translation_domain' => 'admin',
                'constraints' => [new Assert\Email(), new Assert\Length(max: 255)],
            ])
            // GDPR Art. 30(1)(a) — controller postal address (M-5)
            ->add('addressStreet', TextType::class, [
                'label' => 'admin.tenant_settings.address_street',
                'required' => false,
                'translation_domain' => 'admin',
                'constraints' => [new Assert\Length(max: 255)],
            ])
            ->add('addressPostalCode', TextType::class, [
                'label' => 'admin.tenant_settings.address_postal_code',
                'required' => false,
                'translation_domain' => 'admin',
                'constraints' => [new Assert\Length(max: 20)],
            ])
            ->add('addressCity', TextType::class, [
                'label' => 'admin.tenant_settings.address_city',
                'required' => false,
                'translation_domain' => 'admin',
                'constraints' => [new Assert\Length(max: 120)],
            ])
            ->add('addressCountry', TextType::class, [
                'label' => 'admin.tenant_settings.address_country',
                'help' => 'admin.tenant_settings.address_country_help',
                'required' => false,
                'translation_domain' => 'admin',
                'constraints' => [new Assert\Length(max: 2)],
            ])
            // GDPR Art. 30(1)(a) — contact of the controller and its legal representative (W13)
            ->add('controllerEmail', EmailType::class, [
                'label' => 'admin.tenant_settings.controller_email',
                'required' => false,
                'translation_domain' => 'admin',
                'constraints' => [new Assert\Email(), new Assert\Length(max: 255)],
            ])
            ->add('controllerPhone', TextType::class, [
                'label' => 'admin.tenant_settings.controller_phone',
                'required' => false,
                'translation_domain' => 'admin',
                'constraints' => [new Assert\Length(max: 50)],
            ])
            ->add('legalRepresentative', TextType::class, [
                'label' => 'admin.tenant_settings.legal_representative',
                'help' => 'admin.tenant_settings.legal_representative_help',
                'required' => false,
                'translation_domain' => 'admin',
                'constraints' => [new Assert\Length(max: 255)],
            ])
            // GDPR Art. 27 — representative for non-EU controllers (M-5)
            ->add('representativeName', TextType::class, [
                'label' => 'admin.tenant_settings.representative_name',
                'required' => false,
                'translation_domain' => 'admin',
                'constraints' => [new Assert\Length(max: 255)],
            ])
            ->add('representativeContact', TextType::class, [
                'label' => 'admin.tenant_settings.representative_contact',
                'required' => false,
                'translation_domain' => 'admin',
                'constraints' => [new Assert\Length(max: 255)],
            ])
            // BDSG § 38 / GDPR Art. 37 — DPO appointment register (N-4)
            ->add('dpoAppointmentDate', DateType::class, [
                'label' => 'admin.tenant_settings.dpo_appointment_date',
                'widget' => 'single_text',
                'required' => false,
                'input' => 'datetime_immutable',
                'translation_domain' => 'admin',
            ])
            ->add('dpoIsExternal', CheckboxType::class, [
                // Tenant exposes isDpoExternal(), which PropertyAccess cannot
                // derive from "dpoIsExternal" — without an explicit getter the
                // form crashed as soon as the privacy module was active.
                'getter' => static fn (Tenant $tenant): bool => $tenant->isDpoExternal(),
                'label' => 'admin.tenant_settings.dpo_is_external',
                'required' => false,
                'translation_domain' => 'admin',
            ])
            ->add('dpoAuthorityNotifiedAt', DateType::class, [
                'label' => 'admin.tenant_settings.dpo_authority_notified_at',
                'help' => 'admin.tenant_settings.dpo_authority_notified_at_help',
                'widget' => 'single_text',
                'required' => false,
                'input' => 'datetime_immutable',
                'translation_domain' => 'admin',
            ])
            ->add('dpoDeputyName', TextType::class, [
                'label' => 'admin.tenant_settings.dpo_deputy_name',
                'required' => false,
                'translation_domain' => 'admin',
                'constraints' => [new Assert\Length(max: 255)],
            ])
            ->add('dpoNotRequiredReason', TextareaType::class, [
                'label' => 'admin.tenant_settings.dpo_not_required_reason',
                'help' => 'admin.tenant_settings.dpo_not_required_reason_help',
                'required' => false,
                'translation_domain' => 'admin',
                'attr' => ['rows' => 3],
                'constraints' => [new Assert\Length(max: 2000)],
            ])
            ->add('dpoNotRequiredReconfirmed', CheckboxType::class, [
                'getter' => static fn (Tenant $tenant): bool => false,
                'label' => 'admin.tenant_settings.dpo_not_required_reconfirmed',
                'required' => false,
                'translation_domain' => 'admin',
            ])
            ->add('riskMethodology', ChoiceType::class, [
                'label' => 'admin.tenant_settings.risk_methodology',
                'help' => 'admin.tenant_settings.risk_methodology_help',
                'choices' => [
                    'ISO/IEC 27005 (Risk-Mgmt nach ISO)' => 'iso_27005',
                    'NIST SP 800-30 (Risk-Assessment-Guide)' => 'nist_800_30',
                    'FAIR (Factor Analysis of Information Risk)' => 'fair',
                    'Custom (eigene Methodik)' => 'custom',
                ],
                'required' => true,
                'translation_domain' => 'admin',
            ])
            ->add('wizardMaturityTarget', ChoiceType::class, [
                'label' => 'admin.tenant_settings.wizard_maturity_target',
                'help' => 'admin.tenant_settings.wizard_maturity_target_help',
                'choices' => [
                    'Baseline (KMU-Reife / Pragmatisch)' => 'baseline',
                    'Enhanced (Audit-ready / Continuous-Improvement)' => 'enhanced',
                ],
                'required' => true,
                'translation_domain' => 'admin',
            ])
            // @no-module-gate-required: TenantComplianceSettingsType is a per-tenant *configuration*
            //   form — the DORA category itself drives the activation of the nis2_dora module,
            //   so the field must always be visible to admins.
            ->add('doraEntityCategory', ChoiceType::class, [
                'label'              => 'admin.tenant_settings.dora_entity_category',
                'help'               => 'admin.tenant_settings.dora_entity_category_help',
                'choices'            => [
                    'admin.tenant_settings.dora_entity_category.none'                     => \App\Entity\Tenant::DORA_NONE,
                    'admin.tenant_settings.dora_entity_category.financial_entity'         => \App\Entity\Tenant::DORA_FINANCIAL_ENTITY,
                    'admin.tenant_settings.dora_entity_category.critical_ict_third_party' => \App\Entity\Tenant::DORA_CRITICAL_ICT_THIRD_PARTY,
                ],
                'required'           => true,
                'translation_domain' => 'admin',
            ])
            // @no-module-gate-required: part of the entity classification; the template shows it only for financial entities.
            ->add('doraEntityType', ChoiceType::class, [
                'label'              => 'admin.tenant_settings.dora_entity_type',
                'help'               => 'admin.tenant_settings.dora_entity_type_help',
                'choices'            => [
                    'admin.tenant_settings.dora_entity_type.x12' => 'eba_CT:x12',
                    'admin.tenant_settings.dora_entity_type.x300' => 'eba_CT:x300',
                    'admin.tenant_settings.dora_entity_type.x301' => 'eba_CT:x301',
                    'admin.tenant_settings.dora_entity_type.x302' => 'eba_CT:x302',
                    'admin.tenant_settings.dora_entity_type.x303' => 'eba_CT:x303',
                    'admin.tenant_settings.dora_entity_type.x304' => 'eba_CT:x304',
                    'admin.tenant_settings.dora_entity_type.x305' => 'eba_CT:x305',
                    'admin.tenant_settings.dora_entity_type.x306' => 'eba_CT:x306',
                    'admin.tenant_settings.dora_entity_type.x307' => 'eba_CT:x307',
                    'admin.tenant_settings.dora_entity_type.x308' => 'eba_CT:x308',
                    'admin.tenant_settings.dora_entity_type.x309' => 'eba_CT:x309',
                    'admin.tenant_settings.dora_entity_type.x310' => 'eba_CT:x310',
                    'admin.tenant_settings.dora_entity_type.x311' => 'eba_CT:x311',
                    'admin.tenant_settings.dora_entity_type.x312' => 'eba_CT:x312',
                    'admin.tenant_settings.dora_entity_type.x313' => 'eba_CT:x313',
                    'admin.tenant_settings.dora_entity_type.x314' => 'eba_CT:x314',
                    'admin.tenant_settings.dora_entity_type.x315' => 'eba_CT:x315',
                    'admin.tenant_settings.dora_entity_type.x316' => 'eba_CT:x316',
                    'admin.tenant_settings.dora_entity_type.x320' => 'eba_CT:x320',
                    'admin.tenant_settings.dora_entity_type.x599' => 'eba_CT:x599',
                    'admin.tenant_settings.dora_entity_type.x639' => 'eba_CT:x639',
                    'admin.tenant_settings.dora_entity_type.x643' => 'eba_CT:x643',
                ],
                'required'           => false,
                'placeholder'        => 'admin.tenant_settings.dora_entity_type_placeholder',
                'translation_domain' => 'admin',
            ])
            // @no-module-gate-required: see doraEntityType.
            ->add('doraTotalAssets', NumberType::class, [
                'label'              => 'admin.tenant_settings.dora_total_assets',
                'help'               => 'admin.tenant_settings.dora_total_assets_help',
                'required'           => false,
                'scale'              => 2,
                'html5'              => true,
                'translation_domain' => 'admin',
            ])
        ;

        $tr = 'admin.tenant_settings.json_builder.';

        // Supervisory authorities keyed by jurisdiction/role (BSI, BaFin, LDA …).
        $builder->add('supervisoryAuthorities', JsonBuilderType::class, [
            'label' => 'admin.tenant_settings.supervisory_authorities',
            'help' => 'admin.tenant_settings.supervisory_authorities_help',
            'required' => false,
            'shape' => 'map',
            'key_label' => $tr . 'authority_key',
            'key_suggestions' => ['BSI', 'BaFin', 'LDA', 'CSIRT-Bund', 'ENISA'],
            'add_label' => $tr . 'authority_add',
            'fields' => [
                ['key' => 'name', 'type' => 'text', 'label' => $tr . 'name', 'required' => true],
                ['key' => 'email', 'type' => 'email', 'label' => $tr . 'email'],
                ['key' => 'phone', 'type' => 'text', 'label' => $tr . 'phone'],
                ['key' => 'scope', 'type' => 'text', 'label' => $tr . 'scope'],
            ],
        ]);

        // GDPR retention per data category — same shape as /admin/settings/data-retention.
        $builder->add('dataRetentionPolicies', JsonBuilderType::class, [
            'label' => 'admin.tenant_settings.data_retention_policies',
            'help' => 'admin.tenant_settings.data_retention_policies_help',
            'required' => false,
            'shape' => 'map',
            'key_label' => $tr . 'retention_key',
            'key_suggestions' => array_keys(DataRetentionController::DEFAULTS),
            'add_label' => $tr . 'retention_add',
            'fields' => [
                ['key' => 'retention_days', 'type' => 'number', 'label' => $tr . 'retention_days', 'required' => true],
                ['key' => 'auto_delete', 'type' => 'bool', 'label' => $tr . 'auto_delete'],
            ],
        ]);

        // CSIRT endpoints for automated incident reporting (BSI, sectoral CSIRT, ENISA).
        $builder->add('csirtEndpoints', JsonBuilderType::class, [
            'label' => 'admin.tenant_settings.csirt_endpoints',
            'help' => 'admin.tenant_settings.csirt_endpoints_help',
            'required' => false,
            'shape' => 'map',
            'key_label' => $tr . 'csirt_key',
            'key_suggestions' => ['BSI-CERT', 'CERT-Bund', 'ENISA'],
            'add_label' => $tr . 'csirt_add',
            'fields' => [
                ['key' => 'url', 'type' => 'url', 'label' => $tr . 'url'],
                ['key' => 'contact', 'type' => 'text', 'label' => $tr . 'contact'],
                ['key' => 'auth_type', 'type' => 'text', 'label' => $tr . 'auth_type', 'suggestions' => ['none', 'api_key', 'oauth2', 'mtls']],
            ],
        ]);

        // Crisis-team on-call rotation (date, primary, deputy).
        $builder->add('crisisTeamOnCall', JsonBuilderType::class, [
            'label' => 'admin.tenant_settings.crisis_team_on_call',
            'help' => 'admin.tenant_settings.crisis_team_on_call_help',
            'required' => false,
            'shape' => 'list',
            'add_label' => $tr . 'on_call_add',
            'fields' => [
                ['key' => 'date', 'type' => 'date', 'label' => $tr . 'on_call_date', 'required' => true],
                ['key' => 'primary', 'type' => 'text', 'label' => $tr . 'on_call_primary'],
                ['key' => 'deputy', 'type' => 'text', 'label' => $tr . 'on_call_deputy'],
            ],
        ]);

        // The digest hour lives in the tenant's notification preferences.
        $builder->addEventListener(FormEvents::POST_SET_DATA, static function (FormEvent $event): void {
            $tenant = $event->getData();
            if ($tenant instanceof Tenant) {
                $event->getForm()->get('reminderDigestHour')->setData(ReminderSettings::digestHour($tenant));
                $event->getForm()->get('auditMinimizeClientData')->setData($tenant->isAuditMinimizeClientData());
            }
        });
        $builder->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event): void {
            $tenant = $event->getData();
            $hour = $event->getForm()->get('reminderDigestHour')->getData();
            if ($tenant instanceof Tenant && is_int($hour)) {
                ReminderSettings::setDigestHour($tenant, $hour);
            }
            if ($tenant instanceof Tenant) {
                $tenant->setAuditMinimizeClientData((bool) $event->getForm()->get('auditMinimizeClientData')->getData());
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Tenant::class,
            'translation_domain' => 'admin',
        ]);
    }

    /**
     * @return array<string, list<string>>
     */
    public static function getSectionMap(): array
    {
        return [
            'defaults'              => ['locale', 'timezone', 'reminderDigestHour', 'tlpDefault', 'auditMinimizeClientData'],
            'address'               => ['addressStreet', 'addressPostalCode', 'addressCity', 'addressCountry', 'controllerEmail', 'controllerPhone', 'legalRepresentative'],
            'privacy'               => ['dpoContactName', 'dpoContactEmail', 'dpoAppointmentDate', 'dpoIsExternal', 'dpoAuthorityNotifiedAt', 'dpoDeputyName', 'dpoNotRequiredReason', 'dpoNotRequiredReconfirmed', 'representativeName', 'representativeContact'],
            'risk_assessment'       => ['riskMethodology', 'wizardMaturityTarget'],
            'entity_classification' => ['doraEntityCategory', 'doraEntityType', 'doraTotalAssets'],
            'advanced'              => ['supervisoryAuthorities', 'dataRetentionPolicies', 'csirtEndpoints', 'crisisTeamOnCall'],
        ];
    }
}
