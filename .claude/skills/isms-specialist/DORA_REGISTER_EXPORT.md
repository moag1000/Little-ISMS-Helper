# DORA-Informationsregister: Export und Einreichung

Stand 2026-12-26. Jede Aussage nennt Fundstelle und Ausgabe. **P** = Primärquelle am Dokument gelesen,
**B** = Unterlage der Aufsicht (EBA, nationale Behörde), **S** = Sekundärquelle, nicht als geprüft ausgeben.
Dateien unter `docs/compliance/rechtstexte/` liegen im Repository; EBA-Unterlagen liegen nicht darin
(Bedingung der EBA: Wiedergabe mit Quellenangabe; ins Repository kommen nur die Listen unter `config/dora_roi/`).

## Stichtag und Fristen

- Stichtag ist der **31.12. des Vorjahres**; die Behörden melden die Register jährlich bis 31.03. an die ESAs.
  Erste Erhebung 2025: Stichtag 31.03.2025. **P**: Beschluss ESA 2024/22, Art. 4 und 5,
  `DORA_ESAs_Beschluss_2024-22_Meldung_Informationsregister_EN.pdf`.
- Einreichung beim Institut an die Aufsicht: jährliches Fenster, das die Behörde jeweils nennt. 2026 bei der BaFin
  9. bis 30. März (BaFin-FAQ vom 04.02.2026, **S**, nicht am Original geprüft); niederländische Aufsicht: Stichtag
  „31 December 2025“, Abgabe bis 20.03.2026 (DNB-Mitteilung, **B**). Das Fenster ist **nicht** der 31.12.
- Im Code: `DoraRoiReferenceDate` (ein Ort für den Stichtag), `DoraRoiExportDueRule` (Hinweis erst ab Jahreswechsel).

## Vorlagen (P)

Durchführungsverordnung (EU) 2024/2956, `DORA_DVO_2024-2956_ITS_Informationsregister_DE.pdf`: Art. 3 Vorlagen
nutzen, Art. 4 Tabellen mit festen Spalten, Art. 5 Inhalt, Art. 6 Konsolidierung. Vorlagen **B_01.01** (Institut),
**B_01.02** (Unternehmen im Umfang), **B_01.03** (Zweigstellen), **B_02.01** (Verträge allgemein),
**B_02.02** (Verträge im Einzelnen), **B_02.03** (konzerninterne Verträge), **B_03.01 bis B_03.03**,
**B_04.01**, **B_05.01** (IKT-Drittdienstleister), **B_05.02** (Lieferkette), **B_06.01** (Funktionen),
**B_07.01** (Bewertung), **B_99.01** (Definitionen). Spaltencodes und Schlüssel: das PDF, nicht das Gedächtnis.

## Paketaufbau (B, EBA „Preparing .csv and .zip files for reporting (DORA module in release 4.0)“)

- Dateiname `<LEI>.<IND|CON>_<Land>_<Modul><Version>_DORA_<Stichtag>_<yyyymmddHHMMSSmmm>.zip`, im Export `DORA010100`.
- Im ZIP ein Wurzelordner gleichen Namens mit `META-INF/reportPackage.json` und `reports/` (`report.json` mit
  `extends` auf `…/fws/dora/4.0/mod/dora.json`, `parameters.csv` mit `name,value`: `entityID=rs:<LEI>.IND`, `refPeriod`
  als `yyyy-mm-dd`, `baseCurrency`, `decimalsInteger`, `decimalsMonetary`; `FilingIndicators.csv`; je Vorlage `b_xx.xx.csv`).
- Spaltenköpfe `c0010` …; Werte aus Auswahllisten mit Präfix `eba_` (z. B. `eba_GA:DE`); Datum `yyyy-mm-dd`; Beträge in Einheiten.
- Der Export ist `DoraRoiCsvExporter`; ein Weg, keine zweite Fassung.

## Ablehnungsklassen (B, CSSF-Leitfaden zu den ESA-Fehlermeldungen, Stand 25.12.2026 gelesen)

Fehler (Paket abgelehnt): Ordnername ungleich ZIP-Name, fehlende `reports`/`META-INF`, Nicht-UTF-8, falscher Kopf in
`FilingIndicators.csv` oder doppelte/ungültige Einträge, **jede Zeile in `FilingIndicators.csv` muss `true` sein**
(auch für leere Vorlagen), `entityID`/`refPeriod` passen nicht zum Dateinamen, falsche Spaltenköpfe oder -zahl,
**leere Schlüsselfelder**, Fremdschlüsselverstöße zwischen Vorlagen. Warnungen: Datumsformat, Auswahlwert nicht aus
der Liste, doppelte Schlüssel, ungültige LEI nach GLEIF, Geschäftsregeln `v88xx`. Im Test: `DoraRoiCsvExporterTest`.

## Listen und Fassung

`config/dora_roi/columns.csv` und `allowed_values.csv` stammen aus der EBA-Taxonomie **4.4.2**, Modul **DORA 1.1.0**
(`SOURCE.md` dort). **Geklärt (2026-12-26, Primärquelle BaFin):** Die BaFin-Seite
„Informationsregister und Anzeigepflichten“ sagt: Stand ist der 31.12. des Vorjahres, Frist „bis spätestens zum 31. März“, und „Für den
Einreichungszyklus 2027 sind keine Taxonomie-Änderungen vorgesehen“; verlinkt ist das EBA Reporting Framework 4.0 (DORA-Modul dort). Die Seite trägt
kein Datum. Das Paket mit Modul 1.1.0 bleibt damit gültig. Einen eigenen Termin für 2027 nennt die Seite nicht, die BaFin teilt zu Jahresbeginn mit, ab
wann sie Register annimmt. **Nachsehen:** Anfang Januar 2027 und vor jeder Einreichung auf der BaFin-Seite (Satz zur Taxonomie, Fenster) und bei der EBA unter
Reporting Frameworks (DORA-Modul, neue 4.x-Fassung); ändert sich dort etwas, die Fassung ändern. In 4.4.2 liegt zusätzlich `fws/dora/4.2` ohne Modul. Fassung ändern an einer Stelle: `DoraRoiCodeLists::MODULE_VERSION` und
`PACKAGE_MODULE_CODE`, dazu die Listen ersetzen. Hinweis zur möglichen Ablehnung eines ITS/RTS durch die Kommission:
nur **S**, beobachten, nicht als Tatsache nennen.

## Auswahlfelder: Code nur über die Bezeichnung

Ein Code wird nur geschrieben, wenn seine Bezeichnung in `config/dora_roi/allowed_values.csv` zur Anleitung der
Durchführungsverordnung passt, nie nach der Position in der Liste. Was sich nicht belegen lässt, erscheint in `gaps()`
als `unconfirmed_code` und damit in der Vorab-Prüfung.

- B_01.02.0050 Hierarchie: Anleitung (P, Anhang I, Option 1 bis 5) gegen Bezeichnungen der Liste (`x53` Ultimate parent,
  `x551` Parent other than ultimate parent, `x56` Subsidiary, `x21` Entities other than entities of the group,
  `x210` Outsourcing). Das DPM-Glossar 2.4.0 der EBA
  (Blatt Item, Liste RP, Stand 29.01.2025) führt `x21` genau mit der Bezeichnung „Entities other than entities of the group“; damit ist `x21` für
  „gehört keiner Gruppe an“ (Option 4) belegt. Das Glossar gibt Code und Bezeichnung her, nicht die Auslegung der Anleitung: die Zuordnung
  Option ↔ Bezeichnung bleibt Sache des Lesers.

## B_06.01 Funktionen (aus dem Geschäftsprozess)

Quelle ist `BusinessProcess` (Haken `doraFunction`, Felder in `BusinessProcessDoraFunctionTrait`). Name, RTO, RPO kommen vom Prozess
(Stunden; unter 1 → „1“). „Kritisch oder wichtig“ ist dreiwertig: nicht bewertet bleibt leer und wird zur Lücke, nie „Nein“.
Codes (Ja/Nein, Folgen) nur über die Bezeichnung der Liste (`codeByLabel`), nicht über die Stelle. Funktions-ID: „F“ + Prozess-ID.

## B_02.01 bis B_04.01 Verträge (am Lieferanten)

Quelle sind die Zeilen `SupplierDoraContract` (Tabelle `supplier_dora_contract`, beliebig viele je `Supplier`, Beginn und Ende je Vertrag), umgesetzt in
`DoraRoiContractTables`. Kennnummer ist der Schlüssel aller Vertragsvorlagen, ohne sie entsteht keine Zeile; ein Lieferant ohne Vertrag ist eine Lücke
(`missing_contract`). Die Kette (B_05.02) hängt am Lieferanten und wird je Vertrag mit dessen Dienstart geschrieben. B_03.01 und B_04.01 tragen die LEI der Organisation, B_04.01 „not a branch“ (über die Bezeichnung).
Die Auswahllisten für Art, Dienstleistung (Anhang III) liegen als Konstanten an der Entity; ein Test hält sie gleich der Taxonomie.
Die Pflichtfelder „bei kritischer oder wichtiger Funktion“ (Fristen, Länder, Speicherung, Abhängigkeit) sind nur dann Lücke, wenn eine unterstützte
Funktion als kritisch bewertet ist. Art „nachfolgend oder zugehörig“ braucht die übergeordnete Kennnummer, die nicht erfasst wird: Lücke.

## B_05.02 Lieferkette und B_07.01 Bewertung

B_05.02: je Vertrag eine Zeile für den direkten Dienstleister (Rang 1, kein Empfänger) und je Unterauftragnehmer (Rang = Stufe, Empfänger = Eltern;
Art der Dienstleistung = die des Vertrags, Annahme, die der ITS-Text nicht ausschließt). B_07.01 nur bei kritischer oder wichtiger Funktion.
Substituierbarkeit: „easy“ und „medium“ der alten Einstufung bilden sich über die Bezeichnung ab, „hard“ nicht (zwei Listenwerte) → Lücke.
