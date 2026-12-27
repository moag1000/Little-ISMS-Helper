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
| **Normen** | ISO 27001, 27701, 22301, 42001, NIS2 samt deutscher und österreichischer Umsetzung, DORA, BSI IT-Grundschutz und Grundschutz++, BSI C5, TISAX, DSGVO, BDSG, revDSG, KRITIS, EU AI Act, Cyber Resilience Act, NIST CSF, SOC 2, PCI DSS und weitere ([Liste und Laden](docs/COMPLIANCE_FRAMEWORKS_GUIDE.md)); dazu die Betroffenheitsprüfung nach BSIG § 28 und die KRITIS-Schwellenprüfung als begründete Vorschläge ([NIS2](docs/NIS2.md)) |
| **Erfüllung aus Daten** | Der Erfüllungsgrad einer Anforderung wird aus Controls, Datensätzen, Reifegraden und freigegebenen Mappings berechnet; Abweichungen nur mit Begründung und Prüfdatum ([Regel](docs/user-guide/ERFUELLUNG_AUS_DATEN.md)) |
| **Geführte Bewertung** | [Compliance-Wizards](docs/user-guide/COMPLIANCE_WIZARD.md) je Norm mit Gap-Report, Richtlinien-Assistent, IT-Grundschutz-Check, Branchen-Baselines |
| **Fristen** | [Mein Tag](docs/user-guide/MEIN_TAG.md) zeigt jeder Person ihre Freigaben, Reviews und Meldefristen (NIS2, DORA, DSGVO Art. 33); dazu Pflichtenkalender und tägliche Sammelmail ([Zuständigkeit](docs/DEADLINES_AND_RESPONSIBILITY.md)) |
| **Leitung** | [Leitungsentscheidungen](docs/user-guide/LEITUNGSENTSCHEIDUNGEN.md) mit Vorlage, Billigung und Nachweis; Leitungs-Dashboard und One-Pager als PDF |
| **Datenschutz** | Verarbeitungsverzeichnis, DSFA, Drittlandübermittlungen, Datenpannen mit 72-Stunden-Frist, Betroffenenanfragen, Einwilligungen |
| **BCM** | Business-Impact-Analyse, Notfallpläne, Übungen, Krisenstab |
| **Lieferanten und Standorte** | Lieferantenbewertung per Fragebogen, Unterauftragnehmer, DORA-Informationsregister als xBRL-CSV-Paket ([DORA](docs/DORA.md)), [Standortkarte](docs/user-guide/STANDORTKARTE.md) |
| **Konzern** | Organisationen mit getrennten Daten, Mutter-/Tochter-Struktur, lesende Konzernberichte ([Konzernstruktur](docs/CORPORATE_STRUCTURE.md)) |
| **Audit** | Audit-Log mit HMAC-Kette, Audit-Freeze zum Stichtag, Audit-Paket als ZIP, nur lesende Auditor-Rolle, Konto auf ein Datum befristbar, Vier-Augen-Freigabe mit eigenem Eingang |
| **Anbindung** | Import aus Excel/CSV, [GSTOOL](docs/features/GSTOOL_IMPORT.md) und TISAX-Workbook; [REST-API](docs/setup/API_SETUP.md) (mit API-Token nur lesend); [KI-Assistenten über MCP](docs/user-guide/KI_ASSISTENT_MCP.md) (standardmäßig aus); Anmeldung lokal, per OIDC, Azure oder SAML (OIDC und SAML werden in der Oberfläche eingerichtet, SAML nur vom Super-Admin; Azure über Umgebungsvariablen), TOTP als zweiter Faktor, Einladung und Passwort-Rücksetzung per Einmal-Link |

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

Zwei Demo-Organisationen, elf Rollen, jede mit ihrem eigenen Konto. Bei der Musterwerk GmbH (240 Beschäftigte) wurden gestern
Zugangsdaten abgegriffen, in zwölf Tagen kommt das Überwachungsaudit. Bei der Deichblick Software GmbH (zwölf Beschäftigte)
macht eine Person alles. Alle Rundgänge, auch [CISO](docs/sichtwechsel/ciso-executive.md) und
[Compliance](docs/sichtwechsel/compliance-manager.md): [**Sichtwechsel**](docs/sichtwechsel/README.md).

<table>
<tr>
<td width="33%" align="center">
<a href="docs/sichtwechsel/small-company.md"><img src="docs/sichtwechsel/img/small-company/01-dashboard.png" alt="Kleine GmbH: Eine Person macht alles, die Geschäftsführung entscheidet" /></a><br/>
<b>Kleine GmbH</b><br/>
<sub>Eine Person macht alles, die Geschäftsführung entscheidet</sub>
</td>
<td width="33%" align="center">
<a href="docs/sichtwechsel/it-lead.md"><img src="docs/sichtwechsel/img/it-lead/04-plan.png" alt="IT-Leitung: Was heute gemacht werden muss, und was davon Papier ist" /></a><br/>
<b>IT-Leitung</b><br/>
<sub>Was heute gemacht werden muss, und was davon Papier ist</sub>
</td>
<td width="33%" align="center">
<a href="docs/sichtwechsel/isb-practitioner.md"><img src="docs/sichtwechsel/img/isb-practitioner/01-mein-tag.png" alt="ISB: Drei Stunden bis zur Frühwarnung, zwölf Tage bis zum Audit" /></a><br/>
<b>ISB</b><br/>
<sub>Drei Stunden bis zur Frühwarnung, zwölf Tage bis zum Audit</sub>
</td>
</tr>
<tr>
<td width="33%" align="center">
<a href="docs/sichtwechsel/quality-manager.md"><img src="docs/sichtwechsel/img/quality-manager/02-bruecke-9001.png" alt="QM-Beauftragter: Ich kenne ISO 9001. Was ist hier anders?" /></a><br/>
<b>QM-Beauftragter</b><br/>
<sub>Ich kenne ISO 9001. Was ist hier anders?</sub>
</td>
<td width="33%" align="center">
<a href="docs/sichtwechsel/top-management.md"><img src="docs/sichtwechsel/img/top-management/02-entscheidung.png" alt="Geschäftsführung: 48.000 € für die Netztrennung: billigen oder ablehnen" /></a><br/>
<b>Geschäftsführung</b><br/>
<sub>48.000 € für die Netztrennung: billigen oder ablehnen</sub>
</td>
<td width="33%" align="center">
<a href="docs/sichtwechsel/risk-owner-business.md"><img src="docs/sichtwechsel/img/risk-owner-business/05-ausfall-in-euro.png" alt="Fachbereich: Was ein Tag Stillstand kostet" /></a><br/>
<b>Fachbereich</b><br/>
<sub>Was ein Tag Stillstand kostet</sub>
</td>
</tr>
<tr>
<td width="33%" align="center">
<a href="docs/sichtwechsel/data-protection.md"><img src="docs/sichtwechsel/img/data-protection/02-datenpanne.png" alt="Datenschutz: Müssen wir melden? 51 Stunden bleiben" /></a><br/>
<b>Datenschutz</b><br/>
<sub>Müssen wir melden? 51 Stunden bleiben</sub>
</td>
<td width="33%" align="center">
<a href="docs/sichtwechsel/administration.md"><img src="docs/sichtwechsel/img/administration/02-benutzer.png" alt="Administration: Wer kommt noch hinein, der nicht mehr soll?" /></a><br/>
<b>Administration</b><br/>
<sub>Wer kommt noch hinein, der nicht mehr soll?</sub>
</td>
<td width="33%" align="center">
<a href="docs/sichtwechsel/auditor-external.md"><img src="docs/sichtwechsel/img/auditor-external/06-feststellung.png" alt="Externe Auditorin: Wirksam oder nur dokumentiert?" /></a><br/>
<b>Externe Auditorin</b><br/>
<sub>Wirksam oder nur dokumentiert?</sub>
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
| [Roadmap](ROADMAP.md) | die eine Roadmap: was als Nächstes kommt, was bewusst nicht |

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
- **[BSI Stand-der-Technik-Bibliothek](https://github.com/BSI-Bund/Stand-der-Technik-Bibliothek):** die amtliche, maschinenlesbare
  Quelle (OSCAL) für den Anwenderkatalog Grundschutz++, die BSI-Anforderungen zum Risikomanagement und die Zuordnungen ISO 27001 und Kompendium → Grundschutz++, CC BY-SA 4.0
  (Nennung in [NOTICE.md](NOTICE.md)). Dieses Projekt erzeugt daraus seinen Katalog.
- **[coolstartnow/isms-builder](https://github.com/coolstartnow/isms-builder):** selbst gehostetes ISMS für ISO 27001, NIS2,
  DSGVO und IT-Grundschutz.

---

## Lizenz

**GNU Affero General Public License v3.0 (AGPL-3.0).** Nutzung, Änderung und Weitergabe sind frei, auch kommerziell. Wer eine
geänderte Fassung über das Netz anbietet, muss deren Quellcode den Nutzern zugänglich machen.

Volltext: [LICENSE](LICENSE). Lizenzen der verwendeten Bibliotheken: [NOTICE.md](NOTICE.md).
