# ISB: Die NIS-2-Frühwarnung vorbereiten und das Überwachungsaudit absichern

Sabine Wagner ist Informationssicherheitsbeauftragte der Musterwerk GmbH und arbeitet dem CISO zu. Die ISB ist
angemeldet mit `ROLE_ISB`, das die Rechte von `ROLE_MANAGER` einschließt. Gestern hat jemand im Vertrieb Zugangsdaten
auf einer gefälschten Anmeldeseite eingegeben. Heute früh hat Thomas Becker aus der IT die Anmeldungen geprüft. Sabine
Wagner bereitet die NIS-2-Frühwarnung vor und hält nebenbei den Stand für das Überwachungsaudit in knapp zwei Wochen
zusammen.

[← Übersicht](README.md)

## 1. Sabine Wagner sieht, was heute Frist hat

![Mein Tag mit vier Meldepflichten und der NIS-2-Frühwarnung, noch 3 Stunden](img/isb-practitioner/01-mein-tag.png)

„Mein Tag“ sammelt die Pflichten aus allen Modulen. Oben stehen vier Meldepflichten zum Phishing-Vorfall, die erste
ist die NIS-2-Frühwarnung mit „noch 3 h“. Dazu kommen eine Änderung zur Freigabe, zwei wiederkehrende Pflichten und
fünf Vorschläge. Alle Meldepflichten tragen das Etikett „72h-Frist“, auch die 24-Stunden-Frühwarnung und der
Abschlussbericht nach einem Monat. Gemeint ist die jeweilige Restzeit
([#1441](https://github.com/moag1000/Little-ISMS-Helper/issues/1441)).

## 2. Sabine Wagner öffnet den Vorfall und prüft den Meldezeitplan

![Vorfall, Reiter NIS2 Meldezeitplan mit drei Stufen und Restzeit](img/isb-practitioner/02-vorfall-meldefristen.png)

Der Reiter „NIS2 Meldezeitplan (Artikel 23)“ führt drei Stufen: Frühwarnung (24 h), detaillierte Meldung (72 h) und
Abschlussbericht (1 Monat). Je Stufe steht die Restzeit, darunter ein Feld für den Meldezeitpunkt, die Portal-Referenz
und „Als gemeldet markieren“. Ohne Zeitpunkt gilt die Serverzeit. Liegt der Zeitpunkt deutlich zurück, verlangt das
Programm die Portal-Referenz als Begründung. Das darf, wer Manager oder für den Vorfall verantwortlich ist. Die
Bewertung „Meldepflichtig“ steht schon darüber.

## 3. Sabine Wagner liest, was die Beteiligten schon festgehalten haben

![Vorfall: Historie und drei Kommentare zum Vorfall](img/isb-practitioner/03-vorfall-abstimmung.png)

Am Ende des Vorfalls stehen die Kommentare. Thomas Becker hat geschrieben, dass es nach den geprüften Anmeldungen
einen fremden Zugriff am Nachmittag gab und danach keinen mehr. Sabine Wagner hat darunter vermerkt, dass die
Frühwarnung in Vorbereitung ist und ein Protokollauszug als Nachweis abgelegt werden soll. Prof. Dr. Andrea
Kleinschmidt prüft die Meldung nach Art. 33. Die „Statushistorie“ ist noch leer, die „Historie“ zeigt einen Eintrag.

## 4. Sabine Wagner sieht, welches Risiko dahinter steht

![Risiko Phishing-Angriff mit Asset, fünf Controls, Nachweis und Vorfall](img/isb-practitioner/04-risiko-phishing.png)

Das Risiko „Phishing-Angriff auf Mitarbeiter“ ist in Behandlung, Verantwortlicher ist Thomas Becker. Das Restrisiko
steht bei „Mittleres Risiko (9)“, das Risiko vor Maßnahmen bei „Critical (20)“. Unter „Verknüpfungen“ hängen ein
Asset, fünf Controls mit ihrem Umsetzungsgrad (zwischen 40 % und 100 %), ein Nachweis und der Vorfall. Unter „Letzte
Überprüfung“ steht der nächste Termin, die Status- und Stufenwerte sind englisch
([#1448](https://github.com/moag1000/Little-ISMS-Helper/issues/1448)).

## 5. Sabine Wagner prüft die Maßnahme, die den Angriff abfangen soll

![Control A.8.5 Secure authentication, in Arbeit, ohne Nachweis](img/isb-practitioner/05-massnahme-mfa.png)

A.8.5 „Secure authentication“ ist „In Arbeit“, verantwortlich ist Thomas Becker. Verknüpft sind drei Assets und drei
Risiken, darunter das Phishing-Risiko. Nachweise gibt es keine, „Nachweis hochladen“ steht bereit. Ein Alva-Tipp weist
darauf hin, dass das Control mit Risiken keiner Anforderung eines Rahmenwerks zugeordnet ist („Anforderungs-Mappings
ergänzen“).

## 6. Sabine Wagner prüft die Anwendbarkeitserklärung

![SoA mit Exporten, Leitungsfreigabe, Geltungsbereich und Zahlen je Kategorie](img/isb-practitioner/06-soa.png)

Die SoA ist von der Leitung freigegeben. Im Geltungsbereich stehen 16 Werte, 5 Standorte, 11 Geschäftsprozesse und 10
Lieferanten. Bei den organisatorischen Controls sind 37 von 37 anwendbar und 24 umgesetzt, bei den personenbezogenen 6
von 8 und bei den physischen 9 von 14 (jeweils alle anwendbar). Oben liegen die Exporte, darunter das Audit-Workbook
als Excel, und der Link „Eingefrorene Stände“. Die jährliche Überprüfung läuft über den Pflichtenkalender.

## 7. Sabine Wagner verschafft sich einen Überblick über die Audit-Feststellungen

![Liste der Audit-Feststellungen mit Typ, Schweregrad, Status, Fälligkeit](img/isb-practitioner/07-feststellungen.png)

Die Liste zählt fünf Feststellungen, eine davon mit Schweregrad „Hoch“: „Webmail ohne zweiten Faktor“, eine
Beobachtung in Bearbeitung. Die beiden geringfügigen Nichtkonformitäten sind „Konten ausgeschiedener Mitarbeitender
noch aktiv“ und „Jahresbewertung eines kritischen Lieferanten fehlt“. Die sichtbaren Zeilen gehören alle zum Audit
„Zugriffsrechte und Lieferantenzugänge“ und haben eine Fälligkeit.

## 8. Sabine Wagner öffnet die Feststellung zu den Konten

![Feststellung F-01 mit Beschreibung, Nachweis und CAPA-Abschnitt](img/isb-practitioner/08-feststellung.png)

F-01 bezieht sich auf A.5.18. Beschrieben ist, dass zwei von 25 geprüften Konten 19 und 34 Tage nach dem Austritt noch
aktiv waren. Als Nachweis steht die Austrittsliste der Personalabteilung gegen Active Directory. Die Ursache im
CAPA-Abschnitt: Austritte kamen per E-Mail statt über das Ticketsystem in die IT. „Frist Korrekturmaßnahme“ und
„Wirksamkeitsprüfung am“ sind in diesem Abschnitt leer. Die Korrekturmaßnahmen selbst stehen auf einem eigenen Reiter.

## 9. Sabine Wagner prüft, welche wiederkehrenden Pflichten anstehen

![Pflichtenkalender mit zwölf Pflichten, die erste überfällig](img/isb-practitioner/09-pflichtenkalender.png)

Der Pflichtenkalender führt Normpflichten, für die kein Datensatz ein Datum trägt. Die erste, „Privilegierte
Zugriffsrechte prüfen“ (ISO 27001 A.8.2), ist überfällig und liegt bei Sabine Wagner. Die zweite,
„NIS-2-Risikomanagementmaßnahmen überprüfen“, liegt bei ISB und CISO und verlangt die Billigung durch die Leitung.
„Erledigt“ mit Nachweis schiebt die nächste Fälligkeit um das Intervall. Die Leitung entscheidet darüber auf ihrer
eigenen Seite ([Leitungs-Sicht](top-management.md)).

## 10. Sabine Wagner hält den Stand für das Audit fest

![Audit-Freeze Stand für das Überwachungsaudit mit Hash und Integritätsprüfung](img/isb-practitioner/10-stichtag.png)

Der Audit-Freeze „Stand für das Überwachungsaudit“ gehört zum Rahmenwerk ISO 27001. Die Notiz sagt, dass der Stichtag
mit der Zertifizierungsstelle vereinbart ist. Der Inhalt ist versiegelt, der SHA-256-Hash steht auf der Seite, und das
Programm meldet „Integrität verifiziert“. „PDF erzeugen“ macht daraus eine PDF-Datei. Neue Freezes legen Manager an,
lesen dürfen Auditoren ([Auditor-Sicht](auditor-external.md)).

## Was diese Rolle nicht darf oder nicht sieht

- Leitungsentscheidungen billigen oder ablehnen: das kann nur `ROLE_TOP_MGMT`, auch Admins erben die Rolle nicht
  (`src/Controller/ManagementDecisionController.php`).
- Das CISO- und das Leitungs-Dashboard öffnen: `ROLE_ISB` erreicht `ROLE_CISO` nicht, die Leitungsansicht gilt für
  Leitung, CISO, Compliance-Manager und Konzern-CISO (`src/Security/Voter/TenantScopedAdminVoter.php`).
- Die Freigabe der Sofortreaktion beim Vorfall mit hoher Schwere erteilen: Der Schritt ist `ROLE_CISO` zugewiesen
  (`config/workflows/regulatory/incident_high_severity.yaml`) und steht in Sabine Wagners „Mein Tag“ nicht.

## Weiter

- Dieselbe Lage aus Sicht des CISO, der den Vorfall freigibt: [CISO-Sicht](ciso-executive.md)
- Dieselbe Lage aus Sicht der Datenschutzbeauftragten, die die Meldung nach Art. 33 prüft:
  [Datenschutz-Sicht](data-protection.md)
- Wer den Stichtag später prüft: [Auditor-Sicht](auditor-external.md)
- Doku: [Mein Tag](../user-guide/MEIN_TAG.md), [Fristen und Zuständigkeit](../DEADLINES_AND_RESPONSIBILITY.md),
  [NIS-2](../NIS2.md)
