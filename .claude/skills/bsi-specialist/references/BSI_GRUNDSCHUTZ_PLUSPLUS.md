# Grundschutz++ (BSI-Standard 300-1) — Stand 2026-12

**Quellenlage:** Termine am 2026-12-04 auf der BSI-Seite „Grundschutz++“ (Meilensteinplan „Stand Oktober 2026“, Seite aktualisiert 2026-11-24) und in der BSI-Pressemeldung vom 26.10.2026 gelesen. Der Standard 300-1 selbst (`docs/compliance/bsi/`, Version 1.0 vom 20.10.2026, 42 Seiten, „Initiale Veröffentlichung“) ist gelesen. Nicht gelesen: das Repository `BSI-Bund/Stand-der-Technik-Bibliothek` (aus der Cloud gesperrt).

## Termine (belegt: BSI-Meilensteinplan)
- 01.04.–31.08.2026 Pilotierungsphase.
- 26.10.2026 BSI-Standard 300-1 „Methodik Grundschutz++“ laut Pressemeldung veröffentlicht; der Meilensteinplan nennt Vorstellung auf der it-sa am 27.10.2026.
- Mitte 12/2026 Schulungskonzepte für GS++-Praktiker und -Berater (Plan, Erfüllung nicht geprüft); 12/2026 Anwendungsbeispiel „BDIT“.
- **01.01.2027 „Der GS++ ist zertifizierbar“**: Zertifizierungsanträge nach ISO 27001 auf Basis GS++ möglich. Q1 2027 Start Early-Adopter-Phase (Ende 31.12.2027) und Ausbildung GS++-Berater/Auditteamleiter für bereits zertifizierte Personen.
- 26.02.2027 Konzept Leistungsmessung, 31.03.2027 Leistungskennzahlen je Anforderung; ab 2027 Internationalisierung.
- **30.11.2031** „Ende der Zertifizierbarkeit IT-Grundschutz“ (fünf Jahre nach Veröffentlichung GS++). Dass damit die Kompendium-Edition 2023 gemeint ist, schreibt die Seite nicht; sie sagt nur, GS++ „löst das IT-Grundschutz-Kompendium ab“.
- Anwenderkatalog als OSCAL in der Stand-der-Technik-Bibliothek (CC BY-SA 4.0): Datum 29./30.09.2025 nur aus Sekundärquellen.
- Pressemeldung: GS++-ISMS „ab 2027 zertifizierbar und zur ISO/IEC 27001 kompatibel“, Risikomethodik mit „Mindestkriterien“ frei wählbar.

## Inhalt von 300-1 (am PDF belegt)
- Prozessschritte aus ISO 27001: Schritt 1 Kap. 4–5, Schritt 2 Kap. 6 und 10 der DIN EN ISO/IEC 27001; die Methodik-Anforderungen bilden die Kapitel 4–10 ab.
- **Zwei** Schutzbedarfskategorien: normal und hoch. Hoher Schutzbedarf verlangt eine Risikobetrachtung. Anforderungen in Praktiken (Methodik, technisch, organisatorisch) und Zielobjektkategorien (hierarchisch, mit Vererbung); Blaupausen erwähnt.
- Sicherheitsniveaus **normal-SdT** und **erhöht**; „erhöht“ steht mit „KANN“ und ist optional. Für ein zertifizierbares ISMS gilt in der niedrigsten Kategorie stets der Stand der Technik.
- Der Text nennt weder die Standards 200-1/-2/-3/-4 noch das IT-Grundschutz-Kompendium: die Rolle von 200-x bleibt eine Aussage von anderen BSI-Seiten, nicht von 300-1.
- Die Zahl der Anforderungen steht nicht im Standard; 1000 Controls zählt nur das gepinnte Repository.

## Weiter unsicher
Querverweise zu NIS-2/TISAX/DORA, WiBA-Checklisten, Zahl der Praktiken (19–20 nur Sekundärquelle).

§ 44 BSIG (am Gesetzestext gelesen, `docs/compliance/rechtstexte/BSIG_2025_DE.pdf`): gilt für Einrichtungen der Bundesverwaltung. Deren Mindestanforderungen ergeben sich aus den BSI-Standards und dem Grundschutzkompendium sowie den Mindeststandards; ihre Umsetzung gewährleistet die Erfüllung von § 30 (Abs. 2), soweit die Kommission keinen weitergehenden Durchführungsrechtsakt nach NIS-2 Art. 21(5) erlässt. Für private Einrichtungen folgt daraus nichts. Das Gesetz sagt, das Bundesamt modernisiere den IT-Grundschutz bis 1. Januar 2026; „Grundschutz++“ steht nicht im Gesetzestext.

## Im Tool
Framework `BSI-GSPP` (`app:load-bsi-grundschutz-plusplus`), Mappings Kompendium→GS++ und GS++-Pivot, Gap-Ansicht mit Umschalter,
Vokabular Tier/Level siehe `docs/BSI.md` und `project_iso_bsi_gap`. Beratung: heutige Zertifikate nach Kompendium laufen bis 2031, Neueinsteiger
wegen 2027 sinnvoll auf GS++ ausrichten; ISO 27001 bleibt Grundlage.
