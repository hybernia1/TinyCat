# Core: inbox, polling, and concurrency — November 24, 2026

English translation of the [archived original](./core-data-performance-2026-11-24.md). This document describes the state at the time, not current operating instructions.

The [implementation stage](core-list-performance-fixes-2026-11-24.en.md) describes subsequent fixes and verification. The original audit state is preserved below.

Follow-up audit after the [bootstrap and asset fix](core-performance-2026-11-24.en.md#follow-up-implementation-without-preflight). The largest new finding is missing index support for two notification queries and repeated loading of the full inbox page for a six-item header. This stage did not change the production runtime, published migrations, or live installation. Preflight remains deferred as requested.

## Environment and method

- A new isolated database `tinycat_perf_4ddd792b5ffd` on the existing Laragon MySQL instance, prepared using the canonical `prepare-performance.php`. Only the definitions of 24 tables were copied, with no live data.
- Five synthetic accounts, totaling **310,100 notifications**: inboxes of 100, 10,000, and three of 100,000 rows. The large inboxes have 0%, 100%, or 1% unread. Creation times are not ordered by ID.
- Queries match the current [Inbox](../../App/Core/Notifications/Inbox.php) methods: exact unread count, the recipient's highest ID, and a six-item preview including the actual projection and JOIN on the actor.
- Native prepared statements, measuring execute + fetchAll; three warm-up and 25 retained samples for each query, recipient, and variant. `EXPLAIN ANALYZE` runs separately. No other tests or benchmarks ran concurrently.
- This is warmed SQL on local MySQL, not HTTP latency, PHP rendering time, or a cold buffer pool. The fixture has no actors or domain hydration of items; this measurement does not cover their cost.
- Raw evidence and reproduction scripts: `.work/performance/core-data-audit-20261124/` and `.work/core-audit2-*.php`. The private configuration contains connection details; do not publish it.

## 1. The six-notification preview scans the entire inbox

Without a filter on `read_at`, the current index `(user_id, read_at, created_at)` cannot provide the requested `created_at DESC, id DESC` order. For an inbox with 100,000 items, the plan read all 100,000 matching rows through `notifications_key_unique`, then sorted them and selected six. It joined the actor only for those six results. Neither an N+1 query nor the join was the main problem.

The experimental index `(user_id, created_at DESC, id DESC)` changed the plan to read six rows directly in the requested order. Result checksums remained identical for all recipients and all variants.

| Query / 100,000 items, 1% unread | Original p50 / p95 | Both experimental indexes, p50 / p95 |
| --- | --- | --- |
| six preview items | 713.148 / 777.000 ms | 0.212 / 0.298 ms |
| highest recipient ID | 49.915 / 55.873 ms | 0.079 / 0.114 ms |
| exact unread count | 0.604 / 0.929 ms | 0.506 / 0.555 ms |

For an inbox with 10,000 items, the preview took 60.636 → 0.250 ms; with 100 items, 0.471 → 0.207 ms. The effect therefore depends on data volume. This does not automatically save hundreds of milliseconds on a small installation.

[DocumentData::prepare](../../App/Core/Ui/DocumentData.php) loads this preview for the logged-in user in the shared public frame. The cost can therefore affect a page that is otherwise unrelated to the inbox.

## 2. Finding the highest ID also scans all of the recipient's data

In the original plan, `SELECT COALESCE(MAX(id), 0) FROM notifications WHERE user_id = ?` scanned 100,000 entries in the covering index `notifications_user_index`. The new date-order index alone did not solve this operation: p50 remained 46.605 ms.

A second experimental index `(user_id, id)` enabled MAX optimization without scanning the entire range (`Rows fetched before execution`). It cannot be replaced by assuming that creation dates are always ordered by ID.

**Recommended fix for these two points:** add a new migration to the owned notification stream and update the current fresh schema accordingly. Do not change published migrations or their checksums. Verify MySQL and SQLite, upgrade/rollback, existing indexes, and pagination, including identical timestamps and older cursors. The existing unique key and unread index serve different purposes and are not automatically redundant.

### Reverse order and write cost

After the first measurement, both indexes were removed and recreated. In a repeat run for the same large inbox:

- with indexes before removal: preview 0.405 ms, MAX 0.212 ms;
- after removal: preview 679.307 ms, MAX 49.865 ms;
- after recreation: preview 0.821 ms, MAX 0.393 ms.

The resulting rows again had identical checksums. This supports attributing the large difference to the plans, not merely to warming or run order. Details: `notification-plans.json`, `notification-recheck.json`.

Also measured were 15 retained, committed batches of 100 inserts after two warm-up batches; parameter preparation and subsequent cleanup of the measured rows were excluded from the timing. The original variant's p50 was 9.645 ms; with two indexes it was 9.503 and 7.671 ms in two rounds; p95 was approximately 26 ms. This small batch test **does not establish zero index cost** or higher write performance. Commit variability obscured their individual overhead; larger concurrent writes and disk requirements remain unverified.

The experimental indexes were ultimately removed again. The database and all 310,100 notifications were preserved for further work (`restored-schema.json`). The live schema was unchanged.

## 3. Header polling every five seconds loads a full page

[Controller](../../App/Core/Notifications/assets/controller.js) has a default interval of 5,000 ms, and the [component](../../App/Core/Notifications/assets/components.json) declares the same value. Polling is skipped when the document is hidden or a request is already in progress, which is correct. Every subsequent poll, however, calls `GET /api/notifications` with `cache: no-store` regardless of whether anything has changed.

For this request, the [API](../../App/Core/Notifications/Api.php) performs the same paginated pass as for the full list: it reads 41 rows, returns up to 40 serialized items, and calculates the state. The header then displays only `state.items.slice(0, 6)`. This means up to 35 unnecessarily loaded and 34 unnecessarily delivered items per header poll, plus their hydration and serialization. This also applies when the content has not changed.

For 100 visible, unblocked tabs, the five-second timer alone corresponds to approximately **20 requests per second**. This is an arithmetic estimate, not a load test; slowdowns, browser scheduling, and the overlap guard can reduce the actual rate. The current implementation has no shared polling coordinator across tabs.

**Recommendation:** separate lightweight state reads from the paginated list, preserving the canonical API format and authorization. Load the six-item preview only where needed and, depending on the chosen UX, when it changes or opens. Preserve exact state values, cursors, and `mutationRevision` protection; do not introduce a general user inbox cache without invalidation. Verify the current inbox page, an open preview, multiple tabs, document hiding, and concurrency with changes/deletions.

## 4. The exact unread count remains linear

With 100,000 unread notifications, the original `COUNT(*)` takes approximately **50.300 ms**, and still takes **50.038 ms** with the new indexes. The existing index is usable, but the exact aggregate processes all unread items.

The `99+` badge does not need an exact large number, but the current API contract returns `unread_count` exactly, and it is also used in other text. Therefore, a count capped at 100 cannot be returned without changing the contract. Any stored counter would need atomic updates on delivery, reading, and deletion, account lifecycle handling, and drift correction. This is not a safe cosmetic query change.

## 5. The inbox page repeats work that has already been done

[Pages::page](../../App/Core/Notifications/Pages.php) loads the inbox page and separately counts unread items. The shared frame then counts unread items again, finds the highest ID, and loads six preview items. In the source flow, this amounts to five notification SQL calls before any domain hydration, including the same COUNT twice. The first six items in the main list may overlap with the header.

One candidate is to pass already prepared raw data and state to trusted server-side callers. The different excerpt lengths and the header's meaning relative to the paginated list must be preserved; an arbitrary cursor page cannot be cached as the latest preview without distinction. The full HTTP page was not profiled at this stage; the stated count comes from specific calls in the source.

## 6. Locks do cause waits, but they protect consistency

The controlled experiment used one holder and one reader at a time in separate PHP processes. The holder held the relevant lock for 100/250/500 ms and signaled when it had acquired it. These are not naturally observed lock-holding times or a capacity test.

| Mechanism | Holder | Control read | Blocked read |
| --- | --- | --- | --- |
| warmed settings cache | 250 ms | direct cache read 0.348 ms | `Store::setting` 247.250 ms |
| warmed settings cache | 500 ms | direct cache read 0.306 ms | `Store::setting` 500.709 ms |
| session with the same ID | 250 ms | different session ID 0.382 ms | same ID 249.565 ms |
| session with the same ID | 500 ms | different session ID 0.440 ms | same ID 504.978 ms |

On the first settings read, [Store](../../App/Core/Settings/Store.php) coordinates even a cache hit with an exclusive lock. The direct cache read in the table is only a control for the mechanism, **not a safe replacement**: it does not handle a stale fill racing with invalidation. An existing consistency test explicitly covers this problem. In addition, an existing test shows that a primed request snapshot is intentionally stable inside a transaction; this is not a newly discovered bug.

With the file-based PHP handler used, [Session](../../App/Core/Http/Session.php) serializes requests with the same ID. The existing `withoutLock` closes the session during slow I/O and reloads it afterward. Closing it earlier throughout the kernel is not justified: CSRF, flash, and authentication may write to it. A reasonable next measurement is to examine specific slow read endpoints; any lock release must preserve concurrent session changes. The experiment verified that those changes were preserved.

Evidence: `lock-mechanisms.json`; the settings experiment measures the filesystem cache. Separate existing regression tests also verified Memcached, but this is not a benchmark of its contention.

## 7. The profiler's current `--user` option does not establish a valid session

The [profiling router](../../tools/performance/lib/profile-router.php) sets only `auth_user_id`. [Authentication](../../App/Core/Identity/Authentication.php) also requires a valid `auth_credential`. On an isolated real account, the audit confirmed:

- session with only an ID: `auth()` returns an unauthenticated user;
- session created with `authLogin(1)` and then revalidated: user 1 is authenticated.

This means the current `--user` option is not a reliable way to measure the authenticated application. The tool fix must use canonical authentication, preserve identity verification during the actual request, and separate or clearly report the overhead of preparing the benchmark session. Add a regression test for an endpoint that requires login; HTTP 200 from a public page alone is insufficient.

All previous benchmarks performed in this chat were anonymous, without `--user`, so this finding does not invalidate them. The new SQL results above are direct measurements and are not presented as authenticated HTTP profiles. The profiler was not fixed at this stage.

## Verification and recommended order

The existing runner passed for `tests/domains/notifications/inbox.php`, `tests/infrastructure/cache/settings-boot.php`, and `tests/infrastructure/cache/settings-consistency.php`. The consistency test passed for both filesystem and Memcached, with no skips. The report (`../../.work/tests/runs/20261124-031233-1672575015/report.json`) has `source_changes_during_run: []`. This is targeted verification of current contracts, not a test of the as-yet unimplemented migration.

The documentation was verified against the diff, local links, and raw reports. Production PHP/JS was unchanged during this audit stage; no preflight, new frontend pass, deployment, migration, or load test of a live installation was performed.

Based on the evidence, the next implementation stage should proceed in this order: fix profiler authentication; add the indexes and verify the supported migrations; reduce polling to the data needed; eliminate duplicate inbox preparation; only then address exact large counts and specific long-held locks. The new indexes alone will not solve full polling every five seconds or a large unread count.
