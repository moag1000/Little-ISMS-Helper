# Roadmap

Die einzige Roadmap dieses Repositories. Pläne, Backlogs und Phasenlisten stehen nur hier; ein zweites
Dokument dieser Art entsteht nicht (`tests/Contract/SingleRoadmapContractTest.php` prüft das).
Erledigtes steht im [CHANGELOG](CHANGELOG.md), nicht hier. Die bis Dezember 2026 geführte
Phasen-Roadmap liegt unverändert in [`docs/archive/ROADMAP_bis_2026-12.md`](docs/archive/ROADMAP_bis_2026-12.md);
ihre offenen Punkte sind unten übernommen oder ausdrücklich verworfen.

Stand: 2026-12-27. Die Reihenfolge von Abschnitt 1 ist von Michel am 2026-12-26 bestätigt; in Abschnitt 2 sind 6 und 7 beschlossen (Michel, 2026-12-26), 5 und 8 noch offen.

## Zielbild, an dem jeder Punkt gemessen wird

Selbst gehostetes Mehrnormen-ISMS (ISO 27001, NIS-2, DORA, BSI, TISAX und weitere) für regulierte Organisationen
im DACH-Raum, auch für die Ein-Personen-GmbH. Leitlinien: einfach statt viel (KISS); Betrieb ohne Kommandozeile;
Oberfläche einheitlich und schnell; Daten einmal erfassen und überall wiederverwenden; Pflichten je Rolle,
möglichst unbeaufsichtigt, soweit die Norm es erlaubt; ein allgemeiner Mechanismus statt vieler Einzellösungen;
Nachweise entstehen durch den Arbeitsschritt und werden nicht getippt; KI nur als Vorschlag mit Freigabe,
standardmäßig aus; „Mein Tag“ ist der Einstieg, kein weiteres Dashboard.

## 1. Als Nächstes (Reihenfolge)

| # | Vorhaben | Kern | Vorhandene Bausteine |
|---|---|---|---|
| 1 | **Nachweis-Eingang über die Vorschlagsqueue** | Drittsysteme und Skripte der Organisation liefern Nachweise über den MCP-Zugang als Vorschlag; die Zuständigen bestätigen in „Mein Tag“; die Erfüllung wird abgeleitet. LIH fragt keine Fremdsysteme ab. Die Evidenz-Kaskade ist repariert (#1561). **Stand 2026-12-26:** gebaut ist die Annahme-Strecke (`evidence.offer`: Lieferung über `propose_draft` → Vorschlag → Annahme legt den Nachweis an der Maßnahme ab; mehrere Quellen nebeneinander, doppelte Lieferung ein Eintrag, Sammel-Annahme). Eine angenommene Lieferung altert: 13 Monate nach ihrem Prüfdatum erscheint sie in „Mein Tag“ (Gruppe Nachweis-Reverifizierung), bis eine neuere derselben Quelle sie ersetzt, sodass eine ausbleibende Lieferung ohne eigene Erinnerung auffällt. **Stand 2026-12-27:** Lieferung auch je Anforderung (an der Erfüllungszeile der Organisation, Altern und „Mein Tag“ wie bei der Maßnahme); eine angenommene Abweichung steht sofort in „Mein Tag“ (Gruppe Nachweis-Reverifizierung) und bleibt dort, bis eine neuere Aussage derselben Quelle sie ersetzt. **Stand 2027-01-02:** eine angenommene Abweichung deckelt die abgeleitete Erfüllung (50 %, wie das Audit-Urteil), solange sie die jüngste Aussage ihrer Quelle ist; „ok“ hebt nie an, Nachweise stützen, sie setzen nicht (Entscheidung, rücknehmbar). Damit ist die Position gebaut; offen bleibt nur die Prüfung des Entra-Adapters gegen einen echten Tenant (Position 7). | MCP mit OAuth, Vorschlagsqueue, `FulfillmentDerivationService`, Fristenquellen |
| 2 | **DORA-Informationsregister einreichungsreif** | **Gebaut** (ein Exportweg, vollständiges Paket nach ITS 2024/2956, Prüfliste mit Links, Pflicht im Pflichtenkalender auf dem 30. März, „Als eingereicht markieren“ erledigt sie; [docs/DORA.md](docs/DORA.md) Abschnitt 9). Die Vorlagen für Zweigstellen, gruppeninterne Verträge und Konzernhierarchie (B_01.03, B_02.03, B_03.03, Gruppenzugehörigkeit in B_01.02) bleiben leer: für Einzelunternehmen richtig, für Konzerne nicht; gebaut wird erst, wenn ein Konzern das Register führt. Offen, hängt an Dritten: Prüfung des Pakets mit dem Werkzeug der Aufsicht und Bestätigung der Taxonomie-Fassung durch die BaFin vor dem Fenster 2027. | `DoraRoiCsvExporter`, `RecurringDutyCatalog` |
| 4 | **Anmeldung in der Oberfläche einrichten** | OIDC und SAML auf einer Admin-Seite statt per Umgebungsvariable. **Stand 2027-01-02:** gebaut sind OIDC-Anbieter (Admin > Single Sign-On) und die SAML-Einrichtung (Unterseite „SAML-Anmeldung“, Dienstzertifikat, Metadaten, nur Super-Admin); Konten aus SAML- und Azure-Anmeldung bekommen wie alle den Rechtesatz ihrer Rolle. Offen: die Azure-OAuth-Anmeldung (`AZURE_CLIENT_*`) bleibt Umgebungsvariable; Entra geht über einen OIDC-Anbieter in der Oberfläche. Kein LDAP, kein SCIM. WebAuthn: Gerüst entfernt (kein Anmelde- und Registrierweg, nur Etiketten); als eigene spätere Position wieder aufnehmbar (Bibliothek, Registrierung, Anmeldung, Sicherheits-PR). | `SsoEnforcementSubscriber`, MFA-Pflicht je Rolle |

## 2. Danach: beschlossen und offen

| # | Vorhaben | Frage |
|---|---|---|
| 5 | Betriebsweg für die Mini-GmbH (Installation, Update, Sicherung ohne Kommandozeile) | Erst prüfen, was Installer und Quick-Fix heute leisten. Hosting- oder Supportangebot: offen, bisher kein Partner (Michel, 2026-12-26). |
| 6 | CRA-Herstellermeldung als weitere Meldeart im Fristenplaner | **Gebaut** (Fristen, Einordnung, Meldezeit als Nachweis; [docs/NIS2.md](docs/NIS2.md) Abschnitt 10). Offen: Text der Meldung, sobald die Durchführungsrechtsakte das Format der ENISA-Plattform festlegen. |
| 7 | Ein Abrufadapter als Referenzfall (Entra/M365: Nutzer, MFA, Rollen) | **Gebaut** (MFA-Registrierung, bedingter Zugriff und Zahl der Globalen Administratoren als Nachweise, monatlich und auf Knopfdruck, nur Zahlen; [SUGGESTION_QUEUE.md](docs/features/SUGGESTION_QUEUE.md)); bewusst nicht: inaktive Konten (breites Leserecht, Lizenz) und Abgleich mit Personen. Offen: Prüfung gegen ein echtes Verzeichnis. **Beschlossen**: Die Grenze „kein Abruf aus Fremdsystemen“ fällt für genau diesen einen Adapter und sonst nicht. Er schreibt wie Nr. 1 nur Vorschläge. Reihenfolge: erst Nr. 1, dann 7. |
| 8 | Externer Penetrationstest | Offen, Entscheidung Michel (Budget und Zeitpunkt). Sinnvoll erst nach 1 bis 4. |

## 3. Fachliche Lücken (kleiner, nach Bedarf einzeln)

Quelle: Abgleich der alten Roadmap mit dem Code am 2026-12-26 (Suche, nicht ausgeführt).

- DORA-Hauptvorfall: Vorschlag je Kriterium ist da, mit eigenen optionalen Feldern für Anteile, Ausfallzeit, Mitgliedstaaten, unbefugten Zugriff und Reaktion (Delegierte VO (EU) 2024/1772). Die Einstufung setzt weiter eine berechtigte Person.
- BSI IT-Grundschutz 200-3: Gefährdungsübersicht je Zielobjekt ist da ([docs/BSI.md](docs/BSI.md) Abschnitt 9a). Namen der 47 Gefährdungen am Original geprüft (2026-12-27); Kurztexte und englische Namen sind eigene Formulierungen. „Unerheblich“ je Gefährdung und Objekt ist ein Registereintrag mit Begründung und Wiedervorlage (**gebaut**); eine Zuordnung Gefährdung → Grundwert gibt das BSI nicht vor (Liste: Nummer, Begriff, Definition) und wird nicht erfunden, die Objektseite zeigt den Schutzbedarf des Objekts.
- TISAX: Geltungsbereich, Label und Prüfziel sind als Register „TISAX-Labels“ da ([TISAX-Onboarding](docs/user-guide/TISAX_ONBOARDING.md) 4a); Prüfziel→ISA-Katalog, Label-Hierarchie und Erneuerungsvorlauf (24 Monate) am Handbuch 2.8 geprüft. KRITIS: Schwellenprüfung für alle Anhänge 1 bis 9 **gebaut** ([docs/NIS2.md](docs/NIS2.md) 10b); offen: Sonderregeln (gemeinsame Anlagen, Stichtage) und Nachweiszyklus. Reihenfolge der fünf Fachpakete nach Marktbedarf (Michel, 2026-12-27): NIS-2-Betroffenheit (**gebaut**, [docs/NIS2.md](docs/NIS2.md) Abschnitt 10a), KRITIS-Schwellen (**gebaut**, Anhänge 1 bis 9), BSI 200-3 (**gebaut**), TISAX-Geltungsbereich (**gebaut**), Personenbezug der Verantwortlichen (**schon umgesetzt**).
- Post-Quanten-Umstellung: **gebaut** im Kryptoinventar (Einordnung nach Verfahren, Frist als BSI-Maßstab, Pflicht in „Mein Tag“, [docs/user-guide/REGISTER.md](docs/user-guide/REGISTER.md)). Verbindung zum Risikoregister (Verknüpfungsfeld, Risikoseite zeigt die Frist) und Einlesen eines CBOM (CycloneDX 1.6) **gebaut**. Bewusst nicht gebaut: der Aufwandsfaktor der BSI-Leitlinie (Abschnitt 4.5), weil sie keine Regel nennt, wie er die Stufe ändert, und ein Feld ohne Regel nur Daten ohne Verbraucher wäre. Offen: weitere Verfahrensnamen nach Funden aus der Praxis; die Fristen werden geprüft, sobald BSI oder NIST sie ändern (NIST hat sie am 30.12.2026 vorgezogen).
- Maturity-Aggregation und Heatmap darstellen; ROI-Zähler verdrahten; Hartkodiertes Deutsch in Texten bereinigen.
- Personenbezug der Verantwortlichen: geprüft 2026-12-27, bereits umgesetzt (Person-Felder samt Stellvertretung an `CorrectiveAction`, `AuditFinding`, `ManagementReview` in Formular, Seiten und Fristenquellen). `CorporateGovernance` hat kein Verantwortlichenfeld (nur den Ersteller als Systemakteur). Stellvertretungen zählen in allen Fristenquellen, deren Datensatz welche führt (Test `deputiesOfTheHolderAreNamed` hält das fest).
- OSCAL-Import, erst wenn der Bedarf aus Grundschutz++ konkret ist. VNA-Import (verinice Classic): erst den Bedarf belegen.

## 4. Qualität und Wartbarkeit (laufend)

Offene Befunde der Stichprobe und der Katalogprüfung vom 2026-12-26; jeder Fund wird zuerst ein Testfall.

- Tests, die eine Lücke festschreiben: die Zählungen statt Invarianten in `NistIsoQualityTest`; Voter-Tests: jeder Voter in `src/Security/Voter` hat einen Test (Rollen, fremder Mandant, Lese-Rollen bei Schreibattributen, Abstain); `NotificationChannelVoter` nur über `TenantScopeVoterMatrixTest`. Einzelfunde zuerst als Testfall.
- Inline-Styles in Templates: von 1091 auf 780 gesenkt (Zählung 2027-01-02, #1634, #1636 und dieser PR; Breiten, Höhen, Abstände und Farben als `u-*`-Klassen in `app.css`). Bleiben bewusst: PDF- und E-Mail-Vorlagen (dompdf und Mail-Clients kennen keine Klassen), `quick_fix` (eigenständige Seite) und `dev`, etwa 190 Stellen mit Twig-Wert (Balkenbreiten, Heatmap-Farben) und die Einzelwerte (Spaltenbreiten, `transform-origin` in SVG), bei denen eine Klasse nur den Ort wechseln würde. Neue Wiederholungen werden Klassen mit Tokens (`app.css`: `text-fg-3`, `stat-tone-*`, `tint-box-*`).
- Englische Fehlertexte der maschinenlesbaren JSON-Endpunkte (Bulk-Aktionen: `Invalid CSRF token`, `No items selected` …, rund 190) bleiben bewusst; sie tragen Statuscodes und werden von Skripten und Tests gelesen. Offen sind nur die wenigen, die eine Seite anzeigt (Mapping-Qualität, Dashboard-Layout, Mandanten-Kontext); sie nennen außerdem zum Teil `$e->getMessage()` im Klartext.
- NIS-2 Art. 21(2)(d),(e) → BSI, offen: die IT-Grundschutz↔NIS-2-Zuordnungen (104 Paare) sind als eigene Zuordnung geführt (`derived_expert_review`), nicht mehr als amtliche; sie zählen erst, wenn sie zentral geprüft und mit Beleg freigegeben sind. Offen bleibt der Beleg: gibt es eine amtliche BSI-Zuordnung (der Leitfaden war nicht abrufbar, im Repositorium der Stand-der-Technik-Bibliothek steht keine), wird sie als eigene Bibliothek geführt. Ebenfalls offen: Vorschlag ORP.5 für (d) aus der Panel-Lücke. Erledigt (2027-01-02): C5:2026 SSO-01 → (d) und DEV-01 → (e) auf `subset`, OIS-08 → (d) auf `medium`.
- Herkunft in Mapping-Bibliotheken: 41 weitere Fixtures führen in `state_history` Schritte „review/approved“ mit Akteuren `reviewer-2`/`ciso-signoff`, ohne Beleg (bei den Grundschutz- und C5-2026↔NIS-2-Bibliotheken bereinigt; `src/` liest das Feld nicht). Der Herkunftswert im `MappingQualityScoreService` hängt sonst an Textteilen („bsi“, „official“, „iso “) des Freitextes `primary_source`: nur die eigenen Kennungen (`derived_*`) sind davon ausgenommen; eine ausdrückliche Kennungsliste statt Textvergleich braucht eine Durchsicht aller Fixtures.
- Umschreibungen (ae/oe/ue) in Quellcode-Prosa und Beispieldaten; Wortliste des Richtlinien-Vertragstests auf alle Übersetzungen ausweiten statt neuer Prüfung.
- Große Controller mit Tests zuerst zerlegen (Richtlinien-Assistent: Controller 642 auf 514 Zeilen, Kontext in `WizardStepViewData`/`WizardResultViewData`; Compliance-Assistent 693 auf 617, `WizardSnapshotFactory`/`UnavailableWizardCatalogue`, offen `importMappingLibrary` und Gap-/PDF-Aufbau; Einrichtungsassistent: Controller 1703 auf 1428 Zeilen in vier Schnitten (Datenbank-Vorbelegung, Waisen-Zuordnung, Backup-Upload, Schema-Anlage), weiter mit Schritt-2-Speichern und Schritten 8 bis 10). Karten-Migration der Templates bei jeder Berührung (Rest etwa 230 Dateien, Ziel über 90 %).
- Doku-Reste: TISAX-Spalteninventar und GSTOOL-Walkthrough sind gegen Code geprüft und korrigiert, persönliche Pfade in der Doku gibt es nicht mehr (Stichprobe 2027-01-02). Offen: tote Dateiverweise in Entwurfsspezifikationen (`docs/superpowers/specs/2026-05-26-multi-tenant-user-assignment.md`, `docs/plans/policy-wizard/`) nachziehen oder als Entwurf kennzeichnen.
- Testabdeckung Richtung 60 % (Warnschwelle der CI: 40 %), nur dort, wo Verhalten geprüft wird.

## 5. Zurückgestellt, nur bei konkretem Bedarf

Passt nicht zum Zielbild der Ein-Personen- bis Mittelstands-Organisation oder ist teuer im Betrieb.

- Konzern-Konfiguration: Holding-Obergrenzen und -Untergrenzen für Risikoappetit und Passwortregeln, Pflicht-Frameworks per Holding, Matrix-Organisation, konsolidierte Finanz-KPIs. Die Grundlagen stehen (Mandantenhierarchie, `TenantSettingResolver`).
- Schema-Konfigurierbarkeit: Risikomatrix-Größe, Vertraulichkeitsstufen als Entität, erweiterbare Incident-Kategorien, konfigurierbare Vier-Augen-Aktionen, Control-Maturity 0–5, Workflow-Schritt-SLAs.
- White-Label, Mandanten-eigene Rollen-Builder (Rollen sind derzeit global).

## 6. Bewusst nicht

Ein Konnektor je Fremdsystem (die einzige Ausnahme ist der eine Entra/M365-Adapter, Nr. 7); breites Cloud-Monitoring; LDAP und SCIM; ein weiteres Dashboard (auch für Auditoren und Leitung); freie Zusatzfelder; ein eigener KI-Agent (MCP und Vorschlagsqueue sind die Linie); Slack- und Teams-Anbindung; GraphQL und ein Integrations-Marktplatz; Kubernetes und Helm; Echtzeit-Zusammenarbeit; Multi-Cloud-Betrieb; weitere Sprachen, solange keine Pflege gesichert ist; Feste gesetzliche Fristen (DSGVO 72 h, NIS-2 24/72 h, DORA 4 h) konfigurierbar machen.

## Regeln für diese Datei

- Neue Wünsche, Befunde und Pläne kommen hierher (oder in ein Issue), nicht in ein neues Dokument.
- Ein Punkt verlässt die Datei, sobald er ausgeliefert ist; der CHANGELOG erzählt ihn weiter.
- Normen, Fristen und Rechtsaussagen nur mit Primärtext und Ausgabe; ISO-Wortlaut steht nicht im Repository.
- Keine Mitbewerbernamen und keine Angaben zu einzelnen Installationen.
