# NIS2 Directive - Complete Reference Document

> **Stand 2026-12:** Die Aussagen „expected before end of 2025“ sind überholt: NIS2UmsuCG ist in Kraft (BGBl. 2025 I Nr. 301), die gesetzliche Registrierungsfrist beim BSI ist abgelaufen. Aktuelles und DORA/KRITIS-Abgrenzung: `DORA_ABGRENZUNG.md`.


**Directive (EU) 2022/2555** - Network and Information Security Directive 2

## Official Information

- **Full Title**: Directive (EU) 2022/2555 of the European Parliament and of the Council of 14 December 2022 on measures for a high common level of cybersecurity across the Union
- **Adopted**: December 14, 2022
- **Published**: Official Journal L 333, December 27, 2022
- **Entry into Force**: January 16, 2023
- **Transposition Deadline**: October 17, 2024 (Member States)
- **Application**: ab 18. Oktober 2024 gelten die nationalen Umsetzungsvorschriften (Art. 41 Abs. 1); eine „Schonfrist von 21 Monaten“ steht nicht in der Richtlinie
- **Official Text**: https://eur-lex.europa.eu/eli/dir/2022/2555/oj
- **Replaces**: Directive (EU) 2016/1148 (NIS1)

## German Implementation

### NIS2UmsuCG (NIS2-Umsetzungs- und Cybersicherheitsstärkungsgesetz)

- **Status (August 2026)**: ✅ **In force since 6 December 2025.** BSI
  registration portal live since 6 January 2026; the registration deadline was
  6 March 2026, and the BSI grace period **expired on 31 July 2026** — late
  registration is now subject to fines. Scope grew from ~4,500 to ~29,500
  entities.
- **Cabinet Adoption**: July 30, 2025
- **First Reading**: Autumn 2025
- **Bundestag Adoption**: November 13, 2025
- **Impact**: ca. 29.500 Einrichtungen (Sekundärangabe, nationales Recht, nicht in 2022/2555)
- **Competent Authority**: BSI (Bundesamt für Sicherheit in der Informationstechnik)
- **Sectoral Authorities**: BaFin (finance), BNetzA (energy/telecom), others per sector

### Legislative History
- **October 2024**: Original implementation deadline missed
- **February 2025**: Early Federal elections
- **Discontinuity Principle**: Draft bill had to be reintroduced and renegotiated
- **July 30, 2025**: Federal Cabinet adopted new bill
- **November 13, 2025**: Bundestag adopted NIS2UmsuCG

## Scope of Application

### Entity Categories (Article 3)

**Wesentliche Einrichtungen (Art. 3 Abs. 1):** Einrichtungen nach Anhang I, die die Schwellenwerte für mittlere Unternehmen überschreiten (also große); unabhängig von der Größe qualifizierte Vertrauensdiensteanbieter, TLD-Namenregister und DNS-Diensteanbieter (Buchst. b); weitere Fälle nach Abs. 1 Buchst. c–e.
**Wichtige Einrichtungen (Art. 3 Abs. 2):** die übrigen Einrichtungen nach Anhang I und II im Anwendungsbereich.

Anhang I (Sektoren mit hoher Kritikalität, 11): Energie, Verkehr, Bankwesen, Finanzmarktinfrastrukturen, Gesundheitswesen, Trinkwasser, Abwasser, digitale Infrastruktur, Verwaltung von IKT-Diensten (B2B), öffentliche Verwaltung, Weltraum.
Anhang II (sonstige kritische Sektoren, 7): Post- und Kurierdienste, Abfallbewirtschaftung, Chemikalien, Lebensmittel, Verarbeitendes Gewerbe/Herstellung von Waren, Anbieter digitaler Dienste (Marktplätze, Suchmaschinen, soziale Netzwerke), Forschung.

### Größenschwellen (Art. 2 Abs. 1)

Art. 2 Abs. 1 verweist auf mittlere Unternehmen nach Art. 2 des Anhangs der Empfehlung 2003/361/EG (Schwellenwerte dort, nicht in der Richtlinie; üblicherweise ≥ 50 Beschäftigte oder > 10 Mio. EUR Umsatz/Bilanz). Art. 2 Abs. 2–4 nennen größenunabhängige Fälle (z. B. Alleinanbieter in einem Mitgliedstaat, öffentliche Verwaltung, Vertrauensdienste, TLD/DNS), die der Skill nicht aus dem Gedächtnis auflisten soll.

### Ausnahmen
- Art. 2 Abs. 7: Tätigkeiten in den Bereichen nationale Sicherheit, öffentliche Sicherheit, Verteidigung, Strafverfolgung.
- Art. 6 Nr. 35: „Einrichtung der öffentlichen Verwaltung“ schließt Justiz, Parlamente und Zentralbanken aus.

## Key Requirements

### Article 21: Cybersecurity Risk Management Measures

All essential and important entities must implement appropriate and proportionate technical, operational and organisational measures.

#### Article 21(2) - Technical & Organizational Measures

**(a) Policies on Risk Analysis and Information System Security**
- Risk analysis
- Information security policies
- **ISO 27001 Mapping**: Clause 6.1 (Risk assessment), A.5.1 (Policy)

**(b) Incident Handling**
- Detection mechanisms
- Response procedures
- Recovery procedures
- Crisis management
- **ISO 27001 Mapping**: A.5.24-A.5.28 (Incident management)

**(c) Business Continuity, Backup Management and Disaster Recovery, and Crisis Management**
- Business continuity plans
- Backup procedures
- Disaster recovery plans
- Crisis management procedures
- **ISO 27001 Mapping**: A.5.29, A.5.30 (→ refer to BCM specialist)

**(d) Supply Chain Security**
- Security-related aspects of relationships with suppliers
- Security measures for supply chain
- **ISO 27001 Mapping**: A.5.19-A.5.23 (Supplier relationships)

**(e) Security in Network and Information Systems Acquisition, Development and Maintenance**
- Secure development lifecycle
- Procurement security requirements
- Maintenance procedures
- Management und Offenlegung von Schwachstellen (Wortlaut Buchst. e)
- **ISO 27001 Mapping**: A.8.8, A.8.9 (Configuration management), A.8.25-A.8.34 (Secure development)

**(f) Policies and Procedures to Assess the Effectiveness of Cybersecurity Risk-Management Measures**
- Regular assessment
- Effectiveness evaluation
- Continuous improvement
- **ISO 27001 Mapping**: Clause 9.1, 9.3 (Leistungsbewertung)

**(g) Basic Cyber Hygiene Practices and Cybersecurity Training**
- Regular training
- Awareness programs
- Basic security practices
- **ISO 27001 Mapping**: A.6.3 (Awareness, education, training)

**(h) Policies and Procedures Regarding the Use of Cryptography and Encryption**
- Cryptography policy
- Encryption standards
- Key management
- **ISO 27001 Mapping**: A.8.24 (Use of cryptography)

**(i) Human Resources Security, Access Control Policies and Asset Management**
- Personnel security
- Access control policies
- Asset management
- **ISO 27001 Mapping**:
  - A.6.1-A.6.8 (People controls)
  - A.8.2-A.8.5 (Access control)
  - A.5.9, A.5.10 (Asset management)

**(j) Use of Multi-Factor Authentication or Continuous Authentication Solutions**
- Multi-Faktor- oder kontinuierliche Authentifizierung (Maßnahmenkategorie; keine Pflicht „MFA für alle Konten“, siehe `docs/compliance/rechtstexte/README.md`)
- Secured voice, video and text communications
- Emergency communication systems
- **ISO 27001 Mapping**: A.8.5 (Secure authentication)

### Article 23: Reporting Obligations

**Meldeprozess (Art. 23 Abs. 4, Wortlaut geprüft 2026-12-04):**

1. **Frühwarnung** (Abs. 4 Buchst. a): unverzüglich, in jedem Fall **innerhalb von 24 Stunden** nach Kenntnisnahme; gibt gegebenenfalls an, ob der Verdacht auf rechtswidrige oder böswillige Handlungen besteht und ob grenzüberschreitende Auswirkungen möglich sind. Empfänger: CSIRT oder zuständige Behörde.
2. **Meldung des Vorfalls** (Buchst. b): unverzüglich, in jedem Fall **innerhalb von 72 Stunden**; aktualisiert die Frühwarnung und enthält eine erste Bewertung (Schweregrad, Auswirkungen, Kompromittierungsindikatoren). Für **Vertrauensdiensteanbieter** gilt hier ebenfalls 24 Stunden (Abs. 4 Unterabsatz 2).
3. **Zwischenbericht** (Buchst. c): nur auf Ersuchen des CSIRT oder der Behörde.
4. **Abschlussbericht** (Buchst. d): spätestens **einen Monat nach der Meldung nach Buchst. b** (Bezugspunkt ist die 72-h-Meldung, nicht das Bekanntwerden); Inhalt: ausführliche Beschreibung, Art der Bedrohung/Ursache, Abhilfemaßnahmen, ggf. grenzüberschreitende Auswirkungen.
5. **Andauernder Vorfall** (Buchst. e): Fortschrittsbericht, Abschlussbericht innerhalb eines Monats nach Behandlung des Vorfalls. Eine „Verlängerung auf 2 Monate“ steht nicht im Text.

**Erheblicher Sicherheitsvorfall** (Art. 23 Abs. 3): schwerwiegende Betriebsstörungen oder finanzielle Verluste für die Einrichtung verursacht hat oder verursachen kann, bzw. andere Personen durch erhebliche materielle oder immaterielle Schäden beeinträchtigt hat oder beeinträchtigen kann.
Freiwillige Meldungen: Art. 30 (auch Beinahe-Vorfälle, auch durch Einrichtungen außerhalb des Anwendungsbereichs).
Digitale Anbieter (DNS, TLD, Cloud, Rechenzentrum, CDN, MSP, MSSP, Marktplätze, Suchmaschinen, soziale Netzwerke, Vertrauensdienste): Schwellen und technische Anforderungen nach DVO (EU) 2024/2690, siehe Abschnitt unten.

### Aufsicht (Art. 31–37; Art. 24 ist die Nutzung von Zertifizierungsschemata)

**Befugnisse (Art. 32 Abs. 2, 4, 5 für wesentliche, Art. 33 für wichtige Einrichtungen):**
- Conduct on-site and off-site inspections
- Perform security scans
- Request information
- Issue binding instructions
- Order audits by independent bodies

**Geldbußen (Art. 34):**

**Essential Entities:**
- Höchstbetrag von **mindestens** 10 Mio. EUR oder 2 % des weltweiten Jahresumsatzes, je nachdem, welcher Betrag höher ist (Art. 34 Abs. 4) — die Mitgliedstaaten müssen diesen Rahmen vorsehen, es ist kein Mindestbußgeld

**Important Entities:**
- Höchstbetrag von **mindestens** 7 Mio. EUR oder 1,4 % (Art. 34 Abs. 5)

**Zumessungsfaktoren (Art. 32 Abs. 7):**
- Duration of infringement
- Intentional/negligent nature
- Previous infringements
- Cooperation with authorities

**Management Liability (Article 20):**
- Members of management bodies can be held personally liable
- Required to approve cybersecurity risk management measures
- Must oversee implementation
- Must participate in training

## Structure of NIS2 Directive

### Kapitel I: Allgemeine Bestimmungen (Art. 1–6)
Art. 1 Gegenstand · 2 Anwendungsbereich · 3 Wesentliche und wichtige Einrichtungen · 4 Sektorspezifische Rechtsakte · 5 Mindestharmonisierung · 6 Begriffsbestimmungen

### Kapitel II: Koordinierte Cybersicherheitsrahmen (Art. 7–13)
Art. 7 Nationale Cybersicherheitsstrategie · 8 Zuständige Behörden und zentrale Anlaufstellen · 9 Cyberkrisenmanagement · 10 CSIRTs · 11 Anforderungen an CSIRTs · 12 Koordinierte Offenlegung von Schwachstellen · 13 Zusammenarbeit auf nationaler Ebene

### Kapitel III: Zusammenarbeit (Art. 14–19)
Art. 14 Kooperationsgruppe · 15 CSIRTs-Netzwerk · 16 EU-CyCLONe · 17 Internationale Zusammenarbeit · 18 Bericht zum Stand der Cybersicherheit · 19 Peer Reviews

### Kapitel IV: Risikomanagement und Berichtspflichten (Art. 20–25)
Art. 20 Governance (Billigung, Überwachung, Haftung, Schulung der Leitungsorgane) · 21 Risikomanagementmaßnahmen · 22 Koordinierte Risikobewertungen kritischer Lieferketten · 23 Berichtspflichten · 24 Zertifizierungsschemata · 25 Normung

### Kapitel V: Zuständigkeit und Registrierung (Art. 26–28)
Art. 26 Zuständigkeit und Territorialität · 27 Register der Einrichtungen · 28 Datenbank der Domänennamen-Registrierungsdaten

### Kapitel VI: Informationsaustausch (Art. 29–30)
Art. 29 Vereinbarungen über den Austausch von Informationen · 30 Freiwillige Meldung relevanter Informationen

### Kapitel VII: Aufsicht und Durchsetzung (Art. 31–37)
Art. 31 Allgemeine Aspekte · 32 Maßnahmen gegenüber wesentlichen Einrichtungen · 33 gegenüber wichtigen Einrichtungen · 34 Geldbußen · 35 Verletzungen des Schutzes personenbezogener Daten · 36 Sanktionen · 37 Amtshilfe

### Kapitel VIII: Befugnisübertragung (Art. 38–39) · Kapitel IX: Schlussbestimmungen (Art. 40–46)
Art. 40 Überprüfung · 41 Umsetzung (bis 17.10.2024, Anwendung ab 18.10.2024) · 44 Aufhebung der RL 2016/1148 · 45 Inkrafttreten · 46 Adressaten

## ISO 27001:2022 Mapping

### NIS2 Article 21(2) to ISO 27001 Annex A

| NIS2 Requirement | ISO 27001 Controls | Coverage | Notes |
|------------------|-------------------|----------|-------|
| (a) Risk analysis & policies | Clause 6.1, A.5.1 | 100% | Full coverage |
| (b) Incident handling | A.5.24-A.5.28 | 90% | NIS2 reporting timelines specific |
| (c) Business continuity | A.5.29, A.5.30 | 80% | Refer to BCM specialist |
| (d) Supply chain security | A.5.19-A.5.23 | 95% | Good coverage |
| (e) Development & maintenance | A.8.9, A.8.25-A.8.34 | 90% | Secure SDLC covered |
| (f) Effectiveness assessment | Clause 9.1, 9.3 | 100% | Performance evaluation |
| (g) Training & hygiene | A.6.3 | 100% | Awareness covered |
| (h) Cryptography | A.8.24 | 100% | Full coverage |
| (i) Access control & assets | A.5.9-A.5.10, A.6.1-A.6.8, A.8.2-A.8.5 | 100% | Comprehensive coverage |
| (j) MFA | A.8.5 | 100% | Secure authentication |

**Overall ISO 27001 → NIS2 Coverage: ~80%**

**NIS2-Specific Requirements:**
1. 24h/72h/1-month reporting timelines
2. Management body accountability (personal liability)
3. Registration with national authority (BSI in Germany)
4. Sector-specific requirements may apply

## German NIS2UmsuCG Specifics

### Competent Authorities

**BSI (Bundesamt für Sicherheit in der Informationstechnik):**
- Central competent authority for NIS2
- Registration portal for entities
- CSIRT coordination
- Cross-sectoral supervision

**Sectoral Authorities:**
- **BaFin**: Financial sector (banks, insurance)
- **BNetzA**: Energy, telecommunications
- **Sector-specific**: Healthcare, transport, etc.

### Registration Requirement

**Timeline:**
- Registrierung beim BSI-Portal; Fristen nationales Recht (NIS2UmsuCG), siehe `DORA_ABGRENZUNG.md` Abschnitt 2 (nicht in 2022/2555 belegbar; Art. 3 Abs. 3–5 der Richtlinie: Mitgliedstaaten erstellen die Liste bis 17.04.2025, Änderungen werden binnen zwei Wochen mitgeteilt)
- Online portal provided by BSI
- Self-assessment of applicability

**Information Required:**
- Entity identification (name, address, sector)
- Services provided
- Contact persons
- Declaration of essential/important status

### Penalties (NIS2UmsuCG)

**Essential Entities:**
- Up to **€10 million** or **2% of global annual turnover** (whichever is higher)

**Important Entities:**
- Up to **€7 million** or **1.4% of global annual turnover** (whichever is higher)

**Management Liability:**
- Board members can be held personally liable
- Potential personal fines
- Administrative sanctions

### Enforcement Powers (BSI/Sectoral Authorities)

- On-site inspections
- Request for documentation
- Security audits (entity bears costs)
- Binding orders
- Vorübergehende Aussetzung von Zertifizierung/Genehmigung bzw. vorübergehendes Verbot der Wahrnehmung von Leitungsaufgaben (Art. 32 Abs. 5)

## Key Differences: NIS1 vs. NIS2

| Aspect | NIS1 (2016/1148) | NIS2 (2022/2555) |
|--------|------------------|------------------|
| **Scope** | ~1,000 entities (Germany, Sekundärangabe) | ~29,500 entities (Germany, Sekundärangabe) |
| **Entity Types** | OESs, DSPs | Essential + Important |
| **Size Threshold** | Not specified | mittlere Unternehmen nach Empfehlung 2003/361/EG (Art. 2 Abs. 1) |
| **Reporting Timeline** | Varied by Member State | Harmonised: 24h/72h/1 month |
| **Penalties** | Up to Member States | Minimum €10M/€7M or 2%/1.4% turnover |
| **Management Liability** | Not specified | Personal accountability required |
| **Supply Chain** | Limited requirements | Explicit supply chain security measures |
| **Cybersecurity Measures** | General | Detailed (10 specific measures in Art. 21(2)) |

## Implementation Checklist

### Phase 1: Scoping & Assessment (Months 1-2)
- [ ] Determine if entity is essential or important
- [ ] Verify size threshold (mittleres Unternehmen nach Empfehlung 2003/361/EG)
- [ ] Identify applicable sector (Annex I or II)
- [ ] Register with BSI (Frist und Portalstand: `DORA_ABGRENZUNG.md` Abschnitt 2)

### Phase 2: Gap Analysis (Months 2-3)
- [ ] Assess current cybersecurity measures against Article 21(2)
- [ ] Identify gaps in technical/organisational measures
- [ ] Map existing ISO 27001 controls to NIS2 requirements
- [ ] Review incident response capabilities (24h/72h timelines)

### Phase 3: Risk Management Implementation (Months 3-9)
- [ ] **(a)** Develop/update risk analysis and security policies
- [ ] **(b)** Implement incident handling procedures (24h early warning, 72h notification)
- [ ] **(c)** Establish business continuity and disaster recovery plans
- [ ] **(d)** Implement supply chain security measures
- [ ] **(e)** Secure development and maintenance procedures
- [ ] **(f)** Wirksamkeit der Maßnahmen bewerten (Konzepte und Verfahren)
- [ ] **(g)** Conduct basic cyber hygiene training
- [ ] **(h)** Implement cryptography policies
- [ ] **(i)** HR security, access control policies, asset management
- [ ] **(j)** MFA oder kontinuierliche Authentifizierung, gesicherte Kommunikation (risikobasiert)

### Phase 4: Governance & Accountability (Months 6-12)
- [ ] Management body approves cybersecurity risk management measures
- [ ] Define roles and responsibilities
- [ ] Establish reporting lines to management board
- [ ] Implement management cybersecurity training

### Phase 5: Incident Reporting Setup (Months 9-12)
- [ ] Establish connection to BSI/CSIRT
- [ ] Define incident classification criteria
- [ ] Implement 24h early warning capability
- [ ] Create 72h incident notification workflow
- [ ] Develop final report template (1-month timeline)
- [ ] Test reporting procedures

### Phase 6: Documentation & Evidence (Months 10-12)
- [ ] Document cybersecurity risk management framework
- [ ] Maintain evidence of compliance with Article 21(2)
- [ ] Prepare for potential inspections
- [ ] Create audit-ready documentation

### Phase 7: Continuous Compliance (Ongoing)
- [ ] Regular security assessments
- [ ] Annual management reviews
- [ ] Continuous monitoring and improvement
- [ ] Staff training updates
- [ ] Incident response drills

## Sector-Specific Requirements

### Banking (BaFin Supervision)
- NIS2 + DORA + MaRisk (Rundschreiben 06/2026)
- BAIT only for institutions still outside DORA scope (repealed 31 Dec 2026);
  VAIT / KAIT / ZAIT were repealed on 16 Jan 2025
- DORA geht für Finanzunternehmen vor (DORA Art. 1 Abs. 2, NIS-2 Art. 4 Abs. 1; „lex specialis“ steht nicht im Text)
- Integrated approach required
- BaFin as sectoral authority

### Healthcare
- Additional GDPR considerations
- Patient data protection
- Critical infrastructure status

### Energy (BNetzA Supervision)
- Critical infrastructure protection
- KRITIS catalogue
- Additional national security requirements

### Telecommunications (BNetzA Supervision)
- TKG (Telekommunikationsgesetz) requirements
- Network security obligations

## Voluntary Reporting (Article 30)

Art. 30 Abs. 1: Freiwillig melden können wesentliche und wichtige Einrichtungen (sowie andere Einrichtungen) u. a. Sicherheitsvorfälle, Cyberbedrohungen und Beinahe-Vorfälle.

Benefits:
- Contributes to threat intelligence sharing
- May demonstrate good faith in supervision
- Supports cybersecurity ecosystem

## Cross-Border Cooperation

### EU Cooperation Mechanisms
- **Cooperation Group** (Article 14): Strategic cooperation, information exchange
- **CSIRTs Network** (Article 15): Operational cooperation, incident handling
- **Information Sharing**: Via secure channels

### Cross-Border Incidents
- Affected Member States notified
- Coordinated response
- Information sharing between authorities

## Resources

### Official Sources
- **EUR-Lex**: https://eur-lex.europa.eu/eli/dir/2022/2555/oj
- **European Commission NIS2**: https://digital-strategy.ec.europa.eu/en/policies/nis2-directive

### German Implementation
- **BSI NIS2 Information**: https://www.bsi.bund.de/EN/Topics/Industry_CI/NIS2/nis2_node.html
- **BMI (Federal Ministry of Interior)**: Legislative process updates

### Guidance Documents
- **ENISA**: EU Agency for Cybersecurity - NIS2 guidance
- **BSI**: Implementation guidance (published after law entry)

## Durchführungsverordnung (EU) 2024/2690 (digitale Anbieter)

Am Text geprüft 2026-12-04 (`docs/compliance/rechtstexte/NIS2_DVO_2024-2690_DE.pdf`). Sie konkretisiert Art. 21 Abs. 2 und Art. 23 der Richtlinie für DNS-Diensteanbieter, TLD-Namenregister, Cloud-Computing-Dienstleister, Rechenzentrumsdienste, Inhaltszustellnetze, Anbieter verwalteter Dienste und verwalteter Sicherheitsdienste, Online-Marktplätze, Suchmaschinen, soziale Netzwerke und Vertrauensdiensteanbieter.
- **Art. 1–2:** Geltungsbereich; der Anhang legt die technischen und methodischen Anforderungen zu Art. 21 Abs. 2 Buchst. a–j fest; Verhältnismäßigkeit, Nichtanwendung einer „soweit angemessen“-Anforderung ist zu begründen und zu dokumentieren.
- **Art. 3–4:** allgemeine Kriterien für erhebliche Sicherheitsvorfälle (u. a. direkter finanzieller Verlust über 500 000 EUR oder 5 % des Vorjahresumsatzes, je nachdem, welcher Wert niedriger ist; Tod, schwere Gesundheitsschäden); wiederholte Vorfälle: mindestens zweimal innerhalb von sechs Monaten mit gleicher Ursache.
- **Art. 5–14:** Schwellen je Anbieterart, z. B. DNS/Cloud/CDN/MSP: Totalausfall über 30 Minuten; Cloud, CDN, MSP, Marktplatz, Suchmaschine, soziales Netzwerk: mehr als 5 % der Nutzer in der Union oder mehr als 1 Mio. Nutzer; Vertrauensdienste: Ausfall über 20 Minuten, mehr als 1 % bzw. 200 000 Nutzer. Vor einer Aussage zu einer Anbieterart den Artikel öffnen.
- **Anhang:** 13 Abschnitte (u. a. 1 Sicherheitskonzept, 2 Risikomanagement, 3 Vorfallbewältigung, 4 Betriebskontinuität, 5 Lieferkette, 6 Erwerb/Entwicklung/Wartung, 7 Wirksamkeit, 8 Cyberhygiene, 9 Kryptografie, 10 Personal, 11 Zugriffskontrolle mit 11.3.2 starker Authentifizierung für privilegierte Konten und 11.7.1 MFA „soweit angemessen“, 12 Anlagenmanagement, 13 physische Sicherheit).
- **Art. 15–16:** hebt die DVO (EU) 2018/151 auf; Inkrafttreten am zwanzigsten Tag nach Veröffentlichung.
Im Tool bildet `Incident\Nis2SignificanceCriteria` die allgemeinen Kriterien aus Art. 3 ab (Verlustschwelle 500 000 EUR als anpassbarer Vorgabewert); die Schwellen je Anbieterart (Art. 5–14) sind dort nicht hinterlegt, die DVO ist kein eigener Katalog.

## FAQs

**Q: When must German companies comply with NIS2?**
A: Das NIS2UmsuCG ist seit 06.12.2025 in Kraft (BGBl. 2025 I Nr. 301); Pflichten und Fristen siehe `DORA_ABGRENZUNG.md` Abschnitt 2. Die Richtlinie selbst verlangt Anwendung der Umsetzungsvorschriften ab 18.10.2024.

**Q: How do I know if my company is in scope?**
A: Check sector (Annex I or II) + size threshold (≥50 employees OR ≥€10M turnover).

**Q: Can I be ISO 27001 certified and still need NIS2 compliance?**
A: Yes. ISO 27001 covers ~80% of NIS2 requirements, but NIS2-specific items (reporting, registration, management liability) still apply.

**Q: What happens if I don't comply?**
A: Penalties up to €10M or 2% of turnover for essential entities, €7M or 1.4% for important entities. Management can be held personally liable.

**Q: Do I need to report all incidents?**
A: No, only "significant" incidents as defined in Article 23(3) criteria.

**Q: How does NIS2 relate to DORA?**
A: DORA gilt für Finanzunternehmen als sektorspezifischer Rechtsakt im Sinne von NIS-2 Art. 4 (DORA Art. 1 Abs. 2); sind dessen Anforderungen gleichwertig, finden die NIS-2-Bestimmungen keine Anwendung (Erwägungsgrund 28).

## Updates Log

- **November 13, 2025**: NIS2UmsuCG adopted by Bundestag
- **July 30, 2025**: Federal Cabinet adopted NIS2UmsuCG bill
- **February 2025**: Early Federal elections - legislative reset
- **October 17, 2024**: EU transposition deadline (Germany missed)
- **January 16, 2023**: NIS2 Directive entered into force
- **December 14, 2022**: NIS2 Directive adopted