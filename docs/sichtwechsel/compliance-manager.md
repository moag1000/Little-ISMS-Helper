# Compliance-Manager-Sicht — Framework-Portfolio + Reuse

> **Wer:** Head of GRC oder Leiter IT-Compliance, 6–12 Jahre Erfahrung, dem CISO unterstellt, leitet 2–6-köpfiges Compliance-Team.
> **Denkweise:** Effizienz + Effektivität. Data-Reuse obsessiv. Frameworks als Venn-Diagramm, nicht als Stapel.
> **Frust-Trigger:** Jede Form von Dateneingabe-Redundanz. Framework-spezifische Silos ohne Brücken. Fehlende Mappings, wo der Markt sie hat.
>
> Volle Persona-Definition: [`.claude/skills/persona-compliance-manager`](../../.claude/skills/persona-compliance-manager/)

[← Zurück zur Übersicht](README.md)

Die Bilder zeigen die Demo-Organisation „Musterwerk GmbH“ und stammen von einem Benutzer mit allen Rollen. In dieser Demo sind die Mappings noch nicht freigegeben und die meisten Frameworks nicht bewertet; viele Werte stehen deshalb auf 0 %. Das ist der Datenstand, nicht das Normalbild eines gepflegten Portfolios.

---

## Compliance-Management

Seite `/compliance`, Menü *Compliance*. Oben die Einstiege: Mapping Quality Dashboard, Framework-Mappings, Transitive Mappings, Frameworks vergleichen und „Frameworks verwalten“. Darunter das „Reifegrad-Portfolio“: je Framework die Reifestufe von L0 (nicht erfasst) bis L5, die Abdeckung, die Zahl der Cross-Mappings und die Bedingung für die nächste Stufe.

![Compliance-Management](img/compliance-manager/compliance-overview.png)

> *"Wir sind 27001-zertifiziert und jetzt NIS2-pflichtig geworden. Welche NIS2-Art.-21-Anforderungen sind durch bestehende 27001-Controls bereits erfüllt?"*

Die Demo-Organisation hat 18 aktive Frameworks. Welche Frameworks im Katalog stehen und welche geladen sind, zeigt der [Loader-Fixer](tool-tester.md) in der Tester-Sicht.

---

## Compliance-Wizards

Seite „Compliance Wizards“: geführte Prüfungen je Norm, jede Karte mit den benötigten und empfohlenen Modulen und der Zahl der Prüfbereiche. Im Bild: ISO 27001:2022 Readiness, NIS2 Compliance, DORA Readiness; weiter unten TISAX, DSGVO und ISO 22301.

![Compliance-Wizards](img/compliance-manager/compliance-wizard.png)

Die Karten nennen, welche ISMS-Module ein Wizard braucht (zum Beispiel Controls, Incidents, Assets). Ohne diese Module lässt sich die Prüfung nicht sinnvoll durchführen.

---

## Cross-Framework-Mapping

Seite „Framework-übergreifende-Mappings“, Reiter *Vergleich → Cross-Framework*. Die Abdeckungsmatrix zeigt für jedes Paar aus Quell- und Ziel-Framework, welcher Anteil der Anforderungen über Mappings abgedeckt ist.

![Cross-Framework-Matrix](img/compliance-manager/compliance-cross-framework.png)

Die Reiter *Übersicht, Mappings, Qualität, Vergleich* sind dieselben wie im Mapping-Hub. Unter *Vergleich* liegen außerdem Framework-Vergleich, Transitiv und Abdeckung.

---

## Transitive Compliance

Die Seite wertet aus, wie Frameworks sich über Mappings gegenseitig abdecken: gesamte Beziehungen, transitive Abdeckung, Hebelrate und genutzte Frameworks. Exporte als PDF, Excel und CSV. „Fehlende Mappings ergänzen“ führt zur Mapping-Arbeit.

![Transitive Compliance](img/compliance-manager/compliance-transitive.png)

Control A erfüllt Anforderung B, B entspricht Anforderung C: Die Kette macht sichtbar, was ein einmal erfüllter Nachweis in anderen Frameworks bringt. In der Demo steht die Seite auf „Noch keine Framework-Mappings vorhanden“.

---

## Reuse-Heatmap

Seite *Data-Reuse-Hub → Reuse-Heatmap*. Welche Dokumente und welche Lieferanten stützen mehrere Anforderungen? Helle Kacheln bedeuten wenig Wiederverwendung, rote viel. Ein Hinweis warnt vor Monokultur: Fällt ein einzelnes Artefakt weg, bricht die Abdeckung vieler Frameworks ein.

![Reuse-Heatmap](img/compliance-manager/data-reuse-heatmap.png)

In der Demo ist noch kein Dokument als Evidence an eine Anforderung gehängt; die Kacheln sind deshalb leer. Evidence ordnet man auf der Seite der einzelnen Anforderung zu.

---

## Mapping-Hub

Der Einstieg für alle Mapping-Arbeit: Kennzahlen (Mappings insgesamt, noch zu prüfen, bidirektional, aktive Frameworks), „Neues Mapping (Wizard)“, „Seed-Kataloge“ (fertige Mapping-Pakete) und „Mapping-Qualität“. Die Mapping-Bibliothek liegt als YAML unter [`fixtures/library/mappings/`](../../fixtures/library/mappings/), git-versioniert und diff-fähig.

![Mapping-Hub](img/compliance-manager/mapping-hub.png)

---

## Mapping-Assistent

Der Assistent legt ein Cross-Framework-Mapping in vier Schritten an: Framework-Paar wählen, Anforderungs-Paar wählen (Schritt 2 erscheint erst nach Schritt 1, die Auswahl ist auf die gewählten Frameworks gefiltert), Mapping-Typ (vollständig 100 %, teilweise 70 %, schwach 30 %, übertrifft 120 %) mit Konfidenz, dann Begründung und Richtung. Der Typ füllt Prozent (0–150 %) und Konfidenz vor; beides bleibt änderbar. Wer lieber ein Formular will, nutzt „Klassisches Formular“.

![Mapping-Assistent](img/compliance-manager/mapping-wizard.png)

---

## Anforderungs-Liste

Seite „Compliance-Anforderungen“: alle Anforderungen aller geladenen Frameworks in einer Tabelle mit Suche und Filtern, Spalten ID, Titel, Framework, Kategorie, Priorität, Erfüllung und Anwendbarkeit. Im Bild stehen 1051 Anforderungen.

![Anforderungs-Liste](img/compliance-manager/requirements-list.png)

Die Spaltenköpfe und der Status „not_started“ erscheinen im Bild noch in Englisch beziehungsweise als technischer Wert.

---

## Lieferanten

Seite „Lieferantenmanagement“. Oben die Exporte (LkSG-Jahresbericht, Register of Information, ITS-konform) und die ICT-Provider-Bibliothek, darunter die Liste mit Leistung, Kritikalität, Status, Risiko-Score und ISO-27001-Spalte.

![Lieferanten](img/compliance-manager/suppliers.png)

Ein Lieferant, einmal gepflegt, dient mehreren Normen: dem Register der IKT-Drittdienstleister nach DORA, den Lieferanten-Controls aus ISO 27001 Anhang A und der Auftragsverarbeitung nach DSGVO Art. 28.

---

## Policy-Wizard

Seite `/policy-wizard`. Drei Modi: „Vollständiger Lauf“ (sieben Schritte bis zur Generierungsphase), „Gezielter Re-Run“ (einzelne Abschnitte nach einem Audit-Finding oder einer Rechtsänderung neu erzeugen) und „Sandbox-Vorschau“ (Probelauf ohne Speichern). Darüber erzeugt „Einzelne Richtlinie erzeugen“ eine Richtlinie aus den Angaben des letzten Laufs. Oben rechts liegen die Konzern-Defaults.

![Policy-Wizard](img/compliance-manager/policy-wizard.png)

Der **Konzern-Roll-Up** zeigt die Policy-Abdeckung über alle Tochtergesellschaften der Holding und erzeugt einen One-Pager für den Vorstand. Er ist den Konzern-Rollen vorbehalten. Die Demo-Organisation ist keine Holding und zeigt deshalb nur den Hinweis darauf.

![Konzern-Roll-Up](img/compliance-manager/policy-wizard-konzern-rollup.png)

---

## Branchen-Presets

Seite `/admin/industry-presets`, nur für Admins. Branchen-Bündel als YAML unter [`fixtures/library/presets/`](../../fixtures/library/presets/): Deutscher Mittelstand mit NIS2, Health-Care mit DORA-Exposure, KRITIS Energie-Sektor und SaaS-Startup ISO 27001. Jede Karte nennt, wie viele Module, Frameworks, Initial-Controls und Dokumente sie mitbringt. „Preview“ zeigt vorab, was passiert; „Anwenden“ ergänzt Module und Frameworks und legt die Initial-Controls und Dokument-Entwürfe an. Vorhandene Datensätze bleiben unverändert. Mappings kommen getrennt aus der Mapping-Bibliothek.

![Branchen-Presets](img/compliance-manager/industry-presets.png)

---

## GSTOOL-XML-Import

Seite für Admins unter *Administration → GSTOOL XML-Import*. Fünf Phasen: Zielobjekte als Assets mit Schutzbedarf, Modellierungs-Beziehungen als Abhängigkeiten, dann Bausteine, Maßnahmen und Risikoanalyse. Der Import erwartet ein einfaches XML-Zwischenformat (Schema `gstool_xml_v1`); echte GSTOOL-Exporte müssen zuerst dorthin umgewandelt werden. „Vorschau“ ist vorausgewählt und schreibt nichts in die Datenbank, empfohlen für den ersten Test.

![GSTOOL-Import](img/compliance-manager/gstool-import.png)

---

## Daten-Wiederverwendungs-Insights (BCM)

Die Seite zeigt, wie BCM-Daten die Schutzbedarfsanforderungen von Assets verbessern. Die Business Impact Analysis liefert die Wiederanlaufzeit (RTO) je Geschäftsprozess; daraus leitet das Tool einen Vorschlag für die Verfügbarkeitsanforderung der unterstützenden Assets ab (RTO ≤ 1 Stunde: Stufe 5, ≤ 4 Stunden: Stufe 4, ≤ 24 Stunden: Stufe 3, ≤ 72 Stunden: Stufe 2). Die Kennzahlen zeigen Geschäftsprozesse, beeinflusste Assets, Empfehlungen und die Reuse-Rate.

![BCM-Data-Reuse-Insights](img/compliance-manager/bcm-data-reuse-insights.png)

Der Text der Seite ist teilweise noch Englisch.

---

## Querverweise

- **Modul-Aktivierung**: Admin → Modul-Verwaltung (`/admin/modules`); im Bild sind alle 45 Module aktiv.

  ![Modul-Verwaltung](img/admin/modules-overview.png)

- **Leitungs- und CISO-Sicht**: [CISO-Sicht](ciso-executive.md)
- **Audit-Beweissammlung**: [Auditor-Sicht](auditor-external.md)

---

[← CISO](ciso-executive.md) · [Übersicht](README.md) · [Nächste: Junior-Implementer →](implementer-junior.md)
