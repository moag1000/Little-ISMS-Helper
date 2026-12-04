# Kryptografie und Post-Quanten (TR-02102, PQC) — Stand 2026-12

**Quellenlage (2026-12-04):** BSI-Pressetexte und Landingpages gelesen, die PDFs nicht (der Abruf liefert für beide PDF-Links die HTML-Seite).
Belegt (BSI-Seiten): EU-Roadmap der NIS-Kooperationsgruppe vom 23.06.2025 (BSI-Meldung 11.07.2025): bis Ende 2026 nationale Roadmaps, Pilotprojekte und Krypto-Inventar;
bis Ende 2030 Umstellung der Hochrisiko-Anwendungen; Jahresende 2035 Umstellung aller Systeme „weitestgehend“ abgeschlossen. Die BSI-Leitlinie „Nationale Umsetzung der
EU-Roadmap …“ (Presse 12.10.2026) bestätigt diese Zeitpläne: Hochrisiko-Migration „spätestens bis Ende 2030“, bis 2035 „weitgehend“. BSI-Presse 03.12.2026: keine unmittelbare
großflächige Gefährdung heutiger Verfahren, Hochrisiko-Fälle „so früh wie möglich“ umstellen; bei weiteren KI-Fortschritten müssten Zeitpläne „deutlich verkürzt“ werden;
Kryptoabhängigkeiten inventarisieren, bewerten, priorisieren. TR-02102-1 „Kryptographische Verfahren: Empfehlungen und Schlüssellängen“ liegt in Version 2026-01 vor (Seitendatum 23.01.2026).

**Nicht belegt:** die Jahreszahlen, ab wann RSA/ECC nicht mehr allein zulässig sind (Sekundärquelle: Ende 2031, bei höchstem Schutzbedarf Ende 2030; klassische Signaturen allein bis Ende 2035)
und die Hybridempfehlung stehen nur im PDF der TR-02102-1 bzw. der Leitlinie. Bis dahin nicht als BSI-Aussage nennen. Fehlt für die Prüfung: `BSI-TR-02102.pdf` (TR-02102-1, Version 2026-01) und `Leitlinie-Umstellung-PQC.pdf` (646 KB), von Michel in `/mnt/project-files/uploads/` abgelegt.

## Weitere Angaben
- NIST: FIPS 203 (ML-KEM), 204 (ML-DSA), 205 (SLH-DSA) seit 08/2024 (Kenntnisstand, nicht in dieser Runde geprüft). NIST IR 8547, HQC, FN-DSA: nicht geprüft.
- TR-02102-1 (Version 2026-01) rät laut BSI-Seite von Classic McEliece für Neuentwicklungen derzeit ab.
- Hybrider Schlüsselaustausch (ML-KEM+X25519) in OpenSSH 10 und Browsern: Sekundärangabe.

## Wo es im Tool andockt
Kryptoinventar-Register (K1, ISO 27001 A.8.24, NIS-2 Art. 21(2)(h), DORA RTS 2024/1774 Art. 7), jährliche Pflicht „Kryptostrategie und Kryptoinventar
prüfen“, Wizard-Prüfung, Kryptografie-Richtlinie Abschnitt „Kryptoagilität“ (`UPGRADE.md`). Eine PQC-Migrationsplanung (Inventar nach Algorithmus,
Schutzbedarf, Restlaufzeit der Vertraulichkeit) ist ein Paketvorschlag, kein vorhandenes Feature; vor „fehlt“ im Register-Schema nachsehen.
