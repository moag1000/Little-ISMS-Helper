# Compliance-Frameworks laden und nutzen

> Sicht aus der Praxis des Compliance-Managers: [Sichtwechsel — Compliance-Manager](sichtwechsel/compliance-manager.md)

## Übersicht

Little ISMS Helper bringt über 30 Anforderungskataloge mit (ISO 27001, BSI IT-Grundschutz, NIS2, DORA, TISAX, DSGVO und weitere). Ein Katalog wird erst nach dem Laden nutzbar. Laden kopiert alle Anforderungen in die Datenbank; Bewertung, Mapping und Wiederverwendung laufen danach über die Compliance-Seiten.

Voraussetzung: Das Modul `compliance` ist aktiv (Administration > Module). Jedes Framework nennt auf seiner Karte die Module, die es zusätzlich braucht, mit Link zur Aktivierung.

![Compliance-Übersicht mit aktiven Frameworks](sichtwechsel/img/compliance-manager/02-rahmenwerke.png)

## Wer darf laden?

Kataloge, Anforderungen und Mappings gelten für **alle Organisationen einer Instanz**. Deshalb gilt:

| Instanz | Wer lädt Frameworks |
|---|---|
| Eine Organisation | ROLE_MANAGER und höher |
| Mehrere Organisationen | nur der Super-Admin (ROLE_SUPER_ADMIN) |

Framework löschen und Frameworks anlegen oder bearbeiten darf immer nur der Super-Admin; die Löschung entfernt Anforderungen, Mappings und Erfüllungsstände **aller** Organisationen.

## Frameworks laden

### Schnellstart für neue Organisationen

Ist der Bereich noch leer, zeigt die Seite **Compliance Frameworks** die Karte „Schnellstart: Standard-Frameworks + Zuordnungen laden“. Der Button **Standard-Frameworks jetzt laden** lädt im Hintergrund ISO 27001:2022, BSI IT-Grundschutz und (bei aktivem Datenschutz-Modul) die DSGVO, danach die zugehörigen Cross-Framework-Mappings. Der Vorgang kann gefahrlos wiederholt werden, es entstehen keine Duplikate.

### Einzelne Frameworks über die Oberfläche

1. Seitenleiste **Compliance** > Abschnitt „Frameworks & Mapping“ > **Compliance Frameworks** (`/compliance`).
2. Button **Frameworks verwalten** oben rechts. Ab ROLE_ADMIN führt er zu Administration > ISMS-Daten > **Compliance-Frameworks** (`/admin/compliance`), für Manager zur Bibliothek `/compliance/frameworks`. Beide Seiten zeigen dieselben Karten.
3. Jede Karte zeigt Version, Branche, Aufsichtsstelle, Einstufung und benötigte Module. Der Status ist **Geladen** oder **Nicht geladen**.
4. Auf einer nicht geladenen Karte auf **Framework laden** klicken und die Rückfrage bestätigen.
5. Nach dem Laden erscheinen **Framework öffnen** (Dashboard des Frameworks) und **Neu laden**. Eine geladene Karte zeigt den gesperrten Button **Bereits geladen**; erneut laden lässt sie sich nicht. Der Super-Admin sieht dort zusätzlich **Framework löschen**.

Oben auf der Seite stehen die Kennzahlen: Gesamt verfügbar, Geladen, Nicht geladen, Universell pflichtig und nicht geladen. Der Button **Framework-Statistiken** (nur auf `/admin/compliance`, `/admin/compliance/statistics`) zeigt sie je Framework.

**Einstufung** auf der Karte:

| Einstufung | Bedeutung |
|---|---|
| Pflicht | gilt für jede Organisation (DSGVO) |
| Bedingt | gilt, wenn die genannte Bedingung zutrifft (z. B. NIS2, DORA, KRITIS, TKG, DiGAV, EU AI Act, EU CRA) |
| Freiwillig | Norm oder Rahmenwerk zur freiwilligen Anwendung (z. B. ISO 27001, SOC 2, NIST CSF 2.0, CIS Controls, C5) |

### Verfügbare Frameworks

Die Liste ist der Katalog in `ComplianceFrameworkLoaderService`. Der Code steht in der Spalte „Code“.

| Code | Framework |
|---|---|
| `ISO27001` | ISO/IEC 27001:2022, Annex A |
| `ISO27005` | ISO/IEC 27005:2022, Risikomanagement |
| `ISO27701` / `ISO27701_2025` | ISO/IEC 27701 (2019 / 2025), PIMS |
| `ISO27017` / `ISO27018` | Cloud-Sicherheit / Cloud-Datenschutz |
| `ISO-22301` | Business Continuity Management |
| `ISO42001` | KI-Managementsystem |
| `BSI_GRUNDSCHUTZ` | BSI IT-Grundschutz |
| `BSI-GSPP` | BSI Grundschutz++ (BSI-Standard 300-1) |
| `BSI-RRM` | BSI Anforderungen zum Risikomanagement (41 Anforderungen; Befehl `app:load-bsi-risk-management`) |
| `BSI-C5` / `BSI-C5-2026` | BSI C5:2020 / C5:2026 |
| `BSI-AIC4` | BSI AIC4 (Januar 2021), KI-Erweiterung von C5: 41 Kriterien, Quelle und Ausgabe in `fixtures/library/catalogues/bsi-aic4-2021-en/catalogue.json` |
| `TISAX` / `TISAX-2027` | TISAX (VDA ISA 6 / ISA 2027), siehe [TISAX-Onboarding](user-guide/TISAX_ONBOARDING.md) |
| `GDPR`, `BDSG` | DSGVO, BDSG |
| `NIS2`, `NIS2UMSUCG` | NIS2-Richtlinie, deutsches Umsetzungsgesetz |
| `DORA` | DORA (inkl. RTS/ITS in der Volllade-Variante) |
| `KRITIS`, `KRITIS-HEALTH` | KRITIS (§ 8a BSIG), KRITIS Gesundheit |
| `DIGAV`, `TKG-2024`, `GXP` | DiGAV, TKG 2024, GxP |
| `SOC2`, `PCI-DSS-4.0.1` | SOC 2, PCI DSS 4.0.1 |
| `NIST-CSF-2.0`, `CIS-CONTROLS` | NIST CSF 2.0, CIS Controls v8.1 |
| `EU-AI-ACT`, `EU-CRA`, `EUCS` | EU AI Act, Cyber Resilience Act, EUCS |
| `NISG-AT`, `REVDSG-CH`, `IKT-MINSTD-CH` | Österreich NISG, Schweizer revDSG, IKT-Minimalstandard (CH) |
| `MRIS-v1.5` | MRIS (eigenes Rahmenwerk des Tools) |

### Über die Kommandozeile

Nur für Automatisierung oder wenn die Oberfläche nicht erreichbar ist. Jedes Framework hat einen eigenen Befehl; `--update` aktualisiert vorhandene Anforderungen, statt sie zu überspringen.

```bash
php bin/console list app | grep app:load  # alle Lade-Befehle anzeigen

php bin/console app:load-iso27001-requirements
php bin/console app:load-bsi-grundschutz-catalogue      # BSI IT-Grundschutz
php bin/console app:load-gdpr-requirements
php bin/console app:load-nis2-requirements
php bin/console app:load-dora-requirements
php bin/console app:load-tisax-requirements
php bin/console app:load-c5-2020-full-catalogue         # BSI C5:2020
php bin/console app:load-c5-2026-full-catalogue         # BSI C5:2026
php bin/console app:load-iso27701v2025-requirements
php bin/console app:load-kritis-requirements
php bin/console app:load-iso22301-requirements
php bin/console app:load-nist-csf-2-0-full-catalogue
php bin/console app:load-soc2-requirements
php bin/console app:load-cis-controls-requirements
```

Die übrigen Befehle folgen dem Muster `app:load-<framework>-requirements` oder `app:load-<framework>-full`; `list app | grep app:load` nennt sie vollständig. Ein Befehl kann ein Framework im Vergleich zur Oberfläche mit mehr Tiefe laden (Zusatz `-full`).

## Nach dem Laden

### Anforderungen bewerten

Das Dashboard eines Frameworks (`/compliance/framework/{id}`) zeigt Erfüllungsgrad und Lücken. Anforderungen stehen unter `/compliance/requirement`. Den Erfüllungsgrad berechnet das Tool aus Maßnahmen, Mappings, Reifegraden und Datensätzen; von Hand gesetzte Werte sind nur Übersteuerungen mit Begründung. Siehe [Erfüllung aus Daten](user-guide/ERFUELLUNG_AUS_DATEN.md).

### Cross-Framework-Mappings

![Cross-Framework-Matrix](sichtwechsel/img/guides/frameworks-vergleichen.png)

Seitenleiste **Compliance** > **Mapping-Hub** (`/compliance/mapping/hub`) ist der Einstieg. Reiter: **Übersicht**, **Mappings**, **Qualität**, **Vergleich**.

1. **Seed-Kataloge** laden fertige Mapping-Pakete (z. B. BSI ↔ ISO, SOC 2 ↔ ISO, C5 ↔ ISO) in einem Klick. Maschinell erstellte Mappings erscheinen in der **Seed-Review-Queue** zur Prüfung.
2. **Neues Mapping (Wizard)** führt in vier Schritten durch ein einzelnes Mapping.
3. **CSV-Import** lädt Mapping-Tabellen mit Vorschau.
4. **Transitiv** zeigt, was über Zwischenframeworks mit erfüllt wird (A erfüllt B, B erfüllt C).
5. Der Reiter **Vergleich** hat vier Sichten: **Framework-Vergleich**, **Cross-Framework** (`/compliance/cross-framework`, im Bild), **Transitiv** und **Abdeckung**.

Mappings gelten instanzweit. Auf einer Instanz mit mehreren Organisationen ändert nur der Super-Admin die globalen Mappings; eine Organisation kann eigene Mappings zu eigenen Anforderungen führen.

**Mapping-Qualität** (`/compliance/mapping-quality`, auch als Button auf der Seite Compliance Frameworks) bewertet jedes Mapping nach Text-Ähnlichkeit, Schlagwort-Überschneidung und Struktur und führt eine Review-Queue. Details: [Mapping-Qualität](QUICKSTART_MAPPING_QUALITY.md).

### Lückenanalyse und Data Reuse

- **Lücken:** `/compliance/framework/{id}/gaps`, erreichbar vom Dashboard des Frameworks.
- **Data Reuse je Framework:** `/compliance/framework/{id}/data-reuse`.
- **Data-Reuse-Hub:** Seitenleiste Compliance > **Data-Reuse-Hub** (`/reuse`) zeigt, welche Dokumente und Lieferanten die meisten Frameworks abdecken.

## Kennzahlen: ein Begriff, eine Rechenweise

Jede Zahl auf einer Seite hat genau eine Definition. Wo zwei Werte gewollt sind, tragen sie verschiedene Namen.

| Begriff | Bedeutung | Stelle im Code |
|---|---|---|
| Erfüllungsgrad eines Rahmenwerks | erfüllte geteilt durch anwendbare Anforderungen, aus der Ableitung der Erfüllung | `ComplianceAnalyticsService::getFrameworkComparison()` |
| Compliance gesamt (Startseite, CISO, Leitung, Compliance-Manager) | Durchschnitt der Erfüllungsgrade der aktiven Rahmenwerke | derselbe Aufruf, `summary.average_compliance` |
| Lücke | oberste Anforderung mit höchstens 75 % Erfüllung | `ComplianceRequirementRepository::GAP_MAX_FULFILLMENT` |
| Noch nicht erfüllt | anwendbare minus erfüllte Anforderungen, größer als die Lückenzahl | Rahmenwerk-Übersicht |
| Gefährdet | Rahmenwerk unter 80 % Erfüllungsgrad, Pflicht oder nicht | `ComplianceAnalyticsService::AT_RISK_BELOW` |
| Maßnahmen umgesetzt | umgesetzte geteilt durch anwendbare Maßnahmen (Kachel „Sicherheitsmaßnahmen“) | `DashboardStatisticsService` |

## Datenbankgröße

Jedes geladene Framework legt je nach Umfang einige Dutzend bis über tausend Anforderungen an (BSI Grundschutz++ 1014). Laden Sie nur, was die Organisation braucht.

## Fehlersuche

| Meldung | Ursache und Abhilfe |
|---|---|
| „Framework already loaded with X requirements“ | Framework ist schon geladen. Aktualisieren geht nur per Kommandozeile mit `--update`; Löschen ist dem Super-Admin vorbehalten. |
| „Framework not found“ | Kein Lader für diesen Code registriert. Gültige Codes stehen in der Tabelle oben. |
| „Framework or requirements already exist in database“ | Teilbestand aus einem früheren Lauf. Unter Administration > System > **Loader-Fixer** (nur Super-Admin) prüfen und reparieren. |
| Karte zeigt keinen Button „Framework laden“, sondern den Hinweis zum Super-Admin | Instanz hat mehrere Organisationen; nur der Super-Admin lädt Kataloge. |
| Seite „Compliance Frameworks“ leitet auf das Dashboard um | Modul `compliance` ist nicht aktiv. |
| `Command not found` | `composer install` ausführen, dann `php bin/console cache:clear`. |

## Weiterführend

- Compliance-Dashboard: `/compliance`
- Anforderungen: `/compliance/requirement`
- Mapping-Hub: `/compliance/mapping/hub`
- Compliance-Wizard (Daten-Prüfungen je Norm): [Compliance-Wizard](user-guide/COMPLIANCE_WIZARD.md)
- Module aktivieren: [Modul-Aktivierung](user-guide/MODULE_AKTIVIERUNG.md)

---

**Aktualisiert:** Dezember 2026
