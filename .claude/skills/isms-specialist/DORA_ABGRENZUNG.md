# DORA im Umfeld: EBA-Leitlinien, NIS-2, KRITIS/CER, BSIG — Stand 2026-12-04

**Quellenlage:** Behördenseiten (BSI, EBA) gelesen; Gesetzestext für das KRITIS-Dachgesetz (Abschnitt 3) sowie DORA Art. 1(2) und NIS-2 Art. 4 (Abschnitt 1, PDFs in `docs/compliance/rechtstexte/`); BSIG und übrige EU-Texte nicht. Was unten „unsicher“ oder „zu prüfen“ heißt, vor einer
Aussage gegenüber Kunden an EUR-Lex bzw. dem BGBl. nachlesen. Rechtsberatung ersetzt das nicht.

## 1. DORA ↔ NIS-2 (Lex specialis)
- **Belegt am Text (2026-12-04):** DORA Art. 1 Abs. 2: Für Finanzunternehmen, die nach nationalem Recht zur Umsetzung von NIS-2 Art. 3 als wesentlich oder wichtig ermittelt wurden, gilt DORA „für die Zwecke von Artikel 4“ der NIS-2-Richtlinie als sektorspezifischer Rechtsakt. NIS-2 Art. 4 Abs. 1: Sind dessen Anforderungen an Risikomanagement oder Meldung in ihrer Wirkung mindestens gleichwertig, finden die einschlägigen NIS-2-Bestimmungen inklusive Aufsicht und Durchsetzung (Kapitel VII) keine Anwendung; Abs. 2 nennt die Gleichwertigkeitskriterien (Art. 21 Abs. 1–2 bzw. Art. 23 Abs. 1–6). Das Wort „lex specialis“ steht nicht im Text; die Wirkung ist die Nichtanwendung der gleichwertig geregelten NIS-2-Pflichten. Wo DORA gilt, gehen ihre IKT-Risiko-, Melde- und Testpflichten vor. Das Tool bildet das mit `dora_to_nis2_lex-specialis_v2.0`
  und `decomp_nis2_dora_lexspecialis` ab; Doppelerfassung vermeiden: eine Fundstelle, zwei Normbezüge (Datenwiederverwendung).
- BSI (KRITIS-Seite, 06/2026): Einige KRITIS-Betreiber sind von der Melde- und Nachweispflicht nach BSIG ausgenommen, wenn DORA sie reguliert.
  Der Sektor „Finanzwesen“ wurde aus „Finanz- und Versicherungswesen“ herausgelöst; private Versicherungsdienstleistungen entfallen dort.
  Genaue Paragrafen der Ausnahme (§ 28/§ 30 BSIG): unsicher, nicht gelesen. BSI-Infopaket „#nis2know: DORA und NIS-2“ ist die Primärstelle.
- Nicht ausgenommen sind Pflichten, die DORA nicht regelt (Registrierung beim BSI-Portal prüfen lassen, Rechtsberatung).

## 2. NIS-2 in Deutschland (NIS2UmsuCG / BSIG)
- Gesetz verkündet BGBl. 2025 I Nr. 301 (Verweis der BSI-Seite; Text nicht gelesen). Registrierung beim BSI-Portal (ELSTER-Organisationszertifikat, dann Portal;
  § 33 Abs. 6 BSIG): „Die gesetzliche Registrierungsfrist ist bereits abgelaufen“ (BSI, Stand 08/2026; konkretes Datum nicht gelesen).
- Betreiber kritischer Anlagen: seit 06.01.2026 Registrierung als besonders wichtige Einrichtung möglich, spätestens drei Monate nach Feststellung;
  Nachweiszyklus für kritische Anlagen drei statt zwei Jahre (§ 39 BSIG); KRITIS-Meldepflicht geht in der Einrichtungs-Meldepflicht auf, MIP für
  KRITIS-Meldungen übergangsweise mindestens bis 31.07.2026, „voraussichtlich bis 31.12.2026“ (Stand heute unklar).
- BSI-KritisV zuletzt geändert durch Art. 8 des Gesetzes vom 02.12.2025.
- Meldefristen (BSI-Seite „NIS-2-Meldepflicht“, Stand 06/2026, gelesen): Frühwarnung innerhalb 24 Stunden nach Kenntnis, Folgemeldung 72 Stunden, Abschlussmeldung spätestens nach einem Monat; Einrichtungen, die ab 06.12.2025 betroffen sind, melden vor der Registrierung über ein MIP-Formular. Konkretes Registrierungsdatum und Nachweispflichten bwE/wE: nicht gelesen. Im Tool siehe `NIS2_REFERENCE.md`.

## 3. KRITIS-Dachgesetz / CER-Richtlinie
- **Belegt am Gesetzestext (gesetze-im-internet.de, gelesen 2026-12-04):** KRITIS-Dachgesetz vom 11.03.2026 (BGBl. 2026 I Nr. 66), Textnachweis ab 17.03.2026, geändert durch Art. 8 des Gesetzes vom 21.07.2026 (BGBl. 2026 I Nr. 221; Änderungstext nicht gelesen). Inkrafttreten Art. 11 Abs. 1: 17.03.2026; § 14 Abs. 3–5 erst 01.01.2030.
  Registrierung beim BBK über die gemeinsame Stelle von BSI und BBK innerhalb von drei Monaten nach Geltung als kritische Anlage (§ 8 Abs. 1); Änderungen nach zwei Wochen, Versorgungsgrad jährlich (§ 8 Abs. 6); Pflichten aus § 12 gelten neun Monate, aus §§ 13, 18, 20 zehn Monate nach Registrierung (§ 8 Abs. 7).
  Risikoanalyse des Betreibers bei Bedarf, mindestens alle vier Jahre (§ 12 Abs. 1); Resilienzplan (§ 13 Abs. 4), BBK-Vorlagen acht Monate nach der Rechtsverordnung (§ 13 Abs. 5); Vorfallmeldung an das BBK unverzüglich, spätestens 24 Stunden nach Kenntnis, Bericht nach einem Monat (§ 18 Abs. 1; Bezugspunkt der Kenntnis im Wortlaut unklar); Nachweis durch Audits (§ 16); Zertifikate aus anderen Pflichten können dienen (§ 17). Die Rechtsverordnungen nach § 4 Abs. 3, § 5 Abs. 1, § 14 Abs. 1 (Schwellenwerte, Vorlagen) sind **nicht gelesen**.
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
2. Betreiber kritischer Anlage nach BSI-KritisV? → BSIG §§ 30/31/39 (3-Jahres-Nachweis), außer DORA-regulierte Sektoren; CER-Pflichten separat prüfen.
3. Sonst besonders wichtige/wichtige Einrichtung? → BSIG, Registrierung/Meldung beim BSI.
4. Nicht-IKT-Dienstleister einer Bank? → EBA-Leitlinien Drittparteien (nach Anwendbarkeit), MaRisk AT 9.
5. Immer: ISO 27001 als gemeinsame Grundlage, Mapping-Hub für Doppelabdeckung.
