# 09 — Anti-Patterns

Named pitfalls extracted from `CLAUDE.md` (it is authoritative: "Common Pitfalls", "Lifecycle",
"Security Checklist"). Each entry describes the problem, gives the correct alternative, and
cites the gate that catches future regressions. Gate numbers and tiers: `python3
scripts/quality/run_gates.py --list`.

---

## 1. EntityManager Closes After Constraint Violation

**Problem:** A caught `UniqueConstraintViolationException` (or any DB
constraint error) marks the EntityManager as closed. Calling `$em->persist()`
or `$em->flush()` afterward raises `EntityManagerClosed`.

```php
// BAD — em is closed after the catch block
try {
    $em->flush();
} catch (UniqueConstraintViolationException $e) {
    // $em is now closed — any call below will throw
    $em->persist($fallback);  // RuntimeException!
}
```

**Fix:** Check `$em->isOpen()` before reusing. Recovery goes through
`App\Doctrine\EntityManagerRecovery` (see its docblock: never plain
`ManagerRegistry::resetManager()`). Wrap in try/catch and catch `\Throwable` on JSON/AJAX paths.

**Gate:** No automated gate — caught via code review and test failures.

---

## 2. Unique Constraint Conflicts

**Problem:** Inserting an entity without checking for an existing record by
unique fields causes a DB constraint violation and closes the EntityManager.

**Fix:** Before `persist()`, query by both ID and all unique fields:
```php
$existing = $repo->findOneBy(['tenantId' => $tid, 'slug' => $slug]);
if ($existing !== null) {
    // update $existing rather than inserting
}
```

**Gate:** none for the constraint itself; it is verified in `tests/Entity/` constraint tests.

---

## 3. Foreign Key Order in Restore / Seed

**Problem:** Restoring entities in the wrong order causes FK constraint
violations. Example: restoring `Risk` before its parent `Asset` fails.

**Fix:** `RestoreService` orders entities with
`RestoreEntityWriter::orderEntitiesByDependency()` (`src/Service/Restore/`). A new entity with FK
references must be known to the backup/restore (see Gate 43) and works in that order; verify with
the restore tests, and mark evidence classes with `#[EvidenceRecord]` (CLAUDE.md, Security Checklist).

**Gate:** `check_backup_entity_coverage.py` (Gate 43) — fails if an entity is not
covered by the backup. Does not validate order; verify by running the restore tests.

---

## 4. Bootstrap Not Loaded (Async ES Module)

**Problem:** Bootstrap is loaded as an ES module. Inline scripts that run
before module resolution cannot access `window.bootstrap`.

```javascript
// BAD — may run before Bootstrap ES module resolves
const modal = new window.bootstrap.Modal(element);
```

**Fix:** Use the Aurora `fa-modal` Stimulus controller instead of calling Bootstrap Modal JS
directly. Only in the rare inline case guard with an existence check:

```javascript
// Safe guard (only needed outside Stimulus controllers)
if (window.bootstrap && window.bootstrap.Modal) {
    const modal = new window.bootstrap.Modal(element);
    modal.show();
}
```

For new modals, always use `fa-modal` (see `_fa_modal.html.twig`). Inline `<script>` needs
`nonce="{{ csp_nonce() }}"`; no `on*=` handlers. Open from JS via:
```javascript
document.dispatchEvent(new CustomEvent('fa-modal:request-open', {
    detail: { id: 'modal-id' }
}));
```

**Gate:** `check_aurora_legacy_markup.py` (Gate 62) rejects `data-bs-toggle="modal"` and
`bootstrap.Modal` where the `fa-modal` dispatcher applies.

---

## 5. Turbo Cache Issues

**Problem:** Turbo caches the previous page and serves a preview on back-
navigation. Dynamic pages (dashboards, wizard steps, one-time token pages)
show stale state.

**Fix:** Disable Turbo caching for dynamic pages:
```twig
<meta name="turbo-cache-control" content="no-cache">
```

Also use `turbo:load` instead of `DOMContentLoaded` for JS initialization:
```javascript
document.addEventListener('turbo:load', () => {
    // safe init
});
```

**Gate:** No automated gate. Caught by Playwright tests (`npm run e2e`) or manual
testing after Turbo-navigating back to a dynamic page.

---

## 6. PREPARE/EXECUTE Pattern in Migrations

**Problem:** The `SET @sql := IF(...); PREPARE stmt FROM @sql; EXECUTE stmt;
DEALLOCATE PREPARE stmt;` pattern in Doctrine migrations is recorded as
executed but the DDL never actually runs. Symptoms: `Column not found` on
the next deployment.

```sql
-- BAD — silently does nothing in Doctrine Migrations
SET @sql = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_NAME = 'risk' AND COLUMN_NAME = 'foo') = 0,
    'ALTER TABLE risk ADD COLUMN foo VARCHAR(255)',
    'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
```

**Fix:** Use plain DDL directly:
```sql
-- GOOD — Doctrine Migrations executes this reliably
ALTER TABLE risk ADD COLUMN foo VARCHAR(255) NULL;
```

**Gate 33:** `check_no_prepare_execute_migrations.py` — fails on new migrations with the
pattern. Baseline: `scripts/quality/baselines/no_prepare_execute_migrations.txt`.

---

## 7. DDL Migrations Without `isTransactional(): false`

**Problem:** MySQL commits implicitly on `ALTER TABLE` / `CREATE TABLE`,
invalidating Doctrine's `SAVEPOINT`. Running more than one DDL migration in a
single `migrate` call fails with `SAVEPOINT DOCTRINE_X does not exist`.

**Fix:** Add to every migration containing DDL:
```php
public function isTransactional(): bool
{
    return false;
}
```

`doctrine:migrations:diff` does **not** add this automatically.

**Gate 20:** `check_ddl_transactional.py` — scans every migration for
DDL (`ALTER`/`CREATE`/`DROP TABLE`, `CREATE`/`DROP INDEX`) without `isTransactional(): false`. Baseline
`scripts/quality/baselines/ddl_transactional.txt` is empty (`baseline_max: 0`).

---

## 8. Bootstrap `bg-*` / `text-white` on `.card` or `.card-header`

**Problem:** Aurora's `.card` sets `background: var(--surface)` and
`.card > .card-header` sets `background: var(--surface-2)`. Bootstrap
utility classes on those elements are silently ignored because Aurora wins
on load order with equal specificity.

```twig
{# BAD — the blue colour will not show #}
<div class="card bg-primary text-white">
```

**Fix:** For KPI/hero tiles use the `fa-feature-card` macro (or `variant: 'kpi'` with
`borderColor: 'primary'`). For status colour use Aurora pills/alerts (`fa-status-pill`,
`_fa_alert`) and `text-<colour>` on inner elements; Bootstrap `btn btn-*`, `badge bg-*`,
`alert alert-*` and `.progress-bar` markup is rejected (Gate 62).

**Gate 62:** `check_aurora_anti_patterns.py` — detects `bg-*` and `text-white`
on `.card` and `.card-header`; `check_aurora_legacy_markup.py` the legacy components. Full
anti-pattern list in `templates/_components/_CARD_GUIDE.md`.

---

## 9. Bootstrap `--bs-*-rgb` Companions Missing

**Problem:** Bootstrap 5.3 utilities like `.bg-body-secondary` render as
`rgba(var(--bs-secondary-bg-rgb), var(--bs-bg-opacity))`. Without the
`-rgb` companion token, Bootstrap falls back to hardcoded defaults and
ignores any Aurora mapping.

**Fix:** When defining a color token in Aurora, always define both:
```css
--bs-my-color: #3a6ea8;
--bs-my-color-rgb: 58, 110, 168;  /* RGB triplet, no rgba() wrapper */
```

Both light and dark theme forks need the pair.

**Gate:** none for the `-rgb` pairs (`check_aurora_utility_misuse.py` is a different rule:
Bootstrap size utilities on Aurora components). Token changes also run Gate 61
(`check_design_tokens_sync.py`). Rule: CLAUDE.md, "Common Pitfalls" item 8.

---

## 10. Twig Macro-Import Scope Lost in `{% embed %}`

**Problem:** `{% embed %}` creates a new template scope. Macro imports at
the file level are **not** visible inside embed blocks.

```twig
{# File scope import #}
{% import '_components/_fa_feature_card.html.twig' as _fa_feature_card %}

{% embed '_partials/layout.html.twig' %}
    {% block content %}
        {# FAILS — _fa_feature_card is not in scope #}
        {{ _fa_feature_card.render({title: 'Test'}) }}
    {% endblock %}
{% endembed %}
```

**Fix:** Re-import at the top of the embed block:
```twig
{% embed '_partials/layout.html.twig' %}
    {% block content %}
        {% import '_components/_fa_feature_card.html.twig' as _fa_feature_card %}
        {{ _fa_feature_card.render({title: 'Test'}) }}
    {% endblock %}
{% endembed %}
```

Regular `{% block %}` under `{% extends %}` inherits file-scope imports — only
`{% embed %}` is the trap.

**Gate:** `check_twig_macro_scope.py` (tier 1, `run_gates.py`) — direct fail.

---

## 10b. `trans_default_domain` Scope Lost in `{% embed %}`

**Problem:** A file-level `{% trans_default_domain 'X' %}` is not inherited
inside `{% embed %}` blocks. Translation keys silently resolve against the
`messages` fallback domain.

**Fix:** Use the explicit domain parameter on every `|trans` call (required anyway); a repeated
directive inside the embed block is optional:
```twig
{% embed '_partials/layout.html.twig' %}
    {% block content %}
        {% trans_default_domain 'crypto' %}
        {{ 'crypto.key_type'|trans({}, 'crypto') }}
    {% endblock %}
{% endembed %}
```

Better still: every `|trans` call names its domain (Gate 44), so the embed trap cannot bite:
`{{ 'crypto.key_type'|trans({}, 'crypto') }}`.

**Gate 2:** `check_twig_embed_domain.py` — direct fail.

---

## 11. Direct `setStatus()` Bypasses Lifecycle

**Problem:** Calling `$entity->setStatus('approved')` directly bypasses
the `LifecycleService` facade, skipping the audit log, RBAC guard, 4-eyes
check, and workflow event dispatch.

```php
// BAD — zero audit trail, no RBAC check; PHPStan fails on it
$document->setStatus('approved');
$em->flush();
```

**Fix:** Always use the LifecycleService facade:
```php
$lifecycleService->transition(
    $document,
    'document_lifecycle',
    'approve',
    $currentUser,
    'Approved in quarterly review'
);
```

**Gate:** `#[OnlyCalledFrom(preset: OnlyCalledFrom::LIFECYCLE)]` on every lifecycle entity's `setStatus()`, enforced
by the PHPStan rule `tests/PHPStan/Rule/Gate/OnlyCalledFromRule.php` (also callables, string names and DQL/SQL
`UPDATE … SET status`); `OnlyCalledFromContractTest` keeps the attribute on every class of
`EntityTypeRegistry::managedEntityClasses()`. `check_status_enum_yaml_parity.py` (Gate 42) only checks
that status enum cases match the workflow YAML places.

---

## 12. Denying Access by Hand

**Problem:** `$this->denyAccessUnlessGranted('ROLE_X')` or
`in_array('ROLE_X', $user->getRoles())` ignores the role hierarchy and the persona rules.

**Fix:** `#[IsGranted('ROLE_X')]` on the action; "which persona am I" only via
`PersonaResolver::reaches()`; "who has to act" only via `ResponsibilityResolver`.
Every export/download action carries `#[IsGranted]` (`ExportRoutesGatedTest`).

---

## 13. Unbounded Loads and Unscoped Jobs

**Problem:** `findAll()` or a tenant `findBy()` without a limit on the request path loads whole
tables. In an async job (after `fastcgi_finish_request()`) the Doctrine tenant filter is not armed,
so an unscoped query leaks across organisations.

**Fix:** Page in SQL (`ListQuery`, `BoundedQuery`); a small global catalogue carries
`// @bounded-load: <reason>`. Jobs take the scope from `JobTenantScope::argsForCurrentUser()` at
dispatch, call `JobTenantScope::resolve($ctx)` in `run()` and pass the tenant into every query.

**Gate 101:** `check_unbounded_loads.py` (ratchet). Gate 97 (PHPStan `TenantPinRestoreRule`) for
bare `setCurrentTenant*()`; `tests/Scheduler/ScheduledCommandsTenantIsolationTest`.

---

## 14. Legacy UI Markup, Native Dialogs, Inline JavaScript

**Problem:** Bootstrap `btn btn-*`, `badge bg-*`, `alert alert-*`, Bootstrap modals, `onclick=`
handlers, `alert()` / `confirm()` / `prompt()`.

**Fix:** Aurora components (`_fa_*.html.twig` macros), Stimulus `data-action`
(`ui-actions#confirm`, `fa-modal`), `window.faConfirm` / `window.faToast` from JS. UI text
in `|trans({}, '<domain>')`, JS text via `faT()`.

**Gate:** Gate 62 (legacy markup), Gate 67 (`check_native_dialogs.py`, no native dialogs, no
inline JavaScript), Gate 44 (missing domains / hard-coded text).
