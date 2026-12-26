# Deployment auf Strato/Plesk

Anleitung für Shared Hosting mit Plesk (Apache hinter nginx, PHP-FPM, MySQL/MariaDB). Für Docker
siehe [DOCKER_PRODUCTION.md](DOCKER_PRODUCTION.md). Was bei einem Update zu tun ist, steht pro Version
in [UPGRADE.md](../../UPGRADE.md).

## Voraussetzungen

- PHP 8.5 oder neuer (8.6 getestet) mit den Erweiterungen, die Wizard-Schritt 1 prüft: `pdo_mysql`,
  `mbstring`, `intl`, `xml`, `json`, `zip`, `opcache`, `curl`, `openssl` (das Docker-Image installiert
  zusätzlich `gd`, `soap`, `mysqli`, `pgsql`)
- MySQL 8 oder MariaDB 10.6+ (kein PostgreSQL)
- SSH-Zugang und Composer 2
- Ausgehender Zugriff auf `cdn.jsdelivr.net` beim Installieren (`importmap:install` lädt die
  JavaScript-Pakete einmalig herunter; zur Laufzeit gibt es keinen CDN-Zugriff)

## 1. Document Root auf `public/` setzen (zuerst!)

Ohne diesen Schritt läuft nichts: „Primary script unknown“, 403 oder 500 sind die Folge.

1. Plesk → **Websites & Domains** → Domain → **Hosting-Einstellungen**
2. **Dokumentenstamm** auf `/httpdocs/public` setzen (liegt die Anwendung in einem Unterordner:
   `/httpdocs/<ordner>/public`)
3. Übernehmen und `https://<domain>` aufrufen

Nur `public/` ist von außen erreichbar. `.env`, `config/`, `src/` und `var/` liegen darüber und
bleiben unzugänglich. `public/.htaccess` enthält die Rewrite-Regeln und gehört in `public/`, nicht
ins Root.

## 2. Code und Abhängigkeiten

```bash
cd /var/www/vhosts/<domain>/httpdocs
git clone https://github.com/moag1000/Little-ISMS-Helper.git .   # oder Release-Archiv entpacken
COMPOSER_MEMORY_LIMIT=1G composer install --no-dev --optimize-autoloader
```

`composer install` führt danach automatisch aus: Verzeichnisse und `var/setup-token` anlegen, alte
Dateien in `public/assets/` löschen, `cache:clear`, `assets:install`, `importmap:install`,
`asset-map:compile` (`post-install-cmd` in `composer.json`). Lief das nicht (z. B. `--no-scripts`
oder Rechtefehler), von Hand in dieser Reihenfolge:

```bash
php bin/console importmap:install       # lädt Stimulus, Turbo, Chart.js, Bootstrap Icons
php bin/console asset-map:compile       # erzeugt public/assets/ mit Hash im Dateinamen
php bin/console cache:clear --env=prod
```

`importmap:install` muss vor `asset-map:compile` laufen, sonst fehlen die externen Pakete.

Zwei Plesk-Eigenheiten, die `composer install` scheitern lassen:

- **Speicher:** PHP auf der Kommandozeile hat dort oft nur 128 MB; `cache:clear` bricht dann mit „Allowed memory size exhausted“
  ab und `composer install` endet mit 255. `COMPOSER_MEMORY_LIMIT=1G` gilt auch für die Befehle, die Composer startet;
  `php -d memory_limit=1G` gilt nur für Composer selbst.
- **Aufruf über PHP:** `composer` kann dort ein Shell-Skript sein. `php /usr/local/bin/composer install` gibt dann nur dessen Text
  aus und endet mit 0, **ohne etwas zu installieren**. In Skripten `composer` direkt aufrufen oder
  `php /pfad/zu/composer.phar`. Kontrolle: `composer install --no-dev --dry-run` meldet „Nothing to install, update or remove“.

Hat Strato kein Composer, lokal installieren: `php composer-setup.php` (Installer von getcomposer.org),
dann `php composer.phar install --no-dev --optimize-autoloader`.

## 3. Umgebung in `.env.local` (Pflicht)

```bash
cp .env.prod.example .env.local
```

Minimal:

```
APP_ENV=prod
APP_SECRET=<openssl rand -hex 32>
DB_USER=…
DB_PASS=…
DB_HOST=localhost
DB_PORT=3306
DB_NAME=…
DEFAULT_URI=https://isms.example.org
SYMFONY_TRUSTED_HOSTS='^isms\.example\.org$,^localhost$'
MAILER_DSN=smtp://user:pass@smtp.example.org:587
```

- `.env.prod.example` baut `DATABASE_URL` aus `DB_*`. Bei MariaDB die `serverVersion` in der
  `DATABASE_URL` anpassen (z. B. `10.11-MariaDB`).
- `DEFAULT_URI` ist die öffentliche Adresse; alle Links in Mails, Lieferantenfragebögen, Trust
  Center und QR-Labels werden daraus gebaut, nie aus dem Host-Header.
- `SYMFONY_TRUSTED_HOSTS` lässt nur die eigenen Hostnamen zu (verankerte Muster `^…$`); jeder andere
  Host-Header bekommt 400. Ohne Shell setzt Admin > Überwachung > Health („… als öffentliche Adresse
  übernehmen“, Super-Admin) beides in `.env.local`.
- Plesks nginx läuft lokal vor Apache und gilt als vertrauenswürdiger Proxy. `SYMFONY_TRUSTED_PROXIES`
  braucht man nur bei einem CDN oder Proxy auf einem anderen Rechner. Ohne Eintrag vertraut die
  Anwendung nur Loopback.
- Ohne `APP_ENV=prod` startet Symfony im Dev-Modus und sucht die nicht installierte Dev-Abhängigkeit:
  `Class "Symfony\Bundle\DebugBundle\DebugBundle" not found`.
- Apache-`SetEnv` in Plesk (Zusätzliche Apache-Anweisungen) erreicht nur Web-Requests, nicht den
  Cron-Worker. Deshalb `.env.local` verwenden.

## 4. Datenbank

1. Plesk → **Datenbanken** → neue MySQL/MariaDB-Datenbank mit eigenem Benutzer anlegen
2. Host (`localhost`), Port 3306, Name, Benutzer und Passwort in `.env.local` eintragen
3. Test: `php bin/console dbal:run-sql "SELECT 1"`

Das Schema legt der Setup-Wizard an (Schritt 3), oder:
`php bin/console doctrine:migrations:migrate --no-interaction`.

## 5. Dateirechte

`var/` (Cache, Logs, Sessions, `var/uploads`, `var/backups`, `var/jobs`) und `public/uploads/` müssen
für den PHP-FPM-Benutzer und den Cron-Benutzer beschreibbar sein:

```bash
chown -R <plesk-benutzer>:psacln /var/www/vhosts/<domain>/httpdocs
chmod -R 755 /var/www/vhosts/<domain>/httpdocs
chmod -R 775 var public/uploads
```

## 6. PHP-Einstellungen in Plesk

- PHP-Handler: „FPM durch Apache bedient“
- `memory_limit` 256M oder höher, `max_execution_time` 300
- OPcache für Produktion: `opcache.enable=On`, `opcache.memory_consumption=256`,
  `opcache.max_accelerated_files=20000`. Mit `opcache.validate_timestamps=0` nach jedem Update
  PHP-FPM neu laden lassen, sonst bleibt alter Code im Cache (oder die Einstellung auf `1` lassen).

## 7. Nachweisdateien sperren

Dokumente, Dokumentversionen und Schulungsmaterial liegen unter `var/uploads/`, außerhalb des Web-Roots,
und werden nur über Download-Aktionen mit Anmeldung ausgeliefert. Ältere Installationen hatten sie unter
`public/uploads/documents`, `document_versions` und `training-materials`.

- Die Migration `Version20261108140000_ProtectUploads` verschiebt die Dateien (`/quick-fix` →
  „Ausstehende Migrationen anwenden“, oder automatisch). Der Scheduler wiederholt es nachts 04:10
  (`app:uploads:protect`).
- `public/.htaccess` beantwortet die alten Pfade mit 403. Liefert Plesks nginx statische Dateien selbst
  aus („Statische Dateien direkt über nginx bereitstellen“), greift die `.htaccess` nicht. Dann unter
  *Apache & nginx-Einstellungen → Zusätzliche nginx-Anweisungen* eintragen:

  ```nginx
  location ~ ^/uploads/(documents|document_versions|training-materials)/ {
      deny all;
      return 403;
  }
  ```

- Prüfen: `https://<domain>/uploads/documents/x.pdf` muss 403 liefern.

Logos und Profilbilder bleiben unter `public/uploads/` (sie erscheinen auf der Anmeldeseite und in Mails).

## 8. Geplante Aufgaben (Pflicht)

Erinnerungen, Fristen-Workflows, Mails, nächtliche Backups und die automatischen Update-Schritte brauchen
eine Cron-Zeile (Plesk → Domain → **Geplante Aufgaben**). Anleitung:
[HOSTING_WORKER.md](../user-guide/HOSTING_WORKER.md#plesk-obsidian--18x). Aufgabenliste:
[SYMFONY_SCHEDULER.md](../SYMFONY_SCHEDULER.md).

## 9. Setup-Wizard

`https://<domain>/setup` aufrufen ([DEPLOYMENT_WIZARD.md](DEPLOYMENT_WIZARD.md)). Danach ist `/setup`
nur noch für `ROLE_SUPER_ADMIN` erreichbar. Wer es zusätzlich am Webserver sperren will:

```apache
RewriteRule ^(de/|en/)?setup - [F,L]
```

`.env*`-Dateien liegen über dem Document Root. Zusätzlich schützen:

```apache
<FilesMatch "^\.env">
    Require all denied
</FilesMatch>
```

HTTPS erzwingen: in Plesk „Permanente SEO-sichere 301-Weiterleitung von HTTP auf HTTPS“ aktivieren.

## Update

1. Backup ziehen ([DISASTER_RECOVERY.md](../operations/DISASTER_RECOVERY.md))
2. Abschnitt der neuen Version in [UPGRADE.md](../../UPGRADE.md) lesen
3. Läuft ein Worker per systemd: vorher stoppen (`systemctl stop isms-worker`); Reihenfolge und Cron-Zeile
   siehe [HOSTING_WORKER.md](../user-guide/HOSTING_WORKER.md#beim-ausrollen-reihenfolge)
4. Code aktualisieren (`git pull`), dann `COMPOSER_MEMORY_LIMIT=1G composer install --no-dev --optimize-autoloader`
   (baut die Assets neu; Fallstricke in Abschnitt 2) und `php bin/console cache:clear --env=prod`
5. `/quick-fix` öffnen, als Super-Admin anmelden und ausstehende Migrationen anwenden
   ([QUICK_FIX.md](../user-guide/QUICK_FIX.md)); das erledigt auch `app:update:run` von selbst (Scheduler alle 15
   Minuten, ohne Worker der erste Seitenaufruf nach dem Deploy; siehe UPGRADE.md)

**Eigenes Rollout-Skript** (Worker stoppen, Checkout, Composer, Migrationen, Cache, Worker starten, ohne
Wartungsmodus): Der Seitenaufruf startet den Update-Lauf erst, wenn sich zehn Minuten lang keine Datei des
Rollouts (Checkout, `composer.lock`, `vendor/composer/installed.json`, `migrations/`) mehr geändert hat. Wer
sicher gehen will, schaltet diesen Auslöser in `.env.local` ab (`POST_UPDATE_ON_REQUEST=0`) und lässt das Skript
statt `doctrine:migrations:migrate` selbst `php bin/console app:update:run` aufrufen: derselbe Lauf mit
Snapshot und Schema-Abgleich, und er teilt die Sperre `var/post-update.lock` mit dem Scheduler, sodass nie zwei
Läufe gleichzeitig migrieren. Der Scheduler (alle 15 Minuten) und „Update-Schritte jetzt ausführen“ unter
`/quick-fix` bleiben davon unberührt.

## Fehlerbehebung

Logs: `var/log/prod.log`, Apache-Log in Plesk unter **Logs**.

| Symptom | Ursache und Lösung |
|---|---|
| „Primary script unknown“, 403, leere Seite | Document Root zeigt nicht auf `public/` (Abschnitt 1). Sonst „Allow web users to use .htaccess“ in den Apache-Einstellungen aktivieren oder `AllowOverride All` für `public/` setzen |
| 500, Log: `DebugBundle not found` | `APP_ENV=prod` fehlt (Abschnitt 3); danach `php bin/console cache:clear --env=prod`. Kontrolle: `php bin/console about` zeigt „Environment: prod“ |
| 500, Log: `Option FollowSymlinks not allowed here` | In `public/.htaccess` muss `Options +SymLinksIfOwnerMatch` stehen (Standard in der aktuellen Datei). Lässt der Server auch das nicht zu, die Zeile auskommentieren und die Rewrite-Regeln testen |
| Seite ohne Styling, CSS/JS-Dateien `500` oder 404 | `public/assets/` fehlt oder ist unvollständig: `importmap:install`, dann `asset-map:compile`, dann `cache:clear --env=prod` (Abschnitt 2). Prüfen: `ls public/assets/styles/` zeigt `app-<hash>.css` |
| Dark Mode, Suche (Strg+K), Charts, Dropdowns funktionieren nicht | JavaScript-Pakete fehlen oder `asset-map:compile` lief vor `importmap:install`. Prüfen: `ls public/assets/vendor/@hotwired/`. Wenn die Download-Quelle jsDelivr von der Firewall blockiert wird, schlägt `importmap:install` fehl |
| Nach einem Update alte Assets im Browser | `asset-map:compile` vergibt neue Dateinamen. Hilft das nicht: Browser-Cache der Domain löschen oder ein privates Fenster testen |
| Konsole: CSP blockiert `data:application/javascript` | Ein JS-Modul importiert CSS (AssetMapper macht daraus einen `data:`-Loader, den die CSP verbietet). Stylesheets gehören ins Layout, nicht in JS-Module (Gate 67). `.map`-Warnungen für Vendor-Dateien sind harmlos |
| `composer install` endet mit 255, „Allowed memory size exhausted“ | `COMPOSER_MEMORY_LIMIT=1G` davorsetzen (Abschnitt 2) |
| Nach dem Update alte Paketversionen | Composer lief nicht wirklich, siehe „Aufruf über PHP“ in Abschnitt 2 |
| Log: `Untrusted Host "www.…"`, Besucher bekommen 400 | Jemand ruft die Seite mit `www.` auf. Einmal in Plesk unter **Hosting & DNS > Apache & nginx** (oder **Hosting-Einstellungen**) „Von www. auf die Adresse ohne www. weiterleiten“ (301) setzen. Ist die Instanz in Plesk als Subdomain angelegt, kann die Einstellung wirkungslos bleiben, siehe „`www.` bei einer Subdomain“ unten. Das Zertifikat muss `www.` abdecken, sonst scheitert schon der TLS-Aufbau vor der Weiterleitung. Das Aufnehmen von `^www\.…$` in `SYMFONY_TRUSTED_HOSTS` dient nur als Notlösung: dann gäbe es zwei Adressen für dieselbe Instanz |
| 500 sonst | `var/log/prod.log` lesen; `chmod -R 775 var`; `memory_limit` erhöhen |
| „Permission denied“ | Besitzer und Rechte setzen (Abschnitt 5) |
| „Database connection failed“ | `DB_*` prüfen, `php bin/console dbal:run-sql "SELECT 1"`, Datenbankserver erreichbar? |

### `www.` bei einer Subdomain

Ist die Instanz in Plesk eine Subdomain (`isms.example.org`), kann die Einstellung zur bevorzugten Domain
wirkungslos bleiben: `plesk bin subdomain --update … -seo-redirect non-www` meldet `SUCCESS`, ändert die
nginx-Konfiguration aber nicht. Prüfen:

```bash
curl -sI 'https://www.isms.example.org/de/login?x=1' | grep -iE '^(HTTP|location)'
```

Erwartet: `301` und `location: https://isms.example.org/de/login?x=1`. Kommt stattdessen 400, unter
*Apache & nginx-Einstellungen → Zusätzliche nginx-Anweisungen* eintragen (Hostnamen anpassen):

```nginx
set $www_redirect "";
if ($host = "www.isms.example.org") { set $www_redirect 1; }
if ($uri ~ "^/\.well-known/acme-challenge/") { set $www_redirect ""; }
if ($www_redirect) { return 301 https://isms.example.org$request_uri; }
```

Die Ausnahme für `acme-challenge` hält die Zertifikatsverlängerung für `www.` am Laufen. `http://www.…` braucht
zwei Weiterleitungen, weil Plesk den Schritt auf HTTPS selbst erzeugt; das ist in Ordnung.

## Prüfung

```bash
scripts/deployment/deployment-check.sh
```

Das Skript prüft Verzeichnis, PHP-Version, Composer, `vendor/`, `.env.local` (`APP_ENV=prod`,
`APP_SECRET`, `DATABASE_URL`), `public/.htaccess` und `public/assets/`. Es ist eine Orientierung, kein
Ersatz für die Checkliste:

- [ ] Document Root `public/`
- [ ] `composer install --no-dev` gelaufen, `public/assets/` vorhanden
- [ ] `.env.local` mit `APP_ENV=prod`, `APP_SECRET`, Datenbank, `DEFAULT_URI`, `SYMFONY_TRUSTED_HOSTS`, `MAILER_DSN`
- [ ] Rechte 775 auf `var/` und `public/uploads/`
- [ ] Schema angelegt (Wizard) oder Migrationen gelaufen
- [ ] Cron-Zeile für den Worker eingerichtet
- [ ] `https://<domain>/uploads/documents/x.pdf` liefert 403
- [ ] `https://<domain>/health` antwortet

Bei Server-Fragen den Hoster (Strato) kontaktieren.
