# CLAUDE.md

Guidelines for Claude Code in this repository.

## Pflichtprogramm je PR (gestuft nach Risiko)

Der **Pfad der Änderung** entscheidet, nicht die Gewohnheit. Der Thread ordnet sich selbst ein, im Zweifel eine Stufe höher.
Gates laufen über **einen** Befehl: `python3 scripts/quality/run_gates.py --tier N` (Liste: `scripts/quality/gates.yaml`,
`--list` zeigt sie; CI ruft denselben Läufer).

| Stufe | Was | Pflicht lokal | CI |
|---|---|---|---|
| **0** Doku, Texte, Kommentare (`docs/**`, `*.md`) | keine Code-Wirkung | `lint:twig` falls Template berührt; `run_gates.py --tier 0` | Doku-only: nur Gate-Läufer Stufe 0, kein PHPUnit/vitest |
| **1** Oberfläche ohne Schreibpfad | Templates, CSS, Stimulus, Komponenten, Übersetzungen | + `--tier 1`, `lint:twig`, vitest, gezielte Tests | volle CI |
| **2** Code ohne Recht/Schreiben | lesende Services, Reports, Berechnung, Tests | + `--tier 2`, PHPStan, gezielte PHPUnit-Tests, **Fragen 3–5** | volle CI |
| **3** Schreibpfade, Rechte, Mandant, Lifecycle, Migration, Restore, Import, REST/MCP, Jobs, Auth, Workflows | `src/{Controller,Security,Entity,Lifecycle,Restore,Import,Mcp,Api,Job}/**`, `migrations/`, `config/{security,workflows}**` | **alles**: `--tier 3`, alle fünf Fragen im PR-Text beantwortet, Mutationsgegenprobe (Fixture oder Zeile in `scripts/README.md`), main mergen, offene PRs auf gemeinsame Dateien prüfen | volle CI |

**Vor jedem Commit:** betroffene Doku mitziehen (vorhandene Datei bearbeiten statt neue anlegen). Was ein Betreiber tun muss
oder beim Update merkt (Env-Variable, Webserver-Regel, datenbewegende Migration, Neu-Login, brechende API/MCP-Änderung,
geänderte Rollenrechte), steht im Abschnitt des nächsten Release in `UPGRADE.md` — dem einen Ort für Betreiberhinweise.
**Vor jedem Push:** `php -l` über geänderte Dateien, `lint:container` und `lint:twig templates/` (wenn berührt), das
Gate-Programm der Stufe, bei Stufe ≥ 2 PHPStan (`vendor/bin/phpstan analyse`), bei Stufe ≥ 1 gezielte Tests;
die volle Suite läuft in CI. Unverändert: nach einem Fehlschlag nur das Fehlgeschlagene neu laufen lassen, kein CI-Neustart
ohne Grund, eigenen PR squash-mergen.

## Fünf Fragen an jeden PR (Stufe 3 alle, Stufe 2 die Fragen 3–5)

Kein Korsett: Antworten in zwei Sätzen im PR-Text. Wer eine Frage nicht beantworten kann, hat die Lücke gefunden.

1. **Gibt es einen zweiten Weg?** Import, REST, MCP, Restore, Job, Scheduler, generischer Endpunkt. Hängt die Regel an der Entity oder der
   Methode (Attribut, Voter, Lifecycle), oder an einer Liste von Aufrufern? Zweiten Weg auf den einen umleiten, nicht auch absichern.
2. **Hält es unter Restore, abgeschaltetem Modul, Lese-Rolle und beim bloßen Ansehen?** Lässt der Restore die neue Regel durch,
   gilt es mit ausgeschaltetem Modul, schreibt ein GET, darf eine Rolle ohne Schreibrecht es auslösen?
3. **Hat es einen Verbraucher, und schlägt Fehlendes laut fehl?** Wer liest die Einstellung, das Feld, die Variable, ruft die Route,
   verlinkt die Seite? Ist „keine Daten“ ein eigener Zustand und nicht 100 %, `ok` oder ein stiller Default?
4. **Prüft der Test Verhalten oder schreibt er die Lücke fest?** Mach die geschützte Eigenschaft absichtlich kaputt: wird der Test rot?
   Neuer Fund = neuer Testfall oder Fixture, nicht ein neues Gate.
5. **Ist es das eine Muster?** Vorhandene Komponente, Resolver, Writer, Vokabular, Vorschlags-Queue genutzt statt ein zweiter Weg;
   Text und Hilfe sagen nur, was nicht schon dasteht (Norm, Beispiel, Folge, Vorgabe).

**Fix-PRs nennen die Herkunft** in einer Zeile: `Gefunden: vorher (<Prüfung>)` oder `Gefunden: nachher (<Rundgang, Nachtlauf, Review, Produktion>)`.
`python3 scripts/quality/fix_found_before_merge.py` zählt daraus den Anteil „vor dem Merge gefunden“ (Handwerkzeug, kein Gate).

**Keine neue Gate-Nummer ohne Beleg.** Ein Fund wird zuerst ein Testfall oder Fixture (`tests/PHPStan/Rule/Gate/Fixtures`,
Vertragstest mit Auto-Discovery), dann ein Weg, der die Fehlerklasse unmöglich macht (ein Schreiber, Regel an der Entity).
Ein neues Gate nur, wenn derselbe Fehler **zweimal** auftrat und sich nicht strukturell lösen lässt — dann als PHPStan-AST-Regel
mit Fixture (`// expect:`), eingetragen in `scripts/quality/gates.yaml` (nie als Schritt in `ci.yml`). Ein Gate, das die
Mutationsrunde als hohl gezeigt hat und dessen Fehlerklasse strukturell erledigt ist, wird gestrichen, nicht gehärtet.
Baselines wachsen nie (`GateManifestTest`); Baselines mit `deadline:` im Manifest werden bereinigt oder samt Gate gestrichen.

## Quick Reference

**Stack:** Symfony 7.4 LTS, PHP 8.5+ (image and CI tests: 8.6), Doctrine ORM 3.7, Doctrine-Migrations-Bundle 4.0, Twig 3.30, Stimulus 3.2 / Turbo 8, Bootstrap 5.3, FairyAurora v4 Design System, PHPUnit 13, Chart.js 4, API Platform 5

**Multi-tenancy:** Tenant-owned entities carry a `tenant_id` field (most of them); global catalogues
(frameworks, requirements, roles, permissions, policy templates, …) and child/join rows that inherit
the parent's scope do not. `TenantContext` service manages context.

**RBAC:** USER → AUDITOR → MANAGER → ADMIN → SUPER_ADMIN, plus holding-level
ROLE_GROUP_CISO + ROLE_KONZERN_AUDITOR, plus persona-roles
ROLE_CISO / ROLE_ISB / ROLE_RISK_MANAGER / ROLE_DPO / ROLE_COMPLIANCE_MANAGER /
ROLE_BCM_OFFICER / ROLE_TOP_MGMT (top management, read-only, board view; ROLE_ADMIN inherits neither it nor ROLE_DPO — Leitung and DSB steps need the assigned role, S28) — each
gates own dashboard at `/dashboards/<persona>`. "Which persona am I" is answered
ONLY by `App\Security\Persona\PersonaResolver` (table: `Persona` enum): login
landing, `/dashboards`, `PERSONA_*` voter attributes, tour, tour menu, My Day role
checks (`reaches()`, role hierarchy — never `in_array(..., $user->getRoles())`) and
report downloads (`ReportAccessVoter::*`, e.g. auditors get the audit package).
Plus fine-grained permissions.

## Essential Commands

```bash
# Development
composer install && php bin/console importmap:install
symfony serve

# Database
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console doctrine:migrations:diff  # after entity changes

# Testing
# ONE-TIME local setup — without it ~99 controller tests fail misleadingly:
#   1. .env.test.local with real DB credentials (.env.local is ignored in test env)
#      and a database whose name carries the _test suffix phpunit appends.
#   2. cp config/active_modules.yaml.dist config/active_modules.yaml
#      active_modules.yaml is gitignored and typically holds a small local set.
#      With modules missing, ModuleConfigurationService gates the page and the
#      controller redirects to /dashboard — the test then reports a bare
#      "Response is successful" failure that looks like a code defect but is not.
#      CI does this copy explicitly; see .github/workflows/ci.yml.
#   3. config/setup_complete.lock must exist, or the setup wizard intercepts.
php bin/phpunit
php bin/phpunit tests/Service/RiskServiceTest.php  # specific test

# Cloud threads (PHP 8.3, GitHub only over git): vendor/ in ~30 s, then PHPStan as in CI
python3 scripts/setup/cloud_vendor.py
vendor/bin/phpstan analyse -c phpstan.cloud.neon --memory-limit=2G --no-progress
bash scripts/setup/cloud_phpunit.sh   # PHPUnit: PHP 8.5 + Postgres from conda-forge, then PATH=/opt/cloudphp/wrap:$PATH
# own PHPStan rules use static reflection only (no is_subclass_of/class_exists) — scripts/README.md "Cloud-Threads"

# Workflows (Regulatory Compliance)
php bin/console app:generate-regulatory-workflows  # Align DB rows with the YAML (operators: /quick-fix)
php bin/console app:generate-regulatory-workflows --dry-run  # Only list what differs
php bin/console app:process-timed-workflows  # Process time-based auto-progression
php bin/console app:process-timed-workflows --dry-run  # Test without changes

# Quality
php -l src/Service/MyService.php  # syntax check single file
php bin/console cache:clear
php bin/console lint:container    # validate service wiring
php bin/console lint:twig templates/  # validate all templates
python3 scripts/quality/run_gates.py --tier 1  # all repo gates up to tier 1 (see "Pflichtprogramm"); --list shows them
python3 scripts/quality/check_translation_issues.py  # i18n quality (hand tool)
```


## Release-Workflow (since 2026-04-30)

**NIE direkt `git tag vX.Y.Z` + `git push`.** Releases laufen ausschliesslich
ueber drei definierte Kanaele — wenn der User "Release machen" / "publish" /
"taggen" sagt OHNE Form, IMMER zurueckfragen welche der drei Optionen:

| Form | Trigger | Docker-Tags | composer.json bumped? |
|---|---|---|---|
| **Stable** | release-please-PR wird **Montags automatisch gemerged** (geplant 07:23 UTC, Uhrzeit nicht garantiert — GitHub startet oft Stunden später; ein gescheiterter Lauf kommentiert den PR) (`release-please-auto-merge.yml`, startet CI per workflow_dispatch auf dem Release-Branch und merged nur bei grünem Lauf) — Skip via Label `release-blocked`/`do-not-merge`, Force via workflow_dispatch | `:vX.Y.Z`, `:X.Y`, `:latest` | ja, automatisch via release-please |
| **Dev** | GitHub Actions → *"Dev Release (manual)"* → bump-Input (patch/minor/major) | `:vX.Y.Z-dev.N`, `:dev` (rolling) | nein |
| **RC** | manuell `git tag vX.Y.Z-rc.1 && git push --tags` | `:vX.Y.Z-rc.N`, `:rc` | nein |

Conventional-Commits auf `main` sammeln; release-please haelt PR
automatisch aktuell. `fix:` → patch, `feat:` → minor, `feat!:` → major.
`chore/ci/test/style/docs` sind hidden im Changelog. CHANGELOG.md NICHT
manuell editieren (ausser fuer Backfill-Edge-Cases) — release-please
verwaltet `[Unreleased]` + Sections.

Cadence-Disziplin: Stable-Releases werden automatisch wochentlich gebuendelt
(Mo). Kein "Maschinengewehr-Tagging" mehr moeglich. Hot-Fix-Bedarf vor Mo:
workflow_dispatch auf "Release Please Auto-Merge". User-Disziplin-Erinnerung:
PR-Label `release-blocked` setzen wenn Mo-Release uebersprungen werden soll
(z.B. wenn ungeloester Bug noch reinmuss).

Config-Files: `release-please-config.json`, `.release-please-manifest.json`,
`.github/workflows/release-please.yml`, `.github/workflows/release-please-auto-merge.yml`,
`.github/workflows/dev-release.yml`, Tag-Regeln in
`.github/workflows/ci.yml` (`steps.meta.tags` Block). Vollstaendige Doku in
`CONTRIBUTING.md` § *Release Cadence* + § *Dev / Pre-Release Builds*.

## Configuration Files

- `config/services.yaml` - Service definitions
- `config/packages/security.yaml` - Auth/authz config
- `config/modules.yaml` - Feature module definitions
- `config/active_modules.yaml` - Enabled modules

## When to Consult External Docs

Only fetch additional documentation when:
- Working with unfamiliar Symfony bundles
- Implementing new API Platform features
- Complex Doctrine mapping scenarios
- Security-critical implementations

For standard CRUD, forms, templates, and services - this guide plus codebase exploration should suffice.

## Weitere Regeln (laden pfadgebunden)

Der Rest dieser Anleitung liegt in `.claude/rules/`; jede Datei lädt, sobald Claude eine passende Datei liest oder
schreibt (Frontmatter `paths`). Wer Dateien nur per `sed -i`/Shell ändert, liest die Datei vorher selbst. Dasselbe
gilt für Regeln, die ein Thread für seine Stufe braucht: im Zweifel die Datei öffnen.

- `.claude/rules/async-jobs-operator-ui.md` — Operator-UI und asynchrone Admin-Jobs
- `.claude/rules/architecture.md` — Architektur-Kurzführer (Verzeichnisse, Schlüsseldienste, Einzelschreiber)
- `.claude/rules/development-patterns.md` — Entwicklungsmuster (Features, Formulare, Listen, Anzeige, Übersetzungen)
- `.claude/rules/lifecycle-workflows.md` — Lifecycle (Symfony Workflow) und regulatorische Workflows
- `.claude/rules/suggestions-mcp.md` — Vorschlags-Queue und MCP-Anbindung
- `.claude/rules/module-awareness.md` — Modul-Gating
- `.claude/rules/coding-standards.md` — Coding Standards und Symfony-Best-Practices
- `.claude/rules/security-checklist.md` — Security-Checkliste
- `.claude/rules/common-pitfalls.md` — Häufige Stolperfallen
- `.claude/rules/aurora-ui.md` — Design-System FairyAurora v4 und Komponenten
