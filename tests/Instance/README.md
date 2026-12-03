# Testinstanz (Paket I1, Welle 13)

Eine lauffähige, mit Daten gefüllte Instanz als **Werkzeug für Threads und CI**. Kein Betreiber-Feature: nichts in
einer echten Installation wählt die Umgebung `instance`. Läuft **nachts auf `main` und nur bei Änderungen**
(`.github/workflows/instance.yml`, plus `workflow_dispatch`), nicht pro PR.

## Was sie ist

- `APP_ENV=instance` = `prod` (kein Debug, echte Sessions und Security) plus ein Abfragezähler
  (`config/packages/instance/`, `tests/Instance/Support/`): jede Antwort trägt `X-Query-Count`.
- `up.sh` lädt nach dem Seed echte Kataloge (ISO 27001 mit Annex A, BSI-Grundschutz, C5:2026, EU AI Act, EUCS; rund 2.300 Anforderungen), damit Seiten, die je Anforderung rechnen, in den Messwerten sichtbar werden.
- `instance:seed` (`tests/Instance/Seed/`): Holding + zwei Töchter, **je Rolle ein Konto und je zwei API-Tokens
  (lesen/schreiben) in jeder Organisation** (16 Rollen × 3), Datensätze **jeder** mandantengebundenen Entität
  (Kernmodule in Zielgröße: 2.000 Assets, 500 Risiken, 300 Vorfälle …, der Rest je 24), Besitzer verteilt, leere
  Datumsfelder gestreut, damit Fristquellen Daten haben. Bauweise: `ContractRecordFactory` – eine neue Entität ist
  am selben Tag dabei. Namen tragen `zz<organisation> …` als Marker für die Leck-Proben.
  Ausgabe in `var/instance/`: `accounts.json` (Passwort + Tokens), `records.json`, `operations.json`, `seed-report.json`
  (Entitäten ohne Datensätze, mit Grund).

## Lokal / im Cloud-Thread

```bash
docker compose -f docker-compose.instance.yml up -d --wait db          # MariaDB, oder eine eigene leere Datenbank
DATABASE_URL='mysql://isms:isms@127.0.0.1:3307/isms?serverVersion=mariadb-11.4.0&charset=utf8mb4' \
  tests/Instance/bin/up.sh --scale=0.1                                  # Schema, Module, Daten, Server auf :8000
php tests/Instance/bin/probe.php rest        # oder mcp
npx playwright test -c tests/Instance/browser/playwright.instance.config.ts
python3 tests/Instance/ux_report.py
php tests/Instance/bin/report.php            # Zusammenfassung, Exit 1 bei rot
```

Cloud-Thread ohne Docker (PHP 8.5 + PostgreSQL aus `scripts/setup/cloud_phpunit.sh`): `DATABASE_URL` auf eine leere
PostgreSQL-Datenbank richten; MySQL-spezifisches SQL einzelner Services scheitert dort (z. B. Control-Datensätze) –
CI mit MariaDB ist maßgeblich.

`INSTANCE_RESOURCES=Asset,Risk` begrenzt REST- und MCP-Probe auf diese Ressourcen (schneller Lauf nach einer Änderung).

## Abfragen einer Seite aufschlüsseln (lokal)

Server mit `INSTANCE_QUERY_LOG=$PWD/var/instance/q.log` starten, dann
`DEPTH=3 TOP=20 tests/Instance/bin/measure.sh /de/dashboard [slug] [tenant]` – meldet sich als Konto an, ruft die Seite
und listet die Abfragen nach Aufrufer (Pfad im Quellcode) und Tabelle. Zahlen mit 38 Anforderungen täuschen: die
Katalog-Lader (`app:load-bsi-grundschutz-catalogue`, `app:load-c5-2026-full-catalogue` …) vor dem Messen laufen lassen,
sonst bleiben Abfragen je Anforderung unsichtbar. Dieselbe Frage mehrfach pro Seite: `App\Service\Perf\RequestMemo`
(gilt bis zum nächsten Flush, kein Cache über Anfragen).

## Die Proben (Ergebnis je Probe `var/instance/results/<probe>.json`)

| Probe | Läuft | Rot, wenn |
|---|---|---|
| `rest` | alle API-Operationen × 16 Rollen, Session **und** Token, anonym, Schwesterorganisation | 5xx; anonym 2xx; Token schreibt (muss 405); lesende Rolle (Auditor, Gruppenrollen, Leitung) schreibt; Rolle verliert ein Lese-Recht einer vererbten Rolle; Datensatz einer anderen Organisation les-/änderbar |
| `mcp` | alle Konten: tools/list, jede Ressource, Suche, my_day …, `save_record`-Versuch | 5xx, JSON-RPC-Innenfehler, „The tool failed“ (Ausnahme im Tool), Datensatz der Schwesterorganisation sichtbar, lesende Rolle/Lese-Token schreibt |
| `browser` | zehn Kernseiten, hell und dunkel, axe WCAG 2.2 AA (inkl. berechnetem Kontrast, gemessen bei abgeschlossenen Übergängen: die Sonde schaltet Transitions vor dem Messen ab, sonst meldet axe Farben „zwischen“ den Themes), Abfragen je Seite | 5xx oder Weiterleitung zum Login, axe-Verstoß, Abfragen über Budget |
| `ux` | `ux_report.py`: ungenutzte CSS-Klassen, Übersetzungsschlüssel, Routen ohne Link | nie (nur Zahl und Änderung, De-Slop D5) |

Die REST-Matrix (Operation × Rolle → Status) liegt im Ergebnis; `report.php` zeigt, welche Zellen sich gegenüber dem
letzten Lauf geändert haben. Ein rotes Ergebnis erzeugt **ein** Sammel-Issue (Label `instance-nightly`) und hängt
weitere rote Läufe daran.

## Messwerte für andere Pakete

- „Mein Tag“ je Rolle: `summary.json` → `probes.browser.numbers.myDayQueriesMax/Min`, Einzelwerte in
  `results/browser.json` → `matrix.queries["my-day"][rolle]`. Ziel des Lastpakets: höchstens 60
  (`tests/Instance/budgets.json`: Abfragen je Seite und bekannte axe-Funde, eine Ratsche – Werte nur senken).
- Normbewertung: `accounts.json` (Logins), `POST /mcp` mit den Tokens.

## Messwerte des letzten Laufs lesen (auch ohne Artefakt-Download)

1. Actions → „Testinstanz“ → letzter Lauf → Job „Instance probes“ → Job-Zusammenfassung: dort steht `summary.md`
   (alle Zahlen mit Änderung zum Vorlauf). Per CLI: `gh api repos/<owner>/<repo>/actions/runs/<id>/jobs` → Job-Id →
   `gh api repos/<owner>/<repo>/actions/jobs/<id>/logs` (Log erst nach Ende des Jobs lesbar).
2. Bei rotem Lauf steht derselbe Text als Kommentar im Sammel-Issue (Label `instance-nightly`):
   `gh api repos/<owner>/<repo>/issues/<n>/comments --jq '.[-1].body'`.
3. Rohdaten: Artefakt `instance-results` (30 Tage; `summary.json`, `browser.json`, `rest.json`, `mcp.json`,
   `ux.json`). Blockiert ein Proxy den Download, genügen 1 und 2.
4. Grenzwerte und bekannte axe-Funde: `tests/Instance/budgets.json` (Ratsche, nur senken).

## Gegenprobe (jede Probe ist bei einem absichtlichen Bruch rot)

| Bruch | Probe |
|---|---|
| `#[IsGranted]`/`security:` einer API-Operation entfernen | rest (anonym / Rolle) |
| `TenantFilter` **und** das `view`-Recht einer Operation ausschalten (zwei Schichten, eine allein fällt nicht auf – belegt) | rest (CROSS-ORGANISATION) |
| `ReadOnlyApiSubscriber` entfernen | rest (Token schreibt) |
| in einem MCP-Tool eine Ausnahme werfen | mcp („The tool failed“) |
| Kontrast eines Tokens im Dunkelmodus senken | browser (axe color-contrast, dark) |
| Abfrage in einer Schleife in „Mein Tag“ | browser (Budget) |
