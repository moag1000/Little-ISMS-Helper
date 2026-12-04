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
 * (EUR-Lex / Publications Office, read 2026-12; the binding act table is docs/DORA.md). CDR (EU) 2025/420
 *     (joint examination team) is read but has no rows: it addresses the authorities only.:
 *   - 'RTS-ICT-RMF-Art.X'           — CDR (EU) 2024/1774
 *   - 'RTS-ICT-RMF-SIMPL-Art.X'     — CDR (EU) 2024/1774, Title III simplified framework (Art. 28–41)
 *   - 'RTS-INC-CLASS-Art.X'         — CDR (EU) 2024/1772 classification of incidents
 *   - 'RTS-INC-REPORT-Art.X'        — CDR (EU) 2025/301 content and deadlines of incident reports
 *   - 'ITS-INC-REPORT-Art.X'        — CIR (EU) 2025/302 reporting forms and templates
 *   - 'ITS-Register-RT.XX.YY'       — CIR (EU) 2024/2956 register templates (B_XX.YY as the act names them) and Art. 2/3/6 (`ITS-Register-Art.X`)
 *   - 'RTS-Subcontracting-Art.X'    — CDR (EU) 2025/532 subcontracting
 *   - 'RTS-TLPT-Art.X'              — CDR (EU) 2025/1190 threat-led penetration testing
 *   - 'RTS-TPP-Policy-Art.X'        — CDR (EU) 2024/1773 contractual arrangements policy
 *   - 'RTS-Oversight-Art.X'         — CDR (EU) 2025/295 harmonised oversight conditions
 *   - 'RTS-CTPP-Crit-Art.X'         — CDR (EU) 2024/1502 CTPP designation criteria
 *   - 'CDR-Oversight-Fees-Art.X'    — CDR (EU) 2024/1505 oversight fees
 *   - 'GL-JC-NN'                    — Joint Guidelines (where applicable)
 *
 * Earlier releases numbered the articles of 1772, 2025/301, 2025/532, 2025/295, 1773 and 1505
 * from drafts and invented some; {@see DoraLevel2Rekey} maps every old id (MAP: first wave, MAP_WAVE2: 2024/1774, 2025/1190, 2024/1502, 2024/2956; blocks carry `wave`) to its real article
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
     * @return array<string, array{primary_source_url: string, category: string, priority?: string, lifecycle_state?: string, unverified?: bool, wave?: int, items: array<string, string|array{title: string, priority?: string, rationale?: string, unsure?: bool}>}>
     */
    public static function blocks(): array
    {
        return [
            // ================================================================
            // A. CDR 2024/1774 — RTS on ICT Risk Management Framework (Art.15 DORA)
            // ================================================================
            'CDR 2024/1774 — RTS on ICT risk management tools, methods, processes and policies (Art.15 DORA)' => [
                'primary_source_url' => 'https://eur-lex.europa.eu/eli/reg_del/2024/1774/oj',
                'category' => 'RTS — ICT Risk Management Framework (CDR 2024/1774)',
                'priority' => 'high',
                'lifecycle_state' => 'published',
                'wave' => 2,
                'items' => [
                    'RTS-ICT-RMF-Art.1' => 'Art. 1 Overall risk profile and complexity — size, risk profile and complexity decide how far the security policies go',
                    'RTS-ICT-RMF-Art.2' => 'Art. 2 General elements of ICT security policies, procedures, protocols and tools — embedded in the framework, approved by the management body with date, metrics, exceptions, responsibilities, three lines, review',
                    'RTS-ICT-RMF-Art.3' => 'Art. 3 ICT risk management — approved risk tolerance, assessment method, treatment, residual-risk register with review at least yearly, threat monitoring',
                    'RTS-ICT-RMF-Art.4' => 'Art. 4 ICT asset management policy — lifecycle and per-asset records (owner, classification, supported functions, RTO/RPO, internet exposure, dependencies, end of support)',
                    'RTS-ICT-RMF-Art.5' => 'Art. 5 ICT asset management procedure — criteria for the criticality of information and ICT assets by impact on confidentiality, integrity and availability',
                    'RTS-ICT-RMF-Art.6' => 'Art. 6 Encryption and cryptographic controls — policy from data classification and risk assessment for data at rest, in transit and in use; documented reasons where encryption is not possible',
                    'RTS-ICT-RMF-Art.7' => 'Art. 7 Cryptographic key management — keys over the whole lifecycle, loss and compromise procedures, certificate register for critical or important functions, timely renewal',
                    'RTS-ICT-RMF-Art.8' => 'Art. 8 Policies and procedures for ICT operations — operation, monitoring, recovery, backup and restore, audit logs, separation of production and non-production, restricted and approved tests in production',
                    'RTS-ICT-RMF-Art.9' => 'Art. 9 Capacity and performance management — capacity needs, resource optimisation, availability, bottleneck avoidance',
                    'RTS-ICT-RMF-Art.10' => 'Art. 10 Vulnerability and patch management — automated scans at least weekly for critical or important functions, third-party review, responsible disclosure, patch procedure with deadlines and escalation',
                    'RTS-ICT-RMF-Art.11' => 'Art. 11 Data and system security — access restrictions, security baseline, authorised software only, malware protection, mobile devices, secure deletion, data-loss prevention, remote work',
                    'RTS-ICT-RMF-Art.12' => 'Art. 12 Logging — access, capacity, change, operations and network logs, tamper protection, detection of logging failures, time synchronisation; retention period set by the entity',
                    'RTS-ICT-RMF-Art.13' => 'Art. 13 Network security management — segmentation, documented connections and data flows, separate admin network, access control, encryption, firewall rules reviewed at least every six months for critical systems, yearly architecture review',
                    'RTS-ICT-RMF-Art.14' => 'Art. 14 Securing information in transit — availability, authenticity, integrity and confidentiality in transmission, data-leakage prevention, secure transfer to external parties',
                    'RTS-ICT-RMF-Art.15' => 'Art. 15 ICT project management — project policy with governance, risk assessment, milestones and pre-production tests; reporting to the management body for projects touching critical or important functions',
                    'RTS-ICT-RMF-Art.16' => 'Art. 16 ICT systems acquisition, development and maintenance — tests before use, static and dynamic code review, third-party and open-source checks, anonymised data in non-production',
                    'RTS-ICT-RMF-Art.17' => 'Art. 17 ICT change management — change procedure with security review, separation of approval and implementation, fallback, retrospective approval of emergency changes',
                    'RTS-ICT-RMF-Art.18' => 'Art. 18 Physical and environmental security — protection against attacks, accidents and environmental hazards, asset security on and off premises, clear desk and clear screen',
                    'RTS-ICT-RMF-Art.19' => 'Art. 19 Human resources policy — ICT security responsibilities of staff and third parties, reporting channels, return of ICT assets on leaving',
                    'RTS-ICT-RMF-Art.20' => 'Art. 20 Identity management — unique identification and authentication, one account per person, account lifecycle from creation to blocking',
                    'RTS-ICT-RMF-Art.21' => 'Art. 21 Access control — need-to-know and least privilege, segregation of duties, user accountability, rights withdrawn without undue delay and reviewed yearly (every six months for critical or important functions), strong authentication, physical access',
                    'RTS-ICT-RMF-Art.22' => 'Art. 22 ICT-related incident management policy — handling procedure, contact list, detection, secure evidence, analysis of recurring incidents',
                    'RTS-ICT-RMF-Art.23' => 'Art. 23 Anomalous activities detection and criteria for ICT-related incidents detection and response — roles, event collection and correlation, alerts for critical assets, logged detection data, response criteria',
                    'RTS-ICT-RMF-Art.24' => 'Art. 24 Components of the ICT business continuity policy — mandatory elements; central counterparties and central securities depositories: recovery time for critical functions not longer than two hours, secondary site with own risk profile',
                    'RTS-ICT-RMF-Art.25' => 'Art. 25 Testing of the ICT business continuity plans — severe but plausible scenarios, third-party providers involved, results documented, weaknesses reported to the management body',
                    'RTS-ICT-RMF-Art.26' => 'Art. 26 ICT response and recovery plans — activation conditions, mandatory scenarios (cyberattack, site loss, insider, power failure), alternative options, measures against third-party failure',
                    'RTS-ICT-RMF-Art.27' => 'Art. 27 Format and content of the report on the review of the ICT risk management framework — searchable electronic format, approval date, review period, responsible function, actions with deadlines and resources',
                ],
            ],

            // ================================================================
            // A2. CDR 2024/1774 — RTS on Simplified ICT Risk Management Framework
            // ================================================================
            'CDR 2024/1774 — simplified ICT risk management framework (Art.16 DORA)' => [
                'primary_source_url' => 'https://eur-lex.europa.eu/eli/reg_del/2024/1774/oj',
                'category' => 'RTS — Simplified ICT Risk Management Framework (CDR 2024/1774, Title III)',
                'priority' => 'medium',
                'lifecycle_state' => 'published',
                'wave' => 2,
                'items' => [
                    'RTS-ICT-RMF-SIMPL-Art.28' => 'Art. 28 Governance and organisation — management body bears overall responsibility, budget reviewed at least yearly, internal audit of the framework, critical findings fixed promptly',
                    'RTS-ICT-RMF-SIMPL-Art.29' => 'Art. 29 Information security policy and measures — policy plus the measures of Art. 30 to 38',
                    'RTS-ICT-RMF-SIMPL-Art.30' => 'Art. 30 Classification of information assets and ICT assets — identification and classification of critical functions and assets, third-party dependencies',
                    'RTS-ICT-RMF-SIMPL-Art.31' => 'Art. 31 ICT risk management (simplified) — risk tolerance, assessment, mitigation, threat monitoring, alert thresholds',
                    'RTS-ICT-RMF-SIMPL-Art.32' => 'Art. 32 Physical and environmental security (simplified) — physical measures and protection against environmental hazards',
                    'RTS-ICT-RMF-SIMPL-Art.33' => 'Art. 33 Access control (simplified) — need-to-know, user accountability, account management, authentication, regular review; strong authentication for remote, privileged and publicly reachable access',
                    'RTS-ICT-RMF-SIMPL-Art.34' => 'Art. 34 ICT operations security (simplified) — asset lifecycle, vulnerability scans, logging, threat monitoring, patches',
                    'RTS-ICT-RMF-SIMPL-Art.35' => 'Art. 35 Data, system and network security (simplified) — data at use, in transit and at rest, network security, secure deletion and disposal, remote work',
                    'RTS-ICT-RMF-SIMPL-Art.36' => 'Art. 36 ICT security testing (simplified) — test plan for security measures, results assessed and measures adapted without undue delay',
                    'RTS-ICT-RMF-SIMPL-Art.37' => 'Art. 37 ICT systems acquisition, development and maintenance (simplified) — requirements before acquisition, tests before first use, protection against manipulation',
                    'RTS-ICT-RMF-SIMPL-Art.38' => 'Art. 38 ICT project and change management (simplified) — procedure for ICT projects, controlled change management with logging, tests and approval',
                    'RTS-ICT-RMF-SIMPL-Art.39' => 'Art. 39 Components of the ICT business continuity plan (simplified) — plans approved by the management body, recovery objectives, backup procedures with minimum frequency, communication and escalation',
                    'RTS-ICT-RMF-SIMPL-Art.40' => 'Art. 40 Testing of business continuity plans (simplified) — backup and recovery tested at least yearly and after material changes, results documented, weaknesses reported to the management body',
                    'RTS-ICT-RMF-SIMPL-Art.41' => 'Art. 41 Format and content of the report on the review of the simplified ICT risk management framework — searchable electronic format, introduction, summary of risks and controls',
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
                'wave' => 2,
                'items' => [
                    'ITS-Register-B_01.01' => 'Template B_01.01 Entity maintaining the register of information',
                    'ITS-Register-B_01.02' => 'Template B_01.02 List of entities within the scope of consolidation',
                    'ITS-Register-B_01.03' => 'Template B_01.03 List of branches',
                    'ITS-Register-B_02.01' => 'Template B_02.01 Contractual arrangements – general information',
                    'ITS-Register-B_02.02' => 'Template B_02.02 Contractual arrangements – specific information',
                    'ITS-Register-B_02.03' => 'Template B_02.03 List of intra-group contractual arrangements',
                    'ITS-Register-B_03.01' => 'Template B_03.01 Entities signing the contractual arrangements for receiving ICT service(s) or on behalf of the entities making use of the ICT service(s)',
                    'ITS-Register-B_03.02' => 'Template B_03.02 ICT third-party service providers signing the contractual arrangements for providing ICT service(s)',
                    'ITS-Register-B_03.03' => 'Template B_03.03 Entities signing the contractual arrangements for providing ICT service(s) to other entities within the scope of consolidation',
                    'ITS-Register-B_04.01' => 'Template B_04.01 Entities making use of the ICT services',
                    'ITS-Register-B_05.01' => 'Template B_05.01 ICT third-party service providers',
                    'ITS-Register-B_05.02' => 'Template B_05.02 ICT service supply chain',
                    'ITS-Register-B_06.01' => 'Template B_06.01 Functions identification',
                    'ITS-Register-B_07.01' => 'Template B_07.01 Assessments of the ICT services',
                    'ITS-Register-B_99.01' => 'Template B_99.01 Definitions from entities making use of the ICT Services',
                    'ITS-Register-Art.2' => 'Art. 2 Ranking of ICT third-party providers in the supply chain — the direct provider has rank 1, subcontractors higher ranks',
                    'ITS-Register-Art.3' => 'Art. 3 General requirements for the templates of the register of information — Annexes I to IV, all ICT services and relevant subcontractors, data quality, LEI or EUID',
                    'ITS-Register-Art.6' => 'Art. 6 Scope at sub-consolidated and consolidated level — all financial entities and intra-group ICT providers of the (sub-)group',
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
                'wave' => 2,
                'items' => [
                    'RTS-TLPT-Art.1' => 'Art. 1 Definitions — control team, blue team, red team, TLPT authority, threat intelligence provider, leg-up, flags, pooled and joint TLPT',
                    'RTS-TLPT-Art.2' => 'Art. 2 Identification of financial entities required to perform TLPT — authorities weigh size, interconnectedness, criticality, substitutability, complexity and ICT risk profile; fixed groups (G-SII/O-SII, large payment and e-money institutions, CSDs, CCPs, trading venues, large insurers) over thresholds in two preceding years',
                    'RTS-TLPT-Art.3' => 'Art. 3 TCT and TLPT test managers — the authority names a TLPT cyber team and one test manager (plus deputy) per test and takes part in all phases',
                    'RTS-TLPT-Art.4' => 'Art. 4 Organisational arrangements for financial entities — control team lead, need-to-know, test managers consulted before blue team members are involved, secrecy and code names',
                    'RTS-TLPT-Art.5' => 'Art. 5 Risk management for TLPT — risk assessment in the preparation phase for tests on live production systems, including effects on the financial sector and financial stability',
                    'RTS-TLPT-Art.6' => 'Art. 6 Risk management for pooled or joint TLPTs — each entity assesses its own risks, the designated authority assesses the shared ones',
                    'RTS-TLPT-Art.7' => 'Art. 7 Selection of TLPT providers — minimum experience (threat intelligence: three references, five years manager; red team: five references, five years manager, two testers of two years each), separation duties, restoration after the test',
                    'RTS-TLPT-Art.8' => 'Art. 8 Specificities for pooled or joint TLPTs — Art. 9 to 15 apply per entity unless the leading authority decides otherwise',
                    'RTS-TLPT-Art.9' => 'Art. 9 Preparation phase — initiation information within 3 months of notification, scope specification within 6 months approved by the management body, providers vetted before the contract',
                    'RTS-TLPT-Art.10' => 'Art. 10 Testing phase: threat intelligence — targeted threat intelligence report, at least three scenarios chosen by the control team lead (at most one not threat-led), approved by the authority',
                    'RTS-TLPT-Art.11' => 'Art. 11 Testing phase: red team test — red team test plan after approval, active phase of at least 12 weeks, weekly reports, suspension or purple teaming in exceptional cases',
                    'RTS-TLPT-Art.12' => 'Art. 12 Closure phase — red team report within 4 weeks of the active phase, blue team report and replay (purple teaming) within 10 weeks, summary report within 8 weeks',
                    'RTS-TLPT-Art.13' => 'Art. 13 Remediation plan — within 8 weeks, per finding the weakness, prioritised measures, root cause, responsible parties and risks',
                    'RTS-TLPT-Art.14' => 'Art. 14 Attestation — content per Annex VIII, issued by the leading authority where several are involved',
                    'RTS-TLPT-Art.15' => 'Art. 15 Use of internal testers — policy, test lead plus at least two members, at least 12 months of employment, use disclosed in the documents',
                    'RTS-TLPT-Art.16' => 'Art. 16 Cooperation and mutual recognition — host authorities have 20 working days to observe or provide a test manager; leading authority coordinates joint and pooled tests',
                    'RTS-TLPT-Art.17' => 'Art. 17 Entry into force — twentieth day after publication',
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
                'wave' => 2,
                'items' => [
                    'RTS-CTPP-Crit-Art.1' => 'Art. 1 Assessment approach — two steps: sub-criteria of step 1 must all be met, then step 2 criteria; designation by the ESAs on the Oversight Forum recommendation',
                    'RTS-CTPP-Crit-Art.2' => 'Art. 2 Systemic impact on stability, continuity or quality of financial services — share of financial entities and of total assets relying on the provider (step 1: at least 10 % in one category), intensity of impact and shared subcontractors (step 2)',
                    'RTS-CTPP-Crit-Art.3' => 'Art. 3 Systemic character and importance of the ICT services — used by a G-SII, three O-SIIs or an O-SII with score above 3,000 or by systemic entities (step 1); interdependencies (step 2)',
                    'RTS-CTPP-Crit-Art.4' => 'Art. 4 Criticality or importance of the functions — service supports functions critical for the financial entities (step 2)',
                    'RTS-CTPP-Crit-Art.5' => 'Art. 5 Degree of substitutability — share without alternative provider or with very difficult migration, at least 10 % in a category (step 1)',
                    'RTS-CTPP-Crit-Art.6' => 'Art. 6 Information sources to enable criticality assessment — registers of information under Art. 28(3) DORA and other data, latest data of the assessment year',
                    'RTS-CTPP-Crit-Art.7' => 'Art. 7 Entry into force and application — sub-criterion 1.4 applies from 16 January 2025',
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
