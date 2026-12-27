# Docker Security - Little ISMS Helper

Gilt für das Production-Image (`docker-compose.prod.yml`, eingebettete MariaDB). Betrieb,
Volumes und Reverse Proxy: [DOCKER_PRODUCTION.md](../deployment/DOCKER_PRODUCTION.md).

## Was persistent ist

| Pfad im Container | Inhalt | Volume |
|---|---|---|
| `/var/www/html/var` | MariaDB (`var/mysql`), Nachweisdateien (`var/uploads`), Backups (`var/backups`), `var/app_secret`, `var/mysql_credentials.txt`, `var/setup_complete.lock`, Sessions, Logs | `isms_data` (Pflicht) |
| `/var/www/html/public/uploads` | Logos, Profilbilder | eigenes Volume nötig |

`/var/www/html/.env.local` ist ein Link auf `var/.env.local` im Volume. Der Start schreibt dort
`APP_SECRET` (aus `var/app_secret`) und `DATABASE_URL` der eingebetteten MariaDB; was Setup-Assistent und
Admin-Seiten sonst eintragen (öffentliche Adresse, Mailer), bleibt über Updates erhalten. Die Datei hat
Modus 600 und enthält Geheimnisse: nicht aus dem Volume kopieren oder ins Repository legen.

Persistenz prüfen:

```bash
docker compose -f docker-compose.prod.yml down
docker compose -f docker-compose.prod.yml up -d
# Login-Seite erscheint, kein Setup-Wizard
```

## Checkliste vor dem Go-Live

- [ ] `APP_ENV=prod`, `APP_DEBUG=0` (Standard in `docker-compose.prod.yml`)
- [ ] `MYSQL_PASSWORD` gesetzt oder das generierte Passwort aus `var/mysql_credentials.txt` sicher abgelegt
- [ ] `APP_SECRET` stabil: entweder generiert in `var/app_secret` (Volume) oder fest gesetzt — ein
      Wechsel macht verschlüsselte Backup-Felder und MFA-Geheimnisse unlesbar
- [ ] Optional `APP_AUDIT_HMAC_KEY` (≥ 32 Byte) für signierte Audit-Log-Zeilen und
      `MFA_ENCRYPTION_KEY` für einen eigenen MFA-Schlüssel
- [ ] `DEFAULT_URI` = öffentliche URL, `SYMFONY_TRUSTED_HOSTS` mit den eigenen Hostnamen (sonst aus `DEFAULT_URI` abgeleitet)
- [ ] HTTPS über einen Reverse Proxy; ohne `SYMFONY_TRUSTED_PROXIES` vertraut die Anwendung nur dem eigenen
      Container (Loopback). Steht der Proxy in einem anderen Container oder Netz (Traefik, nginx, Load Balancer),
      seine Adresse oder sein Netz eintragen, sonst sehen Anmelde-Drosselung und Audit-Log die Proxy-Adresse
      ([DOCKER_PRODUCTION.md](../deployment/DOCKER_PRODUCTION.md#vertrauenswürdige-proxys-client-ip))
- [ ] Echter SMTP-Server in `MAILER_DSN`
- [ ] Nur Port 80/443 (bzw. der Proxy-Port) erreichbar; die eingebettete MariaDB hat keinen Port nach außen
- [ ] `/quick-fix` per IP-Allowlist einschränken (Admin → Quick-Fix-Einstellungen,
      [QUICK_FIX.md](../user-guide/QUICK_FIX.md))
- [ ] `var/backups/` regelmäßig vom Host wegkopieren
- [ ] Log-Rotation: in `docker-compose.prod.yml` gesetzt (`json-file`, 10 MB × 5)

Firewall (Beispiel UFW):

```bash
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw enable
```

## Prozesse und Rechte

`supervisord` läuft als root und startet nginx, PHP-FPM (Worker als `www-data`), MariaDB
(`mysql`) und den Scheduler-Worker (`www-data`). Das Image setzt keine `USER`-Direktive.

## Prüfen

```bash
# Schwachstellen (Trivy läuft auch in der CI nach jedem Release-Build)
trivy image moag2000/little-isms-helper:5.0.0

# Offene Ports
docker ps --format "table {{.Names}}\t{{.Ports}}"

# Fehler im Log
docker compose -f docker-compose.prod.yml logs --tail=100 app | grep -i error
```

## Sicherheitsvorfall

1. Container stoppen: `docker compose -f docker-compose.prod.yml stop`
2. Logs sichern: `docker compose -f docker-compose.prod.yml logs > incident-logs.txt`; dazu
   `var/log/` aus dem Volume
3. Passwörter und Schlüssel wechseln (DB-Passwort, SMTP, API-Tokens unter Profil → API-Tokens, `/profile/api-tokens`)
4. Neu starten und Audit-Log prüfen (Admin → Audit-Log → Integrität prüfen)

## Development-Compose

`docker-compose.yml` (MariaDB-Container, MailHog) ist nur für die Entwicklung. Datenbank und
MailHog binden ihre Ports an `127.0.0.1`; die App selbst hört auf `APP_PORT`/`APP_PORT_HTTPS`. Die
Standardpasswörter (`DB_PASSWORD`, `DB_ROOT_PASSWORD`) über eine eigene `--env-file` überschreiben. Siehe [DOCKER_SETUP.md](DOCKER_SETUP.md).

## Weitere Ressourcen

- [Docker Security](https://docs.docker.com/engine/security/)
- [CIS Docker Benchmark](https://www.cisecurity.org/benchmark/docker)
- [OWASP Docker Security Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Docker_Security_Cheat_Sheet.html)
