# Compliance Workflow: Von ISO 27001 zu NIS2

> Visuelle End-to-End-Sicht: [Sichtwechsel — Compliance-Manager](sichtwechsel/compliance-manager.md)

## Szenario
Du hast ISO 27001 umgesetzt und möchtest jetzt auch NIS2 erfüllen. Ziel: möglichst viel über bestehende Controls abdecken und nur die Lücken neu bearbeiten.

![Compliance-Wizard für Framework-Onboarding](sichtwechsel/img/guides/compliance-wizard.png)

Die Anforderungs-IDs (Schema `NIS2-21.2.b` für die thematischen Basisanforderungen, `Art.21.2.b` für die Artikelzeilen) und Prozentwerte unten sind Beispiele. Die echten Werte siehst du in deiner Organisation.

## Schritt-für-Schritt Anleitung

### 1. NIS2-Framework laden

**Navigation:** Seitenleiste **Compliance** > **Compliance Frameworks** > **Frameworks verwalten** (`/compliance/frameworks`, ab `ROLE_MANAGER`; Administratoren landen unter `/admin/compliance`, derselbe Katalog).

1. Auf der Karte **NIS2** auf **Framework laden** klicken.
2. Erscheint ein Hinweis zu erforderlichen Modulen, vorher das Modul `nis2_dora` aktivieren (Link **Aktivieren**).
3. Der Status wechselt von *Nicht geladen* auf *Geladen*.

Der Katalog gilt für alle Organisationen der Instanz. Auf Instanzen mit mehreren Organisationen darf ihn nur der Super-Admin laden; sonst steht dort der Hinweis "Kataloge gelten für alle Organisationen dieser Instanz".

**Was passiert:**
- Die NIS2-Anforderungen werden geladen.
- Cross-Framework-Mappings zu ISO 27001 kommen aus den Seed-Paketen: **Mapping-Hub** > Tab **Mappings** bzw. Admin-Hub-Karte **Mapping-Seeds**. Das Laden des Frameworks legt sie nicht von selbst an.
- Der Erfüllungsgrad wird aus deinen Controls, Mappings, Reifegraden und Datensätzen **abgeleitet** (siehe Schritt 6).

---

### 2. Gap-Analyse durchführen

**Navigation:** Compliance > **Compliance Frameworks** > Framework **NIS2** öffnen (Framework-Dashboard mit *Gaps* und Handlungsschritten), oder die Anforderungsliste unter `/compliance/requirement`.

1. In der Anforderungsliste im Filter **Framework** "NIS2" wählen (Suchfeld für ID und Titel vorhanden).
2. Anforderungen mit **0 % oder niedriger Erfüllung** heraussuchen. Das Framework-Dashboard führt per Link dorthin (*Anforderungen umsetzen*, *Gaps ansehen*).

**Beispiel-Ansicht:**
```
┌──────────────┬──────────────────────────┬────────────┬──────────────┐
│ ID           │ Title                    │ Fulfillment│ Applicable   │
├──────────────┼──────────────────────────┼────────────┼──────────────┤
│ NIS2-21.2.b  │ Incident Handling        │ 95%        │ Yes          │
│ NIS2-21.1    │ Risk Analysis and Info...│ 45%        │ Yes          │
│ NIS2-21.2.d  │ Supply Chain Security    │ 20%        │ Yes          │
│ NIS2-21.4.a  │ Network Segmentation     │ 0%         │ Yes          │
└──────────────┴──────────────────────────┴────────────┴──────────────┘
```

Für den Vergleich ISO 27001 → NIS2 als Bericht: **Compliance Frameworks** > Schaltfläche **Framework-Vergleich** oder Mapping-Hub > Tab **Vergleich**.

---

### 3. Cross-Framework-Mapping prüfen

**Navigation:** Compliance > **Mapping-Hub** > Tab **Mappings** (`/compliance/mapping`).

![Reiter Mappings im Mapping-Hub](sichtwechsel/img/compliance-manager/05-mapping.png)

1. Nach Quell-Framework ISO 27001 und Ziel-Framework NIS2 filtern.
2. Prüfen, welche Anforderungen schon über Mappings abgedeckt sind.
3. Unsichere Mappings im Tab **Qualität** (Review-Queue, Kennzahlen, Lücken) prüfen. Details: [Quickstart Mapping Quality](QUICKSTART_MAPPING_QUALITY.md).

**Beispiel-Mappings:**
```
ISO 27001 A.5.24 (Incident Management Planning)
    ↓ 80% Full Mapping
NIS2-21.2.b (Incident Handling)

ISO 27001 A.8.22 (Segregation of networks)
    ↓ 60% Partial Mapping
NIS2-21.4.a (Network Segmentation)
    → Zusätzliche Maßnahmen erforderlich
```

---

### 4. Fehlende Anforderungen erfüllen

Für jede NIS2-Anforderung mit niedriger Erfüllung:

#### Option A: Bestehende Controls erweitern

**Navigation:** Anforderung öffnen (Detailseite), Abschnitt **Erfüllung** bzw. die Control-Liste der Anforderung.

1. Anforderung öffnen (z.B. NIS2-21.4.a).
2. Zugeordnete Controls ansehen. Die Karte **Erfüllung** zeigt unter *Warum?*, aus welchen Controls und Mappings der Wert kommt.
3. Control öffnen, Umsetzungsstand prüfen und um NIS2-spezifische Aspekte ergänzen.

#### Option B: Neue Controls anlegen

Wenn kein passendes Control existiert:

1. **ISMS Kern** > **SoA (Anwendbarkeitserklärung)** öffnen, dort ein neues Control anlegen.
2. Das Control der NIS2-Anforderung zuordnen (und bei Bedarf auch ISO 27001).

---

### 5. Fortschritt verfolgen

- **Framework-Dashboard** (Compliance > Framework öffnen): Compliance-Quote, Anforderungen, Erfüllte, Gaps.
- **Statistiken** für Administratoren: `/admin/compliance/statistics` (Schaltfläche **Framework-Statistiken** auf der Seite *Frameworks verwalten*).
- **Compliance-Radar**: Analytics (`/analytics`), Tab **Compliance-Radar**, vergleicht alle Frameworks.

```
┌──────────────┬───────────────┬─────────────┬──────────────┐
│ Framework    │ Requirements  │ Compliant   │ Percentage   │
├──────────────┼───────────────┼─────────────┼──────────────┤
│ ISO 27001    │ 114           │ 114         │ 100%         │
│ NIS2         │ 82            │ 48          │ 58%          │
└──────────────┴───────────────┴─────────────┴──────────────┘
```

---

### 6. Erfüllungsgrad: abgeleitet, nicht per Schieberegler

Der Erfüllungsgrad einer Anforderung wird aus deinen Daten berechnet (Controls, Mappings, Reifegrad, Prüfungen von Datensätzen, Audit-Urteil). Auf der Detailseite zeigt die Karte **Erfüllung**, woher der Wert stammt (*Aus Controls*, *Über Mapping*, *Aus Datensätzen*, *Aus Reifegrad*, *Aus Audit*).

- **Mit Regel:** Der Wert lässt sich nur über eine **Übersteuerung** mit Begründung und Prüfdatum ("Prüfen bis") ändern. Alle Übersteuerungen stehen unter Compliance > **Übersteuerungen** (ab `ROLE_AUDITOR`); dort gibt es auch **Regel übernehmen**.
- **Ohne Regel** ("Keine Regel: Diese Anforderung wird von Hand bewertet."): Ein Manager trägt den Wert in der Karte **Erfüllung** direkt ein und setzt, ob die Anforderung anwendbar ist.
- **Zertifikat:** Ein vorhandenes Zertifikat kann viele Anforderungen auf einmal setzen: Compliance > **Zertifikate** (ab `ROLE_MANAGER`).
- Anforderungen, die eine Muttergesellschaft vererbt, sind nur lesbar.

Änderungen am Control schlagen automatisch auf die Erfüllung durch; zusätzlich läuft nachts eine Neuberechnung.

---

## Beispiel: NIS2-21.4.a Network Segmentation

### Schritt 1: Anforderung prüfen
```
NIS2-21.4.a: Network Segmentation
Erfüllung: 0%
Zugeordnet: ISO 27001 A.8.22 (Partial, 60%)
```

### Schritt 2: ISO-Control prüfen
```
ISO 27001 A.8.22: Segregation of networks
Umsetzung: 75%

✓ VLANs für Abteilungen
✓ Firewall-Regeln
✗ OT/IT-Segmentierung (fehlt für NIS2)
✗ DMZ für Internet-Systeme
```

### Schritt 3: Control erweitern
Control A.8.22 um OT/IT-Segmentierung, DMZ und Netzwerkzugriffskontrolle ergänzen und den Umsetzungsstand auf 95 % anheben.

### Schritt 4: Ergebnis
Die Erfüllung von NIS2-21.4.a folgt dem Control und dem Mapping. Ein Mapping von 60 % begrenzt den Wert; passt das Mapping nicht, im Mapping-Hub korrigieren oder im Review anpassen.

---

## Praktische Checkliste

- [ ] NIS2 unter *Frameworks verwalten* laden (Modul `nis2_dora` aktiv)
- [ ] Mappings ISO 27001 → NIS2 vorhanden (Seed-Pakete im Mapping-Hub)
- [ ] Gap-Analyse: Anforderungen mit 0-50 % identifizieren
- [ ] Je Anforderung: zugeordnete Controls prüfen, erweitern oder neu anlegen
- [ ] Erfüllung nur über Controls/Daten verändern, Handwerte nur ohne Regel oder per Übersteuerung mit Begründung
- [ ] Fortschritt im Framework-Dashboard und im Compliance-Radar verfolgen
- [ ] Bei 100 %: Nachweise sammeln (Audit-Paket unter Compliance > **Audit-Paket (Framework-Export)**)

---

## Hilfreiche Funktionen

### Transitive Compliance
**Navigation:** Compliance > **Mapping-Hub** > Tab **Vergleich** > **Transitiv** (`/compliance/transitive-compliance`)

Zeigt, wie Anforderungen verschiedener Frameworks sich gegenseitig abdecken und wo ein Control mehrere Frameworks bedient.

### Data-Reuse-Hub
**Navigation:** Compliance > **Data-Reuse-Hub** (`/reuse`)

Zeigt Wiederverwendung von Daten über Frameworks hinweg und die Heatmap.

---

## Tipps

1. **Mit kritischen Anforderungen beginnen** (Priorität Critical/High), sie haben oft rechtliche Folgen.
2. **Nachweise am Control ablegen.** Der Audit-Trail entsteht automatisch.
3. **Prüfdaten setzen.** Das System erinnert an fällige Prüfungen und abgelaufene Übersteuerungen.
4. **Mapping-Qualität beachten:** Niedrige Confidence heißt manuelle Prüfung in der Review-Queue.

---

## Weiterführend

- [Compliance-Frameworks-Leitfaden](COMPLIANCE_FRAMEWORKS_GUIDE.md)
- CLI: `php bin/console list app` (Loader: `app:load-*`)
