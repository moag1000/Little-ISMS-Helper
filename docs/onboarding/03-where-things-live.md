# 03 — Where Things Live

An index to orient you in the codebase. Counts go stale; use the commands shown.
`ls -d src/*/` lists the top-level namespaces.

---

## `src/` — PHP Application Root

### Entity (count: `ls src/Entity/*.php | wc -l`)

All entities live in `src/Entity/`. Entities:

- Tenant-owned ones carry a `tenant_id` field; global catalogues and child rows do not (CLAUDE.md, "Multi-tenancy")
- Uses PHP 8 ORM attributes (`#[ORM\Entity]`), not annotations
- Uses typed properties and PHP generics in collection hints

Most-imported entities:

| Entity | Role |
|---|---|
| `Risk` | Central ISMS entity; wired to Asset, Control, WorkflowInstance |
| `Control` | ISO 27001 Annex A control; linked to ComplianceMapping, SoA |
| `Asset` | Information asset; has dependency graph via `AssetDependency` |
| `User` | Symfony Security user; carries tenant, roles, persona-roles |
| `Tenant` | Organisation unit; root of multi-tenant scoping |

Sub-directory: `src/Entity/Authority/` (authority-specific entities, e.g. DORA register).

---

### Service (count: `find src/Service -name "*.php" | wc -l`)

Business logic lives in `src/Service/`. Grouped by namespace prefix:

| Prefix / Sub-directory | Domain |
|---|---|
| `AlvaHint/` | Alva hint services (rules live in `src/AlvaHint/`) |
| `Admin/` | Admin-only services (repair, schema maintenance) |
| `Audit/` | Audit checklist + findings |
| `Authority/` | Authority-template services |
| `Clone/` | Entity cloner implementations (`EntityClonerInterface`) |
| `ComplianceWizard/` | Category providers for the compliance framework wizard |
| `DataIntegrity/` | Data repair, orphan detection, tenant-mismatch fixes |
| `Document/` | Document versioning, approval pipeline |
| `Evidence/` | Evidence collection for control assessments |
| `Export/` | CSV/Excel/PDF/XBRL/OSCAL exporters |
| `Fte/` | FTE tracking service |
| `Import/` | CSV/XML import pipeline services |
| `Job/` | Async job infrastructure (dispatcher, runner, status store) |
| `Library/` | Mapping library loaders |
| `Mail/` | Tenant-branded email services |
| `Nonconformity/` | Corrective-action and NC workflows |
| `Notification/` | In-app + push notification services |
| `PolicyWizard/` | Document generator, policy template engine |
| `PreFiller/` | Form pre-filling from existing entity data |
| `Risk/` | Risk scoring, probability adjustment, matrix |
| `Search/` | Full-text search across the searchable entity types (`SearchService`) |
| `Setup/` | Wizard + initial-admin provisioning |
| `Soa/` | SoA report builder |
| `Sso/` | SSO providers (OIDC, SAML, Azure OAuth) |
| Root-level files | `RiskService`, `AssetService`, `ControlService`, `TenantContext`, `AuditLogger`, `WorkflowService`, `ModuleConfigurationService` |
| Further areas | `ls -d src/Service/*/` (e.g. `Compliance/`, `Responsibility/`, `Deadline/`, `Reminder/`, `Suggestion/`, `Kpi/`, `Restore/`) |

**Key services for new contributors:**

- `TenantContext` — holds the active tenant; outside a request scope it with `runAs()`
- `AuditLogger` — compliance audit trail; call it on security-relevant writes
- `WorkflowService` — stable public API facade for regulatory workflow instances
- `LifecycleService` (`src/Lifecycle/`) — state machine facade for entity status transitions
- `ModuleConfigurationService` — check module activation before adding gated fields

---

### Controller (count: `find src/Controller -name "*.php" | wc -l`)

HTTP handlers in `src/Controller/`. Grouped by routing prefix:

| Sub-directory / Prefix | Routes |
|---|---|
| `Admin/` | `/admin/*` — admin panel, data repair, licensing, queue status |
| `Analytics/` | `/analytics/*` — KPI charts, reports |
| `Api/` | `/api/*` — API Platform resources |
| `Audit/` | `/audit/*` |
| `Authority/` | `/authority/*` |
| other sub-directories | `ls -d src/Controller/*/` (`Dashboard/`, `Export/`, `Import/`, `Security/`, `Setup/`, `Tisax/`, ...) |
| Root-level | All feature controllers (`RiskController`, `AssetController`, `DocumentController`, etc.) |

Controllers must:
- Extend `AbstractController`
- Use `#[Route]` attributes (no YAML routes)
- Use `#[IsGranted('ROLE_X')]` (not `denyAccessUnlessGranted`)
- Use `#[IsCsrfTokenValid]` for state-changing actions (Gate 65)
- Use constructor injection with `private readonly`

---

### Command (categorised; count: `find src/Command -name "*.php" | wc -l`)

Console commands in `src/Command/`:

| Category | Examples |
|---|---|
| **Setup / seed** | `LoadAnnexAControlsCommand`, `SeedIsoPolicyTemplatesCommand`, `CreateScreenshotUserCommand` |
| **Import** | `ImportBsiKompendiumXmlCommand`, `ImportGstoolXmlCommand`, `ImportDoraRegisterCommand` |
| **Verify / validate** | `AuditLogVerifyCommand`, `ValidateSoACommand`, `ValidateFrameworkModulesCommand` |
| **Process / schedule** | `ProcessTimedWorkflowsCommand`, `GenerateRegulatoryWorkflowsCommand`, `KpiSnapshotCommand` |
| **Maintenance** | `SchemaReconcileCommand`, `AuditLogCleanupCommand`, `CleanupExpiredFourEyesCommand` |

---

### Other `src/` Namespaces

| Namespace | Purpose |
|---|---|
| `AlvaHint/` | Alva hint rules, rule interface, service, form-rule variants |
| `ApiResource/` | API Platform resource definitions |
| `Doctrine/` | `TenantFilter`, `PostFlushWriter`, DQL functions, entity-manager recovery |
| `Enum/` | PHP 8 backed enums (status, severity, type fields) |
| `Event/` | Custom Symfony events |
| `EventListener/` / `EventSubscriber/` | Doctrine + Symfony event hooks |
| `Exception/` | Domain-specific exceptions |
| `Form/` | FormTypes (one per entity); `Trait/` holds `ModuleAwareFormTrait` |
| `Job/` | Async job implementations (`AsyncJobInterface`) |
| `Lifecycle/` | `LifecycleService` facade, `EntityTypeRegistry`, guards, listeners |
| `Message/` | Symfony Messenger message envelopes |
| `MessageHandler/` | Messenger handlers |
| `Model/` | Value objects, DTOs |
| `Repository/` | `ServiceEntityRepository` subclasses; all extend Doctrine |
| `Risk/` | Risk-domain value objects |
| `Security/` | Authenticators (OIDC, SAML, Azure, API token), `Persona/`, `Mfa/`, voters |
| `Security/Voter/` | Per-entity access voters + `PermissionVoter` |
| `Serializer/` | Custom normalizers for API Platform |
| `Setup/` | Setup wizard logic |
| `State/` | API Platform state providers/processors |
| `Template/` | System templates (`SystemTemplate`, `SystemTemplateApplier`, providers) |
| `Twig/` | Twig extensions, global functions |
| `Mcp/` | MCP server and tools (`POST /mcp`) |
| `Validator/` | Custom validation constraints |
| `Workflow/` | Regulatory workflow engine (YAML loader, instance manager) |

---

## `templates/` — Twig Templates

Feature directories mirror the controller structure:

```
templates/
  _components/         Aurora v4 macro library (_fa_*.html.twig, _bulk_action_bar.html.twig)
  _macros/             Shared utility macros
  _layouts/            Layout shells (drawer, base variants)
  admin/               Admin panel pages
  asset/               Asset management views
  audit/               Audit views
  compliance/          Compliance framework views
  compliance_wizard/   Multi-step compliance wizard
  dashboard/           Persona dashboards
  document/            Document lifecycle views
  incident/            Incident management views
  risk/                Risk management views
  workflow/            Regulatory workflow views
  base.html.twig       Master layout (Aurora v4, Stimulus wiring, Turbo)
  base_auth.html.twig  Authentication pages layout
  (more feature directories: `ls templates/`)
```

---

## `config/` — Configuration Files

| File / Directory | Purpose |
|---|---|
| `config/modules.yaml` | Module keys + metadata (required vs optional) |
| `config/active_modules.yaml` | Local module activation (gitignored; copy from `active_modules.yaml.dist`) |
| `config/services.yaml` | Service definitions, tagged services |
| `config/packages/security.yaml` | Firewalls, access control, password hasher |
| `config/packages/workflow.yaml` | Imports all lifecycle YAML definitions |
| `config/packages/lifecycle.yaml` | Auto-progression rules (`FieldCompletionAutoTransition`) |
| `config/deadline_types.yaml` | Duties that are one date field of one entity |
| `config/packages/messenger.yaml` | Async transport configuration |
| `config/workflows/` | Entity lifecycle YAML definitions |
| `config/workflows/regulatory/` | Regulatory workflow YAML definitions |

---

## `assets/` — Frontend Assets

```
assets/
  controllers/         Stimulus JS controllers (auto-registered via importmap)
  styles/              SCSS / CSS (Aurora v4 theme variables, overrides)
```

Key controllers: `async_job_controller.js`, `fa_modal_controller.js`,
`density_toggle_controller.js`, `glossary_tooltip_controller.js`.

---

## `fixtures/library/` — Reference Data

Pre-built library data loaded by seed commands:

```
fixtures/library/
  catalogues/          Full requirement catalogues (BSI, NIST CSF; `ls fixtures/library/catalogues`)
  mappings/            Cross-framework control mappings (ISO↔BSI, ISO↔DORA, etc.)
  presets/             Industry preset bundles
  decompositions/      Framework decomposition JSONs
  metadata/            Library metadata
  frameworks/          Framework definition JSONs
```

---

## `scripts/quality/` — CI Gate Scripts

Python, shell and PHP scripts (`ls scripts/quality`). The one list of gates is
`scripts/quality/gates.yaml`; ratchet baselines sit in `scripts/quality/baselines/`.
See [06-quality-gates.md](06-quality-gates.md).

---

## `docs/` — Documentation

```
docs/
  decisions/           Architecture Decision Records (ADRs)
  deployment/          Hosting and Docker guides
  design_system/       FairyAurora v4 spec and assets
  onboarding/          This guide set
  user-guide/          End-user documentation (German)
  superpowers/specs/   Technical design specifications
  (more: `ls docs/`)
```
