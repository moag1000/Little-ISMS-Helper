# Grundschutz++ (BSI-Standard 300-1) — Stand 2026-12

**Quellenlage:** Zeitangaben aus drei kommerziellen Sekundärquellen (Beratung, Schulungsanbieter, Produktmarketing), keine BSI-Primärseite gelesen.
Vor jeder verbindlichen Aussage den Meilensteinplan auf der Grundschutz++-Seite des BSI, die BSI-Meldung zu 300-1 und das Repository
`BSI-Bund/Stand-der-Technik-Bibliothek` öffnen. Das Repo (`docs/BSI.md` § 14) hat Katalog und Generator aus einem festen Commit der Bibliothek.

**Primärprüfung 2026-12-03:** Die BSI-Grundschutz++-Seite und der Meilensteinplan waren nicht abrufbar (Seitenpfad nicht auffindbar); die Termine unten sind unbestätigt.

## Termine (mehrere Quellen übereinstimmend, sonst „unsicher“)
- 29./30.09.2025 Anwenderkatalog als OSCAL in der Stand-der-Technik-Bibliothek (GitHub, CC BY-SA 4.0).
- 01.04.–31.08.2026 Pilotierung der Methodik.
- 26./27.10.2026 BSI-Standard 300-1 „Methodik Grundschutz++“ veröffentlicht, Vorstellung it-sa (Datum 26. vs. 27. unsicher).
- 30.11.2026 Schulungskonzepte für Praktiker und Berater (Erfüllung nicht belegt).
- **01.01.2027 Grundschutz++ zertifizierbar** (ISO 27001 auf Basis Grundschutz++); Q1 2027 bis 31.12.2027 Early-Adopter-Phase.
- 26.02./31.03.2027 Leistungsmessung und Kennzahlen je Anforderung.
- **30.11.2031** Ende der Zertifizierbarkeit nach Kompendium Edition 2023 (letzte Edition).
- Auditierungsschema „ISO 27001 auf Basis IT-Grundschutz“ Version 2.5 (02/2026, nur eine Quelle).

## Unsicher oder widersprüchlich (nicht als Tatsache nennen)
Rolle der Standards 200-1/-2/-3 (ersetzt oder weiter Prüfgrundlage), Stufenmodell (zwei/fünf Stufen, „Blaupausen“), Zahl der Anforderungen
(~985–1000 in 19–20 Praktiken), Querverweise zu NIS-2/TISAX/DORA, WiBA-Checklisten, § 44 BSIG als Erfüllung von § 30.

## Im Tool
Framework `BSI-GSPP` (`app:load-bsi-grundschutz-plusplus`), Mappings Kompendium→GS++ und GS++-Pivot, Gap-Ansicht mit Umschalter,
Vokabular Tier/Level siehe `docs/BSI.md` und `project_iso_bsi_gap`. Beratung: heutige Zertifikate nach Kompendium laufen bis 2031, Neueinsteiger
wegen 2027 sinnvoll auf GS++ ausrichten; ISO 27001 bleibt Grundlage.
