# Sichtwechsel: ein Arbeitstag, elf Rollen

Wie fühlt sich ein ISMS an, wenn man nur seinen eigenen Teil davon sieht? Jeder Rundgang begleitet eine Person durch einen
Arbeitstag: mit deren Konto, deren Menü und deren Fragen. Jeder Rundgang ist in unter zehn Minuten gelesen.

**Unter 50 Beschäftigte?** Mit der kleinen GmbH anfangen. **Darüber?** Mit IT-Leitung oder ISB, der oder dem Beauftragten für
Informationssicherheit.

**Musterwerk GmbH**, ein Zulieferer mit eigener Fertigung und rund 240 Beschäftigten. Gestern hat jemand im Vertrieb Zugangsdaten
auf einer gefälschten Anmeldeseite eingegeben. Heute laufen Meldefristen, in zwölf Tagen kommt das Überwachungsaudit, und die
Netztrennung zwischen Büro und Fertigung wartet auf eine Entscheidung der Leitung.

**Deichblick Software GmbH**, zwölf Beschäftigte, seit vier Wochen dabei. Eine Person macht alles, die Geschäftsführung
entscheidet. Der größte Kunde, die Musterwerk GmbH, hat gerade einen Fragebogen zur Sicherheit geschickt.

## Wer das ISMS führt

| Rolle | Person | Die Frage des Tages | Rundgang |
|---|---|---|---|
| **Eine Person für alles**, kleine GmbH | Toni Carstens | Was können wir dem Kunden ehrlich antworten? | [Kleine GmbH](small-company.md) |
| **IT-Leitung** | Thomas Becker | Was muss heute gemacht werden, und was davon ist Papier? | [IT-Leitung](it-lead.md) |
| **ISB** | Sabine Wagner | Was muss sofort hinaus, was darf bis zum Audit nicht liegen bleiben? | [ISB](isb-practitioner.md) |
| **QM-Beauftragter**, neu im ISMS | Jonas Keller | Ich kenne ISO 9001. Was ist hier anders? | [Qualität](quality-manager.md) |

## Wer mitmachen muss

| Rolle | Person | Die Frage des Tages | Rundgang |
|---|---|---|---|
| **Geschäftsführung** | Claudia Brandt | Worüber muss ich persönlich entscheiden? | [Leitung](top-management.md) |
| **Fachbereich** | Michael Schweiger | Stimmt die Einschätzung noch, und was kostet es, wenn nicht? | [Fachbereich](risk-owner-business.md) |
| **Datenschutzbeauftragte** | Prof. Dr. Andrea Kleinschmidt | Müssen wir melden? | [Datenschutz](data-protection.md) |
| **Administration** | Mira Lindner | Wer kommt noch hinein, der nicht mehr soll? | [Administration](administration.md) |

## Wer prüft

| Rolle | Person | Die Frage des Tages | Rundgang |
|---|---|---|---|
| **Externe Auditorin** | Dr. Renate Vogel | Wirksam oder nur dokumentiert? | [Audit](auditor-external.md) |

## Zusätzlich in größeren Häusern

| Rolle | Person | Die Frage des Tages | Rundgang |
|---|---|---|---|
| **CISO** | Dr. Markus Hoffmann | Wo setze ich das nächste Budget ein? | [CISO](ciso-executive.md) |
| **Compliance** | Nina Albrecht | Wie viel Arbeit ist TISAX, wenn ISO 27001 schon steht? | [Compliance](compliance-manager.md) |

**Bei Ihnen macht das alles eine Person, oder zwei?** Das ist der Normalfall. Ein Konto kann mehrere Rollen tragen; nur die
Entscheidungen der Leitung bleiben bei der Leitung. Wie das aussieht, zeigt [Kleine GmbH](small-company.md).

**Noch kein ISMS?** Zuerst den [Quickstart](../QUICKSTART.md), dann
[Schritt für Schritt für Einsteiger](../JUNIOR_IMPLEMENTER_WALKTHROUGH.md).

**Einem Vorgang durch das Haus folgen:**

- der Vorfall: [IT-Leitung](it-lead.md) → [ISB](isb-practitioner.md) → [CISO](ciso-executive.md) →
  [Datenschutz](data-protection.md) → [Audit](auditor-external.md)
- die 48.000 € für die Netztrennung: [Fachbereich](risk-owner-business.md) → [CISO](ciso-executive.md) →
  [Leitung](top-management.md)
- das vergessene Konto: [Audit](auditor-external.md) → [Qualität](quality-manager.md) → [Administration](administration.md)

Personen, Zahlen und Vorgänge sind erfunden. Die Bilder zeigen jeweils ein Fenster (1440 × 1100 Pixel), nicht die ganze Seite.
Sie halten den Stand vor dem beschriebenen Klick fest.

---

## Bilder neu aufnehmen

Es braucht eine **leere Datenbank nur für die Bilder**. Ihr Name muss `shots` enthalten; jede andere und jede nicht leere
Datenbank lehnt das Ladeskript ab. Alle Daten in den Demo-Organisationen rechnen vom heutigen Tag aus. Der Vorfall liegt immer 20
Stunden zurück: Zwischen 9 und 12 Uhr geladen und aufgenommen, ist das der Nachmittag des Vortags. Abends passt die
Uhrzeit nicht mehr zur Geschichte. Die Datenbank muss dieselbe Zeitzone haben wie der Rechner (Container: `-e TZ=Europe/Berlin`), sonst
verschieben sich alle Restzeiten.

Zu einer anderen Tageszeit geht es mit einer Zeitzone, in der es gerade Vormittag ist, etwa `America/New_York`. Sie muss
überall gleich sein: Datenbank-Container (`TZ`), PHP (`date.timezone`), die Shell für die Aufnahme (`TZ`) und nach dem Laden
die Spalte `timezone` in `tenant` und `users`. Fehlt die letzte Stelle, zeigen die Seiten Uhrzeiten aus Berlin.

In den ersten Wochen des Jahres stehen alle Zahlen „in diesem Jahr“ auf null, etwa auf dem Leitungs- und dem
Auditor-Dashboard. Dann hilft eine um Tage zurückgestellte Uhr mit `libfaketime` (`FAKETIME=-1d`), und zwar für den
Datenbank-Container, das Ladeskript und den Webserver. Der Browser bekommt dieselbe Verschiebung mit
`SCREENSHOT_CLOCK_DAYS=-1`. Bruchteile gehen auch: `FAKETIME=-30h` und `SCREENSHOT_CLOCK_DAYS=-1.25` machen aus dem Nachmittag
den Vormittag des Vortags, dann entfällt der Wechsel der Zeitzone. PHP braucht dazu `opcache.file_update_protection=0`, sonst wird jede Seite neu übersetzt.

```bash
# 1. Datenbank in .env.local eintragen, z. B. DATABASE_URL="mysql://…/shots?…", dazu APP_ENV=dev und APP_DEBUG=0

# 2. Beide Demo-Organisationen laden: Kataloge, Personen, Vorgänge, zwölf Monate Verlauf (ein bis zwei Minuten)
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

Das Bild im Installationsdialog der App (`public/app-icons/screenshot-wide.png`, 1280 × 720) ist der obere Ausschnitt von
`img/ciso-executive/01-ciso-dashboard.png` und wird mit erneuert.

```bash
ffmpeg -y -i docs/sichtwechsel/img/ciso-executive/01-ciso-dashboard.png -pix_fmt rgb24 -frames:v 1 -update 1 \
  -vf "format=rgb24,crop=1440:810:0:0,scale=1280:720:flags=lanczos" public/app-icons/screenshot-wide.png
```

`public/assets/` nach dem Lauf wieder löschen, sonst liefert die Entwicklungsumgebung veraltete Skripte aus.

| Datei | Inhalt |
|---|---|
| [`walkthroughs.yaml`](../../scripts/screenshots/walkthroughs.yaml) | Welche Person welche Seite öffnet, Schritt für Schritt. Ein neuer Schritt ist eine neue Zeile; `user` am Schritt wechselt das Konto. |
| [`demo/story.sql`](../../scripts/screenshots/demo/story.sql) | Personen und Vorgänge der Musterwerk GmbH |
| [`demo/everyday.php`](../../scripts/screenshots/demo/everyday.php) | Was die Personen in der Anwendung selbst getan haben: Entscheidungen, Kommentare, eingefrorener Stand |
| [`demo/assessments.sql`](../../scripts/screenshots/demo/assessments.sql) | Von Hand bewertete Anforderungen |
| [`demo/small.php`](../../scripts/screenshots/demo/small.php) | Die Deichblick Software GmbH: Startpaket, zwei Konten, vier Wochen Arbeit |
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

- **Konzern:** Keine der Demo-Organisationen ist eine Holding.
- **BCM-Beauftragte und Risikomanagement:** eigene Dashboards, hier ohne Rundgang; siehe
  [Persona-Dashboards](../user-guide/PERSONA_DASHBOARDS.md).
- **Telefon und dunkles Theme:** Alle Bilder sind Desktop, helles Theme.
- **Englische Oberfläche:** Alle Rundgänge zeigen die deutsche.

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
