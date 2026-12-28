# TinyCat HTTP API

Core owns authentication, accounts, scheduling, settings and technical endpoints.
Social is optional and owns profiles, follows, posts, discussions and moderation.
Blog and its article/source endpoints are absent from current distributions.
Owners register data resources through the common authorized JSON transport.

Functional modules declare a metadata-only `httpNamespace`. Their APIs use
`/api/<httpNamespace>/...` and administration uses `/admin/<httpNamespace>/...`.
Social owns `/api/social/bots`, `/api/social/moderation`, `/api/social/statuses`,
`/api/social/profiles`,
`/api/social/search/suggestions`, `/api/social/pages` and `/api/social/sidebar`.
The old unprefixed domain API families are retired, without redirecting mutations.
Only the two previously published GET resolvers `/api/statuses/{id}/links/{hash}`
and `/api/statuses/{id}/comments/{commentId}/links/{hash}` retain the same
visibility checks, JSON/native navigation policy and handler as their canonical
Social counterparts. They do not expose status reads or mutations.
Deploy matching clients and reload previously loaded clients when upgrading.
Core `/api/users`, `/api/notifications`, `/api/settings`, `/api/scheduler`,
`/api/search` and technical `/api/site` resources retain their existing ownership.
Authorization remains per operation: reporting a post is a user operation;
reviewing reports and managing blocked URLs require an administrator.

The mandatory framework registers core routes; explicitly activated modules register their own API and page routes from their manifests.
`App/Core/Http/Api.php` only receives registrations and handles authentication, CSRF,
request parsing and JSON serialization. There is no filesystem route discovery.

Plain arrays returned by API handlers are resource data, including any domain
fields named `message`, `code` or `pagination`. Use an explicit `Result` for
transport metadata; `Result::from()` explicitly adapts flattened owner results.
Validation raises the common public HTTP failure instead of terminating the caller.
Native router handlers render their own responses and do not infer JSON resources.

All application APIs use the same JSON transport. `App/Core.php`,
`App/functions.php` and the central domain `App/Api.php` have been removed.
Modules own their routes; the entry point only composes and dispatches the app.

`tinycat.accounts` owns authentication, account management, administration and
avatars under the existing `/api/users/...` URLs. `tinycat.social` owns public profiles and follows under `/api/social/profiles` and its own author feeds. An Accounts-only assembly omits social
endpoints and public profile URLs; product composition supplies those URLs when
available. Account component IDs and API response codes remain stable.

Social owns status persistence, comments, reactions, tags, links and media in
its own tables. Core supplies technical text, link, feed, file and UI mechanisms without domain tables. Different module resources resolve separate ID spaces;
the same numeric ID can legitimately exist in both. The former Publishing and
Status migration stream names remain historical identities, not activatable modules.

## JSON contract

Public HTML supports explicit language prefixes, for example `/pl/status/123`.
API routes retain their global `/api/...` addresses. Clients on a prefixed page
send `X-TinyCat-Locale: pl` to keep server messages and navigation URLs in that
interface language. The header accepts shipped locale codes and never modifies
profile preferences. `/api/social/pages?path=/pl/status/123` also accepts a prefixed
public path; its explicit language takes precedence over the header. Service URLs
and RSS remain unprefixed, and prefixed API aliases return 404.

```json
{"ok":true,"status":200,"code":"ok","params":{},"message":null,"data":{},"meta":{}}
```

All API endpoints return resource data only. `view=html`, `format=html`, HTML Accept
headers and `X-TinyCat-View` do not change their representation. Responses never
contain HTML fragments, modal markup, DOM selectors or CAPTCHA markup. A user's
literal text may contain `<` and `>`; clients must render it with DOM text APIs.
Messages appear once, in the envelope. Lists use `data.items` and `meta.pagination`.

Every outcome uses top-level `code` and `params`; `message` is a readable fallback.
Domain codes are stable API identifiers, independent of translation identifiers.
Exception classification follows the [error handling contract](../contracts/error-handling.md).
Only an explicit `TinyCat\Http\HttpException` carries a safe public status,
code, message and details. Other uncaught exceptions produce HTTP 500 with
`server_error`; their numeric exception code is not an HTTP status. Expected
validation continues to use the shared validation response. Technical details
are exposed only with `app.debug = 'on'` and logged with `'log'`.

Errors add `error.details`. Validation fields live only at
`error.details.errors`, with lists of `{code, params, message}` issues. Issue params
include the field name. The former `error.code` path and string-only field issues
are replaced by this contract; bundled clients are updated together with the API.

Resources return domain states, allowed option values, counts, ISO timestamps and
content, rather than translated labels or translation keys. Shared module
components supply localized labels, icons, accessible names and date formatting
for both initial HTML and AJAX. API serialization rejects presentation fields.
Module-owned code-to-translation maps travel in external hashed assets. Clients
use their current catalog and preserve server fallbacks for unknown codes.

Administration reuses the dashboard's `ui/dashboard-metrics`, the shared
`ui/status-badge` and `ui/notice` components, and existing card, badge, alert and
grid styles. Semantic colors come from the theme variables. Keep task-specific
data in module components rather than creating parallel page-specific styles.
Resource details use `ui/modal-trigger` icon buttons and the standard modal
transport; Site health reuses the scheduler run-detail API and modal. PHP and
browser renderers consume the same component definitions.

CAPTCHA failures include `error.details.captcha` with `enabled`, `provider`,
`site_key`, `context` and `refresh`. No secret key is exposed.

## Shared input validation

Owner editor resources expose `data.constraints`, derived by
`Validator::constraints()` from server rules. Field data contains `type`,
`required`, `nullable`, optional `values`, numeric `min`/`max`, Unicode
`min_length`/`max_length`, array `min_items`/`max_items`, and `max_bytes`.
These are data constraints, not component definitions or authorization decisions.
Social source management publishes its own constraints; source names and
publication templates retain their byte limits. Creation and editing share
the same rules, and invalid writes preserve stored content.

Owners prepare payloads before `Validator::validated($rules, $prepared)` and reuse
the same rules for persistence and imports. `max_bytes` reports a stable
`validation_max_bytes` field issue. Shared forms enforce Unicode and byte bounds
without truncating drafts; server validation remains authoritative.

`Request::validated()` applies the core validator and returns only declared,
present fields, without coercing their values. Body values have the same
precedence over query values as `Request::input()`. Form integer strings remain
strings; `integer` rejects booleans, floats and composite values. Numeric rules
reject non-finite values, and enum rules reject composite values without PHP
diagnostics. Declare the expected type together with an enum rule.

Invalid input uses HTTP 422 and the existing `validation_error` envelope. The
core sets each issue's `params.field` from its actual field map and enforces
stable issue codes, independent of translation keys. A malformed validation
definition is an implementation error with HTTP 500, even if the optional input
field is absent. The module still owns object authorization, database constraints
and domain rules, and reports field rejections through the same core transport.

## Installation and scheduled execution

All HTTP operations enter the front controller and module-owned routes. The shared
API transport parses requests, applies the selected access policy and serializes
the same envelope. Browser writes require CSRF. Scheduler automation instead uses
the `scheduler` access policy with an `Authorization: Bearer TOKEN` header; cookies,
query tokens and alternate token headers cannot replace it. The scheduler token is
created or rotated explicitly through the administrator-only token API.

| Method | Path | Access |
| --- | --- | --- |
| GET | `/api/installation` | Public safe setup status, no credentials |
| POST | `/api/installation/steps/{step}` | Public, CSRF, installation must be open |
| GET / HEAD | `/api/scheduler/triggers/{task}` | HTTPS HTTP Basic: username `scheduler`, cron token as password; GET executes one task, optional `batch` for feeds and cleanup; HEAD never executes |
| GET | `/api/scheduler/health` | HTTPS Scheduler Bearer token, no execution |
| POST | `/api/scheduler/executions` | HTTPS Scheduler Bearer token |
| GET | `/api/site-health` | Administrator, latest diagnostic and recent history; no execution |

Both scheduler credential transports require HTTPS, reject cross-site browser
requests and use private no-store responses. Proxy scheme handling follows the
shared trusted-proxy policy. A feed batch reports `has_more` while eligible due
sources remain, and `not_due` when no source was selected. Skipped invocations do
not count as fresh successful work in scheduler health checks.

Accepted lock-owning invocations, including `not_due`, are recorded in
`scheduler_runs`; validation/deployment rejection and `already_running` do not
create a run. Top-level `count`, `changed`, and `has_more` are authoritative and
replace conflicting values in callback summaries before returning and storing.
`completed` and `has_more` indicate successful activity for scheduler health;
only a full cleanup traversal without errors or remaining work advances its
hourly interval, measured from the traversal's start (epoch seconds).

Durable owner progress lives in `summary.checkpoint`, interpreted only by its
owner. Checkpoint writes require an existing `running` record; an identical
write is idempotent, while a missing or finished run raises an error (and rolls
back the Health notification transaction). Cleanup saves `next_task` before every part, preserving
`last_completed_start`; it updates the latter only after all parts complete.
Targeted maintenance does not advance either full-traversal marker. A crash after
that marker but before finalization does not repeat the traversal within the hour.
A crash before the marker may repeat maintenance: filesystem and external effects
are not an atomic transaction with history. Existing file-sweep cursors remain
independent.

Health commits `checkpoint.completed_day` (the application-local day captured
before probes), the sanitized `health` report and DB notifications together.
A manual run also marks that day. A later runner-finalization failure preserves
this committed state and a scheduled retry returns `not_due` without new notices.
The detail shows completed diagnostic work separately from the execution status.
This does not promise atomic delivery of arbitrary external effects.

The old `cron.cleanup_last_run`, `cron.cleanup_next_task` and
`health.last_completed_day` settings no longer affect scheduling. The checkpoint is the only progress
source even if later runs fail or skip. Without a checkpoint cleanup is due
from the registered initial task and health has no completed day. Old settings
are left untouched; `cron.token` stays configuration.
The support schema v7 migrates existing run counters without rewriting historical JSON.
New runs store `count`, `changed` and `has_more` in `items_count`, `changed_count`
and `has_more`, respectively, in the same write as the owner diagnostics. A missing
counter is distinct from zero. History lists select only the two displayed counters;
detail reads reconstruct the canonical summary, including the boolean `has_more`.
Options, checkpoints and task-specific diagnostics are not read by the list.
Skipped `not_due` runs expire after 24 hours; other finished runs expire after 14 days.
Retention preserves each task's latest
checkpoint plus its latest `completed` and `has_more` records (at most three
protected old state rows, possibly overlapping), including inactive owners.
Running rows are excluded. Bounded maintenance reconciles abandoned rows only
after acquiring their existing task lock; locks owned by any connection, including
the current one, exclude recovery. Start under that same lock also reconciles
older unfinished runs. Interrupted runs retain a null `finished_at`: the actual
termination instant is unknown. Ordinary history readers perform no recovery.

New feed runs store aggregate source outcomes and rejection counts by reason.
Up to 20 rejected-item examples share a 16 KiB JSON budget. Per-source results
are read on detail from bot_source_runs (historical name, status, items seen,
imported and rejected counts, milliseconds, error stage and sanitized error).
Old embedded snapshots still render. Deleting a source detaches it without
erasing linked diagnostics. Scheduler retention releases these rows; cleanup
then removes detached rows, errors and interruptions older than 14 days and
successes beyond the latest 20 per source. Linked runs count toward the cap
but remain available while their parent exists. The retry streak is stored
on the source, capped at three for the 8x backoff, and reset on success or edit.

Cleanup results are keyed by maintenance ID. The batch is in the run options,
progress in the checkpoint, and completion follows from error and has_more.
Health uses changed for the notification count. Oversized optional diagnostics
are marked diagnostics_truncated; checkpoints are never silently shortened.

Hosting web-cron accepts a flat optional `batch` query parameter with the same
HTTP Basic credentials:

| URL | Meaning | Default / limits |
| --- | --- | --- |
| `/api/scheduler/triggers/cleanup?batch=5000` | Batch per cleanup subtask | Default 500; allowed 500, 1000, 2500, 5000 |
| `/api/scheduler/triggers/feeds?batch=50` | Maximum feed sources processed | Default 20; clamped to 1–100 |

The task-specific aliases `cleanup_batch` for cleanup and `bot_limit` for feeds
are also accepted. Supplying both `batch` and its task-specific alias is rejected.
Task IDs use `[a-z][a-z0-9_.-]{0,39}` consistently in registration, HTTP and
the CLI `--task=ID` form; `all` is reserved for aggregate execution.
Each owner declares its optional `batchOption` and normalization policy.
Parameters are normalized once before execution and the effective values are
stored in run history. Explicit source selectors must be positive integers.
Other integer cleanup values normalize to 1000, matching POST execution options.
Non-integer and array values are rejected before execution. `site-health` has no
batch and rejects this parameter. Other query parameters do not override the task
or its execution mode. HEAD probes never execute work.
The hourly cleanup interval remains in effect. Duplicate bot-post merging keeps
its independent limit of 500 copies per invocation. POST execution options retain
their existing task-specific names.

New administrator clients execute diagnostics through
`POST /api/scheduler/tasks/site-health/runs`, just like other tasks.
`GET /api/site-health` interprets canonical Tasks history for the dashboard; it
owns no run store. The removed `/api/site-health/checks` write adapter has no
route. The built-in diagnostic task lives in `Core/Tasks/Health`, cleanup in
`Core/Tasks/Cleanup`; both register through the Tasks provider. The lazy Health
detail callback supplies data to the shared run modal and detail table, including
existing persisted reports. Health has no asset catalog or independent provider. The existing `tinycat.health`
capability ID remains metadata only for signed descriptors and supported updaters;
Tasks owns its runtime, resources and contributions.

`site-health` is a daily scheduler task, distinct from the scheduler connectivity
probe `/api/scheduler/health`. It accepts no task options. Each completed check
records sanitized per-check outcomes (`id`, `status`, `duration_ms`) under the
scheduler result's `summary.health` and sends an in-app system notification to
each active administrator. Ordinary users, bots and inactive administrators are
excluded. Scheduled calls on the same application-local calendar day return
`not_due`; a manual check may run again. Unknown, stale and failed execution
states are distinct from healthy results. Findings use `ok`, `warning` and
`critical`; finding a problem still represents a completed inspection.

Checks also carry `metrics` and `limits` objects (empty for legacy checks).
The `http` check records `ttfb_ms` (null when unavailable), `total_ms`, `dns_ms`,
`connect_ms`, `tls_ms`, `http_status`, `bytes`, `complete` and a sanitized `error`
identifier. Timings are milliseconds. `connect_ms` and `tls_ms` are individual
setup phases; TTFB is cumulative from the start of the request. Each historical
inspection keeps its original limits; `/api/site-health` includes its HTTP
measurement under each history item's `http` field. Older runs may have no HTTP
measurement. No response body, headers, credentials or raw transport errors are
stored. `health.http` configuration controls thresholds and timeout; the target
is exclusively the canonical `app.url`, never a URL supplied by an API caller.

Scheduler findings in health reports retain per-task reason codes (`ok`, `missing`,
`stale`, `failed`, `interrupted`) under `metrics`, with maximum successful-run age
in seconds under `limits`. Historical reports retain their original findings;
reports created before this diagnostic detail was available are not reconstructed
from current scheduler state.


Installation steps are `language`, `db`, `tables` and `admin`. Each accepted step
returns `data.step` and `data.redirect`. Validation stays in the JSON envelope;
passwords and database credentials never appear in resource data. Setup routes
work before the database exists and are exempt from the normal database-readiness
gate. After installation, `/install` and the entire `/api/installation` namespace return
404 for every method, including requests with an administrator session or valid
CSRF token. The successful final step redirects directly to `/admin`. `/install`
only renders the API-backed wizard before setup is complete.

Scheduled execution accepts `task=feeds|cleanup|all` and an `options` object, for
example `{"task":"feeds","options":{"bot_limit":20}}`. Every selected task and
option is validated before any task starts. Existing locks, bounded options and
history recording are shared with manual administration and CLI. Health returns
`data.available_tasks`; execution returns `data.tasks`. Invalid input returns
400/422; failed execution returns 500 with `error.details.execution`.

`php scheduled-tasks.php` is a CLI adapter for the same execution service. It uses
the same JSON envelope, with exit codes 0 (success), 1 (execution failure) and
2 (invalid arguments). The CLI script has no HTTP endpoint; use the scheduler API for HTTP calls.

Public pages, images, RSS/XML, robots, sitemap and embeds remain registered
read-only representations through the shared router. Their established URLs,
content types, cache validators and HEAD semantics remain intact; these formats
are not embedded in JSON. CLI and development tools call module services directly
and do not implement a second set of operations.

### Public metadata and RSS

Post, author, tag and search pages share document metadata between their HTML
head and `/api/social/pages` navigation response. The document includes separate
browser and social titles (`title` and `meta_title`), canonical URLs, Open Graph
locale, image properties, author URL, article tags, RSS discovery and JSON-LD.
Search results remain `noindex,follow`; their JSON-LD describes the currently
visible results rather than claiming a complete result count.

Author, tag and search RSS support `media=images|video|audio|links|text`, using
the same selection rules as the corresponding pages. An omitted or unknown
media value selects all posts. Advertised feed links and canonical RSS self
links preserve supported filters; search feeds also retain `q`.

RSS item GUIDs remain canonical post URLs. Attached images take priority over
stored link previews and verified provider thumbnails. Preview images appear
in safe HTML and Media RSS without inventing enclosure byte lengths or MIME
types. Feed rendering reads existing metadata in a batch and does not fetch
remote pages. RSS authors expose their public names and canonical profile URLs.

## Users

Account status values come from `Core/Identity/Administration::statuses()`
(`active`, `waiting`, `ban`). API options expose these canonical values;
`Core/Identity/Views::statusLabels()` derives translated labels for presentation.


| Method | Path | Access |
| --- | --- | --- |
| GET | `/api/users/authentication` | Public form configuration (`mode=login/register/recovery/reset`, safe `next`; reset accepts `token`); login/register return 409 `already_authenticated` for signed-in sessions |
| POST | `/api/users/sessions` | Public, login |
| DELETE | `/api/users/sessions/current` | Signed-in user |
| POST | `/api/users/registrations` | Public, registration policy and CAPTCHA |
| POST | `/api/users/password-resets` | Public, non-enumerating acknowledgement |
| POST | `/api/users/password-resets/confirm` | Public, single-use token in body |
| GET, PATCH | `/api/users/me` | Own private profile |
| PATCH | `/api/users/me/email` | Own email |
| PUT | `/api/users/me/password` | Own account, current password required |
| GET, POST | `/api/users` | Administrator, list/create |
| GET | `/api/social/profiles/{id}` | Social public profile whitelist |
| GET | `/api/users/{id}/management` | Owner or administrator |
| GET | `/api/users/creation` | Administrator-only fresh options and constraints for creating an account |
| PATCH | `/api/users/{id}` | Owner profile; `scope=administration` requires administrator |
| DELETE | `/api/users/{id}` | Administrator, protected administrator rules apply |
| GET, PUT, PATCH, DELETE | `/api/users/{id}/avatar` | Owner or administrator |
| PUT, DELETE | `/api/social/profiles/{id}/followers/me` | Signed-in user, desired follow state |
| GET | `/api/social/profiles/{id}/following` | Signed-in user, cursor list |

Public profiles contain only `id`, `username`, `bio`, `url`, `avatar_url`,
`avatar_custom`.
Private representations add email, preferences, role and account status. Password
hashes and recovery tokens are never resource fields. Path IDs cannot be overridden
by body IDs. User list filters retain `q`, `role`, `status`, `updated_from`,
`updated_to`, `page` and `per_page`; pagination includes `total`, `page`, `per_page`,
`last_page`, `has_prev` and `has_next`. Following uses `cursor_at` and `cursor_id`.

Users without a custom upload receive a simple square SVG containing the first two
Unicode characters of their username, uppercased with mbstring. Digits remain characters;
empty names use `?`. SVG XML is escaped and has no external resources or configurable
appearance. Canonical account/author/actor projections supply username with avatar data.
`/avatar/initials/v3/{initials}.svg` uses URL-encoded uppercase initials (for example `AD.svg`), is immutable and needs no database lookup. Identical initials share the same URL.
Its square background uses the shared UI corner radius when displayed.
A changed username changes this URL only when its resulting initials change.
Older generated/initials SVG endpoints are removed. `/avatar/{username}` resolves uploaded images or initials.

`GET /api/users/{id}/avatar` returns the authorized upload/remove resource. PUT uploads
JPEG/PNG/WebP and DELETE removes a custom image, restoring initials. Authorization, CSRF,
limits and transactional file lifecycle are unchanged. PATCH appearance and its options,
editor and `avatar_appearance` data are removed. The account schema's new step 4 drops only
`users.avatar_appearance`; `avatar_exists`, `avatar_version` and custom image files remain.

Administration lists accept `sort` and `direction=asc|desc`, alongside their
existing filters. Sorting happens before pagination, with an ID tie-breaker.
Unknown columns retain the list's default order. Supported sort keys are:

| List endpoint | Sort keys |
| --- | --- |
| `/api/users` | `username`, `role`, `status`, `updated_at` |
| `/api/social/bots/accounts` | `username`, `status`, `source_count`, `post_count`, `updated_at` |
| `/api/social/bots/sources` | `name`, `bot`, `status`, `interval`, `last_import` |
| `/api/social/bots/queue` | `bot`, `source`, `body`, `published_at` |
| `/api/scheduler/tasks` | `task`, `started_at`, `status`, `duration_ms` (run history) |
| `/api/social/moderation/reports` | `content`, `reason`, `status` |

## Notifications

| Method | Path | Operation |
| --- | --- | --- |
| GET | `/api/notifications` | Own inbox, `unread_count`, `latest_id` |
| GET | `/api/notifications/state` | Own exact `unread_count` and `latest_id`, without inbox items |
| GET | `/api/notifications/preview` | Own exact counters and at most six canonical items in newest-first order |
| PATCH | `/api/notifications` | Mark own inbox read with `read=true` |
| PATCH | `/api/notifications/{id}` | Mark own item read |
| DELETE | `/api/notifications/{id}` | Delete own item |

All routes require a session. Items contain identity, type, actor data,
excerpt, URL, read state and timestamps. Cursor pages contain up to 40 items;
`meta.pagination` contains `next_url` and `done`. Equal timestamps are ordered by ID.

## Status

| Method | Path | Operation |
| --- | --- | --- |
| GET, POST | `/api/social/statuses` | Read feed / create post |
| GET, PATCH, DELETE | `/api/social/statuses/{id}` | Public detail / authorized edit / delete; `GET ?panel=edit` is a private owner/admin edit read, including hidden posts |
| GET, POST | `/api/social/statuses/{id}/comments` | Read / create comment or reply |
| PATCH, DELETE | `/api/social/statuses/{id}/comments/{commentId}` | Edit / delete |
| GET | `/api/social/statuses/{id}/comments/{commentId}/revisions` | Authorized text history |
| PUT, DELETE | `/api/social/statuses/{id}/likes/me` | Desired post like state |
| PUT, DELETE | `/api/social/statuses/{id}/comments/{commentId}/likes/me` | Desired comment like state |
| GET | `/api/social/moderation/report-options` | Report reasons and `note_max_length`, signed-in user |
| POST | `/api/social/moderation/reports` | Report a post, signed-in user; notes exceeding the published limit receive field validation errors |

Feed queries accept `context=home|author|tag`, `feed=all|following`, `author_id`,
`tag`, `limit` (1–50), `cursor_at`, `cursor_id` and
`media=images|video|audio|links|text`. The media filter applies to all three
contexts, including both home feeds; omitted or unknown media types show all
content. Images require an attachment, video/audio require a matching stored
link type, links include any stored link, and text excludes attachments and
stored links. Categories can overlap. `meta.pagination` contains `next_url`
and `done`, retaining the filter. Public page navigation accepts the same
`media` parameter through `/api/social/pages`. Posts return author data, literal
and editable body, typed text/mention/tag/link segments, image/link/video
metadata, counts and capabilities.
Details include the first page of root comments and `comments_next_url`; replies
are loaded separately. `GET /api/social/statuses/{id}/comments` accepts `parent_id`
(zero for roots), `limit` (1–50, default `public.status_limit`), `cursor_at` and
`cursor_id`. Roots and direct replies use ascending creation time and ID;
`data.items` and `meta.pagination` carry the page and continuation. Roots expose
`has_replies`; only active authors and direct replies to active roots are visible.
The comment count includes all visible roots and direct replies. Comment history contains plain `from`/`to` text.
Nested IDs and reply parents must belong to the status in the path. New posts
are published immediately using the server's current publication time.

Writes retain ownership, moderation, rate limits and transaction checks. Creation
returns 201; reads, updates and deletions return 200. Like/follow PUT and DELETE
request a state, so repeating an accepted request cannot toggle it back.

### Post text preparation

Manual posts, API creation/edits and bot imports use the same preparation before
the 2,000-character limit and extraction of links, mentions and hashtags. Line
endings become LF, horizontal whitespace is collapsed, line edges are trimmed,
and paragraph gaps contain at most one empty line. ZWJ emoji remain intact.
Bracketed truncation markers `[…]` and `[...]` become `…`; missing article text
is not reconstructed. Manual posts, edits and comments preserve read-more calls
and automatic `The post … appeared first on …` wording. Only Bots import/preview
and link descriptions explicitly select editorial cleanup before canonical Social
preparation; already-cached card descriptions receive the same display cleanup.
Comments retain their own limit, URL removal and authorization rules.

YouTube link resources expose `thumbnail_mobile_url` and `thumbnail_url` for
small and medium direct CDN images. Cards use the mobile source through a
`max-width: 759px` media condition, independently of display pixel density.
YouTube `image_url` is empty; other providers retain their local image rules.

Signed-in post, comment, like, report and search quotas are per account, independent
of IP address. Public email checks and failed-login CAPTCHA counters remain IP-based.
Quotas use fixed time buckets; existing hourly thresholds are unchanged. Short
cooldowns are session-based and recorded after successful mutations. Publishing,
editing and deleting have separate cooldowns, as do comment mutations; post and
comment likes share the rating cooldown. Repeating an already satisfied like state
does not consume a cooldown. A 429 response includes `Retry-After` and
`error.details.retry_after` in seconds (short cooldowns also include milliseconds).
The legacy `ip_action_limits.ip_address` column holds IP addresses or `user:<id>`
keys, so no schema migration is required. Previous IP action buckets expire through
normal cleanup and are not applied to the new account quotas. These controls cover
selected actions; they are not a global request limiter.

Core request budgets live in `App/Core/Security/RateLimitPolicy.php`; Social owns
content quotas and UI cooldowns in `Moderation/ActionPolicy.php` and search rules
in `Search/Policy.php`. Successful-action quotas are reserved atomically in the
same database transaction as the action, and roll back on failure. Session
cooldowns provide UI pacing; account quotas remain effective across sessions. Authenticated
`admin` and `bot` roles are exempt from quotas, request budgets, autocomplete limits
and short cooldowns, and do not consume these counters. Anonymous requests have no
trusted role; submitting an administrator's username does not grant an exemption.
CAPTCHA remains an additional check for public authentication requests. Guest
search retains the optional CAPTCHA challenge after 10 searches in 5 minutes
and its 10-minute session unlock. The separate hard ceiling of 120 searches per
IP in 5 minutes allows continued use after solving CAPTCHA while bounding work,
even when CAPTCHA is disabled or cookies are discarded. CAPTCHA never resets
this database budget. Autocomplete does not consume full-search quotas.

| Request budget | Scope | Attempts | Window |
|---|---|---:|---|
| Login | IP | 60 | 15 minutes |
| Registration | IP | 20 | 1 hour |
| Request password reset | IP | 20 | 15 minutes |
| Confirm password reset | IP | 30 | 15 minutes |
| Email availability | IP | 60 | 1 minute |
| Image upload (avatar, post, site settings) | Account of actor | 60 | 1 hour |
| Follow/unfollow changes | Account of actor | 120 | 1 hour |
| Guest full search | IP | 120 | 5 minutes |
| Autocomplete | Account of actor, otherwise IP | 120 | 1 minute |

Request budgets count attempts, including failed validation or CAPTCHA, and are
reserved atomically in the database. Rejected attempts do not increase counters
or extend the window. Upload budgets are shared across upload entry points and
checked before image decoding. Avatar deletion consumes no upload budget; already
satisfied follow/unfollow requests consume no follow budget. Content quotas still
count accepted content actions separately.

Authentication pages (`/login`, `/register`, `/recovery`, `/logout`) are GET views
only. Their forms submit to the normalized API, including logout via
`DELETE /api/users/sessions/current`. Legacy POSTs to page URLs return 405.
The same rule applies to settings,
updates, cache resets, notifications, search CAPTCHA and status/tag views. Notification
read-and-open uses `PATCH /api/notifications/{id}?open=1`, returning a safe target
in `data.redirect`; legacy `/notifications/open` links only redirect and do not
change read state.

## Bots and administration

All routes below require an administrator session.

Scheduled executions share `ok`, `status`, `count`, `changed`, `has_more`,
`skipped`, `error`, `summary` and `results`. `count` counts processed work items
(feed sources or cleanup subtasks); `changed` counts created posts or removed
records/files. History stores the prepared summary and error without deriving
them from nested results. Stored options are normalized before execution.
Manual imports of one source use the same feeds task and lock, with
`bot_limit=1` and the selected `source_id` recorded in history.

| Method | Path | Operation |
| --- | --- | --- |
| GET, POST | `/api/social/bots/accounts` | List / create bot accounts |
| GET | `/api/social/bots/accounts/creation` | Administrator-only bot account creation constraints |
| GET, PATCH, DELETE | `/api/social/bots/accounts/{id}` | Account metadata and aggregate counts / edit / delete |
| PUT | `/api/social/bots/accounts/{id}/activation` | Set account activation with boolean `enabled`; disabling also disables its sources |
| GET | `/api/social/bots/accounts/{id}/runs` | Search, filter by `q`, `source`, `status` (one of the returned status choices), sort and paginate source import history |
| GET | `/api/social/bots/accounts/{id}/posts` | Search, sort and paginate the bot's posts, including scheduled posts |
| GET | `/api/social/bots/accounts/{id}/posts/{postId}/management` | Administrator payload for the shared post edit modal |
| PATCH, DELETE | `/api/social/bots/accounts/{id}/posts/{postId}` | Administrator and CSRF required; update / delete a post owned by the selected bot, independently of public website availability |
| GET | `/api/social/bots/accounts/{id}/posts/{postId}/suggestions` | Administrator editor suggestions; validates bot ownership and accepts the shared `q`, `type`, `limit` parameters |
| GET, POST | `/api/social/bots/sources` | List / create feed sources |
| GET | `/api/social/bots/sources/management` | Defaults and bot choices for source creation |
| GET | `/api/social/bots/sources/{id}/management` | Current source fields and bot choices for editing |
| POST | `/api/social/bots/sources/previews` | Inspect a feed or website and preview its template; administrator and CSRF token required |
| PATCH, DELETE | `/api/social/bots/sources/{id}` | Edit / delete |
| POST | `/api/social/bots/sources/{id}/runs` | Run a feed import |
| GET | `/api/social/bots/queue` | Paginated future bot posts; filter by `q` (text), `bot` (account ID), `status` (account status), and `source` (RSS source ID or `unknown`) |
| POST | `/api/social/bots/queue/{id}/publication` | Publish immediately and return the refreshed queue; administrator and CSRF token required |
| GET | `/api/social/moderation/reports` | List moderation reports |
| GET | `/api/social/moderation/reports/{id}` | Admin-only preserved post preview and all reports, notes and reviewers for that post |
| PATCH | `/api/social/moderation/reports/{id}` | Review with `decision=remove` or `decision=dismiss`; `remove` sets post status to `hidden`, while `dismiss` leaves visibility unchanged |
| POST | `/api/social/moderation/posts/{id}/publication` | Administrator and CSRF required; explicitly restore a hidden post to `published` without changing report outcomes |
| GET, PATCH | `/api/settings` | Read setting resources / update supplied settings |
| GET | `/api/updates/release-notes` | Administrator-only cached release version and notes; 404 when unavailable, no remote release fetch |
| GET | `/api/settings/editor` | Administrator-only current editor values, field constraints and available choices; fetched when opening settings |
| POST | `/api/scheduler/tokens` | Rotate the scheduler token |
| POST | `/api/updates/checks` | Check signed release metadata |
| POST | `/api/updates/installations` | Install the verified update |
| DELETE | `/api/updates/maintenance` | Disable maintenance after recovery |
| POST | `/api/site/cache-resets` | Reset OPcache |

Moderation detail returns `content` with its `id` and `status`, canonical
report entries with ISO timestamps, and `preview.item` / `preview.comments`
using the normal frontend post and comment resources. This administrator-only
read can inspect preserved hidden content; public status endpoints retain their
visibility checks. Report history and its eye previews use the same shared
table, status indicator and dialog components as other administration lists.

Post status (`published` / `hidden`) is independent of report status
(`open` / `resolved` / `dismissed`). Submitting a report never changes post
visibility. Authors can edit their posts without a moderation edit lock;
account restrictions still apply, and edits cannot change a hidden status.
After a report is reviewed, the same user can submit a new open report under
the normal rate limits. One open report per reporter/post is updated in place;
earlier reviewed rows, notes and decisions are retained.

The publication queue is available at `/admin/social/bots/queue`. It includes future
posts belonging to bot accounts, ordered by planned publication time by default.
Publishing requires an active bot and changes only the selected post's publication
time. Repeated requests preserve its first publication time. Other queued posts
keep their schedules. List filters, sorting, and pagination can be included in the
publication URL and are applied to the returned list.

Bot accounts accept `q`, `status`, `page` and `per_page`; sources accept `bot`.
Source resources expose `published_count`, `queued_count` and `post_count`, plus
links to their published and queued lists. Counts include only posts with a stored
source relation. A post moves between published and queued counts according to
its current publication time; deleted posts are excluded.

The bot post list accepts `q`, `source` (RSS source ID or `unknown`),
`publication` (`published` or `queued`), `page`, `per_page`, `sort` (`body`, `source` or `published_at`)
and `direction` (`asc` or `desc`). Its pagination follows `meta.pagination`.
The management endpoint verifies that the post belongs to the selected bot.
Edits and confirmed deletion use the bot-owned endpoint returned as `update_url`;
editor suggestions use `suggest_url`. Both remain available when the public
website is disabled and share post preparation with the status API. Editing
preserves the publication time. Public status reads continue to hide future posts.
Bot post and queue resources include `source: {id, name, url}` when the source is
known, otherwise `source: null`. Unknown-source filters retain access to legacy
posts and posts whose source has been deleted; they do not infer attribution.
Source writes accept `bot_user_id`, `name`, `feed_url`, `interval_minutes`,
`publication_interval_minutes`, `post_template` and `enabled`.
Sources use one resource without a stored or manually selected type. FeedParser
handles downloading and parsing; normalized items enter the shared import path
for history, templates, attachments and publication queues. Existing API paths
and `feed_url`/`feed_hash` names remain compatible.
Supported formats are RSS (including RSS 1.0/RDF), Atom and JSON Feed 1.0/1.1,
detected from the document rather than its extension or response MIME type.
JSON Feed IDs, authors, tags, dates, HTML/text content and image attachments
normalize into the same item contract as XML feeds.

When `{{image}}` is enabled, a WordPress generator declaration in RSS/Atom may
trigger optional artwork enrichment for items without feed images. The site
URL must share the downloaded feed's origin. TinyCat verifies the site's REST
API namespace before querying up to two bounded post batches (IDs from GUIDs
or permalink slugs). API responses must match both the expected post ID, when
available, and the article URL through the existing WordPress provider. Feed
images retain priority; item GUIDs, URLs, text and publication scheduling do not
change. Verified post endpoints populate the shared link-provider cache.
Successful API discovery is cached for seven days, failed discovery for fifteen
minutes, per-article image results for five minutes and batch failures for one
minute. Unavailable or unsupported APIs leave ordinary feed processing intact.
Already imported GUIDs and templates without image attachments do not trigger
this enrichment. Previews use the same enrichment for their three sample items.
Normalized items provide a stable `guid`, `title`, `description`, `url`, `author`,
`categories`, `image_urls` (ordered candidates), `image_url` (first candidate)
and `published_at`. The parser bounds parsing to 100 items and eight image
candidates per item. Additional feed formats must preserve stable item identity and apply
equivalent bounds and URL checks before entering the shared import path.

`POST /api/social/bots/sources/previews` accepts `feed_url`, `name` and `post_template`.
Clients may supply `document` instead of downloading a URL (maximum 2 MiB).
The result contains `format`, `title`, the final `feed_url`, `item_count`, up to
three newest normalized `items` and advertised feed `sources` for website
discovery. Preview items expose plain `body`, `title`, `url`, local thumbnail
`image_url`, `has_image` and an optional rejection code. Thumbnails use the
existing safe local cache; attachment validation still happens during import.
Preview never creates sources, posts, GUID claims or scheduling changes.
Unsupported or unavailable input returns a standard 422 `feed_url` error.
Website discovery lists up to eight RSS/Atom/JSON Feed alternate links for
explicit selection; it does not crawl them automatically. All downloaded
documents are limited to 2 MiB and use the shared URL/redirect checks.
The admin source form gates source saves behind this preview,
invalidates confirmation when fields change, and cancels pending requests on
close. Run now starts the import directly without a preview; previews are
available in source forms. Scheduled imports continue without interaction. No source type or
database migration is needed.
Redirect destinations shown in a preview do not silently replace the saved
source URL or its history identity. Selecting an advertised feed is explicit.
Before persisting each post, import locks and rechecks the source's current
account, feed hash and enabled state. If they changed while downloading, the
post, attribution and GUID claim are rejected together and prepared attachment
files are removed. Retrying uses the current source settings.

`interval_minutes` controls source polling; `publication_interval_minutes` controls
spacing between posts (5–43200 minutes, default 30 for new and migrated sources).
Omitting publication spacing on an update preserves its current value. Each run
saves all new usable parsed items, appending to that RSS source's publication
timeline. Sources sharing a bot account have independent queues; future posts
remain hidden from public readers. Interval changes affect
subsequent imports only. Source run results include `content_ids` and
`imported_count`; scheduler `changed` counts all saved posts, including future posts.
An enabled-only PATCH requests an explicit boolean
state; repeating it never toggles the source back. Path IDs always take precedence.
Lists contain `data.items`; paginated account lists use `meta.pagination`.

Feed imports normalize RSS and Atom, including Media RSS, `content:encoded`,
Atom image enclosures and Seznam image, author and section extensions. Relative
URLs respect the downloaded feed URL and `xml:base`. Feed-provided metadata and
images take precedence; article metadata is fetched when the feed lacks usable
preview data or its image candidates fail. Only successfully decoded images are
stored as local WebP previews.

The optional template marker `{{image}}` attaches the first usable source image
as a regular post attachment; it inserts no text or remote URL. The default
template does not include it. RSS image enclosures, Media RSS and embedded images
use the existing parser candidates. Attachments share upload validation (JPEG,
PNG and WebP, source byte/dimension limits), resizing, WebP conversion and the
configured output byte limit. Fetches use the shared HTTP client with URL,
redirect and blocked-domain checks. Disabled image uploads prevent downloads.
Image-only posts are supported. If no image is supplied, text posts still import;
an otherwise empty post is skipped without claiming its GUID. Failed downloads
or invalid images are retried with later candidates; if all candidates fail, the
source run reports an error and the item remains retryable. Post, image relation,
source relation and GUID history persist atomically; failed writes remove the
prepared attachment file. Deleting a source retains its posts and publication
times but removes source attribution, as before.

Link provider rules live in `App/Modules/Social/src/Posts/Providers.php`: URL recognition,
normalization, oEmbed endpoints, video thumbnails and permitted player origins.
Known providers use structured metadata APIs when useful; service cards otherwise
need no remote page fetch. Unknown sites may advertise an oEmbed endpoint in
HTML; it is cached per origin for seven days. WordPress uses its discovered
single-post REST endpoint or a slug lookup with an exact canonical-link check,
requesting only title, excerpt and embedded featured media. Subdirectory and
query-based REST roots are supported. Incomplete API results are supplemented
from HTML; a successful oEmbed response alone never proves article metadata is
complete. Failed discovered APIs fall back to bounded HTML metadata.
Preview images are stored locally before saving. Responses omit legacy remote
preview images until those links are refreshed; displaying a post never fetches
provider metadata. YouTube, Vimeo and Dailymotion players still load only after
an explicit click. Provider-supplied embed HTML and scripts are never rendered.
Facebook public-post previews are extracted server-side from its official post
plugin, selecting message text and the main photo; plugin links normalize to the
original post. Login or unavailable-content pages do not become successful previews.

Link resources expose `link_type` (`web`, `video`, `audio`) separately from
`provider` (for example `wordpress`, `facebook`, `youtube` or `spotify`). An unknown
provider is stored as an empty string and returned as JSON `null`. WordPress is
identified from its declared APIs. The update migration normalizes the old
`link` type to `web` and the generic `web` provider to an empty value, preserving
link IDs and content relations.
Link resources also prepare a `card_kind` (`web`, `social`, `audio`, `video` or
`reel`) and provider label/icon for shared server/client rendering. Social and
video previews use larger local WebP variants. Facebook `/reel/{id}`, `watch?v=`,
`video.php?v=` and page `/videos/{id}` URLs identify video content; validated
video-plugin links normalize to the same source. Reels retain their portrait
layout. Players load only on click, and the original link remains available if
the provider cannot play the video. Signed/share URLs without a public video ID
remain links rather than guessing a player target.
SoundCloud tracks and playlists remain `audio` content and use its official
widget only after a click. Provider rules supply its `auto_play` option and
compact 166px height; Spotify uses a 152px embed. Previews and artwork remain
local until playback starts. Link resources also expose `audio_url` for playable
RSS/Atom enclosures, JSON Feed audio attachments, direct recordings and page
audio metadata. These sources share the same audio card and click-to-load
placeholder, then use native controls instead of a provider iframe. URL checks
and metadata downloads run before link persistence; parsing and rendering do
not resolve audio hostnames. Existing cached links may have an empty `audio_url`.
X post metadata first uses the JSON supplied to its official embed widget,
including an attached photo or video poster, with oEmbed as a fallback. Only
media belonging to the requested post is used; avatars and quoted-post photos
are excluded. Text-only results and transient failures have separate retry
windows. Media is stored as a local WebP preview before rendering.
Each post exposes at most one preview in `links`, selecting the first stored
external URL in body order. Only that URL is hidden from body segments; other
URLs remain ordinary clickable links. Additional link records and relations
remain stored and may become the preview when the post's URL order changes.

Link identity is a SHA-256 hash of the canonical URL, recalculated at persistence.
Credentials, control characters and URLs longer than 2048 characters are rejected
instead of silently rewriting or truncating them. Generic URLs preserve scheme,
`www`, path case, trailing slashes, fragments and query order/repeated parameters.
Known tracking parameters are removed; recognized signed queries remain intact.
Provider rules additionally canonicalize supported video/Facebook URLs, X posts
by post ID, and Google Maps sharing parameters (`entry`, `g_ep`, `g_st`,
`entryfrom`, `skid`). Redirects and untrusted HTML canonical tags do not decide
database identity. Short links require a future explicit resolution policy.
Google Maps cards use place names and exact place coordinates from the URL,
never the viewport center as a substitute for a place position. Public static-map
OG previews are cached locally only when a numeric `markers` location matches
the place position within 0.0001 degrees. Repeated marker parameters and multiple
locations are supported; center and zoom do not establish place identity.
The signed image URL is kept intact. Generic descriptions, marker-free viewport
images and thumbnails from other origins are ignored. Cards with no
verified image remain text links, with no map SDK or external iframe on render.
`php tools/maintenance/audit-links.php` previews existing-record changes without writes.
The Social maintenance optimizer normalizes stored identities and merges duplicate
relations transactionally with an explicit backup, preserving post associations
and complementary cached metadata. See [link optimization](../operations/link-optimization.md).

Account activation for regular users uses administrator-only `PUT /api/users/{id}/activation` with boolean `enabled`; protected core administrators cannot be deactivated. Source activation uses `PATCH /api/social/bots/sources/{id}` with boolean `enabled`. All activation writes require CSRF.

The bot account resource returns `item` with `source_count`, `active_source_count`, `post_count` and `run_count`. Sources, posts and run history are loaded through their separate list resources; the duplicate bot-account `/management` view is retired.

Settings PATCH takes `{ "settings": { "site.name": "Example" } }`. Omitted
settings remain unchanged. Validation precedes the atomic batch write; failures roll back all database changes. A successful PATCH returns the same password-safe `sections` resource as the editor GET, including canonical saved values. Boolean false disables a setting. Password fields
retain their value when empty. Read resources contain `key`, `type`, `value` and
`sensitive`; sensitive values are null. Stored passwords and raw configuration
are never returned. Blocked URL replacement takes a `blocked_urls` string. The settings modal updates the same rules through `settings[moderation.blocked_urls]`, retaining host normalization and `domain:` rules.
Token rotation returns the new token only in its authenticated administrator response.

The settings editor resource supplies `sections` with stable keys and field
values, types, limits and available options. Password inputs, including the
nested SMTP password, are always blank. SMTP encryption accepts `tls` (STARTTLS),
`ssl` (TLS on connect), or `none` (explicit plaintext SMTP). Unknown modes are rejected.
Labels, help text, examples and layout
belong to the client presentation module and its declared translation catalog.
The admin shell contains only the resource trigger, never editor markup or
values. Opening and closing use the shared resource-dialog service; closing
disposes the editor after the standard unsaved-change guard accepts it.

## Search, challenges and sidebar

| Method | Path | Access / data |
| --- | --- | --- |
| GET | `/api/search?q=...` | Public search suggestions, guarded by existing limits |
| GET | `/api/social/search/suggestions` | Signed-in editor suggestions; `q`, `type`, `limit` |
| GET | `/api/search/query` | Shared search collections; `q`, `collection`, `cursor`, `limit` |
| POST | `/api/search/challenges` | Shared search CAPTCHA verification with CSRF |
| GET | `/api/social/sidebar` | Public tags, author resources and `privacy_url` |

CAPTCHA errors contain public widget configuration under `error.details.captcha`,
never widget markup or provider secrets. `error.details.verify_url` identifies the
owner's local API endpoint. The client validates that path and renders a fresh
widget locally; absent or unsafe paths cannot create a verification form.
The sidebar carries no configurable footer content. Clients never parse an API
response as HTML.

All former `/api/admin/*`, `/api/sidebar`, `/api/status-suggest`,
`/api/search-captcha` and fragment endpoint aliases are removed. Deploy the matching
backend and versioned assets together. An already open older page must be refreshed.

## Transport and verification

Writes, including public login, registration and recovery, require CSRF via
`X-CSRF-Token` or `_csrf`. JSON, form-encoded and multipart bodies are supported.
Multipart PUT/PATCH/DELETE use POST with a body `_method` override; a query parameter
cannot override the method. Unsupported methods return 405 with `Allow` and
`error.details.allowed`; unknown paths return 404. Internal failures return JSON
without exposing exception details in production.

AJAX stays enabled through `App/Core/Ui/assets/runtime/api-client.js` and domain renderers in
the owning `App/Core/<Feature>/assets` or `App/Modules/<Name>/assets` directory.
Server pages remain valid initial renders. Tests exercise
the actual front controller with an isolated database, safe DOM rendering,
authentication, authorization, CSRF, state writes, pagination, history, recovery
token reuse, CAPTCHA configuration and rejection of presentation fields.

## Module administration

`GET /api/modules` requires an administrator and returns `items`, `problems`,
`manageable`, and `revision`. Items contain canonical IDs, names, activation,
installation and required flags, functional dependency IDs and active dependent IDs.
The built-in functional inventory contains Social; mandatory
framework capabilities never appear as items. The inventory comes
from the available distribution; it includes inactive owners without executing
their contribution callbacks. No configuration secrets or PHP source paths are returned.

`POST /api/modules/activation` requires an administrator and CSRF. The JSON or
form payload is `{id, enabled, revision}`; the target is a canonical module ID.
Enabling includes its dependencies. Required modules and active
dependents prevent unsafe disabling. A stale revision returns 409, invalid
dependencies return 422. Success returns 201 with `active`, a backup ID and
`redirect: /admin/modules`. Clients reload the whole page after a change.
Both operations belong to core and remain available when Social is disabled.

## Search

- `GET /api/search?q=...` is the public autocomplete: at least two characters,
  up to five items per active source. `data.collections` lists source `id` and
  human-readable `name`; items are in `data[id]`. Social sources retain `tags`,
  `users`, and the empty cheap-autocomplete `content` array. Other active owners
  contribute their own sources through the same registration contract.
- `GET /api/search/query?q=...` aggregates active sources, at most five items
  per source. Optional `collection` selects one source with `limit=1..20` and
  a scalar `cursor[...]` map. Each collection has `id`, `name`, canonical
  `items`, `next_url`, and `done`. Continuation URLs open the shared HTML page
  `/search/all`; API clients can reuse their collection and cursor parameters.
  Unknown or inactive collections return 404; nested cursor values return 400.
  Social contributes `content`, `users` and `tags`; each retains its visibility
  rules and stable cursor. API results are canonical data, without rendered HTML.
- `GET /api/social/search/suggestions?q=...&type=all&limit=8` remains the signed-in
  editor completion endpoint (`type=all|tag|user`, limit 1-12).

Queries normalize whitespace and accept at most 80 characters. Full post search
requires three characters; profiles and tags require two. Too-short queries
return an empty collection; malformed or overlong API
parameters return 422. `%`, `_`, and `!` are literal characters, not SQL wildcards.

Post search covers the entire published history of active authors, matching all
query words in the post body or in one attached link's stored URL, title and
description. MySQL/MariaDB uses existing FULLTEXT indexes with word prefixes;
short words and punctuation use literal substring conditions. Quotes and angle
brackets separate words; a query containing only those symbols searches them
literally (subject to the same minimum query length). Results are deduplicated and sorted by
publication time, then ID, newest first. No unrelated posts from matching authors
or tags are added. Comments, bios and remote page bodies are not searched.

Profile and tag results rank exact matches, prefixes, then contained matches;
ties sort by name and ID. Profile bios are excerpts only. Autocomplete has a
separate database budget of 120 requests per minute per account (per IP for guests) and never consumes the full
search allowance. Full searches retain the account limits and optional guest CAPTCHA,
with a hard guest IP budget even when CAPTCHA is disabled. Search RSS shares
the guest IP budget without resolving authentication, interactive CAPTCHA or session state.
Continuation uses the shared workspace and `next_url`. Posts share the feed
`cursor_at`/`cursor_id` keyset; profiles and tags use `cursor_rank`, `cursor_name`,
and `cursor_id` in rank/name/ID order, nested under `cursor[...]` in requests.
There are no numbered pages or SQL offsets. HTML invokes the owner's post renderer
after selecting data; API clients receive collection items. Selected collections
use up to 20 results per page. New posts do not shift the continuation boundary.

`/search/all` is the only public search page, with source navigation in the shared
workspace. The Social-specific `/search`, `/api/search/results` and
`/api/social/pages?path=/search` are removed, without aliases. The former
`/api/users/{id}` GET/follower paths and `/api/security/challenges/search` are also
removed. Account management stays under `/api/users`; social profiles and follows
use `/api/social/profiles`. Deploy matching runtime and versioned client assets together.

Search RSS remains a separate representation at `/search/feed?q=...&media=...`.
It advertises the shared search page as its canonical HTML destination. Media
filters remain supported by RSS; the removed Social search page has no separate
media toolbar or feed-loader branch in the shared workspace.


## Embedding public posts (oEmbed 1.0)

TinyCat is an [oEmbed 1.0](https://oembed.com/) provider. Canonical post pages expose
JSON and XML discovery links in the document head, including after client navigation.

- `GET /oembed?url={absolute-post-url}` returns the standard top-level `rich` response.
- `format=json` (default) and `format=xml` are supported. Unsupported formats return 501.
- `maxwidth` and `maxheight` accept positive integers. Defaults are 550 × 600 pixels;
  smaller requested maxima are respected. Invalid parameters return 400.
- `GET /status/{id}/embed` is a standalone read-only HTML card suitable for an iframe.
- `GET /status/{id}/embed-code` shows the card and a selectable copy/paste HTML snippet.
  The **Embed post** action on each post opens the standard application modal with a live preview and selectable code. The page remains a fallback when JavaScript is unavailable.
- `GET /api/social/statuses/{id}/embed` supplies the modal with a public root-relative `frame_url` and `snippet` in the normal JSON envelope. The preview uses the browser origin; the copyable snippet retains the configured canonical application URL.

Only URLs on the configured installation origin are accepted, including supported
localized post URLs. The provider never fetches the supplied URL. Unknown URLs,
missing posts, future publications and inactive authors return 404, including for
signed-in administrators. These public representations have no visitor session,
analytics, comment forms or edit controls. Embeds render the same `status/card`
component and styles as ordinary posts, with public like and visible-comment
counts linking to the original post. The card shows the author avatar (including the generated cat portrait), post text, mentions,
hashtags, an attached image and up to three stored link previews. Approved video
and audio providers use click-to-load players, including YouTube, Vimeo,
Dailymotion, Facebook video, SoundCloud and Spotify. Unknown sources retain a
plain source link; remote HTML is never inserted. Preview rendering reuses the
normal post provider rules and cached metadata without outbound server fetching.
Provider players may make third-party requests after a visitor clicks them.
Consumers such as WordPress may restrict nested players through their sandbox.
Image and video previews also supply standard oEmbed `thumbnail_url` metadata
(and dimensions when known).

The iframe is responsive up to its declared width and scrolls for longer content.
The optional, small `App/Modules/Social/assets/embed/embed.js` helper in the copy/paste snippet adjusts its
height, checking both message origin and source window. Without that helper the
iframe remains usable at its declared height. The child frame also implements the
WordPress `secret`/`height`/`ready`/`link` message protocol for sandboxed discovery.
Child replies target the exact HTTP(S) parent origin, taken from the referrer
or established by a matching `ready` message from the parent window. The origin
remains pinned for the lifetime of the frame; opaque origins receive no replies.
Generated iframes use `strict-origin` referrers so initial WordPress resizing
works without disclosing the parent page path or query. If a consumer suppresses
referrers, its helper must send `ready`; otherwise the declared height remains.

In WordPress, paste the original post URL into an Embed block, or put the supplied
HTML into a Custom HTML block if your editor permits iframe markup. WordPress
policies may restrict unregistered providers or iframe/script markup; a site owner
can explicitly register their installation with `wp_oembed_add_provider()`:

```php
wp_oembed_add_provider('https://example.com/status/*', 'https://example.com/oembed');
```

See [WordPress oEmbed documentation](https://developer.wordpress.org/advanced-administration/wordpress/oembed/)
for provider policies. A public HTTPS installation is required for normal use from
other sites; a private development hostname is only suitable for local testing.

The iframe alone permits cross-origin framing. Ordinary pages and the copy-code
page retain their existing frame protections. Embeds are noindex and point to the
original canonical post. Responses use ETags and `max-age=0, must-revalidate`: visibility and edits
are checked before responding or returning 304. No persistent result cache can
keep a removed or moderated post available through this endpoint. Consumers may
cache oEmbed metadata independently; the contained iframe still revalidates its
post. HEAD requests expose the same metadata without a body.

## Content-link navigation

`GET /api/social/statuses/{id}/links/{hash}` and
`GET /api/social/statuses/{id}/comments/{commentId}/links/{hash}` resolve only links in
currently visible content. The hash uses the existing normalized link identity.
The standard JSON envelope contains `data.url` (the configured UTM destination)
and `data.original_url` (the original published URL). Arbitrary URL parameters
cannot supply or replace the destination. Removed, unpublished or unavailable
content returns the normal JSON 404 response.

Browser anchors use the same endpoint with `navigate=1`. Only this explicit mode
with an HTML Accept header returns HTTP 302; JSON requests always retain the
normal envelope, including when that flag is present. Navigation responses use
`private, no-store`, `noindex, nofollow` and `no-referrer`. There are no click logs
or new per-visitor identifiers. Canonical source URLs remain in resource `url`
fields, while `outbound_url` supplies the browser anchor destination.

Admin settings under Analytics control `content_links.utm.enabled` (default
true), `source` (default the configured website hostname), `medium` (default
`referral`) and optional `campaign`. Missing source configuration leaves URLs
untagged. Existing UTM values, repeated query keys, encoding and fragments are
preserved; metadata normalization and public feed/export source URLs are unchanged.

### Scheduler connection details

`GET /api/scheduler/configuration` is administrator-only and supplies the
on-demand connection dialog with `token`, `execution_url` and registered `tasks`
(`id`, `query_url`, `http_command`, `cli_command`). Captions and instructions
come from the task owners' component lookups. Reading never generates a token;
rotation remains `POST /api/scheduler/tokens` with administrator access and CSRF.

### Dashboard statistics

`GET /api/site/dashboard-stats?stats=<registered-id>` is administrator-only.
The normal JSON envelope contains `data.id`, `data.items` (stable metric `key`
and integer `value`) and `data.url`. Labels are resolved by the shared component
catalog, not returned by the domain resource. Unknown, inactive or hidden groups
return 404. Only the selected owner's lazy loader executes.

`Social/Posts/PostCreation::fromText()` prepares social text directly. Manual posts and comments preserve editorial additions; only import and its preview select editorial cleanup in Bots before shared validation. Comment history continues to return an `items` array with the same `at`, `actor`, and `changes.body` fields. The account editor uses the canonical URL from `Core/Identity/Views::accountEditorUrl()`; the resource remains authorized JSON data without HTML or component definitions.
