---
paths:
  - "src/**"
  - "migrations/**"
  - "templates/**"
  - "assets/**"
---

## Common Pitfalls

1. **EntityManager closes after constraint violation** - Wrap in try-catch and check `$em->isOpen()`
1b. **No `flush()` in postPersist/postUpdate listeners** - it re-enters the running commit. Queue derived rows
    with `App\Doctrine\PostFlushWriter::persist()`; they are written in postFlush.
2. **Unique constraint conflicts** - Check both by ID and unique fields before insert
3. **Foreign key order** - Restore/delete entities in dependency order
4. **Bootstrap not loaded** - Check `window.bootstrap` before using modals
5. **Turbo cache issues** - Clear cache or disable for problematic pages
6. **Migrations: avoid `PREPARE/EXECUTE`-pattern** — dynamic SQL like
   `SET @sql := IF(...) ; PREPARE stmt FROM @sql ; EXECUTE stmt ; DEALLOCATE`
   for "idempotent" ALTER/CREATE silently fails in Doctrine Migrations: the
   migration is recorded as `executed` but the actual DDL never runs. Symptoms:
   `Column not found` errors, missing tables. The Phase-8 migrations that once
   used it have been rewritten; none remain, and Gate 33
   (`check_no_prepare_execute_migrations.py`) blocks new ones.
   - **New migrations**: use plain `ALTER TABLE` / `CREATE TABLE IF NOT EXISTS`
     statements directly. Do NOT wrap in PREPARE/EXECUTE.
   - **DDL migrations need `isTransactional()=false`**: MySQL `ALTER TABLE` /
     `CREATE TABLE` commit implicitly, which invalidates Doctrine's per-migration
     SAVEPOINT — running >1 DDL migration in a single `migrate` call fails with
     `SAVEPOINT DOCTRINE_X does not exist` (or `There is no active transaction`
     when MANY ALTERs in ONE migration each implicitly commit). Override:
     ```php
     public function isTransactional(): bool { return false; }
     ```
     Required for every migration that contains ALTER TABLE or CREATE TABLE.
     Data-only migrations (INSERT/UPDATE) can keep the default (true).
     **`doctrine:migrations:diff` does NOT add this override automatically** —
     after every diff-generated migration, manually inject the method before
     committing. Otherwise the next migration run on a non-trivial DB fails.
   - **Data steps run against real rows**: never compare a numeric/date column with `''`
     (strict mode turns the cast warning 1292 into an error once a row matches — #1171), and keep a
     migration that mixes DDL and data re-runnable (`$schema->getTable()->hasColumn()` guards), since a
     non-transactional migration that fails halfway leaves its DDL behind. CI job "Upgrade migrations with
     data" migrates the last stable release, fills every table (`scripts/deployment/seed_every_table.php`)
     and then migrates to HEAD; `check_migrated_columns.php` then fails on any mapped column
     the migrations left out. Name tables as in the database, and never skip an unknown table silently.
   - **Recovery**: run `php bin/console app:schema:reconcile --dry-run` then
     `php bin/console app:schema:reconcile` to bring schema in sync with
     entity metadata. Non-destructive for additive changes.
7. **Bootstrap vs Aurora class precedence** — Bootstrap selectors with higher
   specificity (`.card > .card-footer` = 0,2,0) beat our Aurora `.card-footer`
   (0,1,0). Aurora component CSS must use `.card > .card-{header,footer}`
   patterns to match Bootstrap's specificity. Token-level overrides
   (`--bs-card-*`) are preferred where Bootstrap uses them internally.
8. **Bootstrap utility classes need `--bs-*-rgb` companions** — Bootstrap 5.3
   utilities like `.bg-body-secondary` render as `rgba(var(--bs-secondary-bg-rgb),
   var(--bs-bg-opacity))`. Without the `-rgb` twin of a mapped token, Bootstrap
   falls back to hardcoded defaults and ignores Aurora mapping entirely. All
   color/bg tokens need both `--bs-X` and `--bs-X-rgb` in light AND dark forks.
9. *(number reserved — see item 10 below)*
10. **Twig macro-import in `{% embed %}` needs local re-import** — Twig
    `{% embed %}` creates a new template scope. File-scope or parent-block
    imports are NOT visible inside the embed-block. Symptom:
    `Variable "_fa_X" does not exist`. **Static check:**
    `python3 scripts/quality/check_twig_macro_scope.py` (CI-gated since
    v3.5) detects file-scope-import + embed-block-use mismatches. Fix:
    add `{% import '_components/_fa_X.html.twig' as _fa_X %}` as first
    line inside the embed-block (or nested-embed-block). Regular
    `{% block %}` under `{% extends %}` inherits file-scope imports — only
    `{% embed %}` is the trap.
10b. **`trans_default_domain` has the same scope-isolation in `{% embed %}`** —
    A file-level `{% trans_default_domain 'X' %}` directive is NOT inherited
    inside `{% embed %}` blocks. Symptom: translation keys resolve against the
    `messages` fallback domain instead of the intended domain, causing silent
    wrong-language or missing-key lookups (hit in `_operational_baselines.html.twig`
    crypto_col keys). Fix: either repeat `{% trans_default_domain 'X' %}` as the
    first line inside every embed-block, or use the explicit domain parameter on
    every `|trans` call inside the embed (e.g. `|trans({}, 'crypto')`). Regular
    `{% block %}` under `{% extends %}` inherits the file-scope default domain —
    only `{% embed %}` is the trap.
11. **Do NOT use Bootstrap `bg-*` / `text-white` on `.card` or `.card-header`** —
   Aurora's `.card { background: var(--surface) }` and
   `.card > .card-header { background: var(--surface-2) }` (in
   `fairy-aurora-components.css`) win by load-order + equal specificity. The
   utility class is silently ignored — dev intends a blue hero tile, users see a
   neutral gray card. For KPI/hero tiles use `variant: 'kpi', borderColor:
   '<primary|success|warning|danger|info>'` + `.kpi-card-value` /
   `.kpi-card-label` inside + `text-<color>` on the icon. Utilities on smaller
   elements (`.badge bg-*`, `.progress-bar bg-*`, `.btn btn-*`, `.alert
   alert-*`, spacing/flex) still work. Full anti-pattern list in
   `templates/_components/_CARD_GUIDE.md` §"Anti-Patterns".
