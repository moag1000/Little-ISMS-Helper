# Contributing to Little ISMS Helper

Thank you for contributing to Little ISMS Helper. This file is the entry point: setup, branches, commits, releases and the pull request process. The binding engineering rules (risk tiers, the five PR questions, tenant, lifecycle, security checklist, UI components) live in [`CLAUDE.md`](CLAUDE.md). This file links to it and does not repeat it.

## Table of Contents

- [Code of Conduct](#code-of-conduct)
- [Getting Started](#getting-started)
- [Development Workflow](#development-workflow)
- [Coding Standards](#coding-standards)
- [Commit Guidelines](#commit-guidelines)
- [Release Cadence](#release-cadence)
- [Pull Request Process](#pull-request-process)
- [Testing Requirements](#testing-requirements)
- [Documentation](#documentation)
- [Security](#security)

---

## Code of Conduct

### Our Pledge

We are committed to providing a welcoming and inspiring community for everyone. Please be respectful and constructive in your interactions.

### Expected Behavior

- Use welcoming and inclusive language
- Be respectful of differing viewpoints
- Accept constructive criticism gracefully
- Focus on what is best for the community
- Show empathy towards other community members

---

## Getting Started

> **First time contributing?** Start with [ONBOARDING.md](ONBOARDING.md) and the guides in `docs/onboarding/`.

### Prerequisites

- PHP 8.5+ required (CI tests run on 8.6, the version of the Docker image)
- Composer 2.x
- PostgreSQL 16+, MySQL 8.0+ or MariaDB 10.11+
- Node.js with npm (only for JS tests, Stylelint and Playwright)
- Git
- Symfony CLI (optional but recommended)

### Initial Setup

```bash
# Fork on GitHub, then:
git clone https://github.com/YOUR-USERNAME/Little-ISMS-Helper.git
cd Little-ISMS-Helper
git remote add upstream https://github.com/moag1000/Little-ISMS-Helper.git

composer install
php bin/console importmap:install
cp .env .env.local          # set DATABASE_URL in .env.local

php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console isms:load-annex-a-controls

symfony serve               # or: php -S localhost:8000 -t public/
```

A fresh instance opens the setup wizard on first request. Docker, native PHP-FPM and
shared hosting: [`docs/onboarding/01-environment-setup.md`](docs/onboarding/01-environment-setup.md).
Local test setup (test database, `active_modules.yaml`, `setup_complete.lock`): see
[Testing Requirements](#testing-requirements). Without it about 99 controller tests fail
in misleading ways.

---

## Development Workflow

### Branches

Work on a topic branch in your fork and open the pull request against `main`.
Descriptive prefixes by type of work: `feature/`, `bugfix/`, `hotfix/`, `refactor/`,
`docs/`, `test/` (for example `feature/training-certificates`). CI runs on the pull
request; feature branches are not built on push.

```bash
git fetch upstream
git rebase upstream/main
git push --force-with-lease origin feature/your-feature   # only if already pushed
```

### Pick your risk tier first

The path of your change decides how much you must run and answer. The table
(tiers 0 to 3), the five questions for the PR text and the pre-push list are in
[`CLAUDE.md`](CLAUDE.md), section "Pflichtprogramm je PR". In short:

```bash
python3 scripts/quality/run_gates.py --tier N     # N = tier of your change; --list shows the gates
```

CI runs the same runner (`.github/workflows/ci.yml`, job "Code Quality"). A pull
request that only touches `docs/**` or root `*.md` runs tier 0 only. If you are unsure,
take the higher tier. Gate details: [`scripts/README.md`](scripts/README.md) and
[`docs/onboarding/06-quality-gates.md`](docs/onboarding/06-quality-gates.md).

---

## Coding Standards

The rules are in [`CLAUDE.md`](CLAUDE.md) ("Coding Standards", "Symfony 7.4 Best Practices",
"Security Checklist", "Common Pitfalls"). What contributors trip over most:

- PSR-12, 4 spaces, max 120 characters, type hints and return types. CI runs
  `vendor/bin/php-cs-fixer fix --dry-run --diff --config=.php-cs-fixer.dist.php`
  on `src/` and `tests/`; fix a file with `vendor/bin/php-cs-fixer fix <file>`.
- Routes, security and CSRF by attribute: `#[Route]`, `#[IsGranted]`, `#[IsCsrfTokenValid]`.
  Constructor injection with `private readonly`.
- Status changes of lifecycle entities go through `LifecycleService::transition()`, never
  `setStatus()` (see "Lifecycle" in `CLAUDE.md`).
- Tenant-owned entities carry a tenant and every new record gets `setTenant()`. Jobs and
  commands set the tenant themselves (`JobTenantScope`, `TenantContext::runAs()`).
- Every `|trans` call names its domain; UI text lives in `translations/<domain>.{de,en}.yaml`,
  JS text in `ui.js.*` read with `faT()`.
- Dates in text through `|fa_date` / `|fa_datetime`; no inline `<script>` without nonce, no
  `on*=` handlers, no native `alert()`/`confirm()`.
- Doctrine sort directions are `\SortDirection::Ascending` / `Descending`, not strings.

### Twig and UI

Use the Aurora v4 components from `templates/_components/` (table of components in
`CLAUDE.md`, "Aurora v4 Components"; live preview at `/dev/design-system` in the dev
environment; component guides next to the templates, for example
`templates/_components/_CARD_GUIDE.md`). Do not write Bootstrap `btn btn-*`, `badge bg-*`
or `alert alert-*` markup or Bootstrap modals: Gate 62 fails on them. Templates that
embed macros must re-import them inside `{% embed %}` (pitfall 10 in `CLAUDE.md`).

Import macros as `{% import '_components/_fa_feature_card.html.twig' as _fa_feature_card %}`;
each component file documents its arguments in its header.

Pattern guides: [`docs/ui-patterns/README.md`](docs/ui-patterns/README.md).

### Forms

All Symfony forms render through the global Aurora form theme
`templates/form/fa_cyber_input.html.twig` (set in `config/packages/twig.yaml`).

- FormTypes set `data_class` and `translation_domain` in `configureOptions()`.
- Render with `form_start` / `form_widget` (or `form_row`) / `form_end`; `form_end` renders the CSRF field.
- Do not switch to `bootstrap_5_layout.html.twig`. To override one field, write a theme
  that `{% use "form/fa_cyber_input.html.twig" %}` (example:
  `templates/audit_finding/_audit_finding_form_theme.html.twig`).
- FormTypes with more than six fields implement `SectionMapInterface` (Gate 59).
- User choice fields use `OwnerUserType`. JSON columns use `JsonBuilderType`, never a textarea (Gate 34).
- GET filter bars may use raw `form-control` inputs; Aurora styles them.

### Module gating

Forms, routes and menu entries of an optional framework (privacy, NIS2/DORA, TISAX, ...)
must be gated by the module. Full reference: [`docs/MODULE_GATING_GUIDE.md`](docs/MODULE_GATING_GUIDE.md);
authoritative module list: `config/modules.yaml`.

```php
use App\Attribute\RequiresModule;

#[RequiresModule('privacy')]            // whole controller or single action (RequiresModuleListener)
final class MyGdprController extends AbstractController { /* ... */ }
```

- FormType: `use ModuleAwareFormTrait;` with a `private readonly ModuleConfigurationService $moduleConfiguration`
  property (exact name, the trait reads it), then `if ($this->isModuleActive('privacy')) { ... }`.
  Gate whole field groups and add the norm reference as a comment.
- Twig: `{% if is_module_active('privacy') %}`.
- Conditional sub-fields inside a gated group: `data-depends-on` (Stimulus `conditional-fields`).
- PHPStan rule `ModuleGateRule` (Gate 11) fails on framework routes and form fields without a gate.

### JavaScript and Stimulus

Stimulus controllers live in `assets/controllers/`. Gate 79 checks every `data-controller`,
action, target and value in templates against them. Reuse `fa-modal`, `ui-actions`, `bulk-actions`,
`fa-drawer`, `chart` before writing a new one. Unit tests: `npm run test:js` (vitest).

---

## Commit Guidelines

We follow [Conventional Commits](https://www.conventionalcommits.org/):

```
<type>(<scope>): <subject>

<body>

<footer>
```

Types: `feat`, `fix`, `docs`, `style`, `refactor`, `perf`, `test`, `build`, `ci`, `chore`.
Example:

```
fix(audit): correct date filtering in audit list

The audit list ignored the planned date. The DQL query now compares dates.

Fixes #456
```

- One logical change per commit.
- Reference issues (`Fixes #123`).
- Do not commit "WIP" or "temp" commits; squash them before review.
- The PR is squash-merged, so the PR title becomes the commit on `main` and
  must follow the same format.
- Do not edit `CHANGELOG.md` by hand; release-please writes it from the commit types.
  Anything operators must do on update goes into `UPGRADE.md` (next release section).

## Release Cadence

This project uses **release-please** for automated releases. The flow:

1. Conventional commits land on `main` continuously.
2. release-please opens (and keeps updating) a `chore(main): release X.Y.Z` PR
   that bumps `composer.json` + `CHANGELOG.md` from accumulated commits.
   The same workflow then refreshes the `composer.lock` content-hash on that
   branch (`composer update --lock`, no package changes) — the hash covers
   the `version` field, so without it every release PR would ship a lock file
   Composer reports as out of date.
3. **Auto-merge runs every Monday** (scheduled 07:23 UTC; GitHub does not guarantee the time and started earlier runs up to 21 hours late — start it by hand for a fixed time; a failed run comments on the release PR) via `.github/workflows/release-please-auto-merge.yml`.
   The job starts the CI pipeline on the release branch (workflow_dispatch —
   the PR's own bot-triggered runs stay "action required") and squash-merges
   only when that run is green; red, missing or still-running CI stops it.
4. Merge → tag (`vX.Y.Z`) + GitHub Release auto-created + CI/CD Pipeline
   builds + pushes Docker image (`:X.Y.Z`, `:X.Y`, `:latest`; the image tag has no `v`).

**Skip a weekly release:** add label `release-blocked` or `do-not-merge` to
the open release PR before Monday.

**Force a release outside cadence:** GitHub Actions → "Release Please
Auto-Merge" → Run workflow (workflow_dispatch). Use sparingly — defeats
the cadence-discipline purpose.

Version-bump rules driven by commit `type`:

- `fix:` → patch
- `feat:` → minor
- `feat!:` / `BREAKING CHANGE:` footer → major
- `docs:` / `chore:` / `ci:` / `test:` / `style:` → no release on their own (`chore`, `ci`, `test`, `style` are hidden in the changelog, `docs` is listed)

Hot-fixes bypass this only when a production-breaking issue is live —
otherwise let the release PR accumulate and ship on cadence.

### Dev / Pre-Release Builds

For Docker test deployments without affecting `:latest`:

- **Manual**: trigger the **Dev Release (manual)** GitHub Action with the
  desired bump (patch / minor / major). It computes the next semver,
  appends `-dev.N` (auto-incremented), tags `main` HEAD, pushes — CI builds
  Docker image with `:X.Y.Z-dev.N` + `:dev` (rolling). **Never `:latest`,
  never `:X.Y`** (semver minor floating tag).
- **Release candidate**: push a tag such as `v3.4.0-rc.1`. Never tag a stable `vX.Y.Z` by hand;
  stable releases come only from the release-please PR.

Tag-to-image mapping enforced in `.github/workflows/ci.yml`:

| Tag                | Image tags                          |
|--------------------|-------------------------------------|
| `v3.4.0`           | `:3.4.0`, `:3.4`, `:latest`         |
| `v3.4.0-dev.1`     | `:3.4.0-dev.1`, `:dev`              |
| `v3.4.0-rc.1`      | `:3.4.0-rc.1`, `:rc`                |

Production deployments stay on `:latest`. Test environments pull
`:dev` (or pin to a specific `-dev.N` tag) for QA cycles.

---

---

## Pull Request Process

### Before submitting

1. Rebase on `upstream/main`.
2. Run the checks of your tier (see [Pick your risk tier first](#pick-your-risk-tier-first)):
   `php -l` on changed files, `php bin/console lint:container`, `php bin/console lint:twig templates/`
   (if templates changed), `python3 scripts/quality/run_gates.py --tier N`, and from tier 2 on
   `vendor/bin/phpstan analyse` plus targeted PHPUnit tests. The full suite runs in CI; after a
   failure rerun only what failed.
3. Update the docs your change touches (edit the existing file; operator-relevant changes go
   into the next section of `UPGRADE.md`).
4. Test the change in the browser, with the roles that matter.

### Opening the pull request

Push to your fork and open a pull request against `main`. The PR text follows
[`.github/PULL_REQUEST_TEMPLATE.md`](.github/PULL_REQUEST_TEMPLATE.md). The title uses the
commit format (`feat(risk): add automatic risk recalculation`). Tier 3 changes answer all
five questions of `CLAUDE.md` in the PR text, tier 2 questions 3 to 5.

### Review

1. A maintainer reviews and approves.
2. CI must be green (workflow "CI/CD Pipeline"); rerun only failed jobs.
3. Address review comments, keep the branch rebased.
4. The PR is squash-merged.

---

## Testing Requirements

All new behaviour needs PHPUnit tests (`tests/`, PHPUnit 13, `#[Test]` attribute, `WebTestCase`
for HTTP, `KernelTestCase` for services). A test only counts as proof once it failed without the
fix: revert the fix, see it fail, restore the fix.

```bash
php bin/phpunit                                      # full suite (CI runs it sharded)
php bin/phpunit tests/Risk/RiskMatrixThresholdsTest.php   # one file
npm ci && npm run test:js                            # Stimulus unit tests (vitest)
npm run stylelint                                    # CSS tokens
```

One-time local setup, without which many controller tests fail:

1. `.env.test.local` with real database credentials (`.env.local` is ignored in the test
   environment) and a database whose name ends in `_test`.
2. `cp config/active_modules.yaml.dist config/active_modules.yaml` (with few modules active,
   pages redirect to `/dashboard`).
3. `config/setup_complete.lock` must exist, or the setup wizard intercepts requests.

Details and troubleshooting: [`docs/onboarding/05-test-runbook.md`](docs/onboarding/05-test-runbook.md).
Browser tests (Playwright, `npm run e2e`): [`tests/E2e/README.md`](tests/E2e/README.md).

Example of a test that checks behaviour:

```php
<?php

namespace App\Tests\Risk;

use App\Risk\RiskMatrixThresholds;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RiskMatrixThresholdsTest extends TestCase
{
    protected function tearDown(): void
    {
        RiskMatrixThresholds::useProvider(null);
    }

    #[Test]
    public function theOrganisationsScaleMovesTheBands(): void
    {
        RiskMatrixThresholds::useProvider(static fn (): array => ['critical' => 16, 'high' => 9, 'medium' => 4]);

        self::assertSame('critical', RiskMatrixThresholds::classify(16));
        self::assertSame('low', RiskMatrixThresholds::classify(3));
    }
}
```

Manual check before a PR: fresh database, different roles (including a read-only role such
as `ROLE_AUDITOR`), error cases, a second browser, and a narrow viewport for UI changes.

---

## Documentation

Update the docs in the same PR when you add a feature, change behaviour, add a setting
or change an API. Edit the existing file instead of creating a new one.

- `README.md`: overview and quick start.
- `CLAUDE.md`: engineering rules (single source; other docs link to it).
- `UPGRADE.md`: what operators must do on update.
- `docs/user-guide/`, `docs/admin/`, `docs/setup/`, `docs/architecture/`, `docs/features/`: guides by audience.
- `docs/adr/` and `docs/decisions/`: decisions. Historical, add new ones, do not rewrite old ones.
- `docs/setup/API_SETUP.md`: REST API.

Write short sentences, add a code example where it helps, and add screenshots for UI changes.

---

## Security

Report vulnerabilities privately, not as issues: [`.github/SECURITY.md`](.github/SECURITY.md).
Security rules for code: "Security Checklist" in [`CLAUDE.md`](CLAUDE.md);
implementation guide: [`docs/security/SECURITY.md`](docs/security/SECURITY.md).

---

## Questions or Problems?

- **GitHub Issues** for bugs and feature requests.
- Bug reports include the Symfony and PHP version (`php bin/console about`), steps to reproduce,
  expected and actual behaviour, the full error message and a screenshot for UI problems.
- Feature requests explain the use case, the proposed behaviour and alternatives; check for an existing issue first.

## License

By contributing you agree that your contributions are licensed under the project license
(AGPL-3.0-or-later, see [`LICENSE`](LICENSE)).
