# Fachbereich: Was hat Informationssicherheit mit meinem Budget zu tun?

**Anlass.** Michael Schweiger ist CFO der Musterwerk GmbH und verantwortet ein Risiko, einen Maßnahmenplan und den Prozess
„Kundenauftragsabwicklung“. Mit Normen hat das Tagesgeschäft wenig zu tun. Im Kalender steht eine einzige Aufgabe, und die
Frage dahinter lautet: Stimmt die Einschätzung noch, und was kostet es, wenn nicht?

[← Übersicht](README.md)

## 1. Was will das System von mir?

![Mein Tag mit einer Aufgabe: Risiko-Review, fällig in wenigen Tagen](img/risk-owner-business/01-mein-tag.png)

Genau eine Sache: das Risiko „Unbefugter Zugriff auf Finanzdaten“ ansehen und bestätigen, fällig in wenigen Tagen. Alles andere
ist leer. Pflicht sind heute nur die Schritte 1 und 2. Den Rest sieht sich Michael Schweiger an, weil es um eigenes Geld
geht.

## 2. Stimmt das noch?

![Risiko „Unbefugter Zugriff auf Finanzdaten“, Restrisiko mittel, fünf Maßnahmen](img/risk-owner-business/02-mein-risiko.png)

Es geht um das ERP-System: Wer unbefugt hineinkommt, sieht Zahlen oder verändert Buchungen. Ohne Maßnahmen wäre das Risiko
hoch (12), mit ihnen bleibt ein mittleres übrig (6), das „Restrisiko“. Vier der fünf Maßnahmen sind umgesetzt, die sichere
Anmeldung steht bei 70 %. Am ERP selbst hat sich nichts geändert, aber gestern wurden im Vertrieb Zugangsdaten gestohlen.
Michael Schweiger fragt kurz bei der IT nach, ob das betroffene Konto Zugriff auf das ERP hatte. Die Antwort lautet nein.
Damit bleibt es bei der Bewertung, „Review bestätigen“ genügt. Wäre die Antwort ja, ginge das Risiko an die ISB.

## 3. Und was ist mein Teil daran?

![Plan „Berechtigungen im ERP neu schneiden“, geplant, 119 Tage bis zum Ziel](img/risk-owner-business/03-massnahmenplan.png)

Die Berechtigungen im ERP. Wer darf buchen, wer nur ansehen, wer freigeben? Das weiß die IT nicht, das weiß nur der
Fachbereich. Der Plan ist angelegt, begonnen ist er nicht, 119 Tage bleiben. Michael Schweiger setzt für die erste Runde
einen Termin mit der Buchhaltung an.

## 4. Welche Systeme brauche ich, damit Aufträge laufen?

![Prozess „Kundenauftragsabwicklung“, kritisch, drei Systeme, zwei Risiken](img/risk-owner-business/04-mein-prozess.png)

Drei: CRM, ERP und die Fertigungssteuerung. Fällt eines aus, steht der Prozess, und nach vier Stunden muss er wieder laufen.
Das Programm meldet „Überprüfung erforderlich“: Der Prozess gilt als kritisch, seine Risiken sind nur als mittel bewertet.
Die Frage an die ISB liegt damit auf der Hand: „Reicht mittel, wenn ein Tag Stillstand 210.000 € kostet?“

## 5. Was kostet ein Tag Stillstand?

![Business Impact Analysis: 26.000 € je Stunde, 210.000 € je Tag](img/risk-owner-business/05-ausfall-in-euro.png)

26.000 € in der Stunde, 210.000 € am Tag. Nach acht Stunden ist der Ausfall für das Haus nicht mehr tragbar; auf der Seite
heißt das MTPD. Diese Zahlen kommen aus dem Fachbereich, nicht aus der IT, und sie tragen die Entscheidungen der anderen:
Ein einziger Tag Stillstand kostet mehr als das Vierfache der 48.000 €, die für die Netztrennung beantragt sind. Den
Monatswert rechnet das Programm stur hoch, als Planungszahl taugt er nicht.

## Ergebnis

- **Erledigt:** Review bestätigt, nach einer Rückfrage bei der IT.
- **Angestoßen:** erster Termin zu den Berechtigungen im ERP.
- **Offen:** mit der ISB klären, ob der Prozess zu hoch oder das Risiko zu niedrig eingestuft ist.

## Rechte dieser Rolle

- Michael Schweiger arbeitet mit `ROLE_FUNCTION_OWNER`. Die Rolle kann wenig mehr als ein normales Konto; bearbeiten lässt
  sich, wofür jemand verantwortlich ist: das Risiko und der Plan.
- Den Geschäftsprozess ändern Personen mit `ROLE_MANAGER`. Neue Zahlen gibt der Fachbereich an die ISB.

## Weiter

- Was aus den Zahlen wird: [CISO](ciso-executive.md) und [Leitung](top-management.md)
- Wer die sichere Anmeldung einführt: [IT-Leitung](it-lead.md)
- Doku: [Mein Tag](../user-guide/MEIN_TAG.md), [Fristen und Verantwortung](../DEADLINES_AND_RESPONSIBILITY.md)
