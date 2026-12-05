# Kryptografie und Post-Quanten (TR-02102, PQC) — Stand 2026-12

**Quellenlage (2026-12-04):** am PDF-Text belegt (`docs/compliance/bsi/`): TR-02102-1 Version 2026-01 (23.01.2026, 99 Seiten) und die Leitlinie BMDS/BMI/BSI vom 11.09.2026 (Presse 12.10.2026). Dazu die EU-Roadmap der NIS-Kooperationsgruppe (Juni 2025, laut Leitlinie Version 1.1 vom 11.06.2025).

**Belegt (TR-02102-1, 2026-01):**
- Klassische Schlüsseleinigung (RSA, DH, ECDH, DLIES, ECIES) allein nur noch bis Ende 2031 empfohlen (Abschn. 2.1, 2.3, Tab. 2.2); darüber hinaus nur zusammen mit einem quantensicheren KEM (Kap. 2.4) und Schlüsselableitung (Kap. 2.2). Bei sehr hohem Schutzbedarf Umstellung auf quantensichere Verfahren bereits bis Ende 2030 (gemeinsame Empfehlung von BSI und europäischen Partnerbehörden).
- Quantensichere Verfahren sollen „hybrid“, also in Kombination mit einem klassischen Verfahren, eingesetzt werden (Abschn. 2.1, 2.4).
- Klassische Signaturen: Umstellung nach EU-Roadmap bis spätestens 2035; ihr Einsatz wird „voraussichtlich nur bis Ende 2035“ empfohlen (Abschn. 2.4, 5.3.4); die 2031-Grenze der Tab. 2.2 gilt bei RSA nur für den Schlüsselaustausch.
- RSA-Modullänge mindestens 3000 Bit (Abschn. 2.3.2 / 5.3.1); DSA seit Version 2024-01 ab 2029 nicht mehr empfohlen.
- Änderungshistorie 2026-01: „Aufnahme von Migrationsfristen“, „Abkündigung alleinige Nutzung klassischer asymmetrischer Verfahren“.

**Belegt (Leitlinie 11.09.2026, Abschn. 3):** risikobasiert, Anwendungsfälle in „hoch“, „mittel“, „niedrig“ eingestuft; hoch bis Ende 2030, mittel bis Ende 2035 quantensicher. Bis Ende 2026 Vorbereitung/Planung, Kryptokataster initial bis Ende 2026, Fristen möglichst verbindlich festlegen; im Verschlusssachenbereich bis 2030. BSI-Presse 03.12.2026: keine unmittelbare großflächige Gefährdung, Hochrisiko-Fälle so früh wie möglich, bei KI-Fortschritten Fristen verkürzen.

**Nicht belegt:** NIST-Einzelheiten und die Stellung von FrodoKEM/Classic McEliece in 2026-01 (nicht gelesen).

## Weitere Angaben
- NIST: FIPS 203 (ML-KEM), 204 (ML-DSA), 205 (SLH-DSA) seit 08/2024 (Kenntnisstand, nicht in dieser Runde geprüft). NIST IR 8547, HQC, FN-DSA: nicht geprüft.
- TR-02102-1 (Version 2026-01) rät laut BSI-Seite von Classic McEliece für Neuentwicklungen derzeit ab.
- Hybrider Schlüsselaustausch (ML-KEM+X25519) in OpenSSH 10 und Browsern: Sekundärangabe.

## Wo es im Tool andockt
Kryptoinventar-Register (K1, ISO 27001 A.8.24, NIS-2 Art. 21(2)(h), DORA RTS 2024/1774 Art. 7), jährliche Pflicht „Kryptostrategie und Kryptoinventar
prüfen“, Wizard-Prüfung, Kryptografie-Richtlinie Abschnitt „Kryptoagilität“ (`UPGRADE.md`). Eine PQC-Migrationsplanung (Inventar nach Algorithmus,
Schutzbedarf, Restlaufzeit der Vertraulichkeit) ist ein Paketvorschlag, kein vorhandenes Feature; vor „fehlt“ im Register-Schema nachsehen.
