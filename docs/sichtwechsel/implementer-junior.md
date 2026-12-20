# Junior-Implementer-Sicht — Geführte Pfade für Quereinsteiger

> **Wer:** IT-Admin oder QM-Beauftragter mit ISO-9001-Hintergrund. Seit Monaten auf 27001-Thema gesetzt. Kein tiefes Normverständnis, kein eingespieltes Vokabular.
> **Denkweise:** "Was trage ich wo ein?" vor "Warum?". Sucht 9001-Analogien. Vertraut Tool-Defaults.
> **Frust-Trigger:** Fachjargon ohne Erklärung, leere Dropdowns, "Trust-me-bro"-Felder, zu viele optionale Felder.
>
> Volle Persona-Definition: [`.claude/skills/persona-implementer-junior`](../../.claude/skills/persona-implementer-junior/)

[← Zurück zur Übersicht](README.md)

Die Bilder zeigen die Demo-Organisation „Musterwerk GmbH“. Die Setup-Bilder entstehen auf einer frischen Instanz, alle anderen nach der Anmeldung als Benutzer mit allen Rollen.

---

## Setup-Wizard

Der Wizard (`/setup`) führt in 12 Schritten durch die Erstinstallation. Unten im linken Bereich zeigt ein Band den Fortschritt in vier Etappen: Start, Technik, Inhalt, Fertig. Alva begleitet jeden Schritt.

Schritt 1 nennt, was kommt: Datenbank konfigurieren, Administrator erstellen, Systemanforderungen prüfen, Module auswählen, Migrationen ausführen, Basisdaten importieren, Beispieldaten (optional). Dazu die Voraussetzungen (circa 5–10 Minuten, MySQL/MariaDB oder PostgreSQL, PHP 8.2 oder höher, Schreibrechte auf `var/`).

![Setup-Wizard: Willkommen](img/setup/setup-wizard.png)

> *"Ich weiß nicht was ich hier reinschreiben soll."* — der Wizard nimmt die Entscheidungen in kleine Schritte auseinander.

Beim Inhalt hilft das **Branchen-Preset**: Wer „Deutscher Mittelstand mit NIS2“ wählt, bekommt passende Module, Frameworks, Initial-Controls und Dokument-Vorlagen in einem Schritt. Es gibt vier Presets und die Wahl „Lieber manuell konfigurieren“. Der Junior muss nicht selbst entscheiden, welche Frameworks er laden soll.

![Setup: Branchen-Preset](img/setup/setup-industry-preset.png)

Danach wählt der Wizard Module aus. Erforderliche Module sind vorausgewählt und abgeblendet. Module mit der Kennzeichnung „Empfohlen“ sind nach Branche und Unternehmensgröße vorausgewählt; der Hinweis darüber sagt das. Die Auswahl lässt sich anpassen.

![Setup: Module](img/setup/setup-step7-modules.png)

Bei den Frameworks sortiert der Wizard nach „Pflicht“, „Empfohlen“ und „Optional“ und nennt je Eintrag den Grund („Pflicht weil: …“).

![Setup: Frameworks](img/setup/setup-step8-compliance-frameworks.png)

Beispieldaten sind ein eigener, optionaler Schritt: Assets, Risiken und Geschäftsprozesse lassen sich einzeln zum Üben laden und später wieder löschen.

![Setup: Beispieldaten](img/setup/setup-step10-sample-data.png)

Am Ende zeigt der Wizard, welche Module aktiv sind, und nennt die nächsten Schritte: Dashboard erkunden, ISMS-Kontext definieren, Assets erfassen, Compliance-Status prüfen, weitere Module aktivieren, Leitung zuweisen.

![Setup: Fertig](img/setup/setup-step11-complete.png)

---

## Willkommen-Seite

Nach der Anmeldung öffnet `/welcome`, solange man sie nicht abgewählt hat. Ganz oben stehen „Dringende Aufgaben“ (im Bild: 10 überfällige Risiko-Reviews, 7 ausstehende Genehmigungen), darunter der Willkommens-Block mit der Schaltfläche „Zum Dashboard“ und die „Compliance Prüfung“ mit dem Fortschritt der Wizards für ISO 27001, NIS2 und DORA. Weiter unten folgen die aktiven Module und die Einstellung „Beim nächsten Login direkt zum Dashboard“.

![Willkommen-Seite](img/implementer-junior/welcome.png)

Der Junior sieht zuerst, was heute zu tun ist, nicht eine Wand aus Menüpunkten.

---

## Asset-Anlage

Das Formular „Neues Asset“ ist in neun Abschnitte gegliedert (Grundinformationen, Zuordnung, Finanzielle Informationen, Klassifizierung & Status, Verknüpfte Verarbeitungstätigkeiten, CIA-Bewertung, Richtlinien & Anweisungen, AI-Agent, Weitere Felder). Links steht die Liste der Abschnitte mit dem Fortschritt („0/3“), rechts sind zunächst nur die ersten Felder offen: Name, Asset-Typ, Beschreibung. Oben rechts im Formular steht „0 von 9 Abschnitten“.

![Asset-Anlage](img/implementer-junior/asset-new.png)

> *"Was ist der Unterschied zwischen Asset und Bedrohung? Bei 9001 hieß das einfach Prozess, warum hier drei Felder?"*

Die Kopfzeile nennt den Normbezug („ISO 27001 A.5.9 · Asset Inventory“). Unter den Feldern steht eine kurze Erklärung, zum Beispiel „Detaillierte Beschreibung des Assets und seiner Funktion“.

---

## Risiko-Anlage

Das Formular „Neues Risiko“ ist wie das Asset-Formular in Abschnitte gegliedert (Grundinformationen, DSGVO-Bewertung, Inhärentes Risiko, Restrisiko, Risikobehandlung, Risikoakzeptanz, Weitere Felder). Über dem Formular nennt ein Hinweis den Normbezug („ISO 27001 6.1.2 → ISO 27005“) und erklärt Bedrohung, Schwachstelle und Restrisiko per Mouseover. Der Fortschritt steht oben rechts („1 von 7 Abschnitten“).

![Risiko-Anlage](img/implementer-junior/risk-new.png)

Der erste Abschnitt fragt Risikobezeichnung, betroffenes Asset, Beschreibung, Kategorie und, falls nötig, betroffene Person, Standort, Lieferant sowie verknüpfte Threat-Intelligence- und Schwachstellen-Einträge. Das Asset wählt man aus einer Liste. Am unteren Bildrand beginnen zwei Bewertungsmatrizen mit der Skala 5 bis 25.

---

## Dashboard

Das Dashboard zeigt oben das Band „ISMS-Implementierung“ mit sieben Schritten (Kontext verstehen, Assets inventarisieren, Risiken bewerten, Controls zuordnen, Notfall planen, Nachweisen, Verbessern), den Fortschritt in Prozent und den „Nächsten Schritt“ als Link. Darunter folgen dringende Punkte (überfällige Bewertungen, ausstehende Lifecycles) und ausstehende Workflow-Genehmigungen.

![Dashboard](img/isb-practitioner/dashboard.png)

Der Junior sieht daran: Was ist als Nächstes dran? Statt nur Kennzahlen zeigt das Dashboard einen Weg.

---

## Einweisungs-Touren

Seite `/help/tour`, Menü *Hilfe & Ressourcen*. Sie listet die Touren je Rolle als ruhige Referenz, druckbar als Handout: Neu-Nutzer (10 Schritte), Compliance-Manager, CISO, ISB, Risk-Owner, Auditoren, Leitung, Risikomanagement und BCM. Die interaktive Tour mit Hervorhebungen startet man im Benutzermenü über „Tour neu starten“.

![Einweisungs-Touren](img/implementer-junior/help-tour.png)

Die Texte der Touren pflegt ein Admin unter `/admin/tours/content`.

---

## Was der Junior hier nicht findet (und vermisst)

Aus der [Persona-Definition](../../.claude/skills/persona-implementer-junior/SKILL.md), soweit die Bilder es belegen:

- Eine Brücke zwischen 9001 und 27001 gibt es als Hinweisbox im Mapping-Hub und im Mapping-Assistenten („Für 9001-Praktiker“, Link „volle Brücke 9001 ↔ 27001“, Seite `/help/iso9001-bridge`).
- Einen Aufbau-Pfad in der Reihenfolge Kontext → Assets → Risiken → SoA zeigt das Band „ISMS-Implementierung“ im Dashboard. Es führt zur nächsten offenen Stufe, ist aber kein Assistent, der Eingaben abfragt.

Mehr Detail: [Junior-Implementer-Walkthrough (textuell)](../JUNIOR_IMPLEMENTER_WALKTHROUGH.md).

---

[← Compliance-Manager](compliance-manager.md) · [Übersicht](README.md) · [Nächste Persona: Risk-Owner →](risk-owner-business.md)
