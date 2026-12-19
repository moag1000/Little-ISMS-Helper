# Form Patterns

Accessibility details (labels, `aria-describedby`, errors, WCAG 2.2): [`_FORM_ACCESSIBILITY_GUIDE.md`](../../templates/_components/_FORM_ACCESSIBILITY_GUIDE.md).
Form rules (sections, owner fields, derived fields, unsaved guard): [`CLAUDE.md`](../../CLAUDE.md) ("SectionPolicy", "Forms (UI wave F)",
"Security Checklist"). Overview: [README](README.md).

## How a field is rendered

`config/packages/twig.yaml` sets the global form theme `form/fa_cyber_input.html.twig` (plus the JSON builder theme). So
`{{ form_row(form.name) }}` already produces the Aurora frame, label, help text, error list, `aria-describedby`
and `aria-invalid`. No wrapper is needed.

`_components/_form_field.html.twig` is a thin layer over `form_row()` for legacy call sites (`label_key`, `help_key`,
`tooltip_key`, `translation_domain`, `automatic`, and `drawer_key` for long help in a `fa-drawer`). Prefer plain
`form_row()` in new templates.

## Whole forms

| Case | Use |
|---|---|
| Normal create/edit page | `_components/_auto_form.html.twig`. It groups fields by the FormType's section map. |
| More than 6 fields or regulatory fields | FormType implements `App\Form\SectionMapInterface` (`getSectionMap()`); Gate 59 checks it. Labels: `form.section.<key>` in `messages`. |
| 15+ fields | `_fa_form_layout.html.twig` (outline rail), `_auto_form` switches on its own from 25 visible fields. |
| 3 to 6 equal groups (settings) | `_fa_tabs.html.twig` |
| Admin settings grid | `_fa_settings_table.html.twig` |
| Condition rules | `_fa_condition_builder.html.twig` |
| JSON column | `JsonBuilderType`, never a raw textarea |
| Choose a user | `OwnerUserType` (never `EntityType` + `User::class`); entity FK carries `#[SameTenantOwner]` |
| Choose a person | `_fa_person_picker.html.twig` / `_fa_owner_picker.html.twig` |

Example skeleton:

```twig
{{ form_start(form) }}
    {{ form_row(form.title) }}
    {{ form_row(form.description) }}
    <button type="submit" class="fa-cyber-btn fa-cyber-btn--primary fa-cyber-btn--md">
        {{ 'common.save'|trans({}, 'messages') }}
    </button>
{{ form_end(form) }}
```

Symfony forms carry the CSRF token themselves. The `unsaved-changes` controller on `<body>` guards every POST form
(opt out with `data-unsaved-guard="off"`). A plain native form with `required` fields needs `novalidate` plus a
JS guard, otherwise an off-screen invalid field blocks the submit silently.

## Rules

- Labels, help and placeholders come from the FormType (`label`, `help`, `translation_domain`); no hard-coded text.
- Validation messages live in `translations/validators.{de,en}.yaml`; constraints sit on the entity or in the FormType.
- Help text only when it adds a norm reference, an example, a consequence or a default (Gate 71).
- Required fields: Symfony marks them from the constraint; do not add `*` by hand.
- Fields of an optional compliance module are added only when the module is active (`ModuleAwareFormTrait::isModuleActive()`,
  Gate 11).
- Write rules (`#[CreateOnly]`, `#[ManagerOrResponsibleField]`, `#[ApiReadOnlyEvidence]`) sit on the entity, not in the
  FormType; the form extension disables the fields. Values the tool derives use `DerivedField::readOnlyWhen()`.
- Context prefill for `/new`: `?fromAsset=`, `?fromRisk=` and the other parameters in `App\Service\Prefill\RecordPrefill`.
- Dates from request input: `App\Util\InputDate::parse()`.
- Delete buttons in an edit form open a confirm dialog, see [MODAL_PATTERNS](MODAL_PATTERNS.md).
