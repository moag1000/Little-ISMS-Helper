<?php

declare(strict_types=1);

namespace App\Service\Compliance;

use App\Entity\ComplianceFramework;
use App\Entity\ComplianceRequirement;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Reusable loader for the DORA Level-2 catalogue (RTS / ITS / CIRs / Joint
 * Guidelines) issued by the ESAs Joint Committee under DORA (Regulation
 * EU 2022/2554).
 *
 * Extracted from {@see \App\Command\LoadDoraRtsItsFullCommand} so the same
 * Level-2 rows flow through BOTH paths:
 *   1. the standalone CLI command `app:load-dora-rts-its-full`, and
 *   2. the framework-loader registry path
 *      ({@see \App\Command\LoadDoraRequirementsCommand::loadRequirements()}),
 *      which is what the setup-wizard / admin "load framework" UI invokes.
 *
 * Before this extraction the Level-2 catalogue was ONLY reachable via the
 * manual CLI command — never the registry — so a fresh install loaded zero
 * RTS/ITS requirementIds and the `dora-rts-its_to_iso27001-2022` mapping
 * (whose `source` ids are `RTS-ICT-RMF-Art.*` etc.) had nothing to resolve
 * against. The MappingValidatorService then rejected the whole mapping file
 * ("source '…' not found in framework 'DORA'."), so the Level-2 depth was
 * invisible at runtime.
 *
 * Identifier convention (Level-2) — the number after `Art.` is the article of the act itself
 * (EUR-Lex, checked 2026-12; the binding act table is docs/DORA.md):
 *   - 'RTS-ICT-RMF-Art.X'           — CDR (EU) 2024/1774 (UNVERIFIED numbering, see `unverified`)
 *   - 'RTS-ICT-RMF-SIMPL-Art.X'     — CDR (EU) 2024/1774, simplified framework (UNVERIFIED)
 *   - 'RTS-INC-CLASS-Art.X'         — CDR (EU) 2024/1772 classification of incidents
 *   - 'RTS-INC-REPORT-Art.X'        — CDR (EU) 2025/301 content and deadlines of incident reports
 *   - 'ITS-INC-REPORT-Art.X'        — CIR (EU) 2025/302 reporting forms and templates
 *   - 'ITS-Register-RT.XX.YY'       — CIR (EU) 2024/2956 register templates (UNVERIFIED; the act names them B_XX.YY)
 *   - 'RTS-Subcontracting-Art.X'    — CDR (EU) 2025/532 subcontracting
 *   - 'RTS-TLPT-Art.X'              — CDR (EU) 2025/1190 threat-led penetration testing (UNVERIFIED)
 *   - 'RTS-TPP-Policy-Art.X'        — CDR (EU) 2024/1773 contractual arrangements policy
 *   - 'RTS-Oversight-Art.X'         — CDR (EU) 2025/295 harmonised oversight conditions
 *   - 'RTS-CTPP-Crit-Art.X'         — CDR (EU) 2024/1502 CTPP designation criteria (UNVERIFIED)
 *   - 'CDR-Oversight-Fees-Art.X'    — CDR (EU) 2024/1505 oversight fees
 *   - 'GL-JC-NN'                    — Joint Guidelines (where applicable)
 *
 * Earlier releases numbered the articles of 1772, 2025/301, 2025/532, 2025/295, 1773 and 1505
 * from drafts and invented some; {@see DoraLevel2Rekey} maps every old id to its real article
 * (or retires it) and the migration moves the rows in place, so fulfilments, evidence and
 * mappings stay attached to the same row.
 *
 * Identifier convention (Level-1, EXISTING — DO NOT TOUCH):
 *   - 'DORA-N.M' / 'DORA-RTS-*' / 'DORA-ITS-*' — populated by
 *     {@see \App\Command\LoadDoraRequirementsCommand}.
 *
 * IMPORTANT: This loader inserts the NEW Level-2 IDs only and never overwrites
 * Level-1 'DORA-N.M'. It is idempotent — safe to run repeatedly. Existing
 * Level-2 rows are skipped unless $update is true.
 *
 * RATIONALE-VALIDATION CAVEAT:
 *   The exact article-numbering of the ESAs Final Reports / CDRs / CIRs MAY have
 *   shifted between draft and final publication. Where the text below is taken
 *   from a draft, the row description carries the VALIDATION_HINT phrase.
 *   Operational consumers (compliance teams) MUST cross-check identifiers
 *   against the OJ-published version before relying on them for audit.
 */
final class DoraRtsItsCatalogueLoader
{
    public const VALIDATION_HINT = 'Anwender muss gegen die offizielle ESAs-Final-Report-Veroeffentlichung validieren.';

    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * Persist the DORA Level-2 catalogue into the given framework.
     *
     * Does NOT flush — the caller owns the unit-of-work boundary so the
     * Level-1 + Level-2 rows can be flushed together.
     *
     * @return array{created: int, updated: int, skipped: int, total: int, blocks: int}
     */
    public function load(ComplianceFramework $framework, bool $update = false): array
    {
        $reqRepo = $this->em->getRepository(ComplianceRequirement::class);

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $total = 0;
        $blocks = $this->getAllBlocks();

        foreach ($blocks as $blockName => $block) {
            $category = $block['category'];
            $defaultPriority = $block['priority'] ?? 'high';
            foreach ($block['items'] as $reqId => $item) {
                $reqId = (string) $reqId;
                $total++;
                $req = $reqRepo->findOneBy(['framework' => $framework, 'requirementId' => $reqId]);
                $isNew = ($req === null);
                if (!$isNew && !$update) {
                    // Idempotent skip: existing Level-2 row, not updating.
                    $skipped++;
                    continue;
                }
                if ($isNew) {
                    $req = new ComplianceRequirement();
                    $req->setFramework($framework);
                    $req->setRequirementId($reqId);
                    $req->setRequirementType('detailed');
                    $created++;
                } else {
                    $updated++;
                }

                $title = is_string($item) ? $item : $item['title'];
                $itemPriority = is_array($item) ? ($item['priority'] ?? $defaultPriority) : $defaultPriority;
                $rationale = is_array($item) ? ($item['rationale'] ?? null) : null;
                $unsure = is_array($item) ? (bool) ($item['unsure'] ?? false) : false;

                $description = self::describe($reqId, $title, $blockName, $block, $rationale, $unsure);

                $req->setTitle(mb_substr($title, 0, 250));
                $req->setDescription($description);
                $req->setCategory($category);
                $req->setPriority($itemPriority);
                $this->em->persist($req);
            }
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'total' => $total,
            'blocks' => count($blocks),
        ];
    }

    /**
     * The description text of one Level-2 row (also used by the catalogue migration,
     * so a re-keyed row carries exactly what a fresh load would write).
     *
     * @param array{primary_source_url: string, lifecycle_state?: string, unverified?: bool} $block
     */
    public static function describe(string $reqId, string $title, string $blockName, array $block, ?string $rationale = null, bool $unsure = false): string
    {
        $lifecycleState = $block['lifecycle_state'] ?? 'published';
        $description = sprintf(
            "DORA Level-2 / %s — %s.\nQuelle: %s.\nLifecycle: %s.\nPrimary source URL: %s.",
            $reqId,
            $title,
            $blockName,
            $lifecycleState,
            $block['primary_source_url'],
        );
        if ($rationale !== null) {
            $description .= "\nKontext: " . $rationale;
        }
        if ($unsure || $lifecycleState !== 'published' || ($block['unverified'] ?? false)) {
            $description .= "\nValidierungs-Hinweis: " . self::VALIDATION_HINT;
        }

        return $description;
    }

    /**
     * Flat list of every Level-2 requirementId this loader produces.
     *
     * Used by the resolution-guard test to assert that every mapping `source`
     * id has a counterpart row, without needing a database.
     *
     * @return list<string>
     */
    public function requirementIds(): array
    {
        $ids = [];
        foreach ($this->getAllBlocks() as $block) {
            foreach (array_keys($block['items']) as $reqId) {
                $ids[] = (string) $reqId;
            }
        }

        return $ids;
    }

    /**
     * Returns the full Level-2 catalogue grouped by RTS / ITS / CIR block.
     * Each block has primary_source_url, category, priority defaults, and items.
     *
     * @return array<string, array{primary_source_url: string, category: string, priority?: string, lifecycle_state?: string, items: array<string, string|array{title: string, priority?: string, rationale?: string, unsure?: bool}>}>
     */
    private function getAllBlocks(): array
    {
        return self::blocks();
    }

    /**
     * Pure data, no services: the catalogue migration reads it too.
     *
     * @return array<string, array{primary_source_url: string, category: string, priority?: string, lifecycle_state?: string, unverified?: bool, items: array<string, string|array{title: string, priority?: string, rationale?: string, unsure?: bool}>}>
     */
    public static function blocks(): array
    {
        return [
            // ================================================================
            // A. CDR 2024/1774 — RTS on ICT Risk Management Framework (Art.15 DORA)
            // ================================================================
            'CDR 2024/1774 — RTS on ICT risk management tools, methods, processes and policies (Art.15 DORA)' => [
                'primary_source_url' => 'https://eur-lex.europa.eu/legal-content/DE/TXT/HTML/?uri=CELEX:32024R1774',
                'category' => 'RTS — ICT Risk Management Framework (CDR 2024/1774)',
                'priority' => 'high',
                'lifecycle_state' => 'published',
                'unverified' => true, // article numbers/titles not yet read at EUR-Lex (see docs/DORA.md)
                'items' => [
                    // Section I — General Provisions
                    'RTS-ICT-RMF-Art.1' => 'Subject matter — overall coverage of ICT risk management framework specifications',
                    'RTS-ICT-RMF-Art.2' => 'Overall risk profile and complexity — proportionality dimensions for framework design',
                    // Section II — ICT Security Policies, Procedures, Protocols, Tools
                    'RTS-ICT-RMF-Art.3' => 'ICT security policies, procedures, protocols and tools — main policy and supporting policies set',
                    'RTS-ICT-RMF-Art.4' => 'ICT risk management function — independence, role, reporting line to management body',
                    'RTS-ICT-RMF-Art.5' => 'ICT asset management policy and procedure — ownership, classification, criticality tagging',
                    'RTS-ICT-RMF-Art.6' => 'Encryption and cryptography — algorithms, key management lifecycle, post-quantum-readiness assessment',
                    'RTS-ICT-RMF-Art.7' => 'Cryptographic key management policy — generation, storage, rotation, revocation, HSM governance',
                    'RTS-ICT-RMF-Art.8' => 'ICT operations security — capacity, performance, configuration baseline management',
                    'RTS-ICT-RMF-Art.9' => 'Capacity and performance management procedures — forecasting, monitoring, scaling',
                    'RTS-ICT-RMF-Art.10' => 'Vulnerability and patch management — discovery, assessment, prioritisation, remediation timelines',
                    'RTS-ICT-RMF-Art.11' => 'Data and system security — protection at rest, in transit, in use; data leakage prevention',
                    'RTS-ICT-RMF-Art.12' => 'Logging — centralised log retention, integrity protection, retention period (commonly >= 1 year)',
                    'RTS-ICT-RMF-Art.13' => 'Network security — segmentation, segregation, perimeter, micro-segmentation, allow-listing',
                    'RTS-ICT-RMF-Art.14' => 'Securing information in transit — encryption-in-transit standards, certificate lifecycle',
                    'RTS-ICT-RMF-Art.15' => 'ICT project and change management — pre-prod testing, segregation of duties, rollback plans',
                    'RTS-ICT-RMF-Art.16' => 'ICT systems acquisition, development and maintenance — secure SDLC, dependency mgmt',
                    // Section II continued — Identity & Access
                    'RTS-ICT-RMF-Art.17' => 'Physical and environmental security — data center, BCP-relevant facilities, controlled access',
                    'RTS-ICT-RMF-Art.18' => 'Human resources policy — vetting, NDAs, role-based training, secure separation processes',
                    'RTS-ICT-RMF-Art.19' => 'Identity management — lifecycle (joiner-mover-leaver), unique attribution, periodic review',
                    'RTS-ICT-RMF-Art.20' => 'Access control — least privilege, segregation of duties, privileged access management (PAM)',
                    'RTS-ICT-RMF-Art.21' => 'ICT-related incident management policy — detection, classification, escalation criteria',
                    // Section II continued — Detection / Response / Continuity
                    'RTS-ICT-RMF-Art.22' => 'ICT-related incident detection mechanisms — SIEM, EDR, UEBA, anomaly detection, alert thresholds',
                    'RTS-ICT-RMF-Art.23' => 'ICT business continuity policy — RTO, RPO, alternate sites, scenario coverage',
                    'RTS-ICT-RMF-Art.24' => 'Components of the ICT business continuity plans — activation criteria, roles, communication',
                    'RTS-ICT-RMF-Art.25' => 'Testing of ICT business continuity plans — annual testing minimum, severe scenario coverage',
                    'RTS-ICT-RMF-Art.26' => 'ICT response and recovery plans — sequencing, dependencies, recovery point validation',
                    'RTS-ICT-RMF-Art.27' => 'Backup policies and procedures — segregation from production, immutability options, restoration tests',
                    // Section III — Specific Cases
                    'RTS-ICT-RMF-Art.28' => 'Reporting on review of the ICT risk management framework — content, frequency, addressee (management body)',
                    'RTS-ICT-RMF-Art.29' => 'Format and content of report on review of ICT risk management framework — minimum sections',
                    'RTS-ICT-RMF-Art.30' => 'Final provisions — entry into force, transitional measures',
                ],
            ],

            // ================================================================
            // A2. CDR 2024/1774 — RTS on Simplified ICT Risk Management Framework
            // ================================================================
            'CDR 2024/1774 — simplified ICT risk management framework (Art.16 DORA)' => [
                'primary_source_url' => 'https://eur-lex.europa.eu/legal-content/DE/TXT/HTML/?uri=CELEX:32024R1774',
                'category' => 'RTS — Simplified ICT Risk Management Framework (CDR 2024/1774)',
                'priority' => 'medium',
                'lifecycle_state' => 'published',
                'unverified' => true, // article numbers/titles not yet read at EUR-Lex (see docs/DORA.md)
                'items' => [
                    'RTS-ICT-RMF-SIMPL-Art.1' => 'Subject matter — simplified framework coverage for small and non-interconnected entities',
                    'RTS-ICT-RMF-SIMPL-Art.2' => 'Governance and organisation — proportionate management body responsibilities',
                    'RTS-ICT-RMF-SIMPL-Art.3' => 'Internal controls framework — basic three-lines-of-defence approach',
                    'RTS-ICT-RMF-SIMPL-Art.4' => 'Documentation of ICT risk management framework — minimum content',
                    'RTS-ICT-RMF-SIMPL-Art.5' => 'Identification of functions, information assets and ICT assets — register-grade list',
                    'RTS-ICT-RMF-SIMPL-Art.6' => 'Classification of functions and assets — at least binary critical / non-critical tag',
                    'RTS-ICT-RMF-SIMPL-Art.7' => 'Risk assessment — annual, plus on material change',
                    'RTS-ICT-RMF-SIMPL-Art.8' => 'Physical and environmental security — proportionate measures',
                    'RTS-ICT-RMF-SIMPL-Art.9' => 'Access control — basic IAM controls + privileged access separation',
                    'RTS-ICT-RMF-SIMPL-Art.10' => 'ICT operations security — patching cadence and basic baseline',
                    'RTS-ICT-RMF-SIMPL-Art.11' => 'Network security — perimeter and segregation appropriate to size',
                    'RTS-ICT-RMF-SIMPL-Art.12' => 'ICT-related incident management — detection, classification, escalation (proportionate)',
                    'RTS-ICT-RMF-SIMPL-Art.13' => 'Backup and recovery — at least one off-site and tested copy',
                    'RTS-ICT-RMF-SIMPL-Art.14' => 'Documentation, awareness training and review — annual review of simplified framework',
                ],
            ],

            // ================================================================
            // B. CDR 2024/1772 — RTS on Classification of Major ICT Incidents (Art.18(3) DORA)
            //    Adopted as Commission Delegated Regulation (EU) 2024/1772
            // ================================================================
            'CDR 2024/1772 — RTS on classification of major ICT-related incidents (Art.18(4) DORA)' => [
                'primary_source_url' => 'https://eur-lex.europa.eu/legal-content/DE/TXT/HTML/?uri=CELEX:32024R1772',
                'category' => 'RTS — Major Incident Classification (CDR 2024/1772)',
                'priority' => 'critical',
                'lifecycle_state' => 'published',
                'items' => [
                    'RTS-INC-CLASS-Art.1' => 'Art. 1 Clients, financial counterparts and transactions — how affected numbers are counted; estimates from comparable periods allowed',
                    'RTS-INC-CLASS-Art.2' => 'Art. 2 Reputational impact — media coverage, repeated complaints, failure to meet regulatory duties, loss of clients or counterparts',
                    'RTS-INC-CLASS-Art.3' => 'Art. 3 Duration and service downtime — measured from occurrence to resolution, and from unavailability to restoration',
                    'RTS-INC-CLASS-Art.4' => 'Art. 4 Geographical spread — impact in other Member States (clients, group entities, market infrastructures, third parties)',
                    'RTS-INC-CLASS-Art.5' => 'Art. 5 Data losses — availability, authenticity, integrity and confidentiality of data',
                    'RTS-INC-CLASS-Art.6' => 'Art. 6 Criticality of the services affected — critical or important functions, authorised financial services, successful malicious access',
                    'RTS-INC-CLASS-Art.7' => 'Art. 7 Economic impact — direct and indirect costs and losses; ordinary operating costs, improvements and insurance premiums excluded',
                    'RTS-INC-CLASS-Art.8' => 'Art. 8 Major incidents — critical services affected plus the Art. 9(5)(b) threshold or two further thresholds; recurring incidents (twice within six months, same apparent cause); monthly assessment; microenterprises and Art. 16(1) entities excluded',
                    'RTS-INC-CLASS-Art.9' => 'Art. 9 Materiality thresholds — clients >10 % or >100,000, counterparts >30 %, transactions >10 %, duration >24 h, downtime >2 h for critical or important functions, two or more Member States, costs >EUR 100,000',
                    'RTS-INC-CLASS-Art.10' => 'Art. 10 Significant cyber threats — three conditions at once: possible impact on critical functions, high likelihood, and a threshold of Art. 6 or Art. 9 could be reached',
                    'RTS-INC-CLASS-Art.11' => 'Art. 11 Relevance of major incidents for competent authorities in other Member States',
                    'RTS-INC-CLASS-Art.12' => 'Art. 12 Details passed on to other competent authorities — same scope as the report under Art. 19(4) DORA, not anonymised',
                    'RTS-INC-CLASS-Art.13' => 'Art. 13 Entry into force',
                ],
            ],

            // ================================================================
            // C. CDR 2025/301 (content, deadlines) + CIR 2025/302 (templates), Art.20 DORA
            // ================================================================
            'CDR 2025/301 — RTS on content and deadlines of incident reports (Art.20(a) DORA)' => [
                'primary_source_url' => 'https://eur-lex.europa.eu/legal-content/DE/TXT/HTML/?uri=CELEX:32025R0301',
                'category' => 'RTS — Incident Reporting Content (CDR 2025/301)',
                'priority' => 'critical',
                'lifecycle_state' => 'published',
                'items' => [
                    'RTS-INC-REPORT-Art.1' => 'Art. 1 General information in initial, intermediate and final reports — reporting type, entity name and LEI, reporting body, contacts, parent undertaking, currency',
                    'RTS-INC-REPORT-Art.2' => 'Art. 2 Initial notification — reference code, detection and classification date, description, classification criteria, Member States affected, origin, business continuity plan activation',
                    'RTS-INC-REPORT-Art.3' => 'Art. 3 Intermediate report — occurrence and recovery time, incident type, threats and techniques, areas and infrastructure affected, client impact, other authorities informed, temporary measures, indicators of compromise',
                    'RTS-INC-REPORT-Art.4' => 'Art. 4 Final report — root causes, resolution date, measures taken, resolution-authority information, direct and indirect costs and losses, recovered amounts, recurring incidents',
                    'RTS-INC-REPORT-Art.5' => 'Art. 5 Deadlines — initial: as early as possible, within 4 h of classification and 24 h of becoming aware; intermediate: within 72 h of the initial report; final: within 1 month of the intermediate report; weekend rule and reasons for delay',
                    'RTS-INC-REPORT-Art.6' => 'Art. 6 Voluntary notification of significant cyber threats — minimum content',
                    'RTS-INC-REPORT-Art.7' => 'Art. 7 Entry into force',
                ],
            ],

            'CIR 2025/302 — ITS on forms, templates and procedures for incident reporting (Art.20(b) DORA)' => [
                'primary_source_url' => 'https://eur-lex.europa.eu/legal-content/DE/TXT/HTML/?uri=CELEX:32025R0302',
                'category' => 'ITS — Incident Reporting Templates (CIR 2025/302)',
                'priority' => 'critical',
                'lifecycle_state' => 'published',
                'items' => [
                    'ITS-INC-REPORT-Art.1' => 'Art. 1 Template for major incident reports — Annex I for initial, intermediate and final report; estimates allowed; later reports update earlier data; data glossary Annex II',
                    'ITS-INC-REPORT-Art.2' => 'Art. 2 Combined submission of initial, intermediate and final report when operations are restored or root-cause analysis is complete and deadlines are kept',
                    'ITS-INC-REPORT-Art.3' => 'Art. 3 Recurring ICT-related incidents — aggregated reporting when together they reach the major threshold',
                    'ITS-INC-REPORT-Art.4' => 'Art. 4 Secure electronic channels of the competent authority; fallback agreed with the authority',
                    'ITS-INC-REPORT-Art.5' => 'Art. 5 Downgrading — reporting that an incident never met the major criteria',
                    'ITS-INC-REPORT-Art.6' => 'Art. 6 Notification of outsourcing of the reporting duty — before the first report, with contact details and identification code of the third party; end of outsourcing too',
                    'ITS-INC-REPORT-Art.7' => 'Art. 7 Aggregated reporting by an ICT third-party provider for several financial entities — five conditions, authority permission required',
                    'ITS-INC-REPORT-Art.8' => 'Art. 8 Voluntary reporting of significant cyber threats — Annex III template, Annex IV glossary',
                    'ITS-INC-REPORT-Art.9' => 'Art. 9 Entry into force',
                ],
            ],

            // ================================================================
            // D. CIR (EU) 2024/2956 — ITS on Register of Information (Art.28(9) DORA)
            // ================================================================
            'CIR 2024/2956 — ITS on Register of Information (Art.28(9) DORA)' => [
                'primary_source_url' => 'https://eur-lex.europa.eu/eli/reg_impl/2024/2956/oj',
                'category' => 'ITS — Register of Information (CIR 2024/2956)',
                'priority' => 'critical',
                'lifecycle_state' => 'published',
                'unverified' => true, // article numbers/titles not yet read at EUR-Lex (see docs/DORA.md)
                'items' => [
                    // RT.01 — Identification info
                    'ITS-Register-RT.01.01' => 'Register of Information — RT.01.01 Identifying information of the financial entity (LEI, name, country)',
                    'ITS-Register-RT.01.02' => 'Register of Information — RT.01.02 List of branches and subsidiaries within the scope',
                    'ITS-Register-RT.01.03' => 'Register of Information — RT.01.03 Reference dates and reporting period',
                    // RT.02 — Contractual arrangements
                    'ITS-Register-RT.02.01' => 'Register of Information — RT.02.01 Contractual arrangements for ICT services with third-party providers',
                    'ITS-Register-RT.02.02' => 'Register of Information — RT.02.02 Specifics of contractual arrangements (contract date, term, governing law)',
                    'ITS-Register-RT.02.03' => 'Register of Information — RT.02.03 List of intra-group ICT service contracts',
                    // RT.03 — ICT third-party service providers
                    'ITS-Register-RT.03.01' => 'Register of Information — RT.03.01 ICT third-party service providers identification (LEI, country, ultimate parent)',
                    'ITS-Register-RT.03.02' => 'Register of Information — RT.03.02 Specifics of contractual arrangements with ICT third-party service providers',
                    'ITS-Register-RT.03.03' => 'Register of Information — RT.03.03 ICT services classification per provider (taxonomy)',
                    // RT.04 — ICT services
                    'ITS-Register-RT.04.01' => 'Register of Information — RT.04.01 ICT services classification and taxonomy mapping (S01-S26)',
                    'ITS-Register-RT.04.02' => 'Register of Information — RT.04.02 Reliance on ICT services supporting critical or important functions (CIF flag)',
                    // RT.05 — Functions linkage
                    'ITS-Register-RT.05.01' => 'Register of Information — RT.05.01 Information on the functions and ICT services',
                    'ITS-Register-RT.05.02' => 'Register of Information — RT.05.02 Linkage of ICT services to critical or important functions',
                    'ITS-Register-RT.05.03' => 'Register of Information — RT.05.03 Substitutability assessment per ICT third-party provider',
                    // RT.06 — Sub-contractors
                    'ITS-Register-RT.06.01' => 'Register of Information — RT.06.01 Information about ICT sub-contractors supporting CIFs',
                    'ITS-Register-RT.06.02' => 'Register of Information — RT.06.02 Sub-contracting chain — depth and material sub-contractors',
                    // RT.07 — Concentration
                    'ITS-Register-RT.07.01' => 'Register of Information — RT.07.01 Risk concentration assessment of ICT third-party arrangements',
                    // Reporting metadata
                    'ITS-Register-Frequency' => 'Reporting frequency and submission — annual reporting at least, ad-hoc on material change',
                ],
            ],

            // ================================================================
            // E. CDR 2025/532 — RTS on Subcontracting (Art.30(5) DORA)
            //    Adopted as Commission Delegated Regulation (EU) 2025/532 (final)
            //    NOTE: At time of writing (May 2026), text is published in OJ.
            // ================================================================
            'CDR 2025/532 — RTS on subcontracting of ICT services supporting critical or important functions (Art.30(5) DORA)' => [
                'primary_source_url' => 'https://eur-lex.europa.eu/legal-content/DE/TXT/HTML/?uri=CELEX:32025R0532',
                'category' => 'RTS — Subcontracting (CDR 2025/532)',
                'priority' => 'high',
                'lifecycle_state' => 'published',
                'items' => [
                    'RTS-Subcontracting-Art.1' => 'Art. 1 Overall risk profile and complexity — size and factors such as service type, location, chain length, data types, concentration, substitutability',
                    'RTS-Subcontracting-Art.2' => 'Art. 2 Group application — the parent ensures consistent implementation across group entities',
                    'RTS-Subcontracting-Art.3' => 'Art. 3 Due diligence and risk assessment before the contract — third-party provider, supply chain control, location and concentration risk, audit rights; repeated regularly; responsibility stays with the financial entity',
                    'RTS-Subcontracting-Art.4' => 'Art. 4 Conditions for subcontracting — contract content on responsibility, monitoring, location, continuity, audit rights, notice of material changes, termination right',
                    'RTS-Subcontracting-Art.5' => 'Art. 5 Material changes to subcontracting — timely information, notice period, no implementation before approval or expiry, objection when risk tolerance is exceeded',
                    'RTS-Subcontracting-Art.6' => 'Art. 6 Termination — right to terminate in three cases (change despite objection, change before notice expiry, unapproved subcontracting)',
                    'RTS-Subcontracting-Art.7' => 'Art. 7 Entry into force',
                ],
            ],

            // ================================================================
            // F. CDR 2025/1190 — RTS on Threat-Led Penetration Testing (Art.26(11) DORA)
            // ================================================================
            'CDR 2025/1190 — RTS on Threat-Led Penetration Testing (Art.26(11) DORA)' => [
                'primary_source_url' => 'https://eur-lex.europa.eu/eli/reg_del/2025/1190/oj',
                'category' => 'RTS — Threat-Led Penetration Testing (TLPT, CDR 2025/1190, Art.26(11) DORA)',
                'priority' => 'high',
                'lifecycle_state' => 'published',
                'unverified' => true, // article numbers/titles not yet read at EUR-Lex (see docs/DORA.md)
                'items' => [
                    'RTS-TLPT-Art.1' => 'Subject matter and definitions — TLPT, red team, blue team, white team, threat intelligence provider, control team',
                    'RTS-TLPT-Art.2' => 'Identification of in-scope financial entities — quantitative + qualitative criteria from competent authorities',
                    'RTS-TLPT-Art.3' => 'TLPT scope — critical or important functions and supporting ICT systems',
                    'RTS-TLPT-Art.4' => 'TLPT methodology and TIBER-EU alignment — phases, artefacts, role separation',
                    'RTS-TLPT-Art.5' => 'Preparation phase — engagement, governance, scoping, risk-management plan',
                    'RTS-TLPT-Art.6' => 'Threat Intelligence phase — threat-intel provider sourcing, generic + targeted threat intel report (GTI/TTI)',
                    'RTS-TLPT-Art.7' => 'Red Team phase — execution on production systems, leg-up rules, escalation safeguards',
                    'RTS-TLPT-Art.8' => 'Blue Team phase — detection, response, remediation observation by defenders',
                    'RTS-TLPT-Art.9' => 'Closure phase — replay workshops, remediation plan, attestation by competent authority',
                    'RTS-TLPT-Art.10' => 'Pooled TLPT — joint testing across financial entities sharing common ICT TPPs',
                    'RTS-TLPT-Art.11' => 'Requirements for testers — independence, certification, prior experience (incl. internal tester carve-out)',
                    'RTS-TLPT-Art.12' => 'Mutual recognition of TLPT results — passporting between Member States and competent authorities',
                    'RTS-TLPT-Art.13' => 'Final provisions — frequency (default every 3 years), application date',
                ],
            ],

            // ================================================================
            // G. CDR 2025/295 — RTS on Oversight conditions (Art.41(1) DORA)
            // ================================================================
            'CDR 2025/295 — RTS on harmonised conditions for oversight activities (Art.41(1) DORA)' => [
                'primary_source_url' => 'https://eur-lex.europa.eu/legal-content/DE/TXT/HTML/?uri=CELEX:32025R0295',
                'category' => 'RTS — Oversight Conditions for Critical ICT TPPs (CDR 2025/295)',
                'priority' => 'medium',
                'lifecycle_state' => 'published',
                'items' => [
                    'RTS-Oversight-Art.1' => 'Art. 1 Information in the application of an ICT third-party provider for voluntary designation as critical',
                    'RTS-Oversight-Art.2' => 'Art. 2 Content, structure and format of information that critical ICT third-party providers submit, disclose or report to the Lead Overseer',
                    'RTS-Oversight-Art.3' => 'Art. 3 Information after recommendations — remediation plan within the recommendation deadlines; interim and final reports with evidence on request',
                    'RTS-Oversight-Art.4' => 'Art. 4 Structure and format — secure electronic channels, structure set by the authority, language common in international finance',
                    'RTS-Oversight-Art.5' => 'Art. 5 Template for information on subcontracting arrangements (Annex)',
                    'RTS-Oversight-Art.6' => 'Art. 6 Assessment of the risks named in the Lead Overseer recommendations by the competent authorities of financial entities',
                    'RTS-Oversight-Art.7' => 'Art. 7 Entry into force',
                ],
            ],

            // ================================================================
            // H. CDR 2024/1773 — RTS specifying the policy on contractual arrangements
            //    on the use of ICT services supporting critical or important functions (Art.28(10))
            // ================================================================
            'CDR 2024/1773 — RTS on the policy for contractual arrangements on ICT services supporting critical or important functions (Art.28(10) DORA)' => [
                'primary_source_url' => 'https://eur-lex.europa.eu/legal-content/DE/TXT/HTML/?uri=CELEX:32024R1773',
                'category' => 'RTS — Contractual Arrangements Policy (CDR 2024/1773)',
                'priority' => 'high',
                'lifecycle_state' => 'published',
                'items' => [
                    'RTS-TPP-Policy-Art.1' => 'Art. 1 Overall risk profile and complexity — size and factors such as service type, location, data types, group, supervision, concentration, substitutability',
                    'RTS-TPP-Policy-Art.2' => 'Art. 2 Group application — the parent ensures consistent implementation',
                    'RTS-TPP-Policy-Art.3' => 'Art. 3 Governance — annual review of the policy, method to identify critical or important functions, internal responsibilities, management body member, independent review in the audit plan',
                    'RTS-TPP-Policy-Art.4' => 'Art. 4 Main life-cycle phases — responsibilities and processes from management body decision to planning, implementation, monitoring, documentation and exit',
                    'RTS-TPP-Policy-Art.5' => 'Art. 5 Ex-ante risk assessment — business need, operational, legal, ICT, reputation, data protection, data location and concentration risks',
                    'RTS-TPP-Policy-Art.6' => 'Art. 6 Due diligence — selection and assessment of future providers: reputation, resources, security standards, subcontractors, third-country links, audit options; usually more than one source of evidence',
                    'RTS-TPP-Policy-Art.7' => 'Art. 7 Conflicts of interest — identify, avoid, manage and monitor; objective decisions for intra-group providers',
                    'RTS-TPP-Policy-Art.8' => 'Art. 8 Contractual clauses — written contract with the Art. 30(2) and (3) DORA elements, access, inspection and audit rights; certificates alone not enough long term; material changes in writing',
                    'RTS-TPP-Policy-Art.9' => 'Art. 9 Monitoring of the contractual arrangements — performance indicators, evaluation of reports and audits, update of the risk assessment, measures on shortcomings',
                    'RTS-TPP-Policy-Art.10' => 'Art. 10 Exit and termination — documented, tested exit plan per arrangement covering lasting disruption, poor performance and unexpected termination',
                    'RTS-TPP-Policy-Art.11' => 'Art. 11 Entry into force',
                ],
            ],

            // ================================================================
            // H2. CDR (EU) 2024/1502 — RTS on criteria for designating critical
            //     ICT third-party service providers (Art.31(6) DORA)
            // ================================================================
            'CDR 2024/1502 — RTS on criteria for designating critical ICT TPPs (Art.31(6) DORA)' => [
                'primary_source_url' => 'https://eur-lex.europa.eu/eli/reg_del/2024/1502/oj',
                'category' => 'RTS — CTPP Designation Criteria (CDR 2024/1502)',
                'priority' => 'high',
                'lifecycle_state' => 'published',
                'unverified' => true, // article numbers/titles not yet read at EUR-Lex (see docs/DORA.md)
                'items' => [
                    'RTS-CTPP-Crit-Art.1' => 'Subject matter — criteria for designating critical ICT third-party service providers',
                    'RTS-CTPP-Crit-Art.2' => 'Systemic impact — number and significance of financial entities relying on the provider',
                    'RTS-CTPP-Crit-Art.3' => 'Systemic character / importance of the financial entities served',
                    'RTS-CTPP-Crit-Art.4' => 'Reliance on the provider for critical or important functions',
                    'RTS-CTPP-Crit-Art.5' => 'Substitutability — degree of dependence and migration difficulty',
                    'RTS-CTPP-Crit-Art.6' => 'Quantitative relevance thresholds and assessment methodology',
                    'RTS-CTPP-Crit-Art.7' => 'Final provisions — application date',
                ],
            ],

            // ================================================================
            // H3. CDR (EU) 2024/1505 — oversight fees charged to critical ICT
            //     third-party service providers (Art.43(2) DORA)
            // ================================================================
            'CDR 2024/1505 — oversight fees charged to critical ICT third-party providers (Art.43(2) DORA)' => [
                'primary_source_url' => 'https://eur-lex.europa.eu/legal-content/DE/TXT/HTML/?uri=CELEX:32024R1505',
                'category' => 'CDR — Oversight Fees for CTPPs (CDR 2024/1505)',
                'priority' => 'medium',
                'lifecycle_state' => 'published',
                'items' => [
                    'CDR-Oversight-Fees-Art.1' => 'Art. 1 Estimate of the expenditure of the Lead Overseers — annual estimate in five cost categories',
                    'CDR-Oversight-Fees-Art.2' => 'Art. 2 Turnover used to calculate the fees — audited figures by 31 December, fallback bases, ECB average rate',
                    'CDR-Oversight-Fees-Art.3' => 'Art. 3 Calculation of the oversight fee — total estimate adjusted by a turnover coefficient; minimum EUR 50,000',
                    'CDR-Oversight-Fees-Art.4' => 'Art. 4 Fees in the year of designation and for voluntary applications — pro-rata fixed fee; opt-in fee EUR 50,000, not refunded',
                    'CDR-Oversight-Fees-Art.5' => 'Art. 5 Payment — annual, in euro, lump sum, payment deadline at least 30 days; default interest under the Financial Regulation',
                    'CDR-Oversight-Fees-Art.6' => 'Art. 6 Communication between Lead Overseer and provider — electronic',
                    'CDR-Oversight-Fees-Art.7' => 'Art. 7 Entry into force and application',
                ],
            ],

            // ================================================================
            // I. Joint Guidelines (informational / non-binding but supervisorily expected)
            // ================================================================
            'ESAs Joint Guidelines under DORA — supervisorily expected practices' => [
                'primary_source_url' => 'https://www.eba.europa.eu/regulation-and-policy/operational-resilience',
                'category' => 'Joint Guidelines — DORA Supervisory Expectations',
                'priority' => 'medium',
                'lifecycle_state' => 'draft',
                'items' => [
                    'GL-JC-01' => [
                        'title' => 'Joint Guidelines on the estimation of aggregated annual costs and losses caused by major incidents',
                        'rationale' => 'Supports Art.11(10) DORA reporting; methodology guidance for direct + indirect cost classification.',
                        'unsure' => true,
                    ],
                    'GL-JC-02' => [
                        'title' => 'Joint Guidelines on the oversight cooperation and exchange of information between ESAs and competent authorities',
                        'unsure' => true,
                    ],
                ],
            ],
        ];
    }
}
