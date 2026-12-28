# Persona-Dashboards — Benutzerhandbuch

Little ISMS Helper stellt rollenspezifische Dashboards bereit, die nur die
fuer die jeweilige Rolle relevanten KPIs, Aktionen und Navigations-Shortcuts
anzeigen. Die Zuweisung erfolgt automatisch anhand der Symfony-Rollen des
angemeldeten Nutzers.

---

## Wer landet wo (eine Zuordnung fuer alles)

Welche Persona ein Nutzer ist, entscheidet an genau einer Stelle
`App\Security\Persona\PersonaResolver` (Tabelle in `App\Security\Persona\Persona`).
Daraus folgen Landeseite nach dem Login, die Tour, welche Persona-Dashboards
im Menue "Mein Cockpit" erscheinen und welche Berichte jemand selbst laden darf.

| Persona | Rolle (Benutzerverwaltung) | Landet auf | Tour | Berichte selbst laden |
|---|---|---|---|---|
| CISO | `ROLE_CISO` | CISO-Dashboard | CISO | alle |
| ISB | `ROLE_ISB` | ISB-Dashboard | ISB (Alltag), dazu im Benutzermenü „das Fundament“ | alle |
| Risk-Manager | `ROLE_RISK_MANAGER` | Risk-Manager-Dashboard | Risikomanagement | alle |
| Compliance-Manager | `ROLE_COMPLIANCE_MANAGER` | CM-Dashboard | CM | alle |
| DSB | `ROLE_DPO` | DSB-Dashboard (ohne Modul Datenschutz: Standard-Dashboard) | Datenschutz | alle |
| BCM-Beauftragter | `ROLE_BCM_OFFICER`, `ROLE_GROUP_BCM_OFFICER` | BCM-Dashboard (ohne Modul BCM: Standard-Dashboard) | BCM | alle |
| Leitung | `ROLE_TOP_MGMT` | Leitungs-Dashboard | Leitung | One-Pager, Managementbewertung, Quartalstrend, Zertifizierungsreife |
| Administrator ohne Persona-Rolle | `ROLE_ADMIN` | Standard-Dashboard | CISO | alle |
| Konzern-ISB | `ROLE_GROUP_CISO` | Standard-Dashboard | Leitung | Audit- und Leitungsberichte |
| Konzern-Auditor | `ROLE_KONZERN_AUDITOR` | Auditor-Dashboard | Auditor | Audit-Paket, Zertifizierungspaket, Zertifizierungsreife, Nachweispaket, Managementbewertung |
| Manager | `ROLE_MANAGER` | Standard-Dashboard | ISB | alle |
| Auditor | `ROLE_AUDITOR` | My Day | Auditor | wie Konzern-Auditor |
| Fachbereichsleitung / Risk-Owner | `ROLE_FUNCTION_OWNER` | My Day | Risk-Owner | keine |
| Nutzer, der ein Risiko besitzt | `ROLE_USER` (Eigentümer eines Risikos, als Login oder verknüpfte Person) | My Day | Risk-Owner | keine |
| Nutzer | `ROLE_USER` | My Day | Einstieg | keine |

Eine Rollentour ist eine Aufgabe in höchstens sechs Schritten und öffnet dabei einen echten Datensatz der eigenen
Organisation (z. B. das höchste offene Risiko). Seiten, die jemand nicht öffnen darf, fehlen in seiner Tour.
Schritte und Reihenfolge stehen in `App\Service\Tour\TourCatalogue`, die Auswahl des Datensatzes in
`TourRecordFinder`.

Regeln:

- **Zugewiesene Rolle vor Rollenhierarchie.** Wer `ROLE_ADMIN` und `ROLE_DPO`
  hat, landet als DSB. Ein Administrator ohne Persona-Rolle landet nicht auf dem
  CISO-Dashboard, darf es aber oeffnen (die Hierarchie gibt Admins jede
  operative Persona). **Ausnahmen Leitung und DSB:** `ROLE_ADMIN` erbt weder
  `ROLE_TOP_MGMT` noch `ROLE_DPO`; das DSB-Dashboard und die Schritte der DSB
  brauchen die zugewiesene Rolle (Art. 37–39 DSGVO). Billigungen der Leitung (Leitungsentscheidungen,
  Risikoakzeptanz über der Schwelle, Abschluss der Managementbewertung,
  Workflow-Schritte mit `approver_role: ROLE_TOP_MGMT`) gehen nur mit der
  zugewiesenen Rolle Leitung — ISO 27001 5.1 verlangt die oberste Leitung.
  Solange in einer Organisation niemand die Rolle hat, sehen Admins auf dem
  Dashboard und in der Benutzerverwaltung einen Hinweis mit Link zum Zuweisen.
- **Kontext und Ziele pflegen ISB und CISO** (ISO 27001 4.1–4.3, 6.2), nicht nur
  der Admin: ein Voter-Attribut `ISMS_STEERING_EDIT` (`IsmsSteeringVoter`).
- **Rechte folgen der Rollenhierarchie.** Jede Persona-Rolle außer Leitung erbt `ROLE_MANAGER`;
  ein ISB sieht in My Day deshalb Pannen, Vorfaelle und Freigaben wie ein Manager.
- **Leitung liest, aendert nichts operativ** (`ROLE_TOP_MGMT` erbt `ROLE_AUDITOR`).
  Freigaben, die der Leitung zustehen, pruefen `ROLE_TOP_MGMT` ausdruecklich.
- **Leitungs-Dashboard** sehen Leitung, CISO, Compliance-Manager und Konzern-ISB.
- **Auditoren laden Audit-Paket und Zertifizierungspaket selbst**, nur lesend
  (`ReportAccessVoter`). Das Audit-Paket je Framework steht auf der Seite
  Zertifizierungs-Dokumentenpaket (Seitenleiste Compliance → Reports & Exporte →
  „Audit-Paket (Framework-Export)“, Suche „Audit-Paket“).
- Die Persona-Vorschau des Compliance-Managers (Schalter "Persona-Vorschau" in
  der Seitenleiste: CISO, Risk, DPO, ISB, BCM) oeffnet das jeweilige Dashboard
  fuer die Dauer der Sitzung; "Eigene Sicht" kehrt zurueck. Jeder Wechsel steht im
  Audit-Log.

Rollen vergibt der Administrator unter Administration → Zugriff & Identität →
Benutzer → Bearbeiten → Systemrollen. Dort steht auch „Zugang befristet bis“ (für
externe Auditoren: ab dem Datum kein Login mehr, Sitzung und API-Zugang enden); neue
Konten erhalten per „Einladung senden“ einen Einmal-Link statt eines Passworts, siehe
[ADMIN_GUIDE.md](../ADMIN_GUIDE.md) und [AUTHENTICATION_SETUP.md](../setup/AUTHENTICATION_SETUP.md).

**Wer welche Rolle vergeben darf (Rollen-Obergrenze, S14, `App\Security\RoleCeiling`):**

- Niemand vergibt oder entzieht eine Rolle über der eigenen. Das Formular, die
  Sammelaktion „Rolle zuweisen“, der CSV-Import und das SSO-Rollen-Mapping bieten
  nur die Rollen an, die man selbst hat (über die Rollenhierarchie).
- Konzern- und Instanzrollen (`ROLE_GROUP_CISO`, `ROLE_KONZERN_AUDITOR`,
  `ROLE_GROUP_BCM_OFFICER`, `ROLE_SUPER_ADMIN`, Benutzerwechsel) vergibt nur der
  Super-Admin. Konten mit einer solchen Rolle sieht der Organisations-Admin, ändert
  aber weder Passwort noch E-Mail noch zweiten Faktor.
- Leitung (`ROLE_TOP_MGMT`), DSB (`ROLE_DPO`) und Fachbereichsleitung
  (`ROLE_FUNCTION_OWNER`) vergibt der Admin, obwohl er sie nicht erbt. **Die Rolle
  Leitung vergibt er nie sich selbst**; eine andere Administratorin oder ein anderer
  Administrator gibt sie.
- Vergabe und Entzug von Leitung, DSB, Admin, Super-Admin und Konzernrollen stehen als
  eigenes Ereignis im Audit-Log (`user.sensitive_role_changed`).
- Ändern sich die Rollen eines Kontos, werden seine API-Tokens widerrufen; die
  Sitzung meldet sich neu an.
- Ein SSO-Anbieter pflegt bei der Anmeldung nur die Rollen, die er selbst vergeben
  kann (Mapping, Standard- und Fallback-Rolle); Leitung, Persona- und Konzernrollen
  aus der Benutzerverwaltung bleiben erhalten. Privilegierte Rollen kommen nie aus
  Claims.
- Den zweiten Faktor richtet jede Person selbst ein (Profil → MFA). Admins setzen
  ihn nur zurück (deaktivieren, löschen).

**Was jedes Persona-Dashboard zeigt (gleiche Bausteine):**

- **„Was bei dir ansteht“** — die offenen Pflichten der Person aus allen
  Fristenquellen (`ObligationInbox`, Twig `my_obligations()`), dieselbe Liste wie
  Mein Tag.
- **Downloads** — die Berichte, die die Persona laden darf
  (`dashboards/_report_downloads.html.twig`, geprüft über `ReportAccessVoter`).
- **Kennzahlen** nur aus dem `KpiCatalog` (BCM: BIA-Abdeckung, kritische
  Prozesse, aktive Pläne, Übungen dieses Jahres).

---

## CISO-Dashboard

**Route:** `/{locale}/dashboards/ciso`

Zielgruppe: Sicherheitsverantwortliche mit Management-Aufgaben.

Inhalt: Kennzahlen Gesamtkonformität und Risikotrend, Framework-Konformität,
Risikoappetit-Status, kritische Risiken, Wirksamkeit der Maßnahmen, Risiko in Euro
(Modul Quantitative Risikoanalyse), Standortkachel (Modul Standorte),
DORA-Konformität (Modul NIS-2/DORA, nur für DORA-pflichtige Organisationen) und
die TISAX-Reifegradübersicht (Modul TISAX, sobald VDA-ISA-Anforderungen geladen sind).

---

## Leitungs-Dashboard (Board)

**Route:** `/{locale}/dashboards/board`

Separate, druckoptimierte Ansicht fuer Geschaeftsfuehrung und Aufsichtsgremien
(Rolle `ROLE_TOP_MGMT`, dazu CISO, Compliance-Manager, Konzern-ISB). Der Knopf
"One-Pager (PDF)" oben rechts laedt den Leitungs-One-Pager direkt.
Oben steht, was die Leitung entscheidet: offene Vorlagen mit Billigen und
Ablehnen, fehlende oder bald endende Billigungen und die letzten
Entscheidungen ([Leitungsentscheidungen](LEITUNGSENTSCHEIDUNGEN.md)).
Darunter: Zusammenfassung, Erfordert Aufmerksamkeit, anstehende Meilensteine,
Ressourcen & Budget, Quartalsvergleich und Risiko in Euro.

Der One-Pager enthaelt das Logo der Organisation und das Erstellungsdatum.

---

## Risk-Manager-Dashboard

**Route:** `/{locale}/dashboards/risk-manager`

Zielgruppe: Verantwortliche fuer das operative Risikomanagement.

Inhalt: Kennzahlen Gesamtrisiken, Hoch/Kritisch, Behandelt, Überfällig,
Appetit-Status; Behandlungs-Pipeline, Risikoappetit, Risiken nach Kategorie,
Risikovorhersage, unbehandelte Risiken, überfällige Behandlungen, ausstehende
Freigaben, überfällige Lifecycles, Risiko in Euro.

---

## DPO-Workflow-Dashboard

**Route:** `/{locale}/dashboards/dpo`

Zielgruppe: Datenschutzbeauftragte (intern oder extern bestellt).

**Voraussetzung:** Modul `privacy` muss aktiv sein.

Inhalt: Kennzahlen offene Datenpannen, DSFAs in Bearbeitung, Verfahren ohne DSFA,
Verfahren zur Überprüfung, Drittlandsübermittlungen; Abschnitte offene Datenpannen
(Art. 33 DSGVO), DSFAs in Bearbeitung (Art. 35), Verfahren ohne DSFA, offene
Betroffenenanfragen (Art. 12 Abs. 3), ausstehende Freigaben, überfällige Lifecycles,
Schnellzugriff und DORA-Verpflichtungsstatus (Modul NIS-2/DORA, nur für DORA-pflichtige Organisationen).

---

## CM-Dashboard (Compliance-Manager)

**Route:** `/{locale}/dashboards/compliance-manager`

Zielgruppe: Head of GRC, Compliance-Manager, Multi-Framework-Verantwortliche.

Inhalt: Kennzahlen aktive Frameworks, Ø Compliance, Frameworks at-risk, offene
Feststellungen, Audits in 90 Tagen, Dokument-Freigaben; Coverage-Heatmap je
Framework (Klick öffnet den Drill-Down `/dashboards/cm-heatmap-drill`), die drei
Frameworks mit niedrigster Coverage, Feststellungen nach Schweregrad, Audit-Plan
der nächsten 90 Tage, Dokument-Freigabe-Queue, ausstehende Freigaben, überfällige
Lifecycles, Quick-Actions, Standortkachel und DORA-RoI-Status (Modul NIS-2/DORA, nur für DORA-pflichtige Organisationen).

### Wann CM-Heatmap-Drill nutzen

- **Vor einem Audit:** Der Drill-Down zeigt je Abschnitt die Anforderungen ohne
  umgesetzte Maßnahme (Lücken) und die offenen Feststellungen.
- **Nach Framework-Update:** Pruefe, welche Bereiche durch neue Anforderungen
  (z. B. BSI C5:2026) absanken.
- **Quartals-Reporting:** Abgedeckte Anforderungen, Lücken und offene Feststellungen
  je Abschnitt als Grundlage fuer den Bericht an das Management.

### Wann den Pre-Audit-Check nutzen

Der Pre-Audit-Check (Zertifizierungsbereitschaft, `/certification-bundle/preflight`)
gehoert zum Zertifizierungspaket.

- **4-8 Wochen vor Zertifizierungsaudit:** Der Check zeigt nicht genehmigte Dokumente,
  ausstehende Richtlinien-Bestätigungen, offene Major-Abweichungen und eine fehlende
  oder über zwölf Monate alte Risikobeurteilung bzw. Managementbewertung.
- **Nach Rezertifizierungszyklus:** Fuehre den Check erneut aus, um
  die neue Ausgangslage zu dokumentieren.

---

## ISB- und BCM-Dashboard

**Routen:** `/{locale}/dashboards/isb`, `/{locale}/dashboards/bcm`

Schlanke Arbeitsansichten fuer ISB bzw. BCM-Beauftragte: Schnellzugriff (ISB:
Maßnahmen, Vorfälle, Audits; BCM: BC-Pläne, Übungen, Krisenstab), Ausstehende
Freigaben und Überfällige Lifecycles, dazu die Bausteine "Was bei dir ansteht"
und "Downloads". Das BCM-Dashboard braucht das Modul `bcm`.

---

## Auditor-Dashboard

**Route:** `/{locale}/dashboards/auditor`

Zielgruppe: Interne Revisoren und externe Zertifizierungsauditoren.

Inhalt: Kennzahlen Audits im Jahr, bevorstehende Audits, offene Feststellungen,
überfällige Maßnahmen, Nachweisabdeckung; Audit-Zeitplan, Nachweis-Status,
Konformitätslücken, Control-Status, Nichtkonformitäten, Korrekturmaßnahmen.
Das Audit-Log ist nur für Admins (`ROLE_ADMIN`).

Der Auditor hat Lesezugriff auf alle Bereiche, aber kein Schreibrecht auf
Entitaeten. Das gilt ebenso für Group-CISO und Konzern-Auditor ohne Manager-Rolle
und wird zentral geprüft: Formulare zum Anlegen, Bearbeiten oder Klonen öffnen
sich nicht, die Seite „Zugriff verweigert" nennt den Grund. Erlaubt bleiben die
Audit-Arbeit (Audits, Checklisten, Feststellungen, Auditbericht), Kommentare,
SoA-Stichtag-Snapshots, Wirksamkeits-Reviews von Dokumenten, Entscheidungen in
Freigaben, die dem Auditor zugewiesen sind, eigene Reports, Exporte, das eigene
Profil und die Bestätigung von Richtlinien.

---

## Kennzahlen: eine Quelle, eine Ampel

Alle Dashboards, die Startseite, Management-Reports, geplante Reports und die
monatlichen KPI-Snapshots lesen dieselben Kennzahlen aus dem KPI-Katalog. Eine
Kennzahl hat überall denselben Wert und dieselbe Ampel.

- **Ampel-Schwellen:** Administration → System → KPI-Schwellen. Die Werte gelten sofort für alle
  Seiten; im Konzern erbt eine Tochter die Werte der Holding, solange sie keine
  eigenen setzt. Ohne Eintrag gelten 80/60 % (Compliance, Readiness, Health Score)
  bzw. 90/70 % (Behandlungs-, Klassifizierungs-, Schulungs-, Lieferanten-, BIA-Quote, erfüllte Standort-Prüfungen).
- **Risiko in Euro** (Modul „Quantitative Risikoanalyse“, sichtbar ab Rolle Manager):
  erwarteter Jahresschaden über alle offenen Risiken (SLE × ARO, akzeptierte Risiken
  zählen mit) und die fünf größten Einzelrisiken. Der Hinweis „x von y offenen
  Risiken bewertet“ zeigt, wie viel des Registers die Summe abdeckt. Zu sehen auf
  CISO-, Leitungs-, Risikomanager- und ISB-Dashboard, auf der Startseite und im
  Konzern-One-Pager.
- **Risikostufen:** überall dieselbe Skala wie in der Risikomatrix. Die Grenzen legt
  jede Organisation unter Administration → Risikokriterien fest (Vorgabe: kritisch ab 20, hoch
  ab 12, mittel ab 6), siehe [LEITUNGSENTSCHEIDUNGEN.md](LEITUNGSENTSCHEIDUNGEN.md#risikoskala-iso-27001-612-ab).

## Risikoakzeptanz entscheiden

Eine beantragte Risikoakzeptanz erscheint bei der zuständigen Person in **Mein Tag**
(„Risikoakzeptanzen zu entscheiden“) mit einer Zeile wie „Hoch (12) · ca. 100.000 €/Jahr ·
Asset: Kundenportal“. Akzeptieren und Ablehnen (mit Begründung) laufen dort im
Entscheidungsdialog. Zuständig ist bis zur Manager-Schwelle (Administration →
Risikokriterien, Freigabestufen) das Risikomanagement (Risikomanager, CISO oder ISB, sonst
jeder Manager), darüber die Leitung (`ROLE_TOP_MGMT`, kein Rückfall auf Admins). Wer
wann akzeptiert hat, schreibt nur die Freigabe; im Risikoformular ist es nur lesbar.

## Wo finde ich mein Dashboard?

Alle Persona-Dashboards stehen an genau einer Stelle: **Mein Cockpit** in der
Seitenleiste. Jede Person sieht dort nur die Karten ihrer Rollen:

| Karte | Sichtbar für |
|---|---|
| CISO, Risk-Manager, ISB, BCM | jeweilige Persona-Rolle |
| DSB | DSB (wenn `privacy` aktiv) |
| Compliance-Manager | Compliance-Manager (wenn `compliance` aktiv) |
| Auditor | ab Rolle Auditor |
| Board | Leitung, CISO, Compliance-Manager, Konzern-ISB |

Die Bereiche der Seitenleiste richten sich nach den aktiven Modulen; Admin nur
für ADMIN / SUPER_ADMIN. **Portfolio** (Konzern-Reports) ist ein direkter Link
für Group-CISO und Konzern-Auditor in Konzern-Organisationen.

### Konzern-Reports und Organisationsvergleich

Die Konzern-Reports lesen alle Organisationen unterhalb der eigenen (nie
Schwester- oder Mutterorganisationen). Group-CISO und Konzern-Auditor sehen
sie; Audits auf Töchter ableiten darf nur der Group-CISO.

Der **Organisationsvergleich** (Konzern-Reports → Organisationsvergleich, auch
über die Suche: "Vergleich", "Benchmark") stellt je Organisation die
Management-KPIs (Health Score, Control-Compliance, kritische Risiken,
Behandlungsrate, Vorfälle, BIA, Schulungen, Audit-Feststellungen, Lieferanten,
Dokumente, Jahresschaden in Euro für berechtigte Rollen) und die
Framework-Erfüllung nebeneinander. Jede Zelle ist der Wert vom Dashboard der
jeweiligen Organisation, eingefärbt nach deren KPI-Schwellwerten; leer heißt:
Modul dort nicht aktiv oder keine Daten. Die Konzern-Zeile zeigt Quoten als
einfachen Mittelwert (Ø), Anzahlen und Euro als Summe (Σ). Excel und PDF
enthalten dieselben Werte; jeder Export wird im Audit-Log festgehalten
(`group_report.comparison.export`). Die Adresse der Framework-Reifegrad-Matrix
leitet hierher.

Jede Seite hat genau einen Menüeintrag (Gate `check_nav_area_parity.py`).
Bulk-Importe laufen über "Bulk-Import – Übersicht" (ISMS Kern).

---

## Detailseiten: ein Aufbau

Alle Detailseiten haben denselben Aufbau, von Risiko, Asset und Control über
Lieferant, BC-Plan, Verarbeitungstätigkeit und Audit bis zu den
Verwaltungsseiten (Benutzer, Rollen, SSO, Organisationen):

1. **Statusband** unter dem Titel: Lebenszyklus-Status mit Statuswechsel,
   Verantwortliche Person, nächste Fälligkeit bzw. Restrisiko oder Schweregrad
   und, falls eine Freigabe läuft, ein Hinweis „Freigabe: Läuft/Überfällig" mit
   Link auf den Workflow.
2. **Ankerleiste**: Sprungmarken zu den Abschnitten, bleibt beim Scrollen oben.
3. **Verknüpfungen** als erster Block: die Nachweiskette Asset → Risiko →
   Control → Nachweis → Vorfall → Schwachstelle aus den vorhandenen
   Verknüpfungen. Leere Gruppen bleiben sichtbar („Keine Verknüpfung."), damit
   Lücken in der Kette auffallen. Nachweise eines Risikos oder Assets kommen
   über die verknüpften Controls. Wo möglich gibt es „Risiko ableiten",
   „Vorfall erfassen" oder „Schwachstelle ableiten" mit vorbelegtem Formular.
4. Fachabschnitte, danach **Historie** (Audit-Log und Statuswechsel) und
   **Kommentare**.

Datensätze außerhalb der Kette zeigen die Kettenglieder, mit denen sie verknüpft
werden können: ein Lieferant seine unterstützten Assets, Risiken und Dokumente,
ein Behandlungsplan Risiko, Controls und Nachweise, eine Anforderung ihre
Controls und Nachweise, ein Dokument die Controls, die es als Nachweis nutzen,
eine Verarbeitungstätigkeit oder DSFA Assets und Controls, eine
Datenschutzverletzung den Vorfall, ein Patch Assets und Schwachstelle.
Konfigurationsseiten ohne Bezug zur Kette (Rollen, SSO, Sitzungen) haben keinen
Verknüpfungsblock. Die Historie zeigt auf jeder Seite die letzten zehn
Audit-Log-Einträge des Datensatzes.

Gruppen, deren Modul nicht aktiv ist, werden nicht angezeigt.

---

## Formulare: Kern zuerst, nichts zweimal tippen

- **Große Formulare** (ab 25 Feldern, z. B. Lieferant, VVT, DSFA, Vorfall,
  Risiko) haben links eine Gliederung. Offen sind beim Laden nur der erste
  Abschnitt (Kern), Abschnitte mit leeren Pflichtfeldern und Abschnitte mit
  Fehlern. Die übrigen sind eingeklappt und zeigen „3 von 12 ausgefüllt".
- **Ungespeicherte Änderungen**: Wer ein Formular geändert hat und die Seite
  verlässt (Link, Zurück, Tab schließen), wird vorher gefragt. Speichern hebt
  die Warnung auf. Filter-, Lösch- und Massenaktionsformulare sind ausgenommen.
- **Vorbelegung aus dem Kontext**: „Risiko ableiten" auf einem Asset öffnet
  das Risikoformular mit verknüpftem Asset, Titel und Auswirkung aus dem
  Schutzbedarf (höchster CIA-Wert). Auf einem Risiko legt „Neuer
  Behandlungsplan" den Plan mit Risiko, Titel und Risikoeigner als
  Verantwortlichem an. Am Control werden Nachweise direkt hochgeladen
  („Nachweis hochladen" springt dorthin). Vorbelegt wird nur aus Datensätzen
  der eigenen Organisation. URL-Parameter: `fromAsset`, `fromLocation`, `fromRisk`,
  `fromIncident`, `fromVulnerability`.
- **Eigentümer, Verantwortliche und Ansprechpartner** werden nur noch als
  Benutzer oder Person gewählt; Freitext-Namen aus Import oder alter Sicherung
  werden zu Personen (siehe [Quick-Fix](QUICK_FIX.md)).

---

## Suchen und Befehle: ein Fenster

**⌘K** (Mac) bzw. **Strg+K**, **⌘P** / **Strg+P**, die Taste **/** und der Such-Knopf in der
Kopfzeile öffnen dasselbe Fenster:

| Eingabe | Ergebnis |
|---|---|
| leer | Befehle: Navigation, Anlegen, Export, Administration (nur, was Ihre Rolle und die aktiven Module erlauben; auf `/admin`-Seiten Administration zuerst) |
| ab 2 Zeichen | Seiten und Einstellungen, Datensätze (Risiken, Assets, Controls, Vorfälle, Dokumente, Lieferanten …) und passende Befehle |

Pfeiltasten wählen über alle Gruppen, **Enter** öffnet, **Esc** schließt. **?** zeigt alle Tastenkürzel.

Datum und Uhrzeit erscheinen überall im Format und in der Zeitzone aus
*Administration → System → Systemeinstellungen → Anwendungseinstellungen* (Super-Admin); ein leeres Datum wird als „—“ angezeigt.

## Verwandte Dokumente

- `docs/user-guide/MEIN_TAG.md` — Inbox-Aggregation fuer alle Rollen
- `docs/user-guide/COMPLIANCE_WIZARD.md` — Wizard-System fuer Compliance-Manager
- `docs/user-guide/ACTIVITY_FEED.md` — Activity-Feed fuer Auditoren und ISBs
