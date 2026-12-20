# Activity-Feed — Benutzerhandbuch

Der Activity-Feed zeigt die letzten Ereignisse der eigenen Organisation in zeitlicher
Reihenfolge, neueste zuerst.

## Zugriff

Seitenleiste, oben: **Aktivität** (`/de/activity-feed` bzw. `/en/activity-feed`), für jede angemeldete Person
(`ROLE_USER`). Die Seite zeigt höchstens 50 Einträge.

## Datenquellen

| Quelle | Inhalt | Wer sieht es |
|---|---|---|
| **Audit-Log** | die letzten Einträge (Aktion, Objekttyp, Beschreibung, Person) | nur Admins (`ROLE_ADMIN`), wie die Audit-Log-Seite |
| **Workflows** | laufende Freigabe-Workflows (höchstens 25) | wer den jeweiligen Durchlauf öffnen darf; Durchläufe abgeschalteter Module erscheinen nicht |
| **Dokumente** | zuletzt geänderte Dokumente (15) | alle |
| **Risiken** | zuletzt geänderte Risiken (15) | alle |

Jeder Eintrag zeigt Zeitpunkt, Person (oder „—“), Titel und, wo vorhanden, den Link zum Datensatz.
Audit-Log-Einträge haben keinen Link; die Einzelheiten stehen im Admin-Hub unter **Audit & Compliance > Audit-Log**
(`/admin/audit-log`).

## Filter

Die Schalter **Alle Events** und **Nur Compliance** über der Liste setzen `?scope=`. `?scope=compliance` zeigt nur compliance-relevante Ereignisse (Audit-Log-Einträge zu Compliance-Objekten,
Dokument-Freigabe-Workflows, Dokumente; keine Risiken). Ohne Parameter oder mit `?scope=all` erscheinen alle
Quellen. Andere Werte gelten als `all`.

## Widget

`_components/_activity_feed_widget.html.twig` rendert die Liste (`items`, `max` (Vorgabe 25),
`showHeader`, `compact`). Das Haupt-Dashboard zeigt die letzten Aktivitäten über
`_components/_activity_feed.html.twig`.

## Audit-Log

Der Feed ist eine Leseschicht. Nachweis und Manipulationsschutz liefert das Audit-Log (HMAC-Kette, Prüfung
mit `app:audit-log:verify`, Aufbewahrung `app:audit-log:cleanup`), siehe `docs/setup/AUDIT_LOGGING.md`.

## Verwandte Dokumente

- `docs/user-guide/MEIN_TAG.md` — was auf mich wartet
- `docs/user-guide/PERSONA_DASHBOARDS.md` — Dashboards
