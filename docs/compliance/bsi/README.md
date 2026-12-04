# BSI-Primärquellen

Abgerufen am 04.12.2026 direkt von bsi.bund.de (`?__blob=publicationFile`, mit Browser-User-Agent; ohne liefert der Link teils die HTML-Seite).
Alle Dokumente tragen „© Bundesamt für Sicherheit in der Informationstechnik“. Sie werden hier unverändert als Referenz für Fundstellenprüfungen abgelegt.
Maßgeblich ist immer die aktuelle Fassung auf bsi.bund.de: vor Fristaussagen die Version prüfen.

| Datei | Dokument | Version / Datum | Seiten | Quelle | SHA-256 |
|---|---|---|---|---|---|
| `BSI_TR-02102-1_2026-01.pdf` | BSI TR-02102-1 „Kryptographische Verfahren: Empfehlungen und Schlüssellängen“ | 2026-01 (23.01.2026) | 99 | [Link](https://www.bsi.bund.de/SharedDocs/Downloads/DE/BSI/Publikationen/TechnischeRichtlinien/TR02102/BSI-TR-02102.pdf?__blob=publicationFile) | `07d18200c1434887ee31c503e633861d4dddb3c13d5881f533eac75f3720dcec` |
| `BSI_BMI_BMDS_Leitlinie_Umstellung_PQC_2026-09-11.pdf` | Leitlinie zur Umstellung auf PQC: „Nationale Umsetzung der EU-Roadmap zur Umstellung auf Post-Quanten-Kryptografie“ (gemeinsame Leitlinie BMDS, BMI, BSI) | 11.09.2026 | 10 | [Link](https://www.bsi.bund.de/SharedDocs/Downloads/DE/BSI/Krypto/Leitlinie-Umstellung-PQC.pdf?__blob=publicationFile) | `ad714afe5fc46d1b488a022b232c0c9c1e2f93cd3dcd70c268c89e0287ce19dc` |
| `BSI-Standard_300-1_Methodik_Grundschutz-PlusPlus_v1.0.pdf` | BSI-Standard 300-1 „Methodik Grundschutz++“ | 1.0 (20.10.2026) | 42 | [Link](https://www.bsi.bund.de/SharedDocs/Downloads/DE/BSI/Grundschutz/BSI_Standards/standard_300-1.pdf?__blob=publicationFile) | `e52cb4db9e7e43becb30f103827a054fc719182ae7f10c66a63f7bd9ca71bf57` |

Diese Dateien schließen die Lücken, die in `.claude/skills/bsi-specialist/references/BSI_KRYPTO_PQC.md` und `BSI_GRUNDSCHUTZ_PLUSPLUS.md` als „PDF nicht gelesen“ vermerkt sind.

Nachladen:

```bash
curl -sL -A "Mozilla/5.0" -o BSI_TR-02102-1.pdf \
  "https://www.bsi.bund.de/SharedDocs/Downloads/DE/BSI/Publikationen/TechnischeRichtlinien/TR02102/BSI-TR-02102.pdf?__blob=publicationFile"
```
