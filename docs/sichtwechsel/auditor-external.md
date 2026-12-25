# Externe Auditorin: Stichproben vor dem Überwachungsaudit

Dr. Renate Vogel ist leitende Auditorin der Zertifizierungsstelle und mit ROLE_AUDITOR angemeldet, ohne weitere Rolle.
In knapp zwei Wochen beginnt das Überwachungsaudit nach ISO 27001 bei der Musterwerk GmbH. Dr. Vogel bereitet sich auf
dem Stand vor, der mit der Zertifizierungsstelle vereinbart wurde, und sucht Stichproben, an denen sich Wirksamkeit
prüfen lässt. Auffällig ist der Vorfall von gestern: ein Phishing-Fall mit abgegriffenen Zugangsdaten. Er passt zum
Thema Zugriffsrechte.

[← Zurück zur Übersicht](README.md)

---

## 1. Das Auditor-Dashboard

Das Dashboard nennt: 3 bevorstehende Audits, 4 offene Feststellungen, keine überfälligen Maßnahmen,
Nachweisabdeckung 100 %. Unter „Was bei dir ansteht“ steht das Überwachungsaudit selbst. Rechts liegen Downloads:
Zertifizierungspaket und Audit-Paket, Zertifizierungsreife, Nachweispaket und das Ergebnis der Managementbewertung als
PDF. Der Nachweis-Status zählt 92 Maßnahmen mit Nachweisen und 0, für die Nachweise fehlen. Weiter unten stehen die
Konformitätslücken.

![Auditor-Dashboard mit Audit-Zeitplan, Nachweis-Status und Downloads](img/auditor-external/01-auditor-dashboard.png)

Die „Nachweisabdeckung“ zählt derzeit Maßnahmen, die ein Datum der letzten Überprüfung haben, nicht hinterlegte
Nachweise ([#1475](https://github.com/moag1000/Little-ISMS-Helper/issues/1475)). Ob es Nachweise gibt und wie weit die Umsetzung ist, prüft Dr. Vogel deshalb in der SoA und in
Stichproben.

## 2. Geltungsbereich und Kontext

Zuerst der Anwendungsbereich. Die Seite „ISMS Kontext“ nennt 16 Werte, 5 Standorte, 11 Geschäftsprozesse und
10 Lieferanten im Geltungsbereich, dazu 8 Schnittstellen. Als externe Themen stehen Lieferkettenangriffe auf Zulieferer,
NIS-2-Pflichten und die TISAX-Forderung der Automobilkunden. Die Kontext-Vollständigkeit liegt bei 63 %, die letzte
Überprüfung ist 85 Tage her, die nächste in 279 Tagen fällig.

![ISMS Kontext mit Geltungsbereich, Themen und Vollständigkeit](img/auditor-external/02-geltungsbereich.png)

## 3. Der vereinbarte Stichtag

Unter „Audit-Freeze“ liegt der Stand für das Überwachungsaudit, mit der Zertifizierungsstelle als Stichtag vereinbart.
Eingefroren wurde ISO 27001, angelegt von der ISB Sabine Wagner. Die Seite zeigt den SHA-256-Hash und meldet
„Integrität verifiziert“: Die gespeicherten Daten stimmen mit dem Hash vom Zeitpunkt des Einfrierens überein. Mit
„Integrität prüfen“ lässt sich das jederzeit wiederholen. Dr. Vogel arbeitet im Audit auf diesem Stand.

![Eingefrorener Stand für das Überwachungsaudit mit Integritäts-Hash](img/auditor-external/03-stichtag.png)

## 4. Die Anwendbarkeitserklärung

Die SoA trägt oben „freigegeben“ durch die Leitung und verlinkt den Pflichtenkalender für die jährliche Überprüfung.
Bei den organisatorischen Controls sind alle 37 anwendbar und 24 umgesetzt (65 %), bei den personenbezogenen 6 von 8,
bei den physischen 9 von 14 (64 %). Als Export gibt es HTML, PDF und ein Audit-Workbook als Excel-Datei.

![SoA mit Kategorien, Anwendbarkeit und Umsetzungsgrad](img/auditor-external/04-soa.png)

## 5. Stichprobe Zugriffsrechte

Dr. Vogel öffnet A.5.18 „Access rights“. Das Control ist umgesetzt, verantwortlich ist Sabine Wagner. Verknüpft
sind zwei Assets (Kundendatenbank, ERP-System), zwei Risiken „Unbefugter Zugriff …“, ein Nachweis (die Richtlinie
zur Zugangskontrolle) und keine Vorfälle. Der Implementierungsgrad steht bei 100 %. Auffällig: Der Vorfall von gestern
hängt noch nicht an diesem Control. Als Nächstes sucht Dr. Vogel, was die internen Audits zu Zugriffsrechten sagen.

![Control A.5.18 mit verknüpften Assets, Risiken und Nachweis](img/auditor-external/05-stichprobe-zugang.png)

## 6. Das interne Audit dazu

Das interne Audit „Zugriffsrechte und Lieferantenzugänge (ISO 27001 A.5, A.8)“ hat einen eingereichten Bericht,
Status „Gemeldet“, leitende Auditorin ist Nina Albrecht. Den Bericht muss eine andere Person
freigeben als die einreichende. Das ist eine Vorgabe des Tools; der Hinweis auf der Seite schreibt sie zu Unrecht
ISO 27001 9.2.2 zu ([#1476](https://github.com/moag1000/Little-ISMS-Helper/issues/1476)). Eingereicht hat n.albrecht@example.com. Freigeben darf laut Ablauf die Rolle CISO. Dr. Vogel kann
Feststellungen erfassen und die Checkliste öffnen.

![Internes Audit zu Zugriffsrechten mit Berichtsfreigabe nach dem Vier-Augen-Prinzip](img/auditor-external/06-internes-audit.png)

## 7. Die Korrekturmaßnahme

Die Maßnahme gehört zur Feststellung F-01 „Konten ausgeschiedener Mitarbeitender noch aktiv“. Die Korrekturmaßnahme
„Austritte nur noch über das Ticketsystem“ ist in Bearbeitung, verantwortlich ist Jonas Keller. HR legt bei jeder
Kündigung ein Ticket mit Austrittsdatum an, die Sperrung läuft am letzten Arbeitstag automatisch. Die Ursache: Es gab
keinen festgelegten Meldeweg zwischen HR und IT. Ob das trägt, soll der Reiter „Wirksamkeitsbewertung“ festhalten.
Verknüpft sind weder Controls noch Vorfälle, die Historie ist leer.

![Korrekturmaßnahme zu F-01 mit Ursachenanalyse und Verantwortlichem](img/auditor-external/07-korrektur.png)

## 8. Die Vorfallakte

Zuletzt der Phishing-Vorfall von gestern. Im unteren Teil der Akte stehen drei Kommentare in zeitlicher Folge: Thomas
Becker (IT) hat die Anmeldungen der letzten 72 Stunden geprüft und einen fremden Zugriff am Nachmittag gefunden, danach
keinen mehr. Sabine Wagner bereitet die NIS-2-Frühwarnung vor und bittet um den Protokollauszug als Nachweis.
Prof. Dr. Andrea Kleinschmidt schreibt, rund 310 Kundenkontakte seien erreichbar gewesen, und prüft die Meldung nach
Art. 33. Die Statushistorie ist leer: Es sind keine Übergänge aufgezeichnet. Weitere Reiter der Akte sind der
NIS2-Meldezeitplan (Artikel 23) und DORA-Meldungen (Art. 19).

![Vorfallakte mit Historie und drei Kommentaren von IT, ISB und Datenschutz](img/auditor-external/08-vorfallakte.png)

## 9. Managementbewertung

Klausel 9.3 verlangt Bewertungen in geplanten Abständen. Die Liste zeigt vier Bewertungen für das laufende Jahr, je
eine pro Quartal, alle abgeschlossen. Die Spalte „Teilnehmende“ ist bei allen leer.

![Liste der Managementbewertungen mit Datum und Status](img/auditor-external/09-managementbewertung.png)

## 10. Schulungen

Die Schulungsliste zeigt zwei anstehende Pflichtschulungen: „Einstieg ins ISMS für neue Mitarbeitende“ und das
Führungskräfte-Briefing zu NIS2 und CISO-Reporting-Pflichten. Insgesamt sind es neun Schulungen, sieben abgeschlossen,
alle neun als verpflichtend gekennzeichnet. Für das Briefing sind noch keine Teilnehmenden eingetragen.

![Schulungsliste mit anstehenden Pflichtschulungen](img/auditor-external/10-schulungen.png)

Aus den Stichproben ergibt sich Dr. Vogels Fragenliste für das Audit: Warum hängt der Vorfall nicht am Control A.5.18,
wer hat an den Managementbewertungen teilgenommen, und wann ist die Korrekturmaßnahme zu F-01 auf Wirksamkeit geprüft.

## Was diese Rolle nicht darf oder nicht sieht

- Schreiben außerhalb der Prüfarbeit: `ReadOnlyRoleSubscriber` lässt für ROLE_AUDITOR nur Prüfarbeit, Kommentare,
  eigenes Profil und Exporte durch. Schaltflächen wie „Bearbeiten“, „Löschen“ oder „Neue Schulung“ sind im Bild zu
  sehen, schlagen für diese Rolle aber mit 403 fehl.
- Audits anlegen und Managementbewertungen pflegen: ROLE_MANAGER (`AuditController`, `ManagementReviewController`).
- Den Bericht des internen Audits freigeben und das Audit abschließen: Der Ablauf `internal_audit_lifecycle` nennt dafür
  ROLE_CISO, bei der Freigabe mit Vier-Augen-Prinzip.
- Einen eingefrorenen Stand anlegen: ROLE_MANAGER (`AuditFreezeController`). Ansehen und Prüfen darf ROLE_AUDITOR.

## Weiter

- Dieselbe Phishing-Lage aus Sicht der ISB: [ISB](isb-practitioner.md)
- Die Normabdeckung, die vor dem Audit geprüft wird: [Compliance-Manager](compliance-manager.md)
- Die Feststellung und ihre Korrekturmaßnahme von der Umsetzerseite: [Einstieg](implementer-junior.md)
- Wie die Fristen den Verantwortlichen zugeordnet werden: [Fristen und
  Verantwortung](../DEADLINES_AND_RESPONSIBILITY.md)
