# Dokumentationsübersicht

Verzeichnis der Dokumente zum Little ISMS Helper. Was das Tool ist und wie man es startet, steht im
[Haupt-README](../README.md). Verbindliche Regeln für den Code stehen in [`CLAUDE.md`](../CLAUDE.md).

## Einrichten

| Dokument | Inhalt |
|---|---|
| [Quickstart](QUICKSTART.md) | Installation und Setup-Wizard mit Bildern |
| [Docker in Produktion](deployment/DOCKER_PRODUCTION.md) | Container mit eingebetteter MariaDB, Volumes, Reverse Proxy, Backup |
| [Docker Setup](setup/DOCKER_SETUP.md) | Entwicklungsumgebung mit Docker Compose |
| [Plesk](deployment/DEPLOYMENT_PLESK.md) | Shared Hosting, Document Root, nginx-Regeln |
| [Setup-Wizard](deployment/DEPLOYMENT_WIZARD.md) | Schritte und Moduldateien in Kurzform |
| [Authentication Setup](setup/AUTHENTICATION_SETUP.md) | Rollen, Azure, SAML, OIDC |
| [Setup-Skripte](setup/SETUP_TOOLS.md) | Skripte zum Anlegen und Prüfen der Datenbank |

## Anwenden

| Dokument | Inhalt |
|---|---|
| [Sichtwechsel](sichtwechsel/README.md) | Ein Arbeitstag aus elf Rollen, vom Zwölf-Personen-Betrieb bis zum zertifizierten Mittelständler |
| [Junior-Walkthrough](JUNIOR_IMPLEMENTER_WALKTHROUGH.md) | Einstieg ohne InfoSec-Vorwissen |
| [Mein Tag](user-guide/MEIN_TAG.md) | Posteingang für Aufgaben und Freigaben |
| [Fristen und Zuständigkeit](DEADLINES_AND_RESPONSIBILITY.md) | Wer erinnert wird und handeln darf |
| [Erfüllung aus Daten](user-guide/ERFUELLUNG_AUS_DATEN.md) | Wie der Erfüllungsgrad entsteht |
| [Compliance-Wizard](user-guide/COMPLIANCE_WIZARD.md) | Bewertung je Norm, Gap-Report, Mapping-Hub |
| [Register der Norm](user-guide/REGISTER.md) | Register zu ISO 27001, Kapitel 4 bis 7 |
| [Leitungsentscheidungen](user-guide/LEITUNGSENTSCHEIDUNGEN.md) | Vorlagen, Billigung, Managementbewertung |
| [Vorschläge](user-guide/VORSCHLAEGE.md) | Ableitungen, Importe und KI-Entwürfe annehmen oder ablehnen |
| [Eine Liste statt zwei](user-guide/EINE_LISTE.md) | Wo welche Angabe gepflegt wird |
| [Status-Lebenszyklus](user-guide/STATUS_LIFECYCLE.md) | Statusübergänge, Vier-Augen-Prinzip |
| [Standortkarte](user-guide/STANDORTKARTE.md) | Lagebild der Standorte und der Lieferkette |
| [Persona-Dashboards](user-guide/PERSONA_DASHBOARDS.md) | Welche Rolle was sieht |
| [Activity-Feed](user-guide/ACTIVITY_FEED.md) | Chronik der Änderungen |
| [KI-Assistent (MCP)](user-guide/KI_ASSISTENT_MCP.md) | Claude oder einen anderen MCP-Client anbinden |
| [TISAX-Einstieg](user-guide/TISAX_ONBOARDING.md) | Eigenes VDA-ISA-Workbook importieren |
| [GSTOOL-Import](features/GSTOOL_IMPORT.md) | Grundschutz-Altbestände übernehmen |

## Normen im Einzelnen

| Dokument | Inhalt |
|---|---|
| [NIS2](NIS2.md) | Katalog, Meldefristen, Betroffenheitsprüfung (BSIG § 28), KRITIS-Schwellenprüfung |
| [DORA](DORA.md) | Katalog, Einordnung schwerer IKT-Vorfälle, Informationsregister als xBRL-CSV-Paket |
| [BSI](BSI.md) | IT-Grundschutz, Grundschutz++, C5 |
| [DSGVO](GDPR.md) | Datenschutz-Funktionen und Fristen |

## Administrieren und betreiben

| Dokument | Inhalt |
|---|---|
| [Upgrade-Hinweise](../UPGRADE.md) | Was Betreiber je Release tun müssen |
| [Admin Guide](ADMIN_GUIDE.md) | Admin-Bereich |
| [Module](user-guide/MODULE_AKTIVIERUNG.md) | Funktionen je Organisation ein- und ausschalten |
| [Frameworks laden](COMPLIANCE_FRAMEWORKS_GUIDE.md) | Norm-Kataloge |
| [Konzernstruktur](CORPORATE_STRUCTURE.md) | Mutter- und Tochterorganisationen |
| [Worker und geplante Aufgaben](user-guide/HOSTING_WORKER.md) | Cron-Zeile oder Dienst |
| [Quick-Fix](user-guide/QUICK_FIX.md) | Migrationen und Reparaturen im Browser |
| [Disaster Recovery](operations/DISASTER_RECOVERY.md), [Backup-Architektur](operations/BACKUP_ARCHITECTURE.md) | Sichern und wiederherstellen |
| [Audit-Logging](setup/AUDIT_LOGGING.md) | HMAC-Kette und Prüfung |
| [Sicherheit](security/SECURITY.md), [Verträge der Nicht-UI-Wege](security/NON_UI_CONTRACTS.md) | Schutzmaßnahmen und die Tests dazu |

## Entwickeln

| Dokument | Inhalt |
|---|---|
| [Onboarding](../ONBOARDING.md) | Einstieg, führt durch `onboarding/` |
| [Lösungsbeschreibung](architecture/SOLUTION_DESCRIPTION.md) | Ansatz, Bausteine, Datenflüsse |
| [Architecture Decision Records](adr/README.md) | Warum etwas so gebaut ist; weitere Entscheidungen in `decisions/` |
| [Cross-Framework-Mappings](architecture/CROSS_FRAMEWORK_MAPPINGS.md) | Mappings zwischen Normen |
| [Modul-Gating](MODULE_GATING_GUIDE.md) | Optionale Funktionen abgrenzen |
| [Workflow-Progression](WORKFLOW_AUTO_PROGRESSION.md) | Freigabeketten und automatische Übergänge |
| [Vorschlags-Queue](features/SUGGESTION_QUEUE.md) | Neue Vorschlagsarten bauen |
| [REST-API](setup/API_SETUP.md) | Endpunkte, Tokens, Swagger UI |
| [UI-Muster](ui-patterns/README.md), [Design-System](design_system/DESIGN_SYSTEM.md) | Oberfläche |
| [Skripte und Gates](../scripts/README.md) | Qualitätsprüfungen |
| [Roadmap](../ROADMAP.md) | Was als Nächstes kommt und was bewusst nicht |

## Verzeichnisse ohne eigenen Eintrag

| Verzeichnis | Inhalt |
|---|---|
| `compliance/`, `tisax/` | Rechtstexte, Katalog- und Mapping-Analysen |
| `admin/` | Verwaltung von Organisationen ([TENANT_SYSTEM.md](admin/TENANT_SYSTEM.md)), verlinkt aus dem Admin Guide |
| `testing/`, `ui-ux/` | Browser-Testabläufe und Notizen zur Oberfläche |
| `reports/` | Lizenz- und Sicherheitsbericht (mit Datum, nicht laufend gepflegt) |
| `superpowers/`, `plans/` | Design-Specs und Arbeitspläne |
| `archive/` | Historische Dokumente, nicht gepflegt ([Hinweis](archive/README.md)) |
