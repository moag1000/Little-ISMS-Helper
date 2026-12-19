# Sichtwechsel — Sieben Perspektiven auf dasselbe ISMS

> Ein ISMS sieht für jede Rolle anders aus. Der CISO braucht die Lage in wenigen Minuten, der Auditor Nachweise zum Stichtag, der Junior-Implementer geführte Schritte, der Fachbereichsleiter eine klare Aufgabe, der Tester die Antwort auf die Frage, ob es wirklich funktioniert. Diese Doku führt durch **Little ISMS Helper aus sieben Blickwinkeln** — mit echten Screenshots aus einer Demo-Organisation.

---

## Die sieben Perspektiven

| Persona | Was sie/er im Tool sucht | Walkthrough |
|---|---|---|
| **ISB / Security Officer** | Mein Tag, SoA, Risikoregister, Audit-Feststellungen, Managementbewertung | [→ ISB-Sicht](isb-practitioner.md) |
| **CISO / Executive** | Kennzahlen, Risikoprognose, Management-Berichte, Leitungsansicht | [→ CISO-Sicht](ciso-executive.md) |
| **Compliance-Manager / Head of GRC** | Framework-Portfolio, Cross-Mapping, Policy-Wizard, Branchen-Presets | [→ Compliance-Sicht](compliance-manager.md) |
| **Junior-Implementer (neu in InfoSec)** | Setup-Wizard, Branchen-Preset, Formulare mit Abschnitten, Einweisungs-Touren | [→ Junior-Sicht](implementer-junior.md) |
| **Risk-Owner / Fachbereichsleiter** | Eigene Aufgaben, Geschäftsprozesse, BC-Pläne, Behandlungspläne | [→ Risk-Owner-Sicht](risk-owner-business.md) |
| **Externer Auditor (ISO 19011)** | Auditor-Dashboard, Audit-Freeze, Audit-Log, Managementbewertung | [→ Auditor-Sicht](auditor-external.md) |
| **Tool-Tester / QA mit ISMS-Basics** | Admin-Werkzeuge, Monitoring, Mapping-Qualität, DE/EN-Parität | [→ Tester-Sicht](tool-tester.md) |

---

## Warum dieser Aufbau?

Das Projekt pflegt acht Persona-Definitionen unter [`.claude/skills/persona-*`](../../.claude/skills/) — versionierte Rollen-Briefings für Realismus in Reviews und Designentscheidungen. Sieben davon haben eigene Tool-Sichten (der `persona-consultant-senior` ist ein abstrakter Reviewer und arbeitet auf dieselben Screens wie ISB/CISO). Diese Doku spiegelt die sieben UI-Personas 1:1 in echten Screens. Das hat drei Effekte:

1. **Feature-Diskussionen werden konkret**: Die Seiten zeigen, was eine Rolle tatsächlich vor sich hat.
2. **Keine Stockfotos**: Alle Bilder sind echte Seiten der Anwendung.
3. **Schneller Überblick für Prüfer**: Der [Auditor-Walkthrough](auditor-external.md) zeigt, welche Nachweise das Tool liefert.

---

## Wie die Screenshots entstehen

Die Bilder in `img/` entstehen automatisiert mit [`scripts/screenshots/capture.mjs`](../../scripts/screenshots/capture.mjs) (Playwright) und dem Seitenkatalog [`personas.yaml`](../../scripts/screenshots/personas.yaml). Sie zeigen die Demo-Organisation „Musterwerk GmbH“, Light-Theme, Fenstergröße 1440 × 1100 Pixel. Ein Bild zeigt **ein Fenster, nicht die ganze Seite**: was weiter unten steht, ist nicht zu sehen.

Alle Bilder entstehen mit einem Demo-Benutzer, der alle Rollen hält (Super-Admin, Manager, Auditor, DSB, Leitung). Menü, Kacheln und Schaltflächen einer einzelnen Rolle können davon abweichen. Wo eine Seite nur für bestimmte Rollen offen ist, steht das im Text.

### Bilder aktualisieren

Voraussetzung: Die Anwendung läuft mit Demo-Daten (Beispieldaten im Setup-Wizard oder per Fixtures geladen), erreichbar unter `http://127.0.0.1:8000` oder einer anderen URL.

```bash
# 1. Demo-Benutzer anlegen (idempotent, nur dev/test).
#    Die Organisation mit den Beispieldaten wählt --tenant-code, z. B. default.
php bin/console app:create-screenshot-user --tenant-code=default

# 2. Anwendung starten, falls sie noch nicht läuft
symfony server:start --daemon --port=8000

# 3. Alle vorhandenen Bilder in docs/sichtwechsel/img neu aufnehmen
SCREENSHOT_BASE_URL=http://127.0.0.1:8000 \
SCREENSHOT_USER='screenshots@local.test' \
SCREENSHOT_PASS='Screenshots-Aurora-2026!' \
npm run screenshots -- --docs
```

Wichtig dabei:

- `--docs` nimmt **jede vorhandene PNG-Datei** unter `docs/sichtwechsel/img/` an Ort und Stelle neu auf. Eine neue Datei entsteht so nicht: erst den Eintrag in `personas.yaml` anlegen (Bildname = `name` der Seite), dann eine beliebige Platzhalter-PNG an den Zielpfad legen.
- Antwortet eine Seite mit einem Fehler oder leitet um, meldet das Skript das Bild als „picture kept“ und lässt die alte Datei stehen. Der Lauf endet dann mit Exit-Code 1. Die Meldungen vollständig lesen, nicht nur das Ende.
- Die Bilder in `img/setup/` brauchen eine Instanz **ohne abgeschlossenes Setup**. Ist das Setup fertig, leitet der Wizard um und die Setup-Bilder bleiben unverändert („kept“).
- Umgebungsvariablen: `SCREENSHOT_BASE_URL`, `SCREENSHOT_USER`, `SCREENSHOT_PASS`, `SCREENSHOT_HEADED=1` (Browser sichtbar). Weitere Optionen stehen im Kopf von `capture.mjs`.
- Einzelne Seite: `npm run screenshots -- --docs --screen=soa`.
- Nach dem Lauf jedes geänderte Bild ansehen. Typische Fehler: Fehlermeldungen oder Hinweise vom Vorlauf im Bild, leere Seiten wegen fehlender Demo-Daten, ein Benutzer ohne die nötige Rolle.

Ohne `--docs` schreibt das Skript alle Seiten des Katalogs als Vollseiten-Bilder in beiden Themes nach `var/screenshots/<persona>/<theme>/<screen>.png` (Git ignoriert den Ordner). Das ist für die Doku nicht nötig.

---

## Was nicht abgedeckt ist

- **Holding/Konzern-Struktur** — keine eigene Sicht. Der Konzern-Roll-Up erscheint im [Compliance-Walkthrough](compliance-manager.md) nur als leere Seite, weil die Demo-Organisation keine Holding ist.
- **DPO / Datenschutzbeauftragter** — keine eigene Sicht in dieser Doku.
- **Senior-Consultant** — `persona-consultant-senior` ist Review-/Vergleichsrolle ohne eigene Tool-Sicht; nutzt CISO- und Compliance-Manager-Walkthroughs als Baseline.
- **Mobile-Ansichten** — alle Bilder sind Desktop (1440 Pixel Breite).
- **Englische Oberfläche** — nur zwei Beispiele im [Tool-Tester-Walkthrough](tool-tester.md). Alle anderen Bilder sind deutsch.

---

## Auch interessant

- [Junior-Implementer-Walkthrough (textuell, vor Sichtwechsel)](../JUNIOR_IMPLEMENTER_WALKTHROUGH.md)
- [Compliance-Frameworks-Guide](../COMPLIANCE_FRAMEWORKS_GUIDE.md)
- [Architektur-README](../../README.md)

---

## Browser-Console-Audit

Das Skript [`audit.mjs`](../../scripts/screenshots/audit.mjs) nutzt denselben Seitenkatalog und denselben Login wie die Screenshots, nimmt aber keine Bilder auf. Es sammelt pro Seite:

- `console.error` und `console.warn` (JavaScript)
- nicht abgefangene Seitenfehler (`pageerror`)
- fehlgeschlagene Netzwerkanfragen
- HTTP-Antworten 4xx und 5xx (ohne Favicon)

Die Ausgabe liegt unter `var/audit/console/` (von Git ignoriert): `index.md` mit der Übersicht, `<persona>/summary.md` je Persona, `<persona>/findings.json` maschinenlesbar.

```bash
SCREENSHOT_BASE_URL=http://127.0.0.1:8000 \
SCREENSHOT_USER=screenshots@local.test \
SCREENSHOT_PASS='...' \
npm run audit:console

# Filter
npm run audit:console -- --persona=isb-practitioner
npm run audit:console -- --persona=ciso-executive --screen=dashboard
```
