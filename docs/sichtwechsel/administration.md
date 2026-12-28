# Administration: Wer kommt noch hinein, der nicht mehr soll?

**Anlass.** Mira Lindner betreut die Anwendung bei der Musterwerk GmbH: Konten, Rollen, Module, Sicherung. Das interne Audit
hat aktive Konten von Ausgeschiedenen gefunden (Feststellung F-01), und seit gestern ist der Umgang mit Zugangsdaten überall
Thema. Die Frage des Tages: Ist hier alles aufgeräumt, bevor in zwölf Tagen die Auditorin kommt?

[← Übersicht](README.md)

## 1. Gibt es etwas Dringendes?

![Admin-Dashboard mit 14 Benutzern, Sitzungen, Rahmenwerken und Schnellaktionen](img/administration/01-verwaltung.png)

Auf den ersten Blick nicht: 14 Benutzer, alle aktiv, zehn Sitzungen in den letzten 24 Stunden. „Alle aktiv“ ist aber genau
das, was stutzig macht. Die beiden auffälligen Knöpfe rechts betreffen Normkataloge. Die gehören zur Compliance, nicht zur
Verwaltung.

## 2. Wer hat hier ein Konto?

![Benutzerliste mit Rollen, Anmeldeweg, Status und letzter Anmeldung](img/administration/02-benutzer.png)

Die Liste zeigt je Konto die Rollen und die letzte Anmeldung. Mira Lindner sucht nach langen Pausen. Fast alle haben sich in
den letzten Tagen angemeldet. Ein Konto weiter unten in der Liste nicht.

## 3. Was ist mit Dirk Pohl?

![Konto Dirk Pohl, Einkauf, aktiv, letzte Anmeldung vor gut zwei Monaten](img/administration/03-ausgeschieden.png)

Dirk Pohl aus dem Einkauf hat sich seit gut zwei Monaten nicht angemeldet. Ein Anruf in der Personalabteilung klärt, warum:
ausgeschieden. Das Konto ist trotzdem aktiv. Es ist einer der beiden Fälle aus F-01. Das andere Konto wurde noch während des
Audits gesperrt, dieses blieb liegen, weil alle auf den neuen Ablauf warteten. Mira Lindner deaktiviert es. Löschen wäre
falsch, denn das entfernt den Namen, und frühere Einträge sollen zuzuordnen bleiben.

## 4. Hat jemand mehr Rechte als nötig?

![Rollenliste mit 13 Systemrollen, Zahl der Berechtigungen und der Benutzer](img/administration/04-rollen.png)

Die Spalte „Benutzer“ zeigt, wo sich das Nachsehen lohnt: zwei Konten mit voller Administration, zwei als Auditor. Volle
Administration haben Mira Lindner und das Betriebskonto „System Verwaltung“, das passt. Eines der beiden Auditorenkonten
gehört der externen Auditorin und soll mit dem Audit enden: Mira Lindner trägt am Konto unter „Zugang befristet bis“ den
letzten Tag ein. Neue Aufgaben im Haus bekommen eine der 13 vorhandenen Rollen; eigene Rollen sind selten nötig.

## 5. Reicht ein Passwort?

![Sicherheitseinstellungen mit Mindestlänge 12 und Auswahl der Rollen mit MFA-Pflicht](img/administration/05-sicherheit.png)

Seit gestern stellt diese Frage niemand mehr. Die Mindestlänge steht auf zwölf Zeichen, ändern kann sie nur, wer die
Installation betreibt. Einen zweiten Faktor richtet jede Person im eigenen Profil ein. Mira Lindner beginnt beim eigenen
Konto und bittet alle mit Schreibrechten, es bis zum Audit ebenso zu machen. Danach soll der Betrieb die Pflicht für diese
Rollen einschalten. Das wirkt sofort: Wer dann noch keinen zweiten Faktor hat, kommt erst nach dem Einrichten weiter.

## 6. Und wenn morgen alles weg ist?

![Seite „Backup & Wiederherstellung“ mit Erstellen, Hochladen und Liste der Sicherungen](img/administration/06-sicherung.png)

Dann hilft eine Sicherung, die nicht auf demselben Server liegt. „Backup jetzt erstellen“ legt eine Datei an, die Mira
Lindner herunterlädt und getrennt ablegt. Vor jedem Update gehört das dazu. Eine hochgeladene Datei lässt sich zuerst
prüfen, ohne etwas zu überschreiben.

## 7. Warum sieht das Menü so voll aus?

![Modul-Verwaltung mit 45 aktiven Modulen](img/administration/07-module.png)

Weil alle 45 Module eingeschaltet sind. 13 davon gehören fest dazu, der Rest ist Auswahl. Was niemand nutzt, etwa MaRisk für
Banken in einem Fertigungsbetrieb, lässt sich abschalten. Die Seiten verschwinden aus dem Menü, die Daten bleiben. Mira
Lindner legt der ISB eine Liste vor, statt es allein zu entscheiden.

## 8. Kann ich belegen, was ich heute getan habe?

![Audit Log mit Zahl der Einträge je Aktion und Knopf zum Prüfen der Kette](img/administration/08-protokoll.png)

Ja. Jede Änderung steht im Protokoll, auch das deaktivierte Konto. „HMAC-Kette verifizieren“ prüft, ob jemand nachträglich
etwas verändert hat. Die Auditorin wird danach fragen, also lässt Mira Lindner die Prüfung heute einmal laufen.

## Ergebnis

- **Erledigt:** ein vergessenes Konto deaktiviert, Sicherung erstellt, Protokoll geprüft.
- **Gemeldet:** Sperrung mit Zeitpunkt an Thomas Becker, der F-01 verantwortet, und an die ISB.
- **Angestoßen:** zweiter Faktor für alle mit Schreibrechten, Pflicht je Rolle beim Betrieb beantragt.
- **Offen:** Liste der Module, die niemand braucht.

## Rechte dieser Rolle

- Mira Lindner arbeitet mit `ROLE_ADMIN`: Konten, Module und Sicherung der eigenen Organisation. Rollen lassen sich ansehen,
  ändern kann sie nur `ROLE_SUPER_ADMIN`.
- Instanzweite Einstellungen wie die Passwortlänge, die Rollen mit MFA-Pflicht und die Überwachung des Servers gehören
  `ROLE_SUPER_ADMIN`.
- Eine Wiederherstellung durch die Organisation lässt Nachweise und Freigaben unverändert; das vollständige Zurückspielen
  kann nur der Betrieb der Instanz ([Admin-Handbuch](../ADMIN_GUIDE.md)).
- Administration ersetzt weder die Leitung noch den Datenschutz: Beide Rollen müssen eigens vergeben werden.

## Weiter

- Warum das Konto überhaupt offen blieb: [QM-Beauftragter](quality-manager.md)
- Wie eine Auditorin dieselbe Stelle prüft: [Externe Auditorin](auditor-external.md)
- Verwaltung, IT und ISMS in einer Hand: [Kleine GmbH](small-company.md)
- Doku: [Admin-Handbuch](../ADMIN_GUIDE.md), [Modul-Aktivierung](../user-guide/MODULE_AKTIVIERUNG.md)
