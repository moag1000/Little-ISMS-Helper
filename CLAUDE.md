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

## Operator-UI (CLI-Vermeidung)

Self-hosted-Operator hat `/quick-fix` als Web-UI fuer:
- Pending-Migrations anwenden (mit Auto-Chain Reconcile bei non-destructive Drift)
- Schema-Drift reconcilen (mit destructive-Confirm-Checkbox bei DROP/TRUNCATE)
- DataRepair: Orphans assignen, Tenant-Mismatches fixen, Duplikate bereinigen
- "Alles-Sicher-Reparieren" Convenience-Button

CLI nur fuer destructive-edge-cases wenn UI-Auto-Recovery scheitert. Doku:
`docs/user-guide/QUICK_FIX.md`.

## Async Admin Jobs

Long-running admin tasks (> PHP-FPM 30 s limit) run asynchronously and report
status via `var/jobs/<uuid>.json`. The frontend polls
`GET /admin/jobs/{uuid}/status` every 3 s (Stimulus `async-job` controller).

**Two execution strategies, chosen by the `app.async_job.runner` parameter:**

| Strategy            | Use when                              | Worker needed? |
|---------------------|---------------------------------------|----------------|
| `in_request` (default) | Shared hosting / no shell access     | No — uses `fastcgi_finish_request()` |
| `messenger` (opt-in) | Multi-server / dedicated worker box  | Yes — `messenger:consume async` |

Switch via env: `APP_ASYNC_JOB_RUNNER=messenger`.

### In-request runner (default — shared-hosting friendly)

The runner flushes the response to the browser, calls
`fastcgi_finish_request()` (or `litespeed_finish_request()`), then keeps the
PHP-FPM worker executing the job until completion. Falls back to synchronous
execution under CLI / non-FPM SAPIs so phpunit + console commands work
unchanged.

`InRequestJobRunner` lives at `src/Service/Job/InRequestJobRunner.php`.
The detach helper is shared with the setup-wizard via
`App\Controller\Trait\DetachableResponseTrait`.

### Adding a new async admin job

1. Create `src/Job/MyJob.php` implementing `App\Job\AsyncJobInterface`
2. Inject services via constructor (autowired automatically)
3. Implement `run(JobContext $ctx)` — call `$ctx->progress()` and `$ctx->message()`
4. In the controller — use the **`AsyncJobDispatcher` facade** (P-16, since
   2026-05-23) for the canonical PRG-redirect pattern:
   ```php
   return $this->asyncJobDispatcher->dispatchWithProgress(
       request: $request,
       jobClass: MyJob::class,
       jobArgs: ['myArg' => $val],
       jobName: 'admin.my_job',
       payload: ['_label' => '…', '_subtitle' => '…'],
       returnUrl: $this->generateUrl('admin_my_index'),
       downloadRoute: 'admin_my_download', // exports: stores `_download_url` with the job id
   );
   ```
   For the rare case where you need direct template rendering (non-Turbo /
   XHR JSON envelope / payload-patching with the freshly-minted UUID), drop
   to the lower-level primitives:
   ```php
   $jobId = $this->jobStatusService->create('admin.my_job', $payload);
   $response = $this->render('...progress.html.twig', [
       'jobId' => $jobId, 'cancelUrl' => '...',
   ]);
   return $this->jobDispatcher->dispatch(
       MyJob::class,
       ['myArg' => $val],
       $jobId,
       $response,
       $request->getSession(),  // released early so polling does not block
   );
   ```
5. Include `_async_job_progress.html.twig` in the progress template (only
   needed for the rare direct-render variant — `dispatchWithProgress()`
   redirects to the shared `admin_job_progress_page` route).

**Critical ordering invariant:** `$this->render(...)` MUST come before
`$jobDispatcher->dispatch()` — the response body must exist when the runner
flushes it.

**Jobs must NOT depend on request-bound services** (Session, Request,
FlashBag, TenantContext-via-request). After `fastcgi_finish_request()` the
session is read-only and the original request is gone. Pass everything you
need (tenantId, userId, …) through `$args` at dispatch time — see
`ExportRisksJob` as the reference pattern. The shared EntityManager
keeps working after detach.

**Language (W10):** `JobDispatcher` stamps the dispatching person's locale into the args (`locale`, a job may
name its own) and both runners run the job under `LocaleSwitcher` (`App\Service\Job\JobLocale`); scheduled
report attachments render in the schedule's language (`Report\ScheduledReportAttachment`). PDFs carry
`<html lang="{{ app.locale }}">` (not `app.request.locale`: jobs have no request) and no text outside `|trans`
(Gate 102, `check_pdf_i18n.py` + `tests/Contract/ExportLocaleContractTest`).

**Tenant scope + ownership (security):** jobs that read tenant data take the
scope from `JobTenantScope::argsForCurrentUser()` at dispatch and call
`JobTenantScope::resolve($ctx)` in `run()`, passing the tenant into every
query — never rely on the Doctrine tenant filter (unarmed outside
kernel.request) and never fall back to `findAll()`. `JobStatusService::create()`
records the dispatching user + tenant; every download / status endpoint for a
job id carries `#[IsGranted(AsyncJobVoter::ACCESS, subject: 'id')]` (owner or
SUPER_ADMIN only).
Code that needs an organisation in `TenantContext` (services reading it, the audit log) scopes it with
`TenantContext::runAs($tenant, fn)` / `runWithoutOrganisation(fn)`, which put the previous state back —
the worker runs the next command in the same container; it resets the context after every message
(`TenantContextResetSubscriber`). A bare `setCurrentTenant*()` / `setNoOrganisation()` fails Gate 97
(PHPStan rule `TenantPinRestoreRule`, T4) unless it sits in a restoring `finally` or carries `// @tenant-pin-ok: <reason>`;
`tests/Scheduler/ScheduledCommandsTenantIsolationTest` runs every scheduled command in one kernel (S23).

### Advanced — Messenger worker (opt-in, for dedicated infra)

Set `APP_ASYNC_JOB_RUNNER=messenger` to route `ExecuteJobMessage` through
the doctrine async transport. Worker start:

**When running in Messenger mode:** Worker-Health-UI at
`/admin/queue-status` (route `admin_queue_status`) shows queue depth + last
heartbeat + "Process queue now" emergency-trigger button. Shared-hosting
users without shell access can use the cron pattern documented in
`docs/user-guide/HOSTING_WORKER.md`. **Default in-request runner needs none
of this — only Messenger mode does.**

```bash
# Dev
php bin/console messenger:consume async --time-limit=300 -vv

# Production — systemd unit
# /etc/systemd/system/isms-worker.service
[Unit]
Description=Little ISMS Helper Messenger Worker
After=network.target

[Service]
User=www-data
WorkingDirectory=/var/www/isms-helper
ExecStart=/usr/bin/php bin/console messenger:consume async --time-limit=3600 -vv
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
```

```bash
systemctl enable isms-worker && systemctl start isms-worker
```

### Key files

- `src/Service/Job/AsyncJobDispatcher.php` — P-16 boilerplate-reduction facade (use this for new endpoints — replaces the 5-step ritual with one call)
- `src/Service/Job/JobDispatcher.php` — lower-level dispatch primitive controllers inject
- `src/Service/Job/InRequestJobRunner.php` — default strategy (FCGI detach)
- `src/Service/Job/MessengerJobRunner.php` — opt-in Messenger strategy
- `src/Service/Job/JobStatusService.php` — file-based status store
- `src/Job/AsyncJobInterface.php` + `JobContext.php` — contract + context
- `src/Message/Job/ExecuteJobMessage.php` — Messenger envelope (opt-in path)
- `src/MessageHandler/Job/ExecuteJobHandler.php` — worker handler
- `src/Controller/Admin/JobStatusController.php` — polling endpoint
- `src/Controller/Trait/DetachableResponseTrait.php` — buffer-drain + FCGI helper
- `templates/_components/_async_job_progress.html.twig` — progress partial
- `assets/controllers/async_job_controller.js` — Stimulus polling controller

## Architecture Quick Guide

**Directory Layout:**
- `src/Entity/` - Doctrine entities (most tenant-owned with `tenant_id`; count: `ls src/Entity/*.php | wc -l`)
- `src/Service/` - Business logic (top-level facades plus subnamespaces per area)
- `src/Controller/` - HTTP handlers
- `src/Command/` - Console commands
- `src/Security/Voter/` - Authorization voters
- `templates/` - Twig templates
- `assets/controllers/` - Stimulus JS controllers
- `translations/` - Translation files, one YAML per domain and language (`ls translations/*.de.yaml | wc -l` counts the domains)

**Key Services:**
- `RiskService`, `AssetService`, `ControlService` - Core CRUD
- `AuditLogger` - Compliance audit trail
- `BackupService`, `RestoreService` - Data backup/restore
- `TenantContext` - Multi-tenant scoping
- `WorkflowService` - Workflow instance management (facade — stable public API)
- `FieldCompletionAutoTransition` - Event-driven auto-progression listener (canonical since Y.1)
- `ModuleConfigurationService` - Module activation check (per tenant)
- `Register\RegisterCatalog` - the norm registers (ISO 27001 4.1–7.4): one entity `IsmsRegisterEntry`, types in
  `App\Enum\RegisterType` (a new register = a new case, not a new table), proposals from existing records in
  `RegisterProposalProvider`; guide `docs/user-guide/REGISTER.md`
- `Compliance\Fulfillment\FulfillmentDerivationService` - the ONLY writer of a requirement fulfilment's
  percentage/status: `FulfillmentRuleEngine` derives it from the tenant's controls, mappings and maturity rows;
  hand values beside a rule are overrides (`override()` with reason + review date), `setManual()` only without
  rule. Rule order: maturity → controls → records (`RecordCheckRule`: the compliance wizard's data checks by
  `clause`/`article`, so a new wizard check with a clause feeds fulfilment; checks without one take their
  category's; controls AND records behind one requirement average, kind `controls_records`) → mappings. Record
  check types for norm data: `register_coverage`, `management_decision`, `training_participation`,
  `reporting_duty`, `deadline_adherence` (duties of the deadline sources done on time, ISO 8.1/9.1),
  `record_completeness` (fields on existing records, DORA 14/17/18/26/30 — Art. 26 = closed TLPT within 36 months, ISO A.5.23 cloud suppliers; `gap_title` for "nothing recent"), `account_mfa`
  (privileged local accounts with a second factor, NIS-2 21(2)(j)) (`ComplianceWizard\RecordCheck`, defs via
  `RecordCheck::register()/decision()/deadlines()/fields()`); `clause_coverage` = ISO 4.4 from clauses 4–10; a check whose
  catalogue numbers rows apart from the article names them in `requirements` (exact ids; NIS-2 Art. 23, thematic DORA) —
  `WizardReferencesHitCatalogueTest` fails on a clause/article that hits no loaded requirement or a type without handler; a new record
  type that feeds them adds one line to `RecordChangeCollector::CHECK_TYPES` (`deadline_adherence` needs none: any
  record a deadline source knows triggers it on create/delete/date or status change). On top, `AuditResultRule` caps the
  value with the newest audit-checklist verdict of a reported audit (12 months; compliant at 100 % → Verified; saved only by
  auditors/managers/lead auditor+team); the checklist is built
  from the audit scope by `Audit\AuditChecklistGenerator`. Evidence behind a
  requirement comes only from `RequirementEvidence` (requirement + fulfilment + controls, tenant-filtered; exports use
  `Export\EvidenceDocuments`) — never `getEvidenceDocuments()`/`getMappedControls()` of a global requirement.
  `ControlChangeCollector` recomputes on control saves; nightly `app:compliance:refresh-fulfillments`.
  Never `setFulfillmentPercentage()` directly. Guide: `docs/user-guide/ERFUELLUNG_AUS_DATEN.md`.
  A Reifegrad (Ist/Soll: MRIS, industry baselines) of a global requirement is the organisation's: read/write only via
  `Compliance\RequirementMaturity` (fulfilment row; own TISAX upload rows keep theirs) — `RequirementMaturityAccessTest`.
- `Group\HoldingScope` - the one way to read across the corporate tree (`read()`, `asTenant()`); while it runs,
  `App\Doctrine\HoldingIncidentFilter` hides other organisations' incidents with `visibleToHolding = false`, so group
  views need no own flag check. The corporate structure (parent, governance rules) is written only by
  `Group\CorporateStructureChange` (audit log with before/after), from both admin pages.
- `Responsibility\ResponsibilityResolver` - the one answer to "who has to act": holders on the record
  (owner/assignee, Person via `linkedUser`) → deputies → fallback roles (hierarchy, not mere admin
  inheritance; `thenRoles()` = wider circle) → admins (not for `withoutAdminFallback()`: board decisions wait for
  ROLE_TOP_MGMT). A record several sources know: everybody named on the strongest step any source reaches. Never route reminders or approvals via `findByRoleInTenant()`/`getRoles()`.
  Who is reminded may act there: `RecordResponsibleVoter` (`RECORD_RESPONSIBLE`), actions take
  `#[IsGranted(new Expression(RecordResponsibleVoter::MANAGER_OR_RESPONSIBLE), subject: 'x')]` ("role OR
  responsible"); `DeadlineLinkReachabilityTest` fails when a source's link shuts out who it reminds.
  Responsibility is a right, so nobody without ROLE_MANAGER makes themselves responsible for an existing record
  (`EventListener\SelfAssignmentGuard` on flush, slots found by `ResponsibleSlotWriteContractTest`) and only a
  manager sets `Person.linkedUser` (S20); on create too for classes marked `#[ResponsibilityGrantsAuthority]` (S28,
  discovery in `ResponsibleSlotWriteContractTest`). Write rules live on the entity, not in the FormType (S22):
  `#[CreateOnly]` (manager corrects after create, with a reason: form field or `X-Correction-Reason`,
  `WriteRule\CorrectionReason`, audit-logged), `#[ManagerOrResponsibleField]` (classification: manager or
  the holder), `#[ApiReadOnlyEvidence]` (the step writes it); `EventListener\WriteRuleGuard` enforces them on
  flush for every writer (acting person = `Security\ActingUser`: token, else the job's dispatcher via `Job\JobActor`), `WriteRuleFormExtension` disables them in forms, the bulk import writes through
  `Import\ImportEntityWriter` (validator per row, preview too). Gate 96 `tests/Security/WritePathParityTest`.
- `Deadline\DeadlineSource` - one implementation per kind of duty with a deadline (`responsibleOf()`,
  `profile()` = My Day bucket, lead days, norm reference). `Planning\Source\SourceAdapter` extends it.
  My Day and reminder mails read only from these; a new norm = new sources. A duty that is one date field of one
  entity is an entry in `config/deadline_types.yaml` (generic `Deadline\Configured\ConfiguredDeadlineSource`,
  admin overview `/admin/deadline-types`), never a new class; classes only for computed dates or cross-record logic.
  Doc: `docs/DEADLINES_AND_RESPONSIBILITY.md`
- `Reminder\ObligationReminderService` - the one reminder path (`app:send-reminders`, scheduler every 15 min):
  daily digest at the tenant's hour (`ReminderSettings`, default 07:00, user opt-out), hour deadlines at once,
  each sent duty stored as `ObligationNotice` (bell "Meine Erinnerungen"). Never add a per-duty reminder command.
- `RecurringDuty\RecurringDutyCatalog` - recurring norm duties without a date on a record (duty calendar
  `/recurring-duties`); a duty with a date field gets a `DeadlineSource`, never a catalogue entry. Cadence words
  on records become months only via `App\Util\Cadence`.
- `Kpi\KpiCatalog` - the one source of management KPIs (stable keys, tenant KPI thresholds applied,
  euro KPIs from the risk quant fields). Dashboards pick tiles by key: Twig `kpi('<key>')`,
  `_components/_kpi_tile.html.twig`; never call `DashboardStatisticsService::getManagementKPIs()`
  directly (Gate 74). Risk bands come only from `App\Risk\RiskMatrixThresholds`
  (`classify()`, `criticalMin()/highMin()/mediumMin()`; Twig `risk_level_band()`, `risk_bands()`): the edges are the
  organisation's (Admin > Risikokriterien, `RiskScaleProvider`, default 20/12/6) — never literal 20/12/6 (Gate 87).

**Core Entities:** Asset, Risk, Control (93 ISO 27001 controls), Incident, Document, ComplianceFramework, User, Tenant, Role, Permission, Workflow, WorkflowInstance, WorkflowStep, DataBreach

## Development Patterns

**Adding Features:**
1. Entity with `tenant_id` → `src/Entity/`
2. Migration: `php bin/console doctrine:migrations:diff`
3. Service for logic → `src/Service/`
4. Controller → `src/Controller/`
5. Templates → `templates/`
6. Translations → `translations/[domain].{de,en}.yaml` (see Translation Domains below)
7. Tests → `tests/`

**Status fields are first-class lifecycle fields.** When an entity has a
`status` column (e.g. `draft`, `in_review`, `approved`, `published`,
`archived`), wire bulk-status-change support via the canonical
`_bulk_action_bar.html.twig` with `actions: ['status_change', 'approve']`
(emits `.fa-bulk-btn` BEM classes; add `variant: 'brand'` for hero lists).
The server enforces a 5-transition matrix: `draft→in_review`,
`in_review→approved`, `in_review→draft`, `approved→published`,
`published→archived`, `archived→published`. Do not allow arbitrary
status targets; validate the transition server-side.

**SectionPolicy (FormType convention, S4 Foundation P-2).** Non-trivial
FormTypes (anything with >6 fields, or any FormType where some fields are
regulatorily critical) implement `App\Form\SectionMapInterface` and declare
an explicit `getSectionMap()` returning `section-key => [field, ...]`. The
`_auto_form.html.twig` renderer uses this map to group fields into named
sections (`overview`, `recovery`, `team`, `communication`, `resources`,
`activation`, `testing`, `audit_metadata`, `results`, `lessons_learned`,
`details`, `contact`). Section labels resolve to `form.section.<key>` in
the `messages` domain. Fields not covered by any section leak into a
deprecation-flagged "Sonstiges" bucket in dev — `scripts/quality/check_form_sections.py`
(CI Gate 59) checks both directions: parity between builder and section-map for
FormTypes that implement the interface, and that every FormType with more than
six fields implements it at all. Existing offenders are listed in
`scripts/quality/baselines/form_sections.txt`; new ones fail CI. The convention exists
because the previous catch-all silently buried ISO 22301 Cl. 8.2.2 RTO/RPO
fields and BC-Exercise result-fields among unrelated data.

**Forms (UI wave F).** From 25 visible fields `_auto_form` uses the outline rail on its own;
open on load are the first section, sections with an empty required field and sections with
an error, the rest is collapsed with "n von m ausgefüllt". The `unsaved-changes` controller
on `<body>` guards every Symfony POST form (opt out: `data-unsaved-guard="off"`). Context
prefill for `/new` forms lives in `App\Service\Prefill\RecordPrefill` (`?fromAsset=`, `?fromLocation=`,
`?fromRisk=`, `?fromIncident=`, `?fromVulnerability=`, same tenant only); "derive" buttons on
detail pages come from `EntityLinks::DERIVE`. Owners are only User/Person references (the free-text owner
columns were dropped in 2026-11); code that shows or mails an owner reads the `getEffective*()` accessor
(names) or `OwnerResolver::recipient()` (mail). An owner given as text (import column, GSTOOL, old backup)
becomes a User/Person via `App\Service\Owner\OwnerTextResolver` (unknown name → new Person); the old
keys are listed in `App\Service\Owner\LegacyOwnerColumns::FIELDS`. Remaining free-text fields without a
person slot (context, management review) use `App\Form\Util\LegacyFreeTextField::hideWhenEmpty()`. Mapping screens include
`compliance/mapping/_hub_tabs.html.twig` (one menu entry, four tabs).

**One list, not two (P5).** A risk's controls live only on the risk (`Control.risks`); a treatment plan's
`getControls()`/`addControl()` read and write that list. Risks of an incident are only `RiskIncidentLink`
rows (`Incident::getRiskLinks()`, `getLinkedRisks()`; `getRealizedRisks()` = types materialized /
mitigation_failed). A supplier's subcontractors are only `DoraSubcontractor` rows
(`Supplier::getSubcontractorChain()` derives the array view); the AVV is only `hasDPA`/`dpaSignedDate`. A value the tool derives (plan progress, asset availability from the BIA) is made
read-only with `App\Form\Util\DerivedField::readOnlyWhen()`; changes come as a suggestion. Guide:
`docs/user-guide/EINE_LISTE.md`.

**Display conventions (UI wave G).** Dates in text output go through `|fa_date` / `|fa_datetime`
(admin format + timezone, null → "-"; seconds `fa_datetime(true)`), times through `|fa_time`, months through
`|fa_month` (Gate 77 rejects every other `|date()` format in text) — `|date('Y-m-d')` only in attributes/URLs.
Statuses without a lifecycle (workflow instances, consents, import rows, compliance results) take
their tone from `_components/_status_vocabulary.html.twig` (`status_tone(vocabulary, x)`), lifecycle entities from
`_fa_status_chip` (tone = `metadata.tone` of the workflow place), severity/criticality/priority scales from
`pill_tone_severity()`, stored Bootstrap colours from `pill_tone_bs()`, flash labels from `flash_tone()`; all tables live
in `App\Twig\StatusVocabulary` — one tone per value (`StatusToneConsistencyTest`, W7); the one empty-value placeholder
is `—` (`|fa_date` renders it for null);
no local `statusColors` maps and no inline tone chains (`x == 'open' ? 'danger' : …`, rule `ternary-tone`),
status pills only in primary/accent/success/warning/danger/neutral, no own `<main>`, one `<h1>` (the page header's),
Bootstrap tooltips only on focusable elements (Gate 78). Search and commands are one overlay
(`_command_palette.html.twig`, ⌘K/⌘P/`/`, triggers carry `data-command-palette-open`); its
commands use `path()` and are gated by module and role. Page hits come from
`App\Service\Search\NavigationSearch` (texts in the `search_nav` domain, DE + EN; `roles` = the attribute the
controller checks, so search never offers a page that answers 403).

**Decisions (UI wave H).** Every approve/reject dialog (workflow step, four-eyes request,
risk acceptance) is `decision_modal()` from `templates/_macros/workflow.html.twig` (record,
business line, comment/reason) — no hand-written approve modal. Below 576 px `fa-modal.css`
turns confirm/settings dialogs into a bottom sheet (full-width 44 px buttons, 16 px inputs);
My Day swaps its KPI tiles for a jump-chip strip. Other lists keep horizontal table scroll.
Phone navigation (< 768 px) is the same header + sidebar + flyouts, made touch-usable in the
"Phone navigation" block of `fairy-aurora-responsive.css` (sticky header, `--fa-header-h`, flyout
as full sheet with ← back); hover handlers in `mega-menu` react to `pointerType === 'mouse'` only
(a touch tap fires enter + click), `sidebar-toggle` swipes only to close. No second nav system.

**UI copy (Gate 71, `check_copy_slop.py`).** A toast is a participle, not a sentence:
"Gespeichert.", "Export gestartet." — no "erfolgreich"/"successfully", no "!" anywhere in
UI text (urgency comes from the toast colour and the words). Help texts only when they add a
norm reference, an example, a consequence or a default; page subtitles say what the user
decides on the page or are omitted. Empty states: "Keine X vorhanden." / "Keine Treffer.".
Alva hints ≤ 140 characters, one action each. The `<title>` suffix lives only in
`base.html.twig`. Icons only on primary, danger and icon-only buttons. The page-header badge carries record data (reference number, code, status), never the navigation level.

**Accessibility (Gate 103, W11).** `check_a11y_static.py`: every `<th>` has `scope`, every `<canvas>` has
`role="img"` + `aria-label` (chart controller: required `data-chart-label-value`), icon-only buttons/links carry
`aria-label`, `role="banner"` only in base layouts, click handlers on non-interactive elements need `role="button"`
+ `tabindex="0"` + Enter/Space (`keydown.enter->…`). `check_token_contrast.py`: text tokens ≥ 4.5:1 on every surface in
light and dark, `--input-border` ≥ 3:1; text never uses the display tokens (`color: var(--primary)` → `--primary-strong`,
warning → `--warning-text`). The form theme links help + errors via `aria-describedby`, sets `aria-invalid`, and
names compound fields as `role="group"`.

**Inline JavaScript & CSP:** `script-src` has no `'unsafe-inline'` — every
inline `<script>` needs `nonce="{{ csp_nonce() }}"`; no `on*=` handlers or
`javascript:` URLs (use Stimulus `data-action`, generic helpers in
`ui_actions_controller.js`: print, autoSubmit, submitOnce, toggle, disclose,
copyToClipboard, confirm, …); no CSS imports in JS modules. Gate 67 enforces it.

**Stimulus wiring (Gate 79, `check_stimulus_wiring.py`).** Stimulus fails silently, so the gate
checks every `data-controller`, `foo#bar` action, `data-foo-target` and `data-foo-x-value` in
`templates/` and `src/` against `assets/controllers/` (controller exists, method exists, target and
value declared) and fails on controllers nothing attaches. Reuse before adding: modal → `fa-modal`
(+ `fa-modal-dispatcher`), confirm before submit → `ui-actions#confirm`, list selection → `bulk-actions`,
side sheet → `fa-drawer` (link with `data-turbo-frame="fa-drawer"` + `_layouts/_drawer_shell.html.twig`),
chart → `chart` (type/data/options values). Never assign `this.scope`/`this.element`/… in a controller.

**Modal Pattern (Important):**
Bootstrap loaded async via ES Module. For inline scripts:
```javascript
// Wait for Bootstrap availability
if (window.bootstrap && window.bootstrap.Modal) {
    const modal = new window.bootstrap.Modal(element);
    modal.show();
}
```

Custom modals (like command palette) use CSS classes instead of Bootstrap Modal JS for reliability.

**Turbo Navigation:**
- Use `turbo:load` event for page-specific JS initialization
- Set `<meta name="turbo-cache-control" content="no-cache">` for dynamic pages

**Routes:**
- Locale-prefixed: `/{locale}/dashboard` (de, en)
- Admin routes: `/admin/` or `/{locale}/admin/`
- Routes without the locale prefix (QuickFix, Home, SSO, probes, public token URLs): declare them as
  `#[Route]` attributes and import the controller as a single file AFTER `app_routes` in
  `config/routes.yaml` — the directory import's `exclude` list is not honoured, so the later
  registration has to replace the prefixed duplicate by route name.

**Translation Domains:**
The application uses domain-specific translation files instead of monolithic `messages.*.yaml` files.

Structure:
- `translations/` contains one YAML file per domain and language (`{domain}.{de,en}.yaml`)
- Each functional area has its own domain: `nav`, `mfa`, `tenant`, `role_management`, etc.
- `messages.{de,en}.yaml` remains as fallback for common/cross-domain terms

Usage in Twig templates:
```twig
{# ALWAYS specify the domain explicitly #}
{{ 'nav.dashboard'|trans({}, 'nav') }}
{{ 'tenant.title.edit'|trans({}, 'tenant') }}
{{ 'mfa.setup_totp.title'|trans({}, 'mfa') }}

{# messages domain for common terms #}
{{ 'common.save'|trans({}, 'messages') }}
```

Main domains (`ls translations/*.de.yaml` lists all):
- **Navigation:** nav, dashboard, ui, help, welcome
- **Access Control:** mfa, role_management, session, user, security, four_eyes
- **ISMS Core:** assets, risk, control, incident, audits, audit_log, audit_freeze, soa, context, risk_appetite, risk_treatment_plan
- **BCM:** bcm, bc_plans, bc_exercises, crisis_team, business_process
- **Compliance:** compliance, compliance_import, compliance_inheritance, compliance_policy, compliance_wizard, policy_wizard, policy_approval, privacy, interested_parties, objective, consent, data_subject_request, dora, nis2
- **Management:** tenant, admin, management_review, analytics, reports, management_reports, kpi
- **Operations:** document, workflows, training, change_requests, patches, notifications, scheduled_reports, tags
- **Reports:** gap_report, group_report, portfolio_report, security_reports, report_builder
- **Resources:** suppliers, locations, people, physical_access, prototype_protection, industry_baseline
- **Technical:** monitoring, crypto, vulnerabilities, threat, bulk_delete, field, loader_fixer, emails
- **Setup:** setup, setup_wizard, wizard
- **Validators:** validators (form validation messages)

When adding new features:
1. Check if a relevant domain exists
2. If yes: add translations to that domain file
3. If no: create new `[feature].{de,en}.yaml` files
4. Use explicit domain parameter in all `|trans()` calls

Benefits:
- Faster translation lookups (no fallback searching)
- Better IDE autocomplete support
- Clearer organization and maintenance
- Reduced merge conflicts

JavaScript texts:
- Never hard-code UI text in `assets/**/*.js`. Add it to `translations/ui.{de,en}.yaml`
  under `ui.js.<controller>.<key>` and read it with `faT('<controller>.<key>', {'%x%': v})`
  (`assets/js/fa-i18n.js`). Every `ui.js.*` message is shipped automatically as
  `window.translations.ui` by `_components/_js_translations.html.twig`
  (`App\Twig\JsTranslationsExtension`); `tests/Twig/JsTranslationsExtensionTest.php`
  fails when a `faT()` key is missing in DE or EN.
- Template-specific texts may still travel as `data-<controller>-<name>-value`;
  the controller then falls back to `faT()`.

Translation Quality:
- Use `scripts/quality/check_translation_issues.py` to find:
  - Hardcoded text that should be translated
  - Missing domain parameters in |trans calls
  - Untranslated HTML attributes (title, aria-label, placeholder)
  - Invalid or missing translation domains
- Run before commits to maintain translation quality
- See `scripts/README.md` for details

## Lifecycle (Symfony Workflow Foundation P-4b)

Every entity with a `status` field that goes through staged transitions uses **Symfony Workflow** as the canonical state-machine engine. The `LifecycleService` facade exposes `transition($entity, $workflowName, $transitionName, $user, $reason)` — call-sites MUST go through this facade, NOT through direct `setStatus()`. The facade checks the acting person's roles itself (S21, `Lifecycle\TransitionAccess` →
`LifecycleVoter` via `isGrantedForUser`: four-eyes approver, else `$user`, else the logged-in user); system callers pass
`automatic: true`, callers that checked a narrower rule (approval-chain step, risk-acceptance tier) pass
`approverAuthorityVerified: true`; transitions without roles are service-only. Durable test
`tests/Lifecycle/LifecycleServiceRoleContractTest`. S27: approval-chain steps (`workflow_instance_lifecycle`, not
`start`) run only through `WorkflowService` (`canUserApprove`; ROLE_TOP_MGMT / ROLE_DPO steps without admin
override, `Security\Authority\ExplicitRole`); a four-eyes approver is never taken from the request — the step files a
counter-sign request (`Lifecycle\FourEyes\LifecycleCountersign`) that the second person confirms signed in, and
`TransitionAccess` refuses an approver who is not the session user (`GenericEndpointRespectsStepAuthorityTest`,
`EvidenceNamesActorTest`). Audit work is `AUDIT_WORK` (`AuditWorkVoter`: auditors, managers, the audit's
responsible people), never a bare `ROLE_AUDITOR`, which top management and the group roles inherit to read
(`tests/Security/AuditWorkPathsTest`).

**Two-layer config:**
- Static baseline: `config/workflows/<entity>.yaml` (places + transition wiring — immutable at runtime)
- Tenant overrides: `lifecycle_config` DB-table (admin UI at `/admin/lifecycle-overrides`) — overrides `roles`, `reason_required`, `four_eyes`, `module` metadata per tenant, only as far as
  `LifecycleOverridePolicy` allows (tighten, never loosen: roles from `RoleNames` without ROLE_USER/reviewers, ROLE_TOP_MGMT/ROLE_DPO
  transitions locked, YAML four eyes/reason/module stay; override roles must narrow the YAML roles — `narrows()`);
  the resolver uses the RECORD's tenant. A record may narrow its own roles via `Lifecycle\RecordTransitionRoles`
  (policies: CISO/TOP_MGMT). Transition metadata `responsible: true`
  also opens it to `RECORD_RESPONSIBLE`. A new admin setting needs a consumer (`tests/Lifecycle/AdminSettingConsumersTest`); approval-chain
  steps (`/admin/workflows`) are read-only, per-org step overlays were removed in S15

**Effective metadata resolution:** `LifecycleConfigResolver::resolve()` merges YAML + DB-overrides. Voter / Guards / Listeners ALWAYS read via Resolver, never from YAML directly.

**Existing workflows** (authoritative list: `config/packages/workflow.yaml` imports):
- `document_lifecycle` (5 stages: draft → in_review → approved → published → archived)
- `processing_activity_lifecycle` (5 stages, GDPR-gated — `privacy` module required)
- `isms_objective_lifecycle` (5 custom stages: in_progress / achieved / delayed / cancelled)
- `policy_template_lifecycle` (5 stages, isActive-sync on publish/archive)
- `asset_lifecycle` (7 stages: active / in_use / returned / retired / disposed + 4-eyes on disposal)
- `audit_program_lifecycle`, `document_section_lifecycle` (policy section sign-off, roles empty — service-only), `transfer_impact_assessment_lifecycle` (`privacy`), `threat_led_penetration_test_lifecycle` (`nis2_dora`), `supplier_questionnaire_lifecycle`, `access_review_campaign_lifecycle`, `management_decision_lifecycle` (top-management decisions: approve/reject `ROLE_TOP_MGMT`; decisions taken elsewhere are written via `ManagementDecisionService::record()`) (as of 2026-11; full list: `config/packages/workflow.yaml` imports + `EntityTypeRegistry`)
- `compliance_mapping_lifecycle` — global catalogue data, deliberately NOT in `EntityTypeRegistry` (no tenant overrides); `ComplianceMappingController` enforces the static YAML roles

`setStatus()` of a lifecycle entity carries `#[OnlyCalledFrom]` (checked by `OnlyCalledFromRule`, one rule for status, fulfilment and tenant-pin writers) — a direct call from anywhere else fails PHPStan.

**Adding a new entity to the lifecycle:**
1. `config/workflows/<entity>.yaml` — workflow definition (copy document.yaml as template); each place is
   `- { name: x, metadata: { tone: <tone of x in StatusVocabulary::STATUS_WORDS> } }`
2. Add to `config/packages/workflow.yaml` imports
3. Add slug to `src/Lifecycle/EntityTypeRegistry.php` MAP constant
4. Refactor existing `setStatus()` call-sites to `LifecycleService::transition()`
5. Add `#[ORM\Version] private int $lockVersion = 0;` to entity + migration (`isTransactional()=false`)
6. Smoke tests in `tests/Lifecycle/`

**Evidence comes from the step (S12).** Who/when of an approval, implementation, verification, closing or report
is written by the transition or action that produces it — `Lifecycle\EventListener\LifecycleEvidenceStamper` for
lifecycle steps, a dedicated action otherwise ("Als gemeldet markieren", "Behandlung freigeben", acceptance request,
Leitungsentscheidung). Forms show such fields `disabled` (or `DerivedField::readOnlyWhen()` once approved);
`tests/Api/ApiEvidenceFieldNamesTest` checks every FormType of the class, exceptions only with a reason.

**Anti-pattern — never do this:**
```php
$entity->setStatus('approved'); // direct setter bypasses audit-log, RBAC, tenant-guard
$em->flush();
```

**Correct pattern:**
```php
$lifecycleService->transition($entity, 'foo_lifecycle', 'approve', $user, 'reason'); // facade
```

**Spec:** `docs/superpowers/specs/2026-05-17-lifecycle-foundation-pilot-design.md`
**ADR:** `docs/decisions/2026-05-17-lifecycle-state-machine.md`
**User-guide:** `docs/user-guide/STATUS_LIFECYCLE.md`

---

## Workflow System (Event-Driven Approvals)

> **Y.4 (2026-06):** YAML is the canonical source of truth for all regulatory
> workflow definitions. `App\Entity\Workflow` and `App\Entity\WorkflowStep` are
> `@deprecated`. The PHPStan rule `tests/PHPStan/Rule/NoNewWorkflowOrWorkflowStepRule.php`
> prevents new instantiations in `src/` outside Repository/Command namespaces.
> ADR: `docs/decisions/2026-05-17-workflow-yaml-unification.md`

**Source of Truth:** `config/workflows/regulatory/*.yaml`

**Overview:**
Event-driven workflow system where workflows automatically progress based on user actions.
Auto-progression is handled by `FieldCompletionAutoTransition` (Doctrine `postUpdate` listener)
— no explicit service calls needed in entity services or controllers.

**Available Regulatory Workflows** (YAML definitions in `config/workflows/regulatory/`):
- **GDPR Data Breach** — `gdpr_data_breach.yaml` — Art. 33/34, 6 steps, 72h SLA
- **Incident Response High/Critical** — `incident_high_severity.yaml` — ISO 27001, 6 steps
- **Incident Response Low/Medium** — `incident_low_severity.yaml` — ISO 27001, 4 steps
- **Risk Treatment** — `risk_treatment.yaml` — ISO 27001 Cl. 6.1.3, 6 steps
- **DPIA** — `dpia.yaml` — GDPR Art. 35/36, 6 steps
- Plus further workflows: DSR, CAPA, Change Request, Management Review, Control Verification, Supplier Assessment, Training Verification, BC Plan Activation, Document Review, Incident Post-Mortem

**Auto-Progression (what really moves, S17):**
- Record-driven: entity lifecycle transitions fire from `config/packages/lifecycle.yaml`
  (`FieldCompletionAutoTransition`, `required_fields` or an AND/OR `conditions` tree) on postUpdate.
- Approval chains (`config/workflows/regulatory/*.yaml`): a person approves each step. Only
  `auto_progress_conditions: {type: time_based, delay: …}` advances on its own (`app:process-timed-workflows`),
  `step_type: notification` steps pass by themselves, `reject_action: loop_back` + `reject_target_step` sends a
  rejection back to an earlier step. Gate 82 rejects every other step key or condition type (27 never-evaluated
  field_completion/auto/risk_appetite conditions were removed in S17).

```yaml
# config/workflows/regulatory/my_workflow.yaml — steps sit at metadata.steps, beside regulatory_metadata
metadata:
    regulatory_metadata:
        title: "My Workflow (Norm X)"   # name of the database row (RegulatoryWorkflowMirror)
        entity_type: DataBreach
    steps:
        - name: "Initial Assessment"
          order: 1
          approver_role: ROLE_DPO
          days_to_complete: 1
```

**One layout, one writer (S17):** `RegulatoryWorkflowLoader::stepsOf()` reads `metadata.steps` (Gate 82 rejects
`regulatory_metadata.steps`, a regulatory YAML without steps, title or entity_type, and unknown roles in steps).
Running approvals read the approver from their `WorkflowStep` row; those rows are written only by
`Workflow\Mirror\RegulatoryWorkflowMirror` (Quick-Fix "Workflow-Definitionen abgleichen", nightly
`app:generate-regulatory-workflows` 04:20, and `WorkflowService::startWorkflow()` when a chain has no row yet).
Durable test: `tests/Workflow/RegulatoryWorkflowRegistryTest`.

**Verification CLI:**
```bash
# Verify all DB workflow rows have YAML equivalents (report-only, safe)
php bin/console app:migrate-legacy-workflows

# Archive obsolete DB rows with no YAML counterpart (opt-in)
php bin/console app:migrate-legacy-workflows --archive
```

**Advanced Features** (✅ Implemented):
- ✅ **AND/OR Logic**: Complex conditions like `(severity >= high AND count > 100) OR required = true`
- ✅ **Time-Based**: Auto-progress after time delay via `app:process-timed-workflows` cron
- ✅ **Entity Coverage**: DataBreach, Incident, Risk, Asset, Control, DPIA, ProcessingActivity
- ✅ **Canonical workflows**: All defined in `config/workflows/regulatory/*.yaml`

**Do NOT:**
- Create `new Workflow()` or `new WorkflowStep()` in `src/` outside Repository/Command (PHPStan blocks this)
- Edit DB `workflow_steps` rows directly (read-only since Y.4)
- Use a role in `approver_role` / transition `roles` that `security.yaml` does not define, or `ROLE_USER` on an
  approval step (every step whose `step_type` is not `notification` is one) — nobody gets it or everybody can approve
  (Gate 82, `check_workflow_roles.py`). An owner is a
  relation on the record, not a role: write `approver_role: owner` (resolved via `Responsibility::ofRecord()`).

**Documentation:**
- `docs/WORKFLOW_AUTO_PROGRESSION.md` - Complete auto-progression guide (updated for Y.4)
- `docs/decisions/2026-05-17-workflow-yaml-unification.md` - ADR with deprecation deadlines
- `config/workflows/regulatory/` - Canonical YAML definitions

## Suggestion Queue (Paket 5)

Anything the tool proposes and a person decides (derivation, inheritance, import match, AI output) is a
`SuggestionKind` (`src/Service/Suggestion/Kind/`, autoconfigured tag) feeding `SuggestionQueue` — no own
"suggest" tables, flashes or listeners that write on their own. `generate()` never writes; `apply()` writes
through the owning service after acceptance and throws `StaleSuggestionException` when the state changed.
Accepting needs the UI right of the same write: `targetAccess()` names the controller action (its `#[IsGranted]`
is read with the record) — decision role or responsibility alone never widens who writes; visibility
(`SuggestionQueue::isVisible()`) keeps drafts about people with ROLE_DPO (S30, `SuggestionKindAccessContractTest`).
Nightly `app:suggestions:generate` (05:30). "Entwurf vorschlagen" on a detail page = the kind implements
`RecordDraftKind` (AI kinds via `AbstractAiKind::isCandidate()`), shown by `draft_kinds(entity)` in
`_fa_entity_links.html.twig` — never an own "draft" button or endpoint. AI goes only through `App\Service\Ai\AiAssistant` (off by
default, redaction, audit without content) — or, from outside, through the person's own assistant over MCP
(`AbstractAiKind::draftFromAssistant()`, same mapping). Guide: `docs/features/SUGGESTION_QUEUE.md`.

## Assistant connection (MCP)

`POST /mcp` (`McpController`, `App\Mcp\McpServer`: stateless Streamable HTTP, JSON-RPC, no SSE) for Claude Desktop/Code:
bearer API token only, opt-in per organisation (`McpSettings`, admin page AI settings), token user's roles and tenant.
API tokens authenticate only in the stateless `api_token` firewall (`App\Security\Token\ApiTokenRequest`) and only on
`/api` + `/mcp` (401 elsewhere, never a session/cookie — `RequestScopedSession`); bearer writes are 405 everywhere but
`/mcp`. `App\Security\UserChecker` on every firewall refuses deactivated users; deactivation revokes their tokens and
ends open sessions (`DeactivatedUserSubscriber`). A new firewall needs `user_checker` (`ApiTokenBoundaryTest`).
Few generic tools (`src/Mcp/Tool/`, tag `app.mcp_tool`) over the existing services: REST resources via
`ApiResourceGateway` (API Platform operations as sub-requests — a new API resource needs no new tool), `my_day`
(ObligationInbox), `compliance_fulfillment` (derivation basis = "why"), KPIs, duty calendar, search, suggestions.
Writing: `save_record` runs a resource's Post / Patch / Put (`standard_put: false`) as sub-request — tenant-owned classes
only, write-group fields only, never `status`/`tenant`/`id`, never Delete; allowed only when `McpWriteAccess` says so
(org switch `McpSettings::isWriteEnabled()`, `ApiToken::canWrite()`, not a read-only reviewer). Anything needing a
decision goes through `propose_draft` (suggestion queue). Personal data reaches the assistant only by
`#[PersonalDataResource]` on the entity (`App\Mcp\PersonalDataPolicy`, one rule for gateway, search and drafts:
`assistant: false` never, `fields` stripped / whole class withheld below ROLE_DPO); a resource that shows contact,
badge or IP fields to every ROLE_USER without the marker fails `ApiFilterExposureContractTest`, which also checks every
REST filter (read-group fields only) and that `?pagination=false` stays off. Every call is audit-logged (`mcp.read`/`mcp.propose`/
`mcp.write`, no contents). Guide: `docs/user-guide/KI_ASSISTENT_MCP.md`.

## Module-Awareness

**Every feature that relates to an optional compliance framework MUST be module-gated.**
Do not add DORA fields to forms without `nis2_dora` gate, do not add GDPR fields without
`privacy` gate, etc.

Full reference: [`docs/MODULE_GATING_GUIDE.md`](docs/MODULE_GATING_GUIDE.md)

**Key artifacts:**
- `config/modules.yaml` — module keys + metadata (required modules: core, authentication, documents, audit_logging, workflows, objectives, notifications)
- `config/active_modules.yaml` — per-tenant activation overrides
- `src/Form/Trait/ModuleAwareFormTrait.php` — FormType helper (`isModuleActive()`)
- `src/Controller/Trait/ModuleGatedControllerTrait.php` — Controller helper (`checkModuleActive()`)
- `is_module_active('key')` — Twig global function

**Quick pattern (FormType):**
```php
use App\Form\Trait\ModuleAwareFormTrait;

class MyType extends AbstractType {
    use ModuleAwareFormTrait;
    public function __construct(
        private readonly ModuleConfigurationService $moduleConfiguration,
    ) {}

    public function buildForm(FormBuilderInterface $builder, array $options): void {
        // Always-visible fields...
        if ($this->isModuleActive('privacy')) {
            $builder->add('gdprField', ...); // GDPR Art. X — add norm ref here
        }
    }
}
```

**Quick pattern (Controller):** — preferred: attribute on class or action,
enforced centrally by `RequiresModuleListener` (HTML → dashboard redirect + flash,
JSON → 403). PHPStan rule `ModuleGateRule` (Gate 11) flags framework routes and form fields without a gate
(`// @no-module-gate-required: <reason>` for the rare exception).
```php
use App\Attribute\RequiresModule;
#[RequiresModule('privacy')]
final class MyGdprController extends AbstractController { /* ... */ }
// legacy, still valid inside an action:
if ($redirect = $this->checkModuleActive('privacy')) return $redirect;
```

**Quick pattern (Twig):**
```twig
{% if is_module_active('nis2_dora') %} ... {% endif %}
```

**One module switch for every path (S35, Gate 106).** The ISO core modules (assets, risks, controls, incidents,
audits, reviews) are `required: true`; `compliance` and all others are optional and gated. A controller that mentions
a record class owned by one optional module (`entities` in `modules.yaml`) is gated by that module — PHPStan rule
`ModuleEntityUseRule` (`#[RequiresModule]`, deciding check, or `// @no-module-gate-required: <reason>`). A lifecycle
type's module lives only in `EntityTypeRegistry` (`moduleOf()`): lifecycle endpoints, `ModuleGateGuard`, running
approvals (`WorkflowService::isInstanceModuleActive()`) and the activity feed read it — never a second table.

User-facing guide: [`docs/user-guide/MODULE_AKTIVIERUNG.md`](docs/user-guide/MODULE_AKTIVIERUNG.md)  
Compliance audit trail: [`docs/archive/FORM_AUDIT_2026-05.md`](docs/archive/FORM_AUDIT_2026-05.md)

---

## Coding Standards

- PSR-12, Symfony conventions — CI runs `vendor/bin/php-cs-fixer fix --dry-run --config=.php-cs-fixer.dist.php` on
  src/ + tests/; no baseline (all of src/ + tests/ is PSR-12 since F1), fix a file with `php-cs-fixer fix <file>`
- 4-space indent, max 120 char lines
- Type hints and return types required
- Commit format: `feat(scope): message` / `fix(scope): message`
- JSON/AJAX callers always get JSON, also for an uncaught `\Error`: `EventSubscriber\JsonErrorSubscriber` answers
  Accept/XHR/JSON-body requests and actions declared `: JsonResponse` (no Gate 64 any more); an action that wants its own
  error envelope still catches `\Throwable`.
- Doctrine ORM sort directions are `\SortDirection::Ascending` / `\SortDirection::Descending`, never `'ASC'`/`'DESC'`
  strings — `orderBy()`, `addOrderBy()` and `#[ORM\OrderBy]` (doctrine/orm 3.7 deprecation, Gate 81).
- No `method_exists()` on a typed entity: call the getter. Always-false calls silently disabled features
  (Gate 83, `check_entity_method_exists.py`; it also rejects such entries in `phpstan-baseline.neon`).
- The security gates 11 (module), 65 (CSRF), 72 (tenant rows), 91 (MFA), 92 (Markup, PHP part) and 93 (SSO, code
  part) are PHPStan AST rules in `tests/PHPStan/Rule/Gate/` (T3, 2026-11): they read resolved names, not text, so a
  comment, alias or line break neither satisfies nor hides them. Exceptions live in `phpstan-gates-baseline.neon`
  (`reportUnmatched`, so a fixed one must be removed) or as a marker comment with a reason. Each rule has a fixture
  whose `// expect:` lines are its mutation table. Tests that read `security.yaml` use
  `tests/Support/ResolvedSecurityConfig` (every env incl. `when@*`, as Symfony resolves it).
- Load (S31, Gate 101 `check_unbounded_loads.py`, ratchet like Gate 25): no `findAll()` / tenant `findBy()` without
  limit / `ListPage::fromRequest()` added on the request path (controllers, deadline sources, exports, report
  services, Twig, MCP); a small global catalogue carries `// @bounded-load: <reason>`. Numbers from the request that
  size work go through `App\Util\BoundedQuery` (`int()` → 400 outside the range, `clamped()`); bulk `ids` are capped
  at 500 (`BulkIdsLimitSubscriber`), export/PDF/preview/analytics routes count per person (`HeavyRequestRateLimitSubscriber`,
  by route name). A deadline source with a date column implements `HorizonFilteredSource` (filter in SQL);
  `ObligationInbox` builds once per request (`ResetInterface`). `tests/Performance/ObligationInboxQueryBudgetTest`.
- File size is ratcheted (Gate 25, `check_god_class_size.py`): every file in `src/` has a per-kind
  LOC limit (controller 600, service 1500 / 15 ctor deps, entity 1000, repository 600, command 800,
  rest 800). Files already over it are listed in `scripts/quality/baselines/god_class_size.txt` and
  may only shrink — CI rejects a raised or added baseline entry and a stale one. When a change would
  grow such a file, extract a cohesive service/trait instead; after shrinking one, run
  `python3 scripts/quality/check_god_class_size.py --write-baseline scripts/quality/baselines/god_class_size.txt`.
  Details: `scripts/README.md` (Gate 25), ADR-0012.

## Release-Workflow (since 2026-04-30)

**NIE direkt `git tag vX.Y.Z` + `git push`.** Releases laufen ausschliesslich
ueber drei definierte Kanaele — wenn der User "Release machen" / "publish" /
"taggen" sagt OHNE Form, IMMER zurueckfragen welche der drei Optionen:

| Form | Trigger | Docker-Tags | composer.json bumped? |
|---|---|---|---|
| **Stable** | release-please-PR wird **Mo 09:00 UTC automatisch gemerged** (`release-please-auto-merge.yml`, startet CI per workflow_dispatch auf dem Release-Branch und merged nur bei grünem Lauf) — Skip via Label `release-blocked`/`do-not-merge`, Force via workflow_dispatch | `:vX.Y.Z`, `:X.Y`, `:latest` | ja, automatisch via release-please |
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

## Symfony 7.4 Best Practices (Audit Apr 2026)

**Routing:** ALL routes via `#[Route]` attributes — no YAML route definitions.
**Security:** Use `#[IsGranted('ROLE_X')]` attribute, not `denyAccessUnlessGranted()`.
**CSRF:** Use `#[IsCsrfTokenValid('token_id')]` attribute (Symfony 7.1+) where possible.
**Controllers:** Constructor injection with `private readonly`. All extend `AbstractController`.
**Entities:** PHP 8 attributes (`#[ORM\Entity]`), no annotations. Typed properties. `Collection<int, T>` generics.
**Repositories:** `ServiceEntityRepository` pattern. Autowired.
**Forms:** Single-action with `handleRequest()`. Translation domain via FormType.
**Testing:** PHPUnit 13. Use `#[Test]` attribute. `WebTestCase` for HTTP, `KernelTestCase` for services.
**Templates:** FairyAurora v4 macros (`_fa_page_header`, `_fa_empty_state`, `_fa_alert`). `_breadcrumb.html.twig` for navigation. Every `|trans` call names its domain explicitly (`|trans({}, 'risk')`) — enforced by Gate 44; a file-level `trans_default_domain` is optional and never a substitute (it does not reach into `{% embed %}`, see pitfall 10b).
**Translations:** one domain per feature area, DE + EN. Check `debug:translation --only-missing` before commit. No YAML duplicate keys (Gate 63).
**PHP 8.5:** `readonly` properties, `match` expressions, `enum` types where appropriate.

## Security Checklist

- [ ] Entity has `tenant_id` for tenant isolation, and every new record gets
      `setTenant()` — the TenantFilter hides tenant-less rows from their own
      organisation. Rows meant for all organisations need
      `SharedTenantRowsInterface` plus a voter that keeps them read-only for
      tenant admins (Gate 72, PHPStan rule `TenantlessRowRule`; at run time
      `EventListener\TenantlessInsertGuard` fails the flush in tests and logs elsewhere when a
      request of an organisation saves a tenant-owned row without tenant — factories and `clone` included).
- [ ] CSRF token validated for every state-changing action (forms and
      fetch()/JSON endpoints): `#[IsCsrfTokenValid('id')]`, for fetch() with
      `tokenKey: 'X-CSRF-Token', tokenSource: IsCsrfTokenValid::SOURCE_HEADER`
      and the token rendered into a `data-*-csrf-token-value` attribute.
      List-view bulk actions use the shared `bulk_action` token
      (`BulkActionTrait::isBulkCsrfTokenValid()`); bulk deletes go through
      `BulkActionTrait::handleBulkDelete()` + `BulkDeleteService` (CSRF, tenant,
      voter, one `logBulk()` batch). Gate 65
      (PHPStan rule `CsrfStateChangingActionRule`) fails on unprotected
      POST/PUT/PATCH/DELETE actions and on GET actions that flush (`// @get-write-ok: <reason>`); genuinely non-state-changing ones carry
      `// @csrf-exempt: <reason>`. Per-entity ids need an Expression —
      `new Expression('"x_delete_" ~ args["entity"].getId()')`; a literal
      `'x_delete_{id}'` is never interpolated and always fails (Gate 65 flags
      it as `gate65.literalId`). A failed attribute check answers 403
      (`ReauthEntryPoint`), not a redirect to /login.
- [ ] User choice fields use `OwnerUserType` (users of the record's
      organisation; never `EntityType` + `User::class`), and owner/assignee
      User/Person FKs carry `#[SameTenantOwner]` — the TenantFilter skips `User`.
- [ ] Input validated by form constraints (`#[Assert\…]` / FormType); no `|raw` on user
      content — Twig auto-escaping is the XSS defence, Doctrine parameter binding the SQL one.
      Outbound URLs a user can set carry `#[NoInternalIp]` (SSRF) and are fetched only through
      `App\Http\UserUrlHttpClient` (no private addresses after DNS, no redirects; `->guzzle()` for OAuth
      libraries) — `OutboundUserUrlClientTest` rejects any other raw HTTP client in `src/`.
- [ ] Links that leave the session (mail, supplier questionnaire, Trust Center, QR labels) come from
      `App\Http\PublicUrlGenerator` (DEFAULT_URI, never the Host header; `SYMFONY_TRUSTED_HOSTS` rejects others) —
      `PublicLinksFromDefaultUriTest` finds every absolute URL in `src/`. Logout sends `Clear-Site-Data`; `public/sw.js`
      caches only fixed build files, never pages/`.json`/API (`tests/js/service_worker.test.js`). Webhooks only signed.
      Every export/download action carries `#[IsGranted]` (`ExportRoutesGatedTest`).
- [ ] A file path stored on a record (logo, avatar, audit-freeze PDF, document) is data: turn it into a file only
      via `App\Service\Upload\StoredFilePath` (public uploads, fixed folders) or `ProtectedUploads` (evidence) —
      never `$dir . '/' . $entity->getXPath()`. A new path column goes into `StoredFilePath::FIELDS` (restore checks
      it) or `NOT_FILE_PATHS` (Gate 94, `tests/Security/StoredFilePathContractTest`).
- [ ] A record that is evidence as a whole (decision, snapshot, acknowledgement, approval run, log) carries
      `#[EvidenceRecord]`; a field a step stamps carries `#[ApiReadOnlyEvidence]`. An organisation restore then
      neither takes nor clears them, the lifecycle status keeps its live value too (`Restore\RestoreEvidencePolicy`,
      S26 — `tests/Security/RestoreEvidenceContractTest` finds evidence-named fields/classes without one).
- [ ] Uploaded workbooks are opened only via `App\Service\Import\SafeSpreadsheetReader` (fixed reader type, zip
      limits, read filter) — never `IOFactory::createReaderForFile()`/`load()` (`SpreadsheetUploadReaderTest`).
- [ ] File uploads checked via `FileUploadSecurityService`; evidence files (documents, versions, training
      materials) stored and read only via `App\Service\Upload\ProtectedUploads` (`var/uploads`, never `public/`),
      served by a voter-checked download action (`EvidenceOutsideWebRootTest`). Setup wizard after completion and
      instance-wide catalogue deletes: `ROLE_SUPER_ADMIN` only (`SetupAccessChecker::ACCESS`, `ADMIN_GLOBAL_OP`).
- [ ] Record text is never output as HTML (Gate 92: `check_raw_output.py` for Twig, PHPStan rule `MarkupOutputRule` for PHP): components escape their text slots;
      pass HTML only as Markup — a `{% set x %}…{% endset %}` capture, macro output, or a reviewed translation
      `'key'|trans|fa_html` (trans parameters `|e`). JSON into pages/scripts via `|fa_json`, never
      `json_encode|raw`. Any other `|raw` needs a reason in `scripts/quality/baselines/raw_output_allowlist.txt`;
      `new Markup()` in PHP needs `// @markup-safe: <reason>`. Word documents only from
      `Export\DocxDocumentFactory::create()` (output escaping on). JS builds HTML with `escapeHtml()`/`safeUrl()`
      from `assets/js/fa-escape.js`, never innerHTML with server text.
- [ ] Spreadsheet/CSV cells with record text go through `CsvSanitizer::sanitize()`
      (formula injection); flash messages are plain text, escaped where rendered.
      Flashes render once, in `base.html.twig`, through `|fa_flash`: a bare key
      (`addFlash('success', 'tenant.flash.created')`) is translated from the domain
      named by its first segment, then `messages`, then any domain — the key must
      exist in DE + EN. Pages do not render `app.flashes` again (base consumed them).
- [ ] A route reachable without login (access_control `PUBLIC_ACCESS` or no rule, no role in `#[IsGranted]`) is
      listed with its guard in `tests/Security/PublicRoutesInventoryTest` and throttled per IP
      (`PublicPathRateLimitSubscriber::PATTERNS`, or its own throttle); a `PUBLIC_ACCESS` rule must match a real
      route (SecurityController routes carry the locale prefix). PDFs only via `App\Service\Pdf\PdfRenderer`
      (no remote, no PHP/JS, chroot `public/`; `DompdfOptionsContractTest`). Logo/avatar uploads use
      `FileUploadSecurityService::validateImage()` (S25).
- [ ] Dates from request input go through `App\Util\InputDate::parse()` / `::ymd()`
      (`new DateTime($userInput)` throws → 500 on `?date_from=x`).
- [ ] `ROLE_AUDITOR` / `ROLE_GROUP_CISO` / `ROLE_KONZERN_AUDITOR` are read-only — a
      state-changing action needs at least `ROLE_MANAGER`. `ReadOnlyRoleSubscriber` enforces it
      centrally (writes and create/edit/clone forms → 403 for reviewer roles without MANAGER);
      an action built for reviewers names the reviewer role in its `#[IsGranted]`, or its route
      prefix goes on the subscriber's allow list (audit work, comments, profile, decisions, exports).
- [ ] The second factor lives only in `App\Security\Mfa\MfaSessionState` (one state per login, bound to the
      person's id; `MfaLoginListener` starts it on every login of the web firewall, the enforcer fails closed).
      A method that puts a token into the token storage (or `_security_<firewall>` into the session) by hand calls
      `MfaSessionState::begin()` in the same method; only the `main` firewall logs people in; remember-me
      cookies come only after the code (Gate 91, PHPStan rule `MfaLoginStateRule` + `tests/Security/Mfa/MfaLoginPathsTest` — a new authenticator
      needs its MFA decision there).
- [ ] SSO claims are checked only by `App\Service\Sso\SsoClaimPolicy` (OIDC issuer/`exp`/audience/`nonce`,
      UserInfo never changes `sub`, Azure `tid` from `AZURE_TENANT_ID`/`AZURE_ALLOWED_TENANT_IDS`, link by e-mail only
      verified and opt-in); SAML responses only via `SamlMessageGuard` (own request id, assertion once), SAML URLs from
      `DEFAULT_URI`. A new SSO authenticator needs its entry in `tests/Security/Sso/SsoClaimContractTest` and in `SsoClaimPolicyRule::CLAIM_CHECKS` (Gate 93,
      PHPStan; finds every authenticator class by type).
- [ ] Rate limits key on the user (or token) where one exists, not on the client IP;
      login brute force is the firewall's `login_throttling`, not a controller limiter.
- [ ] A record about a person as a whole (`#[PersonalDataResource]` without field list: DSR, breach) is read only by
      managers (DPO inherits) and the responsible: show carries `#[IsGranted(PersonalDataRecordVoter::VIEW, subject: 'x')]`,
      lists/dashboard/search filter via `Security\PersonalDataVisibility::readable()` (Gate 104, PHPStan `PersonalDataReadRule`); approval chains
      via `WorkflowInstanceVoter::VIEW`. Quick-Fix writes (migrations, reconcile, repairs) only for the super admin or the
      installer token (`QuickFixGuard::mayRunPrivileged()`, S33).
- [ ] Privacy exports (VVT, DSFA, breach, DSR, consent) carry
      `#[IsGranted(new Expression(PrivacyExportAccess::RULE))]`; evidence fields (`#[ApiReadOnlyEvidence]`) are kept on
      import updates (`EvidenceFieldFilter::forUpdate()`).
- [ ] Deletion (S29, Gate 100): a record in an end state (`end_state: true` on the place in
      `config/workflows/<entity>.yaml`) is archived, never deleted; a record evidence points at (owning to-one of an
      evidence class) is refused with a reason. `Lifecycle\DeletionPolicy::refusal()` is the one rule — UI, bulk, REST,
      MCP and data repair ask it, `EventListener\DeletionGuard` enforces it on flush for every logged-in request.
      Evidence children use RESTRICT, never CASCADE / `orphanRemoval`. A person is erased only via
      `User\UserErasure` (anonymised, evidence keeps its author; only `PERSONAL_SETTINGS` cascade). Retention never
      goes below `RetentionEnforcementService::MIN_RETENTION_DAYS`. Duplicates are reported, never merged. Comments
      are deleted only by an admin with a reason (`Comment\CommentDeletion`). `tests/Lifecycle/EndStateDeletionContractTest`,
      `tests/Service/User/UserErasureTest`.
- [ ] Sensitive data excluded from audit logs
- [ ] Non-UI paths (REST, MCP, restore, exports, jobs) are covered by contract tests that discover every
      resource/tool themselves (`tests/Contract/`, list in `docs/security/NON_UI_CONTRACTS.md`); a route that reads
      a job id carries `#[IsGranted(AsyncJobVoter::ACCESS, subject: 'id')]` (Gate 90).
- [ ] Bulk operations use `AuditLogger::logBulk()` (1 batch-entry +
      N per-entity-entries, returns UUIDv4 batch_id) — never bypass
      Doctrine lifecycle via raw `executeStatement()` without explicit
      audit-call. Required by ISO 27001 Clause 7.5.3.

## Common Pitfalls

1. **EntityManager closes after constraint violation** - Wrap in try-catch and check `$em->isOpen()`
1b. **No `flush()` in postPersist/postUpdate listeners** - it re-enters the running commit. Queue derived rows
    with `App\Doctrine\PostFlushWriter::persist()`; they are written in postFlush.
2. **Unique constraint conflicts** - Check both by ID and unique fields before insert
3. **Foreign key order** - Restore/delete entities in dependency order
4. **Bootstrap not loaded** - Check `window.bootstrap` before using modals
5. **Turbo cache issues** - Clear cache or disable for problematic pages
6. **Migrations: avoid `PREPARE/EXECUTE`-pattern** — dynamic SQL like
   `SET @sql := IF(...) ; PREPARE stmt FROM @sql ; EXECUTE stmt ; DEALLOCATE`
   for "idempotent" ALTER/CREATE silently fails in Doctrine Migrations: the
   migration is recorded as `executed` but the actual DDL never runs. Symptoms:
   `Column not found` errors, missing tables. The Phase-8 migrations that once
   used it have been rewritten; none remain, and Gate 33
   (`check_no_prepare_execute_migrations.py`) blocks new ones.
   - **New migrations**: use plain `ALTER TABLE` / `CREATE TABLE IF NOT EXISTS`
     statements directly. Do NOT wrap in PREPARE/EXECUTE.
   - **DDL migrations need `isTransactional()=false`**: MySQL `ALTER TABLE` /
     `CREATE TABLE` commit implicitly, which invalidates Doctrine's per-migration
     SAVEPOINT — running >1 DDL migration in a single `migrate` call fails with
     `SAVEPOINT DOCTRINE_X does not exist` (or `There is no active transaction`
     when MANY ALTERs in ONE migration each implicitly commit). Override:
     ```php
     public function isTransactional(): bool { return false; }
     ```
     Required for every migration that contains ALTER TABLE or CREATE TABLE.
     Data-only migrations (INSERT/UPDATE) can keep the default (true).
     **`doctrine:migrations:diff` does NOT add this override automatically** —
     after every diff-generated migration, manually inject the method before
     committing. Otherwise the next migration run on a non-trivial DB fails.
   - **Data steps run against real rows**: never compare a numeric/date column with `''`
     (strict mode turns the cast warning 1292 into an error once a row matches — #1171), and keep a
     migration that mixes DDL and data re-runnable (`$schema->getTable()->hasColumn()` guards), since a
     non-transactional migration that fails halfway leaves its DDL behind. CI job "Upgrade migrations with
     data" migrates the last stable release, fills every table (`scripts/deployment/seed_every_table.php`)
     and then migrates to HEAD; `check_migrated_columns.php` then fails on any mapped column
     the migrations left out. Name tables as in the database, and never skip an unknown table silently.
   - **Recovery**: run `php bin/console app:schema:reconcile --dry-run` then
     `php bin/console app:schema:reconcile` to bring schema in sync with
     entity metadata. Non-destructive for additive changes.
7. **Bootstrap vs Aurora class precedence** — Bootstrap selectors with higher
   specificity (`.card > .card-footer` = 0,2,0) beat our Aurora `.card-footer`
   (0,1,0). Aurora component CSS must use `.card > .card-{header,footer}`
   patterns to match Bootstrap's specificity. Token-level overrides
   (`--bs-card-*`) are preferred where Bootstrap uses them internally.
8. **Bootstrap utility classes need `--bs-*-rgb` companions** — Bootstrap 5.3
   utilities like `.bg-body-secondary` render as `rgba(var(--bs-secondary-bg-rgb),
   var(--bs-bg-opacity))`. Without the `-rgb` twin of a mapped token, Bootstrap
   falls back to hardcoded defaults and ignores Aurora mapping entirely. All
   color/bg tokens need both `--bs-X` and `--bs-X-rgb` in light AND dark forks.
9. *(number reserved — see item 10 below)*
10. **Twig macro-import in `{% embed %}` needs local re-import** — Twig
    `{% embed %}` creates a new template scope. File-scope or parent-block
    imports are NOT visible inside the embed-block. Symptom:
    `Variable "_fa_X" does not exist`. **Static check:**
    `python3 scripts/quality/check_twig_macro_scope.py` (CI-gated since
    v3.5) detects file-scope-import + embed-block-use mismatches. Fix:
    add `{% import '_components/_fa_X.html.twig' as _fa_X %}` as first
    line inside the embed-block (or nested-embed-block). Regular
    `{% block %}` under `{% extends %}` inherits file-scope imports — only
    `{% embed %}` is the trap.
10b. **`trans_default_domain` has the same scope-isolation in `{% embed %}`** —
    A file-level `{% trans_default_domain 'X' %}` directive is NOT inherited
    inside `{% embed %}` blocks. Symptom: translation keys resolve against the
    `messages` fallback domain instead of the intended domain, causing silent
    wrong-language or missing-key lookups (hit in `_operational_baselines.html.twig`
    crypto_col keys). Fix: either repeat `{% trans_default_domain 'X' %}` as the
    first line inside every embed-block, or use the explicit domain parameter on
    every `|trans` call inside the embed (e.g. `|trans({}, 'crypto')`). Regular
    `{% block %}` under `{% extends %}` inherits the file-scope default domain —
    only `{% embed %}` is the trap.
11. **Do NOT use Bootstrap `bg-*` / `text-white` on `.card` or `.card-header`** —
   Aurora's `.card { background: var(--surface) }` and
   `.card > .card-header { background: var(--surface-2) }` (in
   `fairy-aurora-components.css`) win by load-order + equal specificity. The
   utility class is silently ignored — dev intends a blue hero tile, users see a
   neutral gray card. For KPI/hero tiles use `variant: 'kpi', borderColor:
   '<primary|success|warning|danger|info>'` + `.kpi-card-value` /
   `.kpi-card-label` inside + `text-<color>` on the icon. Utilities on smaller
   elements (`.badge bg-*`, `.progress-bar bg-*`, `.btn btn-*`, `.alert
   alert-*`, spacing/flex) still work. Full anti-pattern list in
   `templates/_components/_CARD_GUIDE.md` §"Anti-Patterns".

## Design System Source (claude.ai artifact)

The design system (FairyAurora v4) is maintained as a claude.ai Design System
artifact: https://claude.ai/artifact/D2J6dQUWYUBjq3q7MMeA3D (private; read it
with the Artifact tool, not WebFetch). It is the reference for **design**
decisions (palette, type, glow/shadow rules, component look). The repo stays
the reference for **technical** tokens (z-index stack, Bootstrap bridge
`--bs-*`, print, touch targets).

- Token snapshot: `docs/design_system/artifact/` (tokens.css +
  fairy-aurora.css) — a copy, never hand-edit. `SOURCE.md` there documents
  the sync in both directions.
- CI-Gate 61 `scripts/quality/check_design_tokens_sync.py` fails when a token in
  `assets/styles/` differs from the snapshot and is not in
  `scripts/quality/baselines/design_tokens_sync.txt`.
- Changing a token: change it in the artifact and in `assets/styles/` together,
  refresh the snapshot, and drop the baseline line if one existed.
- "Design System ins Repo synchronisieren" = read the two files from the
  artifact, replace the snapshot, run the gate, align or baseline each new
  deviation, open a PR.

## Aurora v4 Components (prefer these for new UI)

Macro library under `templates/_components/_fa_*.html.twig`. Live preview +
copyable snippets at `/dev/design-system` (dev env only).

| Component | Use for | Macro file |
|---|---|---|
| `fa-page-header` | Module landing-page header (badge + title + subtitle + actions) | `_fa_page_header.html.twig` |
| `fa-section` | Section wrapper with title + tools + footer | `_fa_section.html.twig` |
| `fa-feature-card` | KPI tile (replaces legacy `.kpi-card` / `variant:'kpi'`) | `_fa_feature_card.html.twig` |
| `fa-empty-state` | Empty state with Alva mood + CTA | `_fa_empty_state.html.twig` |
| `fa-hero` | Welcome-banner + module intro | `_fa_hero.html.twig` |
| `fa-filter-chip` | Filter chip + chip-group | `_fa_filter_chip.html.twig` |
| `fa-entity-card` | Listen-Item-Card with entity-icon, title, meta, status — for Findings/Risks/Incidents/Audits/NCs | `_fa_entity_card.html.twig` |
| `fa-entity-badge` | ISMS-entity marker (10 types: finding/nonconformity/risk/control/evidence/policy/asset/incident/audit/training) | `_fa_entity_badge.html.twig` |
| `fa-stepper` | Multi-step wizard chrome (Preset → Discovery → Test for SSO; Upload → Map → Preview → Commit for Bulk-Import) | `_fa_stepper.html.twig` |
| `fa-diff-row` | Old → New value diff visualization for Bulk-Import Delta-Mode + OSCAL-Conflict-Cards | `_fa_diff_row.html.twig` |
| `fa-condition-builder` | Visual rule-builder (WHEN / AND / OR chip rows) for Notification-Rules — replaces raw JSON editing. Form-bound: `render(form.conditionRows, { logic: form.conditionLogic, suggestions: [...] })` renders a CollectionType of `ConditionRowType` (`field`/`op`/`value`, the evaluator format) with the real widgets; Stimulus `condition-builder` clones the prototype | `_fa_condition_builder.html.twig` |
| `fa-table` | Aurora-styled data table (replaces raw `<table class="table">`) — widely adopted | `_fa_table.html.twig` |
| `fa-matrix-table` | Multi-axis grid for risk-heatmaps (`mode: 'severity'`, default — ISO-27005 score-based) and compliance-heatmaps (`mode: 'rag'`, framework × cluster). Supports `caption`, `colspan` via grid template, `<th scope="col"/"row">` semantics, optional severity/RAG legend, optional per-cell `href` links, per-cell `severity` override. | `_fa_matrix_table.html.twig` |
| `fa-settings-table` | Tabular form-grid for `/admin/settings/*` (label / control / status three-col layout). 8 row-kinds: `text/email/number/select/chips/toggle/textarea/widget`. `widget` passes through pre-rendered HTML (e.g. `form_widget()` output) so Symfony FormType controls keep CSRF/validation. Optional `headers: [{label, ...}]` switches to multi-column data-table mode with per-row `trailing` cell — used by Bulk-Import column-mapping wizard. | `_fa_settings_table.html.twig` |
| `fa-list-page` | The one list skeleton: filter bar (search `q` + collapsible filters, GET) → summary chips → table card → pager → empty state. Controller passes `page:` from `App\Util\ListQuery` (filters, summary-chip counts and paging in SQL: `ListQuery::of($qb)->tenants(ListQuery::viewTenants(...))->equals(...)->search($request, [...])->page($request)`) — `ListPage::fromRequest($items, …)` pages in PHP and is only for small sets (Gate 101 counts it). Blocks `list_filters`, `list_summary`, `list_table` (embed — re-import macros inside). No KPI tiles in lists. All list pages are migrated; Gate 73 (`check_list_skeleton.py`) fails on any new `index.html.twig` off the skeleton — pages that are not lists (hubs, dashboards, wizards, settings) go into `scripts/quality/baselines/list_skeleton_not_lists.txt` with a reason. Running approvals in rows: `{% set workflowStates = workflow_states(page) %}` before the loop (one query per page), `_fa_workflow_pill.render(workflowStates[x.id] ?? {})` in the title cell | `_fa_list_page.html.twig` (+ `_fa_pager.html.twig`) |
| `fa-status-band` / `fa-anchor-bar` / `fa-entity-links` / history | The one detail skeleton (UI wave E): status band (status chip + lifecycle dropdown, owner, next due, running approval via `workflow_state(entity)`) → sticky anchor bar → links block (evidence chain from `App\Service\Detail\EntityLinks` via `entity_links(entity)`, empty groups stay visible, "derive" buttons) → domain sections → `_fa_show_history` (pass `entity: x` and it reads the audit log via `show_history(entity)`; records outside the chain get their chain groups from `EntityLinks::relatedOutsideChain()`) → comments. Gate 75 (`check_show_skeleton.py`) keeps every `show.html.twig` on it | `_fa_status_band.html.twig`, `_fa_anchor_bar.html.twig` (macros), `_fa_entity_links.html.twig`, `_fa_show_history.html.twig` (includes) |
| `fa-progress` | Aurora progress-bar (replaces hand-rolled `.progress > .progress-bar`). `segments: [{value, tone, label, text}]` for stacked bars, `barAttrs`/`attrs` for JS-driven bars (Stimulus targets), height via `class: 'progress-h-N'` | `_fa_progress.html.twig` |
| `fa-action-bar` | Page-level action bar (sticky bottom, top of detail-views). Per-action props: `disabled` (renders `<span>` with `aria-disabled="true"` since `<a>` ignores native `disabled`), `attrs: {key: value}` (data-* / Stimulus wiring), `tag: 'a'\|'button'`. Top-level `controller` + `wrapperAttrs` wire Stimulus on the outer container. | `_fa_action_bar.html.twig` |
| `fa-bulk-bar` (BEM, canonical) | Canonical Aurora v4 floating bulk-action bar. Use `{% include '_components/_bulk_action_bar.html.twig' with { actions: ['export', 'delete', 'tag', 'assign', 'review', 'approve', 'status_change'], variant: 'neutral' } %}` (`review` = "Review bestätigen", ROLE_MANAGER, `POST {endpoint}/bulk-review` — only risk/soa/document/supplier; rules in `Service\Review\PeriodicReviewService`). Props: `actions` array + `variant: 'neutral'\|'brand'` (default `'neutral'`). Use `variant: 'brand'` for hero lists only (risk/document policy workflow). `approve` → quick-approve `.fa-bulk-btn--success` button; `status_change` → dropdown (draft→in_review→approved→published→archived). BEM CSS: `.fa-bulk-bar`, `.fa-bulk-bar--brand`, `.fa-bulk-bar__count`, `.fa-bulk-bar__count-num`, `.fa-bulk-bar__count-label`, `.fa-bulk-bar__divider`, `.fa-bulk-bar__actions`, `.fa-bulk-bar__close`, `.fa-bulk-btn`, `.fa-bulk-btn--success`, `.fa-bulk-btn--danger`, `.fa-bulk-btn.is-loading`. Old `.bulk-action-bar*` class set is a deprecated CSS shim. | `_components/_bulk_action_bar.html.twig` (include, not macro) |
| `fa-toast` | Aurora toast/flash-message stack (replaces Bootstrap toast-container) — wired in `base.html.twig`. Success/info flashes become toasts; warning/danger flashes and flashes with links stay inline in `#flash-messages` | `_fa_toast.html.twig` |
| `fa-audit-row` | ISMS-Audit-Trail row pattern (compact + full views) | `_fa_audit_row.html.twig` |
| `fa-form-layout` | Large-form pattern with outline-rail + section-cards + progress-bar (replaces flat _auto_form for 15+ field FormTypes) | `_fa_form_layout.html.twig` |
| `fa-tabs` | Tab-group for settings-style forms with 3-6 equal groups (TenantType, UserType, Branding-Config). NOT for regulatory forms (use fa-form-layout) or linear flows (use fa-modal--wizard) | `_fa_tabs.html.twig` |
| `fa-modal` (confirm + settings + wizard) | Canonical unified modal library. 3 modes: `confirm` (destructive/approval, 4 tones), `settings` (preferences/toggles), `wizard` (multi-step). Stimulus shell controller `fa-modal` + dispatcher `fa-modal-dispatcher`. Sub-controllers `fa-confirm` (type-to-confirm + cooldown) compose alongside via `data-controller="fa-modal fa-confirm"`. Open from JS via `document.dispatchEvent(new CustomEvent('fa-modal:request-open', { detail: { id: 'modal-id' } }))` — drop-in replacement for `new bootstrap.Modal()`. **Sweep status:** all modals are migrated except these intentional out-of-spec exceptions: `_command_palette.html.twig` (⌘P power-user pattern), `_gdpr_breach_wizard_modal.html.twig` (uses `fa-prefs-modal` shell — kept for layout-stability, harmonization deferred). | `_fa_modal.html.twig` |
| `fa-modal--wizard` | High-stakes linear flow modal with step-pips + validation gates (Tenant-Setup, GDPR-Breach-Initial, Compliance-Wizard) — accessible via `_fa_modal.wizard()` delegate or direct `_fa_modal_wizard.render()` | `_fa_modal_wizard.html.twig` |
| `fa-json-builder` | Structured editor for JSON entity columns (list / map / object of typed fields). Use via `JsonBuilderType` (`shape`, `fields`, `hidden_keys`) — never a raw JSON textarea; `JsonShape` re-validates server-side, Gate 34 enforces. Read-only counterpart `_fa_json_view.html.twig` | `_fa_json_builder.html.twig` |
| `fa-cyber-field` | Hand-rolled Aurora-Frame inputs (text/textarea/select) | `_fa_cyber_field.html.twig` |
| `fa-drawer` | Slide-in side-sheet (right default, `--left`, `--sm`, `--lg`). Use `.fa-drawer-backdrop` + `.is-open`. CSS only — no macro yet. | CSS: `fairy-aurora-components.css` |
| `fa-menu` | Dropdown / overflow-action menu (`fa-menu-anchor` + `.fa-menu.is-open`). Supports groups, icons, shortcuts, danger items, dividers. CSS only. | CSS: `fairy-aurora-components.css` |
| `fa-pager` | Aurora pagination pill shell with glow + gradient active page. `fa-pager-bar` wraps pager + info + per-page select. CSS only. | CSS: `fairy-aurora-components.css` |
| `fa-kbd` / `fa-cheatsheet` | Keyboard key `<kbd class="fa-kbd">` + shortcut cheatsheet overlay content. CSS only. | CSS: `fairy-aurora-components.css` |
| `isms-comment-thread` | Comment-thread for Show-Pages (entities whitelisted by CommentController) | `_isms_comment_thread.html.twig` |
| `isms-approval-stages` | Multi-stage approval visualization (workflow instances) | `_isms_approval_stages.html.twig` |
| `.fa-aurora-surface` | Opt-in page-level Aurora atmosphere (CSS utility, not macro) | — |
| `fa-quick-action-button` | Pill-style quick-action button for mega-menu Schnellaktionen grid; gates on `module` + `persona` | `_fa_quick_action_button.html.twig` |
| `fa-onboarding-banner` | New-tenant welcome banner (Alva mood + title + body + CTA row + dismiss form). Requires `app_preferences_dismiss` route. | `_fa_onboarding_banner.html.twig` |
| `fa-glossary-tooltip` | Acronym tooltip with inline or async-loaded definition (`/api/glossary/{acronym}`). Stimulus: `glossary-tooltip`. | `_fa_glossary_tooltip.html.twig` |
| `fa-density-toggle` | Compact/Standard/Expert UI-density radio fieldset. Stimulus: `density-toggle`. Persists via `POST /preferences/density`. | `_fa_density_toggle.html.twig` |
| `fa-persona-cockpit-card` | Persona dashboard entry-card (`--{persona}` BEM modifier, `--persona-color` CSS var, KPI slots). | `_fa_persona_cockpit_card.html.twig` |
| `fa-coverage-matrix` | Framework × control-domain heat-grid table (`__cell--heat-{0-4}`, trend arrows). | `_fa_coverage_matrix.html.twig` |

**Stylesheets** (`assets/styles/`): `fairy-aurora.css` = tokens (light + dark), `fairy-aurora-components.css` =
all Aurora components (new UI goes here), `app.css` = app layer (layout, nav, legacy components, dark-mode residue;
merged from five sheets in 2026-11, do not add components), plus area sheets (admin-panel, policy-doc, report-doc,
location-map, …). Every sheet is listed in `templates/_aurora_styles.html.twig` AND `assets/styles.css` in the same
order — `tests/js/styles/stylesheet_wiring.test.js` fails otherwise. `no_duplicate_css_rules.test.js` rejects a property
declared twice for the same selector in `app.css` / `fairy-aurora-components.css`. Bootstrap utilities carry
`!important`; redefining `.mt-2`, `.d-flex`, … without it is dead code.

Import pattern for macros: `{% import '_components/_fa_feature_card.html.twig' as _fa_feature_card %}`.
Gate 62 (`check_aurora_legacy_markup.py`) blocks Bootstrap markup that has an Aurora replacement (`btn btn-*`, `badge bg-*`, `alert alert-*`, `.progress-bar`, Bootstrap modals); its baseline is empty, PDF templates are exempt. Pill tones are primary/success/warning/danger/neutral/accent only (no `--info`, no `--secondary`). Mapping: `docs/design_system/AURORA_v4_FULL_MIGRATION_PLAN.md`.
For the bulk-action bar use `{% include '_components/_bulk_action_bar.html.twig' with { actions: [...], variant: 'neutral' } %}` (it is a plain include, not a macro). `variant: 'brand'` for hero lists (risk, document). The canonical CSS class set is `.fa-bulk-bar*` (BEM); the old `.bulk-action-bar*` is a deprecated shim.
Legacy `.kpi-card` / `variant:'kpi'` still works for backward-compat but emits
a dev-env console deprecation warning.

Stylelint (`npm run stylelint`, CI job "JS Unit Tests") bans raw hex in 14 color-valued properties
app-wide; use Aurora tokens only. Allow-list: `fairy-aurora.css` (SoT),
`alva.css` (SVG brand fills), vendor bootstrap*.css.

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

