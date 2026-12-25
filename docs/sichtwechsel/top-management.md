# Leitung: Das Budget für die Netztrennung entscheiden

Claudia Brandt führt als Geschäftsführerin die Musterwerk GmbH. Die Geschäftsführung ist angemeldet mit
`ROLE_TOP_MGMT`: Die Rolle liest alles, ändert nichts im Betrieb und entscheidet, was die Norm der obersten Leitung
zuweist. Admins erben sie nicht, sie wird in der Benutzerverwaltung vergeben. Gestern ist im Vertrieb ein
Phishing-Vorfall passiert, die Fachleute bearbeiten ihn. Auf Claudia Brandt wartet die Netztrennung zwischen Büro und
Fertigung für 48.000 € und eine zweite Entscheidung zu NIS-2.

[← Übersicht](README.md)

## 1. Claudia Brandt öffnet das Leitungs-Dashboard

![Leitungs-Dashboard mit zwei offenen Entscheidungen und Kennzahlen](img/top-management/01-leitungs-dashboard.png)

Links steht „Zu entscheiden“: das Budget für die Netztrennung und die „Risikomanagementmaßnahmen nach NIS-2 Art. 21“,
beide mit „Billigen“ und „Ablehnen“. Rechts stehen die letzten Entscheidungen, alle „von mir“ gebilligt: die Erklärung
zur Anwendbarkeit, die Informationssicherheitsziele für zwölf Monate, die Risikokriterien mit der Schwelle „kritisch“
ab 20 und Leitlinie 3.0. Darunter stehen vier Kacheln und eine Kennzahlenreihe: 65,5 % Anforderungen erfüllt, 17
Risiken, 8 hoch oder kritisch, 66 % Maßnahmen. „Vorfälle (YTD)“, „Audits“ und der Trend „+6“ bei den hohen Risiken stimmen
derzeit nicht ([#1457](https://github.com/moag1000/Little-ISMS-Helper/issues/1457)); die Kachel „Betrieb“ mit einem offenen
Vorfall stimmt. Oben rechts erzeugt „One-Pager (PDF)“ die Vorlage für die Sitzung.

## 2. Claudia Brandt liest die Vorlage zum Budget

![Leitungsentscheidung Budget Netztrennung mit Billigen und Ablehnen](img/top-management/02-entscheidung.png)

Die Vorlage hat Dr. Markus Hoffmann vorgelegt. Normbezug ist ISO 27001 5.1 c und 7.1. Der Text sagt, was die Ausgabe
bringt: Sie senkt den erwarteten Jahresschaden durch Ransomware (212.500 €) deutlich, Umsetzung bis Ende Februar. Die
Frist für die Entscheidung steht im Kopf. Im Gegensatz zur Ansicht des CISO stehen hier „Billigen“ und „Ablehnen“
bereit. Die „Historie“ ist leer, es ist noch nichts entschieden.

## 3. Claudia Brandt öffnet den Dialog zum Billigen

![Dialog „Billigen“ mit Hinweis auf Name und Zeitpunkt und einem Kommentarfeld](img/top-management/03-billigen.png)

Der Dialog sagt: Die Leitung billigt diese Vorlage, die Entscheidung wird mit Namen und Zeitpunkt festgehalten. Ein
Kommentar ist freiwillig. Beim Ablehnen verlangt das Programm eine Begründung
(`config/workflows/management_decision.yaml`, `reason_required`). Das Bild zeigt den Dialog vor dem Absenden.

## 4. Claudia Brandt behält den Überblick über alle Entscheidungen

![Liste der Leitungsentscheidungen, zwei offen, vier gebilligt](img/top-management/04-entscheidungen.png)

Die Liste „Leitungsentscheidungen“ hält fest, was die Leitung billigt, ablehnt und entschieden hat. Sie führt sechs
Einträge: zwei offen, mit Frist, und vier gebilligt, jeweils mit Datum und „Claudia Brandt“ als Entscheidende. Das
Bild zeigt den Stand vor dem Absenden aus Schritt 3. Die Liste ist der Nachweis für die Norm (ISO 27001 5.1, NIS-2
Art. 20), dass die Leitung die Maßnahmen billigt und überwacht.

## 5. Claudia Brandt liest die letzte Managementbewertung

![Managementbewertung 4. Quartal 2026, abgeschlossen, mit Eingaben](img/top-management/05-managementbewertung.png)

Die Managementbewertung des vierten Quartals ist abgeschlossen. Als Nächstes steht ein weiterer Termin im Kopf.
„Anwesenheit Top-Management“ ist mit „Ja“ angegeben. „Teilnehmende“ und „Protokoll-Dokument“ sind leer. Unter den
Eingaben nach 9.3.2 steht, dass die Schwelle „kritisch“ ab 20 festgelegt wurde, dass NIS-2-Pflichten gelten und Kunden
einen Nachweis nach TISAX fordern. Zu den Nichtkonformitäten nennt die Bewertung die Konten ausgeschiedener
Mitarbeitender und die fehlende Jahresbewertung eines Lieferanten. Rechts lässt sich die Bewertung als PDF
exportieren.

## 6. Claudia Brandt prüft die Schulung für Führungskräfte

![Schulung Führungskräfte-Briefing NIS2, geplant, Pflichtschulung](img/top-management/06-schulung.png)

Das „Führungskräfte-Briefing: NIS2 und CISO-Reporting-Pflichten“ ist geplant, Trainerin ist Sabine Wagner. Es ist eine
Pflichtschulung und muss von allen zugewiesenen Personen absolviert werden. Laut Beschreibung richtet es sich an
Geschäftsführung und Bereichsleitung. Auf der Seite stehen „Bearbeiten“ und „Duplizieren“. Claudia Brandt darf beides
nicht: Bearbeiten verlangt Manager-Rechte oder die Trainerrolle (`src/Security/Voter/TrainingVoter.php`). Die
Schaltflächen erscheinen dennoch ([#1458](https://github.com/moag1000/Little-ISMS-Helper/issues/1458)).

## Was diese Rolle nicht darf oder nicht sieht

- Betrieblich ändern: Managementbewertungen, Audit-Freezes und Vorlagen anlegen oder ändern verlangt `ROLE_MANAGER`
  (`src/Controller/ManagementReviewController.php`, `src/Controller/ManagementDecisionController.php`). Die Rolle
  schließt nur `ROLE_AUDITOR` ein und liest.
- Eine Vorlage zurückziehen: Das ist Sache dessen, der sie vorgelegt hat (`ROLE_MANAGER`).
- Das CISO-Dashboard öffnen: Es ist `ROLE_CISO` vorbehalten. Das Leitungs-Dashboard dagegen steht der Leitung offen.
- Ohne zugewiesene Leitung bleiben Entscheidungen liegen. Sie fallen nie an Admins zurück
  ([Leitungsentscheidungen](../user-guide/LEITUNGSENTSCHEIDUNGEN.md)).

## Weiter

- Die Vorlage aus Sicht des CISO, der sie vorlegt: [CISO-Sicht](ciso-executive.md)
- Die Managementbewertung aus Sicht der externen Auditorin: [Auditor-Sicht](auditor-external.md)
- Die Pflichten dahinter aus Sicht der ISB: [ISB-Sicht](isb-practitioner.md)
- Doku: [Leitungsentscheidungen und Managementbewertung](../user-guide/LEITUNGSENTSCHEIDUNGEN.md),
  [Persona-Dashboards](../user-guide/PERSONA_DASHBOARDS.md)
