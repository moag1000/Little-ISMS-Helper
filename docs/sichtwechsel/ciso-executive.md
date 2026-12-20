# CISO-Sicht — Executive in 30 Sekunden

> **Wer:** CISO mit 10+ Jahren Security-Verantwortung, Vorstandsberichterstattung, Budget- und Personalverantwortung.
> **Denkweise:** Risk/Cost/Benefit vor Compliance-Perfektion. Business-Enabler, nicht Blockierer.
> **Frust-Trigger:** Detailtiefe ohne Aggregation, fehlende Vergleiche (YoY, Benchmark), nicht quantifizierte Risiken.
>
> Volle Persona-Definition: [`.claude/skills/persona-ciso-executive`](../../.claude/skills/persona-ciso-executive/)

[← Zurück zur Übersicht](README.md)

Die Bilder zeigen die Demo-Organisation „Musterwerk GmbH“ und stammen von einem Benutzer mit allen Rollen. Zahlen und leere Bereiche sind der Stand der Demo-Daten.

---

## CISO-Dashboard

Seite `/dashboards/ciso`, Menü *Mein Cockpit*. Strategische Übersicht zur Informationssicherheit.

![CISO-Dashboard](img/ciso-executive/ciso-dashboard.png)

> *"Wo steht unser Reifegrad? Wie viele offene Top-Risiken trage ich aktuell im Report an den Vorstand? Kann ich das ohne ISB-Zuarbeit selbst ziehen?"*

Im Bild: Alva-Tipps mit Handlungsbedarf (versäumte Meldefristen, genehmigte Richtlinien ohne Bestätigung, kritische Assets ohne Risiko-Eintrag), vier Kennzahlen (Gesamtkonformität, Control-Compliance, hohe Risiken, Risikotrend) und der Block „Risiko in Euro“ mit dem erwarteten Jahresschaden. Er braucht Schadenshöhe und Häufigkeit am Risiko. Die Demo hat dafür keine Werte („0 von 12 offenen Risiken“ bewertet), deshalb steht dort ein Strich. Darunter folgt die Standortkarte.

Oben rechts wechselt die Schaltfläche „Leitungsansicht“ ins Leitungs-Dashboard.

---

## Leitungs-Dashboard

Seite `/dashboards/board` für die Rolle Leitung (`ROLE_TOP_MGMT`). Admins erben diese Rolle nicht; sie wird in der Benutzerverwaltung vergeben.

![Leitungs-Dashboard](img/ciso-executive/board-dashboard.png)

Links „Zu entscheiden“: Dinge, die die Leitung billigen muss, etwa Informationssicherheitsleitlinie, Risikokriterien, Erklärung zur Anwendbarkeit, Sicherheitsziele, Ressourcen und die Risikomanagementmaßnahmen nach NIS-2 (Art. 20 Abs. 1). Je Punkt gibt es „Vorlage erstellen“. Rechts „Letzte Entscheidungen“ (in der Demo leer). Oben rechts erzeugt „One-Pager (PDF)“ die Vorlage für die Sitzung. Darunter folgt „Was bei dir ansteht“.

NIS-2 Art. 20 verlangt, dass die Leitung die Risikomanagementmaßnahmen billigt und überwacht. Diese Seite hält fest, was gebilligt ist und was noch fehlt.

---

## Erweiterte Analytics

Seite `/analytics/advanced`. Vier Kennzahlen (Gesamt-Compliance, Maßnahmenwirksamkeit, Umsetzungsrate, Risiko-Geschwindigkeit) und Kacheln, die zu den Analyse-Dashboards führen: Multi-Framework-Compliance, Maßnahmenwirksamkeit, Risiko-Prognose, Asset-Kritikalität und Basis-Analytics.

![Erweiterte Analytics](img/ciso-executive/analytics-advanced.png)

> *"Was kostet uns Nicht-Umsetzung von Control X?"*

Die Analytics liefern Compliance, Umsetzungsrate und Wirksamkeit der Maßnahmen. Eine Kostenrechnung je Control gibt es dort nicht. Euro-Werte entstehen nur aus Schadenshöhe und Häufigkeit am einzelnen Risiko (siehe „Risiko in Euro“ im CISO-Dashboard).

Die Seite „Multi-Framework Compliance Analytics“ (`/analytics/compliance/frameworks`) vergleicht die Frameworks mit Balkendiagramm, Zusammenfassung je Framework und, auf eigenen Reitern, Überlappung und Roadmap:

![Multi-Framework-Compliance-Analytics](img/ciso-executive/compliance-frameworks-radar.png)

---

## Risiko-Prognose

Seite `/analytics/risk/forecast`: Risikoniveau-Prognose über die nächsten Monate, Risiko-Geschwindigkeit der letzten 30 Tage, Reiter für Risikoappetit und Anomalien.

![Risiko-Prognose](img/ciso-executive/risk-forecast.png)

Das Diagramm zeigt die Zahl der Risiken je Stufe und die Prognose daraus. Es ist eine Zählung, keine Euro-Rechnung. In den Demo-Daten steigt die Kurve erst im Dezember 2026 von 0 auf 12. Die Zahlen unter „Prognose-Details“ („+11 (1100 %)“) sind ein Effekt davon, nicht ein Befund über die Organisation.

---

## Executive Summary Bericht

Seite `/reports/management/executive`. Kennzahlen zu Assets, Risiken, Compliance und Maßnahmen, Risikoverteilung, Umsetzungsstatus der Maßnahmen, danach Vorfälle (12 Monate), Audits und Schulungen. Ein Zeitraum lässt sich über „Von“ und „Bis“ eingrenzen.

![Executive Summary Bericht](img/ciso-executive/executive-report.png)

Die Schaltfläche „PDF herunterladen“ erzeugt den Bericht als PDF, ein Link daneben die englische Fassung.

---

## Management-Berichte

Seite `/reports/management` (Breadcrumb: Berichte → Management-Berichte). Vier Kennzahlen und darunter Berichtskategorien: Executive Summary, Risikomanagement, Business Continuity, Compliance, Audit-Management, Asset-Management und weitere. Jede Kategorie führt über „Berichte anzeigen“ zu den Einzelberichten, viele davon auch als PDF oder Excel.

![Management-Berichte](img/ciso-executive/management-reports.png)

Berichte, die automatisch per Mail kommen sollen, richtet man unter `/reports/scheduled` ein (Geplante Berichte). Die Hub-Seite selbst verlinkt sie nicht.

---

## AI-Agent-Inventar

Seite `/ai-agents`: Verzeichnis der KI-Agenten der Organisation. Ein AI-Agent ist ein Asset mit dem Subtyp `ai_agent` (zum Beispiel ein Coding-Assistent oder ein eigener MCP-Server). Die Seite verweist auf die Anforderungen, die so erfasst werden: EU AI Act Art. 6/9–16, ISO 42001 Anhang A, MRIS MHC-13 und ISO 27001 A.5.16/A.8.27.

![AI-Agent-Inventar](img/ciso-executive/ai-agents.png)

Je Agent verlangt das Tool neun Pflichtfelder (unter anderem Risikoklassifikation, Zweckbestimmung, Datengovernance, Human Oversight und Anbieter). In der Demo sind keine Agenten angelegt. Kosten oder Budget-Verbrauch zeigt die Seite nicht.

---

## Was in dieser Sicht nicht belegt ist

Bilder und Seiten zeigen für diese Rolle nicht:

- Szenario-Simulation („was wenn wir Control Y nicht umsetzen?“).
- Branchen-Benchmarks (Vergleich mit einer Peer-Group).
- Eine Verknüpfung von Controls mit Budget und Personalaufwand.

---

[← ISB-Sicht](isb-practitioner.md) · [Übersicht](README.md) · [Nächste Persona: Compliance-Manager →](compliance-manager.md)
