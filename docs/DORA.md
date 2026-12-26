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

DORA Art. 28 Abs. 3 lit. a verlangt ein Register der IKT-Drittdienstleister.

Zwei Export-Pfade stehen parallel zur Verfuegung:

### 9.1 XLSX/CSV/PDF (ITS-Vorlage)

```
src/Controller/DoraRegisterExportController.php
src/Service/Export/DoraRegisterOfInformationExporter.php
```

Export nach ITS-Vorlage CIR (EU) 2024/2956. Geeignet fuer manuelle Sichtung
oder Vorbereitung der Meldung.

### 9.1a xBRL-CSV-Paket (Einreichungsformat)

`DoraRoiCsvExporter` erzeugt das ZIP nach den Regeln der EBA und den Vorlagen der Durchführungsverordnung
(EU) 2024/2956: Stand 31.12. des Vorjahres (`DoraRoiReferenceDate`), Dateiname und Wurzelordner nach ESA-Schema,
`FilingIndicators.csv` mit `true` für jede Vorlage, Spaltenköpfe und Auswahlwerte aus `config/dora_roi/` (EBA-Taxonomie 4.4.2,
Modul DORA 1.1.0; Fassung für den Stand 31.12.2026 bestätigt die Aufsicht). Gefüllt: B_01.01, B_01.02 (Art des Unternehmens, Bilanzsumme und Behörde aus den Organisationseinstellungen, Hierarchie „gehört keiner Gruppe an“), B_05.01, B_06.01 (Funktionen aus Geschäftsprozessen), B_02.01, B_02.02, B_03.01, B_03.02, B_04.01, B_05.02, B_07.01 (Vertrag, Lieferkette und Bewertung am Lieferanten, siehe unten); die übrigen
Vorlagen stehen leer mit ihren Spalten, bis das Datenmodell sie trägt. Lücken meldet `gaps()`. Belege und Ablehnungsklassen:
`.claude/skills/isms-specialist/DORA_REGISTER_EXPORT.md`.

**Funktionen (B_06.01):** Ein Geschäftsprozess wird zur Funktion, wenn „Funktion im DORA-Informationsregister“ gesetzt ist
(Abschnitt „DORA-Funktion“ im Prozessformular, nur für Organisationen mit DORA-Kategorie). Name, RTO und RPO (Stunden, unter einer Stunde
zählt als 1) kommen aus dem Prozess; neu sind nur die zugelassene Tätigkeit, kritisch/wichtig, Begründung (höchstens 300 Zeichen), Datum der
letzten Bewertung und Folgen eines Ausfalls. Die Funktions-ID ist „F“ plus Prozessnummer. Ein nicht bewertetes Feld bleibt leer und erscheint als
Lücke (`missing_function_*`), es wird nie als „Nein“ geschrieben.

**Verträge (B_02.01 bis B_04.01):** Der Vertrag steht am Lieferanten (Abschnitt „DORA-Register: Vertrag“, nur Organisationen mit
DORA-Kategorie): Kennnummer, Art, Dienstleistungsart (Anhang III), Kosten, Fristen, Länder, Datenspeicherung, Sensibilität, Abhängigkeit und die
unterstützten Funktionen. Beginn und Ende sind die vorhandenen Vertragsdaten (offenes Ende → `9999-12-31`). Unterzeichnendes und nutzendes
Unternehmen sind die Organisation selbst, B_03.01, B_03.02 und B_04.01 entstehen ohne eigene Eingabe. Grenze: **ein Vertrag je Lieferant**;
mehrere Verträge desselben Dienstleisters braucht eine eigene Tabelle und ist noch nicht gebaut. Die Pflichtfelder bei kritischen oder wichtigen
Funktionen (Fristen, Länder, Abhängigkeit, Speicherung) meldet der Export nur dann als Lücke, wenn eine unterstützte Funktion so bewertet ist.

**Lieferkette (B_05.02) und Bewertung (B_07.01):** Die Kette ist die Liste der Unterauftragnehmer am Lieferanten (Rang = Stufe, Empfänger = übergeordneter
Unterauftragnehmer oder der direkte Dienstleister); ohne LEI kann ein Unterauftragnehmer nicht geschrieben werden und steht als Lücke. Die Art der
Dienstleistung der Kette ist die des Vertrags. B_07.01 entsteht nur für Verträge, die eine als kritisch oder wichtig bewertete Funktion tragen.
Letzte Prüfung und Ausstiegsplan sind die vorhandenen Lieferantendaten; die Auswirkung eines Ausfalls ist die höchste an den unterstützten
Funktionen bewertete. Die frühere Einstufung „einfach/mittel/schwer“ der Substituierbarkeit gilt nur für „einfach“ und „mittel“; „schwer“ lässt
sich nicht auf einen Listenwert abbilden (nicht substituierbar oder äußerst kompliziert) und verlangt die Auswahl.

### 9.2 XBRL (Sprint 8 + Sprint 9 — Bundesbank/BaFin-Submission)

```
src/Controller/Authority/DoraRoiController.php
src/Service/Authority/DoraRoiXbrlExporter.php
tests/Service/Authority/DoraRoiXbrlExporterTest.php
scripts/validate-dora-xbrl.sh
```

XBRL-Output nach ESA Joint RoI Taxonomy (Art. 28 Abs. 9 DORA i.V.m.
CIR (EU) 2024/2956). Wird ueber `/authority/dora-roi` ausgeloest und liefert
ein well-formed XBRL-Dokument mit den folgenden ESA-Taxonomie-Elementen:

| Element | Quelle | Sprint |
|---|---|---|
| `B_01.01.0010` (Reporting-Entity-Name) | `Tenant.legalName \|\| Tenant.name` | 8 |
| `B_01.01.0020` (Reporting-Entity-LEI) | `Tenant.leiCode` (ISO 17442) | **9 / 6b** |
| `B_01.01.0030` (Reporting Reference Date) | Stichtag (Jahresende) | 8 |
| `B_01.01.0040` (Reporting-Currency) | `Tenant.reportingCurrency` (ISO 4217) | **9 / 6b** |
| `B_02.01.0010` (Anzahl ICT-Drittdienstleister) | `count($suppliers)` | 8 |
| `B_02.02.0010-0050` (Provider-Stammdaten) | Supplier | 8 |
| `B_02.02.0020` (Provider-LEI) | `Supplier.leiCode` | 8 |
| `B_02.02.0060` (Contract Start Date) | `Supplier.contractStartDate` | **9 / 6c** |
| `B_02.02.0070` (Contract End Date) | `Supplier.contractEndDate` | **9 / 6c** |
| `B_02.02.0080` (Substitutability) | `Supplier.substitutability` | **9 / 6c** |
| `B_02.02.0090` (Exit Strategy Present) | `Supplier.hasExitStrategy` | **9 / 6c** |
| `B_02.02.0100` (Data Location EEA/non-EEA) | abgeleitet aus `Supplier.countryOfHeadOffice` | **9 / 6c** |
| `B_02.02.0110` (Processing Locations) | `Supplier.processingLocations` (JSON) | **9 / 6c** |
| `B_02.02.0120` (Certifications) | `hasISO27001 \|\| hasISO22301 \|\| certifications` | **9 / 6c** |
| `B_02.02.0130` (Audit Rights Clause) | abgeleitet aus `Supplier.securityRequirements` | **9 / 6c** |
| `B_03.01.0010` (Total ICT Assets) | `count($assets)` | 8 |
| `B_03.02.0010-0100` (Per-Asset Detail) | `Asset` (id, name, type, classification, CIA, owner, location, status) | **9 / 6c** |
| `B_03.03.0010` (Total Dependency Edges) | `count($edges)` über alle DORA-relevanten `Asset.dependsOn` Kanten | **9 / 6 close (RT_05)** |
| `B_03.03.0020-0080` (Per-Edge Asset-Dependency-Graph, RT_05) | `Asset.dependsOn` + optional `AssetDependency` Join-Entity (Type + Cascade + Notes) | **9 / 6 close (RT_05)** |
| `RT_03.0010-0070` (Data-Flow-Sub-Table) | `DoraDataFlow` (supplier, direction, categories, purpose, security, volume, cross-border, country) | **9 / 6.9** |

**Implementiert (Bucket-6 close, 2026-05-26):**
- ~~RT_04 (Subcontractor-Chain-Sub-Table)~~ — `DoraSubcontractor`-Entity (tier 2-5) +
  CRUD unter `/dora/subcontractor` + rekursiver Chain-Walker im XBRL-Exporter
  (`<roi:RT_04_subcontractor_chain>` → `<roi:RT_04_subcontractor>` → `RT_04.0010-0070` +
  geschachtelte `<roi:RT_04_children>` für tier ≥ 3). Migration:
  `Version20260617100000_DoraSubcontractorRt04Chain`.

**Noch nicht implementiert (deferred):**
- `B_02.02.0140-0999` (verbleibende Provider-Stammdaten-Felder)
- RT_06 (Decommission-Plan)

Diese ESA-Taxonomie-Bereiche benoetigen dedizierte Sub-Entities, die bisher nicht im
Datenmodell vorhanden sind. Markiert via `TODO`-Kommentar im Output.

**RT_03 (Data-Flow) — closed:**
`DoraDataFlow` Entity + CRUD unter `/dora/data-flow/*` + automatische
RT_03-Emission per Provider via {@see DoraRoiXbrlExporter}. Module-gated
auf `nis2_dora`. Pro Datenfluss werden RT_03.0010-0070 (Richtung,
Kategorien, Zweck, Sicherheitsmaßnahmen, Volumen, Cross-Border-Flag,
Empfängerland) emittiert.

**RT_05 Asset-Dependency-Graph (seit Bucket-6 close 2026-05-26):** Die neue
`AssetDependency`-Join-Entity (Migration `Version20260617100000_AssetDependencyEnrichedEdges`)
sitzt neben der bestehenden `asset_dependencies` ManyToMany-Tabelle (die fuer BSI 3.6
Schutzbedarfsvererbung und den GstoolXmlImporter unveraendert bleibt) und traegt
pro Kante:
- `dependency_type` — `requires` | `backs_up` | `shares_data` | `redundant_with`
- `criticality_impact` — `cascade` | `isolated` | `partial`
- `notes` — Freitext (z.B. "DB-Verbindung via VPN")

Edges ohne `AssetDependency`-Eintrag bekommen im Export die Default-Klassifizierung
`requires` / `cascade`. Eine Tree-Renderer-Sektion auf `templates/asset/show.html.twig`
visualisiert den Graphen pro Asset.

### 9.3 Pre-Submission XBRL-Validierung (Arelle)

Vor der Einreichung beim Bundesbank/BaFin-Portal sollte der XBRL-Output gegen
die ESA-Taxonomie validiert werden:

```bash
# Lokales Tool — nicht (noch) im CI verdrahtet
./scripts/validate-dora-xbrl.sh /tmp/exported-roi.xbrl
```

Das Skript prueft zwei Stufen:

1. **XML-Well-Formedness** via `xmllint` (immer verfuegbar)
2. **XBRL-Taxonomie-Validierung** via `arelle` (optional, `pip install arelle-release`)

Bei fehlender Arelle-Installation beendet das Skript mit Exit-Code 0 nach erfolgreicher
XML-Pruefung und gibt eine Installationsanleitung aus. Die ESA hat den finalen
Taxonomie-Namespace zum jetzigen Stand noch nicht veroeffentlicht — sobald das ITS
verabschiedet ist, wird der Namespace in `DoraRoiXbrlExporter::NS_ESA_ROI` aktualisiert
und das Arelle-Plugin verdrahtet.

### 9.4 LEI-Verwaltung

Tenant-LEI wird in `TenantType` als Pflichtfeld fuer DORA-obligated Tenants gefuehrt:

- Validierung: `/^[A-Z0-9]{18}\d{2}$/` (ISO 17442)
- Speicherung: `tenant.lei_code` (VARCHAR 20 NULL)
- Beispiel: `529900T8BM49AURSDO55`
- Bezugsquelle: jeder GLEIF-akkreditierte LOU (Local Operating Unit)

Supplier-LEI: identisches Format, gespeichert in `supplier.lei_code`. Beide Felder
sind nullable; fehlender LEI im Export erzeugt den ESA-Sentinel `N/A`.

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
| DORA | Art. 28 Abs. 3 | `DoraRegisterOfInformationExporter` |
| CIR (EU) 2024/1772 | Art. 18-Klassifizierung | `LoadDoraRtsItsFullCommand` |
| CIR (EU) 2024/2956 | ITS Register-Templates | `DoraRegisterExportController` |
| NIS2 (EU) 2022/2555 | Art. 4 Abs. 1 | Lex-specialis-Regel |
| ISO/IEC 42001:2023 | Annex A | `Asset::$aiRiskLevel` |
