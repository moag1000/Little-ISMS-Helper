# 02 — Architecture Tour

This document walks through the six layers of the application from the inside
out. Read it top-to-bottom once; use it as a reference afterward.

---

## ASCII Diagram

```
 ┌─────────────────────────────────────────────────────────────────┐
 │  Layer 6 — CI / Quality Gates (scripts/quality/*)              │
 ├─────────────────────────────────────────────────────────────────┤
 │  Layer 5 — Frontend (Aurora v4 · Stimulus · Turbo · Bootstrap) │
 ├─────────────────────────────────────────────────────────────────┤
 │  Layer 4 — Security (AuditLogger · Voters · 4-Eyes · HMAC)     │
 ├─────────────────────────────────────────────────────────────────┤
 │  Layer 3 — Workflows (LifecycleService · Regulatory YAMLs)     │
 ├─────────────────────────────────────────────────────────────────┤
 │  Layer 2 — Boundaries (Multi-Tenant · Module Gating · RBAC)    │
 ├─────────────────────────────────────────────────────────────────┤
 │  Layer 1 — Domain (Entities · Doctrine ORM · tenant_id)        │
 └─────────────────────────────────────────────────────────────────┘
```

---

## Layer 1 — Domain

### Entities (`src/Entity/`; count: `ls src/Entity/*.php | wc -l`)

Tenant-owned entities carry a `tenant_id` field. Global catalogues (frameworks,
requirements, roles, permissions, policy templates) and child rows that inherit
the parent's scope do not. The Doctrine `TenantFilter` (`src/Doctrine/TenantFilter.php`)
is armed on `kernel.request` only; jobs, workers and cron commands must set the
tenant themselves (`TenantContext::runAs()`, `JobTenantScope`). See CLAUDE.md,
"Multi-tenancy", "Async Admin Jobs" and the Security Checklist.

**Core entity clusters:**

| Cluster | Key Entities |
|---|---|
| Asset Management | `Asset`, `AssetDependency`, `AssetSubType` |
| Risk Management | `Risk`, `RiskTreatmentPlan`, `RiskAppetite` |
| Controls / SoA | `Control`, `ComplianceFramework`, `ComplianceRequirement`, `ComplianceMapping` |
| Incident / Privacy | `Incident`, `DataBreach`, `DataProtectionImpactAssessment` |
| Audit | `AuditFinding`, `AuditLog`, `AuditFreeze`, `AuditChecklist` |
| BCM | `BusinessContinuityPlan`, `BusinessProcess`, `BCExercise`, `CrisisTeam` |
| Documents | `Document`, `DocumentVersion`, `DocumentSection` |
| Workflow | `WorkflowInstance`, `WorkflowStep` (read-only since Y.4; YAML is canonical) |
| People | `User`, `Tenant`, `Role`, `Permission`, `Department` |

### Lifecycle facade

Every entity with a staged `status` field transitions through `LifecycleService`,
not via direct `setStatus()` (PHPStan rule `OnlyCalledFromRule` fails the build).
The service records the transition in the audit log, checks the acting person's
roles and fires Symfony Workflow events. Rules: CLAUDE.md, section "Lifecycle".

```php
// Correct:
$lifecycleService->transition($entity, 'document_lifecycle', 'approve', $user, 'reason');

// Wrong — bypasses audit log and RBAC:
$entity->setStatus('approved');
$em->flush();
```

Workflow definitions live in `config/workflows/<entity>.yaml` and are imported
in `config/packages/workflow.yaml`.

---

## Layer 2 — Boundaries

### Multi-Tenancy

`TenantContext` (injected as a service) holds the active tenant for the
current request. The Doctrine `TenantFilter` narrows tenant-owned queries during
the request; code outside a request (jobs, commands) passes the tenant into every
query itself. A missing scope is a security defect, not just a bug.

Entity-specific voters (`AssetVoter`, `ControlVoter`, etc.) enforce access per record.

### Module Gating

Optional compliance frameworks are controlled by the module keys defined in
`config/modules.yaml`. Modules marked `required: true` are always on
(`grep -c 'required: true' config/modules.yaml`); the rest are opt-in.

Check module state in:

- **PHP controllers:** `#[RequiresModule('privacy')]` on class or action (enforced by `RequiresModuleListener`)
- **PHP FormTypes:** `$this->isModuleActive('nis2_dora')` (`ModuleAwareFormTrait`)
- **Twig templates:** `{% if is_module_active('bcm') %}`

Never add GDPR or DORA fields to a form without the corresponding module gate.

### RBAC

The permission hierarchy from lowest to highest privilege:

```
USER < AUDITOR < MANAGER < ADMIN < SUPER_ADMIN
```

Holding-level roles: `ROLE_GROUP_CISO`, `ROLE_KONZERN_AUDITOR`

Persona-roles (each gates its own dashboard): `ROLE_CISO`, `ROLE_ISB`, `ROLE_RISK_MANAGER`,
`ROLE_DPO`, `ROLE_COMPLIANCE_MANAGER`, `ROLE_BCM_OFFICER`, `ROLE_TOP_MGMT`. "Which persona am I"
is answered only by `App\Security\Persona\PersonaResolver` (CLAUDE.md, "RBAC").

Authorization is enforced via Symfony Security Voters in `src/Security/Voter/`. Controllers
use the `#[IsGranted]` attribute, not `denyAccessUnlessGranted()`.

---

## Layer 3 — Workflows

### Two workflow systems (do not confuse them)

| System | Location | Purpose |
|---|---|---|
| **Symfony Workflow** (Lifecycle) | `config/workflows/<entity>.yaml` | Entity status state machine (draft → approved etc.) |
| **Regulatory Workflows** | `config/workflows/regulatory/*.yaml` | Event-driven approval chains (GDPR breach, risk treatment, etc.) |

### Symfony Workflow / LifecycleService

Used for entity lifecycle management. Examples (authoritative list: imports in
`config/packages/workflow.yaml`):

- `document_lifecycle` — 5 stages: draft → in_review → approved → published → archived
- `processing_activity_lifecycle` — GDPR-gated, 5 stages
- `isms_objective_lifecycle` — 5 stages with custom names
- `policy_template_lifecycle` — isActive synced on publish/archive
- `asset_lifecycle` — 7 stages with 4-eyes on disposal

Tenant overrides of role/reason/four-eyes metadata live in the
`lifecycle_config` DB table, managed via `/admin/lifecycle-overrides`.

Resolution order: YAML baseline + DB override → `LifecycleConfigResolver::resolve()`.

### Regulatory Workflows (YAML definitions)

All in `config/workflows/regulatory/`. Key workflows:

| File | Standard | SLA |
|---|---|---|
| `gdpr_data_breach.yaml` | GDPR Art. 33/34 | 72 hours |
| `incident_high_severity.yaml` | ISO 27001 | — |
| `incident_low_severity.yaml` | ISO 27001 | — |
| `risk_treatment.yaml` | ISO 27001 Cl. 6.1.3 | — |
| `dpia.yaml` | GDPR Art. 35/36 | — |
| `dsr.yaml` | GDPR Art. 15-22 | — |
| `capa.yaml` | ISO 9001/27001 | — |
| `management_review.yaml` | ISO 27001 Cl. 9.3 | — |
| (more) | `ls config/workflows/regulatory/` | — |

Record-driven auto-progression of lifecycle transitions is configured in
`config/packages/lifecycle.yaml` (`FieldCompletionAutoTransition`, Doctrine
`postUpdate`). The regulatory YAMLs are approval chains: a person approves each step;
only `time_based` conditions advance on their own. Details: CLAUDE.md, "Workflow System".

**DEPRECATION:** `App\Entity\Workflow` and `App\Entity\WorkflowStep` are
read-only since Y.4. Do not instantiate them. PHPStan blocks `new Workflow()`
and `new WorkflowStep()` outside Repository/Command namespaces.

---

## Layer 4 — Security

### AuditLogger

Every CRUD operation that modifies security-relevant data must be logged via
`AuditLogger`. It writes an HMAC-signed audit trail (ISO 27001 Clause 7.5.3).
Signatures: `log(string $action, string $entityType, ?int $entityId, ?array $oldValues,
?array $newValues, ?string $description, ...)` and `logBulk(string $eventType,
string $entityType, array $batchData, array $perEntityData, ...)` (returns the batch id).

Never bypass Doctrine lifecycle with raw `executeStatement()` without an
explicit `auditLogger` call.

### 4-Eyes Principle

Sensitive transitions (e.g. asset disposal) can require a second approver. The
`four_eyes` metadata key in lifecycle YAML enables this. Pending approvals are
tracked in `FourEyesApprovalRequest` entities and surfaced under `/four-eyes` (`FourEyesController`, `FourEyesInboxController`).

### CSRF Protection

All state-changing actions use the `#[IsCsrfTokenValid('token_id')]` attribute
(Symfony 7.1+). Gate 65 (PHPStan rule `CsrfStateChangingActionRule`) fails on
unprotected POST/PUT/PATCH/DELETE actions. Details: CLAUDE.md, Security Checklist.

### Input Validation

Validate user input with form constraints (`#[Assert\…]`); Twig auto-escaping covers output,
so never apply `|raw` to user content. File uploads go through
`FileUploadSecurityService`. Never trust raw `$request->get()` for data that
will be persisted.

---

## Layer 5 — Frontend

### Stack

- **Bootstrap 5.3** — utility classes and grid (loaded as ES module); components come from Aurora (modal: `fa-modal`)
- **FairyAurora v4** — custom design system layered on Bootstrap; macros in `templates/_components/_fa_*.html.twig`
- **Stimulus 3.2** — lightweight JS controllers in `assets/controllers/`
- **Turbo 8** — SPA-like navigation without writing SPA code

### Aurora Macros

Import pattern:
```twig
{% import '_components/_fa_feature_card.html.twig' as _fa_feature_card %}
```

The macros cover page headers, tables, modals, filters, progress bars, KPI tiles,
entity cards, wizard steppers, and more. Component table: CLAUDE.md, "Aurora v4
Components"; live preview at `/dev/design-system` (dev mode only).

### Critical Twig scoping rules

1. `{% embed %}` creates a new template scope. File-scope macro imports are
   **not** visible inside embed blocks. Re-import explicitly at the top of
   each embed block.
2. `{% trans_default_domain 'X' %}` is also NOT inherited in embed blocks.
   Either repeat the directive or use the explicit domain parameter on every
   `|trans` call.
3. `{% block %}` under `{% extends %}` inherits both. Only `{% embed %}` is
   the trap.

### Turbo Navigation

- Use `turbo:load` (not `DOMContentLoaded`) for page-specific JS init.
- Add `<meta name="turbo-cache-control" content="no-cache">` for dynamic pages
  that must not be served from Turbo's preview cache.

### Stimulus Controllers

Located in `assets/controllers/`. Controllers are auto-registered via the
`importmap`. Key controllers: `async_job`, `density-toggle`, `glossary-tooltip`,
`fa-modal`, `fa-confirm` (`ls assets/controllers/`). Gate 79 checks Stimulus wiring.

---

## Layer 6 — CI / Quality Gates

The repo gates are listed in one manifest, `scripts/quality/gates.yaml`, and run with
`python3 scripts/quality/run_gates.py --tier N` (`--list` shows them; count:
`grep -c 'id:' scripts/quality/gates.yaml`). Categories:

- **PHP static analysis** — PHPStan + custom rules (`tests/PHPStan/Rule/`, security gates in `tests/PHPStan/Rule/Gate/`)
- **Twig validation** — `lint:twig` + scope checks (`check_twig_macro_scope.py`)
- **Translation completeness** — every domain in `translations/` in DE and EN
- **Architecture rules** — god-class size, entity reserved words, EM writes in controllers
- **Migration safety** — PREPARE/EXECUTE detection, DDL transaction override check
- **Security** — audit-log coverage, tenant isolation, module gating
- **Competitor name ban** — `check_no_competitor_names.sh`

Some gates have a baseline file in `scripts/quality/baselines/`. Baselines may only
shrink (`GateManifestTest`). This is the "baseline ratchet" pattern.

See [docs/onboarding/06-quality-gates.md](06-quality-gates.md) for the full
gate inventory and how to add a new gate.

---

## Where to Start Reading

For a new contributor, the recommended reading order is:

1. `src/Entity/Risk.php` — a canonical entity with lifecycle, tenant_id, and
   module-gated fields
2. `src/Service/RiskService.php` — how the service layer wires to the entity
3. `src/Controller/RiskController.php` — how a controller composes service,
   voter, form, and template
4. `config/workflows/regulatory/risk_treatment.yaml` — a regulatory workflow definition
5. `templates/risk/index.html.twig` — Aurora macros in a real template
6. `tests/Service/RiskServiceTest.php` — the test pattern expected for all services

This path covers all six layers in a single coherent feature slice.
