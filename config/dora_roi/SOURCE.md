# Quelle der Listen

`columns.csv` (Tabellen und Spalten) und `allowed_values.csv` (erlaubte Werte je Spalte) stammen aus der
EBA-Taxonomie 4.4.2, Modul DORA 1.1.0 (Einstieg `fws/dora/4.0/mod/dora.json`), erzeugt aus den
`AllowedValue`-Listen der Tabellen-JSON und dem Beschriftungswörterbuch der Taxonomie.
Quelle: European Banking Authority, www.eba.europa.eu, Reporting Framework 4.0. Die EBA erlaubt die
Wiedergabe ihres Materials unter Quellenangabe (Rechtshinweis der EBA, Abschnitt Urheberrecht).
Die Taxonomie selbst, die Anleitungen und die Beispielpakete der EBA liegen nicht im Repository.

Welche Fassung für den Stichtag 31.12.2026 gilt, bestätigt die zuständige Behörde. Die Version steht an einer
Stelle: `DoraRoiCodeLists::MODULE_VERSION` und `PACKAGE_MODULE_CODE`.

`keys.csv`: Primärschlüssel und Verweise je Vorlage, aus den `tc:keys` der Tabellen-JSON derselben Taxonomie (Spalte `references`: `Spalten>Zielvorlage`, in der Reihenfolge des Primärschlüssels der Zielvorlage). Ein Test prüft damit, dass das Paket keine leeren oder doppelten Schlüssel und keine Verweise ins Leere enthält.
