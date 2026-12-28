# CISO: Wo setze ich das nächste Budget ein?

**Anlass.** Dr. Markus Hoffmann ist CISO der Musterwerk GmbH und berichtet an die Geschäftsführung. Nach dem Vorfall von
gestern wartet die Freigabe der Sofortreaktion. Außerdem liegt eine Vorlage über 48.000 € bei der Leitung. Die Frage des
Tages: Welches Risiko ist am teuersten, was senkt es, und wie begründe ich das in zwei Sätzen?

[← Übersicht](README.md)

## 1. Was kostet uns das Risiko im Jahr?

![CISO-Dashboard mit erwartetem Jahresschaden und den fünf teuersten Risiken](img/ciso-executive/01-ciso-dashboard.png)

749.650 € erwarteter Schaden, verteilt auf 17 Risiken. Mehr als ein Viertel davon entfällt auf eines: Ransomware in der
Fertigung mit 212.500 €. Dahinter folgt Phishing mit 120.000 €, seit gestern keine Theorie mehr. Die Beträge sind
Schätzungen aus Schadenshöhe und Häufigkeit. Für die Reihenfolge reicht das, für eine Bilanz nicht.

## 2. Was wartet auf mich?

![Mein Tag mit Freigabe zum Phishing-Vorfall und den Meldefristen](img/ciso-executive/02-freigabe-vorfall.png)

Die Freigabe der Sofortreaktion. Laut IT ist das Konto gesperrt, und die Anmeldungen sind geprüft. Dr. Hoffmann genehmigt.
Darunter laufen die Meldefristen, die erste in drei Stunden. Zuständig ist die ISB, der CISO behält sie nur im Blick.

## 3. Warum ist Ransomware so teuer?

![Risiko „Ransomware verschlüsselt Fertigungs- und Dateiserver“, vor Maßnahmen kritisch](img/ciso-executive/03-risiko-ransomware.png)

Weil Büro und Fertigung in einem Netz hängen. Ein Klick im Vertrieb kann Maschinen anhalten, und ein Tag Stillstand kostet
nach Angaben des Fachbereichs 210.000 €. Ohne Maßnahmen ist das Risiko kritisch (20), nach ihrer Umsetzung mittel (8). Drei
der fünf Maßnahmen sind noch nicht fertig: Schulung, Datensicherung und Netztrennung.

## 4. Kommen wir voran?

![Plan „Netz zwischen Büro und Fertigung trennen“, 60 %, 61 Tage bis zum Ziel](img/ciso-executive/04-behandlungsplan.png)

Bis hierher ja. Der Plan steht bei 60 %, 61 Tage bleiben. Was ohne Geld ging, ist erledigt. Der Rest braucht Hardware für
die Fertigung, und deren Budget ist nicht freigegeben. Die Frist für die Entscheidung läuft in einer Woche ab, danach ist
der Termin nicht mehr zu halten.

## 5. Ist das ein Einzelfall?

![Risikomatrix mit 17 Risiken, zwei davon im roten Bereich](img/ciso-executive/05-risikomatrix.png)

Zwei von 17 Risiken liegen im roten Bereich: Ransomware und Phishing. Beide hängen zusammen, denn Phishing ist der übliche
Weg hinein. Wer die Netze trennt und den zweiten Faktor einführt, senkt beide. Das ist das Argument für die Vorlage. Die
Matrix zeigt die Werte vor Maßnahmen.

## 6. Wie sage ich es der Leitung?

![Vorlage „Budget Netztrennung Fertigung: 48.000 €“ aus Sicht des CISO](img/ciso-executive/06-entscheidungsvorlage.png)

In zwei Sätzen: „Senkt den erwarteten Jahresschaden durch Ransomware (212.500 €) deutlich. Umsetzung bis Ende Februar.“ Das
ganze Risiko verschwindet damit nicht, aber selbst ein Viertel weniger Schaden im Jahr deckt die Kosten. Billigen kann nur
die Leitung, der CISO kann die Vorlage höchstens zurückziehen. Mit dem Vorfall von gestern im Rücken ruft Dr. Hoffmann heute
an, statt auf die Frist zu warten.

## 7. Werden wir besser?

![Quartalsvergleich mit sechs Kennzahlen](img/ciso-executive/07-quartalstrend.png)

Überwiegend. „Compliance“, hier der Anteil umgesetzter Maßnahmen, stieg um neun Punkte, die Schulungsquote um sechs, ein
hohes Risiko weniger. Schlechter wurde der Abschluss der Behandlungspläne, von 100 % auf 50 %. Das klingt schlimmer, als es
ist: Neue Pläne sind dazugekommen und laufen noch. Diese Erklärung gehört in den Bericht, bevor jemand fragt.

## 8. Was nehme ich mit in die Sitzung?

![Executive Summary mit Risiken, Maßnahmen, Vorfällen, Audits und Schulungen](img/ciso-executive/08-management-bericht.png)

Den Bericht dazu. 17 Risiken, davon 2 kritisch, knapp zwei Drittel der Maßnahmen umgesetzt, ein offener Vorfall. „PDF
herunterladen“ macht daraus die Unterlage für die Geschäftsführung.

## Ergebnis

- **Freigegeben:** Sofortreaktion zum Vorfall.
- **Bei der Leitung:** 48.000 € für die Netztrennung, Entscheidung bis zur Frist in einer Woche.
- **Im Blick bis zum Audit in zwölf Tagen:** die Feststellungen zu Konten und Lieferanten, die eine mit Termin bei der IT, die
  andere bei Compliance.
- **Zu erklären:** warum die Quote abgeschlossener Pläne gefallen ist.

## Rechte dieser Rolle

- Dr. Hoffmann arbeitet mit `ROLE_CISO`. Die Rolle schließt `ROLE_MANAGER` ein, dazu Freigaben bei schweren Vorfällen,
  Auditberichten und Folgenabschätzungen.
- Leitungsentscheidungen billigt nur `ROLE_TOP_MGMT`. Das Leitungs-Dashboard darf der CISO ansehen, ohne die Knöpfe zum
  Entscheiden.
- Häuser ohne CISO: Die Rolle bekommt, wer die Verantwortung trägt, oft zusätzlich zur ISB-Rolle. Vier-Augen-Schritte
  brauchen trotzdem eine zweite Person.

## Weiter

- Was die Leitung damit macht: [Leitung](top-management.md)
- Woher die 210.000 € kommen: [Fachbereich](risk-owner-business.md)
- Wer es umsetzt: [IT-Leitung](it-lead.md)
- Wie die Normen im Einzelnen stehen: [Compliance](compliance-manager.md)
