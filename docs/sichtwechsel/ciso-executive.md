# CISO: Die Lage prüfen, den Vorfall freigeben und das Budget für die Leitung vorlegen

Dr. Markus Hoffmann ist CISO der Musterwerk GmbH, angemeldet mit `ROLE_CISO` (schließt `ROLE_MANAGER` ein). Gestern
hat jemand im Vertrieb Zugangsdaten auf einer gefälschten Anmeldeseite eingegeben. Sabine Wagner bereitet die
NIS-2-Frühwarnung vor, und der CISO muss die Sofortreaktion freigeben. Daneben wartet die Netztrennung zwischen Büro
und Fertigung (48.000 €) auf die Leitung, und in knapp zwei Wochen kommt das Überwachungsaudit.

[← Übersicht](README.md)

## 1. Dr. Hoffmann verschafft sich einen Überblick

![CISO-Dashboard mit Kennzahlen, Risiko in Euro und den fünf größten Risiken](img/ciso-executive/01-ciso-dashboard.png)

Das CISO-Dashboard zeigt 65,5 % erfüllte Anforderungen, 66 % umgesetzte Maßnahmen, 8 hohe Risiken und den Trend
„Stabil“. Unter „Risiko in Euro“ steht ein erwarteter Jahresschaden von 717.150 €. Alle 17 offenen Risiken sind mit
Schadenshöhe und Häufigkeit bewertet. Die Top 5 führt „Ransomware verschlüsselt Fertigungs- und Dateiserver“ mit
212.500 € an, gefolgt von „Phishing-Angriff auf Mitarbeiter“ mit 120.000 €. Ein Alva-Tipp meldet ein kritisches Asset
ohne Risiko-Eintrag. Oben rechts wechselt „Leitungsansicht“ auf das Dashboard der Leitung.

## 2. Dr. Hoffmann gibt die Sofortreaktion frei

![Mein Tag mit Freigabe zum Phishing-Vorfall und vier Meldepflichten](img/ciso-executive/02-freigabe-vorfall.png)

Unter „Freigaben für mich“ wartet der Phishing-Vorfall: Schritt „Immediate Response (CISO)“ des Ablaufs für Vorfälle
mit hoher Schwere, mit „Genehmigen“ und „Ablehnen“. Darunter stehen dieselben vier Meldepflichten wie bei der ISB, die
Frühwarnung mit „noch 3 h“. Das Etikett „72h-Frist“ steht auch an den Pflichten mit 24 Stunden und einem Monat
([#1441](https://github.com/moag1000/Little-ISMS-Helper/issues/1441)).

## 3. Dr. Hoffmann prüft das größte Risiko

![Risiko Ransomware mit Asset, fünf Controls und zwei Nachweisen](img/ciso-executive/03-risiko-ransomware.png)

Das Risiko ist in Behandlung, Verantwortlicher ist Thomas Becker. Vor Maßnahmen steht es bei „Critical (20)“, das
Restrisiko bei „Mittleres Risiko (8)“. Fünf Controls sind verknüpft, ihr Umsetzungsgrad liegt zwischen 40 % und 100 %.
Zwei Nachweise hängen daran, verknüpfte Vorfälle gibt es keine. Unter „Letzte Überprüfung“ steht der nächste Termin
([#1448](https://github.com/moag1000/Little-ISMS-Helper/issues/1448)).

## 4. Dr. Hoffmann prüft den Plan, der das Risiko senken soll

![Behandlungsplan Netztrennung bei 60 % mit 61 Tagen bis zum Ziel](img/ciso-executive/04-behandlungsplan.png)

Der Behandlungsplan „Netz zwischen Büro und Fertigung trennen“ hat Priorität „Kritisch“, Thomas Becker ist
verantwortlich. Er steht bei 60 % und hat noch 61 Tage bis zum Zieltermin. Verknüpft sind dasselbe Risiko und
dieselben fünf Controls, darunter A.8.22 „Segregation of networks“. Der Plan steht schon auf „In Bearbeitung“, die
Freigabe des Budgets liegt noch bei der Leitung.

## 5. Dr. Hoffmann ordnet das Risiko in der Matrix ein

![Risikomatrix nach ISO 27005, Wahrscheinlichkeit gegen Schadensauswirkung](img/ciso-executive/05-risikomatrix.png)

Die Risikomatrix legt alle Risiken auf ein Raster aus Wahrscheinlichkeit und Schadensauswirkung. Die Zahl im Feld ist
das Produkt beider Werte, die Farbe folgt den Schwellen der Organisation. Felder mit Risiken tragen einen Punkt, ein
Klick darauf öffnet das Risiko. Mehrere Risiken im selben Feld liegen derzeit übereinander
([#1458](https://github.com/moag1000/Little-ISMS-Helper/issues/1458)); vollständig ist die Risikoliste.

## 6. Dr. Hoffmann legt die Entscheidung der Leitung vor

![Entscheidung Budget Netztrennung, offen, mit Vorlage](img/ciso-executive/06-entscheidungsvorlage.png)

Die Vorlage „Budget Netztrennung Fertigung: 48.000 €“ ist vom CISO vorgelegt und steht auf „Offen“, mit einer Frist
für die Entscheidung. Normbezug ist ISO 27001 5.1 c und 7.1. Der Begründungstext nennt den Nutzen: Die Maßnahme senkt
den erwarteten Jahresschaden durch Ransomware (212.500 €) deutlich. Der Abschnitt „Entscheidung“ sagt, dass die
Leitung noch entscheidet. „Zurückziehen“ steht dem CISO offen, billigen kann der CISO nicht. Das tut Claudia Brandt
([Leitungs-Sicht](top-management.md)).

## 7. Dr. Hoffmann schaut auf den Verlauf der Quartale

![Quartalsvergleich mit sechs Kennzahlen, Vorquartal gegen aktuelles Quartal](img/ciso-executive/07-quartalstrend.png)

Der Quartalsvergleich stellt sechs Kennzahlen gegenüber. Compliance steigt von 57 % auf 66 %, die hohen und kritischen
Risiken sinken von 9 auf 8, die Schulungen steigen von 72 % auf 78 %. Die Gesamtzahl der Risiken wächst von 16 auf 17.
Der „Behandlungsplan-Abschluss“ fällt von 100 % auf 50 % und ist als „Verschlechtert“ markiert. Der einzelne Plan aus
Schritt 4 steht bei 60 %, die Kennzahl rechnet also anders als die Planseite. Der Bericht lässt sich als PDF laden.

## 8. Dr. Hoffmann prüft das Verzeichnis der KI-Agenten

![AI-Agent-Inventar mit zwei Agenten, Risikoklasse und Vollständigkeit](img/ciso-executive/08-ki-agenten.png)

Das Verzeichnis ist ein anderes Thema als der Vorfall. Es führt zwei KI-Agenten: den „Service-Assistent Kundenportal“
mit Risikoklasse „Begrenzt“ und den „Coding-Assistent Entwicklung“ mit „Minimal“. Die Dokumentation ist im Schnitt zu
77,8 % vollständig. Pro Agent verlangt das Programm neun Pflichtfelder, etwa Risikoklassifikation, Zweckbestimmung und
Human Oversight. Auf der Seite stehen EU AI Act, ISO 42001 und ISO 27001 A.5.16/A.8.27 als Bezüge.

## 9. Dr. Hoffmann holt den Bericht für die Leitung

![Executive Summary Bericht mit Kennzahlen, Risikoverteilung, Umsetzung](img/ciso-executive/09-management-bericht.png)

Der Executive Summary Bericht fasst zusammen: 16 Assets, 17 Risiken, 66,3 % Maßnahmen umgesetzt von 93 Maßnahmen. Die
Risiken verteilen sich auf 2 kritische, 6 hohe und 9 mittlere. Von den 93 Maßnahmen sind 61 umgesetzt, 12 in
Bearbeitung und 20 nicht gestartet. Weiter unten stehen Vorfälle der letzten zwölf Monate (7 gesamt, 1 offen, 6
gelöst), Audits und Schulungen. Ein Zeitraum lässt sich einschränken, „PDF herunterladen“ erzeugt die Fassung für die
Sitzung.

## Was diese Rolle nicht darf oder nicht sieht

- Leitungsentscheidungen billigen oder ablehnen: das ist `ROLE_TOP_MGMT` vorbehalten, `ROLE_CISO` und Admins erben es
  nicht (`config/workflows/management_decision.yaml`). Der CISO legt vor und kann zurückziehen.
- Die Freigaben eines anderen Schritts der Kette geben: Die Sofortreaktion ist `ROLE_CISO`, die Technische Reaktion
  `ROLE_ISB`, die Rechtsprüfung `ROLE_DPO` (`config/workflows/regulatory/incident_high_severity.yaml`).
- Das Leitungs-Dashboard darf der CISO öffnen (`PERSONA_BOARD`). „Billigen“ und „Ablehnen“ zeigt das Panel dort nur
  der Leitung (`templates/management_decision/_board_panel.html.twig`).

## Weiter

- Dieselbe Entscheidung aus Sicht der Leitung: [Leitungs-Sicht](top-management.md)
- Dieselbe Lage in der Praxis der ISB: [ISB-Sicht](isb-practitioner.md)
- Der Prozess hinter dem Risiko aus Sicht des Eigners: [Risiko-Eigner-Sicht](risk-owner-business.md)
- Doku: [Leitungsentscheidungen](../user-guide/LEITUNGSENTSCHEIDUNGEN.md),
  [Persona-Dashboards](../user-guide/PERSONA_DASHBOARDS.md)
