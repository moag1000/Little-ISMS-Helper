# Risiko-Eigner im Fachbereich: das eigene Risiko, den Plan und den Prozess prüfen

Michael Schweiger (CFO) hat in „Mein Tag“ eine Pflicht: die Review des Risikos „Unbefugter Zugriff auf Finanzdaten“,
fällig in drei Tagen. Schweiger ist außerdem Verantwortlicher des Geschäftsprozesses „Kundenauftragsabwicklung“ und
Ansprechpartner des Lieferanten Salesforce. In knapp zwei Wochen kommt das Überwachungsaudit nach ISO 27001.
Angemeldet ist Schweiger mit `ROLE_FUNCTION_OWNER`; die Rolle erbt nur `ROLE_USER` (`config/packages/security.yaml`).
Weitere Rechte entstehen durch die Verantwortung für einen Datensatz.

## 1. Schweiger öffnet „Mein Tag“ und sieht eine einzige Pflicht

Die Seite zeigt eine Kachel „Risiko-Reviews“ mit der Zahl 1 und darunter „31 weitere Kategorien ohne offene Punkte“.
Fällig ist „Unbefugter Zugriff auf Finanzdaten“ mit der Norm-Angabe ISO 27001 6.1.3 / 8.2, in 3 Tagen. „In der Liste
bestätigen“ führt in die Risikoliste, gefiltert auf überfällige Reviews. Dort lässt sich die Review bestätigen, ohne
den Datensatz zu bearbeiten.

![Mein Tag mit der Kachel „Risiko-Reviews“ und dem fälligen Risiko „Unbefugter Zugriff auf Finanzdaten“](img/risk-owner-business/01-mein-tag.png)

## 2. Vor dem Bestätigen schaut Schweiger in das Risiko selbst

Das Risiko steht auf „Bewertet“, das Restrisiko ist „Mittleres Risiko (6)“, der Ausgangswert im Detail „HIGH (12)“.
Der Block „Verknüpfungen“ zeigt, woran das hängt: das Asset ERP-System (SAP) mit CIA 5/5, fünf Controls und eine
Richtlinie als Nachweis. Vier Controls stehen auf 100 %, A.8.5 „Secure authentication“ auf 70 %. Vorfälle gibt es
keine. „Review bestätigen“ und „Bearbeiten“ stehen auf der Seite, weil Schweiger für das Risiko verantwortlich ist.

Unter „Letzte Überprüfung“ steht dasselbe Datum wie bei „Nächste Überprüfung“, und der Status heißt englisch
„ASSESSED“. Das ist ein bekannter Mangel: [#1448](https://github.com/moag1000/Little-ISMS-Helper/issues/1448).

![Risiko „Unbefugter Zugriff auf Finanzdaten“ mit Restrisiko, Asset, fünf Controls und einem Nachweis](img/risk-owner-business/02-mein-risiko.png)

## 3. Der Behandlungsplan zeigt, was gegen die 70 % getan wird

Der Plan „Berechtigungen im ERP neu schneiden“ steht auf „Geplant“, Verantwortlicher ist Schweiger, Priorität
„Mittel“. Die Fertigstellung ist leer, bis zum Zieltermin sind es gut vier Monate. Die Verknüpfungen nennen dasselbe
Risiko und dieselben fünf Controls wie die Risikoseite; die Controls werden nur am Risiko gepflegt (siehe [Eine Liste,
nicht zwei](../user-guide/EINE_LISTE.md)). Nachweise sind noch keine verknüpft. Bearbeiten darf Schweiger den Plan,
löschen nur `ROLE_ADMIN`.

![Behandlungsplan „Berechtigungen im ERP neu schneiden“, Status Geplant, Fertigstellung leer, fünf Controls](img/risk-owner-business/03-massnahmenplan.png)

## 4. Der Geschäftsprozess hängt an denselben Systemen

„Kundenauftragsabwicklung“ ist kritisch, im ISMS-Geltungsbereich und hat ein RTO von 4 Stunden. Verknüpft sind drei
Assets (CRM-System, ERP-System (SAP), Fertigungssteuerung MES) und zwei Risiken mit Score 8, beide Ransomware. Die
Kachel „Alignment-Status“ meldet „Überprüfung erforderlich“. Der Grund steht im Code: Ein kritischer Prozess braucht
ein hohes oder kritisches Prozess-Risikolevel, hier steht es auf „Mittel“ (`BusinessProcess::isCriticalityAligned()`).
Entweder ist der Prozess zu hoch eingestuft oder die Risiken sind zu niedrig bewertet.

„Bearbeiten“ und „Löschen“ stehen auf der Seite, verlangen aber `ROLE_MANAGER` und `ROLE_ADMIN`
(`BusinessProcessController.php`). Schweiger landet dort auf einer Fehlerseite ([#1458](https://github.com/moag1000/Little-ISMS-Helper/issues/1458)). Die Reiter unter
den Kacheln öffnen nicht ([#1451](https://github.com/moag1000/Little-ISMS-Helper/issues/1451)); die BIA steht hinter
„BIA Ansicht“.

![Geschäftsprozess „Kundenauftragsabwicklung“ mit drei Assets, zwei Risiken und „Alignment-Status“](img/risk-owner-business/04-mein-prozess.png)

## 5. Die BIA nennt Ausfallgrenzen, aber keinen Schaden in Euro

Die Seite zeigt RTO 4h, RPO 1h und MTPD 8h. „Schaden pro Stunde“ und „Schaden pro Tag“ stehen auf „Nicht angegeben“.
Bewertet sind Reputationsschaden mit 80 %, regulatorischer Impact mit 60 % und operationaler Impact mit 100 %. Ein
Euro-Betrag fehlt. Die Überschriften „Recovery Objectives“ und „Business Impact Analysis“ sind auf der deutschen Seite
englisch.

![Business Impact Analysis mit RTO 4h, RPO 1h, MTPD 8h, ohne Schaden pro Stunde, mit drei Impact-Balken](img/risk-owner-business/05-business-impact.png)

## 6. Der Lieferant Salesforce hängt an keinem Asset und keinem Risiko

Salesforce.com Germany GmbH ist aktiv, kritisch und im Geltungsbereich; Ansprechpartner ist Schweiger. Als Frameworks
stehen „ISO 27001 A.5.19–A.5.22“ und „GDPR Art. 28“ daneben. Unter „Verknüpfungen“ steht dreimal 0: keine Assets,
keine Risiken, keine Nachweise. Das CRM-System aus dem vorigen Schritt ist nicht mit dem Anbieter verbunden. Für das
Audit ist das eine offene Stelle bei einem kritischen Lieferanten. Bearbeiten darf Schweiger den Lieferanten
(`SupplierController.php`, `ROLE_USER`).

![Lieferant Salesforce.com Germany GmbH, kritisch, Verknüpfungen Assets 0, Risiken 0, Nachweise 0](img/risk-owner-business/06-mein-lieferant.png)

## Was diese Rolle nicht darf oder nicht sieht

- Geschäftsprozesse anlegen oder bearbeiten: `ROLE_MANAGER` (`BusinessProcessController.php`).
- Prozesse, Behandlungspläne und Lieferanten löschen: `ROLE_ADMIN`.
- Review bestätigen und Risiken bearbeiten nur, wo Schweiger verantwortlich ist (`RiskVoter::EDIT`,
  `PeriodicReviewService`).

## Weiter

- Das Phishing-Risiko und die Maßnahmen aus Sicht der ISB: [ISB](isb-practitioner.md)
- Der Behandlungsplan für die Netztrennung und die Entscheidung der Leitung: [CISO](ciso-executive.md)
- Lieferanten im Zusammenhang der Rahmenwerke: [Compliance](compliance-manager.md)
- Wie „Mein Tag“ entsteht: [Mein Tag](../user-guide/MEIN_TAG.md), [Fristen und
  Verantwortung](../DEADLINES_AND_RESPONSIBILITY.md)
