# EU DORA - Complete Reference Document

**Regulation (EU) 2022/2554** - Digital Operational Resilience Act

## Official Information

- **Full Title**: Regulation (EU) 2022/2554 of the European Parliament and of the Council of 14 December 2022 on digital operational resilience for the financial sector
- **Adopted**: December 14, 2022
- **Published**: Official Journal L 333, December 27, 2022
- **Entry into Force**: January 16, 2023
- **Application Date**: ✅ **January 17, 2025** (fully applicable)
- **Official Text**: https://eur-lex.europa.eu/eli/reg/2022/2554/oj
- **Current Status (2026-12)**: Applicable since 17 Jan 2025 (Art. 64). 19 CTPPs designated (see *Enforcement Status*). The ESAs planned full oversight operation for 2026 (risk assessment and planning, examinations by Joint Examination Teams, recommendations; `docs/compliance/rechtstexte/DORA_ESAs_Workshop_Ueberwachung_CTPP_2025-05-14_EN.pdf`, slide "First year of the CTPPs oversight – envisaged roadmap"). That is a plan of May 2025; that oversight actually started is **nicht am Primärtext belegt**. Operational responsibility stays with the financial entity (DORA Art. 28(1)(a)).

## Scope of Application

### In-Scope Entities (Article 2)

**Financial Entities:**
1. Credit institutions (Article 3(1)(1) CRR)
2. Payment institutions (Directive (EU) 2015/2366)
3. Account information service providers
4. Electronic money institutions (Directive 2009/110/EC)
5. Investment firms (Directive 2014/65/EU)
6. Crypto-asset service providers (Regulation (EU) 2023/1114)
7. Central securities depositories (Regulation (EU) No 909/2014)
8. Central counterparties (Regulation (EU) No 648/2012)
9. Trading venues (Directive 2014/65/EU)
10. Trade repositories (Regulation (EU) No 648/2012)
11. Managers of alternative investment funds (Directive 2011/61/EU)
12. Management companies (Directive 2009/65/EC)
13. Data reporting service providers (Directive 2014/65/EU)
14. Insurance and reinsurance undertakings (Directive 2009/138/EC)
15. Insurance intermediaries (Directive (EU) 2016/97)
16. Institutions for occupational retirement provision (Directive (EU) 2016/2341)
17. Credit rating agencies (Regulation (EC) No 1060/2009)
18. Administrators of critical benchmarks (Regulation (EU) 2016/1011)
19. Crowdfunding service providers (Regulation (EU) 2020/1503)
20. Securitisation repositories (Regulation (EU) 2017/2402)

**ICT Third-Party Service Providers:**
- Providers of ICT services to financial entities
- Subject to oversight if designated as "critical" (Article 31)

### Microenterprises Exception (Article 4)
- Microenterprises (as defined in Commission Recommendation 2003/361/EC) are subject to simplified regime
- <10 employees AND annual turnover or balance sheet ≤€2M

## Structure of DORA

### Chapter I: General Provisions (Articles 1-4)
- Article 1: Subject matter
- Article 2: Scope
- Article 3: Definitions (53 definitions)
- Article 4: Proportionality principle

### Chapter II: ICT Risk Management (Articles 5-16)

**Section I: General Rules (Articles 5-10)**

**Article 5: Governance and Organisation**
- Management body responsibility
- ICT risk management framework approval
- Business continuity policy
- ICT budget allocation

**Article 6: ICT Systems, Protocols and Tools**
- ICT systems with appropriate capacity
- Up-to-date ICT systems
- Minimise ICT risk
- Ensure continuity of critical functions
- **Mapping**: ISO 27001 A.8.1, A.8.9, A.8.16, A.8.19

**Article 7: Identification**
- Identify all ICT-supported business functions
- ICT assets and configurations
- Dependencies between functions and assets
- **Mapping**: ISO 27001 A.5.9, A.5.10

**Article 8: Protection and Prevention**
- Policies for data and ICT infrastructure
- Mechanisms to protect systems
- Regular testing of security measures
- Evaluation of effectiveness
- **Mapping**: ISO 27001 A.8.5, A.8.24, A.8.23

**Article 9: Detection**
- Mechanisms to detect anomalous activities
- Predefined thresholds for incidents
- Monitoring of critical systems
- **Mapping**: ISO 27001 A.8.16

**Article 10: Response and Recovery**
- Dedicated plans for responses
- Restoration procedures
- Communication plans
- **Mapping**: ISO 27001 A.5.24-A.5.28, A.5.29-A.5.30

**Section II: Simplified ICT Risk Management Framework (Article 16)**
- For microenterprises and small financial entities
- Simplified requirements while maintaining core objectives

### Chapter III: ICT-Related Incident Management, Classification and Reporting (Articles 17-23)

**Article 17: ICT-Related Incident Management Process**
- Detection, management, and notification procedures
- Recording of incidents in registers
- Establishment of response procedures

**Article 18: Classification of ICT-Related Incidents**
- Major incidents vs. significant cyber threats
- Criteria: impact, duration, geographical spread, data losses, criticality

**Article 19: Voluntary Reporting**
- Option to report significant cyber threats
- Anonymised reporting possible

**Article 20: Harmonised Reporting of Major ICT-Related Incidents**
- Fristen stehen in CDR (EU) 2025/301 Art. 5 (am Text gelesen 2026-12-04): **Erstmeldung** innerhalb von 4 Stunden nach Einstufung als schwerwiegend, spätestens 24 Stunden nach Kenntnis; **Zwischenmeldung** spätestens 72 Stunden nach der Erstmeldung; **Abschlussmeldung** spätestens einen Monat nach der Zwischenmeldung. Art. 5 Abs. 2: bei verspäteter Einstufung (nach 24 h) Erstmeldung binnen 4 Stunden nach Einstufung.

**Article 21: Centralised Reporting**
- Incidents reported to competent authorities
- Information shared with ESAs, ECB, ESRB

**Article 22: Voluntary Notification of Significant Cyber Threats**
- Financial entities may notify about threats not yet materialised

**Article 23: Details of Reports**
- Content and deadlines: CDR (EU) 2025/301 (RTS) — forms and templates: CIR (EU) 2025/302 (ITS).
  (2024/1502 is the RTS on designating critical ICT third-party providers, not a reporting standard.)
- Use of standardised templates

### Chapter IV: Digital Operational Resilience Testing (Articles 24-27)

**Article 24: General Requirements for Testing**
- Regular testing of ICT systems
- Different testing methodologies
- Vulnerability assessments
- Scenario-based testing

**Article 25: Requirements for Advanced Testing**
- Specific financial entities must conduct advanced testing
- Tests cover critical functions
- Assess preparedness for cyberattacks

**Article 26: Threat-Led Penetration Testing (TLPT)**
- **Frequency**: Every 3 years minimum
- **Scope**: Live production systems
- **Testers**: Qualified and certified
- **Methodology**: Intelligence-led, mimicking real attack tactics
- **Cooperation**: Involvement of internal ICT staff
- **Detailed in**: Commission Delegated Regulation (EU) 2025/1190 (Art. 26(11), `docs/compliance/rechtstexte/DORA_DelVO_2025-1190_RTS_TLPT_DE.pdf`); 2024/1774 regulates ICT risk management, not TLPT

**Article 27: Requirements for Testers**
- Expertise, integrity, independence
- Certification schemes

### Chapter V: Managing of ICT Third-Party Risk (Articles 28-44)

**Section I: Key Principles and General Provisions (Articles 28-30)**

**Article 28: General Principles**
- ICT third-party risk as part of ICT risk
- Contractual arrangements proportionate to risk
- Risk assessment before entering agreements

**Article 29: Preliminary Assessment**
- Due diligence before entering ICT contracts
- Assessment of provider capabilities
- Concentration risk analysis

**Article 30: Key Contractual Provisions**
Must include:
- Full description of services
- Locations of data processing
- Service level requirements
- Audit rights for authorities
- Termination and exit strategies
- **Detailed in**: Commission Delegated Regulation (EU) **2025/532** (RTS on subcontracting ICT services
  supporting critical or important functions, Art. 30(5) DORA) — adopted 24 Mar 2025, published in the
  Official Journal 2 Jul 2025, in force 22 Jul 2025. It replaces the earlier draft that the Commission
  sent back to the ESAs; there is no act 2024/1932.

**Section II: Oversight Framework (Articles 31-44)**

**Article 31: Designation of Critical ICT Third-Party Providers**
- ESAs designate CTPPs through the Joint Committee on recommendation of the Oversight Forum and appoint a Lead Overseer per CTPP (Art. 31(1)(a), (b))
- Criteria (Art. 31(2)): systemic impact, systemic character of the financial entities relying on the provider, reliance for critical or important functions, degree of substitutability; detailed in CDR 2024/1502 (`docs/compliance/rechtstexte/DORA_DelVO_2024-1502_Kriterien_kritische_IKT-DL_DE.pdf`)
- **Status**: 19 CTPPs designated, list under Art. 31(9) dated 18 Nov 2025 (see *Enforcement Status*)

**Article 32: Structure of Oversight Framework**
- Oversight Forum under the Joint Committee prepares decisions and recommendations
- Joint Examination Teams (Art. 40(1)): composition and tasks in CDR 2025/420 (`docs/compliance/rechtstexte/DORA_DelVO_2025-420_RTS_Gemeinsames_Untersuchungsteam_DE.pdf`)

**Article 33-44: Oversight Mechanisms**
- Tasks of the Lead Overseer (Art. 33), powers (Art. 35, incl. recommendations under Art. 35(1)(d))
- Requests for information (Art. 37), general investigations (Art. 38), inspections incl. on-site (Art. 39), ongoing oversight (Art. 40)
- Follow-up by competent authorities (Art. 42; as a last resort they may require financial entities to suspend the use of a CTPP's service temporarily until the risks are removed and to terminate the contract in whole or in part, 42(6)), oversight fees (Art. 43, CDR 2024/1505 `docs/compliance/rechtstexte/DORA_DelVO_2024-1505_Aufsichtsgebuehren_DE.pdf`)
- Periodic penalty payment on a CTPP (Art. 35(6)–(8)): daily, up to **1 % of the average daily worldwide turnover** of the preceding business year, for at most six months. DORA sets **no** fixed euro maximum for CTPPs.

### Chapter VI: Information Sharing Arrangements (Article 45)

**Article 45: Information Sharing Arrangements**
- Financial entities may exchange cyber threat intelligence
- Effective mechanisms for sharing

(Chapter VI has this one article; Art. 46 ff. belong to Chapter VII.)

### Chapter VII: Competent Authorities (Articles 46-56)

**Article 46: Competent Authorities** — the sectoral supervisors of each kind of financial entity

**Article 47–49**: cooperation with NIS 2 structures (Art. 47), between authorities (Art. 48), cross-sector exercises (Art. 49)

**Article 50–54: Administrative and criminal penalties** — Member States lay down the penalties (Art. 50(3)), see *Penalties* below; exercise of the powers (Art. 51), criminal penalties (Art. 52), notification duties (Art. 53), publication (Art. 54)

**Article 55–56**: professional secrecy (Art. 55), data protection (Art. 56)

(Chapter VIII is Art. 57, exercise of the delegation; Chapter IX, transitional and final provisions, is Art. 58–64.)

## Enforcement Status (2026-12, belegt nur, was eine Datei in `docs/compliance/rechtstexte/` nennt)

### Applicable
- ✅ DORA applies from **17 January 2025** (Art. 64, `docs/compliance/rechtstexte/DORA_VO_2022-2554_DE.pdf`)
- Penalties: see *Penalties (Article 50)* below. DORA itself sets no percentage or euro maximum for financial entities; the figures live in national law (for Germany not checked here, **nicht am Primärtext belegt**).
- Supervisory inspections by competent authorities: **nicht am Primärtext belegt** (no ESA or authority report in the folder)

### Critical ICT Third-Party Providers designated (list of 18 November 2025)
**19 CTPPs**, list under Art. 31(9) (`docs/compliance/rechtstexte/DORA_ESAs_Liste_CTPP_2025-11-18_EN.pdf`, alphabetical, verbatim): Accenture plc, Amazon Web Services EMEA Sarl, Bloomberg L.P., Capgemini SE, Colt Technology Services, Deutsche Telekom AG, Equinix (EMEA) B.V., Fidelity National Information Services, Inc., Google Cloud EMEA Limited, International Business Machine Corporation, InterXion HeadQuarters B.V., Kyndryl Inc., LSEG Data and Risk Limited, Microsoft Ireland Operations Limited, NTT DATA Inc., Oracle Nederland B.V., Orange SA, SAP SE, Tata Consultancy Services Limited. The ESAs update the list; check the source address in the folder README for a newer version before quoting it.

### Register of Information
- Export, Paketaufbau und Ablehnungsklassen: `DORA_REGISTER_EXPORT.md`.
- Financial entities maintain the register of all ICT contractual arrangements (Art. 28(3)); templates in CIR 2024/2956 (`docs/compliance/rechtstexte/DORA_DVO_2024-2956_ITS_Informationsregister_DE.pdf`)
- Competent authorities report the registers to the ESAs annually by **31 March**, reference date 31 December of the previous year; first submission 2025: by **30 April 2025**, reference date 31 March 2025 (Decision ESA 2024 22 of 8 Nov 2024, Art. 4 and 5, `docs/compliance/rechtstexte/DORA_ESAs_Beschluss_2024-22_Meldung_Informationsregister_EN.pdf`)

### Infringement procedures against Member States
- A Commission package of 27 March 2025 against 13 Member States for incomplete transposition: **nicht am Primärtext belegt** (no Commission document in the folder; DORA itself is a regulation, a transposition procedure could only concern the amending Directive (EU) 2022/2556). Do not cite until a source is filed.

## ISO 27001:2022 Mapping

### DORA Articles to ISO 27001 Annex A Controls

| DORA Article | Requirement | ISO 27001 Controls | Coverage |
|--------------|-------------|-------------------|----------|
| Art. 6 | ICT systems, protocols, tools | A.8.1, A.8.9, A.8.16, A.8.19 | 90% |
| Art. 7 | Identification | A.5.9, A.5.10 | 100% |
| Art. 8 | Protection & prevention | A.8.5, A.8.24, A.8.23 | 85% |
| Art. 9 | Detection | A.8.16 | 100% |
| Art. 10 | Response & recovery | A.5.24-A.5.28 | 80% |
| Art. 11 | Business continuity | A.5.29, A.5.30 | 70% (→ BCM) |
| Art. 13 | Communication | A.5.24, A.5.26 | 90% |
| Art. 15 | Incident management | A.5.24-A.5.28 | 85% |
| Art. 17-23 | Incident reporting | A.5.24, A.5.26, A.6.8 | 60% (DORA-specific timelines) |
| Art. 24-27 | Resilience testing | A.5.7, A.8.8 | 75% (TLPT is DORA-specific) |
| Art. 28-30 | Third-party risk | A.5.19-A.5.23 | 80% |
| Art. 45 | Information sharing | A.5.7 | 90% |

**Overall ISO 27001 → DORA Coverage: ~70%**

**DORA-Specific Requirements** (not fully covered by ISO 27001):
1. 4-hour initial incident reporting timeline
2. Threat-Led Penetration Testing (TLPT) every 3 years
3. Mandatory ICT contract clauses (Art. 30)
4. Register of information for third-party providers
5. Oversight framework for CTPPs

## Key Definitions (Article 3)

**ICT Risk**: Any reasonably identifiable circumstance in relation to the use of network and information systems which, if materialised, may compromise the security of the network and information systems, of any technology dependent tool or process, of operations and processes, or of the provision of services.

**ICT-Related Incident**: An event that compromises the availability, authenticity, integrity or confidentiality of stored, transmitted or processed data or of the services offered by the network and information systems.

**Major ICT-Related Incident**: An ICT-related incident that has a high adverse impact on the network and information systems that support critical or important functions.

**Significant Cyber Threat**: A cyber threat the technical characteristics of which indicate that it could have the potential to result in a major ICT-related incident.

**Critical or Important Function**: A function, the disruption of which would materially impair the financial performance, the soundness or continuity of the services and activities, or the discontinued, defective or failed performance of that function would materially impair the continuing compliance with the conditions and obligations of an authorisation.

**ICT Third-Party Service Provider**: An undertaking providing ICT services.

**Critical ICT Third-Party Service Provider**: An ICT third-party service provider designated as critical in accordance with Article 31.

## Penalties (Article 50)

### Financial Entities
- Member States lay down effective, proportionate and dissuasive administrative penalties and remedial measures (Art. 50(3)); the minimum toolbox of the authorities is in Art. 50(4) (orders to cease, measures "including of a pecuniary nature", public notices). **DORA sets no percentage of turnover and no euro amount** for financial entities.
- Criteria for type and level of a penalty: Art. 51(2). A Member State may use criminal instead of administrative penalties for the same breaches (Art. 52(1)).

### Critical ICT Third-Party Providers
- Periodic penalty payment by the Lead Overseer (Art. 35(6)–(8)): after at least 30 days of non-compliance, daily, up to **1 % of the average daily worldwide turnover** of the preceding business year, for at most **six months**; criteria: gravity and duration, intent or negligence, cooperation (Art. 35(8)(a)–(c)). No euro maximum.

## Application (Article 64)

- **No general transitional period**: applies from 17 January 2025 (Art. 64)
- TLPT: at least every three years for the entities identified (Art. 26(1)); the text sets no separate deadline for the first test

## Related EU Legislation

### Complementary Acts
- **NIS2 Directive** (EU 2022/2555): Network and information security
- **GDPR** (EU 2016/679): Data protection
- **PSD2** (EU 2015/2366): Payment services
- **MiFID II** (EU 2014/65): Markets in financial instruments

### Sectoral Legislation
- **CRR** (EU 575/2013): Capital requirements for credit institutions
- **Solvency II** (2009/138/EC): Insurance undertakings
- **EMIR** (EU 648/2012): OTC derivatives, central counterparties

## Implementation Checklist

### For Financial Entities

**Phase 1: Governance (Articles 5-6)**
- [ ] Management body approves ICT risk management framework
- [ ] ICT strategy aligned with business strategy
- [ ] ICT risk tolerance defined
- [ ] Business continuity policy established
- [ ] Annual ICT budget allocated

**Phase 2: ICT Risk Management (Articles 7-10)**
- [ ] Inventory of ICT assets (Art. 7)
- [ ] Identify critical/important functions
- [ ] Protection mechanisms implemented (Art. 8)
- [ ] Detection capabilities established (Art. 9)
- [ ] Response & recovery plans documented (Art. 10)

**Phase 3: Incident Management (Articles 17-23)**
- [ ] Incident classification criteria defined
- [ ] 4-hour initial notification capability
- [ ] Incident register established
- [ ] Reporting templates implemented (CIR (EU) 2025/302, Annexes I–IV)

**Phase 4: Testing (Articles 24-27)**
- [ ] Annual testing program defined
- [ ] TLPT planned (if applicable) - every 3 years
- [ ] Vulnerability assessments scheduled
- [ ] Scenario-based testing included

**Phase 5: Third-Party Risk (Articles 28-30)**
- [ ] Register of information created (CIR (EU) 2024/2956)
- [ ] Due diligence process for new providers
- [ ] Existing contracts reviewed for DORA clauses
- [ ] Exit strategies documented
- [ ] Concentration risk assessed

**Phase 6: Documentation & Evidence**
- [ ] ICT risk management framework documented
- [ ] Policies and procedures approved
- [ ] Audit trail for incidents
- [ ] Testing reports archived
- [ ] Third-party contracts DORA-compliant

**Phase 7: Ongoing Compliance**
- [ ] Quarterly management reviews
- [ ] Annual framework updates
- [ ] Continuous monitoring
- [ ] Regular staff training

## Resources

### Official Sources
- **EUR-Lex**: https://eur-lex.europa.eu/eli/reg/2022/2554/oj
- **EBA**: https://www.eba.europa.eu/regulation-and-policy/digital-operational-resilience-act-dora
- **EIOPA**: https://www.eiopa.europa.eu/digital-operational-resilience-act-dora
- **ESMA**: https://www.esma.europa.eu/policy-activities/digital-operational-resilience-act-dora

### ESAs Joint Committee
- **Policy Products**: https://www.eba.europa.eu/esas-joint-committee/dora

### European Commission
- **DORA Page**: https://finance.ec.europa.eu/regulation-and-supervision/financial-services-legislation/implementing-and-delegated-acts/digital-operational-resilience-regulation_en

## Updates Log

- **November 18, 2025**: 19 Critical ICT Third-Party Providers designated
- **January 17, 2025**: DORA application date - full enforcement begins
- **December 2, 2024**: ITS 2024/2956 on register templates published
- **30 May 2024**: CDR 2024/1502 and 2024/1505 published in the Official Journal; **25 June 2024**: CDR 2024/1772, 2024/1773, 2024/1774 (dates on page 1 of the files in `docs/compliance/rechtstexte/`)
- **2025**: Second wave of Level-2 acts — CDR 2025/295 + 2025/420 (oversight conditions / JET composition,
  Art. 41), CDR 2025/301 + CIR 2025/302 (incident reporting content and templates, Art. 20),
  CDR 2025/532 (subcontracting, Art. 30(5)), CDR 2025/1190 (threat-led penetration testing, Art. 26(11))

**Level-2 acts carried in the application catalogue** (12 acts; machine-readable binding table `config/dora_level2_acts.yaml`,
checked by `DoraLevel2CatalogueConsistencyTest`): 2024/1502, 2024/1505, 2024/1772, 2024/1773,
2024/1774, 2024/2956, 2025/295, 2025/301, 2025/302, 2025/420, 2025/532, 2025/1190.
Article numbers of the catalogue rows were read at the primary text for all twelve acts (2026-12-04; 2024/1505, 2024/1772, 2024/1773, 2025/295 and 2025/532 compared again on 2026-12-24 with the official German PDFs). Each act's file is named in `config/dora_level2_acts.yaml` (`file`) and lies in `docs/compliance/rechtstexte/`. All twelve delegations in DORA (Art. 15, 16(3), 18(3), 20(a), 20(b), 26(11), 28(9), 28(10), 30(5), 31(6), 41(1), 43(2)) have an adopted act in this list; there is no mandate without an act. 2025/420 addresses the authorities only
(joint examination team: Art. 1 tasks, 2 establishment, 3 members, 4 change of membership, 5 working arrangements, 6 entry into force) and has no catalogue rows. 2024/1774 is read in full (Art. 1–41, Art. 42 entry into force); the official German PDFs are in `docs/compliance/rechtstexte/`.
Article spine, second wave — 2024/1774: Title I Art. 1; Title II Chapter I Art. 2 (general), 3 risk management, 4–5 asset management, 6–7 cryptography, 8–12 operations (10 vulnerabilities/patches, 12 logging), 13–14 network, 15–17 project/acquisition/change, 18 physical, Chapter II Art. 19 HR, 20 identity, 21 access control, Chapter III Art. 22–23 incident detection, Chapter IV Art. 24–26 business continuity, 27 review report; Title III (simplified framework) Art. 28–41, Art. 42 entry into force.
2025/1190 (TLPT): Art. 1 definitions, 2 who must test, 3 TCT, 4–6 organisation and risk, 7 providers, 8 pooled tests, 9 preparation (3 + 6 months), 10 threat intelligence, 11 red team (12 weeks active), 12 closure, 13 remediation plan, 14 attestation, 15 internal testers, 16 cooperation, 17 entry into force.
2024/1502: Art. 1 assessment approach, 2 systemic impact, 3 systemic character, 4 criticality of functions, 5 substitutability, 6 information sources, 7 entry into force. 2024/2956: Art. 1–7 (2 ranking, 3 general requirements, 6 consolidation), Annexes I–IV, templates B_01.01–B_01.03, B_02.01–B_02.03, B_03.01–B_03.03, B_04.01, B_05.01–B_05.02, B_06.01, B_07.01, B_99.01.
Article spine of the verified acts: 2025/301 — Art. 1 general data, 2 initial, 3 intermediate, 4 final, 5 deadlines (4 h after classification and 24 h after
awareness; 72 h; 1 month), 6 voluntary cyber-threat notification. 2025/302 — Art. 1 template, 2 combined submission, 3 recurring incidents, 4 channels,
5 downgrading, 6 outsourced reporting, 7 aggregated reporting by a provider, 8 voluntary template. 2024/1772 — Art. 1–7 criteria, 8 major incident,
9 thresholds, 10 significant cyber threats, 11–12 other authorities, 13 entry into force. 2024/1773 (contractual arrangements policy, Art. 28(10); adopted 13 Mar 2024) — Art. 1 risk profile, 2 group application, 3 governance, 4 life-cycle phases, 5 ex-ante risk assessment, 6 due diligence, 7 conflicts of interest, 8 contractual clauses, 9 monitoring, 10 exit and termination, 11 entry into force. 2025/295 (oversight information, Art. 41; adopted 24 Oct 2024) — Art. 1 information in the designation application, 2 content/structure/format of CTPP information, 3 information after recommendations, 4 structure and format, 5 subcontracting template, 6 assessment by competent authorities of the risks addressed in recommendations, 7 entry into force. 2025/532 (subcontracting, Art. 30(5); adopted 24 Mar 2025) — Art. 1 risk profile and complexity, 2 group application, 3 due diligence and risk assessment, 4 conditions for subcontracting, 5 material changes, 6 termination, 7 entry into force. (Article lists of 1773, 295 and 532 re-read on EUR-Lex 2026-12-24; wording of the articles not compared.)
- **December 14, 2022**: DORA adopted

### Major-incident suggestion (CDR 2024/1772) — thresholds with source

Read at the primary text (Cellar, English, 2026-12-27). `App\Service\Incident\DoraMajorIncidentSuggester` only *suggests*; the classification is set by an authorised person. Visible only for organisations with a DORA category.
- Art. 8(1): major = critical services affected (Art. 6) AND (Art. 9(5)(b) OR at least two of the other thresholds in Art. 9(1)–(6)). Art. 8(2): recurring incidents count together (hint only, assessed monthly by the person).
- Art. 9(1): (a) clients >10 %; (b) clients >100 000; (c) financial counterparts >30 %; (d) transactions >10 % of daily average number; (e) >10 % of daily average value; (f) relevant clients/counterparts (Art. 1(3)). Art. 9(2): Art. 2(1)(a)–(d) (media, complaints, regulatory duties, loss of clients). Art. 9(3): (a) duration >24 h (Art. 3(1): occurrence to resolution); (b) downtime >2 h for services of critical or important functions (Art. 3(2)). Art. 9(4): ≥2 Member States (Art. 4). Art. 9(5): (a) data availability/authenticity/integrity/confidentiality with adverse effect; (b) successful malicious unauthorised access. Art. 9(6): costs and losses >EUR 100 000 (Art. 7).
- Rule in the tool: a fact the incident does not hold is "nicht bewertbar", never "no". Ten optional fields (shares, downtime minutes, Member States, unauthorised access, relevant clients, media/complaints, critical functions yes/no; only for organisations with a DORA category) hold the facts the other fields lack. The verdict says "likely major" only when the recorded facts alone meet Art. 8(1), "not major" only when even all open rows turning out met could not, otherwise "open".
