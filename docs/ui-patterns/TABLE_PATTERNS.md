# Table and List Patterns

Header scope, captions, sortable columns and the full checklist:
[`_table_accessibility_guide.md`](../../templates/_components/_table_accessibility_guide.md). Rules for lists
(`fa-list-page`, Gate 73) and dates: [`CLAUDE.md`](../../CLAUDE.md). Overview: [README](README.md).

## Which one

| Need | Use |
|---|---|
| Index page of a record type | `_fa_list_page.html.twig` (filter bar, summary chips, table card, pager, empty state). Gate 73 keeps every `index.html.twig` on it. |
| Table inside a page | `_fa_table.html.twig` (`fa-table`) |
| Old call sites with Bootstrap parameters | `_table.html.twig` still works and renders the same `fa-table` markup; new code embeds `_fa_table` |
| Risk or compliance heat map | `_fa_matrix_table.html.twig` |

`<table class="table">` is rejected by Gate 62.

## fa-table

Render API for simple data, embed API for full control. The header of
`templates/_components/_fa_table.html.twig` shows both; the embed form is:

```twig
{% embed '_components/_fa_table.html.twig' with { stickyHead: true, sortable: true, id: 'asset-list' } %}
    {% import '_components/_status_pill.html.twig' as pill %}
    {% block table_head %}
        <tr>
            <th scope="col" class="fa-table__th fa-table__th--sortable" data-sort-key="name">
                {{ 'field.name'|trans({}, 'field') }}
            </th>
            <th scope="col" class="fa-table__th fa-table__th--actions">
                <span class="visually-hidden">{{ 'common.actions'|trans({}, 'messages') }}</span>
            </th>
        </tr>
    {% endblock %}
    {% block table_body %}
        {% for asset in assets %}
            <tr class="fa-table__row">
                <th scope="row">{{ asset.name }}</th>
                <td>{{ asset.createdAt|fa_date }}</td>
            </tr>
        {% endfor %}
    {% endblock %}
{% endembed %}
```

Notes:

- A macro import outside an `{% embed %}` is not visible inside it. Import again inside the embed block
  (`check_twig_macro_scope.py`, `CLAUDE.md` pitfall 10).
- `sortable: true` attaches the `fa-table-sort` controller. Selection columns: wrap table and
  `_bulk_action_bar.html.twig` in `data-controller="bulk-actions"`. Clickable rows: `row-click` controller.
- Row tones: `fa-table__row--danger`, `--warning`, `--muted`. Modifiers: `fa-table--hover`, `--striped`, `--compact`,
  `--sticky-head`.
- Every `<th>` has `scope` (Gate 103). Icon-only action cells carry `aria-label` or visually-hidden text.
- Dates `|fa_date` / `|fa_datetime`, empty value is `—`.
- Pagination in SQL via `App\Util\ListQuery`; `ListPage::fromRequest()` only for small sets (Gate 101).
- Many columns on a phone: the wrapper scrolls horizontally; do not hide columns.
- Running approvals in rows: `workflow_states(page)` once before the loop.
- Empty list: `_fa_empty_state` or the list skeleton's empty state, text "Keine X vorhanden.".
