# Little ISMS Helper: Lösungsbeschreibung

Was die Anwendung löst, aus welchen Bausteinen sie besteht und wie Daten zwischen ihnen fließen. Bedienung, Installation
und Coderegeln stehen an anderer Stelle: [Dokumentationsübersicht](../README.md), [Quickstart](../QUICKSTART.md),
[`CLAUDE.md`](../../CLAUDE.md).

## 1. Problem und Ansatz

Kleine und mittlere Organisationen führen ihr ISMS oft in Tabellen und Einzeldokumenten. Daraus entstehen vier Probleme:

- **Mehrfacherfassung.** Dieselbe Maßnahme wird für ISO 27001, NIS2 und TISAX je einmal dokumentiert.
- **Fehlende Verknüpfung.** Welcher Vorfall welches Risiko bestätigt und welche Maßnahme betroffen war, steht nirgends.
- **Nachweise von Hand.** Vor jedem Audit werden Stände und Belege neu zusammengetragen.
- **Übersehene Fristen.** Reviews, Meldungen und Freigaben hängen an einzelnen Personen und Kalendern.

Die Anwendung hält alle ISMS-Daten in einem verknüpften Modell. Eine Angabe hat genau einen Ort; was sich daraus ergibt
(Erfüllungsgrad, Kennzahl, Frist, Bericht), wird berechnet und nicht ein zweites Mal gepflegt.

## 2. Fachliche Bausteine

Optionale Bausteine sind Module, die jede Organisation einzeln schaltet
([Anleitung](../user-guide/MODULE_AKTIVIERUNG.md), Definitionen in `config/modules.yaml`).

| Baustein | Zentrale Datensätze (`src/Entity/`) | Optional |
|---|---|---|
| Assets und Schutzbedarf | `Asset`, `Location`, `Person` | Standorte, Personen |
| Risikomanagement | `Risk`, `RiskTreatmentPlan`, `RiskAppetite` | Behandlungspläne, Risikoappetit |
| Controls und SoA | `Control` (93 Annex-A-Controls je Organisation) | nein |
| Vorfälle | `Incident` | nein |
| Audits und Verbesserung | `InternalAudit`, `AuditChecklist`, `AuditFinding`, `CorrectiveAction` | Korrekturmaßnahmen |
| Führung | `ISMSContext`, `ISMSObjective`, `IsmsRegisterEntry`, `ManagementReview`, `ManagementDecision` | nein |
| Dokumente und Richtlinien | `Document`, `PolicyTemplate` | nein |
| Normen | `ComplianceFramework`, `ComplianceRequirement`, `ComplianceMapping`, `ComplianceRequirementFulfillment` | ja (`compliance`) |
| Business Continuity | `BusinessProcess`, `BusinessContinuityPlan`, `BCExercise`, `CrisisTeam` | ja (`bcm`) |
| Datenschutz | `ProcessingActivity`, `DataProtectionImpactAssessment`, `DataBreach`, `DataSubjectRequest`, `Consent` | ja (`privacy`) |
| Lieferanten | `Supplier`, `SupplierQuestionnaire` | ja (`suppliers`) |
| Schulungen | `Training` | ja (`training`) |
| Schwachstellen und Patches | `Vulnerability`, `Patch`, `ThreatIntelligence` | ja |

## 3. Wie Daten wiederverwendet werden

### Erfüllung einer Anforderung

`FulfillmentDerivationService` schreibt als einzige Stelle den Erfüllungsgrad. `FulfillmentRuleEngine` leitet ihn für jede
Organisation aus ihren eigenen Daten ab: Reifegrade, Controls, Datensätze, freigegebene Mappings. Das jüngste Urteil aus einem
berichteten Audit begrenzt den Wert. Abweichungen sind Übersteuerungen mit Begründung und Prüfdatum. Die vollständige Regel
steht in [Erfüllung aus Daten](../user-guide/ERFUELLUNG_AUS_DATEN.md).

```mermaid
flowchart LR
    C[Controls / SoA] --> R[FulfillmentRuleEngine]
    D[Datensätze: Schulungen, Audits, Entscheidungen …] --> R
    M[Freigegebene Mappings] --> R
    G[Reifegrade, z. B. TISAX-Import] --> R
    R --> F[Erfüllungsgrad je Anforderung]
    F --> K[Kennzahlen, Gap-Report, Audit-Paket]
```

### Weitere Beispiele

| Angabe | Wirkt auf |
|---|---|
| Wiederanlaufzeit (RTO) eines Geschäftsprozesses | vorgeschlagene Verfügbarkeit der unterstützenden Assets (`ProtectionRequirementService`) |
| Schutzbedarf eines Assets | abhängige Assets nach dem Maximumprinzip (`AssetDependencyService`) |
| Vorfall an einem Asset | Wirksamkeit und Review-Bedarf der Controls, die das Asset schützen |
| Datenpanne an einem Vorfall | Entwurf der Datenschutzverletzung |
| Datumsfeld mit Pflicht | Mein Tag, Sammelmail, Glocke (`DeadlineSource`, `ResponsibilityResolver`) |

Das Restrisiko bewertet eine Person. Das Tool schlägt Werte vor, setzt sie aber nicht. Das gilt für alle Ableitungen, die ein
Urteil brauchen: Sie laufen über die [Vorschlags-Queue](../user-guide/VORSCHLAEGE.md) und gelten erst nach Annahme. Die geprüften
Beziehungen zwischen den Modulen beschreibt die [Data-Reuse-Analyse](DATA_REUSE_ANALYSIS.md), die Mappings zwischen Normen
[Cross-Framework-Mappings](CROSS_FRAMEWORK_MAPPINGS.md).

### Geschätzte Ersparnis

Die Compliance-Ansichten zeigen eingesparte Stunden als Schätzung: vier Stunden je Datenquelle, die eine Anforderung belegt
(`ComplianceMappingService::calculateDataReuseValue()`). Das ist eine feste Annahme, kein gemessener Wert.

## 4. Technischer Aufbau

| Schicht | Technik |
|---|---|
| Backend | PHP 8.5, Symfony 7.4 LTS, Doctrine ORM |
| Datenbank | MySQL 8.0+ oder MariaDB 10.6+ |
| Oberfläche | Twig, Stimulus und Turbo, Bootstrap 5.3 mit FairyAurora, Chart.js |
| Schnittstellen | REST (API Platform, OpenAPI), MCP unter `/mcp` |
| Exporte | Dompdf (PDF), PhpSpreadsheet (Excel), PhpWord (Word) |
| Hintergrund | Symfony Messenger und Scheduler |
| Tests | PHPUnit, Vitest, Playwright; Qualitäts-Gates in der CI |

Controller nehmen Anfragen an, prüfen Rechte und rufen Services auf; die Fachlogik liegt in `src/Service/`. Regeln, die für
jeden Schreibweg gelten müssen (Formular, REST, MCP, Import, Wiederherstellung), hängen an der Entity oder am zentralen
Service, nicht am einzelnen Controller.

### Querschnittsthemen

| Thema | Umsetzung |
|---|---|
| **Organisationen trennen** | Datensätze einer Organisation tragen `tenant_id`; ein Doctrine-Filter begrenzt Abfragen in der Web-Anfrage, Voter prüfen einzelne Datensätze. Hintergrundaufgaben übergeben die Organisation ausdrücklich. Kataloge (Normen, Rollen, Vorlagen) sind gemeinsam. Alle Organisationen teilen sich eine Datenbank |
| **Konzern** | Konzernrollen lesen über `Group\HoldingScope` die Tochterorganisationen, ohne dort zu schreiben ([Konzernstruktur](../CORPORATE_STRUCTURE.md)) |
| **Rechte** | Rollenhierarchie USER, AUDITOR, MANAGER, ADMIN, SUPER_ADMIN, dazu Fachrollen (CISO, ISB, Datenschutz …) und einzelne Berechtigungen. Auditoren und Konzernrollen lesen nur. Die Rolle „Leitung“ wird ausdrücklich vergeben, Admins erben sie nicht |
| **Anmeldung** | Lokal, OIDC, Azure, SAML; TOTP als zweiter Faktor ([Einrichtung](../setup/AUTHENTICATION_SETUP.md)) |
| **Statusübergänge** | Symfony Workflow hinter `LifecycleService::transition()` mit Rollen, Begründung und Vier-Augen-Prinzip ([Leitfaden](../user-guide/STATUS_LIFECYCLE.md)) |
| **Freigabeketten** | Regulatorische Abläufe (Datenpanne, Vorfall, DSFA, Risikobehandlung …) als YAML in `config/workflows/regulatory/` ([Progression](../WORKFLOW_AUTO_PROGRESSION.md)) |
| **Nachvollziehbarkeit** | Jede Änderung steht im Audit-Log, verkettet mit HMAC-SHA256; Nachweise werden archiviert statt gelöscht ([Audit-Logging](../setup/AUDIT_LOGGING.md)) |
| **Lange Aufgaben** | Export, Backup und Massenoperationen laufen nach der Antwort im selben PHP-Prozess weiter, wahlweise über einen Worker |
| **Geplante Aufgaben** | `src/Schedule.php`, angetrieben von einer Cron-Zeile oder einem Dienst ([Worker](../user-guide/HOSTING_WORKER.md)) |
| **KI** | Optional und standardmäßig aus: eigenes Modell für Entwürfe oder Assistent über MCP mit den Rechten der Person ([MCP](../user-guide/KI_ASSISTENT_MCP.md)) |

Schutzmaßnahmen im Einzelnen: [Sicherheitsarchitektur](../security/SECURITY.md).

### Betrieb

Die Anwendung läuft als einzelner Container mit eingebetteter MariaDB, mit externer Datenbank oder auf klassischem
PHP-Hosting. Updates führen ausstehende Migrationen automatisch oder auf Knopfdruck aus
([Quick-Fix](../user-guide/QUICK_FIX.md)).

## 5. Grenzen

- Kein Schwachstellenscanner, kein SIEM, kein allgemeines Dokumentenmanagement.
- Über die REST-API lassen sich Daten lesen, nicht schreiben. Schreiben ist nur über MCP und nur nach Freigabe durch die
  Organisation möglich; nicht jeder Datensatztyp ist als Ressource verfügbar.
- PostgreSQL wird nicht unterstützt.
- Oberfläche auf Deutsch und Englisch.
- Anforderungstexte der VDA ISA (TISAX) sind nicht enthalten; die Organisation importiert ihr eigenes Workbook.
- Ein Erfüllungsgrad ist eine Ableitung aus erfassten Daten, kein Audit-Ergebnis.
