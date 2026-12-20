# Tenant System Documentation

## Overview

Little ISMS Helper includes a **complete multi-tenancy system** that allows multiple organizations (tenants) to use the same application instance while keeping their data completely separated. In the UI a tenant is called **Organisation** (German) / **Organization** (English); *tenant* is the technical term used in code, routes and tables.

## Core Components

### 1. Tenant Entity (`src/Entity/Tenant.php`)

The Tenant entity represents an organization/client in the system.

**Properties:**
- `code` (string, unique) - Tenant identifier (alphanumeric, used in URLs)
- `name` (string) - Tenant display name
- `description` (text, optional) - Tenant description
- `azureTenantId` (UUID, optional) - Azure AD tenant ID for SSO
- `status` (string) - lifecycle status (`Tenant::STATUS_*`): `draft`, `active`, `suspended`, `terminated`, `archived`
  (workflow `tenant_lifecycle`, `config/workflows/tenant.yaml`)
- `isActive` (boolean) - legacy flag, kept in step with `status` (only `active` is true)
- `activeModules` (JSON, optional) - module selection of the organisation; empty = instance default (see `docs/MODULE_GATING_GUIDE.md`)
- `settings` (JSON, optional) - internal settings bag, see *Tenant Settings* below
- `logoPath` (string, optional) - Path to tenant logo
- `createdAt` / `updatedAt` - Timestamps

**Relations:**
- OneToMany with `User` - All users belonging to this tenant
- ManyToOne `parent` - holding organisation (corporate structure, see `docs/CORPORATE_STRUCTURE.md`)

### 2. Tenant Context Service (`src/Service/TenantContext.php`)

Manages the current tenant context based on the logged-in user.

**Key Methods:**
```php
// Get current tenant
$tenant = $tenantContext->getCurrentTenant();

// Get current tenant ID
$tenantId = $tenantContext->getCurrentTenantId();

// Check if tenant context exists
if ($tenantContext->hasTenant()) { ... }

// Check if user belongs to specific tenant
if ($tenantContext->belongsToTenant($tenant)) { ... }

// Get all active tenants
$tenants = $tenantContext->getActiveTenants();

// Own organisation and its subsidiaries
$tenants = $tenantContext->getAccessibleTenants();
```

**Usage in Controllers:**
```php
use App\Service\TenantContext;

class MyController extends AbstractController
{
    public function __construct(
        private TenantContext $tenantContext
    ) {}

    public function index(): Response
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        // ... tenant is automatically determined from logged-in user
    }
}
```

### 3. Doctrine Tenant Filter (`src/Doctrine/TenantFilter.php`)

Automatically filters all database queries to only return entities belonging to the current tenant.

**Features:**
- Transparent query filtering
- Automatically applied to all entities with a `tenant` relation
- Skips filtering for Tenant and User entities (user pickers use `OwnerUserType`, owner FKs `#[SameTenantOwner]`)
- Armed by `TenantFilterSubscriber` on `kernel.request`; outside a request (cron, jobs) only after
  `TenantContext::setCurrentTenant()` / `setCurrentTenantById()` — jobs pass the tenant explicitly
  (`JobTenantScope`)

**Configuration** (in `config/packages/doctrine.yaml`):
```yaml
doctrine:
    orm:
        filters:
            tenant_filter:
                class: App\Doctrine\TenantFilter
                enabled: true
```

Set the context through `TenantContext` (it syncs the filter parameter), not via
`$em->getFilters()` directly. Explicit cross-organisation reads of a holding go through
`App\Service\Group\HoldingScope`.

## Tenant Management UI

### Admin Portal Access

Navigate to **Administration > Admin Panel > Organisation > Organisationen** (`/admin/tenants`).

**Required Role:** `ROLE_ADMIN` (the `TENANT_*` permissions), scoped to the organisation:

| Action | Organisation admin (`ROLE_ADMIN`) | Instance operator (`ROLE_SUPER_ADMIN`) |
|---|---|---|
| List, corporate structure | Own organisation and its subsidiaries | All organisations |
| Show, edit, organisation context, ISMS context, remove user | Own organisation and its subsidiaries | All organisations |
| Edit code, parent, corporate-parent flag, Azure tenant ID (`TenantType::OPERATOR_FIELDS`) | Read-only | Yes |
| Governance model of a subsidiary | Admin of the parent organisation | Yes |
| Create, change status (activate/suspend/reactivate), delete, set parent, add (move) a user | No | Yes |

Restructuring through the corporate-structure view
(`POST /api/corporate-structure/set-parent`): an organisation admin may move a
*subsidiary* of its tree under another organisation of the same tree — never
its own organisation, never to the top level (detaching a subsidiary makes it a
root outside the tree) and never under a foreign organisation. Detaching is an
instance-operator action. There is no UI for this move for organisation admins —
the corporate-structure page offers set-parent / detach to instance operators
only; organisation admins use the API endpoint.

### Features

1. **Tenant List** (`/admin/tenants`, "Organisationsverwaltung")
   - Organisations of the admin's tree (operator: all)
   - Filter: Alle / Aktiv / Inaktiv, counts per state
   - Columns: Logo, Code, Name, Users, Azure Tenant ID, Status, Created
   - Operators see a notice with the number of accounts without an organisation
     (links to user management and data repair)

2. **Create Tenant** (`/admin/tenants/new`)
   - Tabs *Allgemein* (name, code, description, logo, legal name/form, LEI, reporting currency, NACE),
     *Konzernstruktur* (parent, corporate-parent flag, notes), *Integration* (Azure tenant ID,
     NIS-2 classification/sector/contact), *Einstellungen* (read-only view of the stored settings)
   - The code is generated from the name when empty and cannot be changed by organisation admins
   - New organisations start `active`; there is no raw JSON editing of `settings`

3. **View Tenant** (`/admin/tenants/{id}`)
   - Tenant information, setup progress (organisation profile, ISMS context)
   - Statistics: Total Users, Active Users, Inactive Users
   - Tabs *Details*, *ISMS Kontext*, *Benutzer* (add by e-mail, remove)
   - Actions: Bearbeiten, Compliance-Einstellungen, Organisationsprofil, status change, Löschen (danger zone)

4. **Edit Tenant** (`/admin/tenants/{id}/edit`)
   - Update all tenant properties
   - Metadata: Created At, Updated At
   - Help sidebar with field descriptions

5. **Tenant Actions**
   - **Status** (POST `/admin/tenants/{id}/toggle`, operator only): the next transition of `tenant_lifecycle`
     (Aktivieren, Sperren, Reaktivieren). Suspending and reactivating need a reason (audit log) and a
     four-eyes countersignature by a second super admin; `terminate` and `archive` exist in the workflow
     but have no button (`TenantStatusService::STATUS_TRANSITIONS` knows only activate, suspend, reactivate).
   - **Delete**: Remove tenant (operator only, only if no users assigned)
   - **Corporate structure** (`/admin/tenants/corporate-structure`), set parent, governance model,
     add/remove user, organisation context

## Tenant Settings

`settings` is an internal JSON column read by individual services (e.g. MRIS KPI and policy-section
approval settings), shown read-only on the form's *Einstellungen* tab; the parts have their own editors
(organisation profile, MRIS KPI toggle, TISAX). There is no generic override mechanism. Branding for generated policy PDFs
(letterhead, logo, colours, font) is a separate entity, `TenantBranding` (1:1 with Tenant).

## Logo Upload

The logo is uploaded in the tenant form (`logoFile`, checked by `FileUploadSecurityService`).
`TenantManagementController` stores it in `public/uploads/tenants/` as `<code>-<uniqid>.<ext>`
and saves `logoPath` = `uploads/tenants/<file>`. Logos stay in the web root on purpose (shown on
the login page and in mails); evidence files live below `var/uploads/` (`ProtectedUploads`).

## Multi-Tenancy Best Practices

### 1. Entity Design

All tenant-specific entities should have a `ManyToOne` relation to Tenant:

```php
use App\Entity\Tenant;

class Asset
{
    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?Tenant $tenant = null;

    // ... getters/setters
}
```

### 2. Tenant Assignment

There is no automatic assignment listener. Every service or controller that creates a record
calls `setTenant($tenantContext->getCurrentTenant())`; a row without tenant is hidden from its own
organisation by the filter. Rows meant for all organisations implement `SharedTenantRowsInterface`
(Gate 72).

### 3. Tenant Isolation

The Doctrine Tenant Filter ensures automatic tenant isolation:
- Queries automatically filtered by tenant_id
- No manual WHERE clauses needed in request context; background jobs pass the tenant into every query
- Cross-organisation reads only through `HoldingScope` (holding) or as `ROLE_SUPER_ADMIN`

### 4. Setting the Context in Code

```php
// Background job / scheduled report: arm the filter for one organisation
$tenantContext->setCurrentTenantById($tenantId);
```

## Security Considerations

1. **Tenant Isolation:**
   - Doctrine Filter ensures data separation
   - Users can only access their tenant's data
   - Cross-tenant queries blocked by default
   - Accounts without an organisation: a `ROLE_SUPER_ADMIN` stays instance-wide;
     any other account sees no organisation's data (`TenantFilter::NO_ORGANISATION`,
     only rows with no tenant) and gets no default organisation context.
     Anonymous requests (login, setup wizard, public share links) and CLI/jobs
     are not affected. On a single-organisation installation accounts created
     without one (setup-wizard admin, global SSO provider, `app:setup-permissions`)
     join the sole organisation automatically; with several organisations an
     operator assigns them.
   - Record-level checks (voters) share one guard,
     `HoldingTreeAccessTrait::decideTenantScope()`: `ROLE_SUPER_ADMIN` may act on
     any record; everyone else, `ROLE_ADMIN` included, only on records of their own
     organisation. `ROLE_GROUP_CISO` and `ROLE_KONZERN_AUDITOR` may additionally
     *read* records of subsidiaries (never write). A missing tenant on the user or
     the record denies access.
   - Two scopes, one tree comparison: organisation *administration* (the table
     under *Admin Portal Access*: settings, contexts, membership) covers the own
     organisation and its subsidiaries; *records* (risks, assets, incidents …)
     cover the own organisation only, plus the holding read above. Both decide
     "own organisation or below" with `TenantOwnership::isSameOrDescendant()`.
   - Bulk endpoints (export, assign incl. the assignee, status change, delete)
     share one rule, `TenantOwnership::isInContextScope()`, which is the record
     scope: `ROLE_SUPER_ADMIN` processes records of all organisations (also with
     an organisation context set); everyone else, `ROLE_ADMIN` included, only
     records of the organisation it is acting in (`TenantContext`) — never of
     subsidiaries. Holding roles read subsidiary records one by one; they never
     bulk-process them.

2. **Admin Access:**
   - Only ROLE_ADMIN can manage tenants, and only within their own organisation tree
     (`TenantScopedAdminVoter::ADMIN_OWN_TENANT`); instance-wide operations need
     ROLE_SUPER_ADMIN (`ADMIN_GLOBAL_OP`) — see the table under *Admin Portal Access*
   - ROLE_SUPER_ADMIN is the instance operator (see "Upgrade notes — 3.15.3
     security release")
   - Audit log tracks all tenant changes

3. **User Assignment:**
   - Users must belong to exactly one tenant
   - Tenant cannot be deleted if users are assigned
   - A suspended (inactive) tenant blocks the logins of its users; only `ROLE_SUPER_ADMIN` still gets in (`UserChecker`)

## Upgrade notes — 3.15.3 security release

3.15.3 closes privilege-escalation and cross-tenant paths for organisation
(tenant) admins. Read this before upgrading; several behaviours change on
purpose.

### Role model after the upgrade

- `ROLE_SUPER_ADMIN` = **instance operator** (global). Only this role may
  grant or revoke the privileged roles `ROLE_SUPER_ADMIN`, `ROLE_GROUP_CISO`,
  `ROLE_KONZERN_AUDITOR` and `ROLE_ALLOWED_TO_SWITCH`, see users without an
  organisation, manage instance-wide backups and edit system roles.
- `ROLE_ADMIN` = **organisation admin**, limited to its own organisation and
  its subsidiaries (the accessible tenant tree). It can no longer see, edit
  or delete users of other organisations, nor edit/delete any
  `ROLE_SUPER_ADMIN` account.

### What the upgrade does automatically

Migration `Version20261019120000_operator_bootstrap` (data only, idempotent,
logs every change in the `doctrine:migrations:migrate` output):

1. If **no** user holds `ROLE_SUPER_ADMIN`, the initial setup admin (the
   user with the lowest id holding `ROLE_ADMIN`, the same rule the app uses
   to protect that account) is promoted to `ROLE_SUPER_ADMIN` — **but only
   if that admin has no organisation (default setup) or the instance has
   exactly one organisation, and only if that admin account is active.**
   A deactivated setup admin is never promoted (output: `WARNING … is
   deactivated — nobody was promoted`). Default installs never had an operator
   account — the setup admin effectively acted as one through the
   escalation this release closes.
   **Otherwise nobody is promoted** (the lowest-id admin of a
   multi-organisation instance may just be one organisation's admin): the
   migration output shows a `WARNING … nobody was promoted` line and you
   must run `php bin/console app:user:grant-super-admin <email>` for the
   correct operator account right after the upgrade — until then no account
   can manage users without an organisation, instance-wide backups or
   system roles.
2. If exactly **one** organisation exists, users without an organisation
   are assigned to it (instance operators stay without organisation). With
   several organisations nothing is assigned; the affected e-mail addresses
   are listed in the migration output and a `ROLE_SUPER_ADMIN` must assign
   them under *Admin → Benutzer*.

**Phantom-repaired installs:** if migrations were marked as executed
without running them (`/quick-fix` phantom repair, `doctrine:migrations:version
--add`), the data migration above never ran and no operator was promoted.
Check after the upgrade: if no active account holds `ROLE_SUPER_ADMIN`, run
`php bin/console app:user:grant-super-admin <email>`. `/quick-fix` shows a
"No active instance operator" notice in its data-integrity section while
that is the case (see `docs/user-guide/QUICK_FIX.md` §5).

Migration `Version20261019120100_reserved_custom_role_names` changes no
data; it lists custom roles affected by the reserved-name rule below.

New installs: `app:setup-permissions` (and the setup wizard, which uses it)
creates the initial admin with `ROLE_SUPER_ADMIN` when no operator exists.

**Recovery** — wrong account promoted, or none existed:

```bash
php bin/console app:user:grant-super-admin admin@example.com
```

The command shows e-mail, organisation and current roles, asks for
confirmation and writes an audit-log entry (`user.super_admin.granted`).
For scripted runs pass `--yes`; a non-interactive run without `--yes` is
refused (exit code 1). Shell access is the authorisation; there is no
web UI for this.

### Behaviour changes for organisation admins

- **Users:** user list, CSV export (sync and async), import, bulk actions,
  MFA administration, session overview/termination and login statistics are
  limited to the accessible tenant tree. Imported users are placed in the
  admin's organisation. The import no longer says an e-mail "already
  exists"; the per-row message is generic. An async user export can only be
  downloaded by the user who started it (or a `ROLE_SUPER_ADMIN`).
- **Organisation pages:** *Admin → Organisationen* only lists and opens the
  accessible tree (404 otherwise). Adding a user to an organisation requires
  that the admin may edit the user; making users organisation-less and
  re-parenting outside the own tree are `ROLE_SUPER_ADMIN` only.
- **Backups:** organisation admins only see, download, validate, restore or
  delete backups whose embedded scope lies **completely** within their tree —
  a subsidiary admin does not see a holding backup that also holds the
  siblings' data. **Instance-wide backups (and legacy backups without scope)
  are hidden from them** and answer 404. Only a `ROLE_SUPER_ADMIN` can work
  with them.
- **Organisation restore treats the file as untrusted** (`RestoreTenantGuard`):
  an uploaded backup's ids, `tenant_id` values and SHA256 seal can be edited by
  hand, so a scoped restore checks every write against the database. Rows of
  entities without an organisation (roles, permissions, system settings, MFA
  tokens, sessions) are never restored; tenant rows without `tenant_id` are
  dropped; a row whose id or unique field matches a record of another
  organisation is skipped (warning), never updated, moved or deleted;
  references and ManyToMany links to records of other organisations are
  dropped.
  - **No instance rights from a file:** every privileged role
    (`RoleNames::PRIVILEGED`: `ROLE_SUPER_ADMIN`, `ROLE_ALLOWED_TO_SWITCH`,
    `ROLE_GROUP_CISO`, `ROLE_KONZERN_AUDITOR`) is stripped from restored users,
    links to custom roles with such a name are dropped, and accounts that
    already hold one are never touched.
  - **No credentials from a file:** password hash and SSO subject ids
    (`password`, `authProvider`, `azureObjectId`, `azureTenantId`,
    `azureMetadata`, `ssoExternalId`) keep their live value (new users: empty).
    The setup password goes only to users the restore creates; an existing
    admin's password is never reset by an organisation restore.
  - **The organisation's place in the instance stays:** `parent`,
    `isCorporateParent`, `isActive`, `status`, `azureTenantId`,
    `apiRateLimitPerMinute` and `ssoEnforced` of the organisation are not taken
    from the file.
  - **The audit trail is evidence:** an organisation restore neither adds,
    rewrites nor clears audit-log rows ("clear before restore" keeps them). The
    restore itself is logged (`backup.restore`).
  - **Fulfilment** values from the file are derived again from the restored
    controls and records right after the restore (hand overrides stay
    overrides).
  - **Files of a ZIP backup** are written only by the restore itself, after the
    data has been committed — never by preview, validation or dry run. Only the
    folders a backup carries (`documents`, `document_versions`, `tenant_logos`,
    `user_avatars`, `training_materials`),
    only file types the upload check accepts (no `.html`, `.svg`, `.js`), at most
    100 MB per file. An organisation restore never replaces an existing file
    (the upload folders are shared); skipped files are listed as warnings.
    `backup.json` above 1 GB is refused (zip/gzip bomb).
  - Organisation backups with sessions only carry the sessions of their own
    users. Backup create, upload, download, delete, restore and the raw data
    export/import write an audit-log entry (`backup.*`, `data.*`; only whether an
    admin password was set, never the password).
- **Impersonation** (`?_switch_user=`) is decided by `SwitchUserVoter`: the
  caller needs `ROLE_ALLOWED_TO_SWITCH`, a super admin is never a target, and a
  caller other than the super admin may only become a user who reaches no role
  the caller does not reach.
- **Global compliance mappings** (both requirements from the global
  catalogue) feed every organisation's fulfilment. With more than one
  organisation only `ROLE_SUPER_ADMIN` creates, changes, approves, deprecates,
  analyses, imports or deletes them (`GlobalCatalogueVoter::WRITE`, attribute
  `GLOBAL_CATALOGUE_WRITE`): mapping editor and wizard, CSV/BSI import wizard,
  consultant CSV import, mapping libraries in the compliance wizard and the
  hub, framework version migration, mapping quality review/analysis,
  generated comparison mappings — one route list in
  `GlobalCatalogueWriteSubscriber` (403 before any form). The bulk status
  change decides per mapping (global ones come back as `forbidden`, own ones
  follow the lifecycle roles). The main buttons are hidden for others. A Doctrine
  backstop (`GlobalMappingWriteGuard`) refuses any flush that touches a global
  mapping for a signed-in user without the right, whichever path it comes
  from. With a single organisation the screens' own role rules apply as
  before. Mappings of an organisation's own uploaded requirements stay that
  organisation's. Console commands run as the operator and are not checked.
  Since S13 the same rule covers the rest of the shared catalogue: mapping
  seeds (they start `bin/console` as a separate process, so they are on the
  route list), the loader fixer, catalogue commands in sample data and module
  data (skipped with a hint), framework activation by industry presets, and
  gap items of global mappings. The backstop also refuses new or deleted
  requirements without upload organisation and changed or deleted frameworks.
  `tests/Security/InstanceScopeRoutesTest` finds the writing routes itself.
- **Instance operations** (system health, schema update of the shared
  database, composer install, cache and log clean-up, the instance error log
  and performance page) are super-admin only on every instance: the
  permissions in `PermissionVoter::instancePermissions()` reach neither
  ROLE_ADMIN through the fallback nor a custom role. The setup wizard makes the
  first account super admin, so a single-organisation operator keeps them.
- **Seeded workflow definitions** (`app:seed:incident-workflows` and other
  definitions without an organisation) are shared rows
  (`SharedTenantRowsInterface`): every organisation's records start them and
  see their steps. With more than one organisation only `ROLE_SUPER_ADMIN`
  deactivates or deletes them (`GLOBAL_CATALOGUE_WRITE`); an organisation's own
  definitions stay its own. Quick-Fix no longer hands them to the first
  organisation (that left every other organisation's incident page without its
  workflow step).
- **Sample data** from Admin → Module is imported into the admin's current
  organisation, never into "the default" or the first one.
- **Lifecycle overrides** (`/admin/lifecycle-overrides`) exist only for
  workflows of organisation-owned records. Tenant, role, permission, policy
  template and global mapping workflows are instance-wide: not listed, and
  older stored overrides for them are ignored. Role and permission transitions
  need `ROLE_SUPER_ADMIN`, like editing them. Overrides only tighten (S15,
  `LifecycleOverridePolicy`): roles from the role list, Leitung/DSB transitions
  locked, four eyes / reasons / module gates of the definition stay; the
  record's organisation decides which overrides apply.
- **Custom roles:** custom roles are global. An organisation admin can only
  edit or delete a custom role if it may edit every holder; holders in other
  organisations are no longer shown. System roles are `ROLE_SUPER_ADMIN`
  only. The user form no longer offers privileged-named custom roles to
  organisation admins (roles a user already holds are kept on edit).
- **Guided-tour report:** lists, exports and resets only users of the
  accessible tree.

### Reserved custom-role names

A custom role named like a reserved Symfony role (e.g. `ROLE_ADMIN`,
`ROLE_CISO`, `ROLE_SUPER_ADMIN`; the list lives in
`src/Security/RoleNames.php`) only grants that role if it is a seeded
**system** role, and `ROLE_SUPER_ADMIN` / `ROLE_ALLOWED_TO_SWITCH` are never
granted through a custom role at all. Non-system custom roles with such names
now grant nothing beyond their permission set. They are **not** upgraded
automatically (that would re-open the escalation). Check the output of the
`Version20261019120100_reserved_custom_role_names` migration and, if a role
is still needed, have a `ROLE_SUPER_ADMIN` re-create it as a system role or
assign the Symfony role directly. New non-system roles with reserved names
are rejected.

### SSO (OIDC) providers owned by an organisation

An organisation admin controls issuer, JWKS and therefore every claim of an
organisation-owned identity provider. Such a provider now:

- only logs in to / links with existing accounts **inside the provider's
  organisation tree**, and never with accounts holding a privileged role.
  Logins that previously linked accounts outside the tree (or privileged
  accounts) by e-mail are rejected — including existing links. Holding-level
  users (`ROLE_GROUP_CISO`, `ROLE_KONZERN_AUDITOR`) and operators must use a
  **global** provider (configured by a `ROLE_SUPER_ADMIN`) or a local login;
- never assigns a privileged role, whether through a claim→role mapping, the
  default role or the fallback role — such mappings are ignored at login.
  Saving a role mapping with a privileged role requires `ROLE_SUPER_ADMIN`.
  The provider's detail and edit pages show a warning listing every
  privileged role that is configured but ignored.

**Action required:** existing SSO links of holding-level users
(`ROLE_GROUP_CISO`, `ROLE_KONZERN_AUDITOR`) or operators through an
organisation-owned provider stop working with this release — move these
users to a global provider or a local login before or right after the
upgrade.

Global providers behave as before.

**Unambiguous provider selection.** Provider slugs are unique per
organisation only. SSO start links now carry the provider id
(`/sso/<slug>/start?provider=<id>` — login buttons, enforcement redirects,
re-authentication), and the callback uses the provider chosen at start, not a
fresh slug lookup. A legacy link without `provider` works only while exactly
one enabled provider uses that slug; otherwise the visitor is sent back to the
login page with a neutral message. An organisation-owned provider cannot take
the slug of an instance-wide provider (validation on create/edit). Callback
URLs registered at the identity providers (`/sso/<slug>/callback`) are
unchanged.
Accepted limitation: two organisations may still choose the same slug (only
an instance-wide provider's slug is reserved), which makes legacy slug-only
links for that slug ambiguous — they are refused neutrally; id links keep
working. Re-authentication of a signed-in user resolves the provider without
the organisation filter (global and parent-organisation providers work) and
then applies the usual allowed-for-user check. The provider's claim→role
mappings are read without the organisation filter as well, so a
re-authentication through a global or parent-organisation provider
synchronises roles like a regular SSO login (never-privileged rule unchanged). The post-login `target` of an
SSO start and the `return_to` of the re-authentication page follow one rule
(same-origin relative path; `//…` and `/\…` are refused), the target is never
carried over to a later start, and the password / MFA login re-checks any
stored target before redirecting.

**Link existing accounts by e-mail** (provider option `allowEmailLinking`,
added after 3.15.3): an SSO login whose e-mail claim matches an existing,
not yet linked local account is only linked when this option is on. The
e-mail claim is only as trustworthy as the identity provider's control over
it (Entra ID single-tenant registrations, for example, let directory admins
set arbitrary mail attributes). Providers that existed before the upgrade
keep linking (migration `Version20261021143100_sso_allow_email_linking`,
column default on — the same applies to providers restored from an older
backup and to a schema reconcile); **new providers created in the UI start
with it off**. With the option off
such a login is refused with a message pointing to the password login or an
administrator; already linked accounts and new (JIT) accounts are not
affected. An account already bound to *another* provider is never re-bound
by e-mail, whatever the option says. To link an account deliberately, use
**Admin → Benutzer → (Konto) → SSO-Verknüpfung**: choose an enabled provider
that may sign the account in (global, or one of the account's organisation
tree) and enter the subject (OIDC `sub`, SAML NameID). The same card changes
or removes a binding. Rules: the admin may edit the account; a privileged
account only an instance operator, and only to a global provider; one
subject per provider belongs to one account. Every change is an
`sso.account.linked` / `sso.account.unlinked` event in the provider's audit
trail. The provider an account is bound to is loaded with the account and
outside the tenant filter (`UserSsoProviderLoader`): a parent-organisation
provider is hidden from the account's own (child) organisation, and the lazy
load used to end in a 500 on every page (global providers are shared rows). The
organisation-tree and never-privileged rules above apply whether the option
is on or off.

A login through the *same* provider with a *different* subject id (`sub`)
for an already linked account is never re-linked either — it is refused and
recorded as an `sso.login_failure` audit event with reason `subject_changed`;
an IdP subject change needs admin action (the *SSO-Verknüpfung* card above).

SSO enforcement (`Tenant::ssoEnforced`, `domainBindingMode = enforce`) does
not lock such users out. A password login is redirected to

1. the enforced provider, when it can sign the user in (account bound to it,
   or linking allowed and the account not bound elsewhere, and not refused by
   the organisation-tree / never-privileged rules); otherwise
2. the provider the account is already bound to, when that provider is
   enabled and may act for the user (global, or the user's own organisation
   tree) — so an organisation's own provider cannot switch off an operator's
   domain enforcement for its users.

A binding to an *unusable* provider — disabled, or no longer global / in the
user's current organisation tree (e.g. after a move to another organisation) —
counts exactly as no binding, for enforcement and for linking: another
provider may replace it on the next login **only if that provider links
existing accounts by e-mail** (`allowEmailLinking`), within the tree rules.
So an organisation admin cannot switch off operator-level enforcement by
disabling the own provider — **provided the operator's enforcing provider has
e-mail linking on**. If it is off, such users fall back to password + MFA
(listed on *Admin → SSO*): enable e-mail linking on the enforcing provider or
link the users by hand (*SSO-Verknüpfung* on the user page).

**Privileged accounts are never linked by e-mail** — through any provider,
global ones included (`ROLE_SUPER_ADMIN`, `ROLE_GROUP_CISO`,
`ROLE_KONZERN_AUDITOR`, `ROLE_ALLOWED_TO_SWITCH`). An existing binding keeps
working; a new one is made by an instance operator on the user page
(*SSO-Verknüpfung*, global providers only). Under SSO enforcement an unbound
privileged account keeps password + MFA.

Only when no enabled, allowed provider can sign the user in does the
password login proceed; once the account is linked, enforcement applies. The SSO admin page
(*Admin → SSO*) lists these exempted accounts (count and names, limited to
the accounts the viewer may see; the organisation's providers are loaded once
per page view, not per account).

**Env-configured Azure OAuth/SAML login** (`AZURE_*` variables, no provider
record): when an Azure object id is not yet known, the login used to link any
local account with the same e-mail — including `ROLE_SUPER_ADMIN`. Now:

- a privileged account (`ROLE_SUPER_ADMIN`, `ROLE_GROUP_CISO`,
  `ROLE_KONZERN_AUDITOR`, `ROLE_ALLOWED_TO_SWITCH`) is **never** linked by
  e-mail; an existing object-id binding keeps working;
- an account already bound to another Azure object id, or to an SSO
  provider record, is not re-bound;
- the privileged exclusion does **not** cover organisation admins
  (`ROLE_ADMIN`): with `AZURE_ALLOW_EMAIL_LINKING=true` they stay linkable by e-mail;
- `AZURE_ALLOW_EMAIL_LINKING` is **`false` by default** (`.env`, since S9; it was `true` in 3.15.3).
  Only `true` links ordinary accounts by e-mail, and then only when the directory vouches for the
  address (`email_verified`, Entra optional claim `xms_edov`). With `false` a first Azure login of an
  existing, unlinked account is refused with the same message as above; the password login stays
  available. Link accounts by hand (*SSO-Verknüpfung*) or sign in once with the option on.
- **SAML without the `objectidentifier` claim:** no Azure object id is ever
  stored, so the link is the SAML NameID stored on the account's last SAML
  login (`azureMetadata.saml_nameid`). With `AZURE_ALLOW_EMAIL_LINKING=false`
  an account signs in via SAML only if it has signed in via SAML before with
  the same NameID; every other existing account is refused, and privileged
  accounts can only use SAML once they have such a stored binding. Configure
  the Entra app to emit `objectidentifier` (default).
  The NameID fallback is only as strong as the NameID: use an immutable one
  (UPN or persistent NameID, the Entra default) — if NameID is mapped to
  `user.mail`, the "binding" is an e-mail match again. Rows written before
  this release stored the e-mail claim as `saml_nameid`.

## Upgrade notes — first release after 3.15.3

Read this before deploying the release that follows 3.15.3 (tenant-isolation
hardening). It builds on the 3.15.3 security release above — read that section
too if you upgrade straight from 3.15.2 or older. Single-organisation
installations need no action.

### Changes to the 3.15.3 rules

- **Roles are SUPER_ADMIN-only.** Creating, editing and deleting any role
  (custom or system) now requires `ROLE_SUPER_ADMIN`; the 3.15.3 exception
  "an organisation admin may edit a custom role if it may edit every holder"
  is gone, because a role is global and changes what users of every
  organisation may do. System roles can never be deleted.
- **User CSV export and guided-tour report** return exactly the users of the
  user list for the same account (one rule, `UserListScope`): `ROLE_ADMIN`
  its own organisation and its subsidiaries, `ROLE_SUPER_ADMIN` all users
  (with or without an organisation of its own). Holding roles without
  `ROLE_ADMIN` (they need `user.view_all`) reach only the user list and the
  CSV export, which follow their read scope; the guided-tour report requires
  `ROLE_ADMIN`. The async export receives the resolved organisation ids and
  refuses to run without them. An account below `ROLE_SUPER_ADMIN` without an
  organisation sees only itself in the user list but gets **403** on the
  export (deliberate: the export gate needs at least one organisation).
  A user export is still downloadable only by the user who started
  it (or a `ROLE_SUPER_ADMIN`); a different user now gets **403** (job owner
  check, see "Async job status" below) instead of 404.
- **Holding roles** (`ROLE_GROUP_CISO`, `ROLE_KONZERN_AUDITOR`) may *view*
  users of subsidiaries but never edit or delete them, even with the
  `user.edit` / `user.delete` permission. User administration by
  `ROLE_ADMIN` stays own organisation + subsidiaries, as in 3.15.3.

### Migration order with the 3.15.3 operator bootstrap

Both `Version20261016150000` (this release) and
`Version20261019120000_operator_bootstrap` (3.15.3) assign accounts without an
organisation on a single-organisation installation. They are safe in either
order and never assign twice:

- `Version20261016150000` only assigns when an instance operator
  (`ROLE_SUPER_ADMIN`) already exists, and never assigns an operator. Without
  an operator it leaves the assignment to the operator bootstrap, which first
  promotes the setup admin (keeping it instance-wide, without organisation)
  and then assigns the remaining accounts itself.
- If 3.15.3 is already installed, the operator bootstrap has run; this
  release's migration then only picks up accounts created without an
  organisation since then.

### Accounts without an organisation see no data (multi-organisation installs)

**Effect.** The tenant filter used to show an account without an organisation
the data of *every* organisation. It now shows such an account *no*
organisation's data — only a `ROLE_SUPER_ADMIN` without an organisation stays
instance-wide. Migration `Version20261016150000` assigns accounts without an
organisation to the sole organisation, but only when exactly one organisation
exists (and an operator exists — see "Migration order" above); with two or more
it leaves them untouched. Existing `ROLE_ADMIN`,
`ROLE_MANAGER`, `ROLE_USER` … accounts without an organisation therefore go
from "see everything" to "see nothing" after the upgrade.

**Before the upgrade**, list the affected accounts:

```sql
SELECT id, email, roles FROM users
WHERE tenant_id IS NULL AND roles NOT LIKE '%ROLE_SUPER_ADMIN%';
```

**Fix.** Log in as a `ROLE_SUPER_ADMIN` (an admin without an organisation can
no longer see the accounts it would have to fix), open **`/admin/users`**,
edit each listed account and pick its organisation in the *Organization*
field (German UI: *Organisation*). `/quick-fix` does not help here: Data
repair deliberately skips user accounts, because a SUPER_ADMIN may
legitimately have no organisation.

New accounts created by SSO (generic OIDC, Azure OAuth, Azure SAML) on a
multi-organisation install without a provider-specific organisation also start
without one and need the same assignment.

### Async job status from before the deploy returns 403

**Effect.** Job status files (`var/jobs/<uuid>.json`) now record their owner
(`owner_user_id`, `owner_tenant_id`), and status polling plus export downloads
are only served to that owner. Files written before the deploy have no owner,
so polling a job started before the upgrade — and downloading its export —
returns **403** for everyone except a `ROLE_SUPER_ADMIN`.

**Fix.** Let running admin jobs/exports finish (and download their files)
before deploying, or simply start them again after the deploy. Old status
files are harmless and can be deleted from `var/jobs/` once no job is running.

### Module switch now also guards `/api/...` and keeps pre-gate modules active

**Effect.** The module switch (`#[RequiresModule]`) now also applies to API
Platform: the operations of module-owned resources (business continuity plans
and exercises -> `bcm`, persons -> `persons`, suppliers -> `suppliers`,
training -> `training`, interested parties -> `interested_parties`, locations
-> `locations`, change requests -> `change_requests`, threat intelligence ->
`vulnerability_intel`) answer **403 JSON** (`module_not_active`) while the
module is off for the organisation. Integrations that still call such
endpoints with a module switched off will start failing after the upgrade.

**Existing `config/active_modules.yaml`.** The pages of `persons`,
`risk_appetite`, `risk_treatment_plans`, `portfolio_reports`,
`scheduled_reports`, `corrective_actions` and `interested_parties` were
reachable before they were gated. An instance file written by an older release
does not list them, so they are treated as active as long as the file carries
no `gating_baseline` marker. Nothing to do on upgrade. The marker is written
the next time a module selection is saved (Admin -> Module, setup wizard,
industry preset); from then on a module missing from the file is really
inactive. New installs get the marker from `config/active_modules.yaml.dist`.
Organisations with their own module selection are not affected by this
fallback.

### User pickers offer only users of the record's organisation

**Effect.** `User` is not covered by the tenant filter. Every field that picks
a user for a record (owner, assignee, approver, contact, participants,
acknowledgement audience, NIS2 contacts, the linked account of a person ...)
now lists and accepts only users of the **record's** organisation; a
`ROLE_SUPER_ADMIN` without an organisation editing a record of organisation B
sees B's users. The same rule is enforced on the entity (`#[SameTenantOwner]`),
so API Platform writes and hand-crafted posts that link a user of another
organisation are rejected (422). Four-eyes approvers (lifecycle transitions,
compliance inheritance) must also belong to the record's organisation. The
MFA-token form only offers users the admin may edit. Bulk "assign" (risks,
assets, trainings) skips every record whose organisation differs from the
assignee's (`assignee_other_tenant`), also for a `ROLE_SUPER_ADMIN`.

The policy wizard accepts only users of the run's organisation (approval
chain, DPO / BCM officer, approvers; approvers must be eligible approvers of
that organisation). Wizard runs that already stored a user of another
organisation show it as `User #<id>`, and generated policies leave such a role
holder empty instead of printing a foreign name — re-run the affected step and
pick a person of your organisation.

**Holding users.** Records belong to exactly one organisation and holding
roles (`ROLE_GROUP_CISO`, `ROLE_KONZERN_AUDITOR`) are read-only on
subsidiaries, so users of the parent organisation are **not** offered as
owner, assignee or approver on a subsidiary's records. Give the subsidiary its
own user (or a Person master-data record) for those roles.

**Existing cross-organisation links are kept.** A record that already points
to a user (or person) of another organisation keeps that link: the picker
still shows the current value, re-saving the record keeps it, and the entity
rule rejects only a *new* foreign assignment. Nothing is changed by the
upgrade.

**Fix (recommended).** After the upgrade, list such links (read-only, exit 0):

```bash
php bin/console app:data:cross-tenant-user-links
```

It prints entity, id, field, the linked user/person and both organisation ids.
It covers every user/person relation the rule guards, including deputies,
team members and participants.
Open each record and pick a user or person of the record's own organisation.
Rows whose linked tenant is `(none)` point to an account without an
organisation (usually the instance operator) — reassign them too.

## API Endpoints

| Endpoint | Method | Description |
|----------|--------|-------------|
| `/admin/tenants` | GET | List all tenants |
| `/admin/tenants/new` | GET/POST | Create new tenant |
| `/admin/tenants/{id}` | GET | View tenant details |
| `/admin/tenants/{id}/edit` | GET/POST | Edit tenant |
| `/admin/tenants/{id}/toggle` | POST | Activate/deactivate tenant |
| `/admin/tenants/{id}/delete` | POST | Delete tenant (if no users) |
| `/admin/tenants/corporate-structure` | GET | Corporate structure tree |
| `/admin/tenants/{id}/set-parent` | POST | Set parent (`ROLE_SUPER_ADMIN`) |
| `/admin/tenants/{id}/update-governance` | POST | Governance model of a subsidiary |
| `/admin/tenants/{id}/add-user` | POST | Add (move) a user (`ROLE_SUPER_ADMIN`) |
| `/admin/tenants/{id}/remove-user/{userId}` | POST | Remove user |
| `/admin/tenants/{id}/organisation-context` | GET/POST | Organisation context |

All routes carry the locale prefix (`/de/admin/…`).

## Related Documentation

- [`docs/ADMIN_GUIDE.md`](../ADMIN_GUIDE.md) - Admin portal user guide
- [`docs/CORPORATE_STRUCTURE.md`](../CORPORATE_STRUCTURE.md) - Holding / subsidiary structures
