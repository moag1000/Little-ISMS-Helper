# Quickstart Guide: Mapping Quality Analysis

## Übersicht

Die Mapping-Qualitätsanalyse bewertet die Cross-Framework-Mappings (z.B. ISO 27001 → NIS2) und findet Lücken. Sie besteht aus zwei Teilen:

- **Heuristische Analyse** (Seite *Compliance > Mapping-Hub > Qualität*): berechnet je Mapping einen Prozentsatz, Confidence, Quality Score und Gap-Items. Läuft per Konsolenbefehl oder per Knopf im Browser.
- **Mapping-Quality-Score (MQS)** (Admin-Seite *Mapping-Quality-Score*): bewertet jedes Mapping von 0 bis 100 in sechs Dimensionen (Provenance, Methodology, Confidence, Coverage, Bidirectional Coherence, Lifecycle) und führt den Lifecycle-Status der Mappings.

Die Ersteinrichtung dauert ca. 10-15 Minuten. Voraussetzung ist das Modul `compliance`.

## Wo finde ich was?

| Ziel | Pfad |
|---|---|
| Qualitätsansicht | Seitenleiste **Compliance** > Flyout *Frameworks & Mapping* > **Mapping-Hub** > Tab **Qualität** |
| Review-Queue | `/compliance/mapping-quality/review-queue` (Chip *Review-Queue*) |
| Kennzahlen (Dashboard) | `/compliance/mapping-quality` (Chip *Kennzahlen*) |
| Lücken | `/compliance/mapping-quality/gaps` (Chip *Lücken*) |
| MQS und Lifecycle | Administration > Admin-Hub > **Mapping-Quality-Score** (`/admin/mapping-quality`) |

Rollen: Ansehen darf jeder angemeldete Benutzer. Analyse starten, Review speichern und Mapping neu analysieren braucht mindestens `ROLE_MANAGER`. Die MQS-Admin-Seite braucht Administratorrechte der eigenen Organisation. "Alle MQS neu berechnen" ist dem Super-Admin vorbehalten.

Die globalen Mappings gelten für alle Organisationen einer Instanz. Auf Instanzen mit mehreren Organisationen darf sie nur der Super-Admin ändern (Review, Analyse, Import).

## Voraussetzungen prüfen

Es müssen Frameworks, Anforderungen und Mappings vorhanden sein. Die Seite *Kennzahlen* leitet auf die Compliance-Übersicht um, solange kein Mapping existiert.

```bash
php bin/console doctrine:query:sql "SELECT code, name FROM compliance_framework"
php bin/console doctrine:query:sql "SELECT COUNT(*) FROM compliance_requirement"
php bin/console doctrine:query:sql "SELECT COUNT(*) FROM compliance_mapping"
```

Falls Daten fehlen:

```bash
php bin/console app:load-iso27001-requirements      # ISO-27001-Anforderungen laden
php bin/console app:create-cross-framework-mappings # Cross-Framework-Mappings erzeugen
```

Weitere Wege zu Mappings: **Mapping-Hub** (Wizard, Seed-Pakete) und die Admin-Karte *Mapping-Seeds*.

Ausstehende Migrationen werden über `/quick-fix` oder `php bin/console doctrine:migrations:migrate --no-interaction` eingespielt. Die Tabelle `mapping_gap_item` und die Quality-Felder in `compliance_mapping` sind Teil des Standard-Schemas.

---

## Analyse starten

### Im Browser (empfohlen)

1. Seitenleiste **Compliance** > **Mapping-Hub** > Tab **Qualität** > Chip **Kennzahlen**.
2. Im Block **Mapping-Analyse** zeigt eine Plakette, wie viele Mappings noch ausstehen.
3. Wählen Sie **10 analysieren**, **25 analysieren** oder **50 analysieren** (Test in kleinen Batches) oder **Alle analysieren**.
4. **Re-Analyse** (nur sichtbar, wenn schon Mappings analysiert sind) berechnet alle Mappings mit dem aktuellen Algorithmus neu.
5. Ein Fortschrittsbalken läuft mit. Am Ende meldet die Seite "Analyse abgeschlossen." und bietet **Seite neu laden** an.

### Auf der Konsole

```bash
# Test ohne Speichern
php bin/console app:analyze-mapping-quality --limit=10 --dry-run

# Alle noch nicht analysierten Mappings
php bin/console app:analyze-mapping-quality
```

Optionen:

```bash
--limit=N, -l      # Nur N Mappings analysieren
--framework=CODE, -f  # Nur Mappings eines Frameworks (z.B. ISO27001)
--reanalyze, -r    # Alle Mappings neu analysieren
--low-quality      # Nur Mappings mit niedrigem Quality Score
--dry-run          # Nichts speichern
```

Die Analyse berechnet je Mapping `calculatedPercentage` (Text-Ähnlichkeit), `analysisConfidence`, `qualityScore` und die Similarity-Werte (textual, keyword, structural), legt Gap-Items an und markiert unsichere Mappings als *Benötigt Review*.

Zwei Zusatzbefehle:

```bash
php bin/console app:mapping-quality:sanity-check  # Plausibilitätsprüfung der Analyseergebnisse
php bin/console app:backfill-mqs                  # MQS für Mappings mit Metadaten nachtragen
```

---

## Die Seiten im Überblick

### Kennzahlen (Dashboard)

`/compliance/mapping-quality`

- Karten: Gesamtzahl Mappings, Analysiert, *Benötigt dringend Review*, Mappings mit offenen Gaps
- Durchschnittliche Qualität und durchschnittliches Confidence
- Diagramme: Confidence-Verteilung und Gap-Statistiken nach Priorität
- **Framework-Qualitätsvergleich (Top 10)**
- Schaltflächen oben: **Mapping Review Queue**, **Gaps**, **Zurück**

### Review-Queue

`/compliance/mapping-quality/review-queue`

Drei Listen:

1. **Benötigt dringend Review**: Mappings mit Review-Markierung, mit Original- und berechnetem Prozentsatz.
2. **Niedriges Confidence (<70)**: die unsichersten Mappings.
3. **Große Diskrepanzen (≥20% Unterschied)**: der berechnete Wert weicht stark vom ursprünglichen ab.

Ein Klick auf ein Mapping öffnet das Review.

### Mapping Review (Detailseite)

`/compliance/mapping-quality/review/{id}`

- **Mapping-Übersicht** mit Quell- und Zielanforderung
- **Prozentsätze**: Original (Heuristik), Berechnet (Automatisch), Manuell überschrieben, Final
- **Quality & Confidence** und **Similarity Scores**
- **Identifizierte Gaps** mit Empfehlung, Aufwand und Confidence
- **Review durchführen** (ab `ROLE_MANAGER`): *Manueller Prozentsatz (Override)* (0-150, leer = automatischer Wert), *Review Status* (Unreviewed, In Review, Approved, Rejected) und *Review Notes*

So gehen Sie vor:

1. Berechneten Wert mit dem Originalwert vergleichen, Gaps lesen.
2. Entscheiden: Automatik übernehmen (**Approved**), Wert überschreiben (Override), oder ablehnen (**Rejected**).
3. Notiz eintragen und **Review speichern** wählen. Bei **Approved** entfällt die Markierung *Benötigt Review*.

Mit **Neu analysieren** (oben) wird nur dieses Mapping neu berechnet; die bisherige Analyse wird dabei überschrieben.

### Lücken

`/compliance/mapping-quality/gaps`

- Gesamtzahl der Gaps und geschätzter Aufwand (Stunden, Arbeitstage bei 8 h)
- Gaps nach Priorität (Critical, High, Medium, Low) und nach Typ
- Tabelle der Critical-/High-Gaps, außerdem Gaps mit niedriger Confidence

Gap-Status (`identified`, `planned`, `in_progress`, `resolved`, `wont_fix`) können Sie auf dieser Seite derzeit nicht umstellen: die Schnittstelle dafür existiert, hat aber keine Schaltfläche.

### Admin: Mapping-Quality-Score

`/admin/mapping-quality` (Admin-Hub, Gruppe mit *Cross-Framework-Mappings* und *Mapping-Seeds*)

- Liste der Mappings (max. 200, nach MQS absteigend) mit Filter **Lifecycle-Status** und **Min. MQS**; Kopfzeile: Zahl der Mappings mit MQS < 60 und der veröffentlichten
- **Mapping-Detail**: MQS mit Aufschlüsselung der sechs Dimensionen, Beziehungstyp, Konfidenz, Provenance, Methodik, Begründung
- **Lifecycle-Aktionen**: Zustände `draft`, `review`, `approved`, `published`, `deprecated`; erlaubt sind nur die angebotenen Folgezustände, optional mit Grund (kommt ins Audit-Log). Beim Übergang nach `approved`/`published` werden Pflichtfelder geprüft.
- **Alle MQS neu berechnen** (nur Super-Admin)
- `/admin/mapping-quality/coverage/all`: Coverage je Framework-Paar mit Confidence-Verteilung

---

## Typischer Ablauf

1. **Einmalig:** Voraussetzungen prüfen, dann im Browser oder per Befehl alle Mappings analysieren.
2. **Wöchentlich:** Review-Queue abarbeiten, unsichere Mappings prüfen, Override setzen oder freigeben.
3. **Laufend:** Gap-Übersicht nach Priorität abarbeiten. Die Umsetzung der Lücken selbst geschieht in den Kontrollen und Anforderungen.
4. **Monatlich oder nach Framework-Updates:** Re-Analyse (`--reanalyze` oder Knopf **Re-Analyse**); MQS-Admin-Seite auf Lifecycle-Stand prüfen.

---

## Häufige Probleme

**"No mappings found to analyze"** (Konsole): Keine Mappings oder alle schon analysiert. Mappings erzeugen (`app:create-cross-framework-mappings`) oder `--reanalyze` verwenden.

**Dashboard leitet auf die Compliance-Übersicht um:** Es gibt noch keine Mappings (Hinweis "Keine Compliance-Mappings in der Datenbank vorhanden"). Siehe Voraussetzungen.

**Niedrige Confidence überall:** Die Anforderungstexte sind zu kurz (unter ca. 20 Wörter). Texte erweitern und mit `--reanalyze` neu analysieren, oder niedrige Werte bei kurzen Anforderungen akzeptieren.

**Sehr viele Gaps (>1000) bei der ersten Analyse:** Normal. Critical und High zuerst bearbeiten, Low-Gaps können zurückstehen.

**Analyse dauert lange (>30 Minuten bei >2000 Mappings):** Nach Framework getrennt starten (`--framework=ISO27001`, dann `GDPR`, `NIS2`) oder mit `--limit=100` wiederholen. Im Browser läuft die Analyse in Batches von höchstens 100 Mappings je Aufruf.

**Aktion wird mit 403 abgelehnt:** Rolle unter `ROLE_MANAGER` oder, auf einer Instanz mit mehreren Organisationen, kein Super-Admin.

**Nachtlauf per Cron** (optional):

```bash
0 2 * * * www-data php /var/www/html/bin/console app:analyze-mapping-quality --limit=500 >> /var/log/mapping-analysis.log 2>&1
```

---

## Checkliste: Erfolgreiches Setup

- [ ] Frameworks, Anforderungen und Mappings vorhanden
- [ ] Analyse abgeschlossen (Browser oder Konsole)
- [ ] Seite *Kennzahlen* zeigt Karten und Diagramme
- [ ] Review-Queue zeigt Mappings
- [ ] Mindestens ein Mapping reviewed
- [ ] Seite *Lücken* zeigt Statistiken
- [ ] Admin-Seite *Mapping-Quality-Score* zeigt MQS-Werte

---

**Version:** v4.2.1
**Stand:** Dezember 2026
