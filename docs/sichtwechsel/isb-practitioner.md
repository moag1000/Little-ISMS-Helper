# ISB-Sicht — Operative ISO-27001-Praxis

> **Wer:** Informationssicherheitsbeauftragte mit 5–10 Jahren Praxis, mehrere Zertifizierungen begleitet.
> **Denkweise:** Compliance first, Pragmatismus zweite. Jedes Feld muss "auditfest" sein.
> **Frust-Trigger:** Medienbrüche, fehlende Evidenzverknüpfung, nicht exportierbare Berichte, Audit-Log-Lücken.
>
> Volle Persona-Definition: [`.claude/skills/persona-isb-practitioner`](../../.claude/skills/persona-isb-practitioner/)

[← Zurück zur Übersicht](README.md)

Die Bilder zeigen die Demo-Organisation „Musterwerk GmbH“ und stammen von einem Benutzer mit allen Rollen. Jedes Bild ist ein Fensterausschnitt; was weiter unten auf der Seite steht, ist nicht zu sehen.

---

## Erster Anlauf: Dashboard

Das **Dashboard** (`/dashboard`) beginnt mit dem Band „ISMS-Implementierung“: sieben Schritte von „Kontext verstehen“ bis „Verbessern“ mit Fortschritt in Prozent und dem nächsten Schritt als Link. Darunter stehen dringende Punkte (im Bild: 17, davon 10 überfällige Bewertungen und 7 ausstehende Lifecycles) und die ausstehenden Workflow-Genehmigungen. Weitere Kennzahlen folgen unter dem Bildausschnitt. Über „Rollen-Dashboards“ wechselt die ISB in ihre eigene Sicht.

![ISB-Dashboard](img/isb-practitioner/dashboard.png)

> *"Was muss ich heute anschauen?"*

---

## Mein Tag — zentrale Aufgaben-Inbox

Seite `/my-day`, Menü *Mein Tag*. Der Aggregator über alle Module zeigt je Art von Pflicht eine Kachel mit Zahl. Im Bildausschnitt: Freigaben für mich, Meldepflichten, Alva-Empfehlungen, Betroffenenanfragen, Korrekturmaßnahmen, Risiko-Akzeptanz ohne Ablauf, Lieferanten-Reassessment, BC-Plan-Reviews, offene Trainings, offene Datenpannen, fällige Schwachstellen, anstehende Managementbewertung, wiederkehrende Pflichten, kritische Framework-Lücken und fällige Changes. Unter dem Ausschnitt folgen weitere Kacheln. Die Kacheln sind Links auf die jeweilige Liste.

![Mein Tag](img/isb-practitioner/my-day.png)

> *"Vor Mein Tag musste ich drei Module manuell durchklicken, um den Stand des Tages zu kennen."*

Der Demo-Benutzer hat alle Rollen, deshalb sind viele Kacheln gefüllt. Eine einzelne Rolle sieht nur die Pflichten, für die sie zuständig ist.

---

## Aktivität

Seite `/activity-feed`, Menü *Aktivität*: die letzten Ereignisse aus Audit-Log, Workflows, Dokumenten und Risiken, chronologisch. Zwei Filter: „Alle Events“ und „Nur Compliance“.

![Aktivität](img/isb-practitioner/activity-feed.png)

---

## SoA — Anwendbarkeitserklärung

Menü *ISMS Kern*. Die SoA zeigt die Controls aus ISO 27001:2022 Anhang A, gruppiert nach Kategorie (organisatorisch, personenbezogen, physisch und technologisch), mit den Zahlen je Kategorie: gesamt, anwendbar, implementiert. Oben stehen die Exporte (HTML, PDF, Audit-Workbook als Excel, gefilterte Liste), der Status „Freigabe durch die Leitung“, der Geltungsbereich und der Link „Eingefrorene Stände“.

![SoA](img/isb-practitioner/soa.png)

> *"Kann ich den SoA-Stand zum Audit-Stichtag einfrieren?"*

Den Stichtags-Snapshot legt man im Menü *Compliance → Audit-Freeze (SoA-Stichtag)* an (ab `ROLE_MANAGER`). Der Freeze sichert SoA, Anforderungsabdeckung, KPIs und Top-Risiken, versiegelt sie mit einem SHA-256-Hash und erzeugt auf Wunsch ein PDF. Die Werte entsprechen dem Zeitpunkt der Erzeugung (siehe [Auditor-Sicht](auditor-external.md)).

---

## Assets

Menü *Assets & Risiken*. Die Liste zeigt Name, Typ, Eigentümer, Klassifizierung, CIA-Bewertung, Zahl der Risiken und Status. Chips über der Liste zählen kritische Assets. Der Alva-Tipp weist auf kritische Assets ohne Risiko-Eintrag hin und bietet „Risiko anlegen“ an.

![Assets](img/isb-practitioner/assets.png)

---

## Risikoregister

Menü *Assets & Risiken → Risikomanagement*. Die Liste zeigt Titel, Bedrohung, Risikoscore (Wahrscheinlichkeit × Auswirkung), Restrisiko, Behandlung und Risikosubjekt. Chips zählen kritische und hohe Risiken und die fälligen Reviews. Oben stehen „Neues Risiko“, „Schnell erfassen“, die Risikomatrix, der Audit-Workbook-Export und der PDF-Report.

![Risikoregister](img/isb-practitioner/risk-register.png)

Suche und erweiterte Filter stehen über der Liste. Mehrere Risiken lassen sich markieren und gemeinsam bearbeiten, zum Beispiel für die Review-Bestätigung.

---

## Behandlungspläne

Menü *Assets & Risiken → Behandlungspläne*: Planung und Nachverfolgung von Maßnahmen zur Risikobehandlung. Die Demo hat noch keine Pläne, daher die leere Liste mit der Schaltfläche „Neuer Behandlungsplan“.

![Behandlungspläne](img/isb-practitioner/risk-treatment-plan.png)

---

## Audit-Feststellungen

Menü *Compliance → Audit-Findings*. Eine Feststellung hat einen Typ (wesentliche Nichtkonformität, geringfügige Nichtkonformität, Beobachtung, Verbesserungspotenzial), eine Kritikalität und einen Status (offen → in Bearbeitung → behoben → verifiziert → geschlossen). Die Demo hat noch keine Feststellungen; die leere Liste verweist auf „Neue Feststellung“.

![Audit-Feststellungen](img/isb-practitioner/audit-findings.png)

---

## Audit-Log

Seite `/admin/audit-log`, nur für Admins. Ein Eintrag je Änderung; Filter nach Entitätstyp, Aktion, Benutzer und Datum. Die Schaltfläche „HMAC-Kette verifizieren“ prüft, ob die Einträge unverändert verkettet sind. Klausel 9.1 (Überwachung) und 7.5 (dokumentierte Information).

![Audit-Log](img/auditor-external/audit-log.png)

> *"Ist das Audit-Log manipulationssicher? Wer hat das freigegeben und wann?"*

Die Seite „Statistiken“ zählt die Aktivität nach Aktion und Entitätstyp, ein Datenpunkt für die Managementbewertung.

---

## Managementbewertung

Menü *Compliance → Managementbewertungen*, Klausel 9.3. Der Alva-Tipp „Aus aktueller Datenlage generieren“ füllt eine neue Bewertung mit Risiken, Audit-Ergebnissen, KPIs und Behandlungsplänen vor. Die Liste zeigt Titel, Datum und Status.

![Managementbewertung](img/isb-practitioner/management-review.png)

Die Bewertung wird im Tool vorbereitet und muss nicht in einer parallelen Tabelle gepflegt werden.

---

## Wirksamkeit der Maßnahmen

Seite `/analytics/controls/effectiveness`. Vier Kennzahlen (93 Maßnahmen, Umsetzungsrate, durchschnittliche Wirksamkeit, Risikoabdeckung) und je Kategorie eine Tabelle mit Umsetzungsrate und Wirksamkeit.

![Maßnahmenwirksamkeit](img/isb-practitioner/control-effectiveness.png)

---

## Compliance-Übersicht

Seite `/compliance`: das Reifegrad-Portfolio über alle aktiven Frameworks mit Abdeckung, Cross-Mappings und der Bedingung für die nächste Stufe.

![Compliance-Management](img/compliance-manager/compliance-overview.png)

Ein Cross-Mapping verbindet zum Beispiel ISO 27001 mit NIS-2: Ein Control kann mehrere Anforderungen decken. Details dazu in der [Compliance-Manager-Sicht](compliance-manager.md).

---

[← Zurück zur Sichtwechsel-Übersicht](README.md) · [Nächste Persona: CISO →](ciso-executive.md)
