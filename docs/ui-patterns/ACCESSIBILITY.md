# Accessibility

The enforced rules are in [`CLAUDE.md`](../../CLAUDE.md) ("Accessibility (Gate 103, W11)" and "Display conventions"). Form
details: [`_FORM_ACCESSIBILITY_GUIDE.md`](../../templates/_components/_FORM_ACCESSIBILITY_GUIDE.md); tables:
[`_table_accessibility_guide.md`](../../templates/_components/_table_accessibility_guide.md). Target is WCAG 2.2 AA. Overview: [README](README.md).

## What the gate checks

`python3 scripts/quality/check_a11y_static.py` and `check_token_contrast.py` (Gate 103, run by
`python3 scripts/quality/run_gates.py --tier 1`):

- every `<th>` has `scope`
- every `<canvas>` has `role="img"` and `aria-label` (chart controller: `data-chart-label-value`)
- icon-only buttons and links have `aria-label`
- `role="banner"` only in base layouts
- click handlers on non-interactive elements need `role="button"`, `tabindex="0"` and Enter/Space handling
  (`keydown.enter->...`); better use a real `<button>`
- text tokens reach 4.5:1 on every surface in light and dark, `--input-border` 3:1. Text uses
  `--primary-strong` and `--warning-text`, not the display tokens `--primary` / `--warning`.

## Patterns

```twig
{# icon-only button #}
{% import '_components/_cyber_button.html.twig' as btn %}
{{ btn.render('', { variant: 'ghost', icon: 'ui-edit', attrs: { 'aria-label': 'common.edit'|trans({}, 'messages') } }) }}

{# decorative icon next to text #}
<i class="fa-icon fa-icon--ui-check" aria-hidden="true"></i>

{# message with live region: use the component, it sets role="alert" #}
{% import '_components/_fa_alert.html.twig' as _fa_alert %}
{{ _fa_alert.render({ variant: 'danger', body: 'form.error.generic'|trans({}, 'messages') }) }}
```

- Skip links ("Zum Inhalt", "Zur Navigation") are in `templates/base.html.twig` (`.skip-link`, texts in
  `accessibility.skip_to_*`). Pages use one `<h1>` (the page header's) and no own `<main>`; heading levels do not skip.
- Flash messages are rendered once in `base.html.twig` through `|fa_flash`; toasts via `_fa_toast` / `faToast`.
- Forms: the form theme links help and errors with `aria-describedby`, sets `aria-invalid`, and names compound fields as
  `role="group"`. Do not rebuild that by hand.
- Dialogs: `_fa_modal` sets role, `aria-modal`, focus trap and focus return ([MODAL_PATTERNS](MODAL_PATTERNS.md)).
- Tooltips only on focusable elements (Gate 78). Tabs: `_fa_tabs`. Keyboard: command palette (Ctrl/Cmd+K or P, `/`),
  shortcut sheet (`?`).
- Colour is never the only carrier of meaning; status pills carry a text label.
- Respect `prefers-reduced-motion`; new animations in CSS must have a reduced-motion rule.
- Language: `<html lang>` follows the locale; PDFs use `<html lang="{{ app.locale }}">`.

## Testing

| What | How |
|---|---|
| Static rules, contrast | `python3 scripts/quality/run_gates.py --tier 1` |
| Templates parse | `php bin/console lint:twig templates/` |
| JS tests | `npm run test:js` |
| Browser run with console audit | `npm run e2e`, `npm run audit:console` |
| Manual | keyboard only (Tab order, focus visible, Escape closes), a screen reader, 200 % zoom, light and dark theme |
| Tools | browser dev tools accessibility panel, axe DevTools, Lighthouse accessibility |
