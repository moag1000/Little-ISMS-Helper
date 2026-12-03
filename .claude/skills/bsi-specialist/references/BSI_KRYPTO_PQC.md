# Kryptografie und Post-Quanten (TR-02102, PQC) — Stand 2026-12

**Quellenlage:** Belegt ist nur, dass die BSI-Leitlinie „Nationale Umsetzung der EU-Roadmap zur Umstellung auf Post-Quanten-Kryptografie“ (BMDS/BMI/BSI)
am 12.10.2026 erschien und mit der EU-Roadmap (Juni 2025) im Einklang steht. Den PDF-Inhalt habe ich nicht gelesen. Alle Fristen unten stammen aus
einem Hosting-Blog (09/2026) und gelten als **unsicher**, bis TR-02102, Leitlinie und BSI-Pressemitteilung (02/2026) geprüft sind. Nichts erfinden.

**Primärprüfung 2026-12-03:** Die BSI-Seite zur Leitlinie nennt nur Datum und Zweck; das PDF (646 KB) war über den Abruf nicht lesbar, TR-02102-1 (Version, Datum) nicht abrufbar. Die Fristen bleiben deshalb unbelegt.

## Fristen laut Sekundärquelle (prüfen)
- EU-Fahrplan (NIS-Kooperationsgruppe, 06/2025): Start bis Ende 2026, hohes Risiko bis Ende 2030, Rest soweit möglich bis 2035.
- BSI/TR-02102 (jährliche Aktualisierung, 02/2026): klassische Verfahren (RSA/ECC) ab Ende 2031 nicht mehr allein, bei höchstem Schutzbedarf ab Ende 2030;
  klassische Signaturen allein bis Ende 2035 auslaufen. Hybridansatz (klassisch + PQC) als Empfehlung.
- NIST: FIPS 203 (ML-KEM), 204 (ML-DSA), 205 (SLH-DSA) seit 08/2024. NIST IR 8547 (Abkündigungstermine), HQC, FN-DSA: nicht geprüft.
- Produkte: Hybrider Schlüsselaustausch (ML-KEM+X25519) in OpenSSH 10 und Browsern (Sekundärangabe).

## Wo es im Tool andockt
Kryptoinventar-Register (K1, ISO 27001 A.8.24, NIS-2 Art. 21(2)(h), DORA RTS 2024/1774 Art. 7), jährliche Pflicht „Kryptostrategie und Kryptoinventar
prüfen“, Wizard-Prüfung, Kryptografie-Richtlinie Abschnitt „Kryptoagilität“ (`UPGRADE.md`). Eine PQC-Migrationsplanung (Inventar nach Algorithmus,
Schutzbedarf, Restlaufzeit der Vertraulichkeit) ist ein Paketvorschlag, kein vorhandenes Feature; vor „fehlt“ im Register-Schema nachsehen.
