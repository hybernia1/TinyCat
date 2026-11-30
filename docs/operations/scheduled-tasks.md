# Scheduled tasks

Core provides the `cleanup` and `site-health` tasks. Modules can register additional tasks through Core/Tasks. For Social imports, see the [Social module guide](../../modules/Social/README.md#bots-and-feed-imports).

## CLI scheduling

Run commands from the installed application's root:

```bash
php scheduled-tasks.php --task=site-health
php scheduled-tasks.php --task=cleanup --cleanup-batch=500
```

Keep independent tasks in separate scheduler entries. For example, run cleanup hourly and site health daily:

```cron
17 * * * * php /path/to/tinycat/scheduled-tasks.php --task=cleanup --cleanup-batch=500
30 3 * * * php /path/to/tinycat/scheduled-tasks.php --task=site-health
```

Every task has its own lock. `--task=all` runs the tasks available to the installation.

## Cleanup

Cleanup removes avatars belonging to deleted users after 24 hours, known abandoned upload/cache temporary files after 48 hours, and obsolete update work files under the updater lock. Avatar recovery backups and unrelated files are preserved. Rate-limit buckets are retained for at least 24 hours and twice the longest policy window. Image and cache scans checkpoint their position and bound inspected entries as well as deletions; `has_more` can therefore mean that inspection is still in progress, even when nothing was removed. Directory enumeration can revisit entries after concurrent filesystem changes; subsequent complete passes reconcile them.

Each cleanup participant receives its own batch; pending work in one does not stop the others. Temporary-file cleanup shares its inspection budget across registered directories and reuses capacity left by empty or completed directories in the same invocation. Busy directories keep their scan cursors, and budgets smaller than the directory count rotate their starting point. Filesystem scan results show processed entries alongside changes in the run detail.

Update backup retention protects the verified snapshot referenced by the latest completed deployment for one-step rollback. Superseded managed snapshots can retire after that replacement commits; failed or unverifiable current operations prevent retirement. Maintenance mode and an active updater block cleanup. See [backup retention](updates.md#scheduled-backup-retention) for configuration and legacy-backup rules.

## Site health

Site health is a standard scheduled task. Its runs are listed on **Tasks**, filtered to `site-health` (`/admin/cron?task=site-health`); the shared run detail includes the individual checks and measurements. The header action opens connection and scheduling instructions in an on-demand modal. Dashboard and notification links open the relevant run modal directly. Schedule `site-health` once a day, for example `php scheduled-tasks.php --task=site-health` or the HTTPS Basic URL `/api/scheduler/triggers/site-health`. The existing POST/Bearer scheduler API accepts `task=site-health` too. Repeated scheduled calls on the same application-local calendar day are skipped. Manual checks use `POST /api/site-health/checks` with administrator authentication and CSRF, and can run again immediately. Every completed check sends an in-app notification to each active administrator; no email is sent.

Checks cover database connectivity, a cache round trip and configured cache availability, storage/upload write-and-read probes, free disk space, required PHP extensions, recent scheduled task executions and update maintenance state. A completed inspection can report OK, warning or critical independently of cron execution success. Results older than 36 hours and failed latest inspections are shown as unknown. This is internal diagnostics: a total application/database outage cannot reliably record or send its own notification and requires external uptime monitoring.

An anonymous HTTP GET also measures the configured `app.url` homepage: TTFB, elapsed request time, DNS/TCP/TLS setup, HTTP status, received bytes and transfer completeness. Responses and headers are discarded. No session, cookies or authorization are forwarded; redirects and proxy use are disabled and TLS certificates remain verified. This server-side sample is not a visitor percentile or a browser page-load measurement. Self-requests need another available web worker; prefer running the health task from CLI on a single-worker installation.

Set the canonical website address in **Admin → Settings → Site → Website URL**. This stored `app.url` overrides the server configuration for both absolute links and health probes. An empty override falls back to `config.php`. Only HTTP(S) URLs without credentials, query strings or fragments are accepted.

Configure `health.http` in `config.php`: `enabled` (default `true`), `ttfb_warning_ms` (`800`), `ttfb_critical_ms` (`1800`), `total_warning_ms` (`2000`), `total_critical_ms` (`4000`) and `timeout_ms` (`5000`, clamped to 1000–30000). A threshold is exceeded strictly above its value. Threshold ordering is normalized. HTTP 4xx/5xx, transport failures, timeouts and incomplete oversized responses are critical; unfollowed redirects are warnings. Missing configuration is explicitly unmeasured. Timings and the limits used are stored together in run history, so changing limits never rewrites older results.

## HTTP scheduling

When command-line scheduling is unavailable, use the protected HTTP endpoint shown in **Admin → Scheduled tasks**:

```bash
curl -X POST -H "Authorization: Bearer TOKEN" "https://example.test/api/scheduler/executions?task=cleanup"
```

For URL-only hosting schedulers such as Webglobe, use `https://example.test/api/scheduler/triggers/cleanup` with HTTP Basic authentication: username `scheduler`, password equal to the cron token. HTTPS is required. GET runs the selected task with default options; HEAD only verifies availability. The token never belongs in the URL.

An authenticated `GET /api/scheduler/health` checks connectivity without running a task. HTTP calls require the `Authorization: Bearer TOKEN` header. Query-string tokens are not accepted. The old HTTP `/scheduled-tasks.php` endpoint returns 410; the file remains the CLI entry point. CLI output uses the same JSON envelope as the API.

