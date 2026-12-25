# ISO 22301:2019 - Business Continuity Management Systems
## Quick Reference for BCM Specialist

> **Ausgabe (iso.org, gelesen 2026-12-19):** Dieses Skill bezieht sich auf ISO 22301:2019 (Edition 2, Oktober 2019), die gültige Ausgabe; ISO 22301:2012 ist zurückgezogen und wird hier nicht beschrieben. Dazu gehört die Änderung ISO 22301:2019/Amd 1:2024 „Climate action changes“ (nur Ergänzung, nicht in den Grundtext eingearbeitet; ihr Inhalt ist hier nicht gelesen). Status „zu überarbeiten“ (Stufe 90.92, 2025-12-05), Nachfolger ISO/CD 22301 in Entwicklung: bei Erscheinen einer neuen Ausgabe Gliederung und Bezüge neu prüfen, Ausgaben nicht mischen.
>
> **Belegstand 2026-12-19:** Die Gliederung (Klauseln 4–10 mit Unterklauseln) ist am frei zugänglichen Inhaltsverzeichnis der ISO-22301:2019-Vorschau (ANSI-Webstore-Vorschau, Verlagsdokument) abgeglichen. Die Normtexte selbst sind kostenpflichtig und lagen nicht vor: alle Inhaltsangaben unterhalb der Gliederung (Detailanforderungen zu 8.2.2, 8.3, 8.4.4, 8.5, 8.6, Definitionen, Checklisten) sind **nicht am Normtext belegt** und als Fachwissen/Orientierung zu lesen, nicht als Wortlaut.

### Standard Structure

**Clause 4: Context of the Organization**
- 4.1 Understanding the organization and its context
- 4.2 Understanding the needs and expectations of interested parties (4.2.1 General, 4.2.2 Legal and regulatory requirements)
- 4.3 Determining the scope of the BCMS (4.3.1 General, 4.3.2 Scope of the BCMS)
- 4.4 Business continuity management system

**Clause 5: Leadership**
- 5.1 Leadership and commitment
- 5.2 Policy (5.2.1 Establishing, 5.2.2 Communicating)
- 5.3 Roles, responsibilities and authorities

**Clause 6: Planning**
- 6.1 Actions to address risks and opportunities (6.1.1 Determining, 6.1.2 Addressing)
- 6.2 Business continuity objectives and planning to achieve them (6.2.1 Establishing, 6.2.2 Determining)
- 6.3 Planning changes to the BCMS

**Clause 7: Support**
- 7.1 Resources
- 7.2 Competence
- 7.3 Awareness
- 7.4 Communication
- 7.5 Documented information (7.5.1 General, 7.5.2 Creating and updating, 7.5.3 Control)

**Clause 8: Operation**
- 8.1 Operational planning and control
- 8.2 Business impact analysis and risk assessment
  - 8.2.1 General
  - 8.2.2 Business impact analysis
  - 8.2.3 Risk assessment
- 8.3 Business continuity strategies and solutions
  - 8.3.1 General
  - 8.3.2 Identification
  - 8.3.3 Selection
  - 8.3.4 Resource requirements
  - 8.3.5 Implementation
- 8.4 Business continuity plans and procedures
  - 8.4.1 General
  - 8.4.2 Response structure
  - 8.4.3 Warning and communication
  - 8.4.4 Business continuity plans
  - 8.4.5 Recovery
- 8.5 Exercise programme
- 8.6 Evaluation of business continuity documentation and capabilities

**Clause 9: Performance Evaluation**
- 9.1 Monitoring, measurement, analysis and evaluation
- 9.2 Internal audit (9.2.1 General, 9.2.2 Audit programme(s))
- 9.3 Management review (9.3.1 General, 9.3.2 Management review input, 9.3.3 Management review outputs)

**Clause 10: Improvement**
- 10.1 Nonconformity and corrective action
- 10.2 Continual improvement

### Clause 8.2.2: Business Impact Analysis (BIA) - Detailed Requirements

**Purpose**: Identify and prioritize products/services, activities, and resources

**BIA Must Determine:**
1. **Critical Activities**
   - Activities that support delivery of key products/services
   - Linked to strategic objectives
   - Priority order for recovery

2. **Impacts of Disruption**
   - **Financial**: Lost revenue, contractual penalties, regulatory fines
   - **Customer**: Lost customers, customer dissatisfaction, market share erosion
   - **Reputation**: Brand damage, stakeholder confidence, competitive position
   - **Legal/Regulatory**: Non-compliance, license loss, legal action
   - **Operational**: Productivity loss, capability degradation, safety issues

3. **Time Frames** (Klausel 8.2.2 verlangt, den Zeitrahmen zu bestimmen, in dem die Tätigkeiten wieder aufgenommen sein müssen; die Kenngrößen sind Fachpraxis, keine Begriffe der Ausgabe 2019, siehe „Key Definitions“)
   - **MTPD (Maximum Tolerable Period of Disruption)**: Time after which impacts become unacceptable
   - **RTO (Recovery Time Objective)**: Target time to restore activity
   - **RPO (Recovery Point Objective)**: Maximum acceptable data loss

4. **Dependencies**
   - Upstream: What do we depend on? (suppliers, utilities, services)
   - Downstream: Who depends on us? (customers, partners)
   - Internal: Which internal processes depend on each other?
   - Resources: Staff, facilities, technology, information

5. **Resource Requirements**
   - Personnel (skills, numbers, availability)
   - Facilities (workspace, utilities, access)
   - Technology (systems, hardware, connectivity)
   - Information (data, records, documentation)
   - Supplies (materials, equipment, consumables)

**BIA Methodology:**
1. **Scope Definition**: Which activities to analyze?
2. **Data Collection**: Interviews, questionnaires, workshops
3. **Impact Analysis**: Quantify and qualify impacts over time
4. **Dependency Mapping**: Identify critical dependencies
5. **Prioritization**: Rank activities by criticality
6. **Documentation**: Report findings and recommendations
7. **Validation**: Review with stakeholders
8. **Maintenance**: Update regularly (minimum annually, or after significant changes)

### Clause 8.3: Business Continuity Strategies and Solutions - Detailed Requirements

**Purpose**: Establish strategy to continue/resume critical activities

**Strategy Must Address:**
1. **Protection of Critical Activities**
   - Preventive measures to reduce likelihood
   - Mitigation measures to reduce impact
   - Redundancy and resilience

2. **Timelines**
   - Must meet RTO and MTPD for each activity
   - Prioritized recovery sequence
   - Staged recovery approach if needed

3. **Resources**
   - Personnel (teams, skills, shift patterns)
   - Facilities (primary, alternative, work-from-home)
   - Technology (systems, networks, devices)
   - Information (data backup, recovery procedures)
   - Supplies (stock levels, alternative suppliers)
   - Transportation and logistics

4. **Partnerships**
   - Reciprocal agreements with similar organizations
   - Third-party service providers
   - Supplier continuity requirements
   - Customer communication plans

**Strategy Options:**
- **Do Nothing**: For low-priority, non-critical activities
- **Manual Workarounds**: Temporary manual processes while recovering
- **Reciprocal Arrangements**: Mutual aid agreements with partners
- **Gradual Recovery**: Phased restoration over time
- **Immediate Recovery**: Hot standby, real-time failover
- **Work Area Recovery**: Alternative facilities (cold/warm/hot sites)

### Clause 8.4.4: Business Continuity Plans - Detailed Requirements

**BC Plan Must Include:**

1. **Purpose and Scope**
   - Which activities/processes does this plan cover?
   - What disruption scenarios does it address?

2. **Activation Criteria**
   - Clear triggers (e.g., system downtime > 30 min)
   - Who can activate the plan?
   - How is activation communicated?

3. **Roles and Responsibilities**
   - Incident Commander / Crisis Manager
   - Recovery Coordinator
   - Technical Lead
   - Communications Lead
   - Business Unit Representatives
   - Clear escalation paths

4. **Response Actions**
   - Initial response procedures
   - Damage assessment
   - Safety and security measures
   - Invocation decision process

5. **Recovery Procedures**
   - Step-by-step recovery instructions
   - Priority order for activities
   - Resource mobilization procedures
   - Technology recovery procedures
   - Workspace recovery procedures

6. **Communication**
   - **Internal**: Staff notification procedures, status updates
   - **External**: Customer communication, supplier notification, regulator reporting, media relations
   - **Stakeholder Contacts**: Phone tree, email lists, emergency contacts
   - **Communication Templates**: Pre-approved messages

7. **Resources**
   - Personnel (names, contact details, skills)
   - Facilities (addresses, access procedures, capacity)
   - Technology (systems, recovery procedures, vendor contacts)
   - Supplies (inventory lists, supplier contacts)
   - Financial (budget authorization, expense procedures)

8. **Dependencies**
   - Critical suppliers and their BCM capabilities
   - Utility providers
   - Transportation and logistics
   - External services (telecoms, cloud providers)

9. **Alternative Arrangements**
   - Alternative work areas (location, capacity, access)
   - Technology failover sites
   - Manual workaround procedures
   - Supplier alternatives

10. **Testing and Maintenance**
    - Testing schedule (minimum annually)
    - Review and update procedures
    - Version control
    - Distribution and training

### Clause 8.5: Exercise Programme - Detailed Requirements

> Der Titel der Ausgabe 2019 lautet „Exercise programme“; „Exercising and Testing“ war der Titel von ISO 22301:2012.

**Purpose**: Validate BC plans and capabilities, identify improvements

**Exercise Program Must Include:**

1. **Exercise Types**
   - **Walkthrough**: Step-by-step review of plan (low cost, low disruption)
   - **Tabletop**: Discussion-based scenario (moderate cost, no disruption)
   - **Simulation**: Simulated activation (higher cost, minimal disruption)
   - **Full Test**: Complete activation (highest cost, some disruption)
   - **Component Test**: Test specific elements (backup restore, failover)

2. **Exercise Frequency**
   - Minimum: Annually for each critical BC plan
   - Recommended: Quarterly tabletops, annual full tests
   - After significant changes to organization or BC plans

3. **Exercise Objectives**
   - Test specific plan elements
   - Train personnel in their roles
   - Identify gaps and weaknesses
   - Validate recovery time assumptions
   - Test coordination and communication
   - Evaluate resource adequacy

4. **Exercise Planning**
   - Define scope and objectives
   - Develop realistic scenario
   - Identify participants and observers
   - Prepare exercise materials
   - Brief participants
   - Define success criteria

5. **Exercise Execution**
   - Facilitate according to plan
   - Observe and document
   - Capture issues and observations
   - Maintain exercise control

6. **Post-Exercise Activities**
   - Debrief participants (hot wash)
   - Document findings:
     - What Went Well (WWW)
     - Areas for Improvement (AFI)
     - Observations and issues
   - Develop action plan
   - Update BC plans based on lessons learned
   - Close action items within timeframe
   - Report to management

7. **Exercise Evaluation**
   - Were objectives met?
   - Were RTOs achievable?
   - Were resources adequate?
   - Were procedures effective?
   - Was coordination effective?
   - Were communications effective?

### Clause 8.6: Evaluation of Business Continuity Documentation and Capabilities

**Ongoing Evaluation Must Include:**

1. **Performance Metrics**
   - BC plan completeness
   - Exercise test results
   - Actual incident response performance
   - RTO/RPO achievement rates
   - Training completion rates
   - Plan review currency

2. **Analysis of Actual Incidents**
   - Compare actual recovery time vs. RTO
   - Assess plan effectiveness
   - Identify improvement areas
   - Update plans based on lessons learned

3. **Regular Reviews**
   - Plans reviewed minimum annually
   - Reviews after exercises
   - Reviews after actual incidents
   - Reviews after organizational changes

4. **Update Triggers**
   - Significant organizational changes
   - New/changed critical activities
   - Change in dependencies
   - Exercise or incident findings
   - Changes in legal/regulatory requirements

### Key Definitions (ISO 22301:2019, Klausel 3)

> **Belegstand 2026-12-25:** Nummern und Begriffsnamen der Ausgabe 2019 stehen im Inhaltsverzeichnis der Verlagsvorschau (3.3 business continuity, 3.4 business continuity plan, 3.5 business impact analysis, 3.14 incident). Die Sätze unten sind **eigene sinngemäße Fassungen, kein Normwortlaut**. Die früheren Wortlaute dieses Abschnitts stammten aus der Ausgabe 2012 und sind entfernt.

- **3.3 Business continuity** (Geschäftsfortführung): Fähigkeit der Organisation, Produkte und Dienstleistungen während einer Störung innerhalb akzeptabler Zeiträume in einem vorab festgelegten Umfang weiterzuliefern.
- **3.4 Business continuity plan**: dokumentierte Information, die die Organisation anleitet, auf eine Störung zu reagieren und Produkte und Dienstleistungen im Sinne ihrer Fortführungsziele wieder aufzunehmen, herzustellen und zurückzuführen.
- **3.5 Business impact analysis**: Prozess, die Auswirkung einer Störung auf die Organisation über die Zeit zu analysieren.
- **3.14 Incident**: Ereignis, das zu einer Störung, einem Verlust, einer Notlage oder einer Krise führen kann oder führt.

**MTPD, RTO, RPO sind keine Begriffe der Ausgabe 2019 (sekundär belegt).** Der NQA-Übergangsleitfaden 2012→2019 (gelesen 2026-12-25) führt in seiner Begriffstabelle „MAO, MTPD, MBCO: removed“ und „RPO, RTO: now Recovery“; er sagt nicht, ob RTO/RPO in 2019 noch irgendwo definiert sind. Das BSI führt sie in BSI-Standard 200-4 als eigene Kenngrößen des Notfallmanagements. Hier gelten sie als **Fachpraxis**, um den Zeitrahmen aus 8.2.2 auszudrücken. Das Primärdokument der Norm wurde dazu nicht gelesen (kostenpflichtig); `brivellis/bcms-starter-kit-iso22301` als zweite Quelle wurde nicht geprüft.

### Common Implementation Mistakes

**Mistake 1: BIA Without Stakeholder Input**
- **Problem**: Technical team performs BIA in isolation
- **Impact**: Incorrect criticality assessments, wrong RTOs
- **Solution**: Interview business process owners, validate with management

**Mistake 2: BC Plans Without Recovery Procedures**
- **Problem**: Plans describe "what" but not "how"
- **Impact**: Inability to execute during actual incident
- **Solution**: Document step-by-step procedures, test them

**Mistake 3: No Exercise Program**
- **Problem**: Plans created but never tested
- **Impact**: Plans fail when actually needed
- **Solution**: Minimum annual testing, quarterly tabletops

**Mistake 4: Generic BC Plans**
- **Problem**: One-size-fits-all plan for all scenarios
- **Impact**: Plan doesn't address specific needs
- **Solution**: Scenario-specific procedures, clear activation criteria

**Mistake 5: Outdated Contact Information**
- **Problem**: Staff changes not reflected in plans
- **Impact**: Cannot reach crisis team during incident
- **Solution**: Quarterly contact list reviews, automated updates

**Mistake 6: No Alternative Arrangements**
- **Problem**: Assuming primary resources will always be available
- **Impact**: Cannot recover if facilities/systems destroyed
- **Solution**: Document alternative sites, backup procedures, manual workarounds

**Mistake 7: Ignoring Dependencies**
- **Problem**: Not considering supplier/partner BCM capabilities
- **Impact**: Cascading failures from supplier disruptions
- **Solution**: Map dependencies, assess supplier BC readiness, develop alternatives

**Mistake 8: No Management Commitment**
- **Problem**: BCM seen as compliance checkbox, not business priority
- **Impact**: Insufficient resources, outdated plans, low readiness
- **Solution**: Demonstrate business value, report metrics to management, link to strategy

### ISO 22301 Audit Checklist

**Clause 4 (Context)**
- [ ] Scope of BCMS documented?
- [ ] Interested parties identified?
- [ ] Legal/regulatory requirements identified?

**Clause 5 (Leadership)**
- [ ] BC policy approved by top management?
- [ ] Roles and responsibilities assigned?
- [ ] Resources allocated?

**Clause 6 (Planning)**
- [ ] BC objectives established (6.2)?
- [ ] Changes to the BCMS planned (6.3)?

**Clause 7 (Support)**
- [ ] Competence requirements defined?
- [ ] Training provided?
- [ ] Communication plan in place?
- [ ] Documentation maintained?

**Clause 8 (Operation)**
- [ ] BIA completed for all critical activities (8.2.2) and time frames set (RTO/RPO/MTPD are common practice, not defined terms)?
- [ ] Risk assessment of disruptions (8.2.3)?
- [ ] BC strategy documented?
- [ ] BC plans exist for all critical activities?
- [ ] Activation criteria defined?
- [ ] Recovery procedures documented?
- [ ] Alternative arrangements established?
- [ ] Exercises conducted annually?
- [ ] Exercise reports completed?

**Clause 9 (Evaluation)**
- [ ] Performance metrics defined?
- [ ] Internal audits conducted?
- [ ] Management reviews performed?

**Clause 10 (Improvement)**
- [ ] Nonconformities addressed?
- [ ] Corrective actions implemented?
- [ ] Continual improvement process established?
