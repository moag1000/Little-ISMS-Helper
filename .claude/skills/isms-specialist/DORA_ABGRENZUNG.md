# DORA im Umfeld: EBA-Leitlinien, NIS-2, KRITIS/CER, BSIG — Stand 2026-12-04

**Quellenlage:** Behördenseiten (BSI, EBA) gelesen; Gesetzestexte (PDFs in `docs/compliance/rechtstexte/`, gelesen 2026-12-05): BSIG (Stand: zuletzt geändert durch Art. 2 G v. 30.11.2026, BGBl. 2026 I Nr. 364), KRITIS-Dachgesetz, BSI-KritisV (Stand Art. 3 G v. 15.05.2026) sowie DORA Art. 1(2) und NIS-2 Art. 4. Die Rechtsverordnungen nach dem KRITIS-Dachgesetz und die Anhänge der BSI-KritisV (Schwellenwerte) sind nicht gelesen. Was unten „unsicher“ oder „zu prüfen“ heißt, vor einer
Aussage gegenüber Kunden an EUR-Lex bzw. dem BGBl. nachlesen. Rechtsberatung ersetzt das nicht.

## 1. DORA ↔ NIS-2 (Lex specialis)
- **Belegt am Text (2026-12-04):** DORA Art. 1 Abs. 2: Für Finanzunternehmen, die nach nationalem Recht zur Umsetzung von NIS-2 Art. 3 als wesentlich oder wichtig ermittelt wurden, gilt DORA „für die Zwecke von Artikel 4“ der NIS-2-Richtlinie als sektorspezifischer Rechtsakt. NIS-2 Art. 4 Abs. 1: Sind dessen Anforderungen an Risikomanagement oder Meldung in ihrer Wirkung mindestens gleichwertig, finden die einschlägigen NIS-2-Bestimmungen inklusive Aufsicht und Durchsetzung (Kapitel VII) keine Anwendung; Abs. 2 nennt die Gleichwertigkeitskriterien (Art. 21 Abs. 1–2 bzw. Art. 23 Abs. 1–6). Das Wort „lex specialis“ steht nicht im Text; die Wirkung ist die Nichtanwendung der gleichwertig geregelten NIS-2-Pflichten. Wo DORA gilt, gehen ihre IKT-Risiko-, Melde- und Testpflichten vor. Das Tool bildet das mit `dora_to_nis2_lex-specialis_v2.0`
  und `decomp_nis2_dora_lexspecialis` ab; Doppelerfassung vermeiden: eine Fundstelle, zwei Normbezüge (Datenwiederverwendung).
- BSI (KRITIS-Seite, 06/2026): Einige KRITIS-Betreiber sind von der Melde- und Nachweispflicht nach BSIG ausgenommen, wenn DORA sie reguliert.
  Der Sektor „Finanzwesen“ wurde aus „Finanz- und Versicherungswesen“ herausgelöst; private Versicherungsdienstleistungen entfallen dort.
  **Am Gesetzestext belegt:** § 28 Abs. 6 Nr. 1 BSIG: Die §§ 30, 31, 32, 35, 36, 38 und 39 gelten nicht für Finanzunternehmen nach Art. 2 Abs. 2 DORA und Unternehmen, für die DORA aufgrund § 1a Abs. 2 und 2a KWG oder § 293 Abs. 5 VAG gilt; § 28 Abs. 7: § 32 gilt nicht für Betreiber kritischer Anlagen, soweit sie eine Anlage für ein solches Unternehmen betreiben. Registrierung (§ 33) und Unterrichtungspflichten sind nicht ausgenommen.
- Nicht ausgenommen sind Pflichten, die DORA nicht regelt (Registrierung beim BSI-Portal prüfen lassen, Rechtsberatung).

## 2. NIS-2 in Deutschland (NIS2UmsuCG / BSIG)
- BSIG vom 02.12.2025 (BGBl. 2025 I Nr. 301), Textnachweis ab 06.12.2025. Registrierung (§ 33 Abs. 1, am Text): spätestens drei Monate, nachdem die Einrichtung erstmals oder erneut als besonders wichtige oder wichtige Einrichtung gilt; das Verfahren legt das BSI per öffentlicher Mitteilung fest (§ 33 Abs. 6; BSI-Portal mit ELSTER-Organisationszertifikat laut BSI-Seite). Registrierungsfrist laut BSI-Seite (Stand 08/2026) bereits abgelaufen.
- Betreiber kritischer Anlagen: seit 06.01.2026 Registrierung als besonders wichtige Einrichtung möglich, spätestens drei Monate nach Feststellung;
  Nachweis für Betreiber kritischer Anlagen durch Audits, Prüfungen oder Zertifizierungen zu einem vom BSI festgelegten Zeitpunkt (frühestens drei Jahre nach erstmaliger Geltung) und danach alle drei Jahre (§ 39 Abs. 1 BSIG, am Text); KRITIS-Meldepflicht geht in der Einrichtungs-Meldepflicht auf, MIP für
  KRITIS-Meldungen übergangsweise mindestens bis 31.07.2026, „voraussichtlich bis 31.12.2026“ (Stand heute unklar).
- BSI-KritisV (am Text): zuletzt geändert durch Art. 3 Abs. 1 des Gesetzes vom 15.05.2026 (BGBl. 2026 I Nr. 148); die Überschrift wurde durch Art. 8 G v. 02.12.2025 mWv 06.12.2025 geändert. Anhänge 1–9 mit Anlagenkategorien und Schwellenwerten je Sektor, nicht im Einzelnen gelesen.
- **Meldepflichten § 32 BSIG (am Gesetzestext, wesentliche Einrichtungen und wichtige Einrichtungen):** frühe Erstmeldung unverzüglich, spätestens 24 Stunden nach Kenntniserlangung; Meldung mit Erstbewertung unverzüglich, spätestens 72 Stunden nach Kenntniserlangung; auf Ersuchen des BSI Zwischenmeldung; Abschlussmeldung spätestens einen Monat nach der 72-Stunden-Meldung (bei andauerndem Vorfall stattdessen Fortschrittsmeldung, Abschlussmeldung nach Bearbeitung). Betreiber kritischer Anlagen melden zusätzlich Anlagenart, kritische Dienstleistung und Auswirkungen (Abs. 3). Die Pflicht gilt frühestens ab Einrichtung des Meldewegs.
- **Geschäftsleitung (§ 38 BSIG, am Text):** Umsetzung und Überwachung der Risikomanagementmaßnahmen nach § 30, Haftung nach dem Gesellschaftsrecht (nach dem BSIG nur, wenn dieses keine Regelung enthält), regelmäßige Schulung.
- **Bußgelder (§ 65 BSIG, am Text):** bis 10 Mio. EUR (besonders wichtige) bzw. 7 Mio. EUR (wichtige Einrichtungen) für Verstöße gegen u. a. § 30 Abs. 1 und § 32; bei Gesamtumsatz über 500 Mio. EUR bis 2 % (besonders wichtige) bzw. 1,4 % (wichtige) des Gesamtumsatzes.
- Meldefristen laut BSI-Seite „NIS-2-Meldepflicht“ (Stand 06/2026) decken sich mit § 32 BSIG (siehe oben); Einrichtungen, die ab 06.12.2025 betroffen sind, melden vor der Registrierung über ein MIP-Formular. Konkretes Registrierungsdatum und Nachweispflichten bwE/wE: nicht gelesen. Im Tool siehe `NIS2_REFERENCE.md`.

## 3. KRITIS-Dachgesetz / CER-Richtlinie
- **Belegt am Gesetzestext (gesetze-im-internet.de, gelesen 2026-12-04 und 2026-12-05):** KRITIS-Dachgesetz vom 11.03.2026 (BGBl. 2026 I Nr. 66), Textnachweis ab 17.03.2026, geändert durch Art. 8 des Gesetzes vom 21.07.2026 (BGBl. 2026 I Nr. 221; Änderungstext nicht gelesen). Inkrafttreten Art. 11 Abs. 1: 17.03.2026; § 14 Abs. 3–5 erst 01.01.2030.
  Registrierung beim BBK über die gemeinsame Stelle von BSI und BBK innerhalb von drei Monaten nach Geltung als kritische Anlage (§ 8 Abs. 1); Änderungen nach zwei Wochen, Versorgungsgrad jährlich (§ 8 Abs. 6); Pflichten aus § 12 gelten neun Monate, aus §§ 13, 18, 20 zehn Monate nach Registrierung (§ 8 Abs. 7).
  Risikoanalyse des Betreibers bei Bedarf, mindestens alle vier Jahre (§ 12 Abs. 1); Resilienzplan (§ 13 Abs. 4), BBK-Vorlagen acht Monate nach der Rechtsverordnung (§ 13 Abs. 5); Vorfallmeldung an das BBK unverzüglich, spätestens 24 Stunden nach Kenntnis, Bericht nach einem Monat (§ 18 Abs. 1 am Text: „unverzüglich, spätestens 24 Stunden nach Kenntnis“, Bericht „spätestens einen Monat nach Kenntnis des Vorfalls“, nicht nach der Erstmeldung; Meldung über die gemeinsame Meldestelle von BSI und BBK); Nachweis durch Audits (§ 16); Zertifikate aus anderen Pflichten können dienen (§ 17). Die Rechtsverordnungen nach § 4 Abs. 3, § 5 Abs. 1, § 14 Abs. 1 (Schwellenwerte, Vorlagen) sind **nicht gelesen**.
- BSI „KRITIS aktuell“ (gelesen 2026-12-03, Seite Stand 11/2026): Eintrag vom 17.03.2026 „ist in Kraft getreten“ — deckt sich mit dem Gesetzestext. Die BSI-Seite war am 2026-12-04 nicht abrufbar.
- Grundstruktur (aus CER-Richtlinie 2022/2557, nicht aus deutschen Quellen belegt): CER regelt **physische** und organisatorische Resilienz
  kritischer Einrichtungen, NIS-2 die Cybersicherheit; Pflichten laufen parallel (Risikoanalyse, Resilienzmaßnahmen, Meldung von Störungen).
  Für Finanzunternehmen nach DORA entfallen laut CER Art. 8 die CER-Resilienzpflichten für Banken/Finanzmarktinfrastruktur im Wesentlichen — **zu prüfen**.
- Im Tool: BCM-Modul (ISO 22301), Standorte/physische Zutrittskontrolle, `kritis-energie`-Preset. Ein KRITIS-Dachgesetz-Wizard existiert nicht;
  Paketvorschlag erst nach geklärter Rechtslage.

## 4. EBA-Leitlinien nach DORA
| Leitlinie | Stand | Konsequenz |
|---|---|---|
| EBA Leitlinien IKT- und Sicherheitsrisikomanagement (2019, Nr. nicht auf der Seite) | Anwendungsbereich am 11.02.2025 auf nicht von DORA erfasste Punkte verkleinert („narrowed down“); Änderungs-GL „EBA GL 2025 02“, Anwendung 20.05.2025 | Für DORA-Institute DORA/RTS 2024/1774; Leitlinie nur Restpunkte. Seitentext der EBA ist veraltet („draft“), nicht maßgeblich |
| EBA Leitlinien Auslagerung (2019) | Seite zeigt „repealed“, Pressemitteilung 18.09.2026 sagt: aufgehoben erst, wenn die neuen Leitlinien anwendbar sind → **widersprüchlich, Status klären** | MaRisk AT 9 / Auslagerungen ohne IKT bleiben bis dahin relevant |
| EBA Leitlinien Drittparteien-Risikomanagement **Nicht-IKT-Dienste** (18.09.2026, intern geführt als GL/2026/09, Nummer auf EBA-Seite nicht gelesen) | final, wartet auf Übersetzung, noch nicht anwendbar; Fokus auf kritische oder wichtige Funktionen | IKT-Dienste → DORA Art. 28–30 und RoI; Nicht-IKT-Dienste → neue GL; im Tool noch nicht eigens abgebildet (Paketkandidat: Lieferantentyp „Nicht-IKT“ mit CIF-Kennzeichnung im Lieferantenregister) |
BaFin-Bezug: BAIT-Rest bis 31.12.2026, MaRisk 9. Novelle, siehe `SKILL.md` (XAIT-Abschnitt) und Memory `feedback_dora_replaces_vait_bait`.

## 5. Entscheidungshilfe „Welche Pflicht gilt?“
1. Finanzunternehmen im DORA-Scope? → DORA (IKT-Risiko, Vorfälle, Tests, Drittparteien); NIS-2 nur für DORA-fremde Pflichten.
2. Betreiber kritischer Anlage nach BSI-KritisV? → BSIG §§ 30/31/39 (3-Jahres-Nachweis); ausgenommen sind DORA-regulierte Finanzunternehmen (§ 28 Abs. 6 BSIG); CER-Pflichten separat prüfen.
3. Sonst besonders wichtige/wichtige Einrichtung? → BSIG, Registrierung/Meldung beim BSI.
4. Nicht-IKT-Dienstleister einer Bank? → EBA-Leitlinien Drittparteien (nach Anwendbarkeit), MaRisk AT 9.
5. Immer: ISO 27001 als gemeinsame Grundlage, Mapping-Hub für Doppelabdeckung.
