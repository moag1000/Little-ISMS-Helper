# Neuer Umsetzer: sich einarbeiten und die eigenen zwei Aufgaben erledigen

Jonas Keller ist neu im ISMS-Team und kommt aus dem Qualitätsmanagement. Angemeldet ist Keller mit
`ROLE_USER`, ohne weitere Rolle. In knapp zwei Wochen kommt das Überwachungsaudit nach ISO 27001. Keller hat dafür
zwei eigene Aufgaben: das Control A.8.9 und eine Korrekturmaßnahme zur Audit-Feststellung F-01. Vorher muss geklärt
sein, wo was im Tool steht.

## 1. Keller öffnet „Mein Tag“ und findet die Einweisung

Oben steht ein Banner „Einweisung für Neu-Nutzer“ mit „10 Schritte · ca. 5 Min · jederzeit überspringbar“, dazu „Tour
starten“ und „Nicht wieder fragen“. Darunter steht eine einzige Pflicht: das Training „Einstieg ins ISMS für neue
Mitarbeitende“ (ISO 27001 7.2 / 7.3), in 5 Tagen fällig. Alle anderen 31 Kategorien melden keine offenen Punkte.

![Mein Tag mit Banner „Einweisung für Neu-Nutzer“ und der Kachel „Trainings offen“ mit einem Eintrag](img/implementer-junior/01-erster-login.png)

## 2. Die Tour-Übersicht zeigt, was es sonst noch gibt

Die Seite „Einweisungs-Touren“ führt rollenbezogene Touren auf, darunter „Einweisung für Neu-Nutzer“ (10 Schritte, 5
min), „Einweisung für ISB“ und „Einweisung für BCM“. Sie ist als ruhige Referenz gedacht und lässt sich drucken, die
interaktive Tour läuft im Tool selbst. Laut Seitentext taugt der Ausdruck auch als Nachweis zu ISO 27001 A.6.3. Für
den Einstieg ist die Tour für Neu-Nutzer gedacht.

![Seite „Einweisungs-Touren“ mit Karten für Neu-Nutzer, Compliance-Manager, CISO, ISB, Risk-Owner, Auditoren, Leitung](img/implementer-junior/02-tour.png)

## 3. Keller bestätigt die ISMS-Leitlinie

Unter „Offene Richtlinien-Quittierungen“ wartet „ISMS-Leitlinie_v3.0.pdf“, die Leitlinie der Geschäftsführung (ISO
27001 A.5.1). Neben „Richtlinie ansehen und quittieren“ steht „Kenntnisnahme bestätigen“. Das Bestätigen geht auch,
ohne die Richtlinie geöffnet zu haben; der Controller verlangt das Ansehen nicht
(`PolicyAcknowledgementController.php`). Gespeichert wird der Weg („Klick im Browser“) und die IP-Adresse.

„Mein Tag“ hat diese offene Bestätigung nicht gezeigt, nur das Training. Das ist ein bekannter Mangel:
[#1440](https://github.com/moag1000/Little-ISMS-Helper/issues/1440).

![Offene Richtlinien-Quittierungen mit „ISMS-Leitlinie_v3.0.pdf“ und der Schaltfläche „Kenntnisnahme bestätigen“](img/implementer-junior/03-richtlinie-bestaetigen.png)

## 4. Im Glossar schlägt Keller Begriffe nach

Das „ISMS-Glossar“ hat ein Suchfeld, einen Kategorie-Filter und aufklappbare Begriffe: ISMS, Asset, Control, SoA, CIA,
Scope, Kontext der Organisation, Annex A. Der Einleitungstext verspricht Analogien zu ISO 9001, wo es sie gibt. Die
Texte sind teils in Ersatzschreibung gesetzt („Verfuegbarkeit“, „Zuruecksetzen“); das gehört zu
[#1449](https://github.com/moag1000/Little-ISMS-Helper/issues/1449).

![ISMS-Glossar mit Suchfeld, Kategorie-Filter und den Grundbegriffen ISMS, Asset, Control, SoA, CIA](img/implementer-junior/04-glossar.png)

## 5. Die ISO-9001-Brücke übersetzt das Vorwissen

„Von ISO 9001 zu ISO 27001“ stellt in einer Tabelle gegenüber, was Keller aus 9001 kennt, wie es in 27001 heißt, wo es
im Tool liegt und welche Norm-Stelle gilt. Beispiel: „Internes Audit (9.2)“ wird „Internes ISMS-Audit“, Modul „Audit“,
ISO 27001 9.2. Zwei Zeilen führen in die falsche Richtung ([#1460](https://github.com/moag1000/Little-ISMS-Helper/issues/1460)). „CAPA (Korrekturmassnahmen)“ führt zum
Risikobehandlungsplan, „Nichtkonformitaet (10.2)“ zum Sicherheitsvorfall. Die Korrekturmaßnahme aus Schritt 7 hängt
aber an einer Audit-Feststellung und liegt in keinem der beiden Module. Die Modulnamen in der Spalte „Wo im Tool“ sind
teils englisch („Treatment Plans“, „Supplier-Modul“).

![Seite „Von ISO 9001 zu ISO 27001“ mit der Tabelle Konzept-Mapping 9001 nach 27001, Spalten Tool-Modul und Norm](img/implementer-junior/05-bruecke-9001.png)

## 6. Keller öffnet das eigene Control A.8.9

Das Control „Configuration management“ ist die Aufgabe aus der SoA: Status „In Arbeit“, Verantwortlich Jonas Keller,
Implementierungsgrad 60 %, Anwendbarkeit „Ja“. Unter „Verknüpfungen“ steht überall 0: keine Assets, Risiken, Nachweise
oder Vorfälle. Ein Link „Nachweis hochladen“ steht direkt daneben. Nachweise sind also noch keine hinterlegt, obwohl
der Reiter „Nachweise“ und der Reiter „Wirksamkeits-Check (ISO 27001 §9.1)“ auf der Seite stehen. Die Beschreibung des
Controls ist englisch.

„Control bearbeiten“ steht auf der Seite, weil Keller für das Control verantwortlich ist (`ControlVoter::EDIT`).
Andere Controls sind für `ROLE_USER` nur lesbar.

![Control A.8.9 Configuration management, Status In Arbeit, Verantwortlich Jonas Keller, ohne verknüpfte Nachweise](img/implementer-junior/06-meine-massnahme.png)

## 7. Die Korrekturmaßnahme gehört zur Feststellung F-01

„Austritte nur noch über das Ticketsystem“ ist die Maßnahme zur Feststellung „Konten ausgeschiedener Mitarbeitender
noch aktiv“. Sie steht „In Bearbeitung“, verantwortlich ist Keller. Die Beschreibung legt fest: HR legt bei jeder
Kündigung ein Ticket mit Austrittsdatum an, die Sperrung läuft am letzten Arbeitstag automatisch. Als Ursache steht
„Kein festgelegter Meldeweg zwischen HR und IT“. Controls sind keine verknüpft, Historie und Statusübergänge sind
leer, Kommentare gibt es noch keine. Einen Reiter „Wirksamkeitsbewertung“ gibt es.

![Korrekturmaßnahme „Austritte nur noch über das Ticketsystem“ mit Beschreibung, Ursachenanalyse und Status](img/implementer-junior/07-korrekturmassnahme.png)

## 8. Zum Schluss legt Keller ein Asset an

„Neues Asset“ ist in neun Abschnitte gegliedert, links als Navigation mit „0/3“, „1/5“ usw., oben „0 von 9 Abschnitten
· 0 %“. Der erste Abschnitt „Grundinformationen“ verlangt Name, Asset-Typ (vorgewählt: „Information“) und
Beschreibung. Ein Platzhalter nennt als Beispiel „Server-001 oder Laptop Marketing“. Weitere Abschnitte sind
Zuordnung, Finanzielle Informationen, Klassifizierung, Verknüpfte Verarbeitungstätigkeiten (VVT), CIA-Bewertung,
Richtlinien & Anweisungen und AI-Agent (EU AI Act). „Asset anlegen“ steht dauerhaft am unteren Rand. Die Seite ist mit
ISO 27001 A.5.9 überschrieben.

![Formular „Neues Asset“ mit Abschnittsnavigation, Abschnitt Grundinformationen und der Schaltfläche „Asset anlegen“](img/implementer-junior/08-asset-anlegen.png)

## Was diese Rolle nicht darf oder nicht sieht

- Controls bearbeiten, für die Keller nicht verantwortlich ist: `ControlVoter::EDIT` verlangt `ROLE_MANAGER`, die
  Berechtigung `control.edit` oder die Verantwortung.
- Korrekturmaßnahmen löschen: `ROLE_MANAGER` (`CorrectiveActionController.php`). Die Schaltfläche „Löschen“
  steht trotzdem auf der Seite ([#1458](https://github.com/moag1000/Little-ISMS-Helper/issues/1458)).
- Die Verwaltung (`/admin`), Rollen und Module: `ROLE_ADMIN`.

## Weiter

- Dieselbe Feststellung F-01 aus Sicht der Prüferin: [Externe Auditorin](auditor-external.md)
- Die SoA und die Feststellungen aus Sicht der ISB: [ISB](isb-practitioner.md)
- Der ausführliche Einstieg: [Junior-Implementer-Walkthrough](../JUNIOR_IMPLEMENTER_WALKTHROUGH.md), [Mein
  Tag](../user-guide/MEIN_TAG.md)
