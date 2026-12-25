# Datenschutzbeauftragte: Prüfung der Meldung nach Art. 33 DSGVO

Prof. Dr. Andrea Kleinschmidt ist Datenschutzbeauftragte der Musterwerk GmbH und mit ROLE_DPO angemeldet. Gestern hat
jemand im Vertrieb Zugangsdaten auf einer gefälschten Anmeldeseite eingegeben. Die IT hat die Anmeldungen geprüft,
jetzt liegt bei Prof. Dr. Kleinschmidt die Frage, ob und bis wann die Aufsichtsbehörde informiert werden muss. Daneben
laufen eine Betroffenenanfrage und eine Datenschutz-Folgenabschätzung.

[← Zurück zur Übersicht](README.md)

---

## 1. Das DSB-Dashboard

Prof. Dr. Kleinschmidt öffnet das DSB-Dashboard. Eine Datenpanne ist offen, ihre 72-Stunden-Frist läuft:
„Zugriff auf ein Vertriebspostfach nach Phishing“ von gestern, Status „In Bewertung“. Eine Folgenabschätzung ist in
Prüfung, eine Drittlandübermittlung ist erfasst. Für „Mitarbeiter-Stammdaten und Personalakte“ fehlt eine
Folgenabschätzung, „DSFA anlegen“ steht direkt daneben.

![DSB-Dashboard mit Datenpannen, DSFAs und Verfahren ohne DSFA](img/data-protection/01-dsb-dashboard.png)

## 2. Die Datenpanne mit laufender Frist

Die Akte zur Datenpanne verknüpft den Vorfall „Phishing: Zugangsdaten aus dem Vertrieb abgegriffen“. Schweregrad
hoch, 310 betroffene Personen, Vollständigkeit der Akte 70 %. Ein roter Hinweis nennt die Frist nach Art. 33:
noch gut 51 Stunden, dazu das mögliche Bußgeld nach Art. 83 Abs. 4. Unten stehen die Schritte
„Aufsichtsbehörde benachrichtigen“ und „Ausnahme dokumentieren (Art. 34(3))“.

![Datenpanne mit Fristhinweis, verknüpftem Vorfall und Schaltfläche zur Benachrichtigung der Aufsichtsbehörde](img/data-protection/02-datenpanne.png)

## 3. Was die Meldung enthalten muss

Der Reiter „Art. 33 – Aufsichtsbehörde“ hält fest: Meldung erforderlich, noch nicht benachrichtigt, Frist und
verbleibende Zeit. Für die Betroffenen nach Art. 34 steht „Meldung erforderlich: Nein“. Darunter ist die Art der
Verletzung nach Art. 33 Abs. 3 beschrieben: Datenkategorien sind Kontaktdaten, betroffen sind Kunden. Als ergriffene
Maßnahme steht, der Zugang sei gesperrt und der Umfang der abgerufenen Nachrichten werde aus den Protokollen ermittelt.
Prof. Dr. Kleinschmidt prüft diese Angaben, bevor die Meldung erfolgt.

![Reiter Art. 33 mit Frist, Art der Verletzung, Datenkategorien und ergriffenen Maßnahmen](img/data-protection/03-datenpanne-meldung.png)

## 4. Die Betroffenenanfrage daneben

Neben der Panne liegt eine Anfrage auf Datenübertragbarkeit nach Art. 20 von Sandra Fischer. Gewünscht sind Profil,
Bestellungen und Adressen aus dem Ersatzteil-Shop. Zuständig ist Prof. Dr. Kleinschmidt, die Frist läuft in elf
Tagen ab. Rechts stehen die Aktionen: Daten exportieren (Art. 15/20), die Anfrage mit Vermerk abschließen oder nach
Art. 12 Abs. 5 ablehnen.

![Betroffenenanfrage nach Art. 20 mit Frist, Zuständigkeit und Aktionen](img/data-protection/04-betroffenenanfrage.png)

## 5. Das Verzeichnis der Verarbeitungstätigkeiten

Das Verzeichnis nach Art. 30 führt acht Verarbeitungstätigkeiten. Die Kennzeichen oben zeigen: eine mit besonderen
Kategorien, eine mit Drittland. Die Kundenkontakte aus dem Vertrieb stehen unter „CRM / Kunden- und
Interessentenverwaltung“, mit dem Zusatz „Drittland“ und Risiko „mittel“. Alle Einträge sind veröffentlicht und zu 100 %
vollständig. Für die Aufsicht lässt sich das Verzeichnis als BfDI-Export in XLSX, CSV oder PDF ausgeben.

![Liste der Verarbeitungstätigkeiten mit Rechtsgrundlage, Risiko und Vollständigkeit](img/data-protection/05-verarbeitungen.png)

## 6. Die Verarbeitung hinter den Kundenkontakten

Auf der Seite der CRM-Verarbeitung steht oben ein Hinweis: Ein Auftragsverarbeiter ist beteiligt, aber kein Lieferant
verknüpft, Art. 28 verlangt einen schriftlichen AVV. Vollständigkeit 100 %, Restrisiko mittel, DSFA „nicht
erforderlich“. Verantwortlich ist der Vertrieb. Es gibt einen Reiter „TIA“ für die Drittlandübermittlung.

![Verarbeitung CRM mit Hinweis auf fehlenden Auftragsverarbeiter und DSFA-Status](img/data-protection/06-verarbeitung.png)

## 7. Die Folgenabschätzung, die zur Prüfung ansteht

Die DSFA „KI-gestütztes Bewerber-Screening (Resume Parser)“ steht „In Prüfung“. Das Ausgangsrisiko ist hoch, das
Restrisiko mittel. Die Konsultation der Datenschutzbeauftragten ist eingetragen, eine Konsultation der Aufsichtsbehörde
nicht erforderlich. Ein Hinweis meldet, die Abdeckung der Gewährleistungsziele des Standard-Datenschutzmodells liege
bei 0 %. Schaltflächen zum Genehmigen oder Ablehnen fehlen hier: Das ist laut Ablauf Sache der Rolle CISO.

![DSFA zum Bewerber-Screening mit Status, Risiko und Konsultationen](img/data-protection/07-dsfa.png)

## 8. Einwilligungen

Zuletzt die Einwilligungsverwaltung: sechs Einwilligungen, vier aktiv, eine ausstehend, eine widerrufen. Zu jeder steht,
für welche Verarbeitung sie gilt und wie lange sie her ist. Fünf sind verifiziert. Die sechste
wartet noch darauf; das Verifizieren ist der Datenschutzbeauftragten vorbehalten.

![Einwilligungsverwaltung mit Status, Verarbeitungstätigkeit und Verifizierung](img/data-protection/08-einwilligungen.png)

## Was diese Rolle nicht darf oder nicht sieht

- DSFA genehmigen, ablehnen oder zur Überarbeitung zurückgeben: Der Ablauf `config/workflows/dpia.yaml` nennt dafür
  ROLE_CISO mit Vier-Augen-Prinzip. Die DSB reicht ein (ROLE_DPO) und trägt die Konsultation ein.
- Administration: ROLE_ADMIN erbt ROLE_DPO nicht, umgekehrt erbt ROLE_DPO nur ROLE_MANAGER
  (`config/packages/security.yaml`).
- Akten über einzelne Personen (Datenpanne, Betroffenenanfrage) lesen nur Manager und die Verantwortlichen
  (`PersonalDataRecordVoter`).

## Weiter

- Derselbe Vorfall aus Sicht der ISB, die die NIS-2-Frühwarnung vorbereitet: [ISB](isb-practitioner.md)
- Die Vorfallakte mit den Kommentaren, wie sie die externe Auditorin sieht: [Externe Auditorin](auditor-external.md)
- Wer bei welcher Frist erinnert wird: [Fristen und Verantwortung](../DEADLINES_AND_RESPONSIBILITY.md)
- Die Dashboards der Rollen: [Persona-Dashboards](../user-guide/PERSONA_DASHBOARDS.md)
