# Admin Panel User Guide

**Target Audience:** System Administrators

## Table of Contents

1. [Introduction](#introduction)
2. [Access Requirements](#access-requirements)
3. [Admin Features Overview](#admin-features-overview)
4. [Module Management](#module-management)
5. [Compliance Framework Management](#compliance-framework-management)
6. [License Management](#license-management)
7. [User & Access Management](#user--access-management)
8. [System Monitoring](#system-monitoring)
9. [Data Management](#data-management)
10. [Best Practices](#best-practices)
11. [Troubleshooting](#troubleshooting)

---

## Introduction

The Little ISMS Helper Admin Panel provides comprehensive system administration capabilities for managing organisations, modules, compliance frameworks, licenses, users, system health, and data backups. Organisation administration (create, status, corporate structure) is described in [admin/TENANT_SYSTEM.md](admin/TENANT_SYSTEM.md).

### Key Features

- **Organisation Management**: Organisations, corporate structure, branding, compliance settings
- **Module Management**: Activate/deactivate functional modules per organisation with dependency tracking
- **Compliance Management**: Load and manage compliance frameworks (ISO 27001, NIST, etc.)
- **License Management**: Track third-party licenses and ensure compliance
- **User Management**: Manage users, roles, permissions, and MFA tokens
- **System Monitoring**: Monitor system health, performance, and errors
- **Data Management**: Create backups, export/import data

---

## Access Requirements

### Prerequisites

- User account with `ROLE_ADMIN` (organisation admin) or `ROLE_SUPER_ADMIN` (instance operator)
- Authenticated session
- Modern web browser (Chrome, Firefox, Edge, Safari)

### Two admin levels

| Level | Role | Scope |
|-------|------|-------|
| Organisation admin | `ROLE_ADMIN` | Own organisation and its subsidiaries (`ADMIN_OWN_TENANT`): users, modules, settings, backups of the own tree |
| Instance operator | `ROLE_SUPER_ADMIN` | Whole instance (`ADMIN_GLOBAL_OP`, `GLOBAL_CATALOGUE_WRITE`): creating organisations, roles, shared catalogues and mappings, system health, schema and instance settings, licence report |

Cards the signed-in account may not use are not shown in the Admin Panel. With a single organisation the
setup-wizard admin is also super admin. Details and the upgrade rules:
[admin/TENANT_SYSTEM.md](admin/TENANT_SYSTEM.md).

### Accessing the Admin Panel

The sidebar category **Administration** (for `ROLE_ADMIN`) holds two entries:

- **Admin Panel** (`/admin/hub`): all admin pages as cards in eight groups, with search
- **Admin Dashboard** (`/admin`): overview of the instance

At the top of the Admin Panel the list **Noch einzurichten (n)** names what a new organisation still lacks: further
users, a person with the role Leitung, an active framework, a first backup and (super admin only) a second-factor duty.
It is read from the existing data, so a done step disappears by itself.

---

## Admin Features Overview

### Admin Panel groups

| Group | Cards (German labels) |
|-------|-----------------------|
| Organisation | Organisationen, Konzernstruktur, Standorte, Organisations-Branding, Compliance-Einstellungen, Trust Center, Policy-Optik, Report-Optik |
| Zugriff & Identität | Benutzer, Rollen, Berechtigungen, SSO, Sitzungen, MFA-Tokens |
| ISMS-Daten | Compliance-Frameworks, Cross-Framework-Mappings, Mapping-Quality-Score, Branchen-Baselines (super admin), Branchen-Presets, Mapping-Seeds, Tags |
| Audit & Compliance | Audit-Log, Retention-Policy, Compliance-Policy, Risikokriterien, Incident-SLAs, Audit-Log-Monitoring, Workflow-Definitionen, Freigabeketten, Geplante Reports; with module: EU-Behörden-Hub, NIS-2-BSI-Registrierung, DORA RoI XBRL-Export |
| Benachrichtigungen | Benachrichtigungsregeln, Benachrichtigungskanäle, Vorlagen-Galerie, Fristtypen |
| Integrationen | Compliance-Import (shared catalogue: super admin on multi-organisation instances), GSTool-Import (module `bsi_grundschutz`), Sample-Data, Import-Historie, BSI / TISAX Library |
| System | System-Health, Performance-Monitor, Fehler-Monitoring, Daten-Reparatur, Loader-Fixer, Lizenz, Application-Settings, Aufbewahrungsfristen, Statusübergänge der Organisation, Setup-Wizard (all super admin); Queue-Status, Module, Quick-Fix-Settings, KPI-Schwellen, FTE-Tracking (module `analytics`), Standortkarte, KI-Vorschläge, Backup & Restore, API-Dokumentation |
| Branding & UX | Lieferanten-Kritikalitäten (module `suppliers`), Alva-Hint-Statistik; Guided-Tour-Inhalte and Tour-Completion (super admin) |

### Main routes

| Page | Route | Description |
|------|-------|-------------|
| Organisationen | `/admin/tenants` | Organisations, see [admin/TENANT_SYSTEM.md](admin/TENANT_SYSTEM.md) |
| Modul-Verwaltung | `/admin/modules` | Modules of the organisation |
| Frameworks verwalten | `/admin/compliance` | Load compliance frameworks |
| Lizenz | `/admin/licensing` | Licence information |
| Benutzer | `/admin/users` | Users |
| Rollen / Berechtigungen | `/admin/roles`, `/admin/permissions` | Roles and permissions |
| Sitzungen / MFA-Tokens | `/admin/sessions`, `/admin/mfa` | Sessions and second factors |
| System-Health | `/admin/monitoring/health` | System health (super admin) |
| Audit-Log | `/admin/audit-log` | Audit trail |
| Backup & Restore | `/admin/data/backup` | Backup and restore |
| Queue-Status | `/admin/queue-status` | Background queue (Messenger mode) |

---

## Module Management

### Overview

The Modul-Verwaltung (Administration > Admin Panel > System > Module) activates and deactivates functional modules and shows their dependencies.
The selection applies to the current organisation only; until it is saved the page shows "folgt noch der Instanz-Voreinstellung".

![Module Management UI](sichtwechsel/img/administration/07-module.png)

### Module Statistics

- **Gesamt**: All available modules in the system
- **Aktiv**: Currently enabled modules
- **Inaktiv**: Disabled modules
- **Erforderlich**: Core modules that cannot be deactivated (`required: true` in `config/modules.yaml`)

### Activating a Module

1. Navigate to **Modul-Verwaltung** (`/admin/modules`)
2. Locate the desired module in "Inaktive Module"
3. Review module dependencies (if any)
4. Click **Aktivieren**
5. System will automatically activate required dependencies (shown as info message)
6. Confirmation message will appear

**Note**: Some modules offer sample data on their details page (**Details**).

### Deactivating a Module

1. Navigate to **Modul-Verwaltung** (`/admin/modules`)
2. Locate the module in "Aktive Module"
3. Click **Deaktivieren** (not offered for required modules)
4. Confirm deactivation
5. System will prevent deactivation if other modules depend on it; no data is deleted

### Module Details

Click **Details** on any module to view:
- Module description and entities
- Dependencies (`Benötigt von` / required modules)
- Available sample data for import (imported into the admin's current organisation)
- Export of the module's data

### Dependency Graph

View the complete module dependency structure:
1. Click **Abhängigkeitsgraph** (`/admin/modules/dependency-graph`)
2. Review table showing:
   - Module status (Aktiv/Inaktiv)
   - Module type (Erforderlich/Optional)
   - Dependencies (modules it needs)
   - Dependents (modules that need it)

---

## Compliance Framework Management

### Overview

Manage compliance frameworks (ISO 27001, NIST CSF, BSI IT-Grundschutz, NIS-2, DORA, TISAX, …). The page is titled "Frameworks verwalten".

### Framework Statistics

- **Gesamt verfügbar**: All loadable frameworks
- **Geladen**: Frameworks whose catalogue is in the database
- **Nicht geladen**: Available but not loaded
- **Pflicht-Frameworks fehlen**: Mandatory frameworks not yet loaded

### Loading a Framework

1. Navigate to **Frameworks verwalten** (`/admin/compliance`)
2. Locate framework in "Verfügbare Frameworks"
3. Review framework details:
   - Version
   - Industry (General, Healthcare, Finance, etc.)
   - Regulatory body
   - Mandatory status
4. Click **Framework laden**
5. Wait for loading confirmation
6. Framework requirements will be imported into database (loading is not destructive; a framework that already has requirements is refused)

Framework catalogues and global mappings are shared by every organisation of the instance. With more than one
organisation, only `ROLE_SUPER_ADMIN` loads a framework (or the starter pack) or changes global mappings
(`GlobalCatalogueVoter::WRITE`); with a single organisation the admin may.

### Deleting a Framework

**Warning**: Deleting a framework removes all associated requirements and mappings for every organisation.
Only `ROLE_SUPER_ADMIN` may delete (`ADMIN_GLOBAL_OP`).

1. Locate loaded framework
2. Click **Framework löschen**
3. Confirm deletion in the dialog (second confirmation step)
4. Framework and all related data will be removed

### Viewing Compliance Statistics

1. Navigate to **Framework-Statistiken** (`/admin/compliance/statistics`)
2. Review compliance metrics:
   - Total requirements per framework
   - Assessed requirements count
   - Compliant requirements count
   - Compliance percentage
   - Progress bar visualization

**Compliance Calculation** (this page only):
- **Assessed**: Requirements with at least one control of the current organisation behind them
- **Compliant**: Requirements with at least one such control in status "implemented"
- **Compliance Rate**: (Compliant / Total) × 100%

The fulfilment shown on requirements, dashboards and reports is derived per organisation instead, see
[ERFUELLUNG_AUS_DATEN.md](user-guide/ERFUELLUNG_AUS_DATEN.md).

---

## License Management

### Overview

Track and manage third-party open-source licenses used in the project.

### License Overview

Navigate to **Lizenz** (`/admin/licensing`) to view (any organisation admin):
- Project license information
- Third-party dependency notices (`NOTICE.md`)
- License compliance status

### Generating License Reports

1. Open the license report (`/admin/licensing/report`) or summary (`/admin/licensing/summary`)
2. If the report doesn't exist, a `ROLE_SUPER_ADMIN` clicks **Generate Report** (`POST /admin/licensing/generate`; the file is instance-wide)
3. System runs `scripts/tools/license-report.sh` on the composer dependencies
4. Report includes:
   - License type classification (Allowed, Restricted, Copyleft)
   - Package counts per license
   - Compliance recommendations

### License Categories

| Category | Description | Examples |
|----------|-------------|----------|
| **Erlaubt** | Permissive licenses | MIT, Apache-2.0, BSD |
| **Eingeschränkt** | Conditional use | MPL-2.0, EPL-2.0 |
| **Copyleft** | Requires source distribution | GPL, LGPL |
| **Nicht erlaubt** | Incompatible with project | depends on policy |
| **Unbekannt** | Unrecognized licenses | Custom, proprietary |

---

## User & Access Management

### User Management

**Benutzer** (`/admin/users`). An organisation admin sees and edits the users of the own organisation and its
subsidiaries; a super admin sees all (see [admin/TENANT_SYSTEM.md](admin/TENANT_SYSTEM.md)). Only a super admin
grants `ROLE_SUPER_ADMIN`, `ROLE_GROUP_CISO`, `ROLE_KONZERN_AUDITOR` and `ROLE_ALLOWED_TO_SWITCH`.

#### User Operations

1. **Create User** (`/admin/users/new`)
   - Name, e-mail, password (optional), organisation
   - Without a typed password the person gets an e-mail with a one-time link to set it (valid 7 days). The user
     page has **Einladung senden** to send a new link (it replaces the old one). Accounts with external sign-in
     (Azure, OIDC, SAML) never get one. Needs working mail delivery (`MAILER_DSN`).
   - A password you type yourself (here, when editing another account or in the CSV import) is provisional: after
     signing in, the person can only change it on their profile page or sign out
   - The sign-in page offers **Passwort vergessen?** (link valid 2 hours, one link per 5 minutes)
   - Assign roles (persona roles such as CISO, ISB, DPO, … are set here)
   - Local accounts: second factor, see below

2. **Edit User**
   - Update user information and role assignments
   - **Zugang befristet bis**: from that moment the account can no longer sign in; open sessions and API/MCP access end
     with it (meant for external auditors). A new date reopens it
   - Every new password ends all API tokens, assistant tokens and connected apps of the account
   - Activate/deactivate the account (a deactivated account cannot log in; its API tokens are revoked)

3. **Bulk Actions** (list page, select users)
   - Activate / deactivate
   - Assign role
   - Delete
   - The setup admin and the own account are skipped; accounts the admin may not edit are skipped with a reason

4. **CSV Import/Export**
   - Export user list to CSV (background job; download only by the person who started it)
   - Import users from CSV (`/admin/users/import`), placed in the admin's organisation

#### User Activity

Per user (`/admin/users/{id}/activity`): the audit-log entries this person caused, grouped by date, with a
count per action.

#### SSO link

The user page has an **SSO-Verknüpfung** card to bind, change or remove an account's SSO identity by hand. SSO
providers are configured under **SSO** (`/admin/sso`; SAML in the page itself under `/admin/sso/saml`, super admin only,
see [setup/AUTHENTICATION_SETUP.md](setup/AUTHENTICATION_SETUP.md)); details of the linking rules in
[admin/TENANT_SYSTEM.md](admin/TENANT_SYSTEM.md).

#### MFA Token Management

- **MFA-Tokens** (`/admin/mfa`): all tokens of the users the admin may edit; show, disable, delete
- Per user: `/admin/users/{id}/mfa` lists the tokens (new ones are authenticator app TOTP and backup codes; there is no sign-in path for security keys, SMS or hardware tokens, older records of those types are still shown)
- Resetting a token of a locked-out user from the user page is `ROLE_SUPER_ADMIN` only

#### User Impersonation

Impersonate users for troubleshooting (needs `ROLE_ALLOWED_TO_SWITCH`, which only `ROLE_SUPER_ADMIN` has; a
super admin is never a target, and nobody may become a user with roles they do not reach, `SwitchUserVoter`):
1. Navigate to user details
2. Click **Als Benutzer anmelden** and confirm
3. Session switches to target user; all actions are executed in that user's name and logged
4. Exit impersonation with `/?_switch_user=_exit`

**Security Note**: All impersonation actions are logged in audit log.

### Role Management

**Rollen** (`/admin/roles`). Roles are global (they act in every organisation), so creating, editing and
deleting roles needs `ROLE_SUPER_ADMIN`; organisation admins can view them. System roles cannot be deleted.

#### Role Operations

1. **Create Role**
   - Define role name (names of Symfony roles such as `ROLE_ADMIN` are reserved)
   - Assign permissions

2. **Role Templates** (`/admin/roles/templates`): Auditor, Risk Manager, Compliance Officer, Incident Manager,
   Asset Manager, Read-Only User. Persona roles (CISO, ISB, DPO, …, Leitung) are system roles assigned on the
   user form; see [PERSONA_DASHBOARDS.md](user-guide/PERSONA_DASHBOARDS.md).

3. **Role Comparison** (`/admin/roles/compare`)
   - Compare permissions across roles
   - Identify permission gaps

### Permission Management

**Berechtigungen** (`/admin/permissions`): view system permissions:
- Grouped by category (user, risk, asset, etc.)
- Permission details showing usage in roles
- Permission statistics

### Session Management

**Sitzungen** (`/admin/sessions`): monitor active user sessions:
- Session tracking based on login events
- User activity timeline
- Session termination (requires database session storage). "Sitzung beenden" signs the browser out on its next
  request (`TerminatedSessionSubscriber`); the same holds for sessions closed by the limit of five
  concurrent sessions. Rows the idle cleanup marks `timeout` do not sign anybody out — PHP's own session lifetime
  handles idleness; the last activity is refreshed at most every five minutes.

---

## System Monitoring

### Health Dashboard

**System-Health** at `/admin/monitoring/health` (also `/admin/monitoring/health/json`). Instance operations
(health, schema update, composer install, cache and log clean-up, error log, performance) are `ROLE_SUPER_ADMIN` only.

#### Health Checks

| Check | Description | Status rule |
|-------|-------------|-------------|
| **Database** | Connection and response time | error if `SELECT 1` fails |
| **Disk Space** | Free/used space of the project directory | warning above 90 % used |
| **PHP** | Version, memory limit, required extensions | error if an extension is missing |
| **Symfony** | Framework version, environment, debug flag | informational |
| **Cache / Logs** | Directory writable | error if not writable |
| **Permissions** | Write access of `var/` and upload folders | error on problems |
| **Composer** | Dependencies installed and current | error if not |
| **Environment** | Required environment variables and URLs | error if variables missing, warning on address issues |
| **PHP config** | OPcache and related settings | warning on issues |
| **Sessions / Uploads** | Session and upload directories | warning if not writable |
| **Schema** | Database schema against the entity mapping | status of the schema check |

Several checks offer a fix button (clear cache, rotate logs, fix permissions, composer install, schema update).
Pending migrations and drift are handled in [Quick-Fix](user-guide/QUICK_FIX.md).

#### Performance Monitoring

**Performance-Monitor** (`/admin/monitoring/performance`):
- Requests and active users of the last 24 hours (from the audit log)
- Most frequent actions and entity types
- Memory usage, peak and limit

#### Error Log Viewer

**Fehler-Monitoring** (`/admin/monitoring/errors`):
- Filter by log level, channel, search text and date
- File size and last modification of the log
- Message details

#### Audit Log Integration

The audit log (**Audit-Log**, `/admin/audit-log`, `ROLE_ADMIN`) shows:
- User actions and changes
- Timestamp and user identification
- IP address tracking
- Entity modifications

**Audit-Log-Monitoring** (`/admin/monitoring/audit-log`) adds quick filters (today, week, critical) and
statistics per action and entity type.

---

## Data Management

### Backup and restore

Backups are application-level (JSON), not database dumps, and belong to the organisation of the admin who
creates or uploads them.

1. **Backup & Restore** (`/admin/data/backup`, Admin Panel > System) → **Create Backup** starts an async job.
2. The file lands in `var/backups/` as `backup_YYYY-MM-DD_HH-ii-ss.zip` (`backup.json` plus evidence files) or
   `.json.gz` without files.
3. Download, upload, validate, preview and restore run on the same page (`RestoreService`).

An **organisation restore** (an organisation admin, or a super admin who picks an organisation) changes no
evidence (S26): records that are evidence as a whole (`#[EvidenceRecord]`: audit log, management decisions,
audit freezes, SoA snapshots, policy acknowledgements, four-eyes requests, approval runs, document versions, …)
are neither added, overwritten nor cleared; on every other record the step-written fields
(`#[ApiReadOnlyEvidence]`: approved/reported/closed by and at, risk acceptance, …) and the lifecycle status keep
their live value, and "clear before restore" keeps the records that carry them. A record the restore creates
starts without evidence in the workflow's initial status. The restore log names what was not taken. Only an
**instance restore** by the super admin (no organisation picked) brings evidence back as it is in the file.

Scheduler: `app:backup:create` daily at 02:00, `app:backup:prune` at 02:30 (keeps files of the last 30 days and
always the 10 newest; `--keep-days`, `--keep-last`). CLI: `app:backup:restore`, `app:backup:repair`.

### Data Export

Export application data in JSON or CSV format:

#### Entity Selection

1. Navigate to **Daten-Export** (`/admin/data/export`)
2. Select export format:
   - **JSON**: Preserves data types, recommended for re-import
   - **CSV**: Compatible with spreadsheet applications
3. Select entities to export (checkboxes)
4. Click **Export Selected Entities**
5. Download generated file

**Note**: JSON export maintains entity relationships; CSV does not. To move data between instances use backup and
restore; there is no raw data import page. The spreadsheet wizard below is the way to load records.

### Background jobs

Long admin tasks (backup, exports, data repair) run as asynchronous jobs. After starting one, the progress page
(`/admin/jobs/{id}/progress`) polls the status every 3 seconds; only the person who started a job (or a super
admin) can open its status and download its result. By default the job runs inside the web request after the
response was sent; with `APP_ASYNC_JOB_RUNNER=messenger` a worker (`messenger:consume async`) is needed and
**Queue-Status** (`/admin/queue-status`) shows queue depth and worker heartbeat with a "process queue now" button.
Worker setup: [user-guide/HOSTING_WORKER.md](user-guide/HOSTING_WORKER.md).

### Bulk Import (spreadsheet wizard)

`/{locale}/import/{entityType}` (ROLE_MANAGER) imports CSV/XLSX rows into assets, risks, incidents and the
other schema-driven entity types: upload → column mapping → preview → commit.

- **The preview shows what the commit does.** Validation, the match against existing records (update vs. new)
  and the mapping all read the columns as you mapped them in step 2, so a renamed column is checked, not skipped.
- **Value rules per field kind:**
  - choice fields (e.g. risk `treatmentStrategy`, incident `severity`): one of the listed values,
    case-insensitive; any other value is a row error in the preview.
  - decimal fields (CVSS score, square metres, objective target/current value, financial impact per
    hour/day): a number with a dot as decimal separator (`7.5`); text is a row error.
  - dates: `YYYY-MM-DD`, `DD.MM.YYYY` or `DD/MM/YYYY`; an unreadable date is a warning and the field is skipped.
- **A row is written completely or not at all.** If one value of an update row is refused, none of its
  fields change; the row appears as error in the result and in the error CSV.
- **Failures:** pressing "Import starten" twice or a failed commit shows a message and opens the status page.
  A failed commit always ends in status *failed* with the error on the status page — also after a database
  error — never stuck in *committing*. Upload the file again to retry.

### Compliance mapping CSV import

`/admin/import/compliance` (CSV `csv_generic_v1`) accepts the same values as the mapping form:

| Column | Allowed |
|---|---|
| `mapping_percentage` | whole number 0–150 (101–150 = exceeds) |
| `mapping_type` | `weak`, `partial`, `full`, `exceeds` (case-insensitive) |
| `confidence` | `low`, `medium`, `high` (case-insensitive) |

Rows with another value are shown as error in the preview ("Ungültiger Wert") and skipped on commit with
`Line N: invalid <column>`; the other rows are imported. The catalogue import is shared data: with more than one
organisation only `ROLE_SUPER_ADMIN` uses it.

---

## Best Practices

### Security

1. **Access Control**
   - Limit `ROLE_ADMIN` assignment to trusted users and `ROLE_SUPER_ADMIN` to the instance operators
   - Regularly review admin user list
   - Enable MFA for all admin accounts

2. **Audit Logging**
   - Regularly review audit logs for suspicious activity
   - Monitor failed login attempts
   - Track user impersonation events

3. **Data Protection**
   - Create backups before major system changes
   - Store backups securely (encrypted, off-site); `var/backups/` is outside the web root
   - Test backup restoration periodically

### Module Management

1. **Dependencies**
   - Review dependency graph before deactivating modules
   - Test functionality after module activation
   - Import sample data for testing new modules

2. **Sample Data**
   - Use sample data only in development/testing environments
   - Do not import sample data in production
   - Review sample data content before import

### Compliance Management

1. **Framework Selection**
   - Load only relevant frameworks for your organization
   - Prioritize mandatory frameworks first
   - Review framework requirements before loading

2. **Assessment Workflow**
   - Complete compliance assessments regularly
   - Update mappings when controls change
   - Monitor compliance statistics dashboard

### Performance

1. **Monitoring**
   - Check system health daily
   - Address warnings promptly
   - Monitor disk space usage

2. **Optimization**
   - Clear cache periodically
   - Rotate log files
   - Archive old audit log entries

---

## Troubleshooting

### Common Issues

#### 1. Module Activation Fails

**Symptoms**: Error message when activating module

**Causes**:
- Missing dependencies
- Database migration required
- Insufficient permissions

**Solutions**:
- Check dependency requirements
- Apply pending migrations (`/quick-fix` or `php bin/console doctrine:migrations:migrate`)
- Verify file permissions

#### 2. Framework Loading Fails

**Symptoms**: Framework doesn't appear as loaded after clicking "Load Framework"

**Causes**:
- Database connection error
- Framework loader not registered ("Framework not found")
- Framework already loaded with requirements
- Account without the right to load shared catalogues (multi-organisation instance: super admin only)

**Solutions**:
- Check database connection in `.env`
- Verify the framework is listed under "Verfügbare Frameworks"
- Review error logs for details

#### 3. Backup Creation Fails

**Symptoms**: The backup job ends in status *failed*

**Causes**:
- `var/backups/` not writable or disk full
- Job interrupted (PHP-FPM worker killed)

**Solutions**:
- Check permissions and free space of `var/backups/`
- Read the error on the job status page and in `var/log/`
- Run `php bin/console app:backup:create` on the CLI

#### 4. License Report Generation Fails

**Symptoms**: "License report not found" or generation error (generation is super admin only)

**Causes**:
- `license-report.sh` script not found
- Composer not installed
- Script permissions

**Solutions**:
- Verify `license-report.sh` exists at `scripts/tools/license-report.sh`
- Run `composer install`
- Make script executable: `chmod +x scripts/tools/license-report.sh`

#### 5. MFA Reset Doesn't Work

**Symptoms**: User still cannot login after MFA reset

**Causes**:
- Browser cache
- Session not cleared
- Token deletion failed

**Solutions**:
- Clear browser cache and cookies
- User should try incognito/private mode
- Verify tokens deleted in database:
  ```sql
  SELECT * FROM mfa_tokens WHERE user_id = X;
  ```

### Getting Help

1. **Check Logs**
   - Application logs: `var/log/dev.log` or `var/log/prod.log` (also in the Fehler-Monitoring page)
   - Web server logs: `/var/log/nginx/error.log` or `/var/log/apache2/error.log`

2. **Error Details**
   - Enable debug mode (development only): `APP_DEBUG=1`
   - Check Symfony profiler toolbar for detailed error traces

3. **Database Verification**
   ```bash
   # Check database connection
   php bin/console doctrine:query:sql "SELECT 1"

   # Verify migrations
   php bin/console doctrine:migrations:status
   ```

4. **Clear Cache**
   ```bash
   php bin/console cache:clear
   ```

---

## Appendix

### Keyboard Shortcuts

⌘K / Strg+K, ⌘P / Strg+P or `/` open search and commands; `?` lists all shortcuts.

### API Endpoints

Admin endpoints (session-based, `ROLE_ADMIN`; loading frameworks needs the shared-catalogue right, deleting and generating the licence report `ROLE_SUPER_ADMIN`):

| Endpoint | Method | Description |
|----------|--------|-------------|
| `/admin/compliance/frameworks/available` | GET | List available frameworks |
| `/admin/compliance/frameworks/load/{code}` | POST | Load compliance framework |
| `/admin/compliance/frameworks/delete/{code}` | POST | Delete compliance framework |
| `/admin/licensing/generate` | POST | Generate license report |

**Authentication**: Session-based (cookie)
**CSRF Protection**: Required for POST requests

### Command line

Everything below also exists in the UI except the first two commands (shell access is the authorisation).

| Command | Purpose |
|---------|---------|
| `app:user:grant-super-admin <email> [--yes]` | Make an account instance operator (audit-logged) |
| `app:setup-permissions` | Seed roles/permissions; creates the initial admin (`--admin-email`, `--admin-password`, `--reset`) |
| `app:backup:create` | Backup (`--tenant`, `--include-audit-log`, `--include-user-sessions`, `--include-files`, `--notify`, `--json`) |
| `app:backup:prune` | Delete old backups (`--keep-days` 30, `--keep-last` 10, `--dry-run`) |
| `app:backup:restore <file>` | Restore (`--dry-run`, `--best-effort`, `--clear-before-restore`, `--skip-entities`, `--tenant`, `--json`) |
| `app:backup:repair <file>` | Salvage a malformed backup (`--output`, `--dry-run`, `--json`) |
| `app:schema:reconcile` | Align the schema with the entities (`--dry-run`); in the UI via Quick-Fix |
| `app:generate-regulatory-workflows` | Align approval-chain rows with the YAML (`--dry-run`) |
| `app:data:cross-tenant-user-links` | Report links to users of another organisation |

### File Locations

| Purpose | Path |
|---------|------|
| Backups | `var/backups/` |
| Logs | `var/log/` |
| Cache | `var/cache/` |
| License Report | `docs/reports/license-report.md` |
| Module Config | `config/modules.yaml` |

---

## Quick-Fix (schema upgrade without CLI)

After a code update without migrations the app redirects schema errors to `/quick-fix` (pending migrations,
schema reconcile, data repair). Settings: `/admin/quick-fix-settings`. Guide:
[QUICK_FIX.md](user-guide/QUICK_FIX.md).
