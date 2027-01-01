# IT-Leitung: Was muss heute gemacht werden, und was davon ist Papier?

**Anlass.** Thomas Becker leitet die IT der Musterwerk GmbH. Gestern hat jemand im Vertrieb Zugangsdaten auf einer
gefälschten Anmeldeseite eingegeben. Das Konto ist gesperrt, die Anmeldungen sind geprüft. Heute geht es um zwei Fragen: Was
ist technisch noch offen, und was davon müssen andere aus dem ISMS wissen, ohne dass es doppelt aufgeschrieben wird?

[← Übersicht](README.md)

## 1. Was liegt heute bei mir?

![Mein Tag mit einem überfälligen Risiko-Review, einer Schwachstelle und sechs Vorschlägen](img/it-lead/01-mein-tag.png)

Drei Dinge: ein Risiko-Review, eine Schwachstelle, sechs Vorschläge. Das Review zum „Ausfall des Datenbankservers“ ist seit
sieben Tagen überfällig, das sieht er heute an und bestätigt es. Die 30 anderen Kategorien sind leer. Meldefristen stehen
hier nicht, die liegen bei ISB und Datenschutz.

## 2. Was weiß das System über gestern?

![Vorfall Phishing mit fünf betroffenen Systemen, einem Risiko und laufender Freigabe](img/it-lead/02-vorfall.png)

Der Vorfall ist in Untersuchung, die Freigabe der Sofortreaktion liegt beim CISO. Fünf betroffene Systeme sind verknüpft,
vom CRM bis zum Mailserver. Thomas Becker ergänzt als Kommentar, was die Prüfung der Anmeldungen ergeben hat: ein fremder
Zugriff am Nachmittag, danach keiner mehr. ISB und Datenschutz arbeiten in derselben Akte weiter. Das ist sein ganzer
Bericht.

## 3. Warum hat das überhaupt funktioniert?

![Maßnahme A.8.5 sichere Anmeldung, in Arbeit, kein Nachweis](img/it-lead/03-zweiter-faktor.png)

Weil der Webmail-Zugang noch ohne zweiten Faktor lief. Die Maßnahme dazu (A.8.5) steht auf „In Arbeit“, verantwortlich ist
Thomas Becker. Mailserver, ERP, Kundendatenbank und Laptops hängen daran, dazu drei Risiken, darunter Phishing. Ein Nachweis
fehlt. Ein Export der Anmelderichtlinie, der den erzwungenen zweiten Faktor zeigt, genügt, ein Konzeptpapier braucht es
nicht.

## 4. Wann ist das zu?

![Behandlungsplan „Zweiter Faktor für alle Postfächer“, 45 %, 37 Tage bis zum Ziel](img/it-lead/04-plan.png)

Der Plan steht bei 45 %, es bleiben 37 Tage. Nach gestern zieht Thomas Becker den Vertrieb vor: ab Montag, alle anderen wie
geplant. Der Plan zeigt auch, was Technik allein nicht löst: Die Schulung der Belegschaft (A.6.3) steht bei 40 %.

## 5. Gibt es noch eine offene Tür?

![Schwachstelle in Outlook, kritisch, in Behebung](img/it-lead/05-schwachstelle.png)

Ja. Eine kritische Lücke in Outlook ist in Behebung. Eine präparierte E-Mail reicht aus, um sie auszunutzen, und nach
gestern ist mit weiteren zu rechnen. Verknüpft sind die Laptops der Mitarbeitenden. Ist das Update verteilt, setzt Thomas
Becker den Status auf behoben, und der Eintrag verschwindet aus „Mein Tag“.

## 6. Welche Systeme haben wir, und wer ist zuständig?

![Asset-Liste mit 16 Einträgen, zehn davon kritisch](img/it-lead/06-assets.png)

Sechzehn Assets, zehn davon kritisch, jedes mit Verantwortlichen, Schutzbedarf und Zahl der Risiken. Die Liste ist kein
zweites Inventar für jede Maus im Haus. Sie enthält, was für die Sicherheit zählt. Der Hinweis oben nennt ein kritisches
System ohne Risiko: Das klärt Thomas Becker mit der ISB.

## 7. Muss ich unsere Tabellen abtippen?

![Import-Übersicht mit Kacheln für Assets, Risiken, Schwachstellen, Patches und mehr](img/it-lead/07-import.png)

Nein. Assets, Schwachstellen, Patches, Lieferanten und vieles mehr lassen sich aus Excel oder CSV einlesen. Vor dem
Schreiben zeigt der Assistent eine Vorschau. Thomas Becker nimmt die Geräteliste aus dem Verwaltungswerkzeug und ergänzt
zwei Angaben, die dort fehlen: Art und Schutzbedarf. Beim nächsten Hochladen werden bekannte Einträge aktualisiert, nicht
verdoppelt.

## 8. Was kommt mit den Quantencomputern auf uns zu?

![Kryptoinventar mit sechs Einträgen, drei davon klassisch mit Fristen Ende 2030, 2031 und 2035](img/it-lead/08-kryptoinventar.png)

Drei Umstellungen, keine davon heute. Das Kryptoinventar liest aus dem eingetragenen Verfahren, was ein Quantencomputer
brechen könnte, und setzt das Datum dazu, das das BSI empfiehlt. Zuerst kommt der Fernzugriff auf das CAD-System dran,
bis Ende 2030, weil dort vertrauliche Konstruktionsdaten liegen. Die Fernwartung folgt bis Ende 2031, die Signatur der
Steuerungssoftware bis Ende 2035. Beim Ersatzteil-Shop hat der Hoster schon umgestellt, die Datensicherung ist nicht
betroffen.

Offen ist das E-Mail-Gateway: „TLS 1.2“ allein sagt nicht, wie die Schlüssel ausgetauscht werden. Der Eintrag gilt deshalb
als nicht eingeordnet und nicht als erledigt. Thomas Becker hat beim Anbieter nachgefragt. Eigene Verfahren sucht er keine
aus, er fragt die Hersteller nach ihrem Zeitplan.

## Ergebnis

- **Erledigt:** Anmeldungen geprüft und dokumentiert, Review bestätigt.
- **Zugesagt:** zweiter Faktor für den Vertrieb ab Montag, für alle in 37 Tagen.
- **Offen:** Outlook-Update verteilen, Protokollauszug als Nachweis ablegen, Auskunft zum E-Mail-Gateway.
- **Papier, das entfällt:** ein eigener Bericht zum Vorfall, ein zweites Inventar, ein Konzept zum zweiten Faktor.
- **Weiter bei:** ISB (Frühwarnung an die Behörde), CISO (Freigabe der Sofortreaktion), Leitung (48.000 € für die Netztrennung
  der Linien 3 und 4).

## Rechte dieser Rolle

- Thomas Becker arbeitet mit `ROLE_MANAGER`: Assets, Risiken, Maßnahmen, Vorfälle und Schwachstellen anlegen und bearbeiten,
  Daten importieren.
- Benutzerkonten und Module verwaltet die [Administration](administration.md) (`ROLE_ADMIN`). In kleineren Häusern ist das
  oft dieselbe Person mit beiden Rollen.
- Die Freigabe der Sofortreaktion erteilt `ROLE_CISO`, das Budget für die Netztrennung die Leitung (`ROLE_TOP_MGMT`).

## Weiter

- Wer aus denselben Angaben die Meldung an die Behörde macht: [ISB](isb-practitioner.md)
- Das Konto eines ausgeschiedenen Kollegen, das noch aktiv ist: [Administration](administration.md)
- Alles in einer Hand: [Kleine GmbH](small-company.md)
- Doku: [Mein Tag](../user-guide/MEIN_TAG.md), [Eine Liste, nicht zwei](../user-guide/EINE_LISTE.md)
