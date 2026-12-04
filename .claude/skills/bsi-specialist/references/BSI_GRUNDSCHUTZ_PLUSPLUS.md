# Grundschutz++ (BSI-Standard 300-1) — Stand 2026-12

**Quellenlage:** Termine am 2026-12-04 auf der BSI-Seite „Grundschutz++“ (Meilensteinplan „Stand Oktober 2026“, Seite aktualisiert 2026-11-24) und in der BSI-Pressemeldung vom 26.10.2026 gelesen. Nicht gelesen: das PDF des Standards 300-1 (Inhalt, Rolle von 200-x, Stufen) und das Repository `BSI-Bund/Stand-der-Technik-Bibliothek` (aus der Cloud gesperrt).

## Termine (belegt: BSI-Meilensteinplan)
- 01.04.–31.08.2026 Pilotierungsphase.
- 26.10.2026 BSI-Standard 300-1 „Methodik Grundschutz++“ laut Pressemeldung veröffentlicht; der Meilensteinplan nennt Vorstellung auf der it-sa am 27.10.2026.
- Mitte 12/2026 Schulungskonzepte für GS++-Praktiker und -Berater (Plan, Erfüllung nicht geprüft); 12/2026 Anwendungsbeispiel „BDIT“.
- **01.01.2027 „Der GS++ ist zertifizierbar“**: Zertifizierungsanträge nach ISO 27001 auf Basis GS++ möglich. Q1 2027 Start Early-Adopter-Phase (Ende 31.12.2027) und Ausbildung GS++-Berater/Auditteamleiter für bereits zertifizierte Personen.
- 26.02.2027 Konzept Leistungsmessung, 31.03.2027 Leistungskennzahlen je Anforderung; ab 2027 Internationalisierung.
- **30.11.2031** „Ende der Zertifizierbarkeit IT-Grundschutz“ (fünf Jahre nach Veröffentlichung GS++). Dass damit die Kompendium-Edition 2023 gemeint ist, schreibt die Seite nicht; sie sagt nur, GS++ „löst das IT-Grundschutz-Kompendium ab“.
- Anwenderkatalog als OSCAL in der Stand-der-Technik-Bibliothek (CC BY-SA 4.0): Datum 29./30.09.2025 nur aus Sekundärquellen.
- Pressemeldung: GS++-ISMS „ab 2027 zertifizierbar und zur ISO/IEC 27001 kompatibel“, Risikomethodik mit „Mindestkriterien“ frei wählbar.

## Unsicher oder widersprüchlich (nicht als Tatsache nennen)
Rolle der Standards 200-1/-2/-3 (ersetzt oder weiter Prüfgrundlage; BSI-Seiten nennen sie nicht), Stufenmodell (zwei/fünf Stufen, „Blaupausen“), Zahl der Anforderungen
(~985–1000 in 19–20 Praktiken; das Repo zählt 1000 Controls aus dem gepinnten Commit), Querverweise zu NIS-2/TISAX/DORA, WiBA-Checklisten, § 44 BSIG als Erfüllung von § 30.

## Im Tool
Framework `BSI-GSPP` (`app:load-bsi-grundschutz-plusplus`), Mappings Kompendium→GS++ und GS++-Pivot, Gap-Ansicht mit Umschalter,
Vokabular Tier/Level siehe `docs/BSI.md` und `project_iso_bsi_gap`. Beratung: heutige Zertifikate nach Kompendium laufen bis 2031, Neueinsteiger
wegen 2027 sinnvoll auf GS++ ausrichten; ISO 27001 bleibt Grundlage.
