<?php

declare(strict_types=1);

namespace App\Service\PolicyWizard;


/**
 * Policy-Wizard — GDPR section catalogue.
 *
 * Per `docs/plans/policy-wizard/06-dpo-input.md` §0 Decision Matrix v2,
 * the DPO addon contributes 8 sections + 2 appendices that MERGE into
 * existing ISO 27001 host policies (rather than spawning standalone
 * privacy documents). The 5 genuinely standalone privacy artefacts
 * (DPO Charter, RoPA Methodology, DPIA Methodology, DSR Procedure,
 * Retention Schedule) are seeded by
 * {@see \App\Command\SeedPrivacyPolicyTemplatesCommand} and are NOT
 * represented here.
 *
 * The catalogue is consulted by {@see DocumentGenerator} when the
 * tenant adopted both ISO 27001 AND GDPR scope: every ISO host policy
 * whose topic appears here grows one or more privacy `DocumentSection`
 * rows. The sections have no sign-off of their own; the policy is approved as a whole.
 *
 * A static lookup driven by ISO topic key. Unlike the further norms woven
 * into the policy text (config/policy_norm_map.yaml), the GDPR addon emits
 * per-section `DocumentSection` rows.
 *
 * Sections (10 total per §0 Decision Matrix v2; since 2026-12-06 the HR, classification, transfer and asset rows
 * are hosted by the staff policy acceptable_use, into which those topics were merged):
 *
 *  | ISO Topic               | Section Key                       | GDPR Article |
 *  |-------------------------|-----------------------------------|------------------------- |
 *  | acceptable_use          | gdpr_lawful_basis_workplace       | Art. 6, 9 |
 *  | acceptable_use (HR)     | gdpr_dpo_mandate                  | Art. 37-39 |
 *  | acceptable_use (class.) | gdpr_special_categories       | Art. 9 |
 *  | secure_development      | gdpr_privacy_by_design            | Art. 25 |
 *  | secure_development      | gdpr_ai_systems                   | Art. 22 + EU AI Act |
 *  | supplier_relationships  | gdpr_joint_controllers            | Art. 26 |
 *  | acceptable_use (transf.)| gdpr_international_transfers      | Art. 44-49 (Schrems II) |
 *  | acceptable_use (assets) | gdpr_retention_minimisation       | Art. 5(1)(c)+(e) |
 *  | incident_management     | gdpr_breach_72h                   | Art. 33 |
 *  | physical_security       | gdpr_premises_processing          | Art. 32 |
 */
final class GdprSectionCatalogue
{
    /**
     * Catalogue rows. Each entry binds an ISO topic key to a unique
     * section key + GDPR articles per §0 v2.
     *
     * @var list<array{
     *   iso_topic: string,
     *   section_key: string,
     *   gdpr_articles: list<string>,
     * }>
     */
    public const array SECTIONS = [
        [
            'iso_topic'     => 'acceptable_use',
            'section_key'   => 'gdpr_lawful_basis_workplace',
            'gdpr_articles' => ['Art. 6', 'Art. 9'],
        ],
        [
            'iso_topic'     => 'acceptable_use', // hr_security merged 2026-12-06
            'section_key'   => 'gdpr_dpo_mandate',
            'gdpr_articles' => ['Art. 37', 'Art. 38', 'Art. 39'],
        ],
        [
            'iso_topic'     => 'acceptable_use', // information_classification merged 2026-12-06
            'section_key'   => 'gdpr_special_categories',
            'gdpr_articles' => ['Art. 9'],
        ],
        [
            'iso_topic'     => 'secure_development',
            'section_key'   => 'gdpr_privacy_by_design',
            'gdpr_articles' => ['Art. 25'],
        ],
        [
            'iso_topic'     => 'secure_development',
            'section_key'   => 'gdpr_ai_systems',
            'gdpr_articles' => ['Art. 22', 'EU AI Act'],
        ],
        [
            'iso_topic'     => 'supplier_relationships',
            'section_key'   => 'gdpr_joint_controllers',
            'gdpr_articles' => ['Art. 26'],
        ],
        [
            'iso_topic'     => 'acceptable_use', // information_transfer merged 2026-12-06
            'section_key'   => 'gdpr_international_transfers',
            'gdpr_articles' => ['Art. 44', 'Art. 45', 'Art. 46', 'Art. 47', 'Art. 48', 'Art. 49'],
        ],
        [
            'iso_topic'     => 'acceptable_use', // asset_management merged 2026-12-06
            'section_key'   => 'gdpr_retention_minimisation',
            'gdpr_articles' => ['Art. 5(1)(c)', 'Art. 5(1)(e)'],
        ],
        [
            'iso_topic'     => 'incident_management',
            'section_key'   => 'gdpr_breach_72h',
            'gdpr_articles' => ['Art. 33'],
        ],
        [
            'iso_topic'     => 'physical_security',
            'section_key'   => 'gdpr_premises_processing',
            'gdpr_articles' => ['Art. 32'],
        ],
    ];

    /**
     * Lookup helper. Returns every catalogue row whose `iso_topic`
     * matches. A topic may carry multiple sections (e.g. `secure_development`
     * gets both `gdpr_privacy_by_design` and `gdpr_ai_systems`).
     *
     * @return list<array{
     *   iso_topic: string,
     *   section_key: string,
     *   gdpr_articles: list<string>,
     * }>
     */
    public function getSectionsFor(string $isoTopic): array
    {
        $hits = [];
        foreach (self::SECTIONS as $row) {
            if ($row['iso_topic'] === $isoTopic) {
                $hits[] = $row;
            }
        }
        return $hits;
    }

    /**
     * Total number of catalogue rows. Used by tests + sanity-check
     * assertions that the catalogue stays aligned with §0 Decision
     * Matrix v2 (10 entries).
     */
    public function count(): int
    {
        return count(self::SECTIONS);
    }

    /**
     * @return list<array{
     *   iso_topic: string,
     *   section_key: string,
     *   gdpr_articles: list<string>,
     * }>
     */
    public function all(): array
    {
        return self::SECTIONS;
    }

    /** Prose of a GDPR section in `policy_privacy_sections.{de,en}.yaml`. */
    public static function bodyKey(string $isoTopic, string $sectionKey): string
    {
        return sprintf('policy.iso27001.%s.v1.gdpr_section.%s.body', $isoTopic, $sectionKey);
    }
}
