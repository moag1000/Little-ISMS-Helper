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
| `write` | je Ressource, die der Assistent anlegen darf: ein **gültiger** Schreibfall je Rolle über MCP `save_record` (Nutzlast aus der Feldbeschreibung des Servers, ergänzt aus den Validierungsmeldungen), Rücklesen, Änderung, Schwesterorganisation, dieselbe Nutzlast als REST-Sitzung des Managers, ungültiger Wert je Feld mit festem Wertevorrat (`allowed`) und zu langer Text (`max_length`) auf dem gespeicherten Datensatz | 5xx oder „API refused (5xx)“ bei gültiger Nutzlast; lesende Rolle legt an; eine Rolle verliert ein Schreibrecht der vererbten; Angelegtes liest nicht zurück; Schwesterorganisation liest, ändert oder findet es; REST und Assistent antworten verschieden; ein ungültiger Wert wird gespeichert oder endet in 5xx; mehr „unbuildable“ Ressourcen als `budgets.json` erlaubt |
| `runtime` | Laufzeitwege: jeder Befehl aus `Schedule::COMMAND_TASKS` als eigener Prozess; Mails über die echte Doctrine-Queue und `messenger:consume` in einen fangenden SMTP-Server (`bin/smtp-sink.php`, `var/instance/mail/`); Webhook-Ziele (Loopback, privat, Metadaten); Bulk-Import mit Spalten `tenant`/`status`; MFA-Anmeldung (Passwort allein, falscher Code, richtiger Code, derselbe Code noch einmal); Organisations-Restore mit fremder `tenant_id`, fremder Datensatz-Id, Privilegrolle und Angreiferwerten in allen Feldern aus `RestoreTenantGuard::PROTECTED_FIELDS` (zuletzt, schreibt `tochter1` um; eine abgelehnte Datei oder eine ehrliche Änderung, die nicht ankommt, ist rot) | Befehl endet ≠ 0 oder mit Exception; eine Organisation hat nach den Läufen andere Zahlen; Queue leert sich nicht binnen 240 s (Tiefe aus `messenger:stats`, nicht lesbar = rot, nie still 0); Mail an ein Konto einer Organisation trägt den Namen einer anderen oder Template-Code oder mehr Mails ohne `lang` als `budgets.json` (`runtime.mailsWithoutLangKnown`, W15 senkt); Webhook-Ziel nicht abgelehnt; Import schreibt in die fremde Organisation oder setzt `status`; MFA öffnet ohne zweiten Faktor oder nimmt einen Code zweimal; Restore verändert Fremdes, vergibt eine Privilegrolle oder nimmt ein geschütztes Feld aus der Datei; ein Szenario meldet weniger Prüfungen als `InstanceScenarioCommand::CHECKS` (endete früh) |
| `browser` | die Seitenliste `browser/pages.json` (Kern-, Listen-, Detail-, Formular-, Admin-, Wizard-, Fehler-, englische und Anmeldeseiten; je Seite die Rollen), hell und dunkel, axe WCAG 2.2 AA (inkl. berechnetem Kontrast, gemessen bei abgeschlossenen Übergängen: die Sonde schaltet Transitions vor dem Messen ab, sonst meldet axe Farben „zwischen“ den Themes), Abfragen je Seite | 5xx oder Weiterleitung zum Login, axe-Verstoß, Abfragen über Budget |
| `policy` | `browser/flow-policy.spec.ts` (läuft vor dem Seitengang): der CISO erzeugt die Zugriffsrichtlinie mit „Einzelne Richtlinie erzeugen“, schickt sie zur Prüfung und gibt sie frei; ein Nutzer bestätigt sie in seinem Posteingang | mehr als 3 Aktionen bis „freigegeben“, offener Platzhalter, mehr Wörter als das Budget der zusammengelegten Zugriffsrichtlinie (1350 nach gemessenen 1335 am 26.12., vorher 1320 und 814 für den Text vor dem Zusammenlegen; der Zuwachs ist der Satz zu A.8.18; darf nur sinken), Text nicht über REST lesbar, Richtlinie fehlt im Posteingang oder bleibt nach der Bestätigung stehen |
| `ux` | `ux_report.py`: ungenutzte CSS-Klassen, Übersetzungsschlüssel, Routen ohne Link | nie (nur Zahl und Änderung, De-Slop D5) |

Die Zeilen `slowestCommands` (drei langsamste Befehle der Laufzeitprobe) und `mailQueueLeft` stehen in der Job-Summary.

Die REST-Matrix (Operation × Rolle → Status) liegt im Ergebnis; `report.php` zeigt, welche Zellen sich gegenüber dem
letzten Lauf geändert haben. Der geplante Lauf ist wöchentlich (Sonntag 02:30 UTC, vor dem Montags-Release; ein Lauf ≈ 60 Min.), weitere Läufe per `workflow_dispatch`. Ein rotes Ergebnis erzeugt **ein** Sammel-Issue (Label `instance-nightly`) und hängt
weitere rote Läufe daran.

## Die Probe prüft sich selbst (W14)

Jedes Ergebnis nennt unter `expect`, was ein **vollständiger** Lauf mindestens gemessen hat — aus den Eingaben des Laufs
berechnet (Konten, Operationen, `pages.json`, `Schedule::COMMAND_TASKS`), nicht aus dem letzten Ergebnis. `report.php` stellt
jede Zahl darunter, jede fehlende Zahl und jedes Ergebnis ohne `expect` rot (`Probe/CoverageCheck.php`, Mutationstafel
`tests/Instance/CoverageCheckTest.php`). Ein Lauf, der bei „login failed“ endete (0 Zellen, 0 Seiten), ist damit rot, auch wenn er
keinen Fehler zählte. Untergrenzen der Schreibprobe stehen in `budgets.json` (`write`, Ratsche: Untergrenzen nur hoch, `unbuildableMax` nur
runter). Die Probe schweigt nicht über das, was sie nicht kann: Ressourcen ohne baubare Nutzlast stehen mit Grund im Ergebnis
(`write.json` → `matrix.unbuildable`).

## Seitenliste für die Barrierefreiheit (W15)

`browser/pages.json` ist die eine Liste der Seiten. Neue Seite oder mehr Rollen = eine Zeile; die Erwartung der Probe
(`pagesChecked`) folgt daraus. Heute 34 Seiten, die 32 angemeldeten mit **allen 16 Rollen** (eine Seite, die eine Rolle nicht sehen
darf, antwortet 403 und zählt als besucht, axe läuft nur auf Seiten mit Antwort < 400 oder `axeAnyStatus`). Pro Seite und Rolle:

- **Laufzeit:** jede Rolle lädt jede Seite (Status, Weiterleitung zum Login, Abfragen). Axe und Reflow laufen für die Personaseiten
  (`axeRoles: "all"` in `pages.json`: Mein Tag, Dashboard) mit allen 16 Rollen, für alle anderen Seiten mit je einer Rolle je Rechtestufe
  (`AXE_ROLES` in `pages.spec.ts`: user, auditor, manager, admin, super-admin): Markup und Farben unterscheiden sich nur, wo die Seite
  selbst sich unterscheidet. Ein Hash des Markups je Seite sparte im ersten Messlauf nur 20 von 360 Läufen und wurde verworfen.
  Der Seitengang läuft in zwei Prozessen nebeneinander (`PAGES_SHARD=1/2` und `2/2`, jede Rolle in genau einem; Schale 1 hat zusätzlich Richtlinienfluss, Dialoge und die anonymen Seiten); `bin/merge-browser.php` addiert `browser.1.json` und `browser.2.json` zu `browser.json`, eine fehlende Schale ist ein eigener Fehler. Lokal ohne `PAGES_SHARD` läuft alles wie bisher in einem Prozess. Das Ergebnis nennt `numbers.loadSeconds` und `axeSeconds`. Gemessen (Lauf 47284003107, alle 482 Seiten): Browser-Schritt 32 Minuten (Laden 19, axe 11), ganzer Job 65 von 90 Minuten. Der Schritt hat ein eigenes Limit von 50 Minuten und `browser.json`
  wird nach jedem Konto geschrieben, ein Abbruch verliert Zusammenfassung und Hochladen also nicht (die Abdeckungsprüfung färbt ihn rot);
- rohe Wörter im sichtbaren Text (jede Rolle, jede Seite, ohne `code`/`pre`): ein nicht übersetzter Schlüssel (`risk.status.in_treatment`), ein gespeicherter Wert (`in_progress`) oder ein englisches Statuswort aus `translations/status_words.*` ist rot (Ausnahmen: `rawWordsKnown` in `budgets.json`, nur mit Grund);
- axe WCAG 2.2 AA in hell und dunkel (Ratsche `axeKnown` in `budgets.json`: leer, ein Fund ist rot);
- **Reflow bei 320 px** (WCAG 1.4.10): die Seite selbst darf nicht seitwärts scrollen; Tabellen scrollen im eigenen Container.
  Ratsche `reflowKnown` (Seitenschlüssel), die nur kleiner wird; Fundstelle (Element) steht im Ergebnis;
- `modals.spec.ts`: **Tastaturdurchlauf** der Dialoge (Enter öffnet, Fokus liegt im Dialog, Tab/Umschalt+Tab verlassen ihn
  nicht, Escape schließt, Fokus kehrt zum Auslöser zurück) auf drei Seiten mit Dialog. Fehlt der Auslöser, ist das ein Fund, kein Überspringen.

Lokal braucht der Browserlauf echte Frontend-Pakete: `cloud_vendor.py` legt leere Platzhalter in `assets/vendor/` an
(ohne Stimulus läuft kein Dialog, ohne Bootstrap-CSS stimmt kein Kontrast). Im Cloud-Thread die Pakete per `npm i` holen und
je Paket mit `esbuild --bundle --format=esm` nach `assets/vendor/<paket>/<name>.index.js` legen, dann `asset-map:compile`.

## Lokal ohne CI-Kosten

`INSTANCE_RESOURCES=Risk php tests/Instance/bin/probe.php write` schreibt nur diese Ressourcen; `php tests/Instance/bin/probe.php runtime`
braucht die laufende Instanz samt SMTP-Fänger (`up.sh` startet beide). Cloud-Thread: `INSTANCE_CHROMIUM=/opt/pw-browsers/chromium`
für den Browser, `npm ci --ignore-scripts` einmalig.

## Messwerte für andere Pakete

- „Mein Tag“ je Rolle: `summary.json` → `probes.browser.numbers.myDayQueriesMax/Min`, Einzelwerte in
  `results/browser.json` (vom Lauf erzeugt) → `matrix.queries["my-day"][rolle]`. Ziel des Lastpakets: höchstens 60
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
| `CoverageCheck::failures()` leer zurückgeben, oder die Zeile in `report.php` entfernen | `tests/Instance/CoverageCheckTest` |
| `MfaEnforcerSubscriber::onKernelRequest` sofort zurückkehren lassen | runtime (MFA: Dashboard öffnet mit dem Passwort allein) |
| `RestoreTenantGuard::mayOverwrite` immer `true` (belegt am 2026-12-03: Fremdes verändert, Privilegrolle kommt durch) | runtime (Restore) |
| ein Pflichtfeld im Entity-Callback einer Ressource auf `status` umlenken oder eine Ressource 5xx werfen lassen | write |
