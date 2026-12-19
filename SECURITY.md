# Security Overview

The vulnerability reporting policy (supported versions, private channels, response
times, severity, scope) is [`.github/SECURITY.md`](.github/SECURITY.md). GitHub shows
that file on the "Security" tab. This file does not repeat it. Please do not open
public issues for security findings.

Little ISMS Helper is itself an ISMS tool: it stores risk registers, audit findings,
control evidence and, depending on the organisation, personal data. This page tells
reporters and operators where the security design lives and which parts people ask
about most.

## Where to read more

The implementation guide is [`docs/security/SECURITY.md`](docs/security/SECURITY.md) (OWASP
Top 10 mapping, headers, rate limits, MFA, uploads). The non-UI paths (REST, MCP, restore,
exports, jobs) and the tests that lock them are listed in
[`docs/security/NON_UI_CONTRACTS.md`](docs/security/NON_UI_CONTRACTS.md).

Points reporters most often ask about:

- **Tenant isolation.** Tenant-owned entities are filtered by the Doctrine SQL filter
  `App\Doctrine\TenantFilter` (`tenant_id = :tenant_id` on every entity with a `tenant`
  relation; `Tenant` and `User` are not filtered). `TenantContext` arms it per request; jobs
  pass the tenant explicitly (`JobTenantScope`). Record voters check the organisation again
  (`HoldingTreeAccessTrait::decideTenantScope()`). Comments re-check the target's organisation,
  module and voter (`CommentController`).
- **Read-only roles.** `ROLE_AUDITOR`, `ROLE_GROUP_CISO`, `ROLE_KONZERN_AUDITOR` cannot write
  (`ReadOnlyRoleSubscriber`). `ROLE_TOP_MGMT` (top management) is not inherited by `ROLE_ADMIN`.
- **API tokens** authenticate only on `/api` and `/mcp` (stateless, no cookie), are read-only
  except for `/mcp` tools, and are refused for deactivated users.
- **CSRF** on every state-changing action (`#[IsCsrfTokenValid]`, Gate 65, PHPStan rule `CsrfStateChangingActionRule`).
- **Audit trail.** Bulk operations write `AuditLogger::logBulk()` (one batch entry with a
  UUIDv4 `batch_id` plus one entry per record, ISO 27001 7.5.3).
- **`/quick-fix`** (operator recovery UI, `QuickFixGuard`): the status page (counts only) is open by
  default; everything that changes the database — applying migrations, schema reconcile, repairs —
  needs a logged-in `ROLE_SUPER_ADMIN` or the installer token (`var/setup-token`; the super admin finds
  the link with token under Admin > Quick Fix, S33). Optional settings in category `quick_fix`: `require_installer_token`,
  `allow_in_dev_only`, `ip_allowlist`. See [`docs/user-guide/QUICK_FIX.md`](docs/user-guide/QUICK_FIX.md).
