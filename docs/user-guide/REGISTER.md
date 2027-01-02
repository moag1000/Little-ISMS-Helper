# Register der Norm

ISO 27001 und NIS-2 verlangen eine Reihe von Verzeichnissen, die kein eigenes Fachmodul haben:
Kontextthemen, rechtliche Anforderungen, Rollen, Kompetenzen, Kommunikation und andere. Das Tool
führt sie in **einem** Register-Mechanismus. Ein Register ist ein Typ (`App\Enum\RegisterType`),
keine eigene Tabelle; alle Einträge liegen in `isms_register_entry`, Verknüpfungen zu anderen
Datensätzen in `isms_register_link`.

Einstieg: **ISMS Kern → Grundlagen → Register** (`/register`), über ⌘K „Register“ oder von der Kontextseite aus.

## Die Register

| Register | Norm | Pflegt | Vorschläge kommen aus |
|---|---|---|---|
| Externe Themen | ISO 27001 4.1 | ISB | Kontext: externe Themen (Freitext) |
| Interne Themen | ISO 27001 4.1 | ISB | Kontext: interne Themen (Freitext) |
| Rechtliche und vertragliche Anforderungen | ISO 27001 4.2 b, A.5.31 · NIS-2 Art. 21 | Compliance-Manager | aktive verpflichtende Frameworks, Anforderungen der interessierten Parteien, Kontext-Freitexte |
| Schnittstellen des Geltungsbereichs | ISO 27001 4.3 c | ISB | kritische Lieferanten |
| ISMS-Rollen | ISO 27001 5.3 · NIS-2 Art. 20 | ISB | Inhaber der Persona-Rollen (CISO, ISB, DSB, …), Datenschutzbeauftragter der Organisation |
| Chancen | ISO 27001 6.1.1 | Risikomanager | — (von Hand) |
| Erforderliche Kompetenzen | ISO 27001 7.2 · NIS-2 Art. 20 (2) | ISB | Standard-Kompetenzen je Persona-Rolle im Rollenregister |
| Kommunikationsplan | ISO 27001 7.4 | ISB | — (Kommunikationsplan der interessierten Parteien wird darunter angezeigt) |
| Verbesserungen | ISO 27001 10.1 · 9.3.2 g | ISB | Verbesserungsmöglichkeiten der letzten Managementbewertung, Audit-Feststellungen „Verbesserungspotenzial“, Erkenntnisse (Lessons Learned) aus Vorfällen und Notfallübungen der letzten 12 Monate |
| Überwachte Quellen | ISO 27001 A.8.16 · NIS-2 Art. 21 (2) b | ISB | genutzte Cloud-Dienste (Lieferanten mit Kennzeichen „Cloud-Dienst“) |
| Kryptoinventar | ISO 27001 A.8.24 · NIS-2 Art. 21 (2) h · DORA Art. 9 (4) d | ISB | Verfahren aus dem Protokoll der Schlüsseloperationen, genutzte Cloud-Dienste (Herstellerauskunft zur Kryptografie einholen) |
| TISAX-Labels (nur mit Modul TISAX) | TISAX · ENX Participant Handbook 4.3.3, 5.4.14 | ISB | — (von Hand; siehe [TISAX_ONBOARDING.md](TISAX_ONBOARDING.md)) |

Register mit eigenem Fachmodul (interessierte Parteien, Risiken, SoA, Ziele, Schulungen, Dokumente,
Assets, Standorte, Prozesse, Lieferanten, VVT) stehen in derselben Übersicht mit Norm, pflegender
Persona und Anzahl, damit ein Auditor alle Verzeichnisse an einer Stelle findet.

## Vorschläge statt Doppelpflege

Über jeder Liste stehen Vorschläge aus Daten, die das Tool schon hat. Wer mindestens
`ROLE_MANAGER` hat, hakt an und übernimmt. Ein übernommener Vorschlag merkt sich seine Herkunft
(`origin`) und erscheint nicht noch einmal. Die alten Kontext-Freitexte bleiben erhalten und
werden im Kontextformular nur noch angezeigt, wenn sie befüllt sind.

Dieselben Vorschläge erscheinen nachts auch in der Vorschlags-Queue (**Vorschläge**, „Mein Tag“,
Sammelmail) bei der pflegenden Persona: rechtliche Anforderungen beim Compliance-Manager, Chancen
beim Risikomanager, alle übrigen beim ISB. Was auf der Registerseite übernommen wurde, verschwindet
beim nächsten Lauf aus der Queue und umgekehrt.

Verliert eine Person ihre Persona-Rolle (Rolle entzogen, Konto deaktiviert), schlägt die Queue für
den übernommenen Rolleneintrag **„Inhaber prüfen“** vor (ISO 27001 5.3): Übernehmen archiviert den
Eintrag, wer die Rolle jetzt hat, kommt als eigener Übernahme-Vorschlag.

## Kompetenzlücken

Eine Kompetenz kann mit Schulungen verknüpft werden, eine Rolle mit Kompetenzen. Hat der
Rolleninhaber eine verknüpfte Schulung abgeschlossen oder die Kompetenz in seinem Profil, gilt sie
als belegt; sonst erscheint sie als Lücke in der Rolle, in der Rollenliste und in der Übersicht.
Jede Rolle mit offener Lücke steht außerdem in „Mein Tag“ und der Sammelmail des Rolleninhabers
(Fristenquelle `CompetenceGapSource`, ohne Datum, solange die Lücke offen ist); der ISB wird informiert.

## Geltungsbereich (4.3)

Assets, Standorte, Prozesse und Lieferanten haben das Merkmal **„Im ISMS-Geltungsbereich“**
(Standard: ja). Die Listen filtern danach, die Detailseite zeigt es, die Register-Übersicht und die
Kontextseite zählen, was drin und was draußen ist. Die Leitlinie (5.2) wird im Kontext als Dokument
verknüpft statt als Freitext gepflegt.

Kennzahlen über das ISMS zählen nur, was im Geltungsbereich liegt: Klassifizierungsquote und Anzahl
der Assets, kritische Prozesse und BIA-Abdeckung, kritische Lieferanten und Bewertungsquote, die
Standort-Kennzahlen (`IsmsScopeFilter::inScope()`). Die SoA-Seite nennt den Geltungsbereich in ihrer
Kopfzeile, das SoA-PDF, der Management-Bericht und das Ergebnis der Managementbewertung enthalten einen
Abschnitt „Geltungsbereich“ mit dem Text aus dem Kontext und den Zahlen (Twig `isms_scope()` /
`isms_scope_section()`). Das SoA-PDF zeigt als Freigabe nur noch die Leitungsentscheidung „SoA“, keinen
angenommenen Status und keinen erfundenen Versionsverlauf.

## Prüfung

Jeder Eintrag hat einen Verantwortlichen (Benutzer oder Person, dazu Vertretungen) und ein nächstes
Prüfdatum: zwölf Monate, beim Kommunikationsplan und bei Verbesserungen drei, bei TISAX-Labels 24
(die Erneuerung beginnt ein Jahr vor Ablauf des dreijährigen Labels). Die Prüfung ist eine Fristenquelle
(`RegisterReviewSource`, 30 Tage Vorlauf) für „Mein Tag“ und die Sammelmail: zuständig ist der
Verantwortliche, dann die Vertretung, sonst die pflegende Persona. „Geprüft“ setzt das Datum weiter, nicht mehr
gültige Einträge werden archiviert statt gelöscht (Löschen nur `ROLE_ADMIN`). Änderungen landen im
Audit-Log.

## Nachweis für das Audit

- `/register/export.csv` – alle Register als eine Tabelle.
- Das Audit-Paket enthält je Framework `REGISTERS.csv`.
- Datensatzseiten von interessierten Parteien, Lieferanten und Schulungen zeigen, in welchen
  Registereinträgen sie vorkommen.
- Sicherung und Wiederherstellung der Organisation umfassen die Register.
- Die automatisch vorbereitete Managementbewertung listet unter 9.3.2 b alle Einträge zu Themen,
  rechtlichen Anforderungen und Schnittstellen, die seit der letzten Bewertung neu, geändert oder
  archiviert sind.

## Kryptoinventar und Kryptoagilität

Die Handreichung „Kryptoagilität“ der TeleTrusT-AG (2026) verlangt Kryptostrategie, Kryptoinventar und einen
fortlaufenden Migrationsprozess, vor allem für die Umstellung auf Post-Quanten-Kryptografie. Das Tool bildet das
ohne neue Modul-Insel ab:

- **Kryptoinventar** = Register „Kryptoinventar“ (`crypto_object`): Art (Zertifikat, Schlüssel, Protokoll,
  Verschlüsselung gespeicherter Daten, Bibliothek, Hardware), Verfahren und Parameter (z. B. RSA-2048; keine Schlüssel
  oder Geheimnisse eintragen), Migrationspriorität (1–5; hoch bei unsicheren Verfahren oder langer Schutzdauer, Harvest
  now, decrypt later), Verantwortliche/r, Verknüpfung mit Assets, Lieferanten und Dokumenten. Die Prüffrist läuft über
  den allgemeinen Register-Termin (Mein Tag, Erinnerungsmail).
- **Vorschläge** aus vorhandenen Daten: Verfahren und Schlüssellängen aus dem Protokoll der Schlüsseloperationen
  (verknüpft mit dem Asset), und je Cloud-Dienst ein Eintrag zum Einholen der Herstellerauskunft (CBOM).
- **Kryptostrategie, zulässige Verfahren, Ablösung**: Abschnitte 4 (Zugelassene Verfahren) und 8 (Aktualisierung und
  Quantencomputer) der Kryptografie-Richtlinie im Policy-Wizard.
- **Pflicht „Kryptostrategie und Kryptoinventar prüfen“** im Pflichtenkalender (jährlich, neben der Schlüsselrotation).
- **Nachweis**: Der Compliance-Wizard prüft das Register für ISO 27001 A.8.24, NIS-2 Art. 21 (2) h und DORA Art. 9 (4) d;
  die Erfüllung leitet sich daraus ab.
- **Umstellung auf Post-Quanten-Kryptografie**: Jeder Eintrag wird nach „Verfahren und Parameter“ eingeordnet (klassisch,
  hybrid, quantensicher, nicht betroffen, veraltet, nicht eingeordnet; Spalte „Quantenrisiko“, Hilfe unter der Liste).
  Für klassische Verfahren steht auf der Eintragsseite die Frist und kommt eine Pflicht in „Mein Tag“ (zwei Jahre
  vorher). Maßstab sind die Empfehlungen des BSI (TR-02102-1 Ausgabe 2026-01, Leitlinie zur Umstellung auf PQC vom
  11.09.2026): hohes Risiko bis Ende 2030, mittleres Risiko bis Ende 2035, klassischer Schlüsselaustausch allein
  spätestens Ende 2031. Das Risiko kommt aus der Migrationspriorität (4 und 5 = hoch, 3 = mittel, 1 und 2 = niedrig),
  sonst aus der Vertraulichkeit der verknüpften Assets (gleiche Abbildung). Ohne beides gilt das späteste Datum, und die
  Seite sagt es. Ein Eintrag ist erledigt, sobald „Verfahren und Parameter“ ein hybrides oder quantensicheres Verfahren
  nennt (zum Beispiel X25519MLKEM768 oder ML-KEM-768). Die Einordnung ist eine Textprüfung auf bekannte Verfahrensnamen
  (`CryptoAlgorithmCatalogue`); unbekannte Namen bleiben sichtbar als „Nicht eingeordnet“. Die Fristen sind
  Empfehlungen und Maßstäbe, kein Gesetz. US-Vorgaben (NIST, Stand 30.12.2026) stehen nur als Hinweis an der Seite.
  Unter der Liste steht der Stand der Einordnung (leer, nichts eingeordnet, teilweise, alles eingeordnet); ein leeres
  oder nicht eingeordnetes Inventar ist keine Entwarnung. Protokolle und Zertifikate (TLS, SSH, VPN) werden erst
  eingeordnet, wenn Schlüsselaustausch und Signatur im Text stehen, zum Beispiel „TLS 1.3, X25519, ECDSA P-256“.
  Mittlerer Schutzbedarf plus Aufbewahrung von zehn Jahren oder mehr (Verarbeitungstätigkeit des verknüpften Assets)
  zählt als hohes Risiko, weil verschlüsselte Daten heute mitgeschnitten und später entschlüsselt werden können.
  Cloud-Dienste kommen als Vorschlag ins Inventar; die Herstellerauskunft zu Verfahren und Zeitplan wird als Text unter
  „Verfahren und Parameter“ eingetragen, ein eigener Fragebogen ist dafür nicht nötig. Der CSV-Auszug enthält
  Quantenrisiko und Frist je Eintrag und dient als Umstellungsplan für den Nachweis zu A.8.24; die Fristen beschließt
  die Leitung mit der Kryptografie-Richtlinie, einzelne Einträge brauchen keine eigene Freigabe. Wartung: Die
  Verfahrensliste trägt ein Prüfdatum (`CryptoAlgorithmCatalogue::REVIEWED`); nach 15 Monaten schlägt ein Test an.
  **Risikoregister:** Ein Eintrag des Kryptoinventars kann mit Risiken verknüpft werden; die Risikoseite listet ihn dann
  mit Einordnung und Frist. So steht die Umstellungsfrist im Risikomanagement (BSI-Leitlinie PQC, Abschnitt 4.5), ohne
  dass etwas doppelt gepflegt wird. Die Risikostufe des Risikos ändert die Frist des Eintrags nicht: Schadensausmaß
  kommt aus den Assets, die Bewertung des Risikos bleibt die des Risikomanagements. **CBOM einlesen:** Unter der Liste
  nimmt „Kryptografie-Stückliste (CBOM) einlesen“ eine CycloneDX-1.6-Datei (JSON, höchstens 2 MB und 2000 Bestandteile)
  von einem Lieferanten oder Prüfwerkzeug. Zertifikate, Schlüssel, Protokolle und Verfahren werden Einträge; die Verfahren
  stehen unter „Verfahren und Parameter“, Einordnung und Frist kommen wie bei Handeingaben. Dieselbe Datei zweimal
  einzulesen legt nichts doppelt an; bestehende Einträge werden nie überschrieben. Nur Manager und Personas dürfen
  einlesen. Bestandteile, die keine Kryptografie sind, werden übergangen und gezählt. Der Aufwandsfaktor der Leitlinie
  (Zeit und Arbeit der Umstellung) ist bewusst kein Feld: die Leitlinie nennt keine Regel, wie er die Stufe ändert.
