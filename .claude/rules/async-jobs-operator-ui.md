---
paths:
  - "src/Job/**"
  - "src/Service/Job/**"
  - "src/Message/**"
  - "src/MessageHandler/**"
  - "src/Controller/Admin/**"
---

## Operator-UI (CLI-Vermeidung)

Self-hosted-Operator hat `/quick-fix` als Web-UI fuer:
- Pending-Migrations anwenden (mit Auto-Chain Reconcile bei non-destructive Drift)
- Schema-Drift reconcilen (mit destructive-Confirm-Checkbox bei DROP/TRUNCATE)
- DataRepair: Orphans assignen, Tenant-Mismatches fixen, Duplikate bereinigen
- "Alles-Sicher-Reparieren" Convenience-Button

CLI nur fuer destructive-edge-cases wenn UI-Auto-Recovery scheitert. Doku:
`docs/user-guide/QUICK_FIX.md`.

## Async Admin Jobs

Long-running admin tasks (> PHP-FPM 30 s limit) run asynchronously and report
status via `var/jobs/<uuid>.json`. The frontend polls
`GET /admin/jobs/{uuid}/status` every 3 s (Stimulus `async-job` controller).

**Two execution strategies, chosen by the `app.async_job.runner` parameter:**

| Strategy            | Use when                              | Worker needed? |
|---------------------|---------------------------------------|----------------|
| `in_request` (default) | Shared hosting / no shell access     | No — uses `fastcgi_finish_request()` |
| `messenger` (opt-in) | Multi-server / dedicated worker box  | Yes — `messenger:consume async` |

Switch via env: `APP_ASYNC_JOB_RUNNER=messenger`.

### In-request runner (default — shared-hosting friendly)

The runner flushes the response to the browser, calls
`fastcgi_finish_request()` (or `litespeed_finish_request()`), then keeps the
PHP-FPM worker executing the job until completion. Falls back to synchronous
execution under CLI / non-FPM SAPIs so phpunit + console commands work
unchanged.

`InRequestJobRunner` lives at `src/Service/Job/InRequestJobRunner.php`.
The detach helper is shared with the setup-wizard via
`App\Controller\Trait\DetachableResponseTrait`.

### Adding a new async admin job

1. Create `src/Job/MyJob.php` implementing `App\Job\AsyncJobInterface`
2. Inject services via constructor (autowired automatically)
3. Implement `run(JobContext $ctx)` — call `$ctx->progress()` and `$ctx->message()`
4. In the controller — use the **`AsyncJobDispatcher` facade** (P-16, since
   2026-05-23) for the canonical PRG-redirect pattern:
   ```php
   return $this->asyncJobDispatcher->dispatchWithProgress(
       request: $request,
       jobClass: MyJob::class,
       jobArgs: ['myArg' => $val],
       jobName: 'admin.my_job',
       payload: ['_label' => '…', '_subtitle' => '…'],
       returnUrl: $this->generateUrl('admin_my_index'),
       downloadRoute: 'admin_my_download', // exports: stores `_download_url` with the job id
   );
   ```
   For the rare case where you need direct template rendering (non-Turbo /
   XHR JSON envelope / payload-patching with the freshly-minted UUID), drop
   to the lower-level primitives:
   ```php
   $jobId = $this->jobStatusService->create('admin.my_job', $payload);
   $response = $this->render('...progress.html.twig', [
       'jobId' => $jobId, 'cancelUrl' => '...',
   ]);
   return $this->jobDispatcher->dispatch(
       MyJob::class,
       ['myArg' => $val],
       $jobId,
       $response,
       $request->getSession(),  // released early so polling does not block
   );
   ```
5. Include `_async_job_progress.html.twig` in the progress template (only
   needed for the rare direct-render variant — `dispatchWithProgress()`
   redirects to the shared `admin_job_progress_page` route).

**Critical ordering invariant:** `$this->render(...)` MUST come before
`$jobDispatcher->dispatch()` — the response body must exist when the runner
flushes it.

**Jobs must NOT depend on request-bound services** (Session, Request,
FlashBag, TenantContext-via-request). After `fastcgi_finish_request()` the
session is read-only and the original request is gone. Pass everything you
need (tenantId, userId, …) through `$args` at dispatch time — see
`ExportRisksJob` as the reference pattern. The shared EntityManager
keeps working after detach.

**Language (W10):** `JobDispatcher` stamps the dispatching person's locale into the args (`locale`, a job may
name its own) and both runners run the job under `LocaleSwitcher` (`App\Service\Job\JobLocale`); scheduled
report attachments render in the schedule's language (`Report\ScheduledReportAttachment`). PDFs carry
`<html lang="{{ app.locale }}">` (not `app.request.locale`: jobs have no request) and no text outside `|trans`
(Gate 102, `check_pdf_i18n.py` + `tests/Contract/ExportLocaleContractTest`).

**Tenant scope + ownership (security):** jobs that read tenant data take the
scope from `JobTenantScope::argsForCurrentUser()` at dispatch and call
`JobTenantScope::resolve($ctx)` in `run()`, passing the tenant into every
query — never rely on the Doctrine tenant filter (unarmed outside
kernel.request) and never fall back to `findAll()`. `JobStatusService::create()`
records the dispatching user + tenant; every download / status endpoint for a
job id carries `#[IsGranted(AsyncJobVoter::ACCESS, subject: 'id')]` (owner or
SUPER_ADMIN only).
Code that needs an organisation in `TenantContext` (services reading it, the audit log) scopes it with
`TenantContext::runAs($tenant, fn)` / `runWithoutOrganisation(fn)`, which put the previous state back —
the worker runs the next command in the same container; it resets the context after every message
(`TenantContextResetSubscriber`). A bare `setCurrentTenant*()` / `setNoOrganisation()` fails Gate 97
(PHPStan rule `TenantPinRestoreRule`, T4) unless it sits in a restoring `finally` or carries `// @tenant-pin-ok: <reason>`;
`tests/Scheduler/ScheduledCommandsTenantIsolationTest` runs every scheduled command in one kernel (S23).

### Advanced — Messenger worker (opt-in, for dedicated infra)

Set `APP_ASYNC_JOB_RUNNER=messenger` to route `ExecuteJobMessage` through
the doctrine async transport. Worker start:

**When running in Messenger mode:** Worker-Health-UI at
`/admin/queue-status` (route `admin_queue_status`) shows queue depth + last
heartbeat + "Process queue now" emergency-trigger button. Shared-hosting
users without shell access can use the cron pattern documented in
`docs/user-guide/HOSTING_WORKER.md`. **Default in-request runner needs none
of this — only Messenger mode does.**

```bash
# Dev
php bin/console messenger:consume async --time-limit=300 -vv

# Production — systemd unit
# /etc/systemd/system/isms-worker.service
[Unit]
Description=Little ISMS Helper Messenger Worker
After=network.target

[Service]
User=www-data
WorkingDirectory=/var/www/isms-helper
ExecStart=/usr/bin/php bin/console messenger:consume async --time-limit=3600 -vv
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
```

```bash
systemctl enable isms-worker && systemctl start isms-worker
```

### Key files

- `src/Service/Job/AsyncJobDispatcher.php` — P-16 boilerplate-reduction facade (use this for new endpoints — replaces the 5-step ritual with one call)
- `src/Service/Job/JobDispatcher.php` — lower-level dispatch primitive controllers inject
- `src/Service/Job/InRequestJobRunner.php` — default strategy (FCGI detach)
- `src/Service/Job/MessengerJobRunner.php` — opt-in Messenger strategy
- `src/Service/Job/JobStatusService.php` — file-based status store
- `src/Job/AsyncJobInterface.php` + `JobContext.php` — contract + context
- `src/Message/Job/ExecuteJobMessage.php` — Messenger envelope (opt-in path)
- `src/MessageHandler/Job/ExecuteJobHandler.php` — worker handler
- `src/Controller/Admin/JobStatusController.php` — polling endpoint
- `src/Controller/Trait/DetachableResponseTrait.php` — buffer-drain + FCGI helper
- `templates/_components/_async_job_progress.html.twig` — progress partial
- `assets/controllers/async_job_controller.js` — Stimulus polling controller
