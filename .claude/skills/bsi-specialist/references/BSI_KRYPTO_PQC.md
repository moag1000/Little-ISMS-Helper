# Kryptografie und Post-Quanten (TR-02102, PQC) — Stand 2026-12 (US-Teil: 2026-12-31)

**Quellenlage (2026-12-04):** am PDF-Text belegt (`docs/compliance/bsi/`): TR-02102-1 Version 2026-01 (23.01.2026, 99 Seiten) und die Leitlinie BMDS/BMI/BSI vom 11.09.2026 (Presse 12.10.2026). Dazu die EU-Roadmap der NIS-Kooperationsgruppe (Juni 2025, laut Leitlinie Version 1.1 vom 11.06.2025).

**Belegt (TR-02102-1, 2026-01):**
- Klassische Schlüsseleinigung (RSA, DH, ECDH, DLIES, ECIES) allein nur noch bis Ende 2031 empfohlen (Abschn. 2.1, 2.3, Tab. 2.2); darüber hinaus nur zusammen mit einem quantensicheren KEM (Kap. 2.4) und Schlüsselableitung (Kap. 2.2). Bei sehr hohem Schutzbedarf Umstellung auf quantensichere Verfahren bereits bis Ende 2030 (gemeinsame Empfehlung von BSI und europäischen Partnerbehörden).
- Quantensichere Verfahren sollen „hybrid“, also in Kombination mit einem klassischen Verfahren, eingesetzt werden (Abschn. 2.1, 2.4).
- Klassische Signaturen: Umstellung nach EU-Roadmap bis spätestens 2035; ihr Einsatz wird „voraussichtlich nur bis Ende 2035“ empfohlen (Abschn. 2.4, 5.3.4); die 2031-Grenze der Tab. 2.2 gilt bei RSA nur für den Schlüsselaustausch.
- RSA-Modullänge mindestens 3000 Bit (Abschn. 2.3.2 / 5.3.1); DSA seit Version 2024-01 ab 2029 nicht mehr empfohlen.
- Änderungshistorie 2026-01: „Aufnahme von Migrationsfristen“, „Abkündigung alleinige Nutzung klassischer asymmetrischer Verfahren“.

**Belegt (Leitlinie 11.09.2026, Abschn. 3):** risikobasiert, Anwendungsfälle in „hoch“, „mittel“, „niedrig“ eingestuft; hoch bis Ende 2030, mittel bis Ende 2035 quantensicher. Bis Ende 2026 Vorbereitung/Planung, Kryptokataster initial bis Ende 2026, Fristen möglichst verbindlich festlegen; im Verschlusssachenbereich bis 2030. BSI-Presse 03.12.2026: keine unmittelbare großflächige Gefährdung, Hochrisiko-Fälle so früh wie möglich, bei KI-Fortschritten Fristen verkürzen.

**Nicht belegt:** die Stellung von FrodoKEM/Classic McEliece in 2026-01 (nicht gelesen). Die BSI-Pressemitteilung vom 03.12.2026 und die Fassung der Kommissionsseite zur EU-Roadmap sind hier nicht am Primärtext gelesen.

## Weitere Angaben
- NIST: FIPS 203 (ML-KEM), 204 (ML-DSA), 205 (SLH-DSA) seit 08/2024 (Kenntnisstand, nicht in dieser Runde geprüft).

## US-Vorgaben (am Primärtext gelesen 2026-12-31; binden DACH-KMU nicht, nur Maßstab)
- **NIST „Cryptographic Algorithm Transitions“** (csrc.nist.gov/projects/crypto-transitions, Stand 30.12.2026; ersetzt laut Seite die Übergangsfristen in SP 800-131A und NIST IR 8547): Kurven unter 384 Bit (P-224, P-256, Ed25519 u. a.) jetzt veraltet, nach 31.12.2027 nicht mehr zulässig (Altnutzung: Signaturprüfung, Schlüsselableitung für bereits geschützte Daten). Finite-Field-DH/MQV mit FIPS-186-Parametern nicht mehr zulässig. Nach 31.12.2028 sind RSA (ab 2048 Bit) und Kurven ab 384 Bit veraltet; nach 31.12.2032 sollen quantenverwundbare Public-Key-Verfahren allgemein unzulässig sein. Daten je Verfahren: Seite „Transition Timelines“ (maschinenlesbar als JSON/CSV).
- Ältere Fassung NIST IR 8547 (Oktober 2026): 2030 veraltet, 2035 unzulässig. Durch die Seite oben überholt; nicht mehr als Frist nennen.
- **Gemeinsame Erklärung ODNI/ONCD/NSA/CISA/NIST vom 30.12.2026** (nsa.gov, Press Release): nennt **keine Kalenderdaten**. DSA, veraltete DH-Gruppen (IKE 22–24) und paarungsbasierte Kryptografie „immediately“; Kryptografie auf Primkörper-Kurven außer P-384/P-521 (P-256, Ed25519) „quickly“. Vorrang: hochwertige Systeme, langfristig vertrauliche Daten, Vertrauens- und Authentisierungsschlüssel, Internet-Exposition, Umstellungsdauer.
- **EO 14412 vom 22.06.2026** (Federal Register 2026-12909, Abschn. 4): Bundesbehörden stellen Hochwertsysteme und Systeme mit hohem Schutzbedarf bis 31.12.2030 (Schlüsseleinigung) und 31.12.2031 (Signaturen) auf PQC um; NIST-Pilot bis 31.12.2027; Auftragnehmer-FAR-Regel bis 31.12.2030 (Abschn. 6(c)). Gilt für US-Bundesbehörden, nicht für nationale Sicherheitssysteme dieses Abschnitts.
- Nur Sekundärquelle (nicht übernehmen ohne Primärtext): OMB M-26-15, DoW-Strategie.
- Abgrenzung: BSI-Zahlen (2031/2030/2035) und NIST-Zahlen (2027/2028/2032) sind verschiedene Vorgaben; nie vermischen. Für DACH-KMU maßgeblich bleibt TR-02102-1.
- TR-02102-1 (Version 2026-01) rät laut BSI-Seite von Classic McEliece für Neuentwicklungen derzeit ab.
- Hybrider Schlüsselaustausch (ML-KEM+X25519) in OpenSSH 10 und Browsern: Sekundärangabe.

## Wo es im Tool andockt
Kryptoinventar-Register (K1, ISO 27001 A.8.24, NIS-2 Art. 21(2)(h), DORA RTS 2024/1774 Art. 7), jährliche Pflicht „Kryptostrategie und Kryptoinventar
prüfen“, Wizard-Prüfung, Kryptografie-Richtlinie Abschnitt „Kryptoagilität“ (`UPGRADE.md`).
**Gebaut (2026-12-31):** Einordnung je Eintrag aus dem Text „Verfahren und Parameter“ (`src/Service/Crypto/CryptoAlgorithmCatalogue.php`:
klassisch, hybrid, quantensicher, nicht betroffen, veraltet, nicht eingeordnet), Frist als BSI-Maßstab (`CryptoMigrationAssessor`: hohes Risiko 2030,
mittleres 2035, klassischer Schlüsselaustausch allein 2031, Signaturen bei niedrigem und mittlerem Risiko 2035), Risikostufe aus Migrationspriorität
oder Vertraulichkeit der verknüpften Assets (Abbildung 4–5 hoch, 3 mittel, 1–2 niedrig: eigene Festlegung, der Aufwandsfaktor der Leitlinie 4.5 fehlt),
Pflicht `crypto_migration` in „Mein Tag“, REST-Feld `quantumFamily`. Risikoregister: Verknüpfungsfeld `risk` am Kryptoinventar, Risikoseite zeigt Einordnung und Frist (Leitlinie 4.5: Fristen im Risikomanagement verankern). CBOM: `CbomReader`/`CbomImporter` (CycloneDX 1.6, Leitlinie 4.6). Aufwandsfaktor (Leitlinie 4.5, dritter Faktor) nicht gebaut: die Leitlinie nennt keine Verknüpfungsregel, das PQC-Migrationshandbuch (TNO) liegt nicht im Repo. Ändert BSI oder NIST die Fristen, steht das Datum an zwei Stellen: `CryptoMigrationAssessor::deadline()`
und die Texte `register.crypto.*` / Richtlinie Abschnitt 8.
