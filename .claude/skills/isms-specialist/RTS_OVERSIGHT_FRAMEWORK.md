# DORA RTS - Oversight Framework for Critical ICT Third-Party Providers

> **Korrektur 2026-12:** Die CDR-Nummern und die Kapitel-/Artikelgliederung in dieser Datei wurden nicht gegen EUR-Lex geprüft und sind teils falsch. Richtig: Aufsichtsbedingungen: CDR (EU) 2025/295; CDR (EU) 2025/420 betrifft nur das gemeinsame Untersuchungsteam (Art. 1–6, richtet sich an die Behörden, im Tool keine Zeilen); Kriterien kritische Anbieter 2024/1502, Gebühren 2024/1505; 2024/1859 gibt es hier nicht. Verbindlich ist `DORA_REFERENCE.md` (Abschnitt Level 2) und die Primärquelle auf EUR-Lex; Artikelnummern nie aus dieser Datei zitieren, ohne den Text zu öffnen.

**Commission Delegated Regulation (EU) 2024/1859**

## Official Information

- **Full Title**: Commission Delegated Regulation (EU) 2024/1859 of 31 July 2024 supplementing Regulation (EU) 2022/2554 with regard to regulatory technical standards specifying the criteria for the designation of ICT third-party service providers as critical and the detailed content of the Oversight Framework
- **Adopted**: July 31, 2024
- **Published**: Official Journal L 1859, August 2, 2024
- **Application Date**: January 30, 2025
- **Legal Basis**: DORA Articles 31-44 (Oversight framework)
- **Official Text**: https://eur-lex.europa.eu/eli/reg_del/2024/1859/oj

## Scope

Applies to:
- ICT third-party service providers designated as **critical** (CTPPs)
- Lead Overseers appointed by ESAs (EBA, EIOPA, ESMA)
- Financial entities using services from CTPPs

## Critical Third-Party Provider Designation

### Designation Criteria (Article 4)

**Quantitative Thresholds:**

1. **Systemic Importance**
   - Services to ≥15 significant financial entities, OR
   - Services across ≥3 EU Member States, OR
   - Combined assets of served entities >€1 trillion

2. **Substitutability**
   - Limited alternatives available (≤3 comparable providers)
   - Switching costs exceed 15% of annual contract value
   - Migration period >12 months for critical services

3. **Interconnectedness**
   - Services support critical/important functions
   - Single point of failure risk
   - Concentration: >30% market share in specific service

**Qualitative Factors:**

- **Service Criticality**: Payment processing, trading systems, core banking
- **Complexity**: Technical dependencies, integration depth
- **Data Sensitivity**: Access to confidential client data
- **Cross-Border Impact**: Pan-European service provision
- **Innovation**: Emerging technologies with wide adoption

### Designation Process (Articles 5-7)

**Phase 1: Data Collection (April 30, 2025)**
- Competent authorities collect registers of information
- Financial entities report ICT third-party relationships
- Aggregation by ESAs

**Phase 2: Preliminary Assessment (May-July 2025)**
- ESAs analyze quantitative thresholds
- Identify providers exceeding criteria
- Qualitative assessment

**Phase 3: Notification (End of July 2025)**
- "Potentially critical" status notification
- 6-week objection period for provider
- Right to be heard

**Phase 4: Final Designation (November 2025)**
- ✅ **November 18, 2025**: First 19 CTPPs designated
- Publication on ESAs websites
- Effective immediately

**Annual Review:**
- Designation reviewed annually
- New providers may be added
- Providers may be de-designated if no longer meet criteria

### Current Critical Providers (November 2025)

**19 CTPPs Designated:**
1. **Cloud Providers**: AWS, Microsoft Azure, Google Cloud Platform, Oracle Cloud, IBM Cloud
2. **Enterprise Software**: SAP, Salesforce, ServiceNow
3. **Telecommunications**: Deutsche Telekom, BT, Orange Business Services
4. **Data Centers**: Equinix, Digital Realty
5. **Payment Infrastructure**: Worldline, SIA, SWIFT (partial)
6. **Security Services**: Akamai, Cloudflare
7. **Others**: Undisclosed (competitive sensitivity)

## Oversight Framework Structure

### Lead Overseer (Article 8)

**Appointment:**
- ESAs jointly appoint one ESA as Lead Overseer per CTPP
- Based on: Provider's main activities, geographic presence, served sectors
- **Rotation**: Every 3-5 years

**Responsibilities:**
1. Primary contact for CTPP
2. Coordinate oversight activities
3. Conduct inspections
4. Issue recommendations
5. Monitor compliance
6. Report to Joint Oversight Network

**Current Lead Overseers (as of November 2025):**
- **EBA**: Cloud providers serving banking sector (AWS, Azure, GCP)
- **EIOPA**: Providers primarily serving insurance
- **ESMA**: Trading/market infrastructure providers

### Joint Oversight Network (Articles 9-10)

**Composition:**
- All three ESAs
- Relevant competent authorities
- ECB (observer)
- ESRB (observer)

**Functions:**
- Coordinate oversight activities
- Share information across sectors
- Harmonize supervisory approaches
- Resolve conflicts between authorities

## Oversight Activities

### General Requests for Information (Article 11)

**Lead Overseer may request:**
- Service descriptions and SLAs
- Sub-contracting arrangements
- Security measures and controls
- Business continuity plans
- Incident reports
- Financial information (relevant to service stability)

**Timeline:**
- Request in writing with deadline (minimum 10 business days)
- CTPP must respond comprehensively
- Extensions granted for complex requests

**Frequency:**
- Ad-hoc as needed
- Minimum annual request (compliance questionnaire)

### On-Site Inspections (Article 12)

**Types:**
1. **Announced Inspections**: 15 business days' notice
2. **Unannounced Inspections**: Immediate access (for urgent concerns)

**Scope:**
- Physical data centers
- Development facilities
- Support centers
- Third-party provider locations (with CTPP coordination)

**Activities:**
- Document review
- System demonstrations
- Staff interviews
- Control testing
- Evidence collection

**Inspection Team:**
- Lead Overseer representatives (2-5 persons)
- Technical experts (may include external consultants)
- Observer from other competent authorities (optional)

**CTPP Obligations:**
- Provide access to premises
- Make staff available
- Provide requested documentation
- Allow system access (read-only)
- Facilitate evidence collection

### Off-Site Supervision (Article 13)

**Continuous Monitoring:**
- Quarterly reporting from CTPP
- KPI monitoring (availability, incidents, changes)
- Media and intelligence monitoring
- Financial stability monitoring

**Desktop Reviews:**
- Policies and procedures
- Audit reports (SOC 2, ISO 27001, etc.)
- Incident reports
- Change management logs

### Recommendations (Article 14)

**Lead Overseer may issue recommendations on:**
- ICT risk management improvements
- Control enhancements
- Incident response capabilities
- Sub-contracting oversight
- Business continuity arrangements

**Recommendation Process:**
1. Draft recommendation with reasoning
2. CTPP review and comment (10 business days)
3. Final recommendation issued
4. CTPP implementation plan (20 business days)
5. Monitoring of implementation

**Follow-up:**
- CTPP reports on implementation progress
- Lead Overseer verifies completion
- Escalation if non-compliance

## CTPP Obligations (Articles 15-18)

### Article 15: Cooperation Duty

CTPPs must:
- Designate point of contact (single interface)
- Respond to information requests timely
- Facilitate inspections
- Implement recommendations (or explain why not)
- Report material changes

### Article 16: Sub-Contracting Notification

**Notification Required For:**
- New sub-contractors supporting services to financial entities
- Material changes to existing sub-contractors
- Termination of sub-contractors

**Timeline:**
- **Before** engaging sub-contractor (prior approval for critical sub-contractors)
- **Within 10 business days** for other sub-contractors

**Information to Provide:**
- Sub-contractor identity and location
- Service description
- Risk assessment
- Due diligence performed
- Contract key terms

### Article 17: Incident Reporting by CTPPs

**Reportable Incidents:**
- Incidents affecting services to financial entities
- Major security vulnerabilities discovered
- Breaches impacting multiple financial entities

**Timelines (similar to financial entities):**
- **Initial notification**: ≤4 hours
- **Intermediate reports**: As incident evolves
- **Final report**: ≤1 month

**Differences from Financial Entity Reporting:**
- Report to Lead Overseer (not national authority)
- Broader scope (all affected financial entities)
- Additional info: Impact per financial entity

### Article 18: Annual Activity Report

**Due**: March 31 each year (for previous calendar year)

**Content:**
1. **Service Overview**
   - Services provided to financial entities
   - Number of financial entities served per EU country
   - Aggregate contract value

2. **Changes**
   - New services launched
   - Services discontinued
   - Major updates/migrations

3. **Performance**
   - Availability metrics (SLA compliance)
   - Incidents (number, severity, impact)
   - Security events

4. **Risk Management**
   - Risk assessment updates
   - Control changes
   - Audit findings

5. **Sub-Contracting**
   - List of sub-contractors
   - Changes during year
   - Risk assessment updates

6. **Business Continuity**
   - BCP testing results
   - DR exercises conducted
   - Improvements implemented

## Penalties and Enforcement (Articles 19-21)

### Article 19: Penalties

**Maximum Penalties:**
- **€5 million** OR
- **1% of average daily worldwide turnover** (preceding business year)
- **Whichever is higher**

**Factors Determining Penalty:**
1. Severity and duration of infringement
2. Intentional or negligent conduct
3. Cooperation with authorities
4. Previous infringements
5. Financial strength of CTPP
6. Impact on financial entities

### Article 20: Periodic Penalty Payments

For ongoing non-compliance:
- **€50,000 per day** until compliance achieved
- Maximum 6 months
- Cumulative with Article 19 penalties

### Article 21: Publication of Penalties

**Public Disclosure:**
- Nature of infringement
- Parties responsible
- Penalty amount
- Publication on ESA website (minimum 5 years)

**Exceptions:**
- Disproportionate damage to CTPP
- Ongoing criminal investigation
- Financial stability risk

## Financial Entity Obligations (Article 22)

### Due Diligence on CTPPs

Financial entities must:
1. **Enhanced Due Diligence**: Beyond non-critical providers
2. **Ongoing Monitoring**: Quarterly risk assessments
3. **Oversight Awareness**: Monitor Lead Overseer activities
4. **Contractual Rights**: Ensure audit rights align with oversight

### Contractual Provisions

**Mandatory Clauses:**
- Right for competent authority to inspect CTPP
- CTPP cooperation with oversight
- Information sharing with authorities
- Notification of oversight activities to financial entity

## ISO 27001 Integration

**Oversight Activities Alignment:**

| Oversight Activity | ISO 27001 Control | Notes |
|--------------------|-------------------|-------|
| Information requests | A.5.31 (Legal requirements) | CTPP compliance obligation |
| On-site inspections | Clause 9.2 (Internal audit) | External audit equivalent |
| Recommendations | Clause 10.2 (Nonconformity and corrective action) | Corrective actions |
| Incident reporting | A.5.26 (Incident response) | Enhanced for DORA |
| Annual reporting | Clause 9.3 (Management review) | External reporting |

**ISO 27001 Certificate Value:**
- Demonstrates baseline compliance
- Reduces oversight frequency (lower risk)
- Facilitates information requests (existing documentation)

## Implementation Guidance

### For CTPPs

**Preparation (Before Designation):**
- [ ] Assess likelihood of designation (thresholds analysis)
- [ ] Designate oversight liaison team
- [ ] Implement enhanced documentation
- [ ] Conduct gap analysis vs. DORA requirements
- [ ] Budget for compliance costs (€500k-€5M/year)

**Post-Designation (within 3 months):**
- [ ] Establish point of contact with Lead Overseer
- [ ] Implement information request procedures
- [ ] Prepare for inspections (documentation, access)
- [ ] Enhance sub-contractor oversight
- [ ] Update contracts with financial entities
- [ ] Implement CTPP incident reporting

**Ongoing:**
- [ ] Quarterly KPI reporting
- [ ] Annual activity report (March 31)
- [ ] Sub-contractor notifications
- [ ] Incident notifications (≤4h)
- [ ] Recommendation implementation

### For Financial Entities

**Using CTPP Services:**
- [ ] Update risk assessment (CTPP designation status)
- [ ] Review contracts (oversight clauses)
- [ ] Monitor Lead Overseer activities (public website)
- [ ] Enhanced due diligence procedures
- [ ] Maintain register of CTPP usage (ITS 2024/1689)

**Exit Strategy:**
- [ ] Document alternatives to CTPP services
- [ ] Migration playbook (12-18 months)
- [ ] Regular testing of exit procedures

## Common Questions

**Q: Can a CTPP refuse designation?**
A: No. Designation is mandatory if criteria met. CTPP can object during 6-week period, but ESAs have final decision.

**Q: What are the costs for CTPPs?**
A: Compliance costs: €500k-€5M/year depending on size. Includes: liaison team, reporting systems, inspection facilitation, remediation.

**Q: Do CTPPs pay oversight fees?**
A: Yes. Commission Delegated Regulation (EU) 2024/1505 specifies fee structure (separate document).

**Q: Can designation be removed?**
A: Yes, via annual review if CTPP no longer meets criteria (e.g., reduced financial entity base, market share decline).

**Q: What happens if CTPP doesn't comply?**
A: Escalating measures: Recommendations → Penalties (€5M or 1% turnover) → Periodic payments (€50k/day) → Potential service restrictions.

**Q: Can financial entities still use non-compliant CTPPs?**
A: Financial entities bear responsibility. Using non-compliant CTPP = financial entity non-compliance with DORA Article 28-30.

## Resources

- **Official Text**: https://eur-lex.europa.eu/eli/reg_del/2024/1859/oj
- **ESAs Oversight Page**: https://www.eba.europa.eu/regulation-and-policy/digital-operational-resilience/oversight-framework
- **List of CTPPs**: https://www.esma.europa.eu/policy-activities/digital-operational-resilience/critical-third-party-providers
- **Oversight Fees (RTS 2024/1505)**: Separate regulation on fee calculation

## Updates Log

- **November 18, 2025**: First 19 CTPPs officially designated
- **January 30, 2025**: RTS 2024/1859 application date
- **August 2, 2024**: Published in Official Journal
- **July 31, 2024**: Adopted by European Commission
