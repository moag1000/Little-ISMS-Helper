# QM-Beauftragter: Ich kenne ISO 9001. Was ist hier anders?

**Anlass.** Jonas Keller ist Qualitätsmanagement-Beauftragter der Musterwerk GmbH und seit dieser Woche auch im ISMS-Team.
ISO 9001 sitzt, ISO 27001 ist neu. In knapp zwei Wochen kommt das Überwachungsaudit, und eine Maßnahme und eine
Korrekturmaßnahme tragen schon den Namen Keller. Die Fragen des Tages: Was davon kenne ich, was muss ich lernen, und was
wird bis zum Audit von mir erwartet?

[← Übersicht](README.md)

## 1. Was soll ich heute überhaupt tun?

![Mein Tag mit Einweisung für Neu-Nutzer, einer Richtlinie zum Bestätigen und einer Schulung](img/quality-manager/01-mein-tag.png)

Zwei Dinge: eine Richtlinie bestätigen und in sechs Tagen die Einstiegsschulung besuchen. Oben bietet ein Banner eine
Einweisung an, sechs Schritte in etwa drei Minuten. Jonas Keller startet sie; wer lieber gleich loslegt, überspringt sie.

## 2. Was kenne ich schon aus ISO 9001?

![Tabelle „Von ISO 9001 zu ISO 27001“ mit elf bekannten Begriffen und ihrem Platz im Programm](img/quality-manager/02-bruecke-9001.png)

Mehr als gedacht. Kontext, internes Audit, Managementbewertung, Dokumentenlenkung, Lieferantenbewertung und
Korrekturmaßnahme gibt es hier genauso. Die Tabelle nennt zu jedem Begriff den Platz im Programm und die Stelle in der Norm.
Neu sind vor allem zwei Dinge: Risiken werden je Asset bewertet, also danach, was ein Ausfall oder ein Datenabfluss
anrichtet, und die Anwendbarkeitserklärung (SoA). Die Tabelle stellt sie neben die Prozesslandkarte, weil beide den
Überblick geben. Der Vergleich hat Grenzen: Die SoA führt keine Prozesse auf, sondern begründet zu 93 Maßnahmen, ob sie
gelten.

## 3. Und was heißt „Control“?

![Glossar mit Suchfeld und den Grundbegriffen ISMS, Asset, Control, SoA](img/quality-manager/03-glossar.png)

Eine Sicherheitsmaßnahme, die ein Risiko senkt. Nicht zu verwechseln mit der Korrekturmaßnahme aus dem QM: Die behebt, was
schiefging. Das Glossar erklärt solche Begriffe in wenigen Sätzen und zieht, wo es geht, den Vergleich zu ISO 9001. Jonas
Keller lässt es in einem zweiten Fenster offen.

## 4. Was unterschreibe ich hier?

![Offene Richtlinien: ISMS-Leitlinie v3.0 mit „Kenntnisnahme bestätigen“](img/quality-manager/04-richtlinie-bestaetigen.png)

Die ISMS-Leitlinie der Geschäftsführung, Version 3.0. Sie ist das Gegenstück zur Qualitätspolitik. „Kenntnisnahme
bestätigen“ hält fest, wer wann bestätigt hat. Jonas Keller liest sie vorher wirklich: Im Audit fragt die Auditorin
Mitarbeitende gern, was in der Leitlinie steht.

## 5. Welche Maßnahme gehört mir?

![Maßnahme A.5.37 dokumentierte Betriebsabläufe, in Arbeit, 60 %, noch kein Nachweis](img/quality-manager/05-meine-massnahme.png)

A.5.37, dokumentierte Betriebsabläufe. Das sind Arbeitsanweisungen, also vertrautes Gelände. Die aus dem QM-Handbuch sind
übernommen, deshalb 60 %. Drei fehlen noch: der Austritt von Mitarbeitenden, das Zurückspielen einer Sicherung und der
Wechsel der Rufbereitschaft. Nachweise sind keine hinterlegt. Jonas Keller lädt die vorhandenen Anweisungen heute hoch und
schreibt als Erstes die zum Austritt. Verknüpft ist das Risiko, dass eine wichtige Person ausfällt: Was nur in einem Kopf
steht, fehlt dann.

## 6. Warum ausgerechnet der Austritt?

![Korrekturmaßnahme „Austritte nur noch über das Ticketsystem“ mit Beschreibung und Ursache](img/quality-manager/06-korrekturmassnahme.png)

Weil daran eine Feststellung aus dem internen Audit hängt: Konten von Ausgeschiedenen waren noch aktiv. Die Ursache ist kein
technischer Fehler, sondern eine Lücke im Prozess, es gab keinen festgelegten Meldeweg zwischen Personalabteilung und IT.
Das ist klassische CAPA-Arbeit. Künftig legt die Personalabteilung bei jeder Kündigung ein Ticket mit Austrittsdatum an, die
Sperrung läuft am letzten Arbeitstag automatisch. Wie in ISO 9001 reicht „umgesetzt“ nicht: Unter „Wirksamkeitsbewertung“
muss später stehen, dass es auch funktioniert.

## Ergebnis

- **Erledigt:** Leitlinie gelesen und bestätigt, Einweisung gemacht.
- **Heute noch:** vorhandene Arbeitsanweisungen als Nachweis zu A.5.37 hochladen.
- **Bis zum Audit:** Einstiegsschulung, Entwurf der Arbeitsanweisung „Austritt“. Die Abstimmung mit Personalabteilung und IT
  folgt danach, die Korrekturmaßnahme läuft noch neun Tage über den Auditbeginn hinaus.
- **Danach:** eine Stichprobe der nächsten Austritte prüfen und die Wirksamkeit eintragen.

## Rechte dieser Rolle

- Jonas Keller arbeitet ohne Zusatzrolle (`ROLE_USER`). Bearbeiten lässt sich, wofür jemand als verantwortlich eingetragen
  ist: hier A.5.37 und die Korrekturmaßnahme. Alles andere ist lesbar.
- Wer das ganze ISMS mitpflegen soll, bekommt `ROLE_MANAGER`. In vielen Häusern übernimmt die Qualität auch die Rolle der
  ISB; dann passt der Rundgang [ISB](isb-practitioner.md).

## Weiter

- Wie eine Auditorin dieselbe Korrekturmaßnahme liest: [Externe Auditorin](auditor-external.md)
- Das Konto, um das es geht: [Administration](administration.md)
- Ausführlicher Einstieg von null: [Schritt für Schritt für Einsteiger](../JUNIOR_IMPLEMENTER_WALKTHROUGH.md)
