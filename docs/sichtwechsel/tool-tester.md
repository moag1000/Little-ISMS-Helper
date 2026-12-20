# Tool-Tester-Sicht — Reale Umsetzung, i18n, UX-Konsistenz

> **Wer:** QA-Engineer mit 3–7 Jahren Erfahrung, davon 1–2 Jahre in GRC-Umfeld. ISMS-Basics: liest Klauseln + Artikel, kennt Annex-A-Controls als Konzept, Risiko-Behandlung in groben Zügen.
> **Denkweise:** "Funktioniert es WIRKLICH?" — Tool benutzen, Edge-Cases provozieren, Effizienz messen. Kein Berater-Tiefe — bei Norm-Auslegung fragt er den Compliance-Manager.
> **Frust-Trigger:** Hardcoded Text, Übersetzungs-Drift, Aurora-Inkonsistenzen, Empty-States ohne CTA, Dashboard-Drift (KPI ≠ Liste), Permissions-Lücken.
>
> Berichtsweg: Compliance-Manager (Test-Charters rein, strukturierte Bug-Listen raus). Schnittstellen: UX-Specialist, ISB.
>
> Volle Persona-Definition: [`.claude/skills/persona-tool-tester`](../../.claude/skills/persona-tool-tester/)

[← Zurück zur Übersicht](README.md)

Die Bilder zeigen die Demo-Organisation „Musterwerk GmbH“ und stammen von einem Benutzer mit allen Rollen, darunter Super-Admin. Fast alle Seiten dieser Sicht öffnen nur Admins. Jedes Bild ist ein Fensterausschnitt.

---

## Aurora-Design-System (Komponenten-Showcase)

Seite `/dev/design-system`, nur in der Dev-Umgebung erreichbar. Der „Aurora v4 Living Styleguide“ zeigt die Aurora-Komponenten mit Live-Vorschau und kopierbarem Twig-Snippet. Oben steht eine Sprungleiste (Page-Header, Section, Feature-Card, Empty-State, Hero, Filter-Chip, Entity-Card und weitere), darunter die Oberflächen-Varianten.

![Aurora Design System](img/tool-tester/design-system.png)

> *"Ich klicke jede Komponente durch — wenn die Live-Verwendung im Modul anders aussieht als hier, ist das Drift."*

Referenzdoku: [`docs/design_system/`](../design_system/), [`templates/_components/`](../../templates/_components/) und [_CARD_GUIDE.md](../../templates/_components/_CARD_GUIDE.md).

---

## Mapping-Qualität

Seite `/admin/mapping-quality`, Menü *Administration*. Je Cross-Framework-Mapping ein Qualitätswert (MQS 0–100) mit sechs Dimensionen: Provenance, Methodology, Confidence, Coverage, Bidirectional Coherence, Lifecycle. Die Liste zeigt Quelle → Ziel, Beziehung, Konfidenz, Lifecycle-Status und MQS. Oben rechts: „Coverage-Übersicht“ und „Alle MQS neu berechnen“. Der Chip „172 mit MQS < 60“ zählt die Mappings unter dem Schwellwert.

![Mapping-Qualität](img/tool-tester/mapping-quality.png)

> *"Mappings unter Konfidenz X — wer reviewt? Welche haben keinen Provenance-Block?"*

In der Demo stehen alle 172 Mappings im Lifecycle „Draft“ und haben noch keinen MQS (Strich in der Spalte). Der Tester findet die Lücken, der Compliance-Manager steuert die Korrektur.

---

## Coverage-Übersicht

Je Framework-Paar: Abdeckung der Quell-Anforderungen, Verteilung der Konfidenz (high, medium, low) und die Lücke ohne Mapping. Die Seite beantwortet die Frage „Wie viel von Y ist durch X abgedeckt — und wie sicher sind wir uns dabei?“. Gezählt wird, was mindestens ein veröffentlichtes oder freigegebenes Mapping hat.

![Coverage-Übersicht](img/tool-tester/mapping-quality-coverage.png)

Wenn ein Framework-Stamm-Control ohne Cross-Mapping bleibt, ist Data-Reuse kaputt: Das ist eine Befundquelle.

---

## Data-Repair und Schema-Drift

Admin-Werkzeug für Schema-Drift, verwaiste Datensätze, Organisations-Zuordnungen und Duplikate. Der Tester provoziert Inkonsistenzen und prüft den Fix.

Testschwerpunkte:

- Schema-Reconcile (Dry-Run und echt)
- Zuordnung verwaister Assets
- Korrektur falscher Organisations-Zuordnung (Isolation zwischen Organisationen)
- Duplikat-Bereinigung je Entität

Die Seite „System-Gesundheit“ (siehe unten) zeigt Schema-Abweichungen als „offene DDL-Statements“. Ein Schema-Exception-Subscriber fängt Admin-Pfade mit Schema-Abweichung ab; ein Lauf von `php bin/console app:schema:reconcile` vor der Aufnahme von Bildern verhindert, dass nur die Hinweisseite erscheint.

---

## Loader-Fixer

Seite `/admin/loader-fixer`. Führt die Framework-Loader idempotent aus und ergänzt fehlende Anforderungen aus aktualisierten Katalog-Versionen, ohne bestehende Einträge zu ändern. Je Zeile: Framework-Code, Name, aktuell geladene Anforderungen, Status (geladen oder nicht geladen) und „Nachziehen“. Oben löst „Alle Loader nachziehen“ alle Loader aus.

![Loader-Fixer](img/tool-tester/loader-fixer.png)

Der Tester prüft: Läuft jeder Loader einzeln durch? Ist er idempotent? Geht bei einem zweiten Lauf nichts verloren?

---

## Admin-Panel

Seite `/admin`. Das Admin-Panel bündelt die Module in Bereichen (laut Seitenkopf: 65 Module in 8 Bereichen) mit Suchfeld „Modul suchen“. Im Bild der Bereich „Organisation“ (Organisationen, Konzernstruktur, Standorte, Organisations-Branding, Compliance-Einstellungen, Trust Center, Policy-Optik, Report-Optik), darunter beginnt „Zugriff & Identität“.

![Admin-Panel](img/tool-tester/admin-hub.png)

---

## Systemeinstellungen

Seite `/admin/settings`. Gruppen: Systemkonfiguration (Anwendungs-, Sicherheits- und Quick-Fix-Einstellungen), Benutzer & Zugriff (SSO-Identity-Provider) und Plattform-Konfiguration (E-Mail-Branding, Berichtsdarstellung, Richtliniendarstellung). Die Sicherheitskachel zeigt die aktuellen Werte, zum Beispiel Mindestlänge des Passworts und MFA-Pflicht.

![Systemeinstellungen](img/tool-tester/admin-settings.png)

Die Seite „Anwendungseinstellungen“ (`/admin/settings/application`) hält Zeitzone, Datumsformat und Datums-/Zeitformat. Die Einstellungen gelten für alle Organisationen und Benutzer.

![Anwendungseinstellungen](img/tool-tester/admin-settings-application.png)

Der Tester prüft: Ändert sich die Anzeige wirklich, wenn er das Format wechselt? Module schaltet man nicht hier, sondern in der Modul-Verwaltung (`/admin/modules`), siehe [Compliance-Manager-Sicht](compliance-manager.md).

---

## Monitoring (Gesundheit, Performance, Fehler)

Die **Gesundheit** zeigt Systemstatus, Datenbank (Status, Antwortzeit, Treiber), Doctrine-Schema-Validierung (Entity-Mapping, offene DDL-Statements), Festplatte, PHP, Symfony-Version, Umgebung und Cache mit „Cache leeren“. Im Bild steht der Status „Warnung“, weil das Datenbank-Schema der Demo-Instanz 289 offene DDL-Statements hat.

![Monitoring Gesundheit](img/tool-tester/monitoring-health.png)

Die **Performance** zeigt Anfragen und aktive Benutzer der letzten 24 Stunden, Speichernutzung, Top-Aktionen und aktivste Entitäten.

![Monitoring Performance](img/tool-tester/monitoring-performance.png)

Das **Fehlerprotokoll** zeigt die letzten Einträge der Log-Datei mit Filtern nach Menge, Stufe, Channel, Zeitraum und Text.

![Monitoring Fehler](img/tool-tester/monitoring-errors.png)

Der Tester provoziert einen Fehler und prüft, ob er hier erscheint.

---

## Sitzungen

Seite `/admin/sessions`: aktive Sitzungen mit Benutzer, IP-Adresse, User-Agent, letzter Aktivität, Beginn und Dauer, je Sitzung eine Schaltfläche zum Beenden. Chips zählen aktive Sitzungen, Sitzungen der letzten 24 Stunden, Benutzer und die Obergrenze gleichzeitiger Sitzungen (hier 5).

![Sitzungen](img/tool-tester/sessions.png)

Der Tester prüft: Beendet „Beenden“ die Sitzung sofort? Wirkt die Obergrenze?

---

## Benutzer und Rollenvorlagen

Die **Benutzerverwaltung** (`/admin/users`) listet Name, E-Mail, Rollen, Auth-Provider, Status und letzte Anmeldung. Oben: CSV-Export und „Neuer Benutzer“.

![Benutzer](img/tool-tester/users.png)

Die **Rollenvorlagen** (`/admin/roles/templates`) sind vordefinierte Berechtigungssätze (Auditor, Risk Manager, Compliance Officer, Incident Manager, Asset Manager, Read-Only User). „Vorlage verwenden“ legt eine Rolle daraus an. Die Beschreibungen und Berechtigungsnamen stehen noch auf Englisch.

![Rollenvorlagen](img/tool-tester/roles-templates.png)

Der Tester prüft die Berechtigungs-Matrix je Rolle.

---

## Alva-Hint-Statistik

Seite `/admin/alva-hint/stats`: je Hint-Schlüssel die Zahl der Anzeigen (Renders), Verwerfungen (Dismissals), Snooze, Nutzer und die Dismiss-Rate. Das Diagramm darüber stellt Renders und Dismissals gegenüber.

![Alva-Hint-Statistik](img/tool-tester/alva-hint-stats.png)

Der Tester misst, ob Hinweise sinnvoll auslösen: viele Renders bei null Verwerfungen heißt in der Demo schlicht, dass niemand sie weggeklickt hat.

---

## Tour-Texte anpassen

Seite `/admin/tours/content`. Die Standardtexte der Touren liegen in `translations/guided_tour.*.yaml`; Admins können je Tour, Schritt und Sprache einen organisationsspezifischen Override setzen. Ein leeres Feld heißt: Standardtext. Im Bild die Liste der Touren (Neu-Nutzer, Compliance-Manager, CISO, ISB, Risk-Owner, Auditoren, Leitung, Risikomanagement, BCM, Datenschutz, MRIS, Mapping).

![Tour-Texte anpassen](img/tool-tester/tour-content-admin.png)

Der Tester prüft die Parität DE/EN und den Ablauf.

---

## Prüfung der englischen Oberfläche

Der Sprachumschalter (DE/EN, oben rechts) stellt die Oberfläche um. Jede deutsche Seite braucht ein übersetztes englisches Gegenstück, ohne deutsche Reste.

![EN-Dashboard](img/tool-tester/en-locale-dashboard.png)

![EN-SoA](img/tool-tester/en-locale-soa.png)

> *"In `translations/risk.de.yaml` heißt es 'Eintrittswahrscheinlichkeit', im EN-Form-Label 'Likelihood'. Konsistent? Ja. Aber EN-Tooltip sagt 'Probability' — Drift."*

Werkzeug: [`scripts/quality/check_translation_issues.py`](../../scripts/quality/check_translation_issues.py) findet hartcodierten Text und fehlende Domains.

---

## Querverweise

- **Aurora-Komponenten-Doku**: [`docs/design_system/`](../design_system/)
- **Translation-Quality-Tool**: [`scripts/quality/check_translation_issues.py`](../../scripts/quality/check_translation_issues.py)
- **Common Pitfalls (Aurora-Specificity)**: [`CLAUDE.md`](../../CLAUDE.md), Abschnitt „Common Pitfalls“
- **Compliance-Manager** (Vorgesetzter, Test-Charters): [Compliance-Manager-Sicht](compliance-manager.md)
- **UX-Specialist-Skill**: `.claude/skills/ux-specialist/`

---

## Auffälligkeiten in den Bildern

Beim Durchgehen dieser Bilder sind dem Tester diese Stellen aufgefallen (Datenstand der Demo, nicht alles ist ein Fehler):

- Die Kennzahl „Gesamtkonformität“ im CISO-Dashboard (3,2 %) und „Compliance“ im Executive Summary Bericht (52,2 %) sind verschiedene Größen mit ähnlichem Namen.
- Die Seite „Transitive Compliance“ zählt 0 Beziehungen, der Mapping-Hub 172 Mappings (alle im Status „Draft“).
- Der Impact-Score der Geschäftsprozesse steht als „8/5“ in der Liste.
- Die Anforderungs-Liste mischt englische Spaltenköpfe und Rohwerte („not_started“) mit deutschem Text.

---

[← Externer Auditor](auditor-external.md) · [Zurück zur Sichtwechsel-Übersicht](README.md)
