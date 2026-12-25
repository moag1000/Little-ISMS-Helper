---
paths:
  - "src/**"
---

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
