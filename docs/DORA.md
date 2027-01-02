# DORA — Digital Operational Resilience Act (EU) 2022/2554

Gilt fuer das Modul `nis2_dora` (Aktivierungskey in `config/modules.yaml`).

> **Hinweis:** VAIT, BAIT, KAIT und ZAIT sind seit dem 17. Januar 2025 durch DORA
> als sektorale Aufsichtsvorschriften abgeloest. Das Tool implementiert keine
> separaten VAIT/BAIT/KAIT/ZAIT-Wizards. Fuer Finanzinstitute unter BaFin-Aufsicht
> gilt DORA als lex specialis.

---

## 1. Ueberblick

DORA (Verordnung (EU) 2022/2554, gueltig ab 17. Januar 2025) staerkt die digitale
operationelle Resilienz des EU-Finanzsektors. Das Tool implementiert DORA auf zwei Ebenen:

- **Level 1:** DORA-Verordnung (Art. 1–64) — Kernanforderungen
- **Level 2:** Technische Regulierungsstandards (RTS) und Durchfuehrungsstandards (ITS)
  der ESAs (EBA, EIOPA, ESMA) — 131 granulare Anforderungen

---

## 2. Catalogue-Laden (Commands)

```bash
# DORA Level-1 Kernanforderungen
php bin/console app:load-dora-requirements

# DORA Level-1 vollstaendiger Katalog (inkl. Anhang)
php bin/console app:load-dora-full

# DORA Level-2 RTS/ITS/CIR-Katalog (131 Anforderungen)
php bin/console app:load-dora-rts-its-full

# Seed DORA ↔ ISO 27001:2022 Mappings
php bin/console app:seed-dora-iso27001-mappings

# Seed DORA Policy-Templates
php bin/console app:policy-wizard:seed-dora
```

---

## 3. DORA Level-2 RTS/ITS Katalog

Datei: `src/Command/LoadDoraRtsItsFullCommand.php`

### 3.1 Identifier-Schema

Die Zahl hinter `Art.` ist der Artikel des Rechtsakts selbst (am Rechtsakt gelesen: EUR-Lex bzw. Amt für Veröffentlichungen, 2026-12-04). Verbindliche Tabelle der
Rechtsaktnummern: `config/dora_level2_acts.yaml`, geprüft von `DoraLevel2CatalogueConsistencyTest`.

| Praefx | Regelwerk | Quelle | Artikel geprüft |
|---|---|---|---|
| `RTS-ICT-RMF-Art.X` | RTS ICT-Risikomanagement (Art. 15 DORA) | CDR (EU) 2024/1774 | ja, Art. 1–27 |
| `RTS-ICT-RMF-SIMPL-Art.X` | vereinfachtes ICT-RMF (Art. 16 DORA), Titel III, Art. 28–41 | CDR (EU) 2024/1774 | ja, Art. 28–41 |
| `RTS-INC-CLASS-Art.X` | Klassifizierung von Vorfällen, Schwellen | CDR (EU) 2024/1772 | ja |
| `RTS-INC-REPORT-Art.X` | Meldeinhalt, Fristen, freiwillige Meldung | CDR (EU) 2025/301 | ja |
| `ITS-INC-REPORT-Art.X` | Meldeformulare und -vorlagen | CIR (EU) 2025/302 | ja |
| `ITS-Register-B_XX.YY`, `ITS-Register-Art.X` | Register-Vorlagen B_01.01 … B_99.01 und Art. 2, 3, 6 | CIR (EU) 2024/2956 | ja |
| `RTS-Subcontracting-Art.X` | Unterauftragsvergabe (Art. 30 Abs. 5) | CDR (EU) 2025/532 | ja |
| `RTS-TLPT-Art.X` | Threat-Led Penetration Testing (Art. 26 Abs. 11) | CDR (EU) 2025/1190 | ja, Art. 1–17 |
| `RTS-Oversight-Art.X` | Bedingungen der Überwachung (Art. 41) | CDR (EU) 2025/295 | ja |
| `RTS-TPP-Policy-Art.X` | Vertragspolitik IKT-Drittdienste (Art. 28 Abs. 10) | CDR (EU) 2024/1773 | ja |
| `RTS-CTPP-Crit-Art.X` | Kriterien kritische Drittdienstleister (Art. 31) | CDR (EU) 2024/1502 | ja, Art. 1–7 |
| `CDR-Oversight-Fees-Art.X` | Überwachungsgebühren (Art. 43 Abs. 2) | CDR (EU) 2024/1505 | ja |

Alle zwölf Rechtsakte der Tabelle sind am Primärtext gelesen. CDR (EU) 2025/420 (Zusammensetzung des gemeinsamen
Untersuchungsteams, Art. 41 Abs. 2) richtet sich nur an die Behörden und hat keine Katalogzeilen. 2024/1774 ist vollständig gelesen
(Art. 1–41, Art. 42 Inkrafttreten; der Katalog führt Art. 42 nicht). Frühere
Nummern (erfundene oder aus Entwürfen übernommene Artikel) setzen die Migrationen `Version20261204010000_DoraLevel2ArticleNumbers`
(Welle 1) und `Version20261204020000_DoraLevel2ArticleNumbersWave2` (2024/1774, 2025/1190, 2024/1502, 2024/2956)
in place um; Einzelheiten und Betreiberhinweise in `UPGRADE.md`.

### 3.2 Wichtige Quellen

- CDR (EU) 2024/1774 — RTS ICT-Risikomanagement-Tools, -Methoden, -Prozesse, -Richtlinien (Art. 15, 16 Abs. 3 DORA)
- CDR (EU) 2024/1772 — RTS Klassifizierung ICT-bezogener Vorfälle (Art. 18 Abs. 4 DORA)
- CDR (EU) 2025/301 — RTS Inhalt und Fristen der Vorfallmeldungen (Art. 20 Buchst. a DORA)
- CIR (EU) 2025/302 — ITS Meldeformulare und -templates (Art. 20 Buchst. b DORA)
- CIR (EU) 2024/2956 — ITS Register of Information (Art. 28 Abs. 9 DORA)
- CDR (EU) 2025/532 — RTS Unterauftragsvergabe (Art. 30 Abs. 5 DORA)

---

## 4. ICT-Incident-Felder an `Incident` (Art. 17–19 DORA)

Datei: `src/Entity/Incident.php`

Alle Felder sind hinter dem Modul `nis2_dora` gesperrt (T31.2.2).

### 4.1 Klassifizierungs-Felder (Art. 18 DORA)

| Feld | Typ | Norm-Referenz |
|---|---|---|
| `ictIncidentClassification` | ?string | Art. 18 (Klassifizierung `major_ict_incident` / `significant_cyber_threat`) |
| `clientsAffected`, `clientsAffectedFinancialVolume` | ?int / ?decimal | Art. 18 Abs. 1 lit. a (Betroffene Kunden) |
| `reputationalImpact` | ?int 1–5 | Art. 18 Abs. 1 lit. b (Reputationsschaden) |
| `criticalServicesAffected` | BusinessProcess[] | Art. 18 Abs. 1 lit. c/e (kritische Dienste) |
| `crossBorderImpact` | bool | Art. 18 Abs. 1 lit. d (Geografische Ausbreitung) |
| `dataLossOccurred`, `dataLeakageOccurred` | bool | Art. 18 Abs. 1 lit. e (Datenverlust) |
| `estimatedFinancialImpact` | ?decimal | Art. 18 Abs. 1 lit. f (Wirtschaftlicher Schaden EUR) — dasselbe Feld wie bei NIS-2 |

Die frühere zweite Feldreihe (`doraClassification`, `doraClientsImpacted`, …,
`economicImpact`) war nie in einem Formular; sie ist entfernt, vorhandene Werte
sind in die Felder oben übernommen (Migration `Version20261107160000`).

Für die Einordnung nach der Delegierten Verordnung (EU) 2024/1772 kommen zehn optionale Felder hinzu
(`src/Entity/Trait/IncidentDoraImpactTrait.php`): vier Anteile in Prozent (Kunden, Gegenparteien, Anzahl und Wert der
Transaktionen), vier Ja/Nein-Angaben (kritische Funktionen betroffen, unbefugter Zugriff erfolgreich, relevante Kunden
betroffen, Reaktion der Öffentlichkeit oder von Kunden), die Ausfallzeit in Minuten und die Zahl der betroffenen
Mitgliedstaaten. Ein leeres Feld heißt „nicht erfasst“, nicht „nein“.

### 4.1a „Einordnung als schwerer IKT-Vorfall (Vorschlag)“

Die Vorfallseite zeigt für Organisationen mit DORA-Kategorie, ob die erfassten Angaben die Schwelle zum schweren
Vorfall erreichen. Sichtbar ist der Abschnitt für Manager und für die Verantwortlichen des Vorfalls. **Es ist nur ein
Vorschlag:** Die Einstufung selbst setzt ein Mensch im Feld „ICT-Incident-Klassifizierung (DORA Art. 18)“,
und erst sie löst bei Finanzunternehmen die Meldefristen aus Abschnitt 4.2 aus.

Die Regel steht in `DoraMajorIncidentSuggester` (Art. 8 Abs. 1): Kritische Dienste sind betroffen **und** entweder gab es
einen erfolgreichen unbefugten Zugriff oder mindestens zwei weitere Schwellen sind überschritten.

| Kriterium | Schwelle | Artikel |
|---|---|---|
| Anteil betroffener Kunden | über 10 % | 9 Abs. 1 a |
| Zahl betroffener Kunden | über 100.000 | 9 Abs. 1 b |
| Anteil betroffener Gegenparteien | über 30 % | 9 Abs. 1 c |
| Anteil an Zahl oder Wert der Transaktionen | jeweils über 10 % | 9 Abs. 1 d, e |
| Relevante Kunden oder Gegenparteien | ja | 9 Abs. 1 f |
| Reaktion der Öffentlichkeit oder von Kunden | ja | 9 Abs. 2 |
| Dauer | über 24 Stunden | 9 Abs. 3 a |
| Ausfallzeit | über 2 Stunden | 9 Abs. 3 b |
| Betroffene Mitgliedstaaten | mindestens 2 | 9 Abs. 4 |
| Datenverlust oder Datenabfluss | erfasst | 9 Abs. 5 a |
| Kosten und Verluste | über 100.000 EUR | 9 Abs. 6 |

Jedes Kriterium ist erfüllt, nicht erfüllt oder „nicht bewertbar“. „Spricht für einen schweren Vorfall“ erscheint nur, wenn
die erfassten Angaben allein reichen; „Spricht gegen einen schweren Vorfall“ nur, wenn auch die offenen Angaben die Regel
nicht mehr erfüllen könnten. Sonst bleibt das Ergebnis offen. Wiederkehrende Vorfälle (Art. 8 Abs. 2) werden als Hinweis genannt, nicht berechnet; das prüft die berechtigte Person.

### 4.2 Melde-Fristen (Art. 19 DORA)

| Meldung | Frist | „gemeldet“-Feld |
|---|---|---|
| Erstmeldung | 4 h nach Einstufung als schwerwiegend, spätestens 24 h nach Kenntnis; Einstufung erst nach 24 h: 4 h ab Einstufung (RTS 2025/301 Art. 5 Abs. 1 a, Abs. 2) | `initialReportSubmittedAt` |
| Zwischenbericht | 72 h nach der Erstmeldung | `intermediateReportSubmittedAt` |
| Abschlussbericht | 1 Monat nach dem Zwischenbericht | `doraFinalReportSubmittedAt` |

Die Fristen berechnet `ReportingPlanner` (siehe `docs/NIS2.md` Abschnitt 10),
nur für Finanzunternehmen (`doraEntityCategory = financial_entity`) und
Vorfälle mit Klassifizierung „schwerwiegend“. Die Vorfallseite zeigt sie unter
„DORA-Meldungen“ mit „Als gemeldet markieren“.

Den Zeitpunkt der Einstufung (`doraMajorClassifiedAt`) hält das Speichern fest, das
die Klassifizierung auf „schwerwiegend“ setzt (`DoraMajorClassificationStamper`, jeder
Schreibweg); wird die Einstufung zurückgenommen, entfällt er. Lag die Einstufung
früher als ihr Eintrag, tragen Manager oder Verantwortliche den früheren Zeitpunkt
unter „DORA-Meldungen“ mit Grund nach (Audit-Log). Ohne Zeitpunkt (Vorfälle von vor
S44) gilt die Höchstfrist 24 h nach Erkennung.

Aktualisierte Zwischenmeldungen (Art. 5 Abs. 1 b) trägt „Aktualisierte Zwischenmeldung
übermittelt“ unter dem Zwischenbericht ein (wiederholbar, nicht vor dem Zwischenbericht,
Rückdatierung mit Portal-Referenz wie bei jeder Meldung, Feld `doraIntermediateUpdatedAt`);
der Abschlussbericht ist einen Monat nach der letzten fällig (Art. 5 Abs. 1 c).

Nicht abgebildet: die Verschiebung auf 12 Uhr des nächsten Arbeitstags bei Wochenende oder
Feiertag (Art. 5 Abs. 4, nicht für Kreditinstitute, zentrale Gegenparteien, Handelsplätze
u. a., Abs. 5). Dafür bräuchte das Tool den Feiertagskalender des Mitgliedstaats und die Art
des Finanzunternehmens; es zeigt die frühere, gesetzliche Grundfrist.

Gegenueber NIS2: DORA Art. 19 Abs. 4 lit. a (4h) ist scharfer als NIS2 Art. 23 (24h).
Bei Ueberschneidung gilt DORA als lex specialis gemaess Art. 4 Abs. 1 NIS2-RL.

---

## 5. Workflow — Incident Response (High/Critical)

Out-of-the-Box-Workflow, generiert ueber:

```bash
php bin/console app:generate-regulatory-workflows --workflow=incident-high
```

Normative Grundlage: DORA Art. 17–19, ISO 27001:2022 Kl. 6.1/8.1.

**6 Schritte:**

| Schritt | Verantwortlich | DORA-Referenz |
|---|---|---|
| 1. CISO-Response | CISO | Art. 17 Abs. 1 |
| 2. ICT-Klassifizierung | CISO + IT | Art. 18 |
| 3. Erstmeldung Aufsicht | CISO/DPO | Art. 19 Abs. 4 lit. a (4h) |
| 4. Eindaemmung + Analyse | IT + CISO | Art. 17 Abs. 3 |
| 5. Zwischenmeldung | CISO | Art. 19 Abs. 4 lit. b (24h) |
| 6. Post-Incident-Review | CISO + Management | Art. 17 Abs. 7 + Schlussmeldung 1M |

---

## 6. Cross-Mapping DORA ↔ NIS2

Norm-Grundlage: Art. 4 Abs. 1 NIS2-RL (Richtlinie (EU) 2022/2555) — DORA als lex specialis.

Finanzunternehmen im Sinne des DORA, die gleichzeitig als wesentliche oder wichtige
Einrichtungen nach NIS2 gelten, erfuellen NIS2-Pflichten durch DORA-Konformitaet
(sofern Anforderungen mindestens gleichwertig).

| NIS2 Art. | DORA Aequivalent | Bemerkung |
|---|---|---|
| Art. 21 Abs. 2 lit. a (Policies) | Art. 5–16 (ICT-RMF) | DORA detaillierter |
| Art. 21 Abs. 2 lit. b (Incident Handling) | Art. 17–23 | DORA-Fristen schaerfer |
| Art. 21 Abs. 2 lit. c (BCM) | Art. 11–12 | DORA: RCBC + DR |
| Art. 21 Abs. 2 lit. d (Supply Chain) | Art. 28–44 | DORA: Third-Party-Risk-Framework |
| Art. 21 Abs. 2 lit. e (Security in Acquisition) | Art. 9 | Konnex |
| Art. 21 Abs. 2 lit. h (Krypto) | Art. 9 Abs. 2 | Konnex |
| Art. 23 (Meldepflicht) | Art. 19–20 | DORA-Fristen: 4h/24h/1M |

---

## 7. Cross-Mapping DORA ↔ ISO 42001 v2

DORA adressiert KI-Systeme im Kontext des ICT-Risikomanagements implizit.
ISO/IEC 42001:2023 liefert das KI-Managementsystem-Rahmenwerk.

| DORA | ISO 42001 | Thema |
|---|---|---|
| Art. 6 (ICT-Risikorahmen) | Kl. 6.1.2 (AI Risk Assessment) | KI als ICT-Asset im Risikorahmen |
| Art. 8 (ICT-Schutz) | Annex A 6.1 (AI System Impact Assessment) | Schutz KI-Inferenz-Infrastruktur |
| Art. 9 (Erkennung) | Annex A 8.4 (Monitoring of AI systems) | KI-Verhaltensmonitoring |
| Art. 28 (Third-Party) | Annex A 5.3 (AI Supply Chain) | KI-Zulieferer und Modell-Anbieter |

Implementierung: `src/Command/LoadIso42001FullCommand.php`, `src/Entity/Asset.php`
(Felder `aiAgentType`, `aiRiskLevel`, `aiActClassification`).

---

## 8. Policy-Templates (DORA)

Generiert ueber `src/Command/SeedDoraPolicyTemplatesCommand.php`.

---

## 9. Register of Information Export

DORA Art. 28 Abs. 3 lit. a verlangt ein Register der IKT-Drittdienstleister. Es gibt einen Einreichungsweg:
der xBRL-CSV-Paket-Export unter `/authority/dora-roi`. Der frühere XBRL-XML-Export und der 19-Spalten-CSV-Export des Lieferantenbereichs sind entfallen (sie folgten den Vorlagen der Durchführungsverordnung nicht); die Seite zeigt vor dem Download, was noch fehlt, und verlinkt jede Lücke auf die Stelle, an der sie gepflegt wird. Es gibt keinen zweiten Exportweg mehr. Auch der Befehl `app:import-dora-register` ist entfallen: Lieferantenstammdaten mit LEI, Land, NACE-Code, Kritikalität, Austauschbarkeit, Verarbeitungsorten und Ausstiegsplan importiert die Sammel-Import-Seite (Vorschau vor dem Schreiben); Verträge und Unterauftragnehmer werden im Lieferantenformular gepflegt.

### 9.1 xBRL-CSV-Paket (Einreichungsformat)

`DoraRoiCsvExporter` erzeugt das ZIP nach den Regeln der EBA und den Vorlagen der Durchführungsverordnung
(EU) 2024/2956: Stand 31.12. des Vorjahres (`DoraRoiReferenceDate`), Dateiname und Wurzelordner nach ESA-Schema,
`FilingIndicators.csv` mit `true` für jede Vorlage, Spaltenköpfe und Auswahlwerte aus `config/dora_roi/` (EBA-Taxonomie 4.4.2,
Modul DORA 1.1.0; für den Zyklus 2027 sieht die BaFin keine Taxonomie-Änderung vor, Fundstelle im Skill). Gefüllt: B_01.01, B_01.02 (Art des Unternehmens, Bilanzsumme und Behörde aus den Organisationseinstellungen, Hierarchie „gehört keiner Gruppe an“), B_05.01, B_06.01 (Funktionen aus Geschäftsprozessen), B_02.01, B_02.02, B_03.01, B_03.02, B_04.01, B_05.02, B_07.01 (Vertrag, Lieferkette und Bewertung am Lieferanten, siehe unten); B_01.03, B_02.03, B_03.03 und
B_99.01 (Zweigstellen, gruppeninterne Verträge, Begriffe) stehen leer mit ihren Spalten. Lücken meldet `gaps()`. Belege und Ablehnungsklassen:
`.claude/skills/isms-specialist/DORA_REGISTER_EXPORT.md`.

**Frist und Einreichung:** Das Register wird einmal im Jahr in dem Fenster eingereicht, das die Aufsicht nennt (BaFin 2026: 9. bis 30. März), mit dem Stand 31.12. des Vorjahres. Im Pflichtenkalender fällt die Pflicht „DORA-Informationsregister aktualisieren“ auf den 30. März (`RecurringDutyCatalog::ANCHORS`, Manager ändern das Datum, wenn die Aufsicht ein anderes Fenster nennt). „Als eingereicht markieren“ auf der Registerseite erledigt die Pflicht (Bestätigungsnummer als Vermerk) und setzt die nächste auf den 30. März des Folgejahres. Das Paket selbst ist nicht mit dem Prüfwerkzeug der Aufsicht geprüft (Abschnitt „Nicht belegt“ unten).

**Funktionen (B_06.01):** Ein Geschäftsprozess wird zur Funktion, wenn „Funktion im DORA-Informationsregister“ gesetzt ist
(Abschnitt „DORA-Funktion“ im Prozessformular, nur für Organisationen mit DORA-Kategorie). Name, RTO und RPO (Stunden, unter einer Stunde
zählt als 1) kommen aus dem Prozess; neu sind nur die zugelassene Tätigkeit, kritisch/wichtig, Begründung (höchstens 300 Zeichen), Datum der
letzten Bewertung und Folgen eines Ausfalls. Die Funktions-ID ist „F“ plus Prozessnummer. Ein nicht bewertetes Feld bleibt leer und erscheint als
Lücke (`missing_function_*`), es wird nie als „Nein“ geschrieben.

**Verträge (B_02.01 bis B_04.01):** Die Verträge stehen am Lieferanten (Liste „DORA-Register: Vertrag“, nur Organisationen mit
DORA-Kategorie, beliebig viele je Dienstleister, Tabelle `supplier_dora_contract`): Kennnummer, Beginn und Ende (leer = unbefristet →
`9999-12-31`), Art, Dienstleistungsart (Anhang III), Kosten, Fristen, Länder, Datenspeicherung, Sensibilität, Abhängigkeit, Bewertung (B_07.01)
und die unterstützten Funktionen. Die Kennnummer ist der Schlüssel aller Vertragsvorlagen; die Unterauftragnehmerkette (B_05.02) gehört dem
Dienstleister und wird je Vertrag mit dessen Dienstart geschrieben. Unterzeichnendes und nutzendes Unternehmen sind die Organisation selbst,
B_03.01, B_03.02 und B_04.01 entstehen ohne eigene Eingabe. Hat ein Dienstleister keinen Vertrag, steht das als Lücke. Die Pflichtfelder bei kritischen oder wichtigen
Funktionen (Fristen, Länder, Abhängigkeit, Speicherung) meldet der Export nur dann als Lücke, wenn eine unterstützte Funktion so bewertet ist.
Ein Vertrag, der vor dem Stand endete, gehört nicht ins Register (EBA-Fragen und Antworten vom 28.03.2025, Nr. 52) und wird übersprungen; ein Kündigungsgrund wird nicht erfasst, B_02.02.0090 bleibt leer. Die Unterauftragnehmerkette wird nur für Dienste geschrieben, die eine kritische oder wichtige Funktion tragen (dort Nr. 70, 79, 110).

**Lieferkette (B_05.02) und Bewertung (B_07.01):** Die Kette ist die Liste der Unterauftragnehmer am Lieferanten (Rang = Stufe, Empfänger = übergeordneter
Unterauftragnehmer oder der direkte Dienstleister); ohne LEI kann ein Unterauftragnehmer nicht geschrieben werden und steht als Lücke. Die Art der
Dienstleistung der Kette ist die des Vertrags. B_07.01 entsteht nur für Verträge, die eine als kritisch oder wichtig bewertete Funktion tragen.
Letzte Prüfung und Ausstiegsplan sind die vorhandenen Lieferantendaten; die Auswirkung eines Ausfalls ist die höchste an den unterstützten
Funktionen bewertete. Die frühere Einstufung „einfach/mittel/schwer“ der Substituierbarkeit gilt nur für „einfach“ und „mittel“; „schwer“ lässt
sich nicht auf einen Listenwert abbilden (nicht substituierbar oder äußerst kompliziert) und verlangt die Auswahl.


**Gemessen (2026-12-26):** Ein vollständiger Testdatensatz wurde als Paket erzeugt und gegen 181 Prüfungen aus den technischen Prüfungen der EBA (Dateinamen, Kopfzeilen, Pflichtfelder, Schlüssel eindeutig und nie leer, Fremdschlüssel zwischen den Vorlagen aus `config/dora_roi/keys.csv`, Auswahllisten) und das Beispielpaket der EBA (ältere DPM-Fassung 3.5) gehalten. Dabei gefunden und behoben: Apostroph vor `-3` in `parameters.csv`, fehlende Unterauftragnehmer in B_05.01, leere Schlüsselspalten (B_04.01.0040, B_02.02.0130/0150/0160, B_05.02.0060, B_02.01.0030), leere Link-Spalte in B_03.01, B_01.02.0060 ohne Mutter, keine Prüfziffer der LEI (jetzt Lücke `invalid_lei`). **Nicht belegt, nur die Aufsicht bestätigt:** ob die Fassung wirklich angenommen wird (die BaFin nennt für 2027 keine Taxonomie-Änderung, eine Prüfung mit dem Werkzeug der Aufsicht fehlt); ob der von der EBA-FAQ vorgeschriebene Text „Not applicable“ in B_02.01.0030 die Fremdschlüsselprüfung besteht (formal schlägt sie in unserer Prüfung an); ob eine LEI bei GLEIF existiert; die Annahme der Link-Zeilen in B_03.01; kein Lauf mit Arelle oder dem Prüfwerkzeug der Aufsicht; B_07.01-Auswirkung (höchste Funktion) und B_05.02-Dienstart (die des Vertrags) sind unsere Auslegung.

### 9.4 LEI-Verwaltung

Tenant-LEI wird in `TenantType` als Pflichtfeld fuer DORA-obligated Tenants gefuehrt:

- Validierung: `/^[A-Z0-9]{18}\d{2}$/` (ISO 17442)
- Speicherung: `tenant.lei_code` (VARCHAR 20 NULL)
- Beispiel: `529900T8BM49AURSDO55`
- Bezugsquelle: jeder GLEIF-akkreditierte LOU (Local Operating Unit)

Supplier-LEI: identisches Format, gespeichert in `supplier.lei_code`. Beide Felder
sind nullable; ein Dienstleister ohne LEI bleibt im Paket aus und steht als Lücke auf der Seite.

---

## 10. Compliance-Wizard

Route: `/{locale}/compliance-wizard/dora`

Datei: `src/Service/ComplianceWizard/Check/PolicyWizard/Dora/`

Durchgefuehrte Checks:

| Check-Klasse | DORA-Referenz |
|---|---|
| `DoraIctRiskFrameworkPresentCheck` | Art. 5–16 |
| `DoraThirdPartyRegisterMaintainedCheck` | Art. 28 Abs. 3 |
| `DoraValidityFromCheck` | Art. 2 (Geltungsbereich) |
| `DoraExtensionCoverageCheck` | Level-2 Abdeckung |
| `DoraTlptCadenceCheck` | Art. 26 (TLPT-Kadenz) |
| `DoraIncidentReportingDeadlinesCheck` | Art. 19 Abs. 4 |

---

## 11. Modul-Aktivierung

Admin → Module (`/admin/modules`), siehe [MODULE_AKTIVIERUNG.md](user-guide/MODULE_AKTIVIERUNG.md).

Controller-Pattern:

```php
if ($redirect = $this->checkModuleActive('nis2_dora')) return $redirect;
```

Twig:

```twig
{% if is_module_active('nis2_dora') %}
    {# DORA-Felder sichtbar #}
{% endif %}
```

---

## 12. Referenzen

| Norm | Artikel | Implementierung |
|---|---|---|
| DORA (EU) 2022/2554 | Art. 5–16 | ICT-RMF, ComplianceWizard |
| DORA | Art. 17–19 | `Incident::$ictIncidentClassification` usw. |
| DORA | Art. 18 | `Incident::$ictIncidentClassification` |
| DORA | Art. 19 Abs. 4 | `ReportingPlanner` (Erstmeldung / 72 h / 1 Monat) |
| DORA | Art. 28 Abs. 3 | `DoraRoiCsvExporter` |
| CIR (EU) 2024/1772 | Art. 18-Klassifizierung | `LoadDoraRtsItsFullCommand` |
| CIR (EU) 2024/2956 | ITS Register-Templates | `DoraRoiCsvExporter`, `DoraRoiContractTables` |
| NIS2 (EU) 2022/2555 | Art. 4 Abs. 1 | Lex-specialis-Regel |
| ISO/IEC 42001:2023 | Annex A | `Asset::$aiRiskLevel` |
