# Suggestion queue (Paket 5)

One generic mechanism for everything the tool proposes and a person decides:
derivations from the organisation's data, inherited fulfilment, import matches and
language-model output. User guide: [`VORSCHLAEGE.md`](../user-guide/VORSCHLAEGE.md). Menu entry **Vorschläge** (`/suggestions`) in the sidebar category **Tägliche Arbeit**, section *Meine Inbox*.

## Pieces

| Piece | Where |
|---|---|
| Entity `Suggestion` (table `suggestion`, unique `tenant_id, kind, dedup_key`) | `src/Entity/Suggestion.php`, `SuggestionStatus` (pending/accepted/rejected/superseded), `SuggestionOrigin` (rule/inheritance/import/ai) |
| Kind contract | `src/Service/Suggestion/SuggestionKind.php` (tag `app.suggestion_kind`, autoconfigured), defaults in `AbstractSuggestionKind` |
| Queue | `SuggestionQueue`: `offer()` (dedup, reopen superseded twin, supersede older pending of the same kind and record), `accept()`, `reject()`, `supersede()`, `rememberRejection()`, `canDecide()`, `pendingFor()`, `pendingForSubject()` |
| Generator | `SuggestionGenerator::run($tenant, ?$kinds)` — sets the tenant context, runs each active kind, supersedes non-AI entries that were not offered again (`condition_gone`) |
| Schedule | `app:suggestions:generate [--kind=a,b]` at 05:30 in `Schedule::COMMAND_TASKS`; "Jetzt prüfen" → `RefreshSuggestionsJob` |
| UI | `SuggestionController` (`/suggestions`, list skeleton, `decision_modal()`, bulk bar `approve`/`reject` → `bulk-status-change`), detail hint in `_fa_entity_links.html.twig` (`pending_suggestions(entity)`), My Day via `SuggestionDeadlineSource` (bucket `suggestions`), SoA "Passt nicht" (`app_suggestion_mapping_reject`) |
| AI | `src/Service/Ai/`: `AiSettings` (instance + tenant settings, keys encrypted), `OpenAiCompatibleClient` (`/chat/completions`, JSON mode, external calls through `NoPrivateNetworkHttpClient`), `PromptRedactor`, `AiAssistant`; admin page `AiSettingsController` |
| Assistant (MCP) | `draft_options` / `propose_draft` (`src/Mcp/Tool/`): the person's own assistant drafts in place of the configured model — `RecordDrafts::kindsFor($record, byAssistant: true)`, `AssistantDraftSource::assistantBrief()` (instruction + facts; `AbstractAiKind` and `RecordTransitionKind` implement it) and `draftFromAssistant()` (same `toDraft()` mapping, model `MCP: <token label>`), queued by `RecordDrafts::offer()`. Works while the organisation's AI is off; MCP opt-in per organisation |
| Responsibility | `SuggestionResponsibility::of()` = `Responsibility::ofRecord(subject)->orRoles(kind roles)` (import kinds and kinds whose UI write needs a role above ROLE_USER: roles only); `SuggestionQueue::canDecide()` = the kind's UI write right (`targetAccess()`, S30) **and** (kind role **or** `ResponsibilityResolver::isResponsible()`) |
| Visibility (S30) | `SuggestionQueue::isVisible()` / `visible()`: who decides; else a reading role (`ROLE_AUDITOR` line incl. managers), but suggestions about whole-class `#[PersonalDataResource]` records (breach, data subject request) only with `ROLE_DPO`. List (open + decided) use it; MCP `pending_suggestions` / `get_context` filter through `PersonalDataPolicy::suggestions()` |
| Concurrency (S30) | `Suggestion` has `#[ORM\Version]`; `accept()` runs in a transaction and re-reads the row with a write lock, so a second accept finds it decided. AI kinds: `AbstractAiKind::stillApplies()` (= `isCandidate()` on `candidateOf()`) is asked before `apply()`; a closed record makes the suggestion stale |
| Deadline source | `SuggestionDeadlineSource` (slug/bucket `suggestions`, decision, due `createdAt + 14 days`) — My Day and the digest list open suggestions for the responsible people |
| Texts | `translations/suggestions.{de,en}.yaml`; titles and rationales are rendered in the tenant language when the suggestion is generated (`SuggestionText`) |

## Adding a kind

1. Class in `src/Service/Suggestion/Kind/` extending `AbstractSuggestionKind` (or
   `AbstractAiKind` for a language-model use case).
2. `key()` (stable, e.g. `risk.residual`), `origin()`, `decisionRoles()` (roles from
   `security.yaml`), `requiredModule()`, `targetAccess()`: the UI action that does the same
   write (`TargetAccess::action(RiskController::class, 'edit')` — its `#[IsGranted]` is read
   live with the suggestion's record as subject), or `TargetAccess::role()` with a reason
   where no single action fits. `SuggestionKindAccessContractTest` checks every kind.
3. `generate(Tenant)` yields `SuggestionDraft`s: subject record, title, rationale (via
   `SuggestionText`), `payload` with everything `apply()` needs, optional `editableText`,
   `confidence`, and a `dedupKey` that encodes the state the proposal was made for
   (from-values), so a changed state produces a new proposal.
4. `apply()` re-reads the record, throws `StaleSuggestionException` when the state no
   longer fits, writes through the owning service (lifecycle via `LifecycleService`,
   fulfilment via the inheritance service), returns the changed or created record.
   Do not flush partial state before a possible stale exception.
5. Optional `onReject()` (e.g. close the mirrored inheritance log), `allowsBulk()`
   (false for kinds whose result needs reading).
6. Labels: `suggestions.kind.<key>` and `suggestions.kind_help.<key>` (DE + EN).

7. Optional "Entwurf vorschlagen" on the record's detail page: implement
   `RecordDraftKind` (`subjectClasses()`, `supportsRecord()`, `needsModel()`,
   `draftFor()`). AI kinds get it from `AbstractAiKind`: implement `subjectClasses()` and
   `isCandidate()` (the same test the nightly `candidates()` use); override `recordFor()`
   when the page's record is not the one the model reads (supplier page → questionnaire)
   and `alreadyAsked()` when the nightly "ask once" check is not by subject id. Button
   label: `suggestions.draft.button.<key>`.

Nothing else to register: the tag wires the kind into the queue, the generator, the
list filters and (for AI kinds) the admin use-case list.

One mechanism for many kinds: `Kind/Register/AbstractRegisterProposalKind` turns every
proposal of `RegisterProposalProvider` into a suggestion; each register type with
proposals is a three-line subclass (`register.<type>`, decided by the register's
maintaining persona). The register page and the queue write through the same
`RegisterProposalAdopter` and deduplicate by `origin`.

## Evidence delivery (`evidence.offer`, roadmap 1)

`Kind\EvidenceOfferKind` is the inbox for evidence that a system or script of the organisation delivers over the MCP
connection (`propose_draft`, kind `evidence.offer`, subject: a control, or the organisation's fulfilment row of one requirement, `ComplianceRequirementFulfillment`, whose id the `compliance_fulfillment` tool names as `fulfillment_id`; the latter only while the compliance module is on). Like `record.transition` it is an
`AssistantOnlyKind`: no button, no nightly run, and the tool never fetches from foreign systems — the sender delivers.
`data` carries `source`, `summary`, `observed_at` (YYYY-MM-DD, not in the future, at most 13 months old), `result`
(`ok`/`deviation`/`info`) and optionally an `https` `reference`; anything else makes the draft incomplete. The
instructions tell the sender to send counts, no personal data. Who may deliver: the same people who may decide (ISB,
CISO, the control's responsible person) with the right of the evidence upload (`EvidenceController::upload`).

Accepting (`ISB`/`CISO` or the control's responsible person) writes the statement as a small JSON file below
`var/uploads/documents` (`ProtectedUploads`, with its SHA-256) and an evidence `Document` linked to the control, uploaded
by the accepting person — the same result as the upload on the control, so the audit package, the coverage report and
`RequirementEvidence` read it without a second path. It never changes status, implementation or effectiveness of the
control and fulfils no requirement by itself (for a requirement the document is linked to the organisation's own fulfilment row — never to the global requirement, so no other organisation sees it). A delivery that reports `deviation` is open at once in My Day (`DeliveredEvidenceSource`, same group as ageing), until a newer accepted statement of the same system replaces it; no flag is set, because a flag without a task has no way for a person to clear it. Delivered files are immutable, so a new statement is a new delivery, never a new document version: fulfilment stays derived (`FulfillmentDerivationService`), overrides and approvals
stay with the people responsible. One effect on the derivation, in one direction only: an accepted `deviation` caps the derived fulfilment of the requirements behind the control (or of the requirement itself, for a delivery to its fulfilment row) at 50 % (`Fulfillment\DeliveredEvidenceRule`, the same place and the same kind of cap as the auditor's verdict), for as long as it is the latest accepted statement of its system, younger than 13 months and its evidence document is not archived — exactly when it is open in My Day. It shows as a row under "Why this value?". `ok` and `info` never raise a value (evidence supports, it does not set); a hand value (override with reason) stays the person's word. Accepting recomputes the affected requirements at once; the ageing out after 13 months and archiving are caught by the nightly refresh. Repeated deliveries (a monthly script): dedup key = control, source, date and statement — the same statement is one entry
(a pending one is returned, an accepted one is refused with "already accepted", a rejected one stays rejected). A newer
statement of the **same source** replaces that source's still pending one; statements of **other sources** for the same
control stand side by side (`queuesBesidePending()` / `replacesPending()` of the kind). Accepted deliveries are kept as
history, one document per accepted delivery, so the trend stays visible; they can be accepted in bulk from the list (the
title names source, date and result). Nothing is accepted without a person.

Ageing: `Evidence\DeliveredEvidenceSource` (deadline source `delivered_evidence`, My Day group *Evidence re-verification*,
30 days lead) lists the latest accepted delivery of each source per control; it is due `observed_at + 13 months`
(`EvidenceOfferKind::VALIDITY_MONTHS`, the same value that refuses too old statements at delivery), for the control's
responsible person, else ISB/CISO. A newer accepted delivery of the same source replaces the item; archiving the evidence
document closes it (a retired system). A delivery that stays away therefore reminds without a reminder of its own. The
control's status and the derived fulfilment are not touched. The cascade of re-verification tasks
(`EvidenceCascadeInvalidationService`) is a different trigger (new *version* of a linked document) and stays as it is.
Origin of the suggestion: `delivery` (chip "Lieferung"); the control's responsible person decides it, like any record.

### The retrieval adapter for Microsoft Entra ID (roadmap 7)

The one exception to "the tool never fetches": `Service\Evidence\Entra\EntraEvidenceRunner` fetches the MFA registration of
the organisation's Entra directory and hands it over like any sender — `EvidenceOfferKind::draftFromAssistant()` and
`SuggestionQueue::offer()`, so the same validation, dedup, queue, acceptance and 13-month ageing apply; there is no second
path. It is off by default and switched on per organisation under Admin > Microsoft Entra ID (`Tenant.settings['entra']`, a
switch block that a restore never brings in; the client secret is stored AEAD-encrypted and never shown again). The app
registration needs read-only application permissions only, one per statement. `GraphClient` is the only door: token at
`login.microsoftonline.com`, then `GET` on one of three fixed endpoints (`GraphClient::ENDPOINTS`, paged, `@odata.nextLink`
only while it stays on `graph.microsoft.com`). Every statement belongs to its **own control**, set on the admin page; only
statements with a control are fetched, so an organisation grants only what it uses. One failing statement (e.g. a permission
not granted) stops only itself. Rows are counted and dropped; every statement carries numbers, no names or ids:

| Statement | Endpoint, permission | Result |
|---|---|---|
| MFA registration (`mfa`) | `reports/authenticationMethods/userRegistrationDetails`, `AuditLog.Read.All` | member accounts and administrators with a registered second factor, guests counted only; `ok` = every member registered, else `deviation`. Registration, not enforcement. |
| Conditional Access (`conditional_access`) | `identity/conditionalAccess/policies` and `policies/identitySecurityDefaultsEnforcementPolicy`, `Policy.Read.All` | enabled policies that require MFA for all users on all applications without further narrowing (MFA alone or with `AND`; no risk, platform, location, device or client-type restriction), with how many have exclusions; narrowed, authentication-strength, report-only and unrecognised policies are counted apart and never `ok`; Security Defaults on = `ok`, not readable = unknown (never off). `ok` or `info`, never `deviation`. |
| Privileged roles (`privileged_roles`) | `roleManagement/directory/roleAssignments` filtered to Global Administrator, `RoleManagement.Read.Directory` | number of distinct principals with an active assignment (eligible PIM assignments not included); always `info`, an input for the access review. |

Sources, read dates, what to watch and what only a real directory can show: [ENTRA_SOURCES.md](ENTRA_SOURCES.md). A throttled request (429) is retried after `Retry-After`.

Left out on purpose: inactive accounts (`signInActivity` needs `User.Read.All`, a broad read of all user data, plus an Entra ID
P1/P2 licence) and a reconciliation of directory users against the organisation's persons (personal data without a norm need).
Runs monthly (`app:evidence:entra-fetch`, 05:50 on the 1st) and on "Retrieve now"; a failure is kept as `last_error`
(Microsoft's error code only) and audit-logged; every successful statement is audit-logged with its numbers (`evidence.entra_fetch`).
Each statement has its own *source* text, so two statements mapped to the same control stand side by side.

## Status changes from the assistant (`record.transition`, #1207)

`Kind\RecordTransitionKind` is the one generic proposal "set this record to another status" for every
lifecycle-managed, tenant-owned record class (`EntityTypeRegistry::managedEntityClasses()`, not approval chains).
It is an `AssistantOnlyKind`: no button in the UI (`RecordDrafts::kindsFor()` skips it unless `byAssistant`), no
nightly run. `draft_options` lists the transitions the asking person may perform (voter `lifecycle.<workflow>.<transition>`)
that need no four-eyes; `propose_draft` takes `{transition, reason}` (reason mandatory where the transition says so).
Accepting (`ROLE_MANAGER`) runs `LifecycleService::transition()` for the accepting person — roles, reason, audit log,
tenant overrides unchanged; a record whose status changed meanwhile makes the suggestion stale. Dedup key includes the
from-status, so a later, different situation can be proposed again. Deleting stays out: end-state records are archived
(this kind), a mistaken record is deleted in the app (`DeletionPolicy`).

## Policies

`policy.revision` proposes to generate a policy again when a value it states changed where it is set (duty calendar,
security profile). `policy.merged` handles a topic merged into another policy
(`SeedIsoPolicyTemplatesCommand::RETIRED_TOPICS`, e.g. identity management and authentication information into access
control): first "generate the receiving policy" (one suggestion per receiving policy), then, once a version generated
after the merge is approved, "archive the merged policy" (`archive_on_supersession`, reason = the receiving policy,
lifecycle roles of the accepting person). While the receiving policy waits for approval nothing is proposed.

## Drafts on request (P6)

`_fa_entity_links.html.twig` shows one button per kind from `draft_kinds(entity)`
(`RecordDrafts::kindsFor()`): kind is a `RecordDraftKind`, module active, model available
(AI kinds), the user may decide it (UI write right and decision role or responsible for the record), no
pending suggestion of that kind for the record, `supportsRecord()`. `POST
/suggestions/draft` (`SuggestionDraftController`, CSRF `suggestion_draft`) resolves the
record only for a class in `subjectClasses()` and in the current organisation, runs rule
drafts at once and AI drafts as `DraftSuggestionJob` (shared progress page), then opens
the queue filtered to the record. Asking again after a decision gets its own dedup key
(`…:asked:<time>`), so the person's explicit request is never swallowed by the
"rejected stays rejected" rule.

Drafts that fill several fields use `SectionedText` (one editable text, a block per
field headed "Label:"; a removed heading keeps the drafted value), e.g.
`AiBreachNotificationKind` for GDPR Art. 33 (3) a, c, d.

| Kind | Record | Writes on accept |
|---|---|---|
| `soa.justification` (rule) | Control | justification from linked risks + requirements of other active frameworks + implementation state; nightly only while `ai.soa_justification` is unavailable |
| `ai.incident_report` | Incident | `reportSummary` (NIS-2 Art. 23 (4) / DORA Art. 19), sent by the MUS export as short description |
| `ai.breach_notification` | DataBreach | empty `breachNature`, `likelyConsequences`, `measuresTaken` |
| `ai.dsr_response` | DataSubjectRequest | `responseDescription` (identity verified where Art. 12 (6) requires it) |
| `ai.board_summary` | ManagementReview | `summary` (≥ 3 inputs of 9.3.2) |
| `ai.nonconformity_statement` | AuditFinding (major/minor NC) | `description` (unchanged notes only), `evidence` if empty |
| `ai.questionnaire_evaluation` | Supplier (latest answered questionnaire) | appended to `assessmentFindings` |
| `ai.bc_plan_from_bia` | BusinessProcess (BIA, no plan) | creates a `BusinessContinuityPlan` in draft: activation criteria, recovery procedures, communication; RTO/RPO via `BusinessContinuityPlanType::takeTargetsFromBia()`. ROLE_BCM_OFFICER, `bcm` |
| `ai.bc_exercise_evaluation` | BCExercise (held, completed/in progress) | empty `results`, `whatWentWell`, `lessonsLearned` only. ROLE_BCM_OFFICER, `bcm` |
| `ai.legal_requirement_from_party` | InterestedParty (free-text requirements, no `legalRequirements`, no register entry) | one `IsmsRegisterEntry` (LEGAL_REQUIREMENT) via `RegisterProposalAdopter`, origin `ai.party.<id>`, linked to the party. ROLE_COMPLIANCE_MANAGER/ISB, `interested_parties` |
| `ai.requirement_mapping` | ComplianceRequirement of an active framework without own control (nightly only: a catalogue row has no tenant, so no draft button) | links ≤ 5 own controls (model sees ≤ 40) through `ControlRequirementLinkKind::link()`; never a global `ComplianceMapping` row. `compliance` |
| `ai.vvt_from_supplier` | Supplier (`hasDPA`, no ProcessingActivity names it) | creates a `ProcessingActivity` in draft, supplier as processor; purpose, data subjects/categories from the form's value lists, retention; legal basis defaults to contract. ROLE_DPO, `privacy` |
| `ai.evidence_fit` | Control with evidence documents | a `Comment` ("Control") with verdict + audit note; stale when the evidence list changed. ROLE_ISB/CISO, `audits` |
| `ai.audit_sample` | InternalAudit (planned / in progress) | appends the sample (controls and scoped assets with reason) to `observations`. ROLE_ISB/CISO, `audits` |
| `ai.risk_acceptance_explained` | Risk (strategy accept, justification given, not formally accepted) | a `Comment` ("Risk") with the plain-language explanation; never accepts the risk. ROLE_RISK_MANAGER/CISO (+ risk owner), `risks` |
| `ai.risk_from_incident` | Incident (recent, no risk covers it) | creates a `Risk` in status `identified` (threat, vulnerability, likelihood, impact), linked to the incident and its first affected asset. ROLE_RISK_MANAGER, `risks` |
| `ai.corrective_action` | AuditFinding without corrective action | creates a corrective action in status `planned`, linked to the finding; owner and due date stay open. ROLE_ISB/MANAGER, `corrective_actions` |
| `ai.decision_rationale` | ManagementDecision (pending, empty `proposal`) | fills `proposal` only while empty; status stays with the decision workflow. ROLE_ISB/CISO, `core` |

Auditors are read-only (`ReadOnlyRoleSubscriber` does not allow `app_suggestion_*`), so audit drafts are decided
by ISB/CISO. Accepted notes become comments through `SuggestionNote`.

## Rules

- Generation never changes records; only `apply()` does, and only after a person
  accepted.
- Accept and reject write `suggestion.accepted` / `suggestion.rejected` to the audit log
  (kind, origin, model, subject, result, edited). `ai.request` logs use case, model,
  host, external, redaction, ok — never prompt or answer text.
- AI kinds ask once per record (any status), at most 10 per run and use case, and do
  not take part in the `condition_gone` sweep.
- External AI endpoints: https, public address (`NoInternalIp`), no credentials in the
  URL; only the instance endpoint (SUPER_ADMIN) may be local.
- Personal data (S37b): an AI kind that reads a record about a person as a whole (data subject request, breach —
  `#[PersonalDataResource]` without a field list) returns `personalFreeText() === true` and runs on the local endpoint
  only (`AiAssistant::isAvailable(…, true)`, `proposeJson(…, true)`; refused external calls are audit-logged as
  `refusal`). Switching an organisation to an external endpoint, changing it, or allowing personal data needs the
  assigned ROLE_DPO or the super admin (`AiSettingsController`). `PromptRedactor` (external, redaction on) replaces
  e-mail, IBAN, IPv4/IPv6, MAC, phone, addresses, birth dates, staff numbers, addressed names and given names;
  `PromptRedactionCorpusTest` is its case table — add a case first when a gap turns up.
- Personal data is redacted before external calls unless the organisation switched
  `allow_personal_data` on.

## Not in the queue

Bulk import wizard previews, QuickFix repairs and pure approval steps (workflow,
four-eyes) keep their own screens: they are decisions on a whole run or already a
decision record, not proposals about one record.
