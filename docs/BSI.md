# BSI — IT-Grundschutz, Grundschutz++ und C5

Stand: v3.5 (2026-05), Grundschutz++ ergänzt 2026-10. Betrifft das Modul `bsi_grundschutz`; C5 hängt am Modul `cloud_security` (`config/modules.yaml`).

> **MRIS-Hinweis:** MRIS (Mythos-Resistant Information Security, Custom-Framework v1.5)
> ist ein internes Bewertungsrahmenwerk des Tools und hat KEINEN Bezug zu MaRisk
> (Mindestanforderungen an das Risikomanagement der Banken, BaFin). Beide Abkuerzungen
> werden im Tool streng unterschieden.

---

## 1. Ueberblick

Das Tool implementiert drei BSI-Produkte:

| Produkt | Version | Scope |
|---|---|---|
| **BSI IT-Grundschutz-Kompendium** | Edition 2023 | 10 Schichten, 111 Bausteine, 1834 Anforderungen |
| **BSI Grundschutz++ (BSI-Standard 300-1)** | Anwenderkatalog, Stand 2026-12-18 | 1014 Anforderungen (Methodik, Risikomanagement, Stand-der-Technik-Kernel), siehe § 14 |
| **BSI C5 Cloud Computing Compliance Criteria Catalogue** | 2020 + 2026 | Cloud-Sicherheit, 17 Domaenen (2020), 18 Domaenen (2026) |

---

## 2. BSI IT-Grundschutz-Kompendium 2023

### 2.1 Canonical Catalogue Tree — 10 Schichten, 111 Bausteine, 1834 Anforderungen

Ladebefehl (einheitlicher Command, ersetzt alle frueheren einzelnen Loader):

```bash
php bin/console app:load-bsi-grundschutz-catalogue [--layer=SCHICHT] [--update]
```

Datei: `src/Command/LoadBsiItGrundschutzCatalogueCommand.php`

Die 5 alten Loader-Kommandos sind deprecated. Der neue Single-Loader laedt alle 10
Schichten sequenziell oder eine einzelne Schicht via `--layer`-Option.

**10 Schichten (LAYERS) — Canonical-Identifiers:**

| Schicht | Name | Beispiel-Bausteine |
|---|---|---|
| `ISMS` | Sicherheitsmanagement | ISMS.1 |
| `ORP` | Organisation und Personal | ORP.1, ORP.2, ORP.3, ORP.4, ORP.5 |
| `CON` | Konzepte und Vorgehensweisen | CON.1..CON.11 |
| `OPS` | Betrieb | OPS.1.1..OPS.2.2, OPS.3 |
| `DER` | Detektion und Reaktion | DER.1..DER.4 |
| `APP` | Anwendungen | APP.1.1..APP.7.1 |
| `SYS` | IT-Systeme | SYS.1.1..SYS.4.5 |
| `IND` | Industrielle IT | IND.1..IND.3.2 |
| `NET` | Netze und Kommunikation | NET.1.1..NET.4.3 |
| `INF` | Infrastruktur | INF.1..INF.14 |

### 2.2 Anforderungsstufen

Jeder Baustein gliedert sich in drei Stufen:

| Stufe | Kuerzel | Beschreibung |
|---|---|---|
| Basisabsicherung | B | Mindestanforderungen (MUSS) |
| Standardabsicherung | S | Standardanforderungen (SOLL) |
| Erhoehter Schutzbedarf | H | Anforderungen bei erhoehtem Schutzbedarf (SOLLTE) |

### 2.3 IND-Schicht

Die IND-Schicht (Industrielle IT) ist mit 7 Bausteinen abgebildet:

| Baustein | Titel |
|---|---|
| IND.1 | Prozessleit- und Automatisierungstechnik |
| IND.2.1 | Allgemeine ICS-Komponente |
| IND.2.2 | Speicherprogrammierbare Steuerung (SPS) |
| IND.2.3 | Sensoren und Aktoren |
| IND.2.4 | Maschinen |
| IND.2.7 | Safety Instrumented Systems |
| IND.3.2 | Fernwartung im industriellen Umfeld |

---

## 3. BSI Grundschutz-Wizard

Der Grundschutz-Wizard unterstuetzt zwei Varianten:

| Variante | Befehl | Anwendungsfall |
|---|---|---|
| Basis-Absicherung | `app:load-bsi-grundschutz-requirements` | Schnelleinstieg |
| Standard- und Kern-Absicherung | `app:load-bsi-grundschutz-variants` | Vollstaendige Umsetzung bzw. Kronjuwelen |

Wizard-Route: `/{locale}/compliance-wizard/bsi_grundschutz_kern` bzw.
`/{locale}/compliance-wizard/bsi_grundschutz_standard`

Dateien:
```
src/Command/LoadBsiItGrundschutzRequirementsCommand.php
src/Command/LoadBsiGrundschutzVariantsCommand.php
src/Service/BsiGrundschutzCheckService.php
```

---

## 4. BSI Grundschutz — Policy-Templates

29 BSI-Richtlinienvorlagen (Schluessel `bsi.<thema>`) liefert `fixtures/installation_defaults.json`; die Texte stehen in
`translations/policy_bsi_batch1` bis `batch4`. Die Tabelle nennt acht Beispiele.

Der Seeder `app:policy-wizard:seed-bsi` ist entfallen; die BSI-Abschnitte kommen zur Laufzeit aus den verwobenen
ISO-Richtlinien (`config/policy_norm_map.yaml`). Bereits angelegte Vorlagen bleiben gültig.

| Key | Thema |
|---|---|
| `bsi.awareness_policy` | ORP.3 — Sicherheitssensibilisierung und Schulung |
| `bsi.iam` | ORP.4 — Identitaets- und Berechtigungsmanagement |
| `bsi.deletion_policy` | CON.6 — Loeschen und Vernichten |
| `bsi.foreign_travel_policy` | CON.7 — Informationssicherheit auf Reisen |
| `bsi.cloud_usage_policy` | OPS.2.2 — Cloud-Nutzung |
| `bsi.detection_policy` | DER.1 — Detektion von sicherheitsrelevanten Ereignissen |
| `bsi.incident_response` | DER.2.1 — Behandlung von Sicherheitsvorfaellen |
| `bsi.emergency_management` | DER.4 — BCM — Notfallmanagement |

---

## 5. BSI C5:2020 — Cloud Computing Compliance Criteria Catalogue

Ladebefehl:

```bash
php bin/console app:load-c5-2020-full-catalogue
```

Datei: `src/Command/LoadC52020FullCatalogueCommand.php`

Der C5:2020-Katalog deckt 17 Domanen ab. Er bildet die Grundlage fuer
Cloud-Provider-Attestierungen gemaess BSI C5-Pruefschema.

---

## 6. BSI C5:2026 — Erweiterter Katalog

Ladebefehl:

```bash
php bin/console app:load-c5-2026-full-catalogue
```

Datei: `src/Command/LoadC52026FullCatalogueCommand.php`

C5:2026 hat 18 Domaenen und 168 Kriterien (Quelle: `fixtures/library/catalogues/bsi-c5-2026-en/`, verbatim vom BSI). Gegenueber
C5:2020 heisst IDM jetzt IAM, neu ist die Domaene GC (Angaben fuer Kunden); Themen wie Confidential Computing, Container
und Software-Lieferkette erscheinen u. a. in OPS, SP, DEV und PSS.

### 6.1 Cross-Mapping C5:2020 ↔ C5:2026

Das Tool bringt ein direktes Cross-Mapping zwischen C5:2020 und C5:2026 mit, um Migrationsluecken sichtbar zu machen.

Dateien: `fixtures/library/mappings/bsi-c5-2020_to_bsi-c5-2026_v1.0.yaml` und `bsi-c5-2026_to_bsi-c5-2020_v1.0.yaml`
(Import: `app:mapping:library:import`). `LoadC52026RequirementsCommand` ist veraltet und laedt nur eine Auswahl neuer Kriterien.

---

## 7. Cross-Mappings

### 7.1 BSI C5:2026 ↔ ISO 27001:2022

Seed-Befehl: `php bin/console app:seed-c52026-iso27001-mappings`

Datei: `src/Command/SeedC52026Iso27001MappingsCommand.php`

Die vollstaendige Zuordnung steht in `fixtures/library/mappings/bsi-c5-2026_to_iso27001-2022_v1.0.yaml` (165 Paare, mit
Gegenrichtung). Beispiele:

| C5:2026 | ISO 27001:2022 Annex A | Bemerkung |
|---|---|---|
| SIM-01 (Sicherheitsvorfaelle) | A.5.24 | Incident-Management |
| CRY-01 (Kryptografie) | A.8.24 | Kryptographiepolitik |
| SSO-01 (Dienstleister) | A.5.19 | Lieferantenbeziehungen |
| DEV-01 (Entwicklung) | A.8.25 | Sichere Entwicklung |
| BCM-01 (Notfallmanagement) | A.5.29, A.5.30 | Kontinuitaet |
| OPS-18 (Schwachstellen) | A.8.8 | Technische Schwachstellen |

### 7.2 BSI C5:2026 ↔ NIS2 Art. 21

Die Zuordnung steht in `fixtures/library/mappings/bsi-c5-2026_to_nis2-art21_v1.0.yaml` (88 Paare, mit Gegenrichtung).
Domaenen mit den meisten Paaren je Absatz:

| C5:2026 Domaene | NIS2 Art. 21 Abs. 2 | Thema |
|---|---|---|
| OIS, SP | lit. a | Policies und ISMS |
| SIM | lit. b | Incident Handling |
| BCM | lit. c | BCM |
| SSO | lit. d | Supply Chain |
| DEV | lit. e | Beschaffung, Entwicklung, Wartung |
| OPS, IAM | lit. f | Wirksamkeitsbewertung |
| HR, OPS | lit. g | Hygiene, Schulung |
| CRY | lit. h | Kryptographie |
| HR, IAM, AM | lit. i | Personal, Zugriff, Assets |
| IAM, COS | lit. j | MFA, Kommunikation |

---

## 8. 15 zusaetzliche Bausteine — Policy-Templates (APP/SYS/NET/INF/IND)

Seit v3.5 sind 15 weitere Bausteine aus den Schichten APP, SYS, NET, INF und IND
mit Policy-Templates hinterlegt.

Ladebefehl: `php bin/console app:policy-wizard:seed-bsi-extra`

Datei: `src/Command/SeedBsiExtraBausteineCommand.php`

---

## 9. Schutzbedarfsvererbung (BSI 200-2 Kap. 3.6)

Das Tool implementiert das Maximumprinzip der Schutzbedarfsvererbung gemaess
BSI-Standard 200-2, Kapitel 3.6.

Abhaengigkeitsbeziehungen: `Asset.dependsOn` (ManyToMany, inverse: `Asset.dependentAssets`)

Service: `src/Service/AssetDependencyService.php`

`AssetDependencyService::calculateInheritedProtectionNeed()` laeuft ueber die Abhaengigkeiten (zyklenfest) und liefert je Schutzziel
(Vertraulichkeit, Integritaet, Verfuegbarkeit) den hoechsten Wert samt dem Asset, das ihn bestimmt. Die Assetseite zeigt den
vererbten Wert. Es wird nichts still ueberschrieben: Liegt der vererbte Wert ueber dem eingetragenen, entsteht ein Vorschlag
(`AssetProtectionNeedKind`, Vorschlags-Queue; entscheiden ISB, Risikomanager oder Manager), der den Schutzbedarf nur anhebt;
Absenken bleibt Sache einer Person. Eine automatische DSFA-Pruefung hat dieser Weg nicht.

---

## 9a. Elementare Gefaehrdungen (BSI 200-3)

Modul `bsi_grundschutz`. Der Katalog der 47 elementaren Gefaehrdungen (G 0.1 bis G 0.47, Tabelle `elementary_threat`) wird nach
jedem Update automatisch geladen und abgeglichen (Schritt `elementary_threats` des Post-Update-Laufs,
`ElementaryThreatCatalogueRefresh`; kein Kommandozeilenaufruf noetig, `app:load-elementary-threats` bleibt fuer Entwickler).
Nummern und Namen (alle 47) sind am Original geprueft: Liste, die das BSI selbst veroeffentlicht
(`BSI-Bund/Stand-der-Technik-Bibliothek`, `documentation/namespaces/basethreats.csv`, gelesen 2026-12-27; abweichend waren G 0.14 und G 0.28,
korrigiert); `LoadElementaryThreatsCommandTest` haelt die Namen fest. Die Kurztexte und die englischen Namen sind eigene Formulierungen, nicht der
BSI-Wortlaut (der steht unter CC BY-SA und wird nicht kopiert) und damit nicht am Original geprueft.

- **Bewertung = ein Risiko.** `Risk.elementaryThreat` (Feld nur mit dem BSI-Modul, auch in REST und MCP) benennt die Gefaehrdung, das
  Risiko haengt am Zielobjekt (`Risk.asset`). Je Gefaehrdung und Zielobjekt gibt es also ein Risiko mit den ueblichen Skalen,
  Behandlung und Freigaberegeln der Anwendung. Die Stufen des BSI-Standards 200-3 werden nicht nachgebildet.
- **Seite** `/bsi-grundschutz-gefaehrdungen` (Manager): Liste der aktiven Assets mit der Zahl bewerteter Gefaehrdungen;
  `?asset=<id>` zeigt die 47 Gefaehrdungen mit dem Risiko, das sie bewertet, oder „Nicht bewertet“ mit dem Link
  „Risiko anlegen“. Der Link oeffnet das Risikoformular vorbelegt (`?fromAsset=…&fromElementaryThreat=…`, `RecordPrefill`).
- **Unerheblich = ein Registereintrag.** Dass eine Gefaehrdung fuer ein Objekt nicht relevant ist, entscheidet eine Person und haelt es
  im Register „Unerhebliche Gefaehrdungen“ fest (`bsi_threat_irrelevant`, das eine generische Register-Muster, Modul `bsi_grundschutz`):
  Gefaehrdung (Auswahl G 0.1 bis G 0.47), verknuepftes Zielobjekt, Begruendung, verantwortliche Person und Wiedervorlage (Vorgabe 12 Monate,
  ueber die Fristquelle der Register). Der Link „Als unerheblich festhalten“ auf der Objektseite oeffnet das Formular vorbelegt
  (`?asset=…&threat=…`, `RecordPrefill`). Die Objektseite zeigt dann „Unerheblich“ statt „Nicht bewertet“ und zaehlt es getrennt;
  nennt ein Risiko die Gefaehrdung, gilt das Risiko. Ein Eintrag ohne verknuepftes Objekt wirkt nirgends. Die Stufen des Standards werden nicht nachgebildet.
- **Schutzbedarf.** Die Objektseite zeigt den eingetragenen Schutzbedarf (Vertraulichkeit, Integritaet, Verfuegbarkeit) des Objekts neben den Gefaehrdungen;
  es gibt keine Zuordnung „Gefaehrdung → betroffener Grundwert“. Die Liste des BSI (`basethreats.csv`, gelesen 2027-01-02) fuehrt je Gefaehrdung nur Nummer,
  Begriff und Definition, keine Grundwerte; eine eigene Zuordnung wuerde als Aussage des BSI gelesen und haelt am Primaertext nicht. Sie bleibt Sache der Bewertung im Risiko.

---

## 10. Compliance-Wizard Checks (BSI)

Dateiverzeichnis: `src/Service/ComplianceWizard/Check/PolicyWizard/Bsi/`

| Check-Klasse | Pruefung |
|---|---|
| `BsiTierConsistencyCheck` | Konsistenz der Absicherungsstufe (Basis/Standard/Kern) mit der Einstellung `bsi.tier_filter` |
| `BsiBaselineCoverageCheck` | Abdeckung aller B-Anforderungen des gewaehlten Profils |
| `BsiSchutzbedarfMethodPresentCheck` | Schutzbedarfsfeststellung dokumentiert |
| `BsiIsmsConceptPresentCheck` | ISMS-Konzept vorhanden |
| `BsiKritisFlagDocumentedCheck` | KRITIS-Kennzeichnung dokumentiert |
| `BsiTopLevelLeitliniePresentCheck` | Leitlinie zur Informationssicherheit vorhanden |

---

## 11. MRIS — Mythos-Resistant Information Security (Custom-Framework v1.5)

MRIS ist ein internes Bewertungsrahmenwerk des Tools mit 13 Anforderungen.

**MRIS ist nicht MaRisk.** MaRisk (Mindestanforderungen an das Risikomanagement,
BaFin-RS 09/2017 i.d.F. 2023) ist ein eigenstaendiges BaFin-Rundschreiben fuer
das Bankrisikomanagement. Das Tool implementiert MRIS als ergaenzendes internes
Framework — keine MaRisk-Wizards.

Dokumentation: `docs/archive/MRIS_INTEGRATION_PLAN.md`, `docs/MRIS_HELP_TEXTS_JUNIOR_REQUEST.md`

Routen: `/mris/*` (Modul `mris`; KPIs im Menü, sobald das Modul aktiv ist)

---

## 12. Modul-Aktivierung

Modul `bsi_grundschutz` für IT-Grundschutz, `cloud_security` für BSI C5. Admin → Module (`/admin/modules`), siehe [MODULE_AKTIVIERUNG.md](user-guide/MODULE_AKTIVIERUNG.md).

Twig:

```twig
{% if is_module_active('bsi_grundschutz') %}
    {# BSI-Grundschutz-Bausteine sichtbar #}
{% endif %}
```

Compliance-Wizard-Routen:

- `/{locale}/compliance-wizard/bsi_grundschutz`
- `/{locale}/compliance-wizard/bsi_grundschutz_kern`
- `/{locale}/compliance-wizard/bsi_grundschutz_standard`
- `/{locale}/compliance-wizard/bsi_c5`
- `/{locale}/compliance-wizard/bsi_c5_2026`

---

## 13. Import BSI-Profile (XML)

```bash
php bin/console app:import-bsi-kompendium-xml [file.xml]
```

Dateien:
```
src/Command/ImportBsiKompendiumXmlCommand.php
src/Service/Import/BsiKompendiumXmlImporter.php
src/Service/Import/BsiProfileXmlImporter.php
```

GST-Importformat (GSTool-Export) wird ueber `docs/features/GSTOOL_IMPORT.md` dokumentiert.

---

## 14. Grundschutz++ (BSI-Standard 300-1)

Der BSI-Standard 300-1 „Methodik Grundschutz++" (veröffentlicht 2026-10-26) löst das
IT-Grundschutz-Kompendium ab: prozessorientiert, ab 2027 zertifizierbar, kompatibel zu
ISO/IEC 27001. Die Anforderungen stehen im **Anwenderkatalog Grundschutz++**, den das
BSI als OSCAL in der [Stand-der-Technik-Bibliothek](https://github.com/BSI-Bund/Stand-der-Technik-Bibliothek)
veröffentlicht (CC BY-SA 4.0).

| Was | Wo |
|---|---|
| Framework-Code | `BSI-GSPP` (bedingt anwendbar, Admin → Compliance → Frameworks) |
| Loader | `php bin/console app:load-bsi-grundschutz-plusplus [-u]` (`LoadBsiGrundschutzPlusPlusCommand`) |
| Katalog | `fixtures/library/catalogues/bsi-grundschutz-plusplus/catalogue.json` |
| Generator | `python3 scripts/library/build_bsi_grundschutz_plusplus.py <Klon der Stand-der-Technik-Bibliothek>` |

Der Generator erzeugt Katalog **und** Mappings aus einem festen Commit der BSI-Bibliothek;
die erzeugten Dateien nicht von Hand ändern, sondern neu generieren.

**Umnummerierung (Dezember 2026).** Das BSI nummeriert Anforderungen zwischen Veröffentlichungen um (72 beim Sprung vom
Stand 2026-10-22 auf 2026-12-18; eine Kennung kann danach eine andere Anforderung meinen) und führt seit Dezember die
lesbare Kennung (`GC.1.1`) in der Eigenschaft `label`, die OSCAL-`id` ist `_<UUID>`. Stabil ist die UUID
(`alt-identifier`, im Katalog als `uuid`). Deshalb gilt: Der Ladebefehl erkennt Zeilen an der UUID (beim Laden eingetragen in
`dataSourceMapping.gspp.uuid`, für Zeilen aus der ersten Fassung über `ids_2026-10.json`, die nie neu erzeugt wird) und
benennt sie um; Erfüllungsstände hängen an der Zeile und bleiben bei ihrer Anforderung. Von Hand gepflegte Verweise
(`derived_review_v1.json`, Prüfurteile für das Kompendium, `config/policy_norm_map.yaml`) folgen der UUID über
`python3 scripts/library/remap_gspp_ids.py <git-ref der alten Fassung>`; danach die drei Ableitungsskripte erneut laufen
lassen (Reihenfolge steht im Kopf des Skripts). Nach jedem Neuerzeugen: Diff zwischen alter und neuer Fassung lesen, nicht
nur die Tests.

**Stand des Neuerzeugens 2026-12-27 (Commit `6d4a2b8`).** 1014 statt 1000 Anforderungen (14 neu, keine zurückgezogen), 72
umnummeriert, bei 69 Anforderungen der Text geändert, bei 20 das Modalverb. Von den 166 geprüften abgeleiteten Paaren sind
10 nicht mehr ableitbar, weil das BSI im Mapping ISO 27001 → Grundschutz++ andere Ziele nennt; sie sind aus der Prüfdatei
entfernt (ein Hinweis, nicht mehr zählend) und warten auf ein neues Urteil. Bei 11 weiteren geprüften Paaren hat sich der Text
des Ziels geändert; sie bleiben bestätigt und gehören in die nächste Prüfrunde.

**Aufbau.** 95 Methodik-Anforderungen (Praktik GC = Governance und Compliance usw.),
4 Anforderungen zum Risikomanagement, 915 Kernel-Anforderungen. Jede verschachtelte
Anforderung hat ein eigenes Modalverb und zählt deshalb als eigene Zeile im
Erfüllungsgrad (keine `parentRequirement`; der OSCAL-Parent steht in
`dataSourceMapping.gspp.parent`).

**Stufen.** `absicherungsStufe` folgt dem Sicherheitsniveau: `basis` = MUSS auf Niveau
„normal (Stand der Technik)", `standard` = SOLLTE/KANN auf Niveau normal, `hoch` =
Niveau „erhöht". Priorität: MUSS mit Aufwandsstufe 0 → critical, MUSS → high,
SOLLTE → medium, sonst low.

**Datenwiederverwendung.** Die BSI-Zielobjektkategorien werden auf die Asset-Typen der
App abgebildet (`dataSourceMapping.asset_types`: IT-Systeme/Netze → Hardware,
Anwendungen → Software, Informationen → Information, Einkäufe → Service,
Mitarbeitende → Personnel, Standorte → Physical). Die Praktiken DET/REA setzen
`incident_management`, NOT setzt `bcm_required`, PERF setzt `audit_evidence`. Damit
greift die Data-Reuse-Analyse (`ComplianceMappingService::getDataReuseAnalysis`) für
GS++ genauso wie für die anderen Frameworks.

**Mappings** (`fixtures/library/mappings/`, Import mit `app:mapping:library:import`):

| Datei | Quelle | Paare |
|---|---|---|
| `iso27001-2022_to_bsi-gspp_official_v1.yaml` + Gegenrichtung | amtliches BSI-Mapping Annex A → GS++ (1.0.1-qa), alle 93 Controls | 362 |
| `iso27001-2022-clauses_to_bsi-gspp_v1.yaml` + Gegenrichtung | Expertenmapping Klauseln 4–10 → GS++-Methodik | 28 / 81 |
| `bsi-it-grundschutz_to_bsi-gspp_official_v1.yaml` | BSI-Mapping Kompendium 2023 → GS++ (beim BSI noch **Entwurf**), von Teilanforderungen auf Anforderungen verdichtet | 1026 |
| `bsi-it-grundschutz_to_bsi-gspp_derived_v1.yaml` | Ergänzung für die Kompendium-Anforderungen ohne BSI-Mapping, zwei unabhängige Reviews plus Obergutachten bei Uneinigkeit (siehe unten) | 1012 |
| `{nis2-art21,bsi-c5-2020,bsi-c5-2026,dora,tisax}_to_bsi-gspp_derived_v1.yaml` + Gegenrichtung | über ISO 27001 abgeleitet (siehe unten) | 151 / 928 / 426 / 148 / 265 |

**Über ISO abgeleitete Mappings.** Für NIS2, C5, DORA und TISAX gibt es kein amtliches
Mapping auf Grundschutz++. `python3 scripts/library/derive_gspp_pivot_mappings.py` verkettet
das gepflegte Mapping des Frameworks auf ISO 27001 mit dem amtlichen BSI-Mapping
ISO 27001 → GS++. Glieder mit `related` oder `low` entfallen, die Konfidenz ist höchstens
`medium`, die Begründung nennt die ISO-Controls des Pfads. Die Provenienz
`derived_iso27001_pivot` stuft die Paare als heuristisch ein: Sie zählen nicht in der Erfüllung,
stehen aber als Hinweis an der Anforderung, und die Vererbung schlägt sie zur Prüfung vor.
Ausgenommen sind Paare, die zentral am Volltext geprüft und bestätigt sind (`review_status: approved`,
Urteile mit Belegstellen in `derived_review_v1.json`): je Richtung 60 von 151 bei NIS2, 72 von 426 bei C5:2026 und
34 von 148 bei DORA. C5:2020 und TISAX sind nicht geprüft, dort liegt kein Volltext vor. Nach Änderungen an einem der
Eingangs-Mappings das Skript erneut laufen lassen.

**Ergänzung Kompendium → GS++.** Das BSI-Mapping deckt 510 der 1834 Kompendium-Anforderungen ab
(Stand der BSI-Bibliothek: Commit `6d4a2b8` vom 2026-12-18; das BSI hat das Mapping am 2026-12-08 und 2026-12-18 geändert).
Für die übrigen 1324 schlägt `python3 scripts/library/derive_itgs_gspp_review.py candidates <dir>` je
Anforderung bis zu zehn GS++-Kandidaten vor: Ziele, die das BSI anderen Anforderungen desselben Bausteins
gibt, der amtliche Pfad über ISO 27001 (BSI-CRT und BSI-Mapping ISO → GS++) und Textähnlichkeit. Zwei
unabhängige Reviews (BSI-Grundschutz-Berater, externer Auditor) wählen 0–3 Ziele oder halten fest, dass
GS++ keine Entsprechung hat; `assemble` legt beide in
`panel_verdicts/bsi-it-grundschutz_to_bsi-gspp_review_v1.json` ab. Wo sich die beiden nicht einig sind
(246 Anforderungen), schreibt `disputes <dir>` die Fälle mit beiden Reviews heraus, und ein drittes Review
(Obergutachten, ISMS-Zertifizierungsauditor) entscheidet: Es darf nur Ziele bestätigen, die A oder B gewählt
haben, oder festhalten, dass GS++ keine Entsprechung hat (dann mit Begründung). `adjudicate <dir> <datum>`
prüft diese Regeln und trägt das Obergutachten als Review C in die Fixture ein. `build` übernimmt Paare, die
beide Reviews gewählt oder das Obergutachten bestätigt hat; die Begründung im Mapping nennt, welcher Weg es war.
Provenienz `derived_expert_review` = heuristische Stufe: Die Vererbungs-Queue schlägt die Paare zur Prüfung
vor, nichts gilt ungeprüft als erfüllt. Sobald das BSI eine Anforderung selbst mappt, fällt sie beim nächsten
Lauf aus der Ergänzung. `stats` zeigt den Stand:

| Kompendium-Anforderungen | Anzahl |
|---|---|
| mit BSI-Mapping | 510 (27,8 %) |
| Ergänzung, zur Prüfung (1012 Paare; 311 davon aus dem Obergutachten) | 839 |
| ohne Entsprechung in GS++ | 485 |
| offen | 0 |
| **mit GS++-Ziel** | **1349 (73,6 %)** |

„Ohne Entsprechung“ betrifft vor allem produktspezifische Anforderungen (z. B. Samba, z/OS, DNS-Produktauswahl,
WLAN-Standards), die der Anwenderkatalog nicht als eigene Pflicht führt. Die Paare aus dem Obergutachten sind
überwiegend `partial_overlap`: Produktspezifische Kompendium-Anforderungen (SAP, Exchange, Zeitsynchronisation
einzelner Systeme) treffen in GS++ meist nur eine allgemeine Pflicht wie Grundkonfiguration (KONF.10.1) oder
autorisierte Zeitquellen (KONF.4.5). Sie belegen diese Pflicht teilweise; die Prüfung in der Vererbungs-Queue
entscheidet, ob der Nachweis reicht.

Nach einem Update holt der Import der Datei `bsi-it-grundschutz_to_bsi-gspp_derived_v1.yaml` die neuen
Paare nach (vorhandene Paare werden aktualisiert, nicht verdoppelt); erst danach zeigen Mapping-Hub und KPI den
neuen Stand.

**Im Tool.** Der Mapping-Hub (Übersicht) zeigt die Karte „Kompendium → Grundschutz++“ mit BSI-Mapping,
Ergänzung und „ohne Entsprechung“ (die Zeile „Offen“ erscheint nur, solange etwas offen ist), dazu „Vorschläge prüfen“ (Vererbungs-Queue `BSI-GSPP`). Der
`KpiCatalog` liefert im Abschnitt `bsi_gspp` (Modul `bsi_grundschutz`) zwei Kennzahlen:
`bsi_gspp_transfer` = Anteil der erfüllten Kompendium-Anforderungen der Organisation mit GS++-Ziel,
`bsi_gspp_mapping_coverage` = Anteil aller Kompendium-Anforderungen mit GS++-Ziel
(`App\Service\Bsi\KompendiumGsppCoverage`). Import wie die anderen Mappings über
`app:mapping:library:import` bzw. die Mapping-Bibliothek in der Oberfläche.

Ziel-IDs, die das BSI seit Erstellung eines Mappings umnummeriert hat, löst der
Generator über die stabile OSCAL-UUID auf. Wer ISO 27001 umgesetzt hat, sieht über die
Vererbungs-Queue, welche GS++-Anforderungen dadurch schon belegt sind; Kompendium-Anwender
übertragen ihren Stand über das Kompendium-Mapping.

**ISO→BSI-Gap-Ansicht.** `/compliance/cross-gap?target=gspp` zeigt die Gap-Analyse
gegen Grundschutz++ statt gegen das Kompendium (Umschalter oben auf der Seite, sobald
beide Kataloge geladen sind).

**Compliance-Wizard** (`/compliance-wizard/bsi_gspp`). 14 Prüfbereiche entlang der Praktiken
des Anwenderkatalogs. Die Methodik-Praktiken (GC, STM, RISK, UMS, PERF, VRB) werden aus den
ISMS-Daten bewertet: Kontext, Assets, Risiken, Behandlungspläne, Audits und Managementbewertung.
Die Kernel-Praktiken (ASST, BER, ARCH, KONF, DEV, TEST, PERS, SENS, BES, DLS, DET, REA, NOT, GEB)
zählen den SoA-Stand der ISO-Controls, die das amtliche BSI-Mapping der jeweiligen Praktik
zuordnet. Wer ISO 27001 betreibt, sieht seinen GS++-Stand also ohne neue Eingaben. Den
Erfüllungsgrad je Anforderung zeigt der Wizard getrennt davon als Katalogabdeckung von `BSI-GSPP`.

**Policy-Wizard** (Standard „BSI Grundschutz++“). Die ISO-27001-Richtlinien sind ein Text für alle
Normen: Welche Grundschutz++-Anforderungen eine Richtlinie umsetzt, steht als Zeile in
`config/policy_norm_map.yaml` (Anforderung → Abschnitte). Mit dem Standard erscheint sie in der
Normtabelle am Anfang der Richtlinie, und die Sätze mit `{{#gspp}}…{{/gspp}}` bleiben stehen; ein
angehängter Ergänzungsabschnitt entfällt. Der Compliance-Wizard-Check `gspp_policy_coverage` prüft,
ob jede Richtlinie mit Grundschutz++-Zeilen freigegeben oder veröffentlicht ist und mit
Grundschutz++ erzeugt wurde (Tag `gspp-extension:applied`); die Kreuzabdeckung zählt dieselben Zeilen.

Datengrundlage des Compliance-Wizards ist `reuse_map.json` im Katalogordner (Praktik →
Annex-A-Controls), erzeugt von `python3 scripts/library/build_gspp_reuse_map.py` aus Katalog und
amtlichem Mapping. `GsppReuseMapTest` schlägt fehl, sobald sie vom BSI-Mapping abweicht, und prüft,
dass jede Grundschutz++-ID der Normtabelle im Katalog steht. Nach einem Katalog- oder Mapping-Update
das Skript erneut laufen lassen.

Alle anderen Standards (IT-Grundschutz, C5, NIS-2, DORA, TISAX, SOC 2, ISO 27701, BCM) stehen ebenso
als Zeilen in der Normtabelle; die früheren angehängten Ergänzungsabschnitte und ihre Kataloge
wurden mit dem Weben der Richtlinien (Dezember 2026) entfernt.

**Profile.** Das BSI veröffentlicht Profile von Grundschutz++ (Lieferkettensicherheit 164, DIVA 181, WLAN Enterprise 47,
WLAN Personal und Gastnetze 37, Webserver 45 Anforderungen). Jedes Profil ist eine Auswahl aus den 1014 Anforderungen. In der
Anforderungsliste (`/compliance/requirement?framework=<Grundschutz++>`) filtert „Nach Profil filtern“ darauf; in die
Datenbank wird nichts kopiert. Die Auswahl steht in `fixtures/library/catalogues/bsi-grundschutz-plusplus/profiles.json`, erzeugt
von `python3 scripts/library/build_gspp_profiles.py /tmp/sdt` direkt nach `build_bsi_grundschutz_plusplus.py` (gleicher
Bibliotheks-Commit, die Kennungen folgen der Umnummerierung; `GsppProfilesTest` schlägt bei Abweichung fehl). Der Entwurf
„Mindeststandard TLS“ ist bewusst nicht dabei (Entwurf, nur 8 von 17 Anforderungen in Grundschutz++).

---

## 14a. BSI Anforderungen zum Risikomanagement (`BSI-RRM`)

Eigener Katalog mit 41 Anforderungen aus der Stand-der-Technik-Bibliothek (CC BY-SA 4.0; Rahmenwerk `RRM`, Risikobeurteilung
`RBU`, Risikobehandlung `RBT`, Überwachung, Dokumentation und Kommunikation `RUDK`). Er ist eine Orientierung ohne eigene
Verbindlichkeit und ergänzt ISO 27001 Kapitel 6.1 und ISO 27005; Grundschutz++ übernimmt nur vier davon (`RISK.1.1`, `RISK.1.3`,
`RISK.1.5`, `RISK.1.10`, gleiche UUID), die übrigen 37 gibt es nur hier. Ohne Klick ändert sich nichts: Admin > Compliance >
Frameworks lädt ihn.

| Was | Wo |
|---|---|
| Loader | `php bin/console app:load-bsi-risk-management [-u]` (`LoadBsiRiskManagementCommand`) |
| Katalog | `fixtures/library/catalogues/bsi-risikomanagement/catalogue.json`, erzeugt von `python3 scripts/library/build_bsi_risikomanagement.py /tmp/sdt` |
| Identität | Die UUID (`alt-identifier`) steht in `dataSourceMapping.rrm.uuid`; bei einer Umnummerierung folgt die Zeile ihrer Anforderung |
| Nach dem Update | Der Post-Update-Schritt `gspp_catalogue` liest Katalog und Zuordnungen neu ein, falls geladen |

**Zuordnungen.** Eine amtliche BSI-Tabelle für diesen Katalog gibt es nicht. Die vier gemeinsamen Anforderungen (gleiche
UUID) sind zu Grundschutz++ `equivalent` mit Konfidenz high. Alle anderen Paare stammen aus zwei unabhängigen Gutachten
(`fixtures/library/mappings/panel_verdicts/bsi-rrm_review_v1.json`, je mit wörtlicher Fundstelle der RRM-Aussage); übernommen
werden nur Paare, die beide nennen, bei abweichender Beziehung die schwächere (Konfidenz medium): 31 Paare zu ISO 27001:2022
(Klauseln 5–10 und Annex A, vor allem 6.1.2, 6.1.3, 8.2, 8.3, 9.x) und 20 zu Grundschutz++, je mit Gegenrichtung
(`bsi-rrm_to_*`, `*_to_bsi-rrm_v1.yaml`). 30 Paare, die nur ein Gutachter nannte, sind verworfen. Erzeugt von
`python3 scripts/library/build_bsi_rrm_mappings.py` (ohne Bibliotheksklon); `BsiRiskManagementMappingTest` prüft, dass jedes
Paar von beiden benannt ist und die Kennungen existieren. Der ISO-Teil nennt nur Klauseltitel, keinen Normtext.

---

## 15. Referenzen

| Norm | Version | Implementierung |
|---|---|---|
| BSI IT-Grundschutz-Kompendium | Edition 2023 | `LoadBsiItGrundschutzCatalogueCommand` |
| BSI-Standard 300-1 (Grundschutz++) | Anwenderkatalog 2026-10 | `LoadBsiGrundschutzPlusPlusCommand`, Compliance-Wizard `bsi_gspp`, `config/policy_norm_map.yaml` (§ 14) |
| BSI-Standard 200-1 | — | ISMS-Konzept (`BsiIsmsConceptPresentCheck`) |
| BSI-Standard 200-2 | Kap. 3.6 | `AssetDependencyService` (Schutzbedarfsvererbung) |
| BSI-Standard 200-3 | — | Risikoanalyse (Schutzbedarfsfelder) |
| BSI C5:2020 | — | `LoadC52020FullCatalogueCommand` |
| BSI C5:2026 | — | `LoadC52026FullCatalogueCommand`, `SeedC52026Iso27001MappingsCommand` |
| ISO 27001:2022 | Annex A | Mapping-Dateien C5:2026 ↔ ISO und NIS2 ↔ ISO unter `fixtures/library/mappings/` |
| NIS2 (EU) 2022/2555 | Art. 21 | `bsi-c5-2026_to_nis2-art21_v1.0.yaml` |
