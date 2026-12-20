# UI/UX Implementation Guide

Kurzfassung der übergreifenden UI-Bausteine. Die Regeln stehen in [`CLAUDE.md`](../../CLAUDE.md) (Abschnitte
"Aurora v4 Components", "Display conventions", "UI copy", "Accessibility", "Stimulus wiring"); Muster pro Komponente in
[`../ui-patterns/README.md`](../ui-patterns/README.md), Tokens in [`../STYLE_GUIDE.md`](../STYLE_GUIDE.md). Live-Vorschau
aller Komponenten: `/dev/design-system` (nur Dev-Umgebung). Dieses Dokument war früher ein Bericht über die erste
UI-Welle (2025); Performance-Zahlen, Phasenplanung und Bootstrap-Beispiele sind entfernt.

## Suche und Befehle (Command Palette)

Ein Overlay für Suche und Befehle: `templates/_components/_command_palette.html.twig`, Controller
`assets/controllers/command_palette_controller.js`. Öffnen mit Strg/Cmd+K, Strg/Cmd+P oder `/`; jedes Element mit
`data-command-palette-open` öffnet es ebenfalls. Seitentreffer liefert `App\Service\Search\NavigationSearch` (Texte in der
Domain `search_nav`, `roles` = das Attribut, das der Controller prüft, damit die Suche keine 403-Seiten anbietet).
Befehle nutzen `path()` und sind nach Modul und Rolle gefiltert.

## Tastenkürzel

`assets/controllers/keyboard_shortcuts_controller.js` (Hilfe mit `?`, Schließen mit Escape). Navigation per Folge:
`g d` Dashboard, `g a` Assets, `g r` Risiken, `g i` Vorfälle, `g s` SoA, `g t` Schulungen, `g c` Compliance;
`c` anlegen, `e` bearbeiten. Die Liste im Controller ist maßgeblich; Texte stehen in `translations/ui.{de,en}.yaml`
unter `ui.js.keyboard_shortcuts.*`.

## Meldungen

- Flash Messages werden einmal in `base.html.twig` über `|fa_flash` gerendert; Erfolg und Info erscheinen als Toast
  (`_fa_toast.html.twig`), Warnung, Fehler und Meldungen mit Link bleiben inline. Ein Toast ist ein Partizip
  ("Gespeichert."), kein Satz, kein "!".
- Aus JavaScript: `faToast(message, variant)` aus `assets/js/fa-alerts.js` (oder das Window-Event `fa-toast:show`).
- Rückfragen: `faConfirm()` / `faPrompt()` oder `ui-actions#confirm`, nie `alert()` / `confirm()` / `prompt()`.
  Dialoge: [`../ui-patterns/MODAL_PATTERNS.md`](../ui-patterns/MODAL_PATTERNS.md).

## Bausteine

| Zweck | Datei in `templates/_components/` |
|---|---|
| Seitenkopf | `_fa_page_header.html.twig` |
| Brotkrumen | `_breadcrumb.html.twig` (Link nur über den Schlüssel `url`) |
| Kennzahl | `_kpi_tile.html.twig` per `kpi('<key>')`, `_fa_kpi_card.html.twig` für Board-Kacheln |
| Leerer Zustand | `_fa_empty_state.html.twig` |
| Liste | `_fa_list_page.html.twig` |
| Detailseite | `_fa_status_band`, `_fa_anchor_bar`, `_fa_entity_links`, `_fa_show_history` |
| Aktionsleiste | `_fa_action_bar.html.twig` |
| Verknüpfungen | `_fa_entity_links.html.twig` (Daten aus `EntityLinks`) |

Die vollständige Tabelle mit Props steht in `CLAUDE.md`. Neue Seiten kopieren eine bestehende, z. B.
`templates/risk/index.html.twig`.

## Navigation

Menü, Seitenleiste und Flyouts sind ein System (`_mega_menu.html.twig`, `_nav_bar.html.twig`). Der aktive Bereich kommt
aus dem geordneten `nav_active`-Resolver in `_mega_menu` (Pfadpräfix zu Bereich, spezifisch zuerst). Auf dem Telefon
(< 768 px) gilt derselbe Aufbau mit Touch-Anpassungen in `fairy-aurora-responsive.css`.

## Neue Seite anlegen

1. Vorhandene Komponente wählen (Tabelle oben, `CLAUDE.md`), keine zweite bauen.
2. Texte in `translations/<domain>.{de,en}.yaml`, jedes `|trans` mit Domain.
3. Nur Tokens für Farben, beide Themes ansehen.
4. Kein Inline-Script ohne Nonce, keine `on*=`-Handler: Stimulus `data-action`.
5. Gates: `python3 scripts/quality/run_gates.py --tier 1`, `php bin/console lint:twig templates/`, `npm run test:js`.

## Fehlersuche

- Overlay oder Controller reagiert nicht: `php bin/console importmap:install` und `php bin/console cache:clear`;
  Gate 79 (`check_stimulus_wiring.py`) meldet kaputte Controller-Verdrahtung.
- Styling fehlt: Das Stylesheet muss in `templates/_aurora_styles.html.twig` und in derselben Reihenfolge in
  `assets/styles.css` stehen (`tests/js/styles/stylesheet_wiring.test.js`).
- Kürzel gehen nicht: Fokus in einem Eingabefeld unterdrückt sie absichtlich.
