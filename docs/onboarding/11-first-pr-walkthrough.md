# First PR Walkthrough — Ship a Change on Day 1

This guide walks you through contributing a real, mergeable change from zero to open PR.
The example task is: **fix a missing German translation key** — a common, safe, and
self-contained contribution that touches translation files and requires no database migration.
By the tiers in CLAUDE.md ("Pflichtprogramm je PR") translations are **tier 1**.

---

## Prerequisites

- Local environment running (see [01-environment-setup.md](01-environment-setup.md)); for tests also the
  setup notes in [05-test-runbook.md](05-test-runbook.md)
- Git configured with your name and email (`git config --global user.name/user.email`)
- GitHub account with fork/PR access to the repository

---

## Step 1: Fork and Clone

If you are an external contributor (not a direct collaborator):

```bash
# Fork via GitHub UI first, then:
git clone https://github.com/<your-username>/Little-ISMS-Helper.git
cd Little-ISMS-Helper
git remote add upstream https://github.com/moag1000/Little-ISMS-Helper.git
git fetch upstream
```

If you are a collaborator with direct push access:

```bash
git clone https://github.com/moag1000/Little-ISMS-Helper.git
cd Little-ISMS-Helper
```

---

## Step 2: Create a Feature Branch

Always branch from an up-to-date `main`:

```bash
git checkout main
git pull upstream main   # or: git pull origin main for collaborators
git checkout -b fix/missing-translation-my-key
```

Branch naming convention:
- `fix/…` — bug fixes, missing translations, broken links
- `feat/…` — new features
- `chore/…` — maintenance, dependency bumps, CI changes
- `docs/…` — documentation only
- `refactor/…` — code restructure without behaviour change

---

## Step 3: Find the Missing Translation (Worked Example)

### 3a. Identify the key

Symfony's debug:translation command shows all missing keys:

```bash
php bin/console debug:translation de --only-missing
```

You will see output like:
```
+----------+----------------------------+-------------+--------------------+
| State    | Domain                     | Id          | Message Preview    |
+----------+----------------------------+-------------+--------------------+
| missing  | risk                       | risk.foo.bar| n/a                |
+----------+----------------------------+-------------+--------------------+
```

Alternatively, the quality script finds hardcoded strings and missing domain params:

```bash
python3 scripts/quality/check_translation_issues.py
```

### 3b. Locate the translation files

Translation files live in `translations/` named `<domain>.<locale>.yaml`:

```bash
ls translations/risk.*.yaml
# translations/risk.de.yaml
# translations/risk.en.yaml
```

### 3c. Find where the key is used in a template

```bash
grep -r "risk.foo.bar" templates/
# templates/risk/index.html.twig:   {{ 'risk.foo.bar'|trans({}, 'risk') }}
```

### 3d. Look at the context and write a good translation

Read the surrounding template code to understand what the string means.

Open `translations/risk.de.yaml`. The file's top-level key is the domain name (`risk:`); the key
`risk.foo.bar` is nested below it:

```yaml
risk:
  # existing keys above...
  foo:
    bar: 'Risiko-Foo-Bar'   # <-- add this
```

Open `translations/risk.en.yaml` and add the same key with the English text. Both files must
carry the key. No duplicate YAML keys (Gate 63). Inserting a line shifts line-based baselines, so
re-run the gates and regenerate a baseline only if a gate names it.

**Rules for good translation keys:**
- German is the primary language — German string must be clear and formal (ISO/BSI style)
- English should mirror the German semantic exactly
- Key hierarchy should match the template's semantic context
- Never use placeholder strings like "TODO" or "fix me"

### 3e. Verify the fix

```bash
php bin/console debug:translation de --only-missing 2>&1 | grep "risk.foo.bar"
# Should show nothing (key is now present)

php bin/console debug:translation en --only-missing 2>&1 | grep "risk.foo.bar"
# Same check for English
```

---

## Step 4: Run the Relevant Tests

Do not run the full test suite for a translation change; CI runs it. Run the gates of the tier
and targeted tests:

```bash
python3 scripts/quality/run_gates.py --tier 1

# If you changed a template
php bin/console lint:twig templates/

# The test of the page that shows the key
php bin/phpunit tests/Controller/RiskControllerTest.php
```

---

## Step 5: Commit with Conventional Commits

```bash
git add translations/risk.de.yaml translations/risk.en.yaml
git commit -m "fix(translations): add missing risk.foo.bar key in risk domain (DE/EN)"
```

**Conventional commit format:** `<type>(<scope>): <description>`

| Type | When to use |
|---|---|
| `feat` | New feature visible to users |
| `fix` | Bug fix (including missing translations) |
| `chore` | Maintenance, deps, CI |
| `docs` | Documentation only |
| `refactor` | Code restructure, no behaviour change |
| `test` | Tests only |
| `perf`, `build`, `revert` | See [08-release-cadence.md](08-release-cadence.md) for CHANGELOG effect |
| `style` | Formatting, whitespace (no logic change) |

Scope is optional but helpful — use the affected area (`risk`, `assets`, `admin`, `ci`, etc.).

**What reviewers look for in commits:**
- One logical change per commit (not a mix of feature + formatting + translation)
- Commit message explains *why*, not just *what* (for non-obvious changes)
- No `WIP`, `tmp`, `fix`, `asdf` commit messages

---

## Step 6: Run Pre-Push CI Gates

Before pushing (CLAUDE.md, "Vor jedem Push"):

```bash
# PHP syntax of changed files
php -l path/to/ChangedFile.php

# Container wiring and templates (when touched)
php bin/console lint:container
php bin/console lint:twig templates/

# The gate programme of your tier (one command)
python3 scripts/quality/run_gates.py --tier 1
```

For tier 2 and above also `vendor/bin/phpstan analyse` and targeted tests; tier 3 adds the five
questions in the PR text. The full suite runs in CI. See [06-quality-gates.md](06-quality-gates.md).

---

## Step 7: Open the Pull Request

Push your branch:

```bash
git push origin fix/missing-translation-my-key
```

Then open a PR on GitHub. Use the PR template (`.github/PULL_REQUEST_TEMPLATE.md`).
See [10-pr-template-guide.md](10-pr-template-guide.md) for how to fill it in.

**Checklist before submitting:**
- [ ] Branch is up-to-date with `main` (external contributors: `git rebase upstream/main`, see CONTRIBUTING.md)
- [ ] `python3 scripts/quality/run_gates.py --tier N` passes for your tier
- [ ] Targeted tests pass; `php bin/console lint:twig templates/` passes if templates changed
- [ ] Operator-relevant change noted in `UPGRADE.md`
- [ ] Commit messages follow Conventional Commits
- [ ] PR description explains the *why* (even for small fixes)
- [ ] No debug output, no commented-out code left in

---

## Step 8: Respond to Review

A reviewer may:
- **Approve immediately** for straightforward fixes
- **Request changes** — address each comment, then push a new commit (don't force-push unless asked)
- **Ask questions** — answer in the PR thread, not in the code

After approval the PR is squash-merged and the branch deleted. Re-run only failed CI jobs.

---

## Where to Get Help

- **GitHub Issues** — search for existing issues before opening a new one
- **PR comments** — questions in your PR are visible to all contributors
- **CLAUDE.md** — the authoritative guide for this codebase (checked into repo root); `CONTRIBUTING.md` for the contributor flow
- **docs/onboarding/** — the full onboarding series (this file is part of it)

For regulatory/compliance questions (ISO 27001 clause interpretation, NIS2 implementation
guidance), see [docs/onboarding/07-personas-and-skills.md](07-personas-and-skills.md) — the
project includes persona-specific skills for ISMS, BSI, DORA, and DPO contexts.

---

## Good First Issues

Look for issues labelled `good first issue` on GitHub (if the label is in use). Typical candidates:
- Missing translation keys (DE or EN)
- Broken links in documentation
- Accessibility improvements (missing `aria-label`, incorrect heading hierarchy)
- Typos in UI strings
- Minor template improvements

Issues labelled `needs-maintainer` or `architecture` require familiarity with the codebase
and are not suitable as first contributions.

---

## Day 1 Checklist Summary

```bash
git checkout -b fix/my-fix
# ... make change ...
python3 scripts/quality/run_gates.py --tier 1
php bin/console lint:twig templates/   # if templates changed
git add <files>
git commit -m "fix(scope): description"
git push origin fix/my-fix
# Open PR on GitHub
```

That's it. Welcome to the project.
