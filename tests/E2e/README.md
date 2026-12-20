# Browser E2E Test Suite (Playwright)

Functional happy-path browser tests for Little ISMS Helper (Playwright, config in
`playwright.config.ts`).

## Layout

```
tests/E2e/
├── fixtures/          # auth.ts (loginAs), data.ts (unique names), i18n.ts
├── page-objects/      # AssetPage, RiskPage, IncidentPage, DataBreachPage
├── specs/             # numbered golden-path specs (01-login ... 17-policy-wizard-step),
│                      # a11y-axe, route-smoke, scenarios-smoke
├── coverage/          # persona-routes.yaml + scenarios/*.yaml (see docs/BROWSER_COVERAGE.md)
├── tsconfig.json      # TypeScript options scoped to e2e
└── README.md          # you are here
```

`npm run e2e:list` lists every test. The route sweep and the form scenarios are described
in [`docs/BROWSER_COVERAGE.md`](../../docs/BROWSER_COVERAGE.md); the workflow scenarios in
[`docs/testing/E2E_WORKFLOWS.md`](../../docs/testing/E2E_WORKFLOWS.md).

## Running locally

Prereqs (one-time):

```bash
npm install
npx playwright install --with-deps chromium
```

Boot the dev server + seed user, then run:

```bash
# 1. Start the Symfony server (in a separate shell or with -d)
symfony serve -d

# 2. Seed the screenshot/E2E user
php bin/console app:create-screenshot-user

# 3. Run the suite
npm run e2e

# Optional helpers
npm run e2e:headed    # show the browser
npm run e2e:debug     # open Playwright Inspector
npm run e2e:list      # list every test the suite would run (smoke)
npm run e2e:report    # open the last HTML report
```

By default `playwright.config.ts` boots `symfony serve --no-tls --port=8000` on
demand. If you already have a server running on a different port, point at it:

```bash
E2E_BASE_URL=http://127.0.0.1:9000 E2E_NO_WEBSERVER=1 npm run e2e
```

## Credentials

The suite shares the screenshot-user fixture (see
`src/Command/CreateScreenshotUserCommand.php`):

| Var               | Default                          |
|-------------------|----------------------------------|
| `E2E_USER`        | `screenshots@local.test`         |
| `E2E_PASS`        | `Screenshots-Aurora-2026!`       |
| `E2E_BASE_URL`    | `http://127.0.0.1:8000`          |
| `E2E_NO_WEBSERVER`| _unset_ — set `1` to skip boot   |

That user has `ROLE_SUPER_ADMIN`, `ROLE_ADMIN`, `ROLE_MANAGER`, `ROLE_AUDITOR`, `ROLE_USER` and `ROLE_DPO`, so the `role`
parameter on `loginAs(page, 'admin' | 'manager' | 'auditor' | ...)` is currently
advisory. When per-role isolation matters, swap to a fresh `app:create-screenshot-user
--email=...` per role.

## Persona system

The suite reuses the persona model from `scripts/screenshots/personas.yaml`:
each persona is a role-set + a list of canonical screens. For E2E tests we
borrow the same login user but assert against the role-specific UI elements
(e.g. the SoA spec uses the ISB persona's screens; the BC-Exercise spec uses
the BCM-Manager persona's screens).

If you need a role that the screenshot user does not cover (e.g. a
`ROLE_GROUP_CISO`-only flow), provision a dedicated user with
`app:create-screenshot-user --email=ciso@local.test --tenant-code=ciso-e2e` and
override the credentials in the spec via `loginAs(page, 'admin', { email,
password })`.

## Test-data lifecycle

**Today:** tests run against the shared screenshot-user
tenant. Each test creates entities with a unique-per-run suffix
(`testEntityName(...)` from `fixtures/data.ts`), so concurrent or repeated
runs do not collide on unique constraints. Stale rows accumulate; clean them
out periodically via:

```sql
DELETE FROM asset       WHERE name      LIKE 'E2E-%';
DELETE FROM risk        WHERE title     LIKE 'E2E-%';
DELETE FROM incident    WHERE title     LIKE 'E2E-%';
DELETE FROM data_breach WHERE title     LIKE 'E2E-%';
-- etc.
```

**Planned upgrade:** per-test ephemeral tenants via
`app:create-screenshot-user --tenant-code=e2e-<uuid>` + a teardown command
(no such command exists yet). See the open-questions block at the bottom of this README.

## Debugging

```bash
# Pause at the first failure and open the Inspector
npm run e2e:debug

# Re-run a single test file
npx playwright test tests/E2e/specs/02-asset-crud.spec.ts

# Re-run a single test by name
npx playwright test -g "admin can create"

# View the last HTML report (traces, screenshots, videos)
npm run e2e:report
```

Failure artefacts land in `var/playwright-results/` (per-test) and
`var/playwright-report/` (rolled-up HTML report).

## Visual regression

No snapshots are stored. All assertions are
functional (URL, DOM, text content). If we add visual regression later, use
`expect(page).toHaveScreenshot(...)` with a dedicated workflow
and a baseline branch (the noise floor of a multi-tenant app is too
high for it to live in the main e2e pipeline).

## CI

The browser suites are **not** wired into CI: there is no Playwright workflow in
`.github/workflows/`. Run them locally before a change that touches flows they cover.
The one exception is the axe accessibility spec (next section). Vitest and Stylelint
(`npm run test:js`, `npm run stylelint`) run in the "JS Unit Tests" job of `ci.yml`.

## Accessibility (axe)

`specs/a11y-axe.spec.ts` runs axe-core (WCAG 2.0/2.1/2.2 A+AA) on ten core pages and writes
`var/a11y/axe-<page>.json` plus `var/a11y/summary.json`. CI runs it only on release tags against the
Docker Compose stack (job "Docker Build & Push", step "Accessibility (axe, 10 core pages)"), report-only
(`continue-on-error`, artifact `axe-report`) until the first run is clean. Static counterpart: Gate 103 (W11).

In a cloud thread: `bash scripts/setup/cloud_phpunit.sh`, `php bin/console app:create-screenshot-user --env=test`,
`APP_ENV=test php -S 127.0.0.1:8000 -t public public/index.php`, then the spec with the preinstalled Chromium
(`launchOptions.executablePath: '/opt/pw-browsers/chromium'`, `video: 'off'` in a local config). Vendor JS is
missing there (importmap placeholders), so ARIA states set by JS may differ from CI.

## Open questions / deferred items

- [ ] Per-test tenant isolation (currently shared screenshot-user tenant — see
      "Test-data lifecycle" above).
- [ ] Cleanup teardown command for stale `E2E-%` rows.
- [ ] Visual-regression baseline (out of scope here).
- [ ] Multi-role isolation (per-role login users).
- [ ] A CI job for the golden-path specs (none exists today).
- [ ] Add specs for the missing skipped flows (SoA edit modal,
      CAPA closure, supplier-cloud-template).
