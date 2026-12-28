# Setup Tools Documentation

**Purpose:** Shell scripts for database setup, validation and license reporting.

The recommended installation path is the setup wizard at `/setup` ([QUICKSTART.md](../QUICKSTART.md)).
These scripts are for developers and for hosts where the wizard cannot run. The application runs on
PHP 8.5+ and MySQL 8 / MariaDB 10.6+ only.

All scripts are interactive (there is no non-interactive mode) and run from the project root.
`./validate-setup.sh`, `./create-database.sh` and `./reset-database.sh` in the root are wrappers for
`scripts/setup/*.sh`.

| Script | Purpose |
|---|---|
| `scripts/setup/validate-setup.sh` | Pre-flight checks (read-only) |
| `scripts/setup/create-database.sh` | Create the database, run migrations, create roles and an admin |
| `scripts/setup/reset-database.sh` | **Delete** the database or its tables, then rebuild |
| `scripts/tools/license-report.sh` | License report of the PHP dependencies |

For the Docker image none of these are needed: the container creates database and schema itself
([DOCKER_PRODUCTION.md](../deployment/DOCKER_PRODUCTION.md)). A plain database reset for development
without prompts for roles and admin: [DATABASE_SETUP.md](../DATABASE_SETUP.md).

---

## 1. validate-setup.sh

Runs 18 checks and changes nothing.

```bash
scripts/setup/validate-setup.sh
```

| Group | Checks |
|---|---|
| Prerequisites | PHP >= 8.5; extensions `pdo_mysql`, `mbstring`, `xml`, `ctype`, `iconv`, `intl`, `json`; Composer; `vendor/` present |
| Configuration | `.env` exists; `.env.local` exists (warning only); `APP_SECRET` not empty; `DATABASE_URL` set |
| Entity-migration consistency | every entity has a table in the migrations; NOT NULL fields without defaults (informational) |
| Migration integrity | migration files are valid PHP; foreign key references; no table created twice |
| AuditLogger | `src/Service/AuditLogger.php` uses `setUserName()`, has the `'system'` fallback for CLI runs and serializes arrays with `json_encode` (text search in the source) |
| Commands | `SetupPermissionsCommand` exists and `app:setup-permissions` is registered |

Exit code 0: all checks passed or only warnings. Exit code 1: at least one error.

The extension check does not look for `gd`, `zip` or `soap` (the Docker image installs them). The
wizard's step 1 checks the requirements in the browser.

---

## 2. create-database.sh

For a first installation against an existing, empty database server user.

```bash
scripts/setup/create-database.sh
```

Steps:

1. Checks `php` and `.env`; creates `.env.local` from `.env` if missing and generates `APP_SECRET` when it is empty.
2. Reads `DATABASE_URL` and offers to change host, port, name, user and password (written to `.env.local`).
3. `doctrine:database:create`. If the database already exists, it asks before it drops and recreates it (`y` deletes all data).
4. `doctrine:migrations:migrate --no-interaction`.
5. "Create admin user?" asks for e-mail and password and runs `app:setup-permissions --admin-email … --admin-password …`. Answering `n` runs `app:setup-permissions` without an admin.
6. "Load Annex A controls?" runs `isms:load-annex-a-controls` (93 controls).
7. `doctrine:schema:validate --skip-sync` and a summary.

> **Password:** an empty answer generates a random password and shows it once; note it right away.
> `app:setup-permissions` refuses passwords shorter than 8 characters and well-known defaults such as
> `admin123` and creates nothing in that case.

---

## 3. reset-database.sh

> **Destructive.** The script deletes data. Take a backup first
> ([DISASTER_RECOVERY.md](../operations/DISASTER_RECOVERY.md)) and never run it against a live installation.

```bash
scripts/setup/reset-database.sh
```

It asks for one of two modes and then for confirmation (`Continue? (y/N)`):

1. Drop and create: deletes the whole database and creates a new one.
2. Drop all tables including the migration history, keep the database.

Afterwards it runs the migrations and asks, step by step, whether to run `app:setup-permissions`
(with optional admin, generated password as above), load the Annex A controls and load German
frameworks (BSI C5:2020 and C5:2026 (the script still calls the old name `app:load-c5-2025-requirements`, an alias), KRITIS, KRITIS-Health, DiGAV, TKG-2024, GxP; each with its own
`app:load-…-requirements` command).

Use it for development and after failed migrations on a database you can lose. On a production
installation use `/quick-fix` instead ([QUICK_FIX.md](../user-guide/QUICK_FIX.md)).

---

## 4. license-report.sh

Writes a license report of the Composer dependencies.

```bash
scripts/tools/license-report.sh
```

- Needs `composer` and `composer.lock`; no Node.js.
- Output: `docs/reports/license-report.md` (created if missing).
- Classes: allowed (MIT, BSD, Apache-2.0, ISC and similar), copyleft (LGPL, MPL), not allowed (GPL, AGPL, SSPL, BSL, NC), unknown.
- The JavaScript packages (`importmap.php`) appear only as a count with a fixed list of main licenses.
- CI runs the script in `.github/workflows/license-compliance.yml` and uploads the report as an artifact.

`bin/license-report.js` is a separate Node script with the same output path; `license-report.sh` does not call it.

---

## Troubleshooting

| Symptom | Fix |
|---|---|
| "PHP version too old" | Install PHP 8.5 or 8.6 |
| "Missing extensions" | e.g. `sudo apt install php8.5-{mysql,mbstring,xml,intl,zip}` |
| "APP_SECRET is empty" | `echo "APP_SECRET=$(openssl rand -hex 32)" >> .env.local` |
| "Database creation failed" | Check `DATABASE_URL` in `.env.local`, that the server runs and that the user may create databases |
| "Migration failed" | Run `scripts/setup/validate-setup.sh`; schema drift: `php bin/console app:schema:reconcile --dry-run` or `/quick-fix` ([QUICK_FIX.md](../user-guide/QUICK_FIX.md)) |
| "Permission denied" in `reset-database.sh` | The database user needs CREATE and DROP rights |

## Related Documentation

- [ENTITY_TABLE_MAPPING.md](../architecture/ENTITY_TABLE_MAPPING.md) — entities and their tables
- [DATABASE_SETUP.md](../DATABASE_SETUP.md) — fresh vs. development database
- [QUICKSTART.md](../QUICKSTART.md) — installation with the setup wizard
