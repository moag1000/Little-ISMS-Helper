# Data Reuse: Beziehungen zwischen den ISMS-Entitäten

Ziel: Eine Angabe wird einmal erfasst und überall wiederverwendet (Asset, Risiko, Control,
Vorfall, Schulung, Prozess, Anforderung). Diese Seite zeigt, welche Beziehungen es gibt und wo
sie im Code liegen. Sie ersetzt die frühere Lückenanalyse: alle damals fehlenden Beziehungen sind
umgesetzt. Die Regel für Listen mit zwei Wegen steht in
[`docs/user-guide/EINE_LISTE.md`](../user-guide/EINE_LISTE.md); die Regeln für neue Felder und
Schreibpfade stehen in [`CLAUDE.md`](../../CLAUDE.md).

## Beziehungen

| Beziehung | Feld (besitzende Seite) | Zweck |
|---|---|---|
| Asset → Risiko | `Risk::$asset` (ManyToOne), `Asset::$risks` | Risiko betrifft ein Asset |
| Asset ↔ Vorfall | `Incident::$affectedAssets` (Tabelle `incident_asset`) | Vorfallhistorie je Asset |
| Asset ↔ Control | `Control::$protectedAssets` (Tabelle `control_asset`), `Asset::$protectingControls` | Schutzmatrix, Abdeckungslücken |
| Asset ↔ Asset | `Asset::$dependsOn` | Schutzbedarfsvererbung (Maximumprinzip) |
| Asset ↔ Prozess | `BusinessProcess::$supportingAssets` | Unterstützende Assets eines Prozesses |
| Risiko ↔ Control | `Control::$risks`, `Risk::$controls` | Eine Liste: Controls hängen am Risiko; ein Behandlungsplan liest und schreibt dieselbe Liste |
| Risiko ↔ Vorfall | `RiskIncidentLink` (`Risk::$incidentLinks`, `Incident::getRiskLinks()`) | Eine Liste: eingetretene Risiken sind Zeilen mit Typ `materialized` / `mitigation_failed` |
| Risiko ↔ Prozess | `BusinessProcess::$identifiedRisks` (Tabelle `business_process_risk`) | Risiken nach Geschäftskritikalität priorisieren |
| Control ↔ Vorfall | `Incident::$relatedControls` / `Control::$incidents` | Vorfall zeigt Control-Versagen |
| Control ↔ Schulung | `Training::$coveredControls` / `Control::$trainings` | Awareness-Nachweis für Personen-Controls |
| Schulung ↔ Anforderung | `Training::$complianceRequirements` (Tabelle `training_compliance_requirement`) | Schulungsnachweise für DORA, TISAX u. a. |
| Control ↔ Anforderung | Mapping- und Erfüllungs-Zeilen | Erfüllungsgrad kommt nur aus `FulfillmentDerivationService` |
| Vorfall ↔ Prozess | `Incident::$affectedBusinessProcesses` | Auswirkung auf Prozesse |
| Audit → Assets / Framework | `InternalAudit::$scopedAssets`, Scope-Typ `compliance_framework` | Audit-Umfang |

Feldnamen gegen den Code prüfen, bevor man sich darauf stützt:
`grep -n "ManyToMany\|ManyToOne" src/Entity/<Entity>.php`.

## Daraus abgeleitete Auswertungen

- Asset-Risikoprofil: Risiken, Vorfälle und Control-Abdeckung je Asset.
- Control-Wirksamkeit: Vorfälle vor und nach Umsetzung eines Controls.
- Schulungsabdeckung: welche Controls und Anforderungen Schulungen belegen.
- Prozessrisiko: BIA (RTO/RPO) zusammen mit Risiken und Vorfällen.
- Erfüllungsgrad einer Anforderung: aus Controls, Mappings, Reifegrad und Datenprüfungen
  (`docs/user-guide/ERFUELLUNG_AUS_DATEN.md`).

## Neue Beziehung hinzufügen

1. Prüfen, ob es die Beziehung schon gibt (Tabelle oben, `src/Entity/`). Keine zweite Liste für dasselbe.
2. Einen Schreiber festlegen und drei Fragen beantworten: wer setzt das Feld, wer liest es, was passiert, wenn es fehlt.
3. Backup-Abdeckung prüfen (`check_backup_entity_coverage.py`) und Migration schreiben
   ([`migrations/README.md`](../../migrations/README.md)).
