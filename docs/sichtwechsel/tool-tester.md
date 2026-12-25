# Administration: vor dem Audit Benutzer, Rollen, Module, Fristen, Protokoll und die englische Fassung prüfen

Mira Lindner betreut die Anwendung und testet sie. In knapp zwei Wochen kommt das Überwachungsaudit nach ISO 27001,
und die Feststellung F-01 betrifft Konten ausgeschiedener Mitarbeitender; deshalb lohnt der Blick in Benutzer und
Rollen. Gestern ist im Vertrieb ein Phishing-Vorfall gemeldet worden. Lindner ist mit `ROLE_ADMIN` angemeldet und
prüft, was die Verwaltung zeigt, was sie ändern darf und ob die englische Fassung trägt.

## 1. Lindner beginnt im Admin-Dashboard

Vier Kacheln fassen den Stand zusammen: 13 Benutzer (alle aktiv), 10 aktive Sitzungen in den letzten 24 Stunden,
Frameworks 5 aktiv von 34 im Katalog mit 132 Cross-Framework-Mappings, 9 ungeprüfte Seed-Mappings. Darunter zählt die
Tabelle „Module Übersicht“ Assets (16), Risiken (17), Controls (93), Vorfälle (7), Audits (7) und Schulungen (9),
jeweils für „Nur eigene“, „Inkl. Geerbte“ und „Inkl. Tochtergesellschaften“. Rechts stehen Schnellaktionen. Die zwei
orangen („9 Seed-Mappings prüfen“, „29 Frameworks fehlen — jetzt laden“) betreffen die Compliance-Arbeit, nicht die
Verwaltung.

Das Banner nennt „36 Module in 8 Bereichen“; die Modul-Verwaltung in Schritt 4 zählt 45
([#1460](https://github.com/moag1000/Little-ISMS-Helper/issues/1460)).

![Admin-Dashboard mit Kacheln für Benutzer, Sitzungen, Frameworks und Seed-Mappings, dazu Modul-Tabelle und Schnellaktionen](img/tool-tester/01-admin-hub.png)

## 2. Die Benutzerliste zeigt, wer welche Rolle hat

Die Liste führt „Alle Benutzer (13)“ mit Name, E-Mail, Rollen, Auth-Provider, Status und letzter Anmeldung. Jeder
sichtbare Benutzer trägt `ROLE_USER` und dazu die eigene Fachrolle, etwa `ROLE_COMPLIANCE_MANAGER`, `ROLE_MANAGER`,
`ROLE_TOP_MGMT`, `ROLE_FUNCTION_OWNER`, `ROLE_CISO` oder `ROLE_DPO`; Jonas Keller hat nur `ROLE_USER`. In den
sichtbaren Zeilen steht als Auth-Provider „Lokal“ und als Status „Aktiv“. Über der Liste stehen „Benutzer
importieren“, „CSV-Export“ und „Neuer Benutzer“.

Lindner darf Benutzer der eigenen Organisation ansehen, anlegen und bearbeiten (`UserVoter`). Konten mit Rollen
oberhalb der eigenen Rolle, etwa `ROLE_SUPER_ADMIN` oder Konzernrollen, kann Lindner nicht bearbeiten
(Rollen-Obergrenze im `UserVoter`). Ob ein zweiter Faktor eingerichtet ist, zeigt die Liste nicht.

![Benutzerverwaltung mit 13 aktiven Benutzern, Rollen als Kürzel, Auth-Provider Lokal und letzter Anmeldung](img/tool-tester/02-benutzer.png)

## 3. Die Rollenliste ist nur zum Ansehen

„Rollen & Berechtigungen“ listet 13 Systemrollen mit Beschreibung, Zahl der Berechtigungen (`ROLE_ADMIN` 81,
`ROLE_AUDITOR` 10, `ROLE_CISO` 33, `ROLE_DPO` 44, `ROLE_FUNCTION_OWNER` 1) und einer Spalte „Benutzer“. Jede Zeile hat
nur „Ansehen“. Rollen anlegen, ändern oder löschen darf nur `ROLE_SUPER_ADMIN` (`RoleVoter`). Die Spalte „Benutzer“
steht bei jeder Rolle auf 0, obwohl die Benutzerliste Inhaber ausweist. Gezählt werden
nur eigene Rollen, nicht die Systemrollen ([#1460](https://github.com/moag1000/Little-ISMS-Helper/issues/1460)).
Für die Prüfung der Zugriffsrechte zählt deshalb die Benutzerliste. Die Beschreibungen sind teils englisch.

![Rollen & Berechtigungen mit 13 Systemrollen, Zahl der Berechtigungen und der Spalte Benutzer mit lauter Nullen](img/tool-tester/03-rollen.png)

## 4. Die Module sind alle aktiv

Die Modul-Verwaltung gilt nur für die Organisation „Musterwerk GmbH“, das Etikett „Folgt noch der
Instanz-Voreinstellung“ sagt, dass noch keine eigene Auswahl gespeichert ist. 45 Module gesamt, 45 aktiv, 0 inaktiv,
13 erforderlich. Jede Karte nennt Abhängigkeiten und „Benötigt von“: Risk Management hängt an Asset Management und
wird von NIS2, Schwachstellen, Risikobehandlungsplänen und weiteren gebraucht. Die drei Karten im Bild tragen
„Erforderlich“. Ein abgeschaltetes optionales Modul sperrt seine Seiten für die Organisation; wer sie öffnet, landet
im Dashboard mit einem Hinweis (siehe [Modul-Aktivierung](../user-guide/MODULE_AKTIVIERUNG.md)). `ROLE_ADMIN` darf
Module ein- und ausschalten (`MODULE_MANAGE`).

![Modul-Verwaltung mit 45 aktiven Modulen und den Karten Core ISMS, Asset Management und Risk Management](img/tool-tester/04-module.png)

## 5. In den Einstellungen sieht Lindner Werte, die nur der Super-Admin ändert

Die Seite gruppiert in Systemkonfiguration (Anwendungs-, Sicherheits-, Quick-Fix-Einstellungen), Benutzer & Zugriff
(SSO-Identity-Provider) und Plattform-Konfiguration (E-Mail-Branding, Berichtsdarstellung, Richtliniendarstellung).
Die Karte „Sicherheitseinstellungen“ nennt „Min. Passwortlänge: 12“ und „MFA-Pflicht: Nein“. Das bedeutet: Die Liste
der Rollen mit MFA-Pflicht ist leer (`templates/admin/settings/index.html.twig`).

Ändern darf Lindner hier nichts an den Anwendungs- und Sicherheitseinstellungen: Speichern verlangt `ROLE_SUPER_ADMIN`
(`SystemSettingsController.php`), die Speichern-Schaltfläche fehlt dort (`security.html.twig`).

![Systemeinstellungen mit Sicherheitseinstellungen: Min. Passwortlänge 12, MFA-Pflicht Nein](img/tool-tester/05-einstellungen.png)

## 6. Die Fristtypen zeigen, welche Pflichten das Tool überwacht

Die Liste führt 68 Fristtypen, davon 28 aus der Konfiguration, die übrigen aus Code. Spalten sind Fristtyp, Norm,
Datumsfeld, Vorlauf, „Wer handelt“ und Modul. Beispiele: „Audit-Feststellung“ (ISO 27001 10.2, 14 Tage Vorlauf),
„Auditprogramm“ (9.2.2, 30 Tage), „Aufgabe aus der Managementbewertung“ (9.3.3, 14 Tage) und „BC-Plan-Review“ (ISO
22301 8.4 / 9.1, 30 Tage, Datumsfeld `nextReviewDate`). „4-Augen-Freigabe“ hat keine Norm und kein Datumsfeld, nur
„solange offen“. Die Seite ist nur lesend; die Route kennt nur GET (`DeadlineTypeController.php`). Erklärt ist das
Modell in [Fristen und Verantwortung](../DEADLINES_AND_RESPONSIBILITY.md).

![Fristtypen mit Norm, Datumsfeld, Vorlauf und „Wer handelt“, 68 Fristtypen, 28 aus Konfiguration](img/tool-tester/06-fristarten.png)

## 7. Das Audit-Log belegt, was im System passiert ist

Der Audit Log zählt 23 Einträge, alle in den letzten 24 Stunden. Aktionen: Login_success 9, Update 7, View 3,
Field.access.denied 2, Create 1, Admin.audit_freeze.created 1. Der Stichtag für das Audit steht also als Eintrag im
Protokoll. Die zwei Einträge „Field.access.denied“ sind verweigerte Feldzugriffe und lohnen den Blick in die Liste
(Filter Entitätstyp, Aktion, Benutzer, Zeitraum). „HMAC-Kette verifizieren“ prüft als Hintergrundauftrag, ob das
Protokoll unverändert ist; ist die Prüfung abgeschaltet, kommt eine Warnung (`AuditLogController.php`). Die
Seite verlangt `ROLE_ADMIN`.

Die Aktionsnamen stehen als Rohwerte („Login_success“, „Admin.audit_freeze.created“). Das Menü hebt auf dieser Seite
„Tägliche Arbeit“ statt „Administration“ hervor.

![Audit Log mit Statistik: 23 Einträge, Aktionen und Entitätstypen, Schaltfläche HMAC-Kette verifizieren](img/tool-tester/07-audit-log.png)

## 8. Die SoA in der englischen Fassung

Lindner schaltet auf EN und öffnet die Anwendbarkeitserklärung. Menü, Titel, Kategorien („Organizational Controls“,
„People Controls“, „Physical Controls“) und Kennzahlen sind englisch: 37 Controls organisatorisch, davon 24 umgesetzt
(65 %), 8 personenbezogen mit 6 umgesetzten, 14 physisch mit 9 umgesetzten. Der Block
„Persona-Vorschau“ im Menü bleibt deutsch ([#1460](https://github.com/moag1000/Little-ISMS-Helper/issues/1460)).
Das Freigabedatum folgt dem eingestellten Datumsformat, nicht der Sprache.

![Anwendbarkeitserklärung (SoA) auf Englisch mit Menü, Kategorien und Kennzahlen zu Controls](img/tool-tester/08-englisch.png)

## Was diese Rolle nicht darf oder nicht sieht

- Rollen anlegen, ändern, löschen: `ROLE_SUPER_ADMIN` (`RoleVoter`).
- Anwendungs- und Sicherheitseinstellungen speichern: `ROLE_SUPER_ADMIN` (`SystemSettingsController.php`).
- Monitoring und Wiederherstellung eines Backups: Instanz-Berechtigungen, nur Super-Admin
  (`PermissionVoter::INSTANCE_PERMISSIONS`).
- Konten oberhalb der eigenen Rolle bearbeiten, etwa Super-Admins und Konzernrollen (`UserVoter`).

## Weiter

- Dieselben Protokolle und den Stichtag aus Sicht der Prüferin: [Externe Auditorin](auditor-external.md)
- Rahmenwerke, Seed-Mappings und Katalog: [Compliance](compliance-manager.md)
- Die SoA im Alltag der ISB: [ISB](isb-practitioner.md)
- Betrieb und Module: [Admin-Handbuch](../ADMIN_GUIDE.md), [Modul-Aktivierung](../user-guide/MODULE_AKTIVIERUNG.md)
