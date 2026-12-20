# 10 — PR Template Guide

Full contributor guidelines are in [CONTRIBUTING.md](../../CONTRIBUTING.md).
This document summarises the PR-specific conventions and house rules
that are not immediately obvious from the template.

---

## PR Title

Follow the same Conventional Commits format as commit messages:

```
feat(risk): add automatic risk recalculation on asset change
fix(audit): correct date filtering in audit list
docs(onboarding): add co-maintainer guide
refactor(lifecycle): extract LifecycleConfigResolver
```

Keep titles under 72 characters. The title drives the CHANGELOG entry for
`feat:` and `fix:` types.

---

## Expected PR Description Sections

The template is `.github/PULL_REQUEST_TEMPLATE.md`; GitHub fills it in. Its sections:
Summary, Type of change, How tested, Compliance / Security checklist, CHANGELOG, Related.

What to add beyond the template, by tier (CLAUDE.md, "Pflichtprogramm je PR" is authoritative):

- **Tier 0 (docs only)**: `python3 scripts/quality/run_gates.py --tier 0`; `lint:twig` if a template was touched.
- **Tier 1 (UI)**: `--tier 1`, `php bin/console lint:twig templates/`, vitest (`npm run test:js`), targeted tests.
- **Tier 2 (code without rights or writes)**: `--tier 2`, `vendor/bin/phpstan analyse`, targeted PHPUnit,
  and answers to the Five Questions 3-5 in the PR text.
- **Tier 3 (write paths, rights, tenants, lifecycle, migration, restore, import, REST/MCP, jobs, auth, workflows)**:
  `--tier 3`, all five questions answered in two sentences each, a mutation counter-test (fixture or a line in
  `scripts/README.md`), `main` merged in, open PRs checked for shared files.

Before every push: `php -l` on changed files, `php bin/console lint:container`, and
`lint:twig templates/` if templates changed. If you changed what an operator must do on update
(env variable, web-server rule, data-moving migration, re-login, breaking API/MCP change, role
rights), add it to the next release section of `UPGRADE.md`. For migrations state whether
`isTransactional(): false` is set for DDL. If a god-class baseline moved, say why (it may only shrink).

---

## Conventional Commits Enforcement

Commit types and their CHANGELOG visibility:

| Type | Version bump | CHANGELOG section | Visible to users |
|---|---|---|---|
| `feat:` | minor | "Added" | Yes |
| `fix:` | patch | "Fixed" | Yes |
| `feat!:` / `BREAKING CHANGE:` | major | by type | Yes |
| `perf:` | none | "Performance" | Yes |
| `refactor:` | none | "Changed" | Yes |
| `revert:` | none | "Reverted" | Yes |
| `docs:` | none | "Documentation" | Yes |
| `build:` | none | "Build" | Yes |
| `test:` | none | hidden | No |
| `chore:` | none | hidden | No |
| `ci:` | none | hidden | No |
| `style:` | none | hidden | No |

Source: `release-please-config.json` (`changelog-sections`). CHANGELOG.md is not edited by hand.

Use `feat:` only for genuinely user-visible additions. Use `fix:` only for
actual bug corrections. Misusing these types inflates version numbers
artificially.

---

## AI Assistance Co-Authorship

When a PR was partially or fully generated with AI assistance, add a
`Co-Authored-By` trailer to the squash commit message:

```
feat(bcm): add BCM officer persona dashboard

Co-Authored-By: <assistant name and model> <noreply@anthropic.com>
```

The tool in use adds its own attribution lines to commit messages and PR bodies; keep them.

---

## House Rules

### No Competitor Product Names

Do not name competing ISMS tools, GRC platforms, or ISMS-adjacent SaaS
products in source code, comments, documentation, or CHANGELOG entries.
Referencing standards and frameworks (ISO, BSI, NIST, NIS2, DORA) is fine.

Gate 7: `check_no_competitor_names.sh` (tier 0) — direct fail.

### No WIP Commits in PRs

Keep the history of the PR clean before requesting review (the PR is squash-merged, but
reviewers read the commits). Each commit should build on its own.

### One Logical Change Per PR

Split large features into reviewable units:
- Entity + migration (one PR)
- Service + tests (one PR)
- Controller + templates (one PR)

This is a guideline, not a hard rule — use judgement for tightly coupled
changes.

### Keep Up With `main`

For a tier-3 PR, merge `main` into your branch before the final push and check open PRs for shared
files (CLAUDE.md, "Pflichtprogramm je PR"). Long-lived feature branches: update early. The PR is
squash-merged into `main`, so branch history does not reach `main`.

### Merging

Own PRs are squash-merged by the author once CI is fully green for the exact head SHA (there is
no branch protection, so check it yourself). After a failure re-run only the failed jobs; do not
restart CI without a reason. Without a second review unless the PR touches:
- Security voters or authentication
- Multi-tenant isolation logic
- Database migrations with destructive DDL

Those categories require at least one explicit maintainer approval.

---

## Cross-Links

- Full contributing guide: [CONTRIBUTING.md](../../CONTRIBUTING.md)
- Release cadence: [docs/onboarding/08-release-cadence.md](08-release-cadence.md)
- Quality gates: [docs/onboarding/06-quality-gates.md](06-quality-gates.md)
- Anti-patterns: [docs/onboarding/09-anti-patterns.md](09-anti-patterns.md)
- Module gating guide: [docs/MODULE_GATING_GUIDE.md](../MODULE_GATING_GUIDE.md)
