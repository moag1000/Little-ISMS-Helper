# Migrations

Rules for writing a migration are in [`CLAUDE.md`](../CLAUDE.md), "Common Pitfalls" item 6
(`isTransactional()`, no `PREPARE/EXECUTE`, data steps against real rows, re-runnable) and
tier 3 of "Pflichtprogramm je PR". Operators apply migrations via `/quick-fix` or
`php bin/console doctrine:migrations:migrate --no-interaction`; what they must do on update is
in [`UPGRADE.md`](../UPGRADE.md).

## Writing a migration

1. Change the entity, then `php bin/console doctrine:migrations:diff`.
2. Add `public function isTransactional(): bool { return false; }` to every migration that
   contains `ALTER`/`CREATE`/`DROP TABLE`. `diff` does not add it. The gate checks it
   (`check_ddl_transactional.py`, run by `python3 scripts/quality/run_gates.py --tier 3`).
3. Plain `ALTER TABLE` / `CREATE TABLE IF NOT EXISTS`. Guard with
   `$schema->getTable()->hasColumn()` so a migration that failed halfway can run again.
   Further static checks: `check_no_prepare_execute_migrations.py`,
   `check_migration_reserved_words.sh`, `check_entity_reserved_words.py`.
4. Never compare a numeric or date column with `''` in a data step.
5. File name `Version<YYYYMMDDHHMMSS>.php` (a `_Description` suffix is allowed, see the
   latest files). New migrations must sort after the existing ones.
6. CI proves the chain twice: a fresh install, and an upgrade of the last stable release
   filled with data (`.github/workflows/ci.yml`, jobs `fresh-install-migrations` and
   `upgrade-migrations`). They run on a pull request that touches `migrations/`,
   `src/Entity/`, `src/Doctrine/` or `composer.lock`.
7. Schema drift on an existing install: `php bin/console app:schema:reconcile --dry-run`, then
   without `--dry-run` (or the Quick-Fix UI).

## "Executed Unavailable" on existing installs

`php bin/console doctrine:migrations:status` can report **Executed Unavailable** migrations on
databases that are older than commit `791ad4c44` (April 2026). This is expected and harmless.

That commit removed the `legacy/` folder and added one idempotent baseline,
`Version20260424150000.php`. It squashes the 47 schema changes since v2.6.0 (every statement is
guarded, so it is a no-op on an existing database). Existing databases still hold the old
version rows in `doctrine_migration_versions`; Doctrine flags those whose files are gone. The
schema is correct, only the metadata table holds historical references.

We do not run `doctrine:migrations:rollup`:

- The metadata table is a record of the schema changes applied to production (audit trail,
  ISO 27001 / BSI C5). Wiping it removes evidence.
- On a database that has not yet applied the baseline, rollup would mark it executed without
  running it and leave the schema in an unknown state.

Nothing to do. If a cleanup is ever needed, plan it with a fresh schema dump and a verified
test restore, not with `rollup`.
