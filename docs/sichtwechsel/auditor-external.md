# Externer Auditor — Evidence statt Erzählungen

> **Wer:** Leitender Auditor einer akkreditierten Zertifizierungsstelle (ISO 27001, 27701, 22301, BSI IT-Grundschutz). ISO 19011 als Methodikrahmen.
> **Denkweise:** "Zeige es mir" statt "erzähl es mir". Konsistenz Policy↔SoA↔Umsetzung↔Wirksamkeit. Major-/Minor-NC, Observation, OFI.
> **Frust-Trigger:** Audit-Trail nicht manipulationssicher, kein Stichtags-Export, fehlende Versionierung, NC-Management ohne Ursachenanalyse.
>
> Volle Persona-Definition: [`.claude/skills/persona-auditor-external`](../../.claude/skills/persona-auditor-external/)

[← Zurück zur Übersicht](README.md)

Die Bilder zeigen die Demo-Organisation „Musterwerk GmbH“ und stammen von einem Benutzer mit allen Rollen. Ein Auditor mit nur `ROLE_AUDITOR` sieht weniger Menüeinträge und keine Admin-Seiten.

---

## Auditor-Dashboard

Seite `/dashboards/auditor` für Benutzer mit `ROLE_AUDITOR`: Audit-Planung und Nachweissammlung.

![Auditor-Dashboard](img/auditor-external/auditor-dashboard.png)

Im Bild: fünf Kennzahlen (Audits im laufenden Jahr, Bevorstehend, Offene Feststellungen, Überfällige Maßnahmen, Nachweisabdeckung), die Liste „Was bei dir ansteht“, rechts die Downloads (Zertifizierungspaket und Audit-Paket, Zertifizierungsreife, Nachweispaket, Ergebnis der Managementbewertung als PDF, Quartalstrend, Leitungs-One-Pager). Unter dem Bildausschnitt folgen Audit-Zeitplan und Nachweis-Status. Die Schaltfläche „Auditplan“ oben rechts öffnet die Liste der internen Audits.

Der Auditor liest überall, schreibt aber nur in der Audit-Arbeit (Audits, Checklisten, Feststellungen, Auditbericht), in Kommentaren und bei Exporten (`ReadOnlyRoleSubscriber`).

---

## Interne Audits

Seite „Internes Audit“: die Liste der Audits mit Nummer, Titel, Geltungsbereich, geplantem Datum und Status. Die Chips über der Liste zählen die Audits je Status (geplant, in Bearbeitung, abgeschlossen). Rechts oben steht „Als Excel exportieren“.

![Interne Audits](img/auditor-external/audit-program.png)

> *"Welche Audits sind geplant, und was ist daraus geworden?"*

---

## SoA — Anwendbarkeitserklärung

Die SoA mit den Controls aus ISO 27001:2022 Anhang A, gruppiert nach Kategorie. Oben stehen die Exporte (HTML, PDF, Audit-Workbook als Excel, gefilterte Liste), der Status „Freigabe durch die Leitung“ und der Link „Eingefrorene Stände“.

![SoA](img/isb-practitioner/soa.png)

> *"Bitte zeigen Sie mir Evidence zu Control A.5.1 für den Zeitraum Q1–Q3."*

Je Control hält die SoA, ob es anwendbar ist, die Begründung und den Umsetzungsstand. Wer den Stand zu einem Stichtag festhalten will, legt einen Audit-Freeze an (nächster Abschnitt).

---

## Audit-Freeze

Menü *Compliance → Audit-Freeze (SoA-Stichtag)*, Seite `/audit-freeze`. Die Liste sehen Auditoren; einen Freeze anlegen und das PDF erzeugen dürfen Benutzer ab `ROLE_MANAGER`.

![Audit-Freeze](img/auditor-external/audit-freeze.png)

Ein Freeze sichert zum gewählten Stichtag den SoA-Stand, die Anforderungsabdeckung je Framework, KPIs und die Top-Risiken als Datensatz und versiegelt ihn mit einem SHA-256-Hash. Er ist unveränderlich, lässt sich jederzeit prüfen (Hash neu berechnen) und wird im Audit-Log protokolliert.

Eine Grenze steht in jedem Freeze selbst: Erfüllungswerte und Risikostufen werden nicht historisiert. Der Freeze enthält die Werte vom Zeitpunkt der Erzeugung, nicht die vom Stichtag. Das Datum ist das Etikett des Standes. Der Freeze sollte also am oder kurz nach dem Stichtag entstehen.

Die Demo-Organisation hat noch keinen Freeze, daher die leere Liste im Bild.

ISO 27001 Klausel 9.2 (interne Audits) und 9.3 (Managementbewertung) verlangen nachvollziehbare Nachweise. Der Freeze hält den Stand fest, auch wenn die Live-Daten danach weiterlaufen.

---

## Audit-Log

Seite `/admin/audit-log`. Die Seite öffnen nur Admins. Der Auditor sieht auf Detailseiten die Historie des jeweiligen Datensatzes; weitergehende Abfragen stellt ein Admin.

![Audit-Log](img/auditor-external/audit-log.png)

Im Bild: die Schaltfläche „HMAC-Kette verifizieren“ (prüft, ob die Protokolleinträge unverändert verkettet sind), der Link „Statistiken“ und der Statistikblock mit Zahl der Einträge, Aktionen und Entitätstypen. Darunter folgen Filter (Entitätstyp, Aktion, Benutzer, Datum von/bis) und die Liste der Einträge.

> *"Wer hat das freigegeben und wann? Das Risiko ist seit 18 Monaten auf 'akzeptiert' — wer hat die Akzeptanz wann erneuert?"*

Die Statistik-Seite `/admin/audit-log/statistics` zählt die Einträge nach Aktion und Entitätstyp:

![Audit-Log-Statistik](img/auditor-external/audit-log-statistics.png)

---

## Audit-Log-Aufbewahrung

Seite `/admin/audit-log/retention`, nur für Admins. Die Aufbewahrungsdauer ist in Tagen einstellbar, zwischen 365 und 3650. Standard sind 730 Tage. Die Seite nennt die Grundlagen: DSGVO Art. 5 Abs. 1 lit. e (Speicherbegrenzung), NIS-2 Art. 21 (mindestens 12 Monate Aufbewahrung, so die Angabe auf der Seite) und ISO 27001 Klausel 9.1.

![Audit-Log-Aufbewahrung](img/auditor-external/audit-log-retention.png)

---

## Managementbewertung

Menü *Compliance → Managementbewertungen*. Die Liste zeigt Titel, Bewertungsdatum und Status. Ein Alva-Tipp bietet „Aus aktueller Datenlage generieren“ an: Das Tool füllt eine neue Bewertung mit Risiken, Audit-Ergebnissen, KPIs und Behandlungsplänen vor.

![Managementbewertung](img/isb-practitioner/management-review.png)

> *"Wo ist der Nachweis, dass die Managementbewertung gemäß 9.3 stattfand?"*

Eine Bewertung hat Eingaben (zum Beispiel Audit-Ergebnisse, Leistungsbewertung, Status der Nichtkonformitäten, Chancen zur Verbesserung) und Ergebnisse (Beschlüsse, Maßnahmen, nächstes Bewertungsdatum).

---

## Kontext, interessierte Parteien, Ziele, Schulungen (Klauseln 4 bis 7)

**ISMS-Kontext** (Klausel 4, Menü *ISMS Kern*): Kennzahlen zur Vollständigkeit des Kontexts, aktive Ziele und letztes und nächstes Review, dann Organisation (mit Zahl der Werte, Standorte, Geschäftsprozesse und Lieferanten im Geltungsbereich) und die Kontextanalyse mit externen und internen Themen. Die Demo hat dazu noch keine Einträge.

![ISMS-Kontext](img/auditor-external/context-scope.png)

**Interessierte Parteien** (Klausel 4.2): überfällige Kommunikationsmaßnahmen, Parteien mit hoher Bedeutung und darunter die Liste mit Typ, Bedeutung, Engagement-Score und letzter Kommunikation.

![Interessierte Parteien](img/auditor-external/interested-parties.png)

**ISMS-Ziele** (Klausel 6.2): Titel, Kategorie, Zieltermin, Fortschritt und Status. Verzögerte Ziele zählt ein Chip.

![ISMS-Ziele](img/auditor-external/objectives.png)

**Schulungen** (Klausel 7.2): Liste mit Typ, Termin, Dauer, Status und Zahl der Teilnehmenden. Die Chips zählen abgeschlossene und verpflichtende Schulungen.

![Schulungen](img/auditor-external/training-records.png)

In der Spalte „Typ“ stehen bei zwei Schulungen noch Übersetzungsschlüssel statt Text (`TRAINING.TYPE.…`).

---

## Wirksamkeit der Maßnahmen

Seite `/analytics/controls/effectiveness`: „Maßnahmenwirksamkeit Analytics“ mit vier Kennzahlen (Maßnahmen gesamt, Umsetzungsrate, durchschnittliche Wirksamkeit, Risikoabdeckung) und Reitern für Übersicht, Performance, Alterungsanalyse und verwaiste Maßnahmen. Klausel 9.1 (Überwachung, Messung, Analyse, Bewertung).

![Maßnahmenwirksamkeit](img/isb-practitioner/control-effectiveness.png)

> *"Wie messen Sie die Wirksamkeit dieses Controls?"*

In der Demo-Organisation liegt die Risikoabdeckung bei 0 %. Das ist ein Datenstand, kein Fehler der Seite.

---

## Audit-Feststellungen

Menü *Compliance → Audit-Findings*. Eine Feststellung hat einen Typ (wesentliche Nichtkonformität, geringfügige Nichtkonformität, Beobachtung, Verbesserungspotenzial), eine Kritikalität und einen Status, der dem Ablauf offen → in Bearbeitung → behoben → verifiziert → geschlossen folgt. Der Status ändert sich nur über die Aktionen auf der Detailseite.

![Audit-Feststellungen](img/isb-practitioner/audit-findings.png)

Die Demo-Organisation hat keine Feststellungen. Die leere Liste zeigt „Neue Feststellung“ als nächsten Schritt.

---

## Was der Auditor in dieser Doku nicht belegt findet

- Eine Stichtags-Sicht für Risikoregister, Asset-Register und Dokumentenlenkung. Der Audit-Freeze deckt SoA, Anforderungsabdeckung, KPIs und Top-Risiken ab.
- Ein Export des Auditberichts mit Einstufung in Major, Minor und Observation. Die Feststellungen tragen diese Typen; ein fertiger Bericht als PDF ist in den Bildern nicht zu sehen.

---

[← Risk-Owner](risk-owner-business.md) · [Übersicht](README.md) · [Nächste Persona: Tool-Tester →](tool-tester.md)
