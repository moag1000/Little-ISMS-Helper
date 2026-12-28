# Einstieg für Umsetzer ohne InfoSec-Erfahrung

Für IT-Admins, QM-Beauftragte (ISO 9001) und alle, die ein ISMS nach ISO 27001 nebenher aufbauen sollen, ohne ISB oder CISO im Haus. Die Anleitung folgt dem Weg, den das Tool selbst vorgibt, und zieht die Parallelen zu ISO 9001.

> Dasselbe in Bildern: [kleine GmbH, eine Person für alles](sichtwechsel/small-company.md) und
> [QM-Beauftragter, neu im ISMS](sichtwechsel/quality-manager.md)

## 1. Nach dem Login

Wohin Sie nach dem Login kommen, hängt von Ihrer Rolle ab:

| Rolle | Landeseite |
|---|---|
| Benutzer (ROLE_USER), Auditor, Risikoeigner | **Mein Tag**: Ihre Pflichten und Fristen |
| Administrator, Manager | **Dashboard** |
| CISO, ISB, Risk Manager, Compliance Manager, DSB, BCM-Beauftragter, Leitung | das eigene Persona-Dashboard, siehe [Persona-Dashboards](user-guide/PERSONA_DASHBOARDS.md) |

Rufen Sie `/` direkt auf, erscheint zunächst die **Willkommensseite** mit dringenden Aufgaben, offenen Compliance-Wizards und den aktiven Modulen. Mit dem Haken „Beim nächsten Login direkt zum Dashboard“ überspringen Sie sie künftig.

![Welcome-Screen](sichtwechsel/img/guides/startseite.png)

### Der geführte Weg: die ISMS-Reise

Auf dem **Dashboard** zeigt die Karte „ISMS-Implementierung“ die sieben Phasen einer ISO-27001-Einführung mit Fortschritt und dem **nächsten Schritt**. Eine Phase bleibt gesperrt, bis die vorherige abgeschlossen ist. Ein Klick führt zur passenden Seite. Mit **Fortschritt ausblenden** verschwindet die Karte; **Implementierungsfortschritt anzeigen** holt sie zurück.

Solange der Fortschritt unter 50 % liegt und der Einrichtungs-Assistent Assets vorbelegt hat, steht auf dem Dashboard zusätzlich die Liste **Ihre erste Stunde — 4 Schritte zum Audit-Draft**: Assets prüfen, Risiken bewerten, Controls bewerten, SoA-Entwurf exportieren.

| Phase | Wo (Seitenleiste) | ISO 27001 | Parallele in ISO 9001 |
|---|---|---|---|
| Kontext verstehen | ISMS Kern > **ISMS Kontext** | 4.1–4.3 | identisch zu Kapitel 4 |
| Assets inventarisieren | Assets & Risiken > **Assets** | 8.1 | Infrastruktur (7.1.3) |
| Risiken bewerten | Assets & Risiken > **Risiken** | 6.1 | Risiken und Chancen (6.1), hier mit 5×5-Matrix |
| Controls zuordnen | ISMS Kern > **SoA (Anwendbarkeitserklärung)** | 6.1.3 | Prozesslandkarte plus Korrekturmaßnahmen |
| Notfall planen | Geschäftskontinuität | A.5.29–A.5.30 | neu gegenüber 9001 |
| Nachweisen | Compliance > **Audits**, **Managementbewertungen** | 9.2–9.3 | internes Audit, identisch |
| Verbessern | Compliance > **Korrekturmaßnahmen (Cl. 10.1)** | 10.1–10.2 | KVP und CAPA, identisch |

Die Brücke zwischen beiden Normen steht unter Hilfe & Ressourcen > **ISO 9001 → 27001 Brücke**, Fachbegriffe unter **Glossar**.

## 2. Die Seitenleiste

| Eintrag | Inhalt |
|---|---|
| Mein Tag, Aktivität | oben in der Seitenleiste, ohne Untermenü |
| Mein Cockpit | die Persona-Dashboards, nur mit einer Persona-Rolle |
| Dashboard | Startseite, Dashboard, Analytics (ab Manager) |
| ISMS Kern | Kontext, Interessierte Parteien, Register, SoA, Wirksamkeits-Monitor, Import, Ziele |
| Assets & Risiken | Assets, Lieferanten, Standorte, Personen, Risiken, Risikomatrix, Risikobereitschaft, Behandlungspläne |
| Geschäftskontinuität | Geschäftsprozesse, BC-Pläne, BC-Übungen, Krisenstab |
| Datenschutz & DSGVO | Verarbeitungstätigkeiten, DSFA, Drittlandübermittlungen, Datenschutzverletzungen, Einwilligungen, Betroffenenrechte |
| Tägliche Arbeit | Dokumente, Änderungsanträge, Workflows, Vorfälle, Schwachstellen, Patches, Pflichtenkalender, Vorschläge, Vier-Augen-Inbox |
| Compliance | Frameworks und Mapping, Audits, Schulungen, Leitungsentscheidungen, Managementbewertungen, Compliance-Wizard, Policy-Wizard, NIS2, DORA |
| Administration | Admin-Hub (ab ROLE_ADMIN) |
| Hilfe & Ressourcen | ISO 9001 → 27001 Brücke, Glossar, Tastenkürzel |

Menüpunkte erscheinen nur, wenn das Modul aktiv ist und Ihre Rolle es erlaubt (Administration > System > Module). Die **Anzeigedichte** unten in der Seitenleiste (Einfach, Standard, Experte) blendet seltene Einträge aus; die Vier-Augen-Inbox, die Richtlinien-Bestätigungen und die Lieferanten-Fragebögen stehen zum Beispiel erst auf „Experte“. Strg/Cmd+K öffnet die Suche mit Befehlen.

## 3. Modul für Modul

### Kontext und Interessierte Parteien

Der Kontext hat beim ersten Aufruf einen Leerzustand mit einem Button zum Anlegen und einer Checkliste zu den Klauseln 4.1 bis 4.4. Das Formular nimmt Scope, Ausschlüsse, externe und interne Themen, rechtliche und vertragliche Anforderungen auf.

Interessierte Parteien pflegen Sie **strukturiert** im eigenen Modul (Typ, Wichtigkeit, Anforderungen, Kommunikation). Die Nachweise der Normkapitel 4.1 bis 7.4 führen Sie im **Register** (ISMS Kern > Register); Vorschläge dafür kommen aus vorhandenen Datensätzen. Siehe [Register](user-guide/REGISTER.md).

### Assets

Assets > **Neu**. Wichtige Felder:

- **Asset-Typ**: Information, Software, Hardware, Service, Personal, Physisch oder KI-Agent. Unter „Weitere Felder“ wählen Sie bei Bedarf einen **Sub-Typ**, den Ihre Organisation unter Administration pflegt.
- **Eigentümer**: ein Benutzer oder eine Person, vorbelegt mit Ihnen. Eine Abteilung ist kein Eigentümer; wählen Sie die verantwortliche Person.
- **Standort**: muss zuvor unter Standorte angelegt sein (Administration > Organisation > Standorte oder Assets & Risiken > Standorte).
- **Vertraulichkeit, Integrität, Verfügbarkeit**: je 1 bis 5. Bei Vertraulichkeit heißt das 1 öffentlich, 2 intern, 3 vertraulich, 4 streng vertraulich, 5 geheim. Zu jedem Feld gibt es einen Tooltip mit Beispielen.
- **Anschaffungswert** und **Aktueller Wert**: optional.
- **Abhängigkeiten (Upstream)**: legt Abhängigkeiten zwischen Assets fest. Der Schutzbedarf vererbt sich nach dem Maximumprinzip.

![Asset-Anlage-Form](sichtwechsel/img/guides/asset-anlegen.png)

### Lieferanten

Lieferanten bewertet das Tool wie die Lieferantenbewertung in ISO 9001 Kapitel 8.4. Der Fragebogen läuft über Assets & Risiken > **Lieferanten-Fragebögen**. Den AVV tragen Sie am Lieferanten ein: „AVV vorhanden“ mit dem Datum „AVV unterschrieben am“ (DSGVO Art. 28). Weitere Unterauftragnehmer erfassen Sie als DORA-Unterauftragnehmer, nicht im Freitext.

### Risiken

Risiken > **Neu**. Das Formular führt durch Grundinformationen, inhärentes Risiko, Restrisiko, Behandlung und Akzeptanz.

- **Betroffenes Asset**: Legen Sie Assets vorher an, sonst bleibt die Auswahl leer.
- **Gefährdung** (Bedrohung, z. B. Feuer) und **Schwachstelle** (z. B. keine Brandmelder) sind zwei Felder; das Risiko entsteht aus beiden. Mit dem Modul „Vulnerability & Threat Intelligence“ wählen Sie stattdessen einen erfassten Eintrag aus (**Verknüpfte Threat Intelligence**, **Verknüpfte Schwachstelle (CVE)**).
- **Elementare Gefährdung (BSI 200-3)**: nur mit dem Modul BSI IT-Grundschutz; die Seite Compliance > **Elementare Gefährdungen** zeigt je Asset die 47 Gefährdungen und legt daraus Risiken an, siehe [BSI](BSI.md).
- **Inhärentes Risiko** (Brutto): Eintrittswahrscheinlichkeit und Schadensauswirkung, je 1 bis 5, **vor** Maßnahmen. Eine Mini-Heatmap zeigt das Band live. Die Bandgrenzen legt Ihre Organisation unter Administration > Audit & Compliance > **Risikokriterien** fest.
- **Restrisiko** (Netto): dieselben Skalen **nach** umgesetzten Maßnahmen. Solange nichts umgesetzt ist, lassen Sie die Felder leer.
- **Behandlungsstrategie** und **Behandlungspläne**: Maßnahmen eines Risikos hängen am Risiko (eine Liste); der Plan übernimmt sie.
- **Akzeptanz**: Wer ein Restrisiko akzeptiert, stellt einen Akzeptanzantrag; ihn genehmigt die zuständige Stufe. Die Felder dazu setzt der Ablauf, nicht Sie von Hand.

![Risiko-Anlage-Form](sichtwechsel/img/guides/risiko-anlegen.png)

### Schwachstellen und Vorfälle

**Schwachstellen** (Tägliche Arbeit) sind technische Befunde mit optionaler CVE-Nummer und CVSS-Wert. Eine Schwachstelle ohne CVE (z. B. zu kurze Passwortregel) legen Sie ohne CVE an. Bei aktivem Modul „Vulnerability & Threat Intelligence“ verknüpfen Sie ein Risiko mit einer Schwachstelle im Risikoformular; sonst beschreiben Sie sie im Feld „Schwachstelle“.

**Vorfälle**: Bei aktivem Modul `nis2_dora` enthält das Formular den Abschnitt zur NIS2-Meldung samt Fristen. Eine Datenschutzverletzung melden Sie über den Assistenten für Art. 33 DSGVO. Risiken eines Vorfalls ordnen Sie am Vorfall zu.

### SoA und Controls

ISMS Kern > **SoA (Anwendbarkeitserklärung)**. Die 93 Controls aus Anhang A sind Stammdaten. Fehlen sie, lädt der Button **ISO 27001 Annex A Controls laden** sie ein. Pro Control legen Sie fest:

1. **Anwendbar** oder **Nicht anwendbar**. „Nicht anwendbar“ braucht eine **Begründung**; ohne sie meldet die SoA „Keine Begründung hinterlegt“.
2. Umsetzungsstatus und Nachweis (Dokument, verknüpfter Datensatz).

Mehrere Controls ändern Sie über die Auswahl in der Liste (Sammelaktion für die Anwendbarkeit). Der Filter **Nur wesentliche Controls (KMU)** zeigt 31 von 93 Controls und ist für kleine Unternehmen gedacht. Exportiert wird über **PDF Export** (mit **Vorschau**) oder **HTML Export**. Welche Controls eine Anforderung erfüllen und wie sich der Erfüllungsgrad berechnet, steht in [Erfüllung aus Daten](user-guide/ERFUELLUNG_AUS_DATEN.md).

### Dokumente, Audits, Schulungen

- **Dokumente** (Tägliche Arbeit): Status Entwurf, In Prüfung, Freigegeben, Veröffentlicht, Archiviert; Freigaben laufen über den Lebenszyklus, siehe [Status-Lebenszyklus](user-guide/STATUS_LIFECYCLE.md). Nachweisdokumente hängen Sie im Control an (Feld Nachweisdokumente).
- **Audits** (Compliance > Audits & Reviews): Audit-Programm, Audit, Checkliste, Findings, Korrekturmaßnahmen. Das entspricht dem internen Audit nach ISO 9001, Kapitel 9.2.
- **Schulungen** (Compliance > Schulungen): Pflichtschulungen mit Teilnahmenachweis.

### Geschäftskontinuität

Geschäftsprozesse (mit BIA und RTO/RPO), BC-Pläne, BC-Übungen und Krisenstab. RTO = Recovery Time Objective, RPO = Recovery Point Objective. Der Bereich ist in ISO 9001 neu; ISO 22301 liefert die Norm dazu.

### Compliance-Frameworks

Compliance > **Compliance Frameworks** zeigt je geladenem Framework Erfüllungsgrad und Lücken. Ein neues Framework laden Sie wie in [Compliance-Frameworks laden](COMPLIANCE_FRAMEWORKS_GUIDE.md) beschrieben; auf neuen Instanzen genügt der Schnellstart-Button. Der **Compliance Wizard** prüft Ihre Daten gegen die Normen und nennt konkrete Lücken, siehe [Compliance-Wizard](user-guide/COMPLIANCE_WIZARD.md).

![Compliance-Wizard](sichtwechsel/img/guides/compliance-wizard.png)

## 4. Beispiel: Neuer Laptop für den CFO

1. **Standort prüfen**: Assets & Risiken > Standorte. Fehlt „HQ Frankfurt“, legen Sie ihn an.
2. **Asset anlegen**: Assets > Neu. Name „Laptop CFO“, Typ **Hardware**, Eigentümer der CFO oder die IT-Leitung, Standort wählen. Schutzbedarf: Finanzdaten, also Vertraulichkeit 4, Integrität 4, Verfügbarkeit 3. Speichern.
3. **Risiko anlegen**: Risiken > Neu. Betroffenes Asset „Laptop CFO“, Gefährdung „Diebstahl“, Schwachstelle „Nutzung im öffentlichen Nahverkehr“. Bruttowerte setzen, Restrisiko leer lassen, Strategie „Reduzieren“.
4. **Controls zuordnen**: SoA, Filter Kategorie „Technologische“ (z. B. A.8.1 Endgeräte). Control als anwendbar markieren und Nachweis (Gerätesteckbrief, Richtlinie) anhängen.
5. **Schulung prüfen**: Compliance > Schulungen. Ist die Schulung zur mobilen Nutzung Pflicht, steht sie dort mit Frist.

Fertig ist das Asset erst, wenn Risiko, Control und Nachweis dranhängen. Die Anzeige „Erfüllung“ im Dashboard und im Compliance-Wizard zeigt, was noch fehlt.

## 5. Wo Sie Hilfe bekommen

- **Touren**: Benutzermenü oben rechts, Eintrag „Tour neu starten“ (bei mehreren passenden Touren „Tour nach Rolle wählen“). Jede Rollentour führt in drei bis sechs Schritten durch eine Aufgabe an echten Datensätzen Ihrer Organisation; wer sie verlässt, setzt sie über „Tour fortsetzen“ fort.
- **Vorschläge** (Tägliche Arbeit > Meine Inbox): das Tool schlägt aus Ihren Daten Zuordnungen und Entwürfe vor; Sie übernehmen oder lehnen ab. Siehe [Vorschläge](user-guide/VORSCHLAEGE.md).
- **Alva-Hinweise**: kurze Tipps auf Detailseiten, gesammelt in der **Alva-Inbox**.
- **Mein Tag**: Pflichten und Fristen mit Verantwortlichen, siehe [Mein Tag](user-guide/MEIN_TAG.md).
- Alles Weitere, was Sie als Betreiber tun müssen: [Admin-Handbuch](ADMIN_GUIDE.md).

Nach einer halbtägigen Einweisung zu Risikodenken, SoA-Logik und dem Zusammenhang Asset, Risiko, Control, Vorfall arbeiten Sie sicher im Tool. Risikobewertung und die „Nicht anwendbar“-Begründungen der SoA sollten Sie anfangs mit einem Berater oder DSB durchsprechen.
