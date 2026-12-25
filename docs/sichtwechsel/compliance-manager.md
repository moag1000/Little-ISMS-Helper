# Compliance-Manager: Wie weit sind die Normen vor dem Audit?

Nina Albrecht leitet bei der Musterwerk GmbH die Compliance und ist mit ROLE_COMPLIANCE_MANAGER angemeldet. Gestern
ist im Vertrieb ein Phishing-Fall passiert, die ISB bereitet die NIS-2-Frühwarnung vor. Für Nina Albrecht ist das
der Anlass, den Stand der Normen zu prüfen: In zwei Wochen kommt das Überwachungsaudit nach ISO 27001, und die
Automobilkunden fordern TISAX. Die Frage des Tages: Wo deckt ein Nachweis mehrere Normen ab, und wo fehlt etwas?

[← Zurück zur Übersicht](README.md)

---

## 1. Das Dashboard als Ausgangspunkt

Nina Albrecht öffnet das Compliance-Manager-Dashboard. Fünf Frameworks sind aktiv, die durchschnittliche
Erfüllung liegt bei 65.5 %, 4 Feststellungen sind offen, 3 Audits stehen in den nächsten 90 Tagen an. Die
Heatmap darunter listet je Framework die Abdeckung: DSGVO 76.3 %, ISO 22301 75 %, ISO/IEC 27001:2022 72.5 %,
NIS2 67.2 %, TISAX 36.3 %. Nur TISAX trägt den Status „Lücke“, die übrigen vier „At risk“. Die
Kachel „Frameworks At-Risk“ zählt nur Pflicht-Rahmenwerke unter 80 % und zeigt deshalb 2.

![Compliance-Manager-Dashboard mit Kennzahlen und Coverage-Heatmap je Framework](img/compliance-manager/01-cm-dashboard.png)

TISAX ist der größte Rückstand und kommt später noch einmal vor. Zuerst schaut Nina Albrecht in die Übersicht
aller Frameworks.

## 2. Das Reifegrad-Portfolio

Die Seite „Compliance-Management“ zeigt je Framework Reifegrad, mittleren Erfüllungsgrad und Zahl der Cross-Mappings. In der
Spalte „Nächste Stufe verlangt“ steht, was zur nächsten Stufe fehlt: Bei TISAX ist es ein Erfüllungsgrad von
mindestens 80 % (aktuell 77 %). ISO 22301 hat 0 Cross-Mappings.

![Reifegrad-Portfolio mit Erfüllungsgrad und Cross-Mappings je Framework](img/compliance-manager/02-rahmenwerke.png)

ISO/IEC 27001:2022 steht hier bei 87 %, auf dem Dashboard bei 72.5 %. Beides stimmt: Das Portfolio zeigt den mittleren
Erfüllungsgrad, das Dashboard den Anteil der voll erfüllten Anforderungen. Für ein Audit zählt die zweite Zahl. Welche
Anforderungen offen sind, zeigt die Seite des einzelnen Frameworks.

## 3. NIS2 im Detail

Die Framework-Seite nennt für NIS2: 116 Anforderungen, alle geprüft, 78 erfüllt, 21 Lücken, 67.24 % voll erfüllt. Die
Kachel „Zeitersparnis“ steht bei 32.5 Tagen. Mit „Delta-Assessment exportieren (Excel)“ lässt sich die Lücke gegenüber
einem Baseline-Framework, etwa ISO 27001, als Datei ausgeben. „21 Lücken anzeigen“ führt zur Liste der offenen Punkte.

![NIS2-Framework mit Erfüllung, Lücken und Compliance-Ablauf in vier Schritten](img/compliance-manager/03-nis2.png)

## 4. Eine Anforderung bis zum Nachweis verfolgen

Nina Albrecht öffnet NIS2-21.2.b „Incident Handling“, die Anforderung, die zum Phishing-Fall passt. Der Fortschritt
liegt bei 48 %. Verknüpft sind vier Controls, A.5.24 bis A.5.27, und ein Nachweis, die Verfahrensanweisung
„VA_Incident_Response_v2.0.docx“. A.5.25 bis A.5.27 stehen bei 100 %, A.5.24 bei 80 %. Die Erfüllung ist das Mittel
aus Controls und Prüfungen der Datensätze, die Seite zeigt die Herleitung darunter. Dort steht
„Aus 5 Controls“, weil die Prüfung der Datensätze mitgezählt wird ([#1480](https://github.com/moag1000/Little-ISMS-Helper/issues/1480)). Die Controls stammen aus
ISO 27001 und zählen hier für NIS2. Die Bezeichnungen auf der Seite sind teilweise noch englisch.

![Anforderung NIS2-21.2.b mit vier verknüpften Controls, einem Nachweis und 48 % Erfüllung](img/compliance-manager/04-anforderung.png)

## 5. Mappings zwischen den Normen

Im Compliance-Mapping stehen 132 Zuordnungen: 79 zu NIS2, 39 zur DSGVO, 14 zu TISAX. Oben in der Liste stehen die von
ISO 27001 Anhang A nach TISAX, übernommen aus dem VDA-ISA-Katalog Version 6.0. Jede Zeile nennt Typ (voll oder teilweise), Prozentwert, Konfidenz und
Beziehung. A.8.8 deckt zum Beispiel TISAX 5.2.6 vollständig ab, A.7.4 deckt TISAX 3.1.4 nur teilweise ab. Die
Mappings bestimmen, was ein einmal geführter Nachweis in der zweiten Norm bringt.

![Liste der Mappings von ISO 27001 nach TISAX mit Typ, Prozent und Konfidenz](img/compliance-manager/05-mapping.png)

## 6. TISAX: der Rückstand

Die TISAX-Seite zeigt 80 Anforderungen, 29 voll erfüllt (36.25 %), 29 Lücken. Die Zeitersparnis steht bei
0 Tagen, bei NIS2 waren es 32.5. Die Mappings aus dem vorigen Schritt verbinden TISAX mit ISO 27001; in der
Zeitersparnis kommen sie hier nicht an.

![TISAX-Framework mit 36.25 % voll erfüllt und 29 Lücken](img/compliance-manager/06-tisax-aufbau.png)

## 7. Ein Lieferant, mehrere Normen

Der Lieferant Equinix ist als kritisch eingestuft. Die Seite weist ihn den Anforderungen ISO 27001
A.5.19 bis A.5.22 und DSGVO Art. 28 zu. Ein Hinweis oben sagt, das letzte Sicherheits-Assessment liege zwölf
Monate zurück. Verknüpfte Assets, Risiken und Nachweise gibt es keine.

![Lieferant Equinix mit Hinweis auf fehlendes aktuelles Assessment](img/compliance-manager/07-lieferant.png)

## 8. Die offene Feststellung dazu

Zu diesem Thema gibt es die Feststellung F-02 „Jahresbewertung eines kritischen Lieferanten fehlt“, eine
geringfügige Nichtkonformität zu A.5.22. Für einen von fünf kritischen Lieferanten lag keine Bewertung der letzten
zwölf Monate vor. Nina Albrecht ist selbst verantwortlich. Die Ursachenanalyse fehlt noch, ein Hinweis oben mahnt
sie an. Die Korrekturmaßnahme lässt sich direkt hier anlegen.

![Audit-Feststellung F-02 zu Lieferantenbewertung mit Hinweis auf fehlende Ursachenanalyse](img/compliance-manager/08-auditfeststellung.png)

## 9. Das Portfolio auf einen Blick

Der Portfolio-Bericht zeigt die Abdeckung jedes Frameworks nach den sechs NIST-CSF-Funktionen. Grün ab 80 %, gelb
von 50 bis 79 %, rot darunter. TISAX ist nur bei „Identify“ belegt (77 %, 51 offene Anforderungen), die übrigen
Funktionen stehen auf „N/A“. Bei ISO 27001 fällt „Recover“ mit 55 % auf. Darunter zeigt die Inheritance-Rate, wie
viele Erfüllungen jemand aus einer anderen Norm übernommen und bestätigt hat: bei allen Frameworks 0 %. Von 492 Bewertungen hat das Tool
222 aus Daten berechnet, 270 sind von Hand gesetzt. Bei ISO 27001 sind es nur 3 von Hand, bei ISO 22301 alle 36.

![Abdeckungsmatrix nach NIST-CSF-Funktion und Inheritance-Rate je Framework](img/compliance-manager/09-portfolio.png)

Damit steht die Reihenfolge: zuerst F-02 und die Lieferantenbewertung vor dem Audit, dann die
TISAX-Lücken, dann die Übernahme zwischen den Normen.

## Was diese Rolle nicht darf oder nicht sieht

- Frameworks laden und verwalten: die Seite „Frameworks verwalten“ verlangt ROLE_ADMIN
  (`ComplianceController::manageFrameworks`), auch wenn der Knopf auf der Übersicht sichtbar ist.
- Mappings freigeben und veröffentlichen: Entwurf und Prüfung gehen mit ROLE_MANAGER, die Stufen „freigegeben“
  und „veröffentlicht“ verlangt ROLE_ADMIN (`ComplianceMappingController`, Sammel-Statusänderung).
- Branchen-Presets anwenden: Administrationsseite hinter `TenantScopedAdminVoter::ADMIN_OWN_TENANT`.
- Das DSB-Dashboard und die Schritte der Datenschutzbeauftragten: ROLE_COMPLIANCE_MANAGER erbt ROLE_DPO nicht
  (`config/packages/security.yaml`).

## Weiter

- Dieselbe Phishing-Lage aus Sicht der ISB: [ISB](isb-practitioner.md)
- Was die externe Auditorin vom selben Stand sieht: [Externe Auditorin](auditor-external.md)
- Die Lage aus Sicht der Leitung der Informationssicherheit: [CISO](ciso-executive.md)
- Erfüllung aus Controls und Datensätzen: [Erfüllung aus Daten](../user-guide/ERFUELLUNG_AUS_DATEN.md)
- Geführte Prüfung je Norm: [Compliance-Wizard](../user-guide/COMPLIANCE_WIZARD.md)
