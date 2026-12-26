---
paths:
  - "src/**"
  - "templates/**"
  - "translations/**"
  - "assets/**"
---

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

**Guided tours.** Steps live only in `App\Service\Tour\TourCatalogue` (role tour = one task, 3–6 steps, each with a
`data-tour` anchor on its page, `record` = opens a real record via `TourRecordFinder`, text `body_empty` for none).
Removing or renaming a `data-tour` attribute breaks a tour: `GuidedTourStepsOpenTest` opens every page per persona,
with and without records, and looks for the anchor.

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
