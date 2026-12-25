---
paths:
  - "src/**"
  - "config/security.yaml"
  - "tests/Security/**"
  - "templates/**"
---

## Security Checklist

- [ ] Entity has `tenant_id` for tenant isolation, and every new record gets
      `setTenant()` — the TenantFilter hides tenant-less rows from their own
      organisation. Rows meant for all organisations need
      `SharedTenantRowsInterface` plus a voter that keeps them read-only for
      tenant admins (Gate 72, PHPStan rule `TenantlessRowRule`; at run time
      `EventListener\TenantlessInsertGuard` fails the flush in tests and logs elsewhere when a
      request of an organisation saves a tenant-owned row without tenant — factories and `clone` included).
- [ ] CSRF token validated for every state-changing action (forms and
      fetch()/JSON endpoints): `#[IsCsrfTokenValid('id')]`, for fetch() with
      `tokenKey: 'X-CSRF-Token', tokenSource: IsCsrfTokenValid::SOURCE_HEADER`
      and the token rendered into a `data-*-csrf-token-value` attribute.
      List-view bulk actions use the shared `bulk_action` token
      (`BulkActionTrait::isBulkCsrfTokenValid()`); bulk deletes go through
      `BulkActionTrait::handleBulkDelete()` + `BulkDeleteService` (CSRF, tenant,
      voter, one `logBulk()` batch). Gate 65
      (PHPStan rule `CsrfStateChangingActionRule`) fails on unprotected
      POST/PUT/PATCH/DELETE actions and on GET actions that flush (`// @get-write-ok: <reason>`); genuinely non-state-changing ones carry
      `// @csrf-exempt: <reason>`. Per-entity ids need an Expression —
      `new Expression('"x_delete_" ~ args["entity"].getId()')`; a literal
      `'x_delete_{id}'` is never interpolated and always fails (Gate 65 flags
      it as `gate65.literalId`). A failed attribute check answers 403
      (`ReauthEntryPoint`), not a redirect to /login.
- [ ] User choice fields use `OwnerUserType` (users of the record's
      organisation; never `EntityType` + `User::class`), and owner/assignee
      User/Person FKs carry `#[SameTenantOwner]` — the TenantFilter skips `User`.
- [ ] Input validated by form constraints (`#[Assert\…]` / FormType); no `|raw` on user
      content — Twig auto-escaping is the XSS defence, Doctrine parameter binding the SQL one.
      Outbound URLs a user can set carry `#[NoInternalIp]` (SSRF) and are fetched only through
      `App\Http\UserUrlHttpClient` (no private addresses after DNS, no redirects; `->guzzle()` for OAuth
      libraries) — `OutboundUserUrlClientTest` rejects any other raw HTTP client in `src/`.
- [ ] Links that leave the session (mail, supplier questionnaire, Trust Center, QR labels) come from
      `App\Http\PublicUrlGenerator` (DEFAULT_URI, never the Host header; `SYMFONY_TRUSTED_HOSTS` rejects others) —
      `PublicLinksFromDefaultUriTest` finds every absolute URL in `src/`. Logout sends `Clear-Site-Data`; `public/sw.js`
      caches only fixed build files, never pages/`.json`/API (`tests/js/service_worker.test.js`). Webhooks only signed.
      Every export/download action carries `#[IsGranted]` (`ExportRoutesGatedTest`).
- [ ] A file path stored on a record (logo, avatar, audit-freeze PDF, document) is data: turn it into a file only
      via `App\Service\Upload\StoredFilePath` (public uploads, fixed folders) or `ProtectedUploads` (evidence) —
      never `$dir . '/' . $entity->getXPath()`. A new path column goes into `StoredFilePath::FIELDS` (restore checks
      it) or `NOT_FILE_PATHS` (Gate 94, `tests/Security/StoredFilePathContractTest`).
- [ ] A record that is evidence as a whole (decision, snapshot, acknowledgement, approval run, log) carries
      `#[EvidenceRecord]`; a field a step stamps carries `#[ApiReadOnlyEvidence]`. An organisation restore then
      neither takes nor clears them, the lifecycle status keeps its live value too (`Restore\RestoreEvidencePolicy`,
      S26 — `tests/Security/RestoreEvidenceContractTest` finds evidence-named fields/classes without one).
- [ ] Uploaded workbooks are opened only via `App\Service\Import\SafeSpreadsheetReader` (fixed reader type, zip
      limits, read filter) — never `IOFactory::createReaderForFile()`/`load()` (`SpreadsheetUploadReaderTest`).
- [ ] File uploads checked via `FileUploadSecurityService`; evidence files (documents, versions, training
      materials) stored and read only via `App\Service\Upload\ProtectedUploads` (`var/uploads`, never `public/`),
      served by a voter-checked download action (`EvidenceOutsideWebRootTest`). Setup wizard after completion and
      instance-wide catalogue deletes: `ROLE_SUPER_ADMIN` only (`SetupAccessChecker::ACCESS`, `ADMIN_GLOBAL_OP`).
- [ ] Record text is never output as HTML (Gate 92: `check_raw_output.py` for Twig, PHPStan rule `MarkupOutputRule` for PHP): components escape their text slots;
      pass HTML only as Markup — a `{% set x %}…{% endset %}` capture, macro output, or a reviewed translation
      `'key'|trans|fa_html` (trans parameters `|e`). JSON into pages/scripts via `|fa_json`, never
      `json_encode|raw`. Any other `|raw` needs a reason in `scripts/quality/baselines/raw_output_allowlist.txt`;
      `new Markup()` in PHP needs `// @markup-safe: <reason>`. Word documents only from
      `Export\DocxDocumentFactory::create()` (output escaping on). JS builds HTML with `escapeHtml()`/`safeUrl()`
      from `assets/js/fa-escape.js`, never innerHTML with server text.
- [ ] Spreadsheet/CSV cells with record text go through `CsvSanitizer::sanitize()`
      (formula injection); flash messages are plain text, escaped where rendered.
      Flashes render once, in `base.html.twig`, through `|fa_flash`: a bare key
      (`addFlash('success', 'tenant.flash.created')`) is translated from the domain
      named by its first segment, then `messages`, then any domain — the key must
      exist in DE + EN. Pages do not render `app.flashes` again (base consumed them).
- [ ] A route reachable without login (access_control `PUBLIC_ACCESS` or no rule, no role in `#[IsGranted]`) is
      listed with its guard in `tests/Security/PublicRoutesInventoryTest` and throttled per IP
      (`PublicPathRateLimitSubscriber::PATTERNS`, or its own throttle); a `PUBLIC_ACCESS` rule must match a real
      route (SecurityController routes carry the locale prefix). PDFs only via `App\Service\Pdf\PdfRenderer`
      (no remote, no PHP/JS, chroot `public/`; `DompdfOptionsContractTest`). Logo/avatar uploads use
      `FileUploadSecurityService::validateImage()` (S25).
- [ ] Dates from request input go through `App\Util\InputDate::parse()` / `::ymd()`
      (`new DateTime($userInput)` throws → 500 on `?date_from=x`).
- [ ] `ROLE_AUDITOR` / `ROLE_GROUP_CISO` / `ROLE_KONZERN_AUDITOR` are read-only — a
      state-changing action needs at least `ROLE_MANAGER`. `ReadOnlyRoleSubscriber` enforces it
      centrally (writes and create/edit/clone forms → 403 for reviewer roles without MANAGER);
      an action built for reviewers names the reviewer role in its `#[IsGranted]`, or its route
      prefix goes on the subscriber's allow list (audit work, comments, profile, decisions, exports).
- [ ] The second factor lives only in `App\Security\Mfa\MfaSessionState` (one state per login, bound to the
      person's id; `MfaLoginListener` starts it on every login of the web firewall, the enforcer fails closed).
      A method that puts a token into the token storage (or `_security_<firewall>` into the session) by hand calls
      `MfaSessionState::begin()` in the same method; only the `main` firewall logs people in; remember-me
      cookies come only after the code (Gate 91, PHPStan rule `MfaLoginStateRule` + `tests/Security/Mfa/MfaLoginPathsTest` — a new authenticator
      needs its MFA decision there).
- [ ] SSO claims are checked only by `App\Service\Sso\SsoClaimPolicy` (OIDC issuer/`exp`/audience/`nonce`,
      UserInfo never changes `sub`, Azure `tid` from `AZURE_TENANT_ID`/`AZURE_ALLOWED_TENANT_IDS`, link by e-mail only
      verified and opt-in); SAML responses only via `SamlMessageGuard` (own request id, assertion once), SAML URLs from
      `DEFAULT_URI`. A new SSO authenticator needs its entry in `tests/Security/Sso/SsoClaimContractTest` and in `SsoClaimPolicyRule::CLAIM_CHECKS` (Gate 93,
      PHPStan; finds every authenticator class by type).
- [ ] Rate limits key on the user (or token) where one exists, not on the client IP;
      login brute force is the firewall's `login_throttling`, not a controller limiter.
- [ ] A record about a person as a whole (`#[PersonalDataResource]` without field list: DSR, breach) is read only by
      managers (DPO inherits) and the responsible: show carries `#[IsGranted(PersonalDataRecordVoter::VIEW, subject: 'x')]`,
      lists/dashboard/search filter via `Security\PersonalDataVisibility::readable()` (Gate 104, PHPStan `PersonalDataReadRule`); approval chains
      via `WorkflowInstanceVoter::VIEW`. Quick-Fix writes (migrations, reconcile, repairs) only for the super admin or the
      installer token (`QuickFixGuard::mayRunPrivileged()`, S33).
- [ ] Privacy exports (VVT, DSFA, breach, DSR, consent) carry
      `#[IsGranted(new Expression(PrivacyExportAccess::RULE))]`; evidence fields (`#[ApiReadOnlyEvidence]`) are kept on
      import updates (`EvidenceFieldFilter::forUpdate()`).
- [ ] Deletion (S29, Gate 100): a record in an end state (`end_state: true` on the place in
      `config/workflows/<entity>.yaml`) is archived, never deleted; a record evidence points at (owning to-one of an
      evidence class) is refused with a reason. `Lifecycle\DeletionPolicy::refusal()` is the one rule — UI, bulk, REST,
      MCP and data repair ask it, `EventListener\DeletionGuard` enforces it on flush for every logged-in request.
      Evidence children use RESTRICT, never CASCADE / `orphanRemoval`. A person is erased only via
      `User\UserErasure` (anonymised, evidence keeps its author; only `PERSONAL_SETTINGS` cascade). Retention never
      goes below `RetentionEnforcementService::MIN_RETENTION_DAYS`. Duplicates are reported, never merged. Comments
      are deleted only by an admin with a reason (`Comment\CommentDeletion`). `tests/Lifecycle/EndStateDeletionContractTest`,
      `tests/Service/User/UserErasureTest`.
- [ ] Sensitive data excluded from audit logs
- [ ] Non-UI paths (REST, MCP, restore, exports, jobs) are covered by contract tests that discover every
      resource/tool themselves (`tests/Contract/`, list in `docs/security/NON_UI_CONTRACTS.md`); a route that reads
      a job id carries `#[IsGranted(AsyncJobVoter::ACCESS, subject: 'id')]` (Gate 90).
- [ ] Bulk operations use `AuditLogger::logBulk()` (1 batch-entry +
      N per-entity-entries, returns UUIDv4 batch_id) — never bypass
      Doctrine lifecycle via raw `executeStatement()` without explicit
      audit-call. Required by ISO 27001 Clause 7.5.3.
