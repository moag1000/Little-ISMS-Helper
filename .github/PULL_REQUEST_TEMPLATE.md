<!--
Thanks for the contribution!

Title in Conventional-Commits style (the PR is squash-merged, the title becomes the commit):
  feat(scope): ...   fix(scope): ...   refactor(scope): ...   docs(scope): ...   ci(scope): ...
Rules: CLAUDE.md "Pflichtprogramm je PR" and "Fünf Fragen an jeden PR".
-->

## Summary

<!-- 1-3 bullets: what changes and why. -->

-
-

## Type of change

- [ ] Bug fix (non-breaking change which fixes an issue)
- [ ] New feature (non-breaking change which adds functionality)
- [ ] Refactor (no functional change)
- [ ] Breaking change (fix or feature that would change existing behaviour)
- [ ] Documentation update
- [ ] CI / tooling

## Risk tier

<!-- The path of the change decides (CLAUDE.md). In doubt, one tier higher. -->

- [ ] 0 docs, texts, comments
- [ ] 1 UI without write path (templates, CSS, Stimulus, translations)
- [ ] 2 code without rights or writes (read services, reports, tests)
- [ ] 3 write paths, rights, tenant, lifecycle, migration, restore, import, REST/MCP, jobs, auth, workflows

## How tested

<!-- Commands run, manual walkthrough, screenshots for UI changes. -->

- [ ] `python3 scripts/quality/run_gates.py --tier N` passes (N = tier above)
- [ ] `php -l` on changed PHP files; `php bin/console lint:container` clean
- [ ] `php bin/console lint:twig templates/` clean (if templates changed)
- [ ] `vendor/bin/phpstan analyse` clean (tier 2 and 3)
- [ ] Targeted PHPUnit / vitest tests pass; a new test failed without the fix
- [ ] Manual check in the browser (UI changes)

## Five questions (tier 3: all, tier 2: questions 3 to 5)

<!-- Two sentences each. A question you cannot answer is the gap. -->

1. Is there a second way (import, REST, MCP, restore, job, scheduler, generic endpoint)?
2. Does it hold under restore, a disabled module, a read-only role and a plain GET?
3. Does it have a consumer, and does a missing value fail loudly?
4. Does the test check behaviour (is it red when the protected property is broken)?
5. Is it the one existing pattern (component, resolver, writer, vocabulary, suggestion queue)?

## Security checklist

- [ ] New tenant-owned entity carries a tenant and every new record gets `setTenant()`
- [ ] CSRF checked on every state-changing action (form and fetch)
- [ ] No secrets in code, env files or fixtures
- [ ] Jobs and commands set the tenant themselves; no new `withoutTenantFilter()` without a reason in the commit message
- [ ] Audit log entry for sensitive admin actions (bulk: `AuditLogger::logBulk()`)

## Docs and release

- [ ] Affected docs updated (existing file edited, no new one)
- [ ] Anything operators must do on update is in the next section of `UPGRADE.md`
- [ ] `CHANGELOG.md` untouched (release-please writes it from the commit type)

## Related

<!-- Closes #123, refs #456 -->
