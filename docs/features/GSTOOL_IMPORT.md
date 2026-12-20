# GSTOOL XML Import

Migrationspfad für Organisationen mit historischen GSTOOL-XML-Exports aus älteren BSI-IT-Grundschutz-Audits. GSTOOL wurde 2018 abgekündigt; XML-Exports liegen aber in vielen Organisationen noch vor und enthalten Strukturanalyse, Schutzbedarfsfeststellung, Modellierung und Basis-Sicherheitscheck — Daten, die nicht verloren gehen sollen.

## Zielsetzung

GSTOOL-Inhalte so in das Tool-Datenmodell überführen, dass die Daten **direkt im aktuellen BSI-IT-Grundschutz-Kompendium (2023+)** weiterverwendet werden können — ohne dass Anwender:innen die Strukturanalyse manuell neu erfassen müssen.

Voraussetzung: Modul `bsi_grundschutz`.

**Der Import ist explizit kein 1:1-Spiegel des Alt-Formats**, sondern eine **Übersetzung in die aktuelle Datenstruktur**:
- Alt-Bausteine (B 1.x, B 2.x, B 3.x …) → neue Kompendium-IDs (ISMS.x, ORP.x, CON.x, OPS.x, DER.x, APP.x, SYS.x, IND.x, NET.x, INF.x)
- Schutzbedarfskategorien GSTOOL → BSI 200-2 Standard-Skala
- Modellierungsbeziehungen → `Asset.dependsOn` (Schutzbedarfsvererbung)
- Maßnahmen-Umsetzungsstatus → Tool-Status (`implemented`, `partially_implemented`, `not_implemented`, `not_applicable`), derzeit nur als Vorschlag im Import-Protokoll

## Phasen-Plan

| Phase | Inhalt | Format-Übersetzung | Status |
|---|---|---|---|
| **Phase 1** | Zielobjekte → `Asset` mit Schutzbedarf C/I/A | Skala-Normalisierung (4-stufig BSI → 5-stufig Tool) | ✅ shipped |
| **Phase 2** | Modellierungs-Hierarchie | `<abhaengigkeit>` → `Asset.dependsOn` (BSI 3.6 Maximumprinzip greift) | ✅ shipped |
| **Phase 3** | Bausteine-Zuordnung | Alt-Baustein-IDs → Kompendium-2023-IDs via 91 kuratierten Einträgen (`fixtures/migrations/gstool-to-kompendium-2023.yaml`); Import-Protokoll statt Auto-Link | ✅ shipped |
| **Phase 4** | Maßnahmen + Umsetzungsstatus | Alt-M-IDs + ja/teilweise/nein/entbehrlich → Tool-Status im Import-Protokoll | ✅ shipped |
| **Phase 5** | Risikoanalyse | BSI-200-3 Eintrittshäufigkeit + Schadenshöhe + Risikobehandlung → Risk-Score + Strategie im Import-Protokoll | ✅ shipped |
| **UI** | Admin-Seite | Upload + Vorschau + Import unter `/admin/import/gstool` | ✅ shipped |
| **Phase 6** (offen) | Entity-Auto-Creation | ComplianceRequirement-Link + Control-Entity + Risk-Entity tatsächlich erzeugen statt nur Protokoll | offen — Review-Pflicht macht das aktuell zu einem manuellen Schritt |

## Bedienung im Browser

1. **Administration** > Admin-Hub > Gruppe **Integrationen** > Karte **GSTool-Import** (`/admin/import/gstool`). Voraussetzung: Rolle Administrator der Organisation, Modul `bsi_grundschutz`, eine aktive Organisation.
2. Datei **GSTOOL-XML-Datei (Schema gstool_xml_v1)** wählen. Echte GSTOOL-Exports vorher transformieren (siehe unten).
3. Zuerst mit **Vorschau (kein Schreiben in die Datenbank)** prüfen. Die Vorschau zeigt je Zeile neu, Update oder Fehler und hat die Tabs **Zielobjekte → Assets**, **Bausteine**, **Maßnahmen** und **Risikoanalyse**. Sie schreibt nichts und legt keine Import-Session an.
4. Häkchen entfernen und **Importieren** wählen. Das Ergebnis erscheint als "Import abgeschlossen" mit der Summe neu / aktualisiert / Fehler.

Importiert werden Assets (Zielobjekte) und Asset-Abhängigkeiten. Bausteine, Maßnahmen und Risikoanalyse werden nur ausgewertet und als Zeilen der Import-Session protokolliert. Control-, Anforderungs- oder Risiko-Datensätze entstehen daraus nicht (Phase 6, offen); die Zuordnung prüft und legt der Compliance-Manager von Hand an.

## Eingabe-Format (v1)

Pragmatisches XML-Schema (`gstool_xml_v1`) für die Implementierung. Echte GSTOOL-XML-Exports werden vorab mit `php bin/console app:transform-gstool-xml --in=export.xml --out=v1.xml` in dieses Schema transformiert (benötigt PHP-Erweiterung `xsl`; Stylesheet `tools/gstool-export-to-v1.xslt`, bei abweichenden Feldnamen mit `--xslt=` überschreibbar). Vorteil dieses Zwischenformats: Tests werden lesbar, Sample-Files sind klein, Schema-Änderungen am Tool brechen nicht das Import-Verhalten.

```xml
<?xml version="1.0" encoding="UTF-8"?>
<gstool-export version="1.0">
  <metadata>
    <created>2024-01-15</created>
    <bsi-version>2023</bsi-version>
    <tenant-hint>example-gmbh</tenant-hint>
  </metadata>
  <zielobjekte>
    <zielobjekt id="ZO-001" type="IT-System">
      <name>Webserver-Production</name>
      <kurzbeschreibung>Hauptwebserver für Kundenportal</kurzbeschreibung>
      <verantwortlich>IT-Abteilung</verantwortlich>
      <standort>RZ-Nord</standort>
      <schutzbedarf>
        <vertraulichkeit>hoch</vertraulichkeit>
        <integritaet>sehr hoch</integritaet>
        <verfuegbarkeit>hoch</verfuegbarkeit>
      </schutzbedarf>
    </zielobjekt>
  </zielobjekte>
</gstool-export>
```

`<verantwortlich>` wird zum Eigentümer des Assets: der passende Benutzer der
Organisation (E-Mail oder Name), sonst die Person dieses Namens, sonst eine neue
Person (Personen-Verzeichnis).

### Schutzbedarf-Mapping (BSI 200-2 4-stufig → Tool 5-stufige Skala)

GSTOOL nutzt 3-stufig (oft 4-stufig erweitert), BSI 200-2 4-stufig. Tool intern 1–5. Mapping ist verlustfrei in eine Richtung:

| GSTOOL-Wert | BSI 200-2 | Tool-CIA-Score |
|---|---|---|
| `niedrig` / `gering` | normal | 1 |
| `normal` | normal | 2 |
| `hoch` | hoch | 4 |
| `sehr hoch` / `sehrhoch` | sehr hoch | 5 |

Wert 3 wird im Import nicht vergeben (Sprung 2 → 4 entspricht BSI-Vier-Stufigkeit). Organisationen können nach dem Import auf Wert 3 umstufen, wenn die internere 5-Stufen-Logik genutzt werden soll.

### Asset-Type-Mapping (GSTOOL Schichten → Asset.assetType)

| GSTOOL `type` (häufige Werte) | BSI-Schicht 2023 | `Asset.assetType` |
|---|---|---|
| `IT-System` / `Server` / `Client` | SYS | `it_system` |
| `Anwendung` / `Software` / `Geschäftsanwendung` | APP | `application` |
| `Raum` / `Gebäude` | INF | `physical_facility` |
| `Netz` / `Netzwerk` / `Kommunikationsnetz` | NET | `network` |
| `Mitarbeiter` / `Personal` / `Rolle` | ORP | `personnel` |
| `Information` / `Datenobjekt` | CON | `information` |
| `Geschäftsprozess` | n/a | `business_process` |
| sonst | — | `other` |

Die Schicht wird nicht am Asset gespeichert; die Baustein-Zuordnung läuft über die Baustein-Einträge der XML-Datei.

## Migration-Tabelle Alt-Bausteine → Kompendium 2023 (Phase 3)

Die Migration ist nicht 1:1 — viele Alt-Bausteine sind in 2 oder mehr Kompendium-Bausteine aufgeteilt worden. Daten-Strategie:

- **Eindeutige Migration**: direkter Map (z.B. `B 3.101` → `SYS.1.1`)
- **Aufgespaltene Migration**: Standardziel + Hinweis (`note` in der Tabelle), das der Compliance-Manager prüft
- **Zusammengeführte Migration**: der neue Baustein deckt mehr ab als der alte (Status `merged`)
- **Entfallene Bausteine** (`removed`) und ins BCM verlagerte (`bcm`): im Protokoll vermerkt, kein Ziel

Mapping-Tabelle wird als YAML in `fixtures/migrations/gstool-to-kompendium-2023.yaml` gepflegt (Status `direct`, `split`, `merged`, `removed`, `bcm`).

## API

### CLI

```bash
php bin/console app:transform-gstool-xml --in=original.xml --out=export-v1.xml
php bin/console app:import-gstool-xml --tenant=<id|slug> --file=/absolute/path/export-v1.xml [--dry-run]
```

### Service

```php
$importer = $container->get(App\Service\Import\GstoolXmlImporter::class);

$preview = $importer->analyse('/path/to/export.xml', $tenant);
// $preview['rows'] = preview rows mit "wäre-neu" / "wäre-update"
// $preview['summary'] = ['new' => 12, 'update' => 3, 'error' => 0]
// $preview['header_error'] = null oder Schema-Validierungsmeldung

$result = $importer->apply('/path/to/export.xml', $tenant);
// schreibt in die DB; legt ImportSession + ImportRowEvents an (nach Bedarf mit Benutzer und Dateiname)
```

## Sicherheits-Aspekte

- **XML External Entity (XXE)**: die Datei wird selbst gelesen und mit `LIBXML_NONET` geparst, es wird nichts nachgeladen; Upload zusätzlich durch `FileUploadSecurityService` geprüft
- **Organisations-Scoping**: Der Import läuft immer in die aktive Organisation, ein Organisationsfeld gibt es im Formular nicht
- **Idempotenz**: Asset-Match über Organisation und Name — wiederholter Import aktualisiert statt dupliziert
- **Audit-Trail**: Import-Session in `ImportSession` festgehalten, jede Zeile als `ImportRowEvent` mit Vorher-/Nachher-Stand
- **Aufwands-Pfad**: Phase-Migration ist explizit dokumentiert; kein "Black-Box-Import"

## Was noch offen ist

- **Phase 6**: aus Bausteinen, Maßnahmen und Risikoanalyse tatsächlich Anforderungs-Verknüpfungen, Controls und Risiken erzeugen. Heute nur Vorschau und Protokoll.
