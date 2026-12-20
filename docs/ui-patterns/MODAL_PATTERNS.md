# Modal and Confirmation Patterns

Overview: [README](README.md). Rules for decision dialogs ("Decisions") and CSP ("Inline JavaScript & CSP"):
[`CLAUDE.md`](../../CLAUDE.md).

## Which one

| Need | Use |
|---|---|
| Confirm a destructive or approving action | `_fa_modal.confirm()` |
| Preferences, toggles, small settings | `_fa_modal.settings()` |
| Linear multi-step flow | `_fa_modal.wizard()` (`_fa_modal_wizard.html.twig`, Stimulus `modal-wizard`) |
| Approve / reject a workflow step, four-eyes request, risk acceptance | `decision_modal()` from `templates/_macros/workflow.html.twig` |
| Quick question from JavaScript | `faConfirm(message, options)` / `faPrompt()` from `assets/js/fa-alerts.js` |
| Confirm a link or form submit without own markup | `data-action="submit->ui-actions#confirm"` (or `click->`) with `data-ui-actions-message-param` |
| Side sheet with a form or details | `fa-drawer` (`CLAUDE.md`, "Stimulus wiring") |
| Bulk delete | `BulkActionTrait::handleBulkDelete()` + `_bulk_delete_confirmation.html.twig` |

Do not use Bootstrap modal markup, `data-bs-toggle="modal"`, `new bootstrap.Modal()` or native
`alert()` / `confirm()` / `prompt()` (Gate 62, house rule). Bootstrap is not needed for any dialog.

## Confirm dialog

The macro header in `templates/_components/_fa_modal.html.twig` lists every prop. Typical delete dialog:

```twig
{% import '_components/_fa_modal.html.twig' as _fa_modal %}

{{ _fa_modal.confirm({
    id: 'delete-risk-' ~ risk.id,
    title: 'risk.delete.title'|trans({}, 'risk'),
    message: 'risk.delete.message'|trans({}, 'risk'),
    tone: 'danger',
    confirmLabel: 'common.delete'|trans({}, 'messages'),
    formAction: path('app_risk_delete', { id: risk.id, _locale: app.locale }),
    formCsrfToken: csrf_token('risk_delete_' ~ risk.id),
}) }}

<button type="button" class="fa-cyber-btn fa-cyber-btn--danger fa-cyber-btn--md"
        data-action="fa-modal-dispatcher#open" data-fa-modal-id="delete-risk-{{ risk.id }}">
    {{ 'common.delete'|trans({}, 'messages') }}
</button>
```

- `tone`: `neutral`, `danger`, `warning`, `success`. `typeToConfirm` and `cooldownSeconds` attach the `fa-confirm` controller.
- The CSRF token must match the action's `#[IsCsrfTokenValid]` id; per-entity ids need the same id on both sides.
- The shell sets `role="alertdialog"`, `aria-modal`, `aria-labelledby`, focus trap, Escape and backdrop close.
- Include locale in generated links (`_locale`), see `CLAUDE.md`, "Routes".

## Opening from JavaScript

```js
document.dispatchEvent(new CustomEvent('fa-modal:request-open', { detail: { id: 'delete-risk-12' } }));
```

This replaces `new bootstrap.Modal(el).show()`. Controllers: `fa-modal`, `fa-modal-dispatcher`, `fa-confirm`
(`assets/controllers/`). Texts in JS go through `faT('<controller>.<key>')`, never hard-coded
(`CLAUDE.md`, "JavaScript texts").

## Phones

Below 576 px `fa-modal.css` turns confirm and settings dialogs into a bottom sheet (full-width 44 px buttons, 16 px inputs).

## Checklist

- Title is the first heading and referenced by `aria-labelledby`.
- Focus returns to the opener after close (the shell does it; do not re-implement).
- Destructive primary action is `danger`, the cancel button is the safe default.
- No inline `<script>`; if one is unavoidable it carries `nonce="{{ csp_nonce() }}"`.
- Texts are translated with an explicit domain.
