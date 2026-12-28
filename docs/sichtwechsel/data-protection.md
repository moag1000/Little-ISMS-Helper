# Datenschutz: Müssen wir melden?

**Anlass.** Prof. Dr. Andrea Kleinschmidt ist Datenschutzbeauftragte der Musterwerk GmbH. Über ein gekapertes Konto im
Vertrieb waren gestern rund 310 Kundenkontakte erreichbar. Bei hohem Zeitdruck sind zwei Fragen zu beantworten: Muss die
Aufsichtsbehörde informiert werden (Art. 33 DSGVO)? Und müssen es auch die Betroffenen (Art. 34)?

[← Übersicht](README.md)

## 1. Was läuft gerade?

![DSB-Dashboard mit einer offenen Datenpanne und laufender 72-Stunden-Frist](img/data-protection/01-dsb-dashboard.png)

Eine Datenpanne, und ihre 72 Stunden laufen. Eine Folgenabschätzung in Prüfung und ein Verfahren, dem sie noch fehlt, können
bis morgen warten.

## 2. Wie viel Zeit bleibt, und was ist passiert?

![Datenpanne „Zugriff auf ein Vertriebspostfach nach Phishing“, 51 Stunden, 310 Personen](img/data-protection/02-datenpanne.png)

51 Stunden. Die Akte ist aus dem Vorfall der IT entstanden, Beschreibung und Zeitpunkt sind schon da. Betroffen sind 310
Personen, die Akte ist zu 70 % vollständig. Die Frist zählt ab dem Zeitpunkt, zu dem die Panne bekannt wurde, nicht ab
heute.

## 3. Melden: ja oder nein?

![Bewertung: Meldung nach Art. 33 erforderlich, Benachrichtigung nach Art. 34 nicht](img/data-protection/03-datenpanne-meldung.png)

**Art. 33: ja.** Jemand Fremdes hatte Zugriff auf Namen, Adressen und Telefonnummern. Ein Risiko für die Betroffenen, etwa
durch gezielte Betrugsversuche, lässt sich nicht ausschließen, also wird gemeldet.

**Art. 34: vorläufig nein.** Nach heutigem Stand geht es um geschäftliche Kontaktdaten, ohne Bankdaten und besondere
Kategorien, und der Zugang ist gesperrt. Entscheidend ist, welche Nachrichten abgerufen wurden. Liegt das Ergebnis der
Protokolle vor, wird neu bewertet. Auch die Abwägung gehört in die Akte (Art. 33 Abs. 5).

Der Umfang der abgerufenen Nachrichten steht noch nicht fest. Das ist kein Grund zu warten: Art. 33 Abs. 4 erlaubt, Angaben
nachzureichen. „Aufsichtsbehörde benachrichtigen“ auf der Akte hält Behörde, Meldeweg und Aktenzeichen fest. Die Meldung
selbst geht über das Portal der Behörde.

## 4. Wessen Daten sind das eigentlich?

![Verarbeitung „CRM / Kunden- und Interessentenverwaltung“ mit Hinweis auf fehlenden Auftragsverarbeiter](img/data-protection/04-verarbeitung.png)

Die Kontakte im Postfach gehören zur Kundenverwaltung im CRM. Im Verzeichnis der Verarbeitungstätigkeiten stehen Zwecke und
Zuständigkeit bereit, das hilft für die Meldung. Dabei fällt eine Lücke auf: Ein Auftragsverarbeiter ist beteiligt, nämlich
der Anbieter des CRM, aber kein Lieferant verknüpft. Ob es den Vertrag nach Art. 28 gibt, klärt Prof. Dr. Kleinschmidt mit
dem Vertrieb. Die Behörde könnte danach fragen.

## 5. Was hat noch eine Frist?

![Betroffenenanfrage nach Art. 20 mit Frist und Aktionen](img/data-protection/05-betroffenenanfrage.png)

Eine Kundin möchte ihre Daten aus dem Ersatzteil-Shop in einem gängigen Format haben (Art. 20). Dafür gilt ein Monat, elf
Tage sind übrig. Die Identität ist geprüft, der Export erzeugt. Vor dem Versand fehlt noch der Blick darauf, ob Daten
Dritter enthalten sind (Art. 20 Abs. 4). Das wird diese Woche erledigt, nicht heute.

## 6. Was wartet auf eine Einschätzung?

![DSFA zum Bewerber-Screening, in Prüfung, initiales Risiko hoch, Restrisiko mittel](img/data-protection/06-dsfa.png)

Die Personalabteilung möchte Bewerbungen mit KI vorsortieren. Die Folgenabschätzung ist in Prüfung, die Stellungnahme der
Datenschutzbeauftragten eingetragen. Der Hinweis oben stimmt nachdenklich: Die sieben Gewährleistungsziele des
Standard-Datenschutzmodells sind noch nicht bewertet. Vorher sollte niemand freigeben.

## Ergebnis

- **Empfohlen:** Meldung an die Aufsicht ja, Benachrichtigung der Betroffenen vorläufig nein. Entschieden hat die
  Geschäftsführung, am Telefon, und ist der Empfehlung gefolgt.
- **Heute noch:** Erstmeldung im Portal der Behörde, Aktenzeichen eintragen. Die 51 Stunden auszureizen bringt nichts.
- **Nachreichen:** Umfang der abgerufenen Nachrichten, sobald die IT ihn kennt.
- **Diese Woche:** Datenexport für die Kundin, Vertrag zum CRM klären.

## Rechte dieser Rolle

- Prof. Dr. Kleinschmidt arbeitet mit `ROLE_DPO`. Akten über Personen, also Datenpannen und Betroffenenanfragen, sehen nur
  Personen mit Manager-Rechten und die jeweils Verantwortlichen. Administratoren erben die Rolle nicht.
- Eine DSFA reicht die Datenschutzbeauftragte ein; genehmigen muss sie der CISO (`ROLE_CISO`), mit zweiter Person.

## Weiter

- Gleicher Auslöser, andere Behörde, kürzere Frist: die NIS-2-Meldung bei der [ISB](isb-practitioner.md)
- Was die IT dazu beiträgt: [IT-Leitung](it-lead.md)
- Doku: [Fristen und Verantwortung](../DEADLINES_AND_RESPONSIBILITY.md)
