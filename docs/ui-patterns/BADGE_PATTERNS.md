# Badge and Status Pill Patterns

Component reference with the Bootstrap bridge table and the severity mapping:
[`_BADGE_GUIDE.md`](../../templates/_components/_BADGE_GUIDE.md). Tone rules ("Display conventions"): [`CLAUDE.md`](../../CLAUDE.md).
Overview: [README](README.md).

## One tone per value

A badge is an Aurora status pill: `fa-status-pill fa-status-pill--<tone>`. Tones: `primary`, `accent`, `success`,
`warning`, `danger`, `neutral` (no `info`, no `secondary`). Do not write `badge bg-*` (Gate 62) and do not pick
the tone by hand in the template. Tone tables live only in `App\Twig\StatusVocabulary`:

| Value is a | Get the tone from |
|---|---|
| Status without lifecycle (workflow instance, consent, import row, compliance result) | `status_tone(vocabulary, x)` from `_components/_status_vocabulary.html.twig` |
| Lifecycle status of an entity | `_fa_status_chip.html.twig` (tone = `metadata.tone` of the workflow place) |
| Severity, criticality, priority | `pill_tone_severity()` |
| A stored Bootstrap colour name | `pill_tone_bs()` |
| Flash message | `flash_tone()` |

Inline tone chains such as `x == 'open' ? 'danger' : ...` are rejected (rule `ternary-tone`).

## Components

```twig
{# generic pill #}
{% import '_components/_status_pill.html.twig' as pill %}
{{ pill.render('status.active'|trans({}, 'risk'), 'success', { size: 'sm' }) }}

{# lifecycle entity #}
{% import '_components/_fa_status_chip.html.twig' as _fa_status_chip %}
{{ _fa_status_chip.render({ entity_class: 'App\\Entity\\Document', status_key: document.status }) }}

{# severity via the badge include #}
{% include '_components/_badge.html.twig' with {
    variant: 'severity',
    severity: incident.severity,
    content: ('severity.' ~ incident.severity)|trans({}, 'incident')
} %}
```

Entity type markers (risk, control, audit, ...): `_fa_entity_badge.html.twig`.
Status pills use primary, accent, success, warning, danger or neutral only.

## Rules

- Meaning must not depend on colour alone: the pill carries a text label.
- Text and tint colours come from tokens (`--warning-text`, `--primary-strong`), never hex. Contrast is checked by
  Gate 103 (`check_token_contrast.py`).
- Tooltips only on focusable elements (Gate 78); a non-focusable pill uses text, not `title`, for important information.
- Counts in a pill: `size: 'sm'`, tone `accent` or `neutral`.
- Pills inside buttons or tables: no extra margin utilities beyond `class: 'ms-2'`.
