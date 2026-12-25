---
paths:
  - "src/Service/Suggestion/**"
  - "src/Mcp/**"
  - "src/Api/**"
---

## Suggestion Queue (Paket 5)

Anything the tool proposes and a person decides (derivation, inheritance, import match, AI output) is a
`SuggestionKind` (`src/Service/Suggestion/Kind/`, autoconfigured tag) feeding `SuggestionQueue` — no own
"suggest" tables, flashes or listeners that write on their own. `generate()` never writes; `apply()` writes
through the owning service after acceptance and throws `StaleSuggestionException` when the state changed.
Accepting needs the UI right of the same write: `targetAccess()` names the controller action (its `#[IsGranted]`
is read with the record) — decision role or responsibility alone never widens who writes; visibility
(`SuggestionQueue::isVisible()`) keeps drafts about people with ROLE_DPO (S30, `SuggestionKindAccessContractTest`).
Nightly `app:suggestions:generate` (05:30). "Entwurf vorschlagen" on a detail page = the kind implements
`RecordDraftKind` (AI kinds via `AbstractAiKind::isCandidate()`), shown by `draft_kinds(entity)` in
`_fa_entity_links.html.twig` — never an own "draft" button or endpoint. AI goes only through `App\Service\Ai\AiAssistant` (off by
default, redaction, audit without content) — or, from outside, through the person's own assistant over MCP
(`AbstractAiKind::draftFromAssistant()`, same mapping). Guide: `docs/features/SUGGESTION_QUEUE.md`.

## Assistant connection (MCP)

`POST /mcp` (`McpController`, `App\Mcp\McpServer`: stateless Streamable HTTP, JSON-RPC, no SSE) for Claude Desktop/Code:
bearer API token only, opt-in per organisation (`McpSettings`, admin page AI settings), token user's roles and tenant.
API tokens authenticate only in the stateless `api_token` firewall (`App\Security\Token\ApiTokenRequest`) and only on
`/api` + `/mcp` (401 elsewhere, never a session/cookie — `RequestScopedSession`); bearer writes are 405 everywhere but
`/mcp`. `App\Security\UserChecker` on every firewall refuses deactivated users; deactivation revokes their tokens and
ends open sessions (`DeactivatedUserSubscriber`). A new firewall needs `user_checker` (`ApiTokenBoundaryTest`).
Few generic tools (`src/Mcp/Tool/`, tag `app.mcp_tool`) over the existing services: REST resources via
`ApiResourceGateway` (API Platform operations as sub-requests — a new API resource needs no new tool), `my_day`
(ObligationInbox), `compliance_fulfillment` (derivation basis = "why"), KPIs, duty calendar, search, suggestions.
Writing: `save_record` runs a resource's Post / Patch / Put (`standard_put: false`) as sub-request — tenant-owned classes
only, write-group fields only, never `status`/`tenant`/`id`, never Delete; allowed only when `McpWriteAccess` says so
(org switch `McpSettings::isWriteEnabled()`, `ApiToken::canWrite()`, not a read-only reviewer). Anything needing a
decision goes through `propose_draft` (suggestion queue). Personal data reaches the assistant only by
`#[PersonalDataResource]` on the entity (`App\Mcp\PersonalDataPolicy`, one rule for gateway, search and drafts:
`assistant: false` never, `fields` stripped / whole class withheld below ROLE_DPO); a resource that shows contact,
badge or IP fields to every ROLE_USER without the marker fails `ApiFilterExposureContractTest`, which also checks every
REST filter (read-group fields only) and that `?pagination=false` stays off. Every call is audit-logged (`mcp.read`/`mcp.propose`/
`mcp.write`, no contents). Guide: `docs/user-guide/KI_ASSISTENT_MCP.md`.
