# 01 — Environment Setup

This guide covers three paths to a running development environment: Docker,
native PHP-FPM, and shared-hosting. Pick the one that matches your setup.

## Prerequisites Checklist

- PHP 8.4+ with extensions: `intl`, `mbstring`, `pdo_mysql`, `xml`, `curl`, `zip`, `gd`
- Composer 2.x
- MySQL 8.0+ / MariaDB 10.11+ / PostgreSQL 16+
- Node.js 24 (only for JS tests and Playwright: `npm run test:js`, `npm run e2e`; CI uses 24). `importmap:install` needs no Node.
- Git

---

## Path A — Docker (Recommended for New Contributors)

The project ships with these compose files (`docker-compose.instance.yml` is for hosted instances, not for development):

| File | Purpose |
|---|---|
| `docker-compose.yml` | Base definition (app + db + MailHog) |
| `docker-compose.dev.yml` | Dev override: bind-mount, Xdebug, hot-reload |
| `docker-compose.prod.yml` | Production override: optimised build, no Xdebug |
| `docker-compose.instance.yml` | Per-instance setup, see `.github/workflows/instance.yml` |

### Start the development stack

```bash
# Start all services (app, MariaDB, MailHog for local mail capture)
docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d

# Check that all containers are healthy
docker compose ps

# Open a shell in the app container
docker compose exec app bash
```

### Inside the container: first-time bootstrap

```bash
composer install
php bin/console importmap:install
php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console isms:load-annex-a-controls
php bin/console app:generate-regulatory-workflows
```

The app is now available at `http://localhost:8000` (`APP_PORT`, HTTPS on `APP_PORT_HTTPS`,
default 8443). MailHog web UI: `http://localhost:8025`. First start runs the setup wizard.

### Key Docker notes

- The dev override uses a bind-mount (`./:/var/www/html:cached`), so code changes on the
  host are reflected immediately — no container rebuild required.
- `vendor/` and `var/cache/` are named volumes to avoid performance penalties on macOS.
- The `development` build target (`docker-compose.dev.yml`) is the one with Xdebug; check
  the `Dockerfile` for the configured mode and port.

---

## Path B — Native PHP-FPM + Nginx (Local or CI Server)

### Nginx virtual host (minimal)

```nginx
server {
    server_name isms.local;
    root /var/www/little-isms/public;

    location / {
        try_files $uri /index.php$is_args$args;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_split_path_info ^(.+\.php)(/.*)$;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
    }
}
```

### Symfony CLI (alternative to nginx)

```bash
symfony serve          # HTTPS on 127.0.0.1:8000 (auto-cert via Symfony CA)
symfony serve --no-tls # HTTP only
```

### First-time bootstrap (native)

```bash
cp .env .env.local
# Set DATABASE_URL (or DB_USER/DB_PASS/DB_HOST/DB_PORT/DB_NAME), APP_SECRET, MAILER_DSN in .env.local

composer install
php bin/console importmap:install

php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate --no-interaction

# Load ISO 27001 Annex A controls and regulatory workflow definitions
php bin/console isms:load-annex-a-controls
php bin/console app:generate-regulatory-workflows

# Optional: load BSI IT-Grundschutz catalogue (large import, ~2 min)
php bin/console app:import-bsi-kompendium-xml path/to/kompendium.xml
```

---

## Path C — Shared Hosting (No Shell Persistent Workers)

Shared-hosting deployments cannot run long-lived processes. The application
handles this with the `InRequestJobRunner` strategy (default).

### Key differences vs dedicated hosting

| Feature | Shared Hosting | Dedicated |
|---|---|---|
| Async jobs | `fastcgi_finish_request()` detach (default) | Symfony Messenger worker |
| Queue monitoring | Not applicable | `/admin/queue-status` |
| Cache warm-up | Must run via cron or web UI | `cache:warmup` on deploy |

### `.htaccess` (Apache shared hosting)

The `public/` directory contains a pre-configured `.htaccess`. Ensure:

```
AllowOverride All
```

is set for the document root in your hosting panel.

### Setting `InRequestJobRunner` (already the default)

```dotenv
# .env.local — leave unset or set explicitly:
APP_ASYNC_JOB_RUNNER=in_request
```

For dedicated servers with a Messenger worker:

```dotenv
APP_ASYNC_JOB_RUNNER=messenger
```

---

## Database Bootstrapping

### Fresh install

```bash
php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate --no-interaction
```

### Schema-only (skip migration history, e.g. local dev reset)

```bash
php bin/console doctrine:schema:create
# WARNING: loses all data; dev only
```

### Recovery from schema drift

If columns are missing or the schema diverges from entity metadata (common
after branch switches or rebased migrations):

```bash
php bin/console app:schema:reconcile --dry-run  # preview changes
php bin/console app:schema:reconcile             # apply non-destructive changes
```

The web-based `/quick-fix` operator UI provides the same buttons without CLI
access. See `docs/user-guide/QUICK_FIX.md`.

---

## Sample / Seed Data

### Screenshot personas (realistic multi-role seed)

```bash
php bin/console app:create-screenshot-user
```

Creates one idempotent demo user (dev/test only) with `ROLE_SUPER_ADMIN`, `ROLE_MANAGER`,
`ROLE_AUDITOR` and `ROLE_DPO`; `scripts/screenshots/capture.mjs` uses it. For other personas,
assign roles in `/admin/users`.

### Reference data (required for normal operation)

```bash
php bin/console isms:load-annex-a-controls          # ISO 27001 Annex A controls
php bin/console app:load-bsi-grundschutz-variants   # BSI module variants
php bin/console app:generate-regulatory-workflows   # regulatory workflow definitions
```

---

## Common Pitfalls

### PREPARE/EXECUTE migrations silently fail

A `SET @sql := IF(...); PREPARE; EXECUTE; DEALLOCATE` migration is recorded by
Doctrine as executed, but the DDL never runs. Symptom: `Column not found`.
Gate 33 blocks new ones. Use plain `ALTER TABLE` / `CREATE TABLE IF NOT EXISTS`
(CLAUDE.md, "Common Pitfalls" item 6).

### DDL migrations need `isTransactional(): false`

MySQL implicitly commits on `ALTER TABLE` / `CREATE TABLE`, which invalidates
Doctrine's per-migration `SAVEPOINT`. Running more than one DDL migration in a
single `migrate` call fails with `SAVEPOINT DOCTRINE_X does not exist`.

Add this override to every migration that contains DDL (details: CLAUDE.md, "Common Pitfalls" item 6):

```php
public function isTransactional(): bool
{
    return false;
}
```

`doctrine:migrations:diff` does **not** add this automatically. Check after
every diff-generated migration.

### PHP OPcache stale after deploy

```bash
php bin/console cache:clear
# and reload PHP-FPM (or touch public/index.php) to drop OPcache
```

### Missing `intl` extension

The app uses `intl` for locale-aware formatting. Ensure `extension=intl` is
enabled in `php.ini`. PHP will start without it but will fail at runtime on
number/date formatters.

---

## Scheduled Tasks

All periodic commands (timed workflows, reminders, digests, snapshots, backup,
retention clean-ups) are registered in `src/Schedule.php` (`Schedule::COMMAND_TASKS`).
One cron line runs them — do not add the commands individually, they would run twice:

```cron
* * * * * cd /path/to/app && php bin/console messenger:consume scheduler_default async --time-limit=55 --limit=20 --quiet
```

Docker runs this worker via supervisord. Details: `docs/user-guide/HOSTING_WORKER.md`.

### TISAX IP-address purge detail

The ENX-licence confirmation step records the client IP for ISO 27001 Clause
7.5.3 audit-trail purposes.  Under GDPR Art. 5(1)(e) this personal data point
must be erased after 365 days (configurable via `app.tisax.ip_retention_days`).
The command NULL-outs the `ip_address` column without deleting the confirmation
row — the audit footprint (user, tenant, timestamp) is preserved.

```bash
# Preview (no writes)
php bin/console app:tisax:purge-old-ip-addresses --dry-run

# Execute (standard 365-day retention)
php bin/console app:tisax:purge-old-ip-addresses

# Custom retention window (e.g. 90 days for stricter policy)
php bin/console app:tisax:purge-old-ip-addresses --days=90
```
