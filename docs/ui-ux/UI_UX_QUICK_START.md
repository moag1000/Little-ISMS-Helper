# UI/UX Quick Start

Einstieg in drei Minuten. Regeln: [`CLAUDE.md`](../../CLAUDE.md); Details: [`UI_UX_IMPLEMENTATION.md`](UI_UX_IMPLEMENTATION.md),
[`../ui-patterns/README.md`](../ui-patterns/README.md), [`../STYLE_GUIDE.md`](../STYLE_GUIDE.md).

## Ausprobieren

- Strg/Cmd+K (oder Strg/Cmd+P, oder `/`): Suche und Befehle.
- `?`: Liste der Tastenkürzel. Navigation: `g d` Dashboard, `g a` Assets, `g r` Risiken, `g i` Vorfälle.
- `/dev/design-system` (nur Dev-Umgebung): alle Komponenten mit kopierbarem Code.

## Komponenten nutzen

Alle in `templates/_components/`. Macros werden importiert, Includes mit `with` aufgerufen.

```twig
{% import '_components/_fa_empty_state.html.twig' as _fa_empty_state %}
{{ _fa_empty_state.render({
    mood: 'thinking',
    title: 'asset.empty.title'|trans({}, 'assets'),
    actions: [{ label: 'common.create'|trans({}, 'messages'), variant: 'primary', href: path('app_asset_new', { _locale: app.locale }) }]
}) }}

{% include '_components/_breadcrumb.html.twig' with {
    breadcrumbs: [
        { label: 'Assets', url: path('app_asset_index', { _locale: app.locale }) },
        { label: asset.name }
    ]
} %}
```

Kennzahlen: `kpi('<key>')` mit `_components/_kpi_tile.html.twig`. Buttons, Pills, Alerts, Tabellen, Dialoge:
siehe [`../ui-patterns/README.md`](../ui-patterns/README.md). Vorlage für eine Liste: `templates/risk/index.html.twig`.

## Setup

```bash
composer install && php bin/console importmap:install
symfony serve
```

Nach Änderungen an Templates oder Controllern: `php bin/console cache:clear`.

## Häufige Probleme

- Palette oder Kürzel reagieren nicht: `php bin/console importmap:install`, Cache leeren.
- Styling fehlt: Stylesheet in `templates/_aurora_styles.html.twig` und `assets/styles.css` eintragen
  (`tests/js/styles/stylesheet_wiring.test.js` meldet es).
- Gate meldet Bootstrap-Markup: `python3 scripts/quality/run_gates.py --tier 1`, Ersatz siehe Tabelle in
  [`../ui-patterns/README.md`](../ui-patterns/README.md).
