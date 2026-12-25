# Little ISMS Helper

<div align="center">

<img src="public/logo.svg" alt="Little ISMS Helper" width="280" />

**Selbst gehostetes ISMS für ISO 27001, NIS2, DORA, TISAX, BSI IT-Grundschutz und DSGVO, gebaut für den DACH-Raum.**

[![PHP 8.5+](https://img.shields.io/badge/PHP-8.5%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![Symfony 7.4](https://img.shields.io/badge/Symfony-7.4-000000?logo=symfony&logoColor=white)](https://symfony.com/)
[![License: AGPL v3](https://img.shields.io/badge/License-AGPL%20v3-blue.svg)](LICENSE)
[![ISO 27001:2022](https://img.shields.io/badge/ISO-27001%3A2022-blue)](https://www.iso.org/standard/27001)

[Quick Start](#quick-start) |
[Funktionen](#funktionen) |
[Screenshots](#screenshots) |
[Dokumentation](#dokumentation) |
[Unterstützen](#projekt-unterstützen) |
[Lizenz](#lizenz)

</div>

Little ISMS Helper ist eine Webanwendung, mit der Organisationen ihr Informationssicherheits-Managementsystem
führen: Assets, Risiken, Maßnahmen, Vorfälle, Audits, Notfallplanung und Datenschutz in einer Datenbank. Was
einmal erfasst ist, zählt für jede Norm, die dieselbe Anforderung stellt.

**Für wen:** IT-Leitung, QM-Beauftragte und ISBs in Organisationen mit etwa 10 bis 1.000 Beschäftigten, die ein ISMS
aufbauen oder von Tabellen umziehen wollen. Oberfläche auf Deutsch und Englisch, Betrieb auf dem eigenen Server.

```bash
docker run -d --name little-isms-helper -p 8080:80 \
  -v isms_data:/var/www/html/var \
  -v isms_uploads:/var/www/html/public/uploads \
  moag2000/little-isms-helper:latest
```

Danach <http://localhost:8080/setup> öffnen; der Setup-Assistent führt durch den Rest
([Anleitung mit Bildern](docs/QUICKSTART.md)).

---

## Quick Start

### Docker (empfohlen)

Das Image enthält Anwendung, Webserver, MariaDB und den Worker für geplante Aufgaben und Mails. Der Befehl oben
reicht zum Ausprobieren; der erste Start legt die Datenbank an und dauert etwas.

- **`isms_data` muss erhalten bleiben.** Darin liegen Datenbank, Nachweisdateien, Backups und `APP_SECRET`. Ohne dieses
  Volume sind nach dem Neuanlegen des Containers alle Daten weg.
- **In Produktion eine feste Version benutzen** statt `latest`: `:X.Y.Z` (ohne „v“) von der
  [Release-Seite](https://github.com/moag1000/Little-ISMS-Helper/releases); `:X.Y` folgt den Patches einer
  Minor-Version. Spiegel: `ghcr.io/moag1000/little-isms-helper`.
- **Öffentliche Adresse setzen**, sonst zeigen Links in Mails auf `localhost`: `-e ISMS_PUBLIC_URL=https://isms.example.com`.
- HTTPS über einen Reverse Proxy, Mailversand, eigene Datenbank und Sicherung:
  [Docker in Produktion](docs/deployment/DOCKER_PRODUCTION.md).

Mit Docker Compose aus dem Quellcode:

```bash
git clone https://github.com/moag1000/Little-ISMS-Helper.git
cd Little-ISMS-Helper
docker compose -f docker-compose.prod.yml up -d --build
# http://localhost/setup, anderer Port: APP_PORT=8080 voranstellen
```

### Ohne Docker

Voraussetzungen: PHP 8.5 oder neuer (Image und Tests: 8.6); Composer 2; MySQL 8.0+ oder MariaDB 10.6+ (PostgreSQL wird
nicht unterstützt, die Migrationen nutzen MySQL-Syntax).

Schritt für Schritt: [Quickstart](docs/QUICKSTART.md). Shared Hosting mit Plesk:
[DEPLOYMENT_PLESK.md](docs/deployment/DEPLOYMENT_PLESK.md). Erinnerungen, Mails und nächtliche Backups brauchen dort
**eine** Cron-Zeile: [HOSTING_WORKER.md](docs/user-guide/HOSTING_WORKER.md).

### Aktualisieren

Vorher ein Backup ziehen und den Abschnitt der neuen Version in [UPGRADE.md](UPGRADE.md) lesen. Ausstehende Migrationen
laufen nach dem Update von selbst oder per Knopf unter `/quick-fix` ([Quick-Fix](docs/user-guide/QUICK_FIX.md)). Alle
Änderungen: [CHANGELOG.md](CHANGELOG.md).

---

## Funktionen

Optionale Bereiche sind Module, die jede Organisation selbst einschaltet. Wer kein DORA braucht, sieht keine DORA-Felder.

| Bereich | Was das Tool tut |
|---|---|
| **ISMS-Kern** | Assets mit Schutzbedarf, Risiken mit 5×5-Matrix und Behandlungsplänen, SoA mit den 93 Annex-A-Controls, Vorfälle, interne Audits, Managementbewertung, Ziele, [Register der Norm](docs/user-guide/REGISTER.md) (ISO 27001, Kapitel 4 bis 7) |
| **Normen** | ISO 27001, 27701, 22301, 42001, NIS2 samt deutscher und österreichischer Umsetzung, DORA, BSI IT-Grundschutz und Grundschutz++, BSI C5, TISAX, DSGVO, BDSG, revDSG, KRITIS, EU AI Act, Cyber Resilience Act, NIST CSF, SOC 2, PCI DSS und weitere ([Liste und Laden](docs/COMPLIANCE_FRAMEWORKS_GUIDE.md)) |
| **Erfüllung aus Daten** | Der Erfüllungsgrad einer Anforderung wird aus Controls, Datensätzen, Reifegraden und freigegebenen Mappings berechnet; Abweichungen nur mit Begründung und Prüfdatum ([Regel](docs/user-guide/ERFUELLUNG_AUS_DATEN.md)) |
| **Geführte Bewertung** | [Compliance-Wizards](docs/user-guide/COMPLIANCE_WIZARD.md) je Norm mit Gap-Report, Richtlinien-Assistent, IT-Grundschutz-Check, Branchen-Baselines |
| **Fristen** | [Mein Tag](docs/user-guide/MEIN_TAG.md) zeigt jeder Person ihre Freigaben, Reviews und Meldefristen (NIS2, DORA, DSGVO Art. 33); dazu Pflichtenkalender und tägliche Sammelmail ([Zuständigkeit](docs/DEADLINES_AND_RESPONSIBILITY.md)) |
| **Leitung** | [Leitungsentscheidungen](docs/user-guide/LEITUNGSENTSCHEIDUNGEN.md) mit Vorlage, Billigung und Nachweis; Leitungs-Dashboard und One-Pager als PDF |
| **Datenschutz** | Verarbeitungsverzeichnis, DSFA, Drittlandübermittlungen, Datenpannen mit 72-Stunden-Frist, Betroffenenanfragen, Einwilligungen |
| **BCM** | Business-Impact-Analyse, Notfallpläne, Übungen, Krisenstab |
| **Lieferanten und Standorte** | Lieferantenbewertung per Fragebogen, Unterauftragnehmer, DORA-Informationsregister (Export), [Standortkarte](docs/user-guide/STANDORTKARTE.md) |
| **Konzern** | Organisationen mit getrennten Daten, Mutter-/Tochter-Struktur, lesende Konzernberichte ([Konzernstruktur](docs/CORPORATE_STRUCTURE.md)) |
| **Audit** | Audit-Log mit HMAC-Kette, Audit-Freeze zum Stichtag, Audit-Paket als ZIP, nur lesende Auditor-Rolle |
| **Anbindung** | Import aus Excel/CSV, [GSTOOL](docs/features/GSTOOL_IMPORT.md) und TISAX-Workbook; [REST-API](docs/setup/API_SETUP.md) zum Lesen; [KI-Assistenten über MCP](docs/user-guide/KI_ASSISTENT_MCP.md) (standardmäßig aus); Anmeldung lokal, per OIDC, Azure oder SAML, TOTP als zweiter Faktor |

Jede Rolle (CISO, ISB, Risikomanagement, Datenschutz, Compliance, BCM, Auditor, Leitung) hat ein
[eigenes Dashboard](docs/user-guide/PERSONA_DASHBOARDS.md). Was das Tool ableitet oder eine KI entwirft, landet als
[Vorschlag](docs/user-guide/VORSCHLAEGE.md) und gilt erst, wenn eine Person ihn annimmt.

**TISAX:** Mitgeliefert werden nur Control-Nummern und Struktur. Die Anforderungstexte kommen aus Ihrem eigenen
VDA-ISA-Workbook (ISA 6 oder ISA 2027, [Einstieg](docs/user-guide/TISAX_ONBOARDING.md)).

### Was dieses Tool nicht ist

- **Kein Schwachstellenscanner.** Es verwaltet Schwachstellen und Patches, prüft aber keine Systeme.
- **Kein SIEM.** Es dokumentiert Vorfälle, sammelt aber keine Logs.
- **Kein allgemeines Dokumentenmanagement.** Es verwaltet Richtlinien und Nachweise zum ISMS, mehr nicht.
- **Keine fertige Integrationslandschaft.** Anschlüsse an Ticketsysteme, SIEM oder Scanner müssen Sie selbst bauen. Bei mehr
  als etwa 1.000 Beschäftigten gehört dieser Aufwand in die Planung.
- **Kein Zertifikat und keine Rechtsberatung.** Ein hoher Erfüllungsgrad im Tool ersetzt kein Audit.

---

## Screenshots

Ein Arbeitstag in der Demo-Organisation „Musterwerk GmbH“: Gestern wurden Zugangsdaten abgegriffen, in zwei Wochen kommt das
Überwachungsaudit. Neun Rollen, jede mit ihrem eigenen Konto angemeldet. Alle Rundgänge:
[**Sichtwechsel**](docs/sichtwechsel/README.md).

<table>
<tr>
<td width="33%" align="center">
<a href="docs/sichtwechsel/isb-practitioner.md"><img src="docs/sichtwechsel/img/isb-practitioner/01-mein-tag.png" alt="ISB: Der Vorfall von gestern: Frist, Risiko, Maßnahme, Audit" /></a><br/>
<b>ISB</b><br/>
<sub>Der Vorfall von gestern: Frist, Risiko, Maßnahme, Audit</sub>
</td>
<td width="33%" align="center">
<a href="docs/sichtwechsel/ciso-executive.md"><img src="docs/sichtwechsel/img/ciso-executive/01-ciso-dashboard.png" alt="CISO: Risiko in Euro, Freigaben, Vorlage für die Leitung" /></a><br/>
<b>CISO</b><br/>
<sub>Risiko in Euro, Freigaben, Vorlage für die Leitung</sub>
</td>
<td width="33%" align="center">
<a href="docs/sichtwechsel/top-management.md"><img src="docs/sichtwechsel/img/top-management/02-entscheidung.png" alt="Geschäftsführung: 48.000 € für die Netztrennung: billigen oder ablehnen" /></a><br/>
<b>Geschäftsführung</b><br/>
<sub>48.000 € für die Netztrennung: billigen oder ablehnen</sub>
</td>
</tr>
<tr>
<td width="33%" align="center">
<a href="docs/sichtwechsel/compliance-manager.md"><img src="docs/sichtwechsel/img/compliance-manager/02-rahmenwerke.png" alt="Compliance: Fünf Rahmenwerke, eine Datenbasis" /></a><br/>
<b>Compliance</b><br/>
<sub>Fünf Rahmenwerke, eine Datenbasis</sub>
</td>
<td width="33%" align="center">
<a href="docs/sichtwechsel/data-protection.md"><img src="docs/sichtwechsel/img/data-protection/02-datenpanne.png" alt="Datenschutz: Meldung nach Art. 33 DSGVO unter laufender Frist" /></a><br/>
<b>Datenschutz</b><br/>
<sub>Meldung nach Art. 33 DSGVO unter laufender Frist</sub>
</td>
<td width="33%" align="center">
<a href="docs/sichtwechsel/risk-owner-business.md"><img src="docs/sichtwechsel/img/risk-owner-business/02-mein-risiko.png" alt="Risiko-Eigner im Fachbereich: Ein Risiko, ein Plan, ein Prozess" /></a><br/>
<b>Risiko-Eigner im Fachbereich</b><br/>
<sub>Ein Risiko, ein Plan, ein Prozess</sub>
</td>
</tr>
<tr>
<td width="33%" align="center">
<a href="docs/sichtwechsel/implementer-junior.md"><img src="docs/sichtwechsel/img/implementer-junior/05-bruecke-9001.png" alt="Neu im ISMS: Mit ISO-9001-Wissen in den ersten Tag" /></a><br/>
<b>Neu im ISMS</b><br/>
<sub>Mit ISO-9001-Wissen in den ersten Tag</sub>
</td>
<td width="33%" align="center">
<a href="docs/sichtwechsel/auditor-external.md"><img src="docs/sichtwechsel/img/auditor-external/03-stichtag.png" alt="Externe Auditorin: Eingefrorener Stand und Stichproben" /></a><br/>
<b>Externe Auditorin</b><br/>
<sub>Eingefrorener Stand und Stichproben</sub>
</td>
<td width="33%" align="center">
<a href="docs/sichtwechsel/tool-tester.md"><img src="docs/sichtwechsel/img/tool-tester/02-benutzer.png" alt="Administration: Konten, Rollen, Module, Protokoll" /></a><br/>
<b>Administration</b><br/>
<sub>Konten, Rollen, Module, Protokoll</sub>
</td>
</tr>
</table>

---

## Dokumentation

Vollständiges Verzeichnis: [docs/README.md](docs/README.md).

| Ich möchte … | Dokument |
|---|---|
| installieren und einrichten | [Quickstart](docs/QUICKSTART.md), [Docker in Produktion](docs/deployment/DOCKER_PRODUCTION.md), [Plesk](docs/deployment/DEPLOYMENT_PLESK.md) |
| ohne InfoSec-Vorwissen starten | [Junior-Walkthrough](docs/JUNIOR_IMPLEMENTER_WALKTHROUGH.md) |
| die tägliche Arbeit verstehen | [Mein Tag](docs/user-guide/MEIN_TAG.md), [Status-Lebenszyklus](docs/user-guide/STATUS_LIFECYCLE.md), [Eine Liste statt zwei](docs/user-guide/EINE_LISTE.md) |
| Module und Normen einschalten | [Module](docs/user-guide/MODULE_AKTIVIERUNG.md), [Frameworks laden](docs/COMPLIANCE_FRAMEWORKS_GUIDE.md) |
| die Instanz betreiben | [Admin Guide](docs/ADMIN_GUIDE.md), [Worker und Cron](docs/user-guide/HOSTING_WORKER.md), [Disaster Recovery](docs/operations/DISASTER_RECOVERY.md), [Upgrade](UPGRADE.md) |
| Anmeldung und SSO einrichten | [Authentication Setup](docs/setup/AUTHENTICATION_SETUP.md) |
| die Sicherheit beurteilen | [Sicherheitsarchitektur](docs/security/SECURITY.md), [Schwachstelle melden](SECURITY.md) |
| die Architektur verstehen | [Lösungsbeschreibung](docs/architecture/SOLUTION_DESCRIPTION.md) |

---

## Entwicklung

Symfony 7.4 LTS, Doctrine ORM, Twig, Stimulus und Turbo, Bootstrap 5.3 mit dem eigenen Design-System FairyAurora, API
Platform, PHPUnit.

| Dokument | Inhalt |
|---|---|
| [ONBOARDING.md](ONBOARDING.md) | Einstieg für Mitwirkende: Umgebung, Architektur-Tour, erster PR |
| [CONTRIBUTING.md](CONTRIBUTING.md) | Branches, Commits, Pull Requests, Release-Rhythmus |
| [CLAUDE.md](CLAUDE.md) | verbindliche Regeln im Code, für Menschen und KI-Assistenten |
| [Test-Runbook](docs/onboarding/05-test-runbook.md) | Testumgebung einrichten und Tests starten |
| [Roadmap](ROADMAP.md) | erledigte und geplante Phasen |

---

## Projekt unterstützen

Das Projekt entsteht als Open Source. Diese Vorhaben hängen von Unterstützung ab:

- Anbindung von Schwachstellenscannern und Ticketsystemen
- weitere Sprachen (Französisch, Italienisch, Niederländisch, Polnisch)
- ein unabhängiges Security-Audit
- mehr Datenarten in der REST-API
- ein gehostetes Angebot für Organisationen ohne eigenen Server

Wenn Ihnen der Little ISMS Helper weiterhilft, freue ich mich über einen Beitrag:

[![Sponsor](https://img.shields.io/badge/Sponsor-%E2%9D%A4-red?logo=github)](https://github.com/sponsors/moag1000)

<a href="https://www.buymeacoffee.com/moag1000" target="_blank"><img src="https://cdn.buymeacoffee.com/buttons/v2/default-yellow.png" alt="Buy Me A Coffee" style="height: 60px !important;width: 217px !important;" ></a>

Fehler und Wünsche: [GitHub Issues](https://github.com/moag1000/Little-ISMS-Helper/issues). Fragen:
[Discussions](https://github.com/moag1000/Little-ISMS-Helper/discussions).

---

## Honorable Mentions

Andere Open-Source-Projekte haben das Feld mitgeprägt, mit anderen Schwerpunkten und Zielgruppen. Dieses Projekt übernimmt
sie nicht, verdankt ihnen aber Anregungen.

- **Privater Vorläufer (2024):** Ein anonymer Maintainer aus Norddeutschland hat ein verwandtes ISMS-Konzept als
  Excel-Sammlung mit Markdown-Dokumentation veröffentlicht. Es hat frühe Entscheidungen im Datenmodell angeregt.
- **[paolocarner/nis2-sme-toolkit](https://github.com/paolocarner/nis2-sme-toolkit):** NIS2-Toolkit für KMU (Englisch, Schwerpunkt
  Belgien und Niederlande). Anregung für die Stufen Baseline und Enhanced im NIS2-Wizard.
- **[theopenlane/awesome-compliance](https://github.com/theopenlane/awesome-compliance):** kuratierte Liste von
  Compliance-Quellen, überwiegend mit US-Blick.
- **[Openlane](https://github.com/theopenlane):** Compliance-Plattform für SOC 2, ISO 27001 und weitere. Anregung für die
  Architektur.
- **[strongdm/comply](https://github.com/strongdm/comply):** SOC-2-Richtlinienvorlagen in Markdown mit Dokumenten-Pipeline.
- **[ComplianceAsCode/auditree-framework](https://github.com/ComplianceAsCode/auditree-framework):** automatisierte
  Sammlung und Prüfung von Nachweisen als Code.
- **[getprobo/probo](https://github.com/getprobo/probo):** Open-Source-Werkzeug für SOC 2, DSGVO und ISO 27001.
- **[microsoft/data-protection-mapping-project](https://github.com/microsoft/data-protection-mapping-project):**
  Mapping-Daten zu Datenschutzgesetzen (archiviert).
- **[coolstartnow/isms-builder](https://github.com/coolstartnow/isms-builder):** selbst gehostetes ISMS für ISO 27001, NIS2,
  DSGVO und IT-Grundschutz.

---

## Lizenz

**GNU Affero General Public License v3.0 (AGPL-3.0).** Nutzung, Änderung und Weitergabe sind frei, auch kommerziell. Wer eine
geänderte Fassung über das Netz anbietet, muss deren Quellcode den Nutzern zugänglich machen.

Volltext: [LICENSE](LICENSE). Lizenzen der verwendeten Bibliotheken: [NOTICE.md](NOTICE.md).
