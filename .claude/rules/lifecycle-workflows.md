---
paths:
  - "src/Lifecycle/**"
  - "src/Workflow/**"
  - "src/Service/Workflow*/**"
  - "config/workflows/**"
  - "config/packages/workflow.yaml"
  - "config/packages/lifecycle.yaml"
---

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
