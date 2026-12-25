# Sichtwechsel: ein Arbeitstag, neun Rollen

Musterwerk GmbH, ein Zulieferer mit eigener Fertigung. Gestern Nachmittag hat jemand im Vertrieb Zugangsdaten auf einer
gefälschten Anmeldeseite eingegeben. Heute laufen die Meldefristen, in zwei Wochen kommt das Überwachungsaudit, und die
Netztrennung zwischen Büro und Fertigung wartet auf eine Entscheidung der Leitung.

Jeder Rundgang zeigt diesen Tag aus einer Rolle, angemeldet mit deren eigenem Konto. Menü, Kacheln und Schaltflächen sind
die, die diese Rolle wirklich sieht.

| Rolle | Person | Was heute ansteht | Rundgang |
|---|---|---|---|
| Informationssicherheitsbeauftragte (ISB) | Sabine Wagner | Frühwarnung nach NIS-2, Risiko und Maßnahme dahinter, Stand für das Audit | [ISB](isb-practitioner.md) |
| CISO | Dr. Markus Hoffmann | Freigabe zum Vorfall, Ransomware-Risiko, Vorlage für die Leitung | [CISO](ciso-executive.md) |
| Geschäftsführung | Claudia Brandt | 48.000 € billigen oder ablehnen | [Leitung](top-management.md) |
| Compliance-Manager | Nina Albrecht | Fünf Rahmenwerke, Lieferantenbewertung, TISAX-Aufbau | [Compliance](compliance-manager.md) |
| Datenschutzbeauftragte | Prof. Dr. Andrea Kleinschmidt | Meldung nach Art. 33 DSGVO, Betroffenenanfrage, DSFA | [Datenschutz](data-protection.md) |
| Risiko-Eigner im Fachbereich | Michael Schweiger | Ein Risiko überprüfen, den eigenen Prozess kennen | [Fachbereich](risk-owner-business.md) |
| Neu im ISMS | Jonas Keller | Erster Tag, Begriffe, erste eigene Maßnahme | [Einstieg](implementer-junior.md) |
| Externe Auditorin | Dr. Renate Vogel | Stichproben gegen den eingefrorenen Stand | [Audit](auditor-external.md) |
| Administration | Mira Lindner | Konten, Rollen, Module, Protokoll | [Administration](tool-tester.md) |

**Demselben Vorgang folgen:** der Vorfall über [ISB](isb-practitioner.md), [CISO](ciso-executive.md),
[Datenschutz](data-protection.md) und [Audit](auditor-external.md); die Netztrennung über [CISO](ciso-executive.md) und
[Leitung](top-management.md); die Konten ausgeschiedener Mitarbeitender über [ISB](isb-practitioner.md),
[Einstieg](implementer-junior.md) und [Audit](auditor-external.md).

Personen, Zahlen und Vorgänge sind erfunden. Die Bilder zeigen jeweils ein Fenster (1440 × 1100 Pixel), nicht die ganze Seite.

---

## Bilder neu aufnehmen

Es braucht eine **leere Datenbank nur für die Bilder**. Ihr Name muss `shots` enthalten; jede andere und jede nicht leere
Datenbank lehnt das Ladeskript ab. Alle Daten in der Demo-Organisation rechnen vom heutigen Tag aus.

```bash
# 1. Datenbank in .env.local eintragen, z. B. DATABASE_URL="mysql://…/shots?…", dazu APP_ENV=dev und APP_DEBUG=0

# 2. Demo-Organisation laden: Kataloge, Personen, Vorgänge, zwölf Monate Verlauf (ein bis zwei Minuten)
php -d memory_limit=3G scripts/screenshots/demo/load.php

# 3. Skripte und Styles bereitstellen, Anwendung starten
php bin/console asset-map:compile
symfony server:start --daemon --port=8000

# 4. Alle Rundgänge aufnehmen
SCREENSHOT_BASE_URL=http://127.0.0.1:8000 npm run screenshots -- --docs

# Nur eine Rolle oder ein Bild
npm run screenshots -- --docs --persona=ciso-executive --screen=05-risikomatrix

# 5. Bilder verkleinern
find docs/sichtwechsel/img -name '*.png' -print0 | xargs -0 pngquant --quality 70-90 --skip-if-larger --force --ext .png
```

Das Bild im Installationsdialog der App (`public/icons/screenshot-wide.png`, 1280 × 720) ist der obere Ausschnitt von
`img/ciso-executive/01-ciso-dashboard.png` und wird mit erneuert.

```bash
ffmpeg -y -i docs/sichtwechsel/img/ciso-executive/01-ciso-dashboard.png -pix_fmt rgb24 -frames:v 1 -update 1 \
  -vf "format=rgb24,crop=1440:810:0:0,scale=1280:720:flags=lanczos" public/icons/screenshot-wide.png
```

`public/assets/` nach dem Lauf wieder löschen, sonst liefert die Entwicklungsumgebung veraltete Skripte aus.

| Datei | Inhalt |
|---|---|
| [`walkthroughs.yaml`](../../scripts/screenshots/walkthroughs.yaml) | Welche Person welche Seite öffnet, Schritt für Schritt. Ein neuer Schritt ist eine neue Zeile. |
| [`demo/story.sql`](../../scripts/screenshots/demo/story.sql) | Personen und Vorgänge der Musterwerk GmbH |
| [`demo/everyday.php`](../../scripts/screenshots/demo/everyday.php) | Was die Personen in der Anwendung selbst getan haben: Entscheidungen, Kommentare, eingefrorener Stand |
| [`demo/assessments.sql`](../../scripts/screenshots/demo/assessments.sql) | Von Hand bewertete Anforderungen |
| [`demo/history.sql`](../../scripts/screenshots/demo/history.sql) | Verlauf der Kennzahlen |
| [`capture-setup.mjs`](../../scripts/screenshots/capture-setup.mjs) | Bilder des Setup-Assistenten (`img/setup/`); braucht eine Instanz ohne abgeschlossenes Setup |

- Fehlt eine Seite, ein Link oder ein Datensatz, entsteht kein Bild und der Lauf endet mit Exit-Code 1. Die Meldungen
  vollständig lesen.
- Nach dem Lauf jedes Bild ansehen und die Zahlen im Text des Rundgangs vergleichen.
- Alle Demo-Konten haben das Passwort von `app:create-screenshot-user`; ein anderes setzt `SCREENSHOT_PASS`.
- Ohne `--docs` nimmt das Skript alle Seiten aus [`personas.yaml`](../../scripts/screenshots/personas.yaml) in beiden Themes
  als Vollseiten nach `var/screenshots/` auf, angemeldet mit einem Konto, das alle Rollen hält. Das dient der
  Kontrolle, nicht der Doku. DORA- und Konzernseiten meldet es
  dabei als Fehler, weil die Demo-Organisation beides nicht nutzt.

---

## Nicht abgedeckt

- **Konzern:** Die Demo-Organisation ist keine Holding.
- **BCM-Beauftragte und Risikomanagement:** eigene Dashboards, hier ohne Rundgang; siehe
  [Persona-Dashboards](../user-guide/PERSONA_DASHBOARDS.md).
- **Telefon und dunkles Theme:** Alle Bilder sind Desktop, helles Theme.
- **Englische Oberfläche:** ein Beispiel im Rundgang [Administration](tool-tester.md).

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
