# Rechtstexte (Primärquellen)

Amtliche deutsche Fassungen aus dem Amtsblatt der EU, abgerufen am 04.12.2026 über den
Publications-Office-Cellar (`http://publications.europa.eu/resource/celex/<CELEX>`, `Accept: application/pdf`,
`Accept-Language: deu`). eur-lex.europa.eu liefert Skripten nur eine WAF-Challenge (HTTP 202, leer).

| Datei | Rechtsakt | CELEX | Seiten | SHA-256 |
|---|---|---|---|---|
| `DORA_VO_2022-2554_DE.pdf` | Verordnung (EU) 2022/2554 (DORA) | 32022R2554 | 79 | `0eb896db808c049c02b6aa18a6255f188a90c034976203d8edd5cc43414e205a` |
| `DORA_DelVO_2024-1774_RTS_IKT-Risikomanagement_DE.pdf` | Delegierte Verordnung (EU) 2024/1774 (RTS IKT-Risikomanagementrahmen) | 32024R1774 | 37 | `87d6e36daec41b0bb400837e36cbb4a8676a71129d2208dc9152622e1f8f8e5c` |
| `DORA_DelVO_2024-1502_Kriterien_kritische_IKT-DL_DE.pdf` | Delegierte Verordnung (EU) 2024/1502 (Kriterien kritische IKT-Drittdienstleister) | 32024R1502 | 6 | `25b54ceea156069a0703eb764576f47844a7d03b1bbfa9aca65aa66000bfee28` |
| `DORA_DVO_2024-2956_ITS_Informationsregister_DE.pdf` | Durchführungsverordnung (EU) 2024/2956 (ITS Informationsregister) | 32024R2956 | 43 | `63473da6482d1ebc385014b6078b251ec2f701c00af2c752bf3c1110f43943cb` |
| `DORA_DelVO_2025-420_RTS_Gemeinsames_Untersuchungsteam_DE.pdf` | Delegierte Verordnung (EU) 2025/420 (RTS Gemeinsames Untersuchungsteam) | 32025R0420 | 6 | `2e0c25594215877946336e63a96d828e27c6eadc650da699d6e5f7619ebd4cd0` |
| `DORA_DelVO_2025-1190_RTS_TLPT_DE.pdf` | Delegierte Verordnung (EU) 2025/1190 (RTS bedrohungsorientierte Penetrationstests, TLPT) | 32025R1190 | 29 | `b07d6552ce1a9f73c6996d9e188291ab8052e178cdf40d1229b81c49442d3e10` |
| `DORA_DelVO_2025-301_RTS_Meldeinhalt_Fristen_DE.pdf` | Delegierte Verordnung (EU) 2025/301 (RTS Inhalt und Fristen der Vorfallmeldungen) | 32025R0301 | 5 | `7bdbbc2df61c8bb3f93a6ae23c5b4bd5eda8f7c4572dab8e3b14bcc271e821a3` |
| `DORA_DVO_2025-302_ITS_Meldeformulare_DE.pdf` | Durchführungsverordnung (EU) 2025/302 (ITS Formulare und Verfahren der Vorfallmeldung) | 32025R0302 | 44 | `137dcf1317685e51fd4148e271bcbfe9c5acb2d8aa67a02102bb7bfbbf950272` |
| `NIS2_RL_2022-2555_DE.pdf` | Richtlinie (EU) 2022/2555 (NIS-2) | 32022L2555 | 73 | `b15fc30be2d1cd6dbc78aa927206d52ac2f44e685106339f942f4932ce82aea3` |
| `NIS2_DVO_2024-2690_DE.pdf` | Durchführungsverordnung (EU) 2024/2690 (technische und methodische Anforderungen, digitale Anbieter) | 32024R2690 | 34 | `8f760a5f0ba0c112a4c8ec2b6d68154742383378b5374905341ae9b18dbd41a0` |

Nachladen:

```bash
curl -sL -H "Accept: application/pdf" -H "Accept-Language: deu" \
  -o DORA_VO_2022-2554_DE.pdf http://publications.europa.eu/resource/celex/32022R2554
```

Neuere Rechtsakte (2024/2956, 2025/301, 2025/302, 2025/420, 2025/1190) haben im Cellar nur eine PDF/A-Fassung: dort `Accept: application/pdf;type=pdfa2a` verwenden. Alle Dateien wurden am 04.12.2026 byte-genau gegen den Cellar geprüft.

Weiterverwendung nach Beschluss 2011/833/EU der Kommission erlaubt (Quelle: © Europäische Union, https://eur-lex.europa.eu).
Rechtsverbindlich ist nur die im Amtsblatt veröffentlichte Fassung.

## Belegte Fundstellen (Stand 04.12.2026)

**MFA / starke Authentifizierung.** „MFA für alle Benutzerkonten" steht in keinem der Texte.

- DORA Art. 9 Abs. 4 lit. d: Konzepte und Protokolle für starke Authentifizierungsmechanismen, ohne MFA-Begriff und ohne Kontenumfang.
- DelVO 2024/1774 Art. 21 lit. f (vereinfachter Rahmen: Art. 33 Unterabs. 3): Die Authentifizierung muss zur Klassifizierung nach DORA Art. 8 Abs. 1 passen. Starke Authentifizierung für:
  - Fernzugang
  - privilegierten Zugang
  - IKT-Assets für kritische oder wichtige Funktionen
  - öffentlich zugängliche IKT-Assets
- NIS-2 Art. 21 Abs. 2 lit. j: „Verwendung von Lösungen zur Multi-Faktor-Authentifizierung oder kontinuierlichen Authentifizierung". Das ist eine Maßnahmenkategorie unter dem risikobasierten Abs. 1.
- DVO 2024/2690:
  - Anh. 11.3.2 lit. a: starke Authentifizierung (z. B. MFA) für privilegierte Konten und Systemverwaltungskonten.
  - Anh. 11.7.1: MFA „soweit angemessen", nach der Klassifizierung.
  - ErwG 20: MFA als Cyberhygiene, „in Betracht" zu ziehen.
  - ErwG 23: MFA „in Betracht" ziehen bei Fernzugriff, sensiblen Informationen und privilegierten oder Verwaltungskonten.

**Meldefristen schwerwiegender IKT-Vorfälle (DORA).** DelVO 2025/301 Art. 5:
- Abs. 1 lit. a, Erstmeldung: „so früh wie möglich, in jedem Fall aber innerhalb von vier Stunden nach Einstufung … als schwerwiegend und spätestens 24 Stunden nach dem Zeitpunkt, zu dem das Finanzunternehmen Kenntnis … erlangt hat“.
- Abs. 1 lit. b, Zwischenmeldung: spätestens 72 Stunden nach der Erstmeldung; aktualisierte Zwischenmeldungen „unverzüglich“.
- Abs. 1 lit. c, Abschlussmeldung: spätestens einen Monat nach der (letzten) Zwischenmeldung.
- Abs. 4: Fällt eine Frist auf Wochenende oder Feiertag, kann bis 12:00 Uhr des nächsten Arbeitstags gemeldet werden (Einschränkungen dort).

NIS-2 Art. 23 Abs. 4 lit. a: Frühwarnung „unverzüglich, in jedem Fall innerhalb von 24 Stunden“ nach Kenntnis.
Folge für interne Fristen: Interne Erstmeldungen (Beschäftigte, Dienstleister) dürfen diese Fristen nicht aufbrauchen. Das ist der Grund, warum sie „sofort“ statt „unverzüglich (≤ 24 h)“ heißen müssen.
