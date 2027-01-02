# 05 — Test Runbook

## Overview

The test suite uses PHPUnit 13 with `#[Test]` attributes. Two base classes:

| Base Class | When to use |
|---|---|
| `WebTestCase` | HTTP-layer tests (controller, form submission, redirects) |
| `KernelTestCase` | Service tests (inject and call services directly) |

The `APP_ENV=test` environment is configured in `phpunit.dist.xml` (`failOnWarning` and `failOnNotice` are on).
One-time local setup (CLAUDE.md, "Essential Commands") — without it
many controller tests fail with a misleading "Response is successful" error:

1. `.env.test.local` with real DB credentials (`.env.local` is ignored in the test env); the
   database name carries the `_test` suffix PHPUnit appends.
2. `cp config/active_modules.yaml.dist config/active_modules.yaml` — with modules missing,
   module-gated pages redirect to `/dashboard`. Diff your copy against `.dist` when many tests fail.
3. `config/setup_complete.lock` must exist, or the setup wizard intercepts requests.
4. Build the schema like CI does: `php bin/console doctrine:schema:create --env=test`.

In a Claude cloud thread (PHP 8.3, GitHub only over git) use the helpers instead:
`python3 scripts/setup/cloud_vendor.py`, then `bash scripts/setup/cloud_phpunit.sh` and
`export PATH=/opt/cloudphp/wrap:$PATH` (PHP 8.5 + Postgres; CI stays the reference).
PHPStan there: `vendor/bin/phpstan analyse -c phpstan.cloud.neon --memory-limit=2G --no-progress`.
Details: `scripts/README.md`, "Cloud-Threads".

---

## Running the Full Suite

```bash
php bin/phpunit
```

The suite is large (thousands of tests) and slow locally; CI runs it in 4 shards. On
memory-constrained environments it may hang or OOM — use the targeted subsets below. Run the
full suite only at the end of a feature; CI runs it anyway.

Coverage is measured weekly (scheduled CI run) and warn-only. Warning threshold: 40%. Target: 60%.

```bash
# With coverage report (HTML output in var/coverage/html/)
php bin/phpunit --coverage-html var/coverage/html
```

---

## Targeted Subsets (Use These During Feature Work)

**Agent work rule:** run only the tests that cover the changed code. Reserve
the full suite for end-of-feature validation.

### By directory (fastest)

```bash
# Service tests only
php bin/phpunit tests/Service/

# Controller tests only
php bin/phpunit tests/Controller/

# Entity tests (constraints, lifecycle)
php bin/phpunit tests/Entity/

# Lifecycle state machine tests
php bin/phpunit tests/Lifecycle/

# Repository tests (DQL + tenant isolation)
php bin/phpunit tests/Repository/

# Workflow engine tests
php bin/phpunit tests/Workflow/

# Security voter tests
php bin/phpunit tests/Security/

# Translation completeness
php bin/phpunit tests/Translation/

# Quality gate PHP tests
php bin/phpunit tests/Quality/

# Contract tests that discover every resource/route themselves
php bin/phpunit tests/Contract/
```

### By file (targeted debugging)

```bash
php bin/phpunit tests/Service/RiskServiceTest.php
php bin/phpunit tests/Controller/ComplianceControllerTest.php
php bin/phpunit tests/Lifecycle/AssetWorkflowTest.php
```

### By PHPUnit filter (single test method)

```bash
php bin/phpunit tests/Service/RiskServiceTest.php --filter <methodName>
```

---

## Test Sub-Directories at a Glance

| Directory | What it covers |
|---|---|
| `tests/AlvaHint/` | Alva hint rule evaluation |
| `tests/Command/` | Console command output and side effects |
| `tests/Controller/` | HTTP responses, redirects, CSRF, RBAC |
| `tests/E2e/` | PHP-side E2E journeys (Playwright specs: `tests/E2e/specs/`, Konfiguration `tests/E2e/fixtures/playwright.config.ts`) |
| `tests/Entity/` | Doctrine mapping, constraint validation |
| `tests/Enum/` | PHP enum cases and conversion methods |
| `tests/EventListener/` | Doctrine event listener behaviour |
| `tests/EventSubscriber/` | Symfony event subscriber behaviour |
| `tests/Fixtures/` | Fixture loaders used by multiple test classes |
| `tests/Form/` | FormType field rendering, validation |
| `tests/Functional/` | Multi-step functional flows (e.g. wizard) |
| `tests/Integration/` | Cross-service integration scenarios |
| `tests/Lifecycle/` | State machine transitions, guards, audit |
| `tests/Listener/` | Event listener tests |
| `tests/MessageHandler/` | Messenger handler tests |
| `tests/Migration/` | Migration idempotency smoke tests |
| `tests/PHPStan/` | Custom PHPStan rule self-tests |
| `tests/Quality/` | PHP-side quality gate assertions |
| `tests/Repository/` | DQL correctness, tenant scoping |
| `tests/Risk/` | Risk scoring value-object tests |
| `tests/Security/` | Voter and authenticator tests |
| `tests/Service/` | Service unit and integration tests |
| `tests/System/` | Full system smoke tests |
| `tests/Template/` | Twig extension tests |
| `tests/Translation/` | Missing-key detection, domain correctness |
| `tests/Twig/` | Twig extension function tests |
| `tests/Validator/` | Custom validation constraint tests |
| `tests/Workflow/` | Regulatory workflow engine tests |
| `tests/Contract/`, `tests/Api/`, `tests/Mcp/` | Non-UI paths (REST, MCP, jobs, restore), see `docs/security/NON_UI_CONTRACTS.md` |
| `tests/js/` | vitest (`npm run test:js`) |

Full list: `ls -d tests/*/`.

---

## Fixtures

Test fixtures are loaded through `tests/Fixtures/`. Fixture classes create
minimal data sets that satisfy FK constraints. To keep tests isolated:

- Each test class creates its own fixtures via `setUp()` teardown via
  `tearDown()` or transaction rollback.
- Use `DatabaseTestService` (injectable) for controlled DB setup in
  `KernelTestCase` tests.

For controller tests requiring an authenticated user, log in with `$client->loginUser($user)`
(see `tests/Controller/RiskControllerTest.php`). A CSRF token needs an active session: do a GET
first, then submit the form from the crawler (`$crawler->selectButton(...)->form()`) so the real
token is posted. Skipping the GET step fails CSRF validation with 403.

---

## Playwright E2E Screenshots

The project uses Playwright with a YAML-driven persona configuration to
generate screenshots for all persona/theme combinations.

```bash
# Install Playwright (once)
npm install

# Run screenshot capture (requires a running app on localhost:8000)
npm run screenshots

# Browser E2E specs (tests/E2e/specs/, config tests/E2e/fixtures/playwright.config.ts)
npm run e2e
```

Screenshots are written to `var/screenshots/<persona>/<theme>/`.

The persona definitions live in `scripts/screenshots/personas.yaml`. User
accounts are created by `php bin/console app:create-screenshot-user`.

These screenshots serve two purposes:
1. Visual regression reference for design-system changes
2. User documentation illustrations

---

## Writing New Tests

### Service test template

```php
namespace App\Tests\Service;

use App\Service\MyService;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use PHPUnit\Framework\Attributes\Test;

class MyServiceTest extends KernelTestCase
{
    private MyService $service;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->service = static::getContainer()->get(MyService::class);
    }

    #[Test]
    public function itDoesSomethingExpected(): void
    {
        // arrange
        // act
        // assert
    }
}
```

### Controller test pattern

```php
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use PHPUnit\Framework\Attributes\Test;

class MyControllerTest extends WebTestCase
{
    #[Test]
    public function pageIsAccessibleToManager(): void
    {
        $client = static::createClient();
        // ... login, request, assert
    }
}
```

---

## CI Integration

The full suite runs via `.github/workflows/ci.yml` in 4 PHPUnit shards (`scripts/ci/phpunit_shard.py`),
plus the vitest job (`npm run test:js`), the Code Quality job (gates and PHPStan) and the migration
jobs. A PR that only touches `docs/**` or top-level `*.md` runs only the tier-0 gates. The CI
database is MariaDB 11, built with `doctrine:schema:create`, not by migrations. Local runs on
another database may differ in raw SQL; CI is the reference.

Rules for proving a test: CLAUDE.md, "Fünf Fragen" question 4 (break the protected property
on purpose; the test must turn red).
