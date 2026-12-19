# Little ISMS Helper - UI/UX Style Guide

Short entry point. The binding rules are in [`CLAUDE.md`](../CLAUDE.md) ("Aurora v4 Components", "Display conventions",
"UI copy", "Accessibility", "Inline JavaScript & CSP", "Stimulus wiring"). Design reference and tokens:
[`design_system/DESIGN_SYSTEM.md`](design_system/DESIGN_SYSTEM.md). Component preview (dev only): `/dev/design-system`.
Per-component notes: [`ui-patterns/README.md`](ui-patterns/README.md).

Stack: Bootstrap 5.3 with the FairyAurora v4 design system on top, Stimulus + Turbo, Twig. Light and dark theme.

## Principles

- Use an existing component from `templates/_components/` (list in `CLAUDE.md`). Do not build a second one.
- Accessible by default (WCAG 2.2 AA, Gate 103), keyboard operable, touch targets of 44 px on phones.
- Mobile first. Phone navigation and bottom-sheet dialogs are described in `CLAUDE.md` ("Decisions").
- Colours only as tokens. Every component works in light and dark.
- Texts are translated, domain named in every `|trans` (`CLAUDE.md`, "Translation Domains"). Wording rules ("UI copy"):
  toasts are participles ("Gespeichert."), no "!" and no "erfolgreich", empty states "Keine X vorhanden.".
  Use "Organisation" (DE) / "Organization" (EN), never "Mandant" in labels.

## Tokens

Source of truth: `assets/styles/fairy-aurora.css` (light in `:root`, dark in `html[data-theme="dark"]`). The theme
controller (`aurora_mode_controller.js`) sets `data-theme` on `<html>`; write dark rules against `html[data-theme="dark"]`.
Do not hand-edit the snapshot in `docs/design_system/artifact/` (Gate 61 compares it).

| Token | Purpose |
|---|---|
| `--bg`, `--surface`, `--surface-2`, `--surface-3` | page and surface backgrounds |
| `--fg`, `--fg-2`, `--fg-3` | text hierarchy |
| `--border`, `--border-strong`, `--input-border` | borders; form fields use `--input-border` (3:1) |
| `--primary`, `--primary-strong`, `--primary-hover`, `--primary-tint` | brand blue; `--primary` for icons and borders, `--primary-strong` for text and button background |
| `--accent`, `--accent-tint` | accent |
| `--success`, `--warning`, `--danger` (+ `-strong`, `-tint`) | semantic colours; warning text uses `--warning-text` |
| `--z-*` (`--z-modal`, `--z-dropdown`, ...) | z-index stack; values of 6 and above must use a token |
| `--font-sans`, `--font-display`, `--font-mono` | fonts |

Risk bands are never literal 20/12/6; they come from `RiskMatrixThresholds` (Gate 87).

```css
.my-component {
    color: var(--fg);
    background: var(--surface-2);
    border: 1px solid var(--border);
}
html[data-theme="dark"] .my-component { background: var(--surface-3); }
```

## Components in short

| Need | Component |
|---|---|
| Page header | `_fa_page_header.html.twig` (one `<h1>` per page, no own `<main>`) |
| Section, card, KPI tile | `_fa_section`, `_CARD_GUIDE.md`, `_kpi_tile` / `kpi('<key>')` |
| Button | `_cyber_button.html.twig`, see [BUTTON_PATTERNS](ui-patterns/BUTTON_PATTERNS.md) |
| Badge, status | `_status_pill`, `_fa_status_chip`, see [BADGE_PATTERNS](ui-patterns/BADGE_PATTERNS.md) |
| Alert | `_fa_alert.html.twig`; toast: `_fa_toast`, `faToast` |
| Table, list page | `_fa_table`, `_fa_list_page`, see [TABLE_PATTERNS](ui-patterns/TABLE_PATTERNS.md) |
| Form | form theme `form/fa_cyber_input.html.twig`, `_auto_form`, see [FORM_PATTERNS](ui-patterns/FORM_PATTERNS.md) |
| Dialog | `_fa_modal`, `decision_modal()`, see [MODAL_PATTERNS](ui-patterns/MODAL_PATTERNS.md) |
| Empty state | `_fa_empty_state` |
| Breadcrumb | `_breadcrumb.html.twig` (links only through the `url:` key) |

Dates in text: `|fa_date`, `|fa_datetime`, `|fa_time`, `|fa_month` (Gate 77). Flash messages are rendered once in
`base.html.twig` through `|fa_flash`.

## Icons

Aurora icons are CSS masks: `<i class="fa-icon fa-icon--ui-check" aria-hidden="true"></i>`. Sizes: `fa-icon--16`,
`--20`, `--24`, `--32`. Names are checked by Gate 15 (`check_aurora_icon_names.py`); Bootstrap Icons classes `bi bi-*`
are rejected by Gate 16 (part of the Gate 62 entry in `scripts/quality/gates.yaml`). Decorative icons get
`aria-hidden="true"`, icon-only buttons an `aria-label`. Icons on buttons only for primary, danger and icon-only.

## Headings

One `<h1>` per page (the page header's), then `h2`, `h3` without skipping a level. Page subtitles say what the user
decides on the page, or are omitted.

## Dark mode check

- No hex colours, no `bg-*` / `text-white` on `.card` or `.card-header` (they are ignored, see `CLAUDE.md` pitfall 11).
- Bootstrap utilities that need `--bs-*-rgb` companions work only if both exist in light and dark (pitfall 8).
- Hover, focus, borders and shadows are visible in both themes; toggle the theme in the header and look.

## Stylelint rule - hex colour ban

`.stylelintrc.js` (`declaration-property-value-disallowed-list`) rejects raw hex in `color`, `background`,
`background-color`, `border*`, `box-shadow`, `outline*`, `text-shadow`, `fill`, `stroke`, `caret-color`. It also rejects
a `z-index` of 6 or more that is not a token. `var(--x)`, `rgba()` and custom-property definitions are allowed.

```bash
npm run stylelint        # runs: stylelint 'assets/styles/**/*.css'
```

Ignored files (see `ignoreFiles` in `.stylelintrc.js`): `fairy-aurora.css` (token source), `fairy-aurora-print.css`,
`policy-doc.css` (dompdf cannot resolve custom properties), `admin-panel.css`, `alva.css` (SVG brand fills),
`bootstrap*.css` (vendor), compiled output (`public/**`, `var/**`).

A justified single exception:

```css
/* stylelint-disable-next-line declaration-property-value-disallowed-list */
fill: #e2e8f0;
```

## Checklist for a new UI

1. Existing component used? 2. Tokens only, both themes? 3. Translations DE + EN with domain? 4. Labels, `scope`, `aria-label`?
5. `python3 scripts/quality/run_gates.py --tier 1` and `php bin/console lint:twig templates/` green?
