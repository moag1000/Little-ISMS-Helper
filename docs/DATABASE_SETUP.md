# Database Setup Guide

Supported databases: MySQL 8 and MariaDB 10.6+ (CI runs MariaDB 11, the Docker image 11.4). The migrations use MySQL DDL;
other engines are not supported (the PostgreSQL and SQLite lines in `.env` are commented-out leftovers). Set `DB_USER`, `DB_PASS`, `DB_HOST`, `DB_PORT` and `DB_NAME` (or `DATABASE_URL` itself, including `serverVersion`) in `.env.local` first.

> **Warning:** every `doctrine:database:drop --force` below deletes the whole database. Run it only
> against a database you can lose, never against a live installation. Take a backup first
> ([DISASTER_RECOVERY.md](operations/DISASTER_RECOVERY.md)).

## Fresh installation (production, staging)

Create an empty database (the Docker image does this itself) and open `/setup`; the setup wizard
creates the schema ([deployment/DEPLOYMENT_WIZARD.md](deployment/DEPLOYMENT_WIZARD.md)). Without the
wizard, run the migrations against the empty database:

```bash
php bin/console doctrine:database:create --if-not-exists
php bin/console doctrine:migrations:migrate --no-interaction
```

Use this for production, staging and whenever you need the full migration history.

## Development (reset, faster)

The development reset (`doctrine:schema:drop`, then `doctrine:schema:create`, then `doctrine:migrations:version --add --all`) drops the database, creates the schema from the entities and marks all migrations
as executed. Using `doctrine:migrations:migrate` instead of the schema step runs the real migrations. By hand:

```bash
php bin/console doctrine:database:drop --force --if-exists   # deletes all data
php bin/console doctrine:database:create
php bin/console doctrine:schema:create
php bin/console doctrine:migrations:version --add --all --no-interaction
```

Use this for local development, quick resets and testing schema states. The Docker image bootstraps a
fresh embedded database the same way (`docker/scripts/init-mysql.sh`).

## Troubleshooting

### Error: "Table already exists"

This happens when:
1. Database is not empty
2. Previous migration failed mid-way
3. Manual table creation was done

**Solution:**
Always start with a completely empty database using one of the methods above.

### Error: "Migration already executed"

If you see this error, check migration status:
```bash
php bin/console doctrine:migrations:status
```

To reset migrations (**DANGEROUS: deletes all data, only for a fresh setup**):
```bash
php bin/console doctrine:database:drop --force
php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate --no-interaction
```

### Verify Database State

Check if schema is in sync with entities:
```bash
php bin/console doctrine:schema:validate
```

## Initial Data Setup

After the schema exists, open `/setup`. The setup wizard creates the first organisation and admin
(`ROLE_SUPER_ADMIN`), loads the ISO 27001 controls and the chosen frameworks
([QUICKSTART.md](QUICKSTART.md)). Without the wizard:

```bash
php bin/console app:setup-permissions --admin-email=admin@example.com --admin-password='…'
php bin/console isms:load-annex-a-controls         # 93 ISO 27001 Annex A controls
php bin/console app:load-iso27001-requirements     # further loaders: php bin/console list app | grep app:load
```

## Production Deployment

For production deployments, **always use migrations**:

```bash
# Run pending migrations only
php bin/console doctrine:migrations:migrate --no-interaction

# Verify schema
php bin/console doctrine:schema:validate
```

Do not use `doctrine:schema:update` in production. Schema drift after an update is repaired with
`app:schema:reconcile` or in the browser at `/quick-fix` ([user-guide/QUICK_FIX.md](user-guide/QUICK_FIX.md)).
