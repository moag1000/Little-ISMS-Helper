---
paths:
  - "src/**"
  - "tests/**"
---

## Coding Standards

- PSR-12, Symfony conventions — CI runs `vendor/bin/php-cs-fixer fix --dry-run --config=.php-cs-fixer.dist.php` on
  src/ + tests/; no baseline (all of src/ + tests/ is PSR-12 since F1), fix a file with `php-cs-fixer fix <file>`
- 4-space indent, max 120 char lines
- Type hints and return types required
- Commit format: `feat(scope): message` / `fix(scope): message`
- JSON/AJAX callers always get JSON, also for an uncaught `\Error`: `EventSubscriber\JsonErrorSubscriber` answers
  Accept/XHR/JSON-body requests and actions declared `: JsonResponse` (no Gate 64 any more); an action that wants its own
  error envelope still catches `\Throwable`.
- PHPStan runs at level 7 (6 since 2026-12-25, 7 since 2026-12-26). Read a JSON file or a query result into its declared
  shape (or `Param`/`Stream`/`EntityId`/`PdoQuery` from `src/Util/`, which fail loudly) instead of passing `mixed`/`false` on;
  a `list<>` doc needs `array_values()`. A new voter carries `/** @extends Voter<string, mixed> */`; a repository or
  `ClassMetadata` parameter is typed in the docblock (`EntityRepository<covariant object>`, `ClassMetadata<object>`).
  `missingType.iterableValue` and `argument.templateType` are ignored by identifier in `phpstan.dist.neon`, nothing else is baselined.
- Doctrine ORM sort directions are `\SortDirection::Ascending` / `\SortDirection::Descending`, never `'ASC'`/`'DESC'`
  strings — `orderBy()`, `addOrderBy()` and `#[ORM\OrderBy]` (doctrine/orm 3.7 deprecation, Gate 81).
- No `method_exists()` on a typed entity: call the getter. Always-false calls silently disabled features
  (Gate 83, `check_entity_method_exists.py`; it also rejects such entries in `phpstan-baseline.neon`).
- The security gates 11 (module), 65 (CSRF), 72 (tenant rows), 91 (MFA), 92 (Markup, PHP part) and 93 (SSO, code
  part) are PHPStan AST rules in `tests/PHPStan/Rule/Gate/` (T3, 2026-11): they read resolved names, not text, so a
  comment, alias or line break neither satisfies nor hides them. Exceptions live in `phpstan-gates-baseline.neon`
  (`reportUnmatched`, so a fixed one must be removed) or as a marker comment with a reason. Each rule has a fixture
  whose `// expect:` lines are its mutation table. Tests that read `security.yaml` use
  `tests/Support/ResolvedSecurityConfig` (every env incl. `when@*`, as Symfony resolves it).
- Load (S31, Gate 101 `check_unbounded_loads.py`, ratchet like Gate 25): no `findAll()` / tenant `findBy()` without
  limit / `ListPage::fromRequest()` added on the request path (controllers, deadline sources, exports, report
  services, Twig, MCP); a small global catalogue carries `// @bounded-load: <reason>`. Numbers from the request that
  size work go through `App\Util\BoundedQuery` (`int()` → 400 outside the range, `clamped()`); bulk `ids` are capped
  at 500 (`BulkIdsLimitSubscriber`), export/PDF/preview/analytics routes count per person (`HeavyRequestRateLimitSubscriber`,
  by route name). A deadline source with a date column implements `HorizonFilteredSource` (filter in SQL);
  `ObligationInbox` builds once per request (`ResetInterface`). `tests/Performance/ObligationInboxQueryBudgetTest`.
- File size is ratcheted (Gate 25, `check_god_class_size.py`): every file in `src/` has a per-kind
  LOC limit (controller 600, service 1500 / 15 ctor deps, entity 1000, repository 600, command 800,
  rest 800). Files already over it are listed in `scripts/quality/baselines/god_class_size.txt` and
  may only shrink — CI rejects a raised or added baseline entry and a stale one. When a change would
  grow such a file, extract a cohesive service/trait instead; after shrinking one, run
  `python3 scripts/quality/check_god_class_size.py --write-baseline scripts/quality/baselines/god_class_size.txt`.
  Details: `scripts/README.md` (Gate 25), ADR-0012.

## Symfony 7.4 Best Practices (Audit Apr 2026)

**Routing:** ALL routes via `#[Route]` attributes — no YAML route definitions.
**Security:** Use `#[IsGranted('ROLE_X')]` attribute, not `denyAccessUnlessGranted()`.
**CSRF:** Use `#[IsCsrfTokenValid('token_id')]` attribute (Symfony 7.1+) where possible.
**Controllers:** Constructor injection with `private readonly`. All extend `AbstractController`.
**Entities:** PHP 8 attributes (`#[ORM\Entity]`), no annotations. Typed properties. `Collection<int, T>` generics.
**Repositories:** `ServiceEntityRepository` pattern. Autowired.
**Forms:** Single-action with `handleRequest()`. Translation domain via FormType.
**Testing:** PHPUnit 13. Use `#[Test]` attribute. `WebTestCase` for HTTP, `KernelTestCase` for services.
**Templates:** FairyAurora v4 macros (`_fa_page_header`, `_fa_empty_state`, `_fa_alert`). `_breadcrumb.html.twig` for navigation. Every `|trans` call names its domain explicitly (`|trans({}, 'risk')`) — enforced by Gate 44; a file-level `trans_default_domain` is optional and never a substitute (it does not reach into `{% embed %}`, see pitfall 10b).
**Translations:** one domain per feature area, DE + EN. Check `debug:translation --only-missing` before commit. No YAML duplicate keys (Gate 63).
**PHP 8.5:** `readonly` properties, `match` expressions, `enum` types where appropriate.
