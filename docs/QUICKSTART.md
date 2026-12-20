# Quickstart: vom Klon zum laufenden ISMS

Diese Anleitung führt durch die Installation ohne Docker und durch den Setup-Wizard. Am Ende läuft der
**Little ISMS Helper** mit Ihrer Organisation, einem Admin-Konto und dem ersten Norm-Katalog. Rechnen Sie mit etwa
30 Minuten.

> **Mit Docker** entfallen die Abschnitte 1 bis 4: Container nach dem [README](../README.md#quick-start) starten, `/setup`
> öffnen und bei [Abschnitt 5](#5-setup-wizard-durchlaufen) weiterlesen.

---

## Was Sie brauchen

| Anforderung | Version / Wert |
|---|---|
| **PHP** | 8.4+ (8.5 getestet) |
| **PHP-Extensions** | `pdo_mysql`, `mbstring`, `intl`, `xml`, `zip`, `gd`, `curl`, `openssl`, `opcache` |
| **MySQL / MariaDB** | 8.0+ / 10.6+ (PostgreSQL wird nicht unterstützt) |
| **Composer** | 2.x |
| **Symfony CLI** | für den lokalen Webserver (`symfony serve`) |
| **PHP-Limits** | `memory_limit` 256 MB, `max_execution_time` 300 Sekunden |

Andere Wege: [Docker](deployment/DOCKER_PRODUCTION.md), [Plesk / Shared Hosting](deployment/DEPLOYMENT_PLESK.md).

---

## 1. Code holen und Abhängigkeiten installieren

```bash
git clone https://github.com/moag1000/Little-ISMS-Helper.git
cd Little-ISMS-Helper
composer install
```

`composer install` holt auch die JavaScript-Pakete.

---

## 2. Basis-Konfiguration

`.env.local` anlegen:

```env
APP_ENV=dev
APP_SECRET=<Zufallswert>
DATABASE_URL="mysql://user:pass@127.0.0.1:3306/isms_helper?serverVersion=mariadb-11.4.0&charset=utf8mb4"
```

- `serverVersion` an Ihre Datenbank anpassen: `mariadb-11.4.0` für MariaDB 11.4, `8.0.32` für MySQL 8.0. Ohne das Wort
  `mariadb` behandelt die Anwendung den Server als MySQL.
- `APP_SECRET` erzeugen Sie mit `php -r 'echo bin2hex(random_bytes(32));'`. **Bewahren Sie den Wert auf:** Er verschlüsselt
  geheime Einstellungen in Backups und (ohne `MFA_ENCRYPTION_KEY`) die MFA-Geheimnisse. Geht er verloren, sind diese nicht
  mehr lesbar.

Für Produktion kommen `APP_ENV=prod`, `DEFAULT_URI=https://<öffentliche-url>` (Links in Mails),
`SYMFONY_TRUSTED_HOSTS` und `MAILER_DSN` dazu. Vorlage: [`.env.prod.example`](../.env.prod.example).

---

## 3. Leere Datenbank anlegen

```bash
php bin/console doctrine:database:create
```

Mehr ist nicht nötig, die Tabellen legt der Setup-Wizard an.

> **Achtung:** Der Wizard leert die angegebene Datenbank, bevor er die Tabellen anlegt. Geben Sie ihm eine eigene
> Datenbank, in der nichts anderes liegt.

---

## 4. Webserver starten

```bash
symfony server:start --daemon --port=8000
```

<http://127.0.0.1:8000> öffnen. Solange die Einrichtung nicht abgeschlossen ist, leitet jede Seite zum Setup-Wizard weiter.

---

## 5. Setup-Wizard durchlaufen

Die Schritte sind von 0 bis 11 nummeriert. Ihre Auswahl liegt bis zum Abschluss in der Browser-Sitzung: Führen Sie den
Wizard in einem Zug und im selben Browser zu Ende.

### Schritt 0: Willkommen

![Setup-Welcome](sichtwechsel/img/setup/setup-step0-welcome.png)

Übersicht, keine Eingabe.

### Schritt 1: System-Anforderungen

![Setup Schritt 1: Anforderungen](sichtwechsel/img/setup/setup-step1-requirements.png)

Geprüft werden PHP-Version, Extensions, Datenbank, Schreibrechte, Speicher- und Laufzeitlimit. Fehler bei PHP, Extensions,
Datenbank oder Schreibrechten müssen Sie beheben, bevor es weitergeht; zu niedrige Limits sind nur Warnungen.

- *Extension `intl` fehlt:* Paket `php-intl` installieren und den Webserver neu starten.
- *Datenbank nicht erreichbar:* `DATABASE_URL` in `.env.local` prüfen.
- *`var/cache` nicht beschreibbar:* Der Benutzer des Webservers braucht Schreibrechte auf `var/` und `public/uploads/`.

### Schritt 2: Datenbank

![Setup Schritt 2: Datenbank](sichtwechsel/img/setup/setup-step2-database-config.png)

Der Wizard übernimmt die Werte aus `DATABASE_URL`, testet die Verbindung und speichert sie in `.env.local`. Wählen Sie MySQL
oder MariaDB, auch wenn weitere Typen angeboten werden. Im Docker-Image entfällt der Schritt.

### Schritt 3: Datenbankstruktur und Backup

Zuerst die Datenbankstruktur erstellen lassen. Danach haben Sie zwei Möglichkeiten:

- **Backup wiederherstellen**, wenn Sie eine bestehende Installation umziehen. Die übrigen Schritte entfallen dann.
- **Überspringen** für eine neue Installation.

Details: [Disaster Recovery](operations/DISASTER_RECOVERY.md).

### Schritt 4: Administrator

Das erste Konto bekommt `ROLE_SUPER_ADMIN`: Es betreibt die Instanz und verwaltet alle Organisationen.

| Feld | Hinweis |
|---|---|
| E-Mail | Anmeldename, auch für Benachrichtigungen |
| Vor- und Nachname | Pflicht, erscheinen in Berichten und im Audit-Log |
| Passwort | mindestens 8 Zeichen mit Groß-, Kleinbuchstabe und Zahl |

### Schritt 5: E-Mail (optional)

Zugangsdaten für den Mailversand (Erinnerungen, Freigaben, Berichte, Passwort-Reset). Ohne Angabe verschickt das Tool keine
Mails; nachtragen können Sie `MAILER_DSN` in `.env.local`.

### Schritt 6: Organisation

Name, Branchen (mehrere möglich), Beschäftigtenzahl, Land und eine kurze Beschreibung. Daraus leiten sich die Vorschläge der
nächsten Schritte ab.

### Branchen-Preset (Abkürzung)

![Branchen-Preset](sichtwechsel/img/setup/setup-industry-preset.png)

Ein Preset wählt Module und Frameworks für ein typisches Profil aus, zum Beispiel Mittelstand mit NIS2, und springt direkt
zu Schritt 9. Wer selbst auswählen will, überspringt diese Seite.

### Schritt 7: Module

![Setup Schritt 7: Module](sichtwechsel/img/setup/setup-step7-modules.png)

Die Kernmodule (Assets, Risiken, Controls, Vorfälle, Audits …) sind immer aktiv. Empfohlene Module sind nach Branche und Größe
vorausgewählt, Abhängigkeiten ergänzt der Wizard. Später ändern: **Administration → Module**
([Anleitung](user-guide/MODULE_AKTIVIERUNG.md)).

Bei aktivem Modul Compliance folgt die Frage, welche Normen Sie schon erfüllen. Sie dient der Schätzung, wie viel sich
wiederverwenden lässt, und kann übersprungen werden.

### Schritt 8: Compliance-Frameworks

![Setup Schritt 8: Frameworks](sichtwechsel/img/setup/setup-step8-compliance-frameworks.png)

Die Normen sind nach **Pflicht**, **Empfohlen** und **Optional** sortiert, abgeleitet aus Branche, Größe und Land. ISO 27001 ist
immer dabei. Die Einstufung ist ein Vorschlag und ersetzt keine rechtliche Prüfung.

> Der Wizard **merkt sich** diese Auswahl nur. Die Anforderungskataloge laden Sie nach der Anmeldung, siehe
> [Abschnitt 6](#6-erste-anmeldung).

### Schritt 9: Basis-Daten

Lädt Berechtigungen und Rollen. Die 93 Annex-A-Controls Ihrer Organisation legt das Tool an, sobald jemand ab der Rolle Manager
die SoA zum ersten Mal öffnet.

Für Organisationen bis 50 Beschäftigte bietet der Wizard eine Starter-Baseline an. Bei einer neuen Installation bleibt sie hier
ohne Wirkung, weil die Organisation erst mit Schritt 11 entsteht. Wenden Sie sie nach der Anmeldung an: **Compliance →
Branchen-Baselines**.

### Schritt 10: Beispiel-Daten (optional)

![Setup Schritt 10: Beispiel-Daten](sichtwechsel/img/setup/setup-step10-sample-data.png)

Beispielhafte Assets, Risiken, Lieferanten, Vorfälle und mehr. **Nur zum Lernen und Testen**, nicht für Produktion.

Überspringen Sie den Schritt bei einer neuen Installation und laden Sie die Daten nach der Anmeldung unter **Administration →
Sample-Data**. Erst dann gibt es die Organisation, der sie gehören sollen. Dort lassen sie sich auch wieder entfernen.

### Schritt 11: Abschluss

![Setup Schritt 11: Abschluss](sichtwechsel/img/setup/setup-step11-complete.png)

Die Einrichtung ist gespeichert. Ab jetzt ist `/setup` nur noch für `ROLE_SUPER_ADMIN` erreichbar.

---

## 6. Erste Anmeldung

Melden Sie sich mit dem Konto aus Schritt 4 an. Verlangt die Instanz für Ihre Rolle einen zweiten Faktor, richten Sie ihn
jetzt ein; sonst empfiehlt sich das für das Admin-Konto trotzdem (im Profil).

![Startseite](sichtwechsel/img/implementer-junior/welcome.png)

Die **Startseite** zeigt dringende Aufgaben, offene Compliance-Wizards und die aktiven Module.

**Zuerst ein Arbeitskonto anlegen.** Das Konto aus Schritt 4 betreibt die Instanz und gehört zu keiner Organisation; was Sie
damit anlegen, wäre keiner Organisation zugeordnet. Legen Sie unter **Administration → Benutzer** ein Konto mit der Rolle
Administrator an, wählen Sie dort Ihre Organisation aus und melden Sie sich damit neu an.

Dann in dieser Reihenfolge:

1. **Norm-Kataloge laden:** Administration → Compliance-Frameworks, oder über den „Schnellstart“ auf der leeren Seite
   Compliance → Compliance Frameworks (lädt ISO 27001, IT-Grundschutz und, mit Modul Datenschutz, die DSGVO samt Mappings).
2. **Kontext und Geltungsbereich** (`/de/context`): Worum geht es, was gehört dazu?
3. **Assets** (`/de/asset`): schützenswerte Werte mit Vertraulichkeit, Integrität und Verfügbarkeit.
4. **Risiken** (`/de/risk`): Was kann den Assets passieren?
5. **SoA** (`/de/soa`): Welche Annex-A-Controls gelten, und warum?
6. **Compliance-Wizard** (`/de/compliance-wizard`): Wo stehen Sie je Norm?
7. **Rollen vergeben:** Kolleginnen und Kollegen anlegen und vor allem die Rolle „Leitung“ zuweisen. Admins können nicht
   anstelle der Leitung entscheiden.

Ausführlich aus Sicht eines Quereinsteigers: [Junior-Walkthrough](JUNIOR_IMPLEMENTER_WALKTHROUGH.md).

---

## 7. Worker starten

Erinnerungen, Mails, Fristen und nächtliche Backups erledigt ein Hintergrundprozess. Zum Testen genügt ein zweites Terminal:

```bash
php bin/console messenger:consume scheduler_default scheduler async -vv
```

Im Dauerbetrieb reicht eine Cron-Zeile oder ein systemd-Dienst: [HOSTING_WORKER.md](user-guide/HOSTING_WORKER.md). Im
Docker-Image läuft der Worker bereits.

---

## 8. Häufige Probleme

**Nach der Einrichtung erscheint wieder der Setup-Wizard.** Es fehlt `var/setup_complete.lock` oder die Datenbank ist
leer. Bei Docker: Ist das Volume für `/var/www/html/var` eingebunden?

**Unter Compliance gibt es keine Anforderungen.** Die Kataloge sind noch nicht geladen, siehe Abschnitt 6, Punkt 1. Per
Kommandozeile:

```bash
php bin/console app:load-iso27001-requirements
php bin/console list app | grep app:load  # alle verfügbaren Loader
```

**Seiten antworten nach einem Update mit einem Fehler 500, im Log steht „Column not found“.** Unter `/quick-fix` als
Super-Admin die ausstehenden Migrationen anwenden ([Quick-Fix](user-guide/QUICK_FIX.md)).

**Es kommen keine Mails an.** Läuft der Worker (Administration → Queue-Status), und ist `MAILER_DSN` gesetzt?

**Links in Mails zeigen auf `localhost`.** `DEFAULT_URI` auf die öffentliche Adresse setzen.

---

## 9. Weiter geht es hier

| Was | Wo |
|---|---|
| Rundgänge je Rolle mit Bildern | [Sichtwechsel](sichtwechsel/README.md) |
| Normen und ihre Kataloge | [Compliance Frameworks Guide](COMPLIANCE_FRAMEWORKS_GUIDE.md) |
| Anmeldung über SSO, Azure, SAML | [Authentication Setup](setup/AUTHENTICATION_SETUP.md) |
| Backup und Wiederherstellung | [Disaster Recovery](operations/DISASTER_RECOVERY.md) |
| Administration | [Admin Guide](ADMIN_GUIDE.md) |
| Alle Dokumente | [Dokumentationsübersicht](README.md) |

Fehler gefunden? [GitHub Issues](https://github.com/moag1000/Little-ISMS-Helper/issues), bitte mit Schritten zum Nachstellen.
Fragen: [Discussions](https://github.com/moag1000/Little-ISMS-Helper/discussions).
