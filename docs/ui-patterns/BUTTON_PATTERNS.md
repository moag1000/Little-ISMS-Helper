# Button Patterns

Rules for icons on buttons and the other global UI rules: [`CLAUDE.md`](../../CLAUDE.md) ("UI copy",
"Accessibility"). Overview of all patterns: [README](README.md).

## Component

Use the macro in `templates/_components/_cyber_button.html.twig`. It renders `fa-cyber-btn` classes
(`assets/styles/fairy-aurora-components.css`).

```twig
{% import '_components/_cyber_button.html.twig' as btn %}
{{ btn.render('Speichern', { variant: 'primary', icon: 'ui-check' }) }}
{{ btn.link(path('app_asset_index'), 'Zur Übersicht', { variant: 'secondary' }) }}
{{ btn.submit('Absenden', { variant: 'primary' }) }}
```

In real templates the label comes from a translation: `'common.save'|trans({}, 'messages')`.

| Prop | Values |
|---|---|
| `variant` | `primary`, `secondary`, `accent`, `ghost`, `danger` (default `primary`) |
| `size` | `sm`, `md`, `lg` (default `md`) |
| `icon`, `iconAfter` | Aurora icon name (a `bi-` prefix is stripped) |
| `fullWidth`, `disabled`, `loading` | boolean |
| `attrs` | extra HTML attributes as map (`data-action`, `aria-label`, ...) |

Which variant for which action:

| Action | Variant |
|---|---|
| Main action of the page or form (one per view) | `primary` |
| Cancel, back, secondary action | `secondary` or `ghost` |
| Delete, reject, irreversible | `danger` (with a confirm dialog, see [MODAL_PATTERNS](MODAL_PATTERNS.md)) |

## Rules

- Icons only on `primary`, `danger` and icon-only buttons. The macro drops the icon on other variants.
- An icon-only button needs `aria-label` (Gate 103, `check_a11y_static.py`). Pass it in `attrs`.
- No emojis in labels.
- Disabled link: the macro cannot disable an `<a>`; render a `<span aria-disabled="true">` (as `_fa_action_bar` does).
- Confirm before submit: `data-action="submit->ui-actions#confirm"` with `data-ui-actions-message-param`, or a
  `_fa_modal.confirm()` dialog. Never `onclick="return confirm(...)"` and never native `confirm()`.
- Page-level action rows: `_fa_action_bar.html.twig`. Table row actions: icon-only buttons with `aria-label`.
- Bulk actions: `_bulk_action_bar.html.twig` (`.fa-bulk-btn`), see `CLAUDE.md`.

## Existing Bootstrap markup

`btn btn-*` still renders through the CSS bridge in `fairy-aurora-components.css`, but Gate 62 counts it per file
in `scripts/quality/baselines/aurora_legacy_markup.txt`: a file may only go down. Convert it when you touch the file.
