---
paths:
  - "templates/**"
  - "assets/**"
  - "docs/design_system/**"
---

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
