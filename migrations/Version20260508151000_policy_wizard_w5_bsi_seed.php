<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Policy-Wizard Sprint W5-A — BSI PolicyTemplate seed.
 *
 * Seeds the 28 BSI Pflicht-Richtlinien from Anhang A of
 * `docs/plans/policy-wizard/02-bsi-input.md` plus the Schutzbedarfs-
 * feststellungs-Methodik (§4.1) = 29 PolicyTemplate rows.
 *
 * Idempotent: every INSERT uses ON DUPLICATE KEY UPDATE on the
 * `policy_template.key_name` unique index. Re-running on a database
 * that already has the rows updates the description / linked-anchor
 * snapshot in place. The bodies / titles point at translation keys
 * (`policy.bsi.<topic>.v1.body`) — real content is authored in W5-E.
 *
 * Per CLAUDE.md pitfall #6: plain SQL only, no PREPARE/EXECUTE
 * patterns; `isTransactional()=false` because INSERTs into
 * `policy_template` after the column-add migration (Version20260508150000)
 * need their own implicit-commit boundary.
 *
 * The catalogue is frozen in {@see self::TEMPLATES}: a migration must not
 * depend on mutable application code (the former seeder command was removed).
 */
final class Version20260508151000_policy_wizard_w5_bsi_seed extends AbstractMigration
{
    private const string CREATED_AT = '2026-05-08 15:10:00';

    private const string STANDARD = 'bsi';

    /** Frozen copy of the catalogue as seeded in May 2026. */
    private const array TEMPLATES = [
        // 1 — IT-Sicherheitsleitlinie (top-level Leitlinie)
        [
            'key' => 'bsi.it_security_policy',
            'topic' => 'it_security_policy',
            'document_type' => 'policy',
            'norm_ref' => 'ISMS.1.A4',
            'title_translation_key' => 'policy.bsi.it_security_policy.v1.title',
            'body_translation_key' => 'policy.bsi.it_security_policy.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => ['ISMS.1.A4', 'ISMS.1.A5', 'ISMS.1.A2'],
            'linked_annex_a_controls' => ['A.5.1'],
            'review_interval_months' => 24,
            'approval_chain' => ['ROLE_CISO', 'ROLE_TOP_MGMT'],
            'dpo_section_required' => false,
        ],
        // 2 — ISMS-Konzept (Sicherheitskonzept)
        [
            'key' => 'bsi.isms_concept',
            'topic' => 'isms_concept',
            'document_type' => 'programme',
            'norm_ref' => 'ISMS.1.A6',
            'title_translation_key' => 'policy.bsi.isms_concept.v1.title',
            'body_translation_key' => 'policy.bsi.isms_concept.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => ['ISMS.1.A6'],
            'linked_annex_a_controls' => [],
            'review_interval_months' => 12,
            'approval_chain' => ['ROLE_CISO', 'ROLE_TOP_MGMT'],
            'dpo_section_required' => false,
        ],
        // 3 — Sicherheitsorganisation
        [
            'key' => 'bsi.security_organization',
            'topic' => 'security_organization',
            'document_type' => 'policy',
            'norm_ref' => 'ISMS.1.A1',
            'title_translation_key' => 'policy.bsi.security_organization.v1.title',
            'body_translation_key' => 'policy.bsi.security_organization.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => ['ISMS.1.A1', 'ISMS.1.A3', 'ISMS.1.A8'],
            'linked_annex_a_controls' => ['A.5.2', 'A.5.3'],
            'review_interval_months' => 12,
            'approval_chain' => ['ROLE_CISO', 'ROLE_TOP_MGMT'],
            'dpo_section_required' => false,
        ],
        // 4 — Organisationsrichtlinie
        [
            'key' => 'bsi.organization_policy',
            'topic' => 'organization_policy',
            'document_type' => 'policy',
            'norm_ref' => 'ORP.1',
            'title_translation_key' => 'policy.bsi.organization_policy.v1.title',
            'body_translation_key' => 'policy.bsi.organization_policy.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => ['ORP.1.A1', 'ORP.1.A2', 'ORP.1.A3'],
            'linked_annex_a_controls' => ['A.5.4'],
            'review_interval_months' => 24,
            'approval_chain' => ['ROLE_CISO', 'ROLE_TOP_MGMT'],
            'dpo_section_required' => false,
        ],
        // 5 — Personalrichtlinie
        [
            'key' => 'bsi.personnel_policy',
            'topic' => 'personnel_policy',
            'document_type' => 'policy',
            'norm_ref' => 'ORP.2',
            'title_translation_key' => 'policy.bsi.personnel_policy.v1.title',
            'body_translation_key' => 'policy.bsi.personnel_policy.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => ['ORP.2.A1', 'ORP.2.A2', 'ORP.2.A3', 'ORP.2.A4', 'ORP.2.A5'],
            'linked_annex_a_controls' => ['A.6.1', 'A.6.2', 'A.6.5'],
            'review_interval_months' => 24,
            'approval_chain' => ['ROLE_CISO', 'ROLE_TOP_MGMT'],
            'dpo_section_required' => true,
        ],
        // 6 — Awareness-Richtlinie
        [
            'key' => 'bsi.awareness_policy',
            'topic' => 'awareness_policy',
            'document_type' => 'policy',
            'norm_ref' => 'ORP.3',
            'title_translation_key' => 'policy.bsi.awareness_policy.v1.title',
            'body_translation_key' => 'policy.bsi.awareness_policy.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => ['ORP.3.A1', 'ORP.3.A2', 'ORP.3.A3', 'ORP.3.A4'],
            'linked_annex_a_controls' => ['A.6.3'],
            'review_interval_months' => 12,
            'approval_chain' => ['ROLE_CISO'],
            'dpo_section_required' => false,
        ],
        // 7 — IAM-Richtlinie (Basis+Std)
        [
            'key' => 'bsi.iam',
            'topic' => 'iam',
            'document_type' => 'policy',
            'norm_ref' => 'ORP.4',
            'title_translation_key' => 'policy.bsi.iam.v1.title',
            'body_translation_key' => 'policy.bsi.iam.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_STANDARD,
            'linked_bsi_bausteine' => [
                'ORP.4.A1', 'ORP.4.A2', 'ORP.4.A3', 'ORP.4.A4', 'ORP.4.A5',
                'ORP.4.A6', 'ORP.4.A7', 'ORP.4.A8', 'ORP.4.A9', 'ORP.4.A22',
            ],
            'linked_annex_a_controls' => ['A.5.15', 'A.5.16', 'A.5.17', 'A.5.18', 'A.8.2'],
            'review_interval_months' => 12,
            'approval_chain' => ['ROLE_CISO'],
            'dpo_section_required' => false,
        ],
        // 8 — Kryptokonzept
        [
            'key' => 'bsi.crypto_concept',
            'topic' => 'crypto_concept',
            'document_type' => 'programme',
            'norm_ref' => 'CON.1',
            'title_translation_key' => 'policy.bsi.crypto_concept.v1.title',
            'body_translation_key' => 'policy.bsi.crypto_concept.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => ['CON.1.A1', 'CON.1.A2', 'CON.1.A3', 'CON.1.A4', 'CON.1.A6'],
            'linked_annex_a_controls' => ['A.8.24'],
            'review_interval_months' => 24,
            'approval_chain' => ['ROLE_CISO'],
            'dpo_section_required' => false,
        ],
        // 9 — Datenschutz-Richtlinie
        [
            'key' => 'bsi.privacy_policy',
            'topic' => 'privacy_policy',
            'document_type' => 'policy',
            'norm_ref' => 'CON.2',
            'title_translation_key' => 'policy.bsi.privacy_policy.v1.title',
            'body_translation_key' => 'policy.bsi.privacy_policy.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => ['CON.2.A1', 'CON.2.A2'],
            'linked_annex_a_controls' => ['A.5.34'],
            'review_interval_months' => 12,
            'approval_chain' => ['ROLE_DPO', 'ROLE_CISO'],
            'dpo_section_required' => true,
        ],
        // 10 — Datensicherungskonzept
        [
            'key' => 'bsi.backup_concept',
            'topic' => 'backup_concept',
            'document_type' => 'programme',
            'norm_ref' => 'CON.3',
            'title_translation_key' => 'policy.bsi.backup_concept.v1.title',
            'body_translation_key' => 'policy.bsi.backup_concept.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => ['CON.3.A1', 'CON.3.A2', 'CON.3.A3', 'CON.3.A4', 'CON.3.A5', 'CON.3.A6'],
            'linked_annex_a_controls' => ['A.8.13'],
            'review_interval_months' => 12,
            'approval_chain' => ['ROLE_CISO', 'ROLE_BCM_OFFICER'],
            'dpo_section_required' => false,
        ],
        // 11 — Lösch-/Vernichtungsrichtlinie
        [
            'key' => 'bsi.deletion_policy',
            'topic' => 'deletion_policy',
            'document_type' => 'policy',
            'norm_ref' => 'CON.6',
            'title_translation_key' => 'policy.bsi.deletion_policy.v1.title',
            'body_translation_key' => 'policy.bsi.deletion_policy.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => ['CON.6.A1', 'CON.6.A2'],
            'linked_annex_a_controls' => ['A.7.10', 'A.7.14', 'A.8.10'],
            'review_interval_months' => 24,
            'approval_chain' => ['ROLE_CISO', 'ROLE_DPO'],
            'dpo_section_required' => true,
        ],
        // 12 — Auslandsreisen-Richtlinie
        [
            'key' => 'bsi.foreign_travel_policy',
            'topic' => 'foreign_travel_policy',
            'document_type' => 'policy',
            'norm_ref' => 'CON.7',
            'title_translation_key' => 'policy.bsi.foreign_travel_policy.v1.title',
            'body_translation_key' => 'policy.bsi.foreign_travel_policy.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => ['CON.7.A1', 'CON.7.A2', 'CON.7.A3', 'CON.7.A4', 'CON.7.A5', 'CON.7.A6'],
            'linked_annex_a_controls' => ['A.6.7', 'A.7.9', 'A.8.1'],
            'review_interval_months' => 24,
            'approval_chain' => ['ROLE_CISO'],
            'dpo_section_required' => false,
        ],
        // 13 — Software-Entwicklungsrichtlinie
        [
            'key' => 'bsi.software_development_policy',
            'topic' => 'software_development_policy',
            'document_type' => 'policy',
            'norm_ref' => 'CON.8',
            'title_translation_key' => 'policy.bsi.software_development_policy.v1.title',
            'body_translation_key' => 'policy.bsi.software_development_policy.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => ['CON.8.A1', 'CON.8.A2', 'CON.8.A3', 'CON.8.A4', 'CON.8.A5', 'CON.8.A6'],
            'linked_annex_a_controls' => ['A.8.25', 'A.8.26', 'A.8.27', 'A.8.28', 'A.8.29', 'A.8.30', 'A.8.31'],
            'review_interval_months' => 12,
            'approval_chain' => ['ROLE_CISO'],
            'dpo_section_required' => false,
        ],
        // 14 — Informationsaustausch-Richtlinie
        [
            'key' => 'bsi.information_exchange_policy',
            'topic' => 'information_exchange_policy',
            'document_type' => 'policy',
            'norm_ref' => 'CON.9',
            'title_translation_key' => 'policy.bsi.information_exchange_policy.v1.title',
            'body_translation_key' => 'policy.bsi.information_exchange_policy.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => ['CON.9.A1', 'CON.9.A2', 'CON.9.A3'],
            'linked_annex_a_controls' => ['A.5.14'],
            'review_interval_months' => 24,
            'approval_chain' => ['ROLE_CISO'],
            'dpo_section_required' => false,
        ],
        // 15 — Webanwendungs-Richtlinie
        [
            'key' => 'bsi.web_application_policy',
            'topic' => 'web_application_policy',
            'document_type' => 'policy',
            'norm_ref' => 'CON.10',
            'title_translation_key' => 'policy.bsi.web_application_policy.v1.title',
            'body_translation_key' => 'policy.bsi.web_application_policy.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => ['CON.10.A1', 'CON.10.A2', 'CON.10.A3', 'CON.10.A4', 'CON.10.A5'],
            'linked_annex_a_controls' => ['A.8.26'],
            'review_interval_months' => 12,
            'approval_chain' => ['ROLE_CISO'],
            'dpo_section_required' => false,
        ],
        // 16 — IT-Administrations-Richtlinie
        [
            'key' => 'bsi.it_administration_policy',
            'topic' => 'it_administration_policy',
            'document_type' => 'policy',
            'norm_ref' => 'OPS.1.1.2',
            'title_translation_key' => 'policy.bsi.it_administration_policy.v1.title',
            'body_translation_key' => 'policy.bsi.it_administration_policy.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => [
                'OPS.1.1.2.A1', 'OPS.1.1.2.A2', 'OPS.1.1.2.A3',
                'OPS.1.1.2.A4', 'OPS.1.1.2.A5', 'OPS.1.1.2.A6', 'OPS.1.1.2.A21',
            ],
            'linked_annex_a_controls' => ['A.8.2', 'A.8.18'],
            'review_interval_months' => 12,
            'approval_chain' => ['ROLE_CISO'],
            'dpo_section_required' => false,
        ],
        // 17 — Patch-/Change-Mgmt-Richtlinie
        [
            'key' => 'bsi.patch_change_management_policy',
            'topic' => 'patch_change_management_policy',
            'document_type' => 'policy',
            'norm_ref' => 'OPS.1.1.3',
            'title_translation_key' => 'policy.bsi.patch_change_management_policy.v1.title',
            'body_translation_key' => 'policy.bsi.patch_change_management_policy.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => ['OPS.1.1.3.A1', 'OPS.1.1.3.A2', 'OPS.1.1.3.A3', 'OPS.1.1.3.A4', 'OPS.1.1.3.A5', 'OPS.1.1.3.A6'],
            'linked_annex_a_controls' => ['A.8.8', 'A.8.9', 'A.8.32'],
            'review_interval_months' => 12,
            'approval_chain' => ['ROLE_CISO'],
            'dpo_section_required' => false,
        ],
        // 18 — Schadprogramm-Schutz-Richtlinie
        [
            'key' => 'bsi.malware_protection_policy',
            'topic' => 'malware_protection_policy',
            'document_type' => 'policy',
            'norm_ref' => 'OPS.1.1.4',
            'title_translation_key' => 'policy.bsi.malware_protection_policy.v1.title',
            'body_translation_key' => 'policy.bsi.malware_protection_policy.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => [
                'OPS.1.1.4.A1', 'OPS.1.1.4.A2', 'OPS.1.1.4.A3',
                'OPS.1.1.4.A4', 'OPS.1.1.4.A5', 'OPS.1.1.4.A6', 'OPS.1.1.4.A7',
            ],
            'linked_annex_a_controls' => ['A.8.7'],
            'review_interval_months' => 12,
            'approval_chain' => ['ROLE_CISO'],
            'dpo_section_required' => false,
        ],
        // 19 — Protokollierungsrichtlinie
        [
            'key' => 'bsi.logging_policy',
            'topic' => 'logging_policy',
            'document_type' => 'policy',
            'norm_ref' => 'OPS.1.1.5',
            'title_translation_key' => 'policy.bsi.logging_policy.v1.title',
            'body_translation_key' => 'policy.bsi.logging_policy.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => ['OPS.1.1.5.A1', 'OPS.1.1.5.A2', 'OPS.1.1.5.A3', 'OPS.1.1.5.A4'],
            'linked_annex_a_controls' => ['A.8.15', 'A.8.16', 'A.8.17'],
            'review_interval_months' => 12,
            'approval_chain' => ['ROLE_CISO', 'ROLE_DPO'],
            'dpo_section_required' => true,
        ],
        // 20 — SW-Test-/Freigabe-Richtlinie
        [
            'key' => 'bsi.software_test_release_policy',
            'topic' => 'software_test_release_policy',
            'document_type' => 'policy',
            'norm_ref' => 'OPS.1.1.6',
            'title_translation_key' => 'policy.bsi.software_test_release_policy.v1.title',
            'body_translation_key' => 'policy.bsi.software_test_release_policy.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => ['OPS.1.1.6.A1', 'OPS.1.1.6.A2', 'OPS.1.1.6.A3', 'OPS.1.1.6.A4'],
            'linked_annex_a_controls' => ['A.8.29', 'A.8.31'],
            'review_interval_months' => 12,
            'approval_chain' => ['ROLE_CISO'],
            'dpo_section_required' => false,
        ],
        // 21 — Telearbeits-Richtlinie
        [
            'key' => 'bsi.teleworking_policy',
            'topic' => 'teleworking_policy',
            'document_type' => 'policy',
            'norm_ref' => 'OPS.1.2.4',
            'title_translation_key' => 'policy.bsi.teleworking_policy.v1.title',
            'body_translation_key' => 'policy.bsi.teleworking_policy.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => ['OPS.1.2.4.A1', 'OPS.1.2.4.A2', 'OPS.1.2.4.A3'],
            'linked_annex_a_controls' => ['A.6.7'],
            'review_interval_months' => 24,
            'approval_chain' => ['ROLE_CISO'],
            'dpo_section_required' => false,
        ],
        // 22 — Fernwartungs-Richtlinie
        [
            'key' => 'bsi.remote_maintenance_policy',
            'topic' => 'remote_maintenance_policy',
            'document_type' => 'policy',
            'norm_ref' => 'OPS.1.2.5',
            'title_translation_key' => 'policy.bsi.remote_maintenance_policy.v1.title',
            'body_translation_key' => 'policy.bsi.remote_maintenance_policy.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => ['OPS.1.2.5.A1', 'OPS.1.2.5.A2', 'OPS.1.2.5.A3', 'OPS.1.2.5.A4'],
            'linked_annex_a_controls' => ['A.8.21'],
            'review_interval_months' => 12,
            'approval_chain' => ['ROLE_CISO'],
            'dpo_section_required' => false,
        ],
        // 23 — Cloud-Nutzungsrichtlinie
        [
            'key' => 'bsi.cloud_usage_policy',
            'topic' => 'cloud_usage_policy',
            'document_type' => 'policy',
            'norm_ref' => 'OPS.2.2',
            'title_translation_key' => 'policy.bsi.cloud_usage_policy.v1.title',
            'body_translation_key' => 'policy.bsi.cloud_usage_policy.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => ['OPS.2.2.A1', 'OPS.2.2.A2', 'OPS.2.2.A3', 'OPS.2.2.A4', 'OPS.2.2.A5'],
            'linked_annex_a_controls' => ['A.5.23'],
            'review_interval_months' => 12,
            'approval_chain' => ['ROLE_CISO'],
            'dpo_section_required' => false,
        ],
        // 24 — Outsourcing-/Lieferanten-Richtlinie
        [
            'key' => 'bsi.outsourcing_supplier_policy',
            'topic' => 'outsourcing_supplier_policy',
            'document_type' => 'policy',
            'norm_ref' => 'OPS.2.3',
            'title_translation_key' => 'policy.bsi.outsourcing_supplier_policy.v1.title',
            'body_translation_key' => 'policy.bsi.outsourcing_supplier_policy.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => ['OPS.2.3.A1', 'OPS.2.3.A2', 'OPS.2.3.A3', 'OPS.2.3.A4', 'OPS.2.3.A5'],
            'linked_annex_a_controls' => ['A.5.19', 'A.5.20', 'A.5.21', 'A.5.22', 'A.5.23'],
            'review_interval_months' => 12,
            'approval_chain' => ['ROLE_CISO'],
            'dpo_section_required' => false,
        ],
        // 25 — Detektionsrichtlinie
        [
            'key' => 'bsi.detection_policy',
            'topic' => 'detection_policy',
            'document_type' => 'policy',
            'norm_ref' => 'DER.1',
            'title_translation_key' => 'policy.bsi.detection_policy.v1.title',
            'body_translation_key' => 'policy.bsi.detection_policy.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => ['DER.1.A1', 'DER.1.A2', 'DER.1.A3', 'DER.1.A4'],
            'linked_annex_a_controls' => ['A.8.16'],
            'review_interval_months' => 12,
            'approval_chain' => ['ROLE_CISO'],
            'dpo_section_required' => false,
        ],
        // 26 — Incident-Response-Richtlinie
        [
            'key' => 'bsi.incident_response',
            'topic' => 'incident_response',
            'document_type' => 'policy',
            'norm_ref' => 'DER.2.1',
            'title_translation_key' => 'policy.bsi.incident_response.v1.title',
            'body_translation_key' => 'policy.bsi.incident_response.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => ['DER.2.1.A1', 'DER.2.1.A2', 'DER.2.1.A3', 'DER.2.1.A4', 'DER.2.1.A5', 'DER.2.1.A6'],
            'linked_annex_a_controls' => ['A.5.24', 'A.5.25', 'A.5.26', 'A.5.27', 'A.5.28'],
            'review_interval_months' => 12,
            'approval_chain' => ['ROLE_CISO', 'ROLE_TOP_MGMT'],
            'dpo_section_required' => false,
        ],
        // 27 — IT-Forensik-Richtlinie
        [
            'key' => 'bsi.it_forensics',
            'topic' => 'it_forensics',
            'document_type' => 'policy',
            'norm_ref' => 'DER.2.2',
            'title_translation_key' => 'policy.bsi.it_forensics.v1.title',
            'body_translation_key' => 'policy.bsi.it_forensics.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => ['DER.2.2.A1', 'DER.2.2.A2', 'DER.2.2.A3'],
            'linked_annex_a_controls' => ['A.5.28'],
            'review_interval_months' => 24,
            'approval_chain' => ['ROLE_CISO', 'ROLE_DPO'],
            'dpo_section_required' => true,
        ],
        // 28 — Notfallmanagement-Richtlinie (BSI 200-4)
        [
            'key' => 'bsi.emergency_management',
            'topic' => 'emergency_management',
            'document_type' => 'policy',
            'norm_ref' => 'DER.4',
            'title_translation_key' => 'policy.bsi.emergency_management.v1.title',
            'body_translation_key' => 'policy.bsi.emergency_management.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => ['DER.4.A1', 'DER.4.A2', 'DER.4.A3', 'DER.4.A4'],
            'linked_annex_a_controls' => ['A.5.29', 'A.5.30'],
            'review_interval_months' => 12,
            'approval_chain' => ['ROLE_CISO', 'ROLE_BCM_OFFICER', 'ROLE_TOP_MGMT'],
            'dpo_section_required' => false,
        ],
        // 29 — Schutzbedarfsfeststellungs-Methodik (Methode-Doku, §4.1)
        [
            'key' => 'bsi.protection_needs_methodology',
            'topic' => 'protection_needs_methodology',
            'document_type' => 'methodology',
            'norm_ref' => 'BSI 200-2 Kap. 6',
            'title_translation_key' => 'policy.bsi.protection_needs_methodology.v1.title',
            'body_translation_key' => 'policy.bsi.protection_needs_methodology.v1.body',
            'bsi_tier' => PolicyTemplate::BSI_TIER_BASIS,
            'linked_bsi_bausteine' => [],
            'linked_annex_a_controls' => [],
            'review_interval_months' => 24,
            'approval_chain' => ['ROLE_CISO', 'ROLE_TOP_MGMT'],
            'dpo_section_required' => false,
        ],
    ];

    public function isTransactional(): bool
    {
        // No DDL but the W5 column-add migration just committed; we keep
        // the per-INSERT implicit boundary by disabling Doctrine's outer
        // transaction (consistent with the W4 seed pattern).
        return false;
    }

    public function getDescription(): string
    {
        return 'Policy-Wizard W5-A: seed 28 BSI Pflicht-Richtlinien + 1 '
            . 'Schutzbedarfsfeststellungs-Methodik = 29 PolicyTemplate rows. '
            . 'Source: BSI IT-Grundschutz-Kompendium Edition 2023, BSI 200-1/200-2/200-4.';
    }

    public function up(Schema $schema): void
    {
        $createdAt = $this->connection->quote(self::CREATED_AT);
        $standardQ = $this->connection->quote(self::STANDARD);

        foreach (self::TEMPLATES as $row) {
            $keyQ = $this->connection->quote($row['key']);
            $topicQ = $this->connection->quote($row['topic']);
            $docTypeQ = $this->connection->quote($row['document_type']);
            $normQ = $this->connection->quote($row['norm_ref']);
            $titleQ = $this->connection->quote($row['title_translation_key']);
            $bodyQ = $this->connection->quote($row['body_translation_key']);
            $tierQ = $this->connection->quote($row['bsi_tier']);

            $linkedBsiBausteineQ = $this->connection->quote(json_encode(
                $row['linked_bsi_bausteine'],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
            ));

            $bausteineRoots = $this->bausteineRoots($row['linked_bsi_bausteine']);
            $linkedBausteineQ = $bausteineRoots === null
                ? 'NULL'
                : $this->connection->quote(json_encode(
                    $bausteineRoots,
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
                ));

            $linkedAnnexQ = $row['linked_annex_a_controls'] === []
                ? 'NULL'
                : $this->connection->quote(json_encode(
                    $row['linked_annex_a_controls'],
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
                ));

            $approvalQ = $this->connection->quote(json_encode(
                $row['approval_chain'],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
            ));
            $reviewMonths = (int) $row['review_interval_months'];
            $dpo = $row['dpo_section_required'] ? 1 : 0;

            $this->addSql(<<<SQL
                INSERT INTO policy_template (
                    key_name, standard, topic, document_type, norm_ref,
                    title_translation_key, body_translation_key,
                    linked_annex_a_controls, linked_bausteine, linked_bsi_bausteine,
                    linked_dora_articles, affected_functions,
                    review_interval_months, approval_chain,
                    climate_change_wording, dpo_section_required,
                    bsi_tier, is_active, version, created_at
                ) VALUES (
                    {$keyQ}, {$standardQ}, {$topicQ}, {$docTypeQ}, {$normQ},
                    {$titleQ}, {$bodyQ},
                    {$linkedAnnexQ}, {$linkedBausteineQ}, {$linkedBsiBausteineQ},
                    NULL, NULL,
                    {$reviewMonths}, {$approvalQ},
                    0, {$dpo},
                    {$tierQ}, 1, 1, {$createdAt}
                )
                ON DUPLICATE KEY UPDATE
                    standard = VALUES(standard),
                    topic = VALUES(topic),
                    document_type = VALUES(document_type),
                    norm_ref = VALUES(norm_ref),
                    title_translation_key = VALUES(title_translation_key),
                    body_translation_key = VALUES(body_translation_key),
                    linked_annex_a_controls = VALUES(linked_annex_a_controls),
                    linked_bausteine = VALUES(linked_bausteine),
                    linked_bsi_bausteine = VALUES(linked_bsi_bausteine),
                    review_interval_months = VALUES(review_interval_months),
                    approval_chain = VALUES(approval_chain),
                    climate_change_wording = VALUES(climate_change_wording),
                    dpo_section_required = VALUES(dpo_section_required),
                    bsi_tier = VALUES(bsi_tier),
                    is_active = VALUES(is_active),
                    updated_at = {$createdAt}
            SQL);
        }
    }

    public function down(Schema $schema): void
    {
        foreach (self::TEMPLATES as $row) {
            $keyQ = $this->connection->quote($row['key']);
            $this->addSql(<<<SQL
                DELETE FROM policy_template WHERE key_name = {$keyQ}
            SQL);
        }
    }

    /**
     * Kept inline so the migration is usable even when the App namespace isn't
     * loaded (some recovery paths run migrations against a stripped autoloader).
     *
     * @param list<string> $anchors
     * @return list<string>|null
     */
    private function bausteineRoots(array $anchors): ?array
    {
        $seen = [];
        foreach ($anchors as $anchor) {
            $parts = explode('.', $anchor);
            $count = count($parts);
            if ($count < 2) {
                continue;
            }
            if ($count >= 2 && preg_match('/^A\d+$/', $parts[$count - 1]) === 1) {
                array_pop($parts);
            }
            $root = implode('.', $parts);
            if ($root === '' || isset($seen[$root])) {
                continue;
            }
            $seen[$root] = true;
        }
        $result = array_keys($seen);
        return $result === [] ? null : $result;
    }
}
