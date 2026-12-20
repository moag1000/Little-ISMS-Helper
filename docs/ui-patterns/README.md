# UI Pattern Library

Short pointers for building UI in Little ISMS Helper. The rules themselves live in one place:
[`CLAUDE.md`](../../CLAUDE.md) (sections "Aurora v4 Components", "Display conventions", "UI copy", "Accessibility",
"Inline JavaScript & CSP", "Stimulus wiring", "Decisions", "Translation Domains"). These files only add what is
not there. Live preview of every component: `/dev/design-system` (dev environment only).

## Pages

| File | Topic |
|---|---|
| [ACCESSIBILITY.md](ACCESSIBILITY.md) | WCAG checks that apply to every page, gates, test tools |
| [BUTTON_PATTERNS.md](BUTTON_PATTERNS.md) | `_cyber_button` variants, icons, states |
| [BADGE_PATTERNS.md](BADGE_PATTERNS.md) | Status pills and tones |
| [FORM_PATTERNS.md](FORM_PATTERNS.md) | Form theme, `_auto_form`, validation |
| [TABLE_PATTERNS.md](TABLE_PATTERNS.md) | `_fa_table`, list skeleton |
| [MODAL_PATTERNS.md](MODAL_PATTERNS.md) | `_fa_modal`, `decision_modal()`, `faConfirm` |

Component guides next to the templates (not copied here):
[`_BADGE_GUIDE.md`](../../templates/_components/_BADGE_GUIDE.md),
[`_CARD_GUIDE.md`](../../templates/_components/_CARD_GUIDE.md),
[`_FORM_ACCESSIBILITY_GUIDE.md`](../../templates/_components/_FORM_ACCESSIBILITY_GUIDE.md),
[`_table_accessibility_guide.md`](../../templates/_components/_table_accessibility_guide.md).

Design source and tokens: [`../design_system/DESIGN_SYSTEM.md`](../design_system/DESIGN_SYSTEM.md),
migration mapping: [`../design_system/AURORA_v4_FULL_MIGRATION_PLAN.md`](../design_system/AURORA_v4_FULL_MIGRATION_PLAN.md),
older overview: [`../STYLE_GUIDE.md`](../STYLE_GUIDE.md).

## Before you write markup

1. Look for an existing component: `ls templates/_components/` and the table in `CLAUDE.md`. Do not add a second one.
2. Every `|trans` names its domain (`|trans({}, 'risk')`), see "Translation Domains" in `CLAUDE.md`.
3. Colours only as tokens (`var(--primary-strong)`), never hex. Stylelint bans hex in colour properties, see
   [`../STYLE_GUIDE.md`](../STYLE_GUIDE.md#stylelint-rule--hex-color-ban).
4. Run the gates for your tier: `python3 scripts/quality/run_gates.py --tier 1` and `php bin/console lint:twig templates/`.
   Gate 62 (`check_aurora_legacy_markup.py`) rejects Bootstrap `btn btn-*`, `badge bg-*`, `alert alert-*`, `<table class="table">`,
   `.progress-bar` and Bootstrap modals in new templates.

## Bootstrap markup to Aurora

| Do not write | Write |
|---|---|
| `btn btn-primary` | `_cyber_button` macro (`fa-cyber-btn fa-cyber-btn--primary`) |
| `badge bg-success` | `_badge.html.twig` or `fa-status-pill fa-status-pill--success` |
| `alert alert-warning` | `_fa_alert.render({ variant: 'warning', ... })` |
| `<table class="table">` | `_fa_table.html.twig` |
| `.progress > .progress-bar` | `_fa_progress.html.twig` |
| Bootstrap modal, `new bootstrap.Modal()` | `_fa_modal.html.twig` + `fa-modal-dispatcher` |
| `alert()`, `confirm()`, `prompt()` | `faToast` / `faConfirm` / `faPrompt` (`assets/js/fa-alerts.js`) or `ui-actions#confirm` |
| `onclick="..."`, inline `<script>` without nonce | Stimulus `data-action` |
| `{{ d|date('d.m.Y') }}` in text | `{{ d|fa_date }}` |
| `$entity->setStatus('x')` on a lifecycle entity | `LifecycleService::transition()` |
