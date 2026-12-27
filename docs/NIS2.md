# NIS2 — Richtlinie (EU) 2022/2555

Gilt fuer das Modul `nis2_dora` (Aktivierungskey in `config/modules.yaml`).

---

## 1. Ueberblick

Die NIS2-Richtlinie (Richtlinie (EU) 2022/2555, gueltig ab 17. Oktober 2024) verstaerkt
die Cybersicherheitsanforderungen fuer wesentliche und wichtige Einrichtungen in der EU.
Das Tool implementiert NIS2 auf Basis der Richtlinie, der deutschen Umsetzung (NIS2UmsuCG)
sowie ENISA-Implementierungsleitfaeden.

Das Modul ist mit DORA unter einem gemeinsamen Aktivierungskey (`nis2_dora`) zusammengefasst,
da beide Rechtsakte fuer Finanzunternehmen in einem Lex-specialis-Verhaeltnis stehen
(Art. 4 Abs. 1 NIS2-RL).

---

## 2. Catalogue-Laden (Commands)

```bash
# NIS2 Basisanforderungen (laedt zusaetzlich den vollstaendigen Katalog)
php bin/console app:load-nis2-requirements

# NIS2 vollstaendiger Katalog (Art. 1-46)
php bin/console app:load-nis2-full

# NIS2-UmsuCG Basisanforderungen (deutsche Umsetzung)
php bin/console app:load-nis2umsucg-requirements

# NIS2-UmsuCG vollstaendiger Katalog
php bin/console app:load-nis2-umsucg-full

# Seed NIS2 ↔ ISO 27001:2022 Mappings
php bin/console app:seed-nis2-iso27001-mappings
```

---

## 3. NIS2-Katalog

Der NIS2-Katalog hat zwei Teile, die nebeneinander liegen: 46 thematische Basisanforderungen
(`app:load-nis2-requirements`, Identifier `NIS2-21.2.a`, `NIS2-21.3.a` usw.) und 68 Artikelzeilen der
Richtlinie (EU) 2022/2555 (`app:load-nis2-full`, Identifier `Art.21`, `Art.21.2.a`, `Art.23.4` usw.). Der
Basisbefehl ruft den vollstaendigen Katalog selbst mit auf; beide Befehle sind wiederholbar.

Dateien: `src/Command/LoadNis2RequirementsCommand.php`, `src/Command/LoadNis2FullCommand.php`

---

## 4. NIS2-UmsuCG — Vollmapping (DE)

Das NIS2-Umsetzungsgesetz fuer Deutschland (NIS2UmsuCG) setzt die Richtlinie (EU) 2022/2555
in deutsches Recht um. Der vollstaendige Katalog ist ueber `LoadNis2UmsuCGFullCommand` ladbar.

Datei: `src/Command/LoadNis2UmsuCGFullCommand.php`

---

## 5. Reifestufen im NIS2-Wizard (Baseline / Enhanced)

Jede Kategorie des NIS2-Compliance-Wizards beschreibt zwei Reifestufen:

| Stufe | Beschreibung |
|---|---|
| **Baseline** | KMU-Reife, pragmatische Umsetzung |
| **Enhanced** | audit-faehig, kontinuierliche Verbesserung |

Welche Stufe als Soll gilt, stellt ein Administrator je Organisation ein (Feld „Default Wizard-Reife-Ziel“ in den
Compliance-Einstellungen der Organisation, Vorgabe Baseline). Die Einstellung hebt in den Kategorie-Ansichten die
gewaehlte Stufe hervor; sie markiert keine Anforderung als Pflicht und haengt nicht an der Einstufung als
besonders wichtige oder wichtige Einrichtung (dazu Abschnitt 10a).

Compliance-Wizard-Route: `/{locale}/compliance-wizard/nis2`

---

## 6. BSI-MUS Export (Art. 23 NIS2)

Art. 23 NIS2 verpflichtet wesentliche und wichtige Einrichtungen zur Meldung erheblicher
Sicherheitsvorfaelle an die national zustaendige Behoerde (in DE: BSI).

Das Tool erzeugt den BSI-MUS-Export (MUS = Meldeumgebung des BSI) als JSON-Datei zum Hochladen, auf der Vorfallseite unter „BSI-MUS-Export“ (Rolle Manager, Modul `nis2_dora`):

```
src/Controller/Nis2MusExportController.php
src/Service/Nis2MusExportService.php
```

### 6.1 Melde-Fristen (Art. 23 Abs. 4 NIS2)

| Meldung | Frist | NIS2-Referenz |
|---|---|---|
| Fruehwarnung | 24 Stunden | Art. 23 Abs. 4 lit. a |
| Erstmeldung | 72 Stunden | Art. 23 Abs. 4 lit. b |
| Schlussbericht | 1 Monat | Art. 23 Abs. 4 lit. d |

SLA-Verwaltung: `src/Entity/IncidentSlaConfig.php`

### 6.2 Cross-Reporting GDPR / NIS2

Eine Datenpanne (`DataBreach`) kann mit einem Vorfall (`Incident`) verknuepft sein (optional). Den
MUS-Export liefert `Nis2MusExportService` fuer den Vorfall; eine Datenpanne ohne Vorfall hat keinen eigenen Export.

---

## 7. Cross-Mappings

### 7.1 NIS2 ↔ DORA (Lex Specialis Art. 4 Abs. 1 NIS2)

Finanzunternehmen, die unter DORA fallen, erfullen NIS2-Anforderungen durch DORA-Konformitaet
soweit die DORA-Anforderungen mindestens gleichwertig sind.

| NIS2 Art. | DORA Aequivalent | Bewertung |
|---|---|---|
| Art. 21 Abs. 2 lit. a (Policies) | Art. 5–16 ICT-RMF | DORA vollstaendiger |
| Art. 21 Abs. 2 lit. b (Incident Handling) | Art. 17–23 | DORA scharfer (4h vs. 24h) |
| Art. 21 Abs. 2 lit. c (BCM) | Art. 11–12 RCBC/DR | Gleichwertig |
| Art. 21 Abs. 2 lit. d (Supply Chain) | Art. 28–44 TPR | DORA detaillierter |
| Art. 23 (Meldepflicht) | Art. 19 | DORA scharfer — Lex specialis |

### 7.2 NIS2 ↔ EU AI Act (Verordnung (EU) 2024/1689)

| NIS2 Art. | EU AI Act | Thema |
|---|---|---|
| Art. 21 Abs. 2 lit. a | Art. 9 (Risk-Management-System) | KI-Risikorahmen |
| Art. 21 Abs. 2 lit. b, Art. 23 | Art. 73 (Meldung schwerwiegender Vorfaelle) | Incident-Prozess fuer KI |
| Art. 21 Abs. 2 lit. e | Art. 13 (Transparenz) | Transparenzpflichten Hochrisiko-KI |
| Art. 21 Abs. 2 (allgemein) | Art. 15 (Genauigkeit, Robustheit, Cybersicherheit) | Absicherung des KI-Systems |

Implementierung: `src/Entity/WizardSession::WIZARD_EU_AI_ACT`, `src/Entity/Asset::$aiActClassification`

### 7.3 NIS2 ↔ EU Cyber Resilience Act (CRA) (Verordnung (EU) 2024/2847)

| NIS2 Art. | CRA Art. | Thema |
|---|---|---|
| Art. 21 Abs. 2 lit. e (Beschaffung, Entwicklung, Wartung) | Art. 13 (Hersteller) | Sicherheit in Beschaffung |
| Art. 21 Abs. 2 lit. e (inkl. Schwachstellenbehandlung) | Art. 13 Abs. 6/8 + Art. 14 | SBOM + Schwachstellenoffenlegung |
| Art. 21 Abs. 2 lit. b (Incident Handling) | Art. 14 Abs. 3 (24h Meldung) | Koordinierte Schwachstellenmeldung |
| Art. 21 Abs. 2 lit. d (Supply Chain) | Art. 13 Abs. 5 (Lieferkette) | Software-Lieferkettensicherheit |

Implementierung: `src/Entity/WizardSession::WIZARD_CRA`

### 7.4 NIS2 ↔ BSI C5:2026

| NIS2 Art. 21 | BSI C5:2026 Domaenen (Schwerpunkt) | Bemerkung |
|---|---|---|
| Abs. 2 lit. a (Policies) | OIS, SP | ISMS, Richtlinien |
| Abs. 2 lit. b (Incident Handling) | SIM, OPS | Sicherheitsvorfaelle |
| Abs. 2 lit. c (BCM) | BCM, OPS | Notfallmanagement, Datensicherung |
| Abs. 2 lit. d (Supply Chain) | SSO, DEV | Dienstleister |
| Abs. 2 lit. e (Beschaffung, Entwicklung, Wartung) | DEV, OPS | Entwicklung, Schwachstellen |
| Abs. 2 lit. f (Wirksamkeitsbewertung) | OPS, IAM, SIM, COM, SP | Ueberpruefung, Protokollierung |
| Abs. 2 lit. g (Hygiene, Schulung) | OPS, HR, SIM, DEV | Schulungs- und Sensibilisierungsprogramm |
| Abs. 2 lit. h (Krypto) | CRY | Kryptografie |
| Abs. 2 lit. i (HR, Zugriff, Assets) | HR, IAM, AM, PS, OIS | Personal, Berechtigungen, Werte |
| Abs. 2 lit. j (MFA, Kommunikation) | IAM, COS | Authentisierung, Netzsicherheit |

Die Zuordnung steht als Mapping-Datei in `fixtures/library/mappings/bsi-c5-2026_to_nis2-art21_v1.0.yaml` (88 Paare) mit
Gegenrichtung `nis2-art21_to_bsi-c5-2026_v1.0.yaml`; Import mit `app:mapping:library:import`. Die Tabelle fasst sie auf
Domaenenebene zusammen.

Zusaetzlich liefert `src/Command/SeedC52026Iso27001MappingsCommand.php` C5:2026 ↔ ISO 27001:2022 (ISO als Pivot).

### 7.5 NIS2 ↔ ISO 27001:2022

| NIS2 Art. 21 | ISO 27001:2022 | Hinweis |
|---|---|---|
| Abs. 2 lit. a (Policies) | Annex A 5.1 | Informationssicherheitsrichtlinien |
| Abs. 2 lit. b (Incident Handling) | Annex A 5.24–5.28, 6.8, 8.15, 8.16 | Incident-Management, Protokollierung |
| Abs. 2 lit. c (BCM) | Annex A 5.29, 5.30, 8.13, 8.14 | BCM, Datensicherung, Redundanz |
| Abs. 2 lit. d (Supply Chain) | Annex A 5.19–5.23 | Lieferanten, ICT-Lieferkette, Cloud-Dienste |
| Abs. 2 lit. e (Beschaffung, Entwicklung, Schwachstellen) | Annex A 8.25–8.29, 8.31, 8.32, 8.8 | sichere Entwicklung, Aenderungen, Schwachstellen |
| Abs. 2 lit. f (Wirksamkeitsbewertung) | Kl. 9.1, 9.2, 9.3; Annex A 5.35, 5.36, 8.16 | Leistungsbewertung, Audit, Managementbewertung |
| Abs. 2 lit. g (Hygiene, Schulung) | Annex A 6.3, 8.7, 8.1, 5.17, 8.5 | Awareness, Schadsoftware, Endgeraete |
| Abs. 2 lit. h (Krypto) | Annex A 8.24 | Kryptografie |
| Abs. 2 lit. i (HR, Zugriff, Assets) | Annex A 6.1–6.6, 5.9–5.11, 5.15–5.18 | Personal, Zugriffskontrolle, Asset-Inventar |
| Abs. 2 lit. j (MFA, Kommunikation) | Annex A 8.5, 5.14, 5.17, 8.24, 8.21 | Authentisierung, Informationsuebermittlung |

Quelle: `fixtures/library/mappings/nis2-art21_to_iso27001-2022_v1.0.yaml` (59 Paare, Kennungen `Art.21.2.a` usw.), Import mit
`app:mapping:library:import`. Der Seed-Befehl `src/Command/SeedNis2Iso27001MappingsCommand.php` legt zusaetzlich Zuordnungen
an den thematischen Basiszeilen (`NIS2-21.x`) an; vier seiner Buchstaben (d, f, g, h) sind falsch zugeordnet, bis
#1711 behoben ist, gilt die Mapping-Datei.

---

## 8. Policy-Templates (NIS2)

12 Richtlinien-Vorlagen nach Art. 20/21 (Massnahmen) und Art. 23 (Meldepflicht), Texte in `translations/policy_nis2.de.yaml`.

Die Vorlagen entstehen im Richtlinien-Generator (`src/Service/PolicyWizard/`); der frühere Seed-Befehl ist entfallen.

| Nr. | Policy-Thema | NIS2-Referenz |
|---|---|---|
| 1 | Cybersecurity-Governance-Rahmenwerk | Art. 20 und Art. 21 Abs. 1 |
| 2 | Risikomanagement-Konzept | Art. 21 Abs. 2 lit. a |
| 3 | Vorfallsbearbeitung | Art. 21 Abs. 2 lit. b + Art. 23 |
| 4 | Business Continuity und Krisenmanagement | Art. 21 Abs. 2 lit. c |
| 5 | Lieferkettensicherheit | Art. 21 Abs. 2 lit. d |
| 6 | Sicherheit bei Beschaffung, Entwicklung und Wartung | Art. 21 Abs. 2 lit. e |
| 7 | Wirksamkeitsbewertung der Massnahmen | Art. 21 Abs. 2 lit. f |
| 8 | Cyber-Hygiene und Sicherheitsschulung | Art. 21 Abs. 2 lit. g |
| 9 | Kryptografie und Schluesselmanagement | Art. 21 Abs. 2 lit. h |
| 10 | Zugriffskontrolle und Asset-Management | Art. 21 Abs. 2 lit. i |
| 11 | MFA und sichere Kommunikation | Art. 21 Abs. 2 lit. j |
| 12 | Meldeverfahren BSI/Aufsicht | Art. 23 NIS2 + NIS2UmsuCG |

---

## 9. Workflow — Incident Response (NIS2-relevant)

Art. 23 NIS2 erfordert gestufte Meldung erheblicher Vorfaelle. Der Workflow
`incident-high` deckt High/Critical-Vorfaelle ab:

```bash
php bin/console app:generate-regulatory-workflows --workflow=incident-high
```

Details: siehe `docs/DORA.md` Abschnitt 5 (gleicher Workflow, NIS2-Fristen gelten
wenn kein DORA-Scope vorliegt).

Fuer Low/Medium-Vorfaelle:

```bash
php bin/console app:generate-regulatory-workflows --workflow=incident-low
```

---

## 10. Meldepflichten und Fristen (ein Planer)

`App\Service\Incident\ReportingPlanner` ist die einzige Stelle, die sagt,
welche Meldungen ein Vorfall oder eine Datenpanne schuldet und bis wann:

| Meldung | Frist | Anker | „gemeldet“-Feld |
|---|---|---|---|
| NIS-2-Frühwarnung | 24 h | Erkennung | `earlyWarningReportedAt` |
| NIS-2-Meldung | 72 h; Vertrauensdiensteanbieter 24 h (Art. 23 Abs. 4 UAbs. 2, Merkmal an der Organisation) | Erkennung | `detailedNotificationReportedAt` |
| NIS-2-Abschlussbericht | 1 Kalendermonat | tatsächliche 72-h-Meldung, sonst deren Frist | `finalReportSubmittedAt` |
| DORA-Erstmeldung | 4 h, spätestens 24 h nach Erkennung; Einstufung nach 24 h: 4 h | Einstufung als schwerwiegend (`doraMajorClassifiedAt`), ohne sie Erkennung | `initialReportSubmittedAt` |
| DORA-Zwischenbericht | 72 h | Erstmeldung, sonst deren Frist | `intermediateReportSubmittedAt` |
| DORA-Abschlussbericht | 1 Kalendermonat | letzte (aktualisierte) Zwischenmeldung, sonst Frist des Zwischenberichts | `doraFinalReportSubmittedAt` |
| CRA-Frühwarnung | 24 h (Art. 14 Abs. 2 Buchst. a, Abs. 4 Buchst. a) | Erkennung | `craEarlyWarningReportedAt` |
| CRA-Meldung | 72 h (Buchst. b) | Erkennung | `craNotificationReportedAt` |
| CRA-Abschlussbericht, Schwachstelle | 14 Tage (Abs. 2 Buchst. c) | Zeitpunkt, an dem die Korrektur- oder Abhilfemaßnahme verfügbar ist (`craMeasureAvailableAt`); ohne ihn keine Frist | `craFinalReportSubmittedAt` |
| CRA-Abschlussbericht, Sicherheitsvorfall | 1 Kalendermonat (Abs. 4 Buchst. c) | tatsächliche 72-h-Meldung, sonst deren Frist | `craFinalReportSubmittedAt` |
| DSGVO Art. 33 | 72 h | Kenntnisnahme (`DataBreach.detectedAt`) | `supervisoryAuthorityNotifiedAt` |

NIS-2 gilt, wenn das Modul `nis2_dora` aktiv ist, die Organisation nicht als
„nicht reguliert“ eingestuft ist und `Incident::requiresNis2Reporting()` zutrifft:
die Bewertung der Einrichtung (`notificationRequired`, Knopf „Meldepflicht
bestätigen“ / „Nicht meldepflichtig“ auf der Vorfallseite), solange sie fehlt
die Vorprüfung (`getNis2SignificanceReasons()`: Schweregrad hoch/kritisch,
kritischer Prozess, grenzüberschreitend, Betroffene und Schaden über den
Schwellen der Organisation (Vorgabe nach DVO (EU) 2024/2690 Art. 3: 100
Betroffene, 500.000 EUR; anpassbar unter Admin > Incident-SLAs), Verdacht auf
böswillige Handlung). DORA gilt für Finanzunternehmen
(`Tenant::DORA_FINANCIAL_ENTITY`) bei Klassifizierung „schwerwiegend“.

CRA (Verordnung (EU) 2024/2847, Art. 14, gilt seit dem 11. September 2026 nach Art. 71 Abs. 2): Gilt für
Organisationen mit dem Merkmal „Hersteller von Produkten mit digitalen Elementen“ (Organisationsdaten,
NIS-2-Abschnitt), unabhängig vom Modul `nis2_dora`. Auf der Vorfallseite ordnet ein Manager den Vorfall ein:
aktiv ausgenutzte Schwachstelle (Abs. 1) oder schwerwiegender Sicherheitsvorfall am Produkt (Abs. 3); erst dann
entstehen die Fristen. Als „Kenntnis“ gilt der Erkennungszeitpunkt des Vorfalls. Die Stundenwerte sind die
Außengrenze („unverzüglich, in jedem Fall innerhalb von“), „unverzüglich“ bleibt der Rechtsbegriff. Die Meldung
selbst geht über die einheitliche Meldeplattform der ENISA (Art. 16) an das CSIRT des Mitgliedstaats der
Hauptniederlassung und die ENISA; das Tool plant, erinnert und hält die Meldezeit als Nachweis fest, es sendet
nichts. Nicht abgebildet: Zwischenbericht auf Anfrage des CSIRT (Abs. 6), Information der Nutzer (Abs. 8), die
Ausnahme „bereits übermittelt“ (Abs. 2 und 4: Meldungen, deren Angaben schon vorliegen, entfallen; dann als
gemeldet markieren) und die Durchführungsrechtsakte zu Format und Verfahren (Abs. 10), solange sie fehlen. Der
Text der Meldung wird nicht erzeugt; ein Export folgt, sobald das Format der Plattform feststeht.

Vertrauensdiensteanbieter (eIDAS) setzen das Merkmal „Vertrauensdiensteanbieter“ in den
Organisationsdaten (NIS-2-Abschnitt); die Meldung ist dann 24 h nach Kenntnis fällig. Das
Gesetz verlangt das für Vorfälle, die sich auf die Vertrauensdienste auswirken; das Tool
wendet die kürzere Frist auf jeden meldepflichtigen Vorfall der Organisation an.

Nicht abgebildet ist Art. 23 Abs. 4 Buchst. e: Dauert der Vorfall bei Fälligkeit des
Abschlussberichts noch an, ist dann ein Fortschrittsbericht fällig und der Abschlussbericht
einen Monat nach Abschluss der Behandlung. Das Tool zeigt den Abschlussbericht zur
ursprünglichen Frist, also eher zu früh; der Fortschrittsbericht wird dort als Abschluss-
bericht markiert oder außerhalb des Tools geführt.

Je Meldung gibt es einen `SlaDeadlineMonitor` (Spawner bei jedem Speichern,
Retry über `app:process-timed-workflows`). „Als gemeldet markieren“ auf der
Vorfallseite setzt das Feld; der Monitor gilt dann als erfüllt (oder als
verpasst, wenn zu spät gemeldet). Offene Meldungen stehen in „Mein Tag“ unter
„Meldepflichten“ und gehen als Sofortmeldung an die zuständige Person
(Vorfall-Verantwortliche, sonst ISB/CISO; Datenpanne: Bewerter/DSB) über
`app:send-reminders`. Einen eigenen NIS-2-Meldebefehl gibt es nicht.

---

## 10a. Betroffenheitsprüfung (BSIG § 28)

Das Registrierungsprofil (`/authority/nis2-registration`) schlägt die Einstufung vor; bestätigt wird sie von einer Person im Profilformular
(sie gilt für die ganze Organisation, `Tenant.nis2Classification`). `App\Service\Nis2\Nis2ApplicabilityAssessor` ist die einzige Stelle, die rechnet.

Quelle: BSIG (BGBl. 2025 I Nr. 301), § 28 Abs. 1 bis 4 und Anlagen 1 und 2, gesetze-im-internet.de/bsig_2025, am Text gelesen am 2026-12-27.

| Fall | Ergebnis |
|---|---|
| Betreiber einer kritischen Anlage | besonders wichtig, jede Größe (§ 28 Abs. 1 Nr. 1) |
| Qualifizierter Vertrauensdiensteanbieter, TLD-Registry, DNS-Diensteanbieter | besonders wichtig, jede Größe (Nr. 2) |
| Telekommunikation (öffentliches Netz, öffentlich zugänglicher Dienst) | ab 50 Beschäftigten oder Umsatz und Bilanzsumme je über 10 Mio. EUR besonders wichtig (Nr. 3), darunter wichtig (Abs. 2 Nr. 2) |
| Nicht qualifizierter Vertrauensdiensteanbieter | wichtig in jeder Größe (Abs. 2 Nr. 1), groß besonders wichtig (Abs. 1 Nr. 4) |
| Einrichtungsart der Anlage 1, groß: ab 250 Beschäftigten oder Umsatz über 50 Mio. EUR und zugleich Bilanzsumme über 43 Mio. EUR | besonders wichtig (Abs. 1 Nr. 4) |
| Einrichtungsart der Anlage 1 oder 2, mittel: ab 50 Beschäftigten oder Umsatz und Bilanzsumme je über 10 Mio. EUR | wichtig (Abs. 2 Nr. 3) |
| darunter, oder keine Einrichtungsart der Anlagen | nicht reguliert |

Anlage 2 führt nie zu „besonders wichtig“. Fehlt eine Angabe (Einrichtungsart, Beschäftigte, Umsatz, Bilanzsumme) und hängt das Ergebnis davon ab,
lautet es „offen“ und nennt, was fehlt; „nicht reguliert“ entsteht nie aus fehlenden Daten. Nicht gerechnet werden § 28 Abs. 3 (vernachlässigbare
Geschäftstätigkeiten bleiben außer Betracht) und Abs. 4 (Partner- und verbundene Unternehmen nach Empfehlung 2003/361/EG): beides sind Wertungen,
die die Person im Formular trifft (Hilfetexte nennen sie). Die Einrichtungsart legt zugleich den Sektor der BSI-Meldung fest (`Nis2RegistrationProfile::setNis2EntityType`).
Die Angabe „Betreiber einer kritischen Anlage“ trägt die Person ein; die Schwellenprüfung dazu steht in Abschnitt 10b.

## 10b. KRITIS-Schwellenprüfung (BSI-KritisV)

Seite `/kritis-schwellenpruefung` (Rolle Manager, Modul NIS-2/DORA): Anlagenkategorie wählen, je Kriterium den Versorgungsgrad eintragen, die Seite sagt
„Schwellenwert erreicht“, „nicht erreicht“ oder „noch offen“. Ein Vorschlag: es wird nichts gespeichert (GET), die Person bestätigt „Betreiber einer
kritischen Anlage“ im NIS-2-Profil. `App\Service\Kritis\KritisThresholdAssessor` rechnet; die Kategorien stehen in `config/kritis_categories.yaml`.

Quelle: BSI-KritisV in der Fassung nach Art. 3 Abs. 1 des Gesetzes vom 15.05.2026 (BGBl. 2026 I Nr. 148), Anhänge 1 bis 9, Teil 3 (Anhang 9: Teil 2), am Text gelesen am 2026-12-27.
Erreicht oder überschritten heißt Wert ≥ Schwellenwert; bei mehreren Kriterien genügt eines. Schwellenwert 0 ist ein Merkmal (etwa Schwarzstartfähigkeit):
es gilt, sobald ein Wert eingetragen ist. Ohne Wert zu jedem Kriterium lautet das Ergebnis „offen“, nie „nicht erreicht“.

Übernommen sind alle neun Anhänge (133 Kategorien; Anhang 9 steht in Teil 2, die Fundstelle nennt den richtigen Teil). Merkmale ohne Zahl (zum Beispiel „deutscher Teil des
Kernnetzes“, Anhang 7 Nr. 1.2.4) beantwortet die Person mit Ja oder Nein. Anhang 6 Nr. 5 (Versicherungen) ist weggefallen und nicht enthalten.

Nicht gerechnet, in der Hilfe der Seite benannt und bei der bestätigenden Person: gemeinsame Anlagen (mehrere Anlagen derselben Art im engen Zusammenhang erreichen
die Schwelle zusammen), Dreijahresdurchschnitt und Stichtage einzelner Kategorien (Anhang 2 Nr. 5: 30. Juni), Anhang 1 Nr. 2.2.4, die pauschale Umrechnung nach
Anhang 3 Teil 1 Nr. 6 und die Ermittlung des Versorgungsgrads je Kalenderjahr bis 31. März.

## 11. Modul-Aktivierung

Admin → Module (`/admin/modules`), siehe [MODULE_AKTIVIERUNG.md](user-guide/MODULE_AKTIVIERUNG.md).

Twig:

```twig
{% if is_module_active('nis2_dora') %}
    {# NIS2-Felder und Menue sichtbar #}
{% endif %}
```

Compliance-Wizard: `/{locale}/compliance-wizard/nis2`

---

## 12. Referenzen

| Norm | Artikel | Implementierung |
|---|---|---|
| NIS2 (EU) 2022/2555 | Art. 3 (Einrichtungskategorien) | `Nis2ApplicabilityAssessor` (Abschnitt 10a) |
| NIS2 | Art. 4 Abs. 1 (Lex specialis) | DORA-Vorrang fuer Finanzsektor |
| NIS2 | Art. 21 Abs. 2 (Massnahmen) | 12 Policy-Templates |
| NIS2 | Art. 23 Abs. 4 (Meldepflicht) | BSI-MUS-Export, `IncidentSlaConfig` |
| NIS2UmsuCG | vollstaendig | `LoadNis2UmsuCGFullCommand` |
| ENISA Implementation Guidance | — | Identifier-Schema, Anforderungsformulierung |
| BSI C5:2026 | — | Cross-Mapping via `SeedC52026Iso27001MappingsCommand` |
| ISO 27001:2022 | Annex A | `SeedNis2Iso27001MappingsCommand` |
| EU AI Act (EU) 2024/1689 | Art. 9 | `Asset::$aiActClassification` |
| EU CRA (EU) 2024/2847 | Art. 13–14 | `WizardSession::WIZARD_CRA` |
