# Risk-Owner-Sicht — Business-Pfade, knapp

> **Wer:** Abteilungsleiter oder Prozessverantwortlicher (Vertrieb, Einkauf, HR, Produktion). Kein InfoSec-Hintergrund. Tool öffnet er/sie nur wenn er/sie muss.
> **Denkweise:** Geschäftsprozess steht über Security. Denkt in Umsatz, Kunden, Mitarbeitern, Lieferketten, Reputation. Risiko in € und Ausfalltagen.
> **Frust-Trigger:** Mehrseitige Formulare, InfoSec-Jargon, "Was soll ich hier entscheiden?".
>
> Volle Persona-Definition: [`.claude/skills/persona-risk-owner-business`](../../.claude/skills/persona-risk-owner-business/)

[← Zurück zur Übersicht](README.md)

Die Bilder zeigen die Demo-Organisation „Musterwerk GmbH“ und stammen von einem Benutzer mit allen Rollen. Ein Risk-Owner sieht weniger Menüeinträge und weniger Kacheln. Jedes Bild ist ein Fensterausschnitt.

---

## Mein Tag — die eigene Aufgabenliste

Seite `/my-day`, Menü *Mein Tag*. Hier steht, was die Person selbst tun muss: Freigaben, Korrekturmaßnahmen, Reviews, Fristen. Eine Kachel je Art von Pflicht, mit Zahl.

![Mein Tag](img/isb-practitioner/my-day.png)

Freigabe-Schritte mit `approver_role: owner` landen beim Verantwortlichen des Datensatzes in „Mein Tag“ und in der Sammelmail (siehe [Workflow-Auto-Progression](../WORKFLOW_AUTO_PROGRESSION.md)).

Die Seite „Workflows“ (Menü *Tägliche Arbeit*) zeigt dazu den Überblick: laufend, ausstehend, überfällig.

> *"Ich hab 5 Minuten — was muss ich wissen?"*

---

## Risiken

Menü *Assets & Risiken → Risikomanagement*. Die Liste zeigt Titel, Bedrohung, Risikoscore, Restrisiko, Behandlung und das betroffene Asset. Das Suchfeld sucht auch nach Verantwortlichen. Die Chips über der Liste zählen kritische und hohe Risiken und fällige Reviews.

![Risiken](img/isb-practitioner/risk-register.png)

> *"Was passiert wenn ich 'ablehne'? Mein ISB kümmert sich drum, warum bin ich hier?"*

Die Spalte „Behandlung“ zeigt, was für das Risiko entschieden ist (im Bild „Mindern“).

---

## Geschäftsprozesse

Menü *Geschäftskontinuität → Geschäftsprozesse*. Der Bereich aus Prozess-Sicht statt aus Asset- und Control-Sicht. Die Liste zeigt je Prozess Kritikalität, RTO (Wiederanlaufzeit), RPO (tolerierbarer Datenverlust), MTPD (maximal tolerierbare Ausfallzeit) und einen Impact-Score. Chips zählen kritische Prozesse und Prozesse mit Risiken.

![Geschäftsprozesse](img/risk-owner-business/business-processes.png)

Die Werte der BIA (Business Impact Analysis) stehen in Stunden, nicht in CIA-Buchstaben. Die Seite „Daten-Wiederverwendungs-Insights“ leitet daraus die Verfügbarkeitsanforderung der unterstützenden Assets ab (siehe [Compliance-Manager-Sicht](compliance-manager.md)).

---

## BC-Pläne

Menü *Geschäftskontinuität → BC-Pläne* (`/business-continuity-plan`). Die Seite listet die Business-Continuity-Pläne. Darüber stehen Hinweise: ein Alva-Tipp, dass in den letzten 12 Monaten keine BCM-Übung dokumentiert wurde, die überfälligen Plan-Tests und die überfälligen Plan-Reviews, jeweils mit dem nächsten Termin.

![BC-Pläne](img/risk-owner-business/bcm-overview.png)

Im selben Menü liegen BC-Übungen und Krisenstab (falls der Risk-Owner dort eingetragen ist). Das Bild zeigt die Listenansicht; was weiter unten steht, ist hier nicht zu sehen.

---

## Risikobehandlungspläne

Menü *Assets & Risiken → Behandlungspläne*. Die Seite plant und verfolgt die Maßnahmen zur Risikobehandlung. Die Demo hat noch keine Pläne, daher die leere Liste. Ein Plan entsteht über „Neuer Behandlungsplan“.

![Behandlungspläne](img/isb-practitioner/risk-treatment-plan.png)

---

## Einwilligungen

Für Fachbereiche mit personenbezogenen Daten: Menü *Datenschutz & DSGVO → Einwilligungen*. Die Liste zeigt betroffene Person, Verarbeitungstätigkeit, Status (aktiv, ausstehend, widerrufen), Erteilungsdatum und ob die Einwilligung verifiziert ist.

![Einwilligungen](img/risk-owner-business/consent-list.png)

Die Demo zeigt Muster-Adressen.

---

## Was in dieser Doku nicht belegt ist

- Bilder der Smartphone-Ansicht. Alle Bilder hier sind Desktop.
- Eine Ein-Klick-Freigabe aus der Mail heraus.
- Eine Übersicht „Was habe ich in den letzten 12 Monaten freigegeben?“.

---

[← Junior-Implementer](implementer-junior.md) · [Übersicht](README.md) · [Nächste Persona: Externer Auditor →](auditor-external.md)
