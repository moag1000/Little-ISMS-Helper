# Entra adapter: sources and how to notice a change

The adapter ([SUGGESTION_QUEUE.md](SUGGESTION_QUEUE.md), roadmap 7) reads Microsoft Graph **v1.0** only (fixed in
`GraphClient::BASE_URL`; beta is not supported for production by Microsoft, and a new major version is announced at least
24 months before the old one goes). Everything below was read on **2026-12-27** on learn.microsoft.com (the page text came
from Microsoft's documentation cache; its own date is given where the cache showed one). No real directory was available:
what the pages do not state is listed at the end.

## Pages read and what the code takes from them

| Page (learn.microsoft.com/en-us/…) | Used for | Cache date |
|---|---|---|
| `graph/api/authenticationmethodsroot-list-userregistrationdetails` | MFA registration report: application permission `AuditLog.Read.All`; `$filter` only; example fields `isAdmin`, `isMfaRegistered`, `userType`; "doesn't work for disabled users" | 2026-12-26 |
| `graph/api/authenticationmethodsroot-usersregisteredbyfeature` | **Not usable**: delegated permission only, no application permission | 2026-12-23 |
| `graph/api/resources/authenticationmethods-usage-insights-overview` | Licence: Microsoft Entra ID **P1 or P2** for the authentication methods reports | — |
| `graph/api/conditionalaccessroot-list-policies` | Policies endpoint, application permission `Policy.Read.All`, example shape | 2026-12-26 |
| `graph/api/resources/conditionalaccesspolicy` | `state`: `enabled`, `disabled`, `enabledForReportingButNotEnforced` | 2026-12-24 |
| `graph/api/resources/conditionalaccessgrantcontrols` | `builtInControls` values incl. `mfa`, `unknownFutureValue`; `operator` `AND`/`OR`; `customAuthenticationFactors`, `termsOfUse`; `authenticationStrength` is a relationship | 2026-12-24 |
| `graph/api/resources/conditionalaccessconditionset` | The conditions that narrow a policy (risk levels, platforms, locations, devices, authentication flows, `clientAppTypes`) | 2026-12-26 |
| `graph/api/resources/conditionalaccessusers`, `…applications` | `includeUsers` `All`, `excludeUsers/Groups/Roles`, `includeApplications` `All`, `excludeApplications`, `applicationFilter` | 2026-12-26 / 2026-12-24 |
| `identity/conditional-access/overview` | Licence: Microsoft Entra ID **P1** (or Microsoft 365 Business Premium) for Conditional Access | 2026-12-18 |
| `identity/authentication/concept-authentication-strengths` | The built-in "Multifactor authentication" strength equals the MFA grant control; the two cannot be combined in one policy | 2026-12-20 |
| `entra/fundamentals/security-defaults` | Security Defaults make all users register for MFA and prompt when necessary; no licence | 2026-12-26 |
| `graph/api/identitysecuritydefaultsenforcementpolicy-get` | `GET /policies/identitySecurityDefaultsEnforcementPolicy`, `isEnabled`, application permission `Policy.Read.All` | 2026-12-26 |
| `graph/api/rbacapplication-list-roleassignments` | `GET /roleManagement/directory/roleAssignments?$filter=roleDefinitionId eq '…'`, application permission `RoleManagement.Read.Directory`; active assignments only (eligible ones are another API) | 2026-12-26 |
| `entra/identity/role-based-access-control/permissions-reference` | Template id of Global Administrator `62e90394-69f5-4237-9190-012177145e10` | 2026-12-26 |
| `graph/api/user-list` | Why inactive accounts are **not** built: `signInActivity` needs `AuditLog.Read.All` **and** a P1/P2 licence, and listing users needs `User.Read.All` | 2026-12-26 |
| `entra/identity-platform/v2-oauth2-client-creds-grant-flow` | Token request (client secret, scope `https://graph.microsoft.com/.default`) | 2026-12-01 |
| `graph/paging` | `@odata.nextLink` is opaque and used as given; a page may be empty and still have a next link; default page size differs per API | 2026-11-29 |
| `graph/throttling` | HTTP 429 with `Retry-After`; without the header exponential backoff; no immediate retries | 2026-12-13 |
| `graph/versioning-and-support` | v1.0 is the production version; 24 months deprecation notice | 2026-12-20 |

## Endpoints the adapter calls (`GraphClient::ENDPOINTS`, all GET, v1.0)

- `/reports/authenticationMethods/userRegistrationDetails` — `AuditLog.Read.All`
- `/identity/conditionalAccess/policies` — `Policy.Read.All`
- `/policies/identitySecurityDefaultsEnforcementPolicy` — `Policy.Read.All`
- `/roleManagement/directory/roleAssignments` — `RoleManagement.Read.Directory`

## What the code does with it

- One permission per statement; a statement without a control is not fetched, so its permission is not needed.
- A value the code does not know (a new `state`, grant control or shape) is counted as *unrecognised* and shown in the
  text; it is never read as enforcing and never as an error. "Not readable" (Security Defaults) is shown as such, never as off.
- 429 is retried after `Retry-After` (at most 4 times, at most 30 s a wait), then fails loudly with Microsoft's error code.
- `@odata.nextLink` is followed only on `graph.microsoft.com`; empty pages are fine; a hard cap (`MAX_PAGES`) stops runaways.
- The statement says what it counts: registration is not enforcement, Security Defaults and authentication strengths are
  reported apart, per-user MFA is not recognised, eligible (PIM) role assignments are not included.

## How to notice a change

1. Microsoft's changelog (`developer.microsoft.com/graph/changelog`) lists changes per API; look for the endpoints in
   `GraphClient::ENDPOINTS` and for `conditionalAccessPolicy`, `conditionalAccessGrantControls`, `conditionalAccessConditionSet`.
2. A new enum member shows up in the next monthly run as *unrecognised* in the policy statement (count > 0) — that is the
   signal to read the page again and extend `ConditionalAccessCounts`.
3. A failing run stores Microsoft's error code in the admin page ("Last retrieval") and the audit log
   (`evidence.entra_fetch_failed`); a changed permission or removed endpoint appears there first.
4. `EntraSourcesRegisterTest` fails when an endpoint is added to the client without a row here.
   When you re-read a page, change its date in this table.

## What only a real directory can show

- That each endpoint answers as documented in a live tenant (the pages give examples, not guarantees), including the exact
  error code Microsoft returns when a licence is missing (the pages name the licence, not the error).
- Page size and paging behaviour of the policies and role-assignment endpoints (the paging page names no maximum for them).
- Whether `grantControls.authenticationStrength` arrives inline in the policy list (documented as a relationship).
- How many requests a large tenant's MFA report needs, and whether the app registration's admin consent works as described.
- That the Global Administrator count matches what the tenant's administrators see (principals can be users, groups or services).
