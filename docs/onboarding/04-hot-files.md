# 04 — Hot Files (God-Classes and Most-Edited)

The following files are large and often touched. Gate 25
(`scripts/quality/check_god_class_size.py`) holds a per-kind size limit (controller 600,
service 1500 LOC / 15 constructor deps, entity 1000, repository 600, command 800, rest 800).
Files over the limit are listed in `scripts/quality/baselines/god_class_size.txt`, a one-way
ratchet: the file may only shrink; CI rejects a raised or added entry. The baseline file is
the authoritative list and the gate's own LOC count is authoritative (not `wc -l`).
`DocumentGenerator` is currently under the service limit and `EuRegulatoryFrameworkCategoryProvider`
is a listed data catalogue (limit 2000); both are kept here because they are hot.

Do not add new features to any file on this list without first discussing a
split strategy.

---

## God-Class Registry

### 1. `src/Controller/DeploymentWizardController.php`

- **What it does:** Drives the multi-step initial deployment wizard that
  configures the database, admin user, tenant, module selection, and
  integrations in a single guided flow (routes under `/setup/...`).
- **Why it is large:** Every step has its own handler, validation branch and
  progress-state handling; the state is kept in the session.
- **Refactor caution:** Changes to step order or field names break in-progress
  wizards. After setup the wizard is `ROLE_SUPER_ADMIN` only
  (`SetupAccessChecker::ACCESS`). Do not add new wizard steps here — raise an issue first.

### 2. `src/Service/PolicyWizard/DocumentGenerator.php`

- **What it does:** Generates Word/PDF policy documents from Twig templates,
  injecting tenant variables, control references and version metadata
  (`generate()`, `runPersistent()`, `runSandbox()`, `renderBody()`).
- **Why it is large:** Persistent and sandbox runs, template selection by BSI tier
  filter and body rendering all live in one class.
- **Refactor caution:** PDF output goes only through `App\Service\Pdf\PdfRenderer`
  and carries no text outside `|trans` (Gate 102). Read the method before changing
  the placeholder handling for unauthored templates.

### 3. `src/Service/ComplianceWizard/CategoryProvider/EuRegulatoryFrameworkCategoryProvider.php`

- **What it does:** Provides the category tree and requirement list for all EU
  regulatory frameworks used in the compliance wizard. The category data is
  embedded as PHP arrays.
- **Why it is large:** The category data is inlined rather than loaded from
  YAML/JSON.
- **Refactor caution:** Do not inline more frameworks here — add a new class beside it in
  `src/Service/ComplianceWizard/CategoryProvider/` and wire it like the existing ones.
  A wizard check with a clause feeds fulfilment (CLAUDE.md, `RecordCheck`).

### 4. `src/Service/DashboardStatisticsService.php`

- **What it does:** Aggregates statistics for the dashboards (persona list:
  `Persona` enum). Uses an optional cache.
- **Why it is large:** Every persona requires a different set of metrics, and
  the metrics are tenant-scoped and module-gated, making shared query helpers
  difficult without over-abstraction.
- **Refactor caution:** Query performance is highly sensitive. Before changing
  a DQL query, check `EXPLAIN` output on a dataset with 1000+ entities. Every
  query must be tenant-scoped — a missing scope is a security defect.
  Dashboards read management KPIs only through `Kpi\KpiCatalog` (Gate 74), not
  `getManagementKPIs()` directly.

### 5. `src/Controller/RiskController.php`

- **What it does:** Full CRUD for risks including: risk matrix, treatment plan,
  risk acceptance, bulk operations and export.
- **Why it is large:** Risk management is the most feature-dense module; the
  controller has many routes (`grep -c '#\[Route' src/Controller/RiskController.php`),
  each with its own guard, form, and template.
- **Refactor caution:** Risk acceptance runs through `RiskAcceptanceWorkflowService`;
  lifecycle changes go through `LifecycleService::transition()`. Risk bands come only
  from `RiskMatrixThresholds` (Gate 87).

### 6. `src/Service/Export/CertificationBundleExporter.php`

- **What it does:** Assembles the certification bundle export (ZIP archive
  containing all SoA evidence, audit records, policy documents, and gap
  analysis) required for ISO 27001 certification audits.
- **Why it is large:** Each bundle section has its own formatter and evidence
  collection logic; the exporter also generates an index PDF and a manifest.
- **Refactor caution:** The exporter runs from `ExportCertificationBundleJob` /
  `ExportKonzernCertificationBundleJob` (async, after `fastcgi_finish_request()`). It must not
  depend on session or request-bound services; pass everything via the job args and scope the
  tenant explicitly (CLAUDE.md, "Async Admin Jobs").

### 7. `src/Service/Search/SearchService.php`

- **What it does:** Search across the searchable entity types with tenant
  isolation and module-gating per entity type.
- **Why it is large:** Each entity type has its own query and result mapping.
- **Refactor caution:** Each entity type has a public `search<Entity>()` method called from
  `search()`. A new type needs its method, a module gate and a test in `tests/Service/Search/`
  (`SearchServiceTest`). Page hits come from `NavigationSearch`.

---

## Most-Edited Supporting Files

These files are not god-classes by size but are changed in almost every
feature PR:

| File | Change frequency reason |
|---|---|
| `config/modules.yaml` | Every new optional feature adds a module key |
| `config/services.yaml` | New tagged services, parameter bindings |
| `translations/<domain>.{de,en}.yaml` | Feature translations; `messages.*` only for common terms |
| `templates/base.html.twig` | Global layout changes, new Stimulus wiring |
| `src/Service/Kpi/KpiCatalog.php` | New management KPI per feature (never via `DashboardStatisticsService` directly, Gate 74) |
| `src/Security/Voter/EntityVoter.php` | New entity types needing generic vote |

---

## Checking the Baseline Locally

```bash
python3 scripts/quality/run_gates.py --list | grep -i god   # find the gate
python3 scripts/quality/check_god_class_size.py --baseline scripts/quality/baselines/god_class_size.txt \
    --ratchet-ref origin/main --strict-shrink
```

A file that would grow past its entry gets a cohesive service or trait extracted instead. After
shrinking a file, lower its entry with
`python3 scripts/quality/check_god_class_size.py --write-baseline scripts/quality/baselines/god_class_size.txt`.
Details: `scripts/README.md` (Gate 25).
