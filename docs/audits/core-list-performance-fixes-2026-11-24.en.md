# Account and inbox read fixes — November 24, 2026

English translation of the [archived original](./core-list-performance-fixes-2026-11-24.md). This document describes the state at the time, not current operating instructions.

Implementation of the documented findings from the [data audit](core-data-performance-2026-11-24.en.md) and [account audit](core-http-performance-2026-11-24.en.md). These are unreleased source changes. **Neither the new schema nor the runtime from this stage was deployed to the shared tinycat.test.** Deployment belongs in the shared updater with a lock, backup, and journal. The full preflight remains deferred at explicit request.

## Implementation

- [Notifications](https://github.com/hybernia1/TinyCat/blob/af9a5b93e51f7223601051b75eb353184fcd6e8c/App/Core/Notifications/Schema.php) move to version 3 through a new migration and fresh baseline. The indexes `(user_id, created_at DESC, id DESC)` and `(user_id, id)` support preview, pagination, and the recipient's highest ID. Published versions 1/2, their checksums, and the original fresh file remain unchanged.
- The [account schema](https://github.com/hybernia1/TinyCat/blob/af9a5b93e51f7223601051b75eb353184fcd6e8c/App/Core/Identity/Schema.php) has a separate version 3 migration and fresh baseline. Four mixed-direction indexes for both directions of `updated_at` and `status`, each with `id DESC`, preserve the existing sort order. Both migrations can continue after partial index DDL. Existing unique and other indexes are not removed.
- [Account management](../../App/Core/Identity/Actions.php) also uses `stats.total` for pagination when the selection is truly unfiltered. Filtered lists continue to count their own exact scope. No persistent statistics cache or count estimate is introduced.
- [Readiness](https://github.com/hybernia1/TinyCat/blob/af9a5b93e51f7223601051b75eb353184fcd6e8c/App/Core/Identity/Readiness.php) uses a limited probe instead of a total COUNT to check for an account with a password, preserving empty and error states.
- The [API](../../App/Core/Notifications/Api.php) adds authorized, user-specific `/api/notifications/state` without items and `/api/notifications/preview` with at most six canonical items. The existing paginated API and mutations remain compatible. Counts remain exact.
- [Polling](../../App/Core/Notifications/assets/polling.js) fetches only the state when a closed panel is unchanged. It fetches the preview on change, when the shared popover opens, and while the panel is open. It preserves `mutationRevision`, prevents overlapping requests, handles document visibility, and recovers from network errors. It cleans up the timer, listener, and observer on dispose or when the button is disconnected.
- The [renderer](../../App/Core/Notifications/assets/controller.js) does not replace a list containing focus; the next preview catches up after focus leaves it. The shared popover controller continues to own the frame, opening, focus, and position.
- The [manifest](../../App/Core/Notifications/assets/module.json) delivers polling only to the public frame. The access page without a header does not download it. The asset limit was not raised, and no additional runtime library was introduced.
- The [inbox page](../../App/Core/Notifications/Pages.php) passes the prepared state and first six hydrated items to the [document](../../App/Core/Ui/DocumentData.php), avoiding a repeated COUNT and preview query and hydration. The access layout without a header does not unnecessarily fetch the highest ID.
- The [profiler](../../tools/performance/lib/ProfileIdentity.php) creates a canonical session and resets the authentication request cache, so dispatch actually revalidates the identity. It rejects invalid, negative, nonnumeric, and noninteractive actors. It records the preparatory SQL query and time separately as `authentication_setup`; total HTTP duration includes this overhead. Session files are isolated for each run.

Production does not need Composer or Node. The API returns a shared data envelope without component definitions or HTML. Authorization and CSRF are not bypassed.

## Authorized HTTP measurement

New copies of the audit data: `tinycat_perf_342e9b43c5c0` (5 accounts, 310,100 notifications) and `tinycat_perf_1a44013fa37b` (100,000 accounts). The original audit databases were preserved. A synthetic administrator with ID 2 was activated in the account copy; the inherited AUTO_INCREMENT means ID 1 cannot be assumed.

The baseline includes the previous bootstrap and asset fixes; the candidate adds this stage. The indexes in the benchmark databases were created by the actual new migration closures; this isolated experiment is not an operational upgrade procedure. The data migration was separately verified through ModuleSchemas and the signed lifecycle.

After the first request and two warmup waves, 10 fresh HTTP requests per route and variant were retained, with filesystem cache and OPcache enabled and no concurrent tests. Middleware for protected endpoints accepted a real member or admin. Preparatory login is separate from dispatch SQL. The numbers are not Apache/TLS TTFB or production capacity.

| Path | HTTP p50 before → after | Dispatch SQL before → after | Entire JSON identical |
| --- | --- | --- | --- |
| `/api/notifications` | 839.772 → 44.263 ms | 4 → 4 | yes |
| `/api/users` | 345.460 → 183.595 ms | 5 → 4 | yes |
| `/api/users?sort=updated_at&direction=asc` | 747.792 → 240.485 ms | 5 → 4 | yes |
| `/api/users?sort=status&direction=desc` | 906.842 → 217.962 ms | 5 → 4 | yes |

Matching normalized SHA-256 hashes of the complete responses confirm equivalence. The new state endpoints are not presented as having the same content as the full list. Attempts with nonexistent synthetic actor 1 correctly failed and were not used as measurements. Valid data: `notifications-before.json`, `notifications-after.json`, `users-before-valid.json`, `users-after.json` in `.work/performance/core-list-fixes-20261124/`.

On the notification fixture, the full list response body was 9,601 B, state **121 B**, and preview 1,535 B in the profiling environment. The new endpoints had p50 values of 42.639/43.749 ms and dispatch SQL counts of 3/4, including standard account verification. Including preparatory authentication, the total count is one higher. These are not the size of the full production page or its compressed throughput.

A control using the same already indexed dataset and the same `/api/notifications`, with 5 warmups and 30 alternating pairs, produced baseline/candidate p50 values of 49.379/53.638 ms and a median paired difference of −1.953 ms in favor of the baseline (`runtime-control-paired.json`). **A speedup of the PHP runtime itself or zero overhead from the new functionality is therefore not demonstrated.** The dominant benefit comes from indexes, less data selection and serialization, and the removed COUNT. The small difference may include metadata work and environmental variation and was not reliably attributed to a single method.

## Targeted checks

After the source changes were completed, PHP lint, deterministic style, and PHPStan passed. The asset report passed for 25 scopes without increasing budgets, and the UI inventory was refreshed with the canonical generator.

- Migrations and boundaries (`../../.work/tests/runs/20261124-041517-d431aeda78/report.json`): version 2→3, partial DDL, retries, exact index columns and order, SQLite/MySQL fresh installations, data preservation, and module and class dependency boundaries.
- API and catalogs (`../../.work/tests/runs/20261124-035940-ac6b9b7ccf/report.json`): HTTP contract including authentication, state, preview, and recipient; compiled parity; UI contracts; and current query budgets.
- Sorting and identity (`../../.work/tests/runs/20261124-035452-612d13fd45/report.json`): shared COUNT only without filters, exact filtered counts, sorting, real sessions, and render-only templates.
- Native popup/polling (`../../.work/tests/runs/20261124-040440-3ad5af11b3/report.json`): touch matrix and new WebKit checks for preview focus at 390/1024 px. The first attempt had an incorrect test JSON envelope; after the fixture was fixed, the group passed.
- Additional frontend scenarios (`../../.work/tests/runs/20261124-040633-1e2740409c/report.json`): comment modals, admin viewports, and source/compiled/minified asset delivery. An earlier targeted run also verified module lifecycle, polling races, AJAX sorting, general popovers, and sizing; it is not presented as one complete frontend pass.
- Updater and artifact lifecycle (`../../.work/tests/runs/20261124-042156-ac8d34b9e2/report.json`): signatures, protected paths, backups/snapshots, signed installation/activation/upgrade, interruption, rollback, and build invalidation. The lifecycle took 429.709 s including child processes; their times are not added separately.
- Final profiler regression (`../../.work/tests/runs/20261124-043137-5877819d20/report.json`): canonical session, actual revalidation, separate setup SQL, and rejection of an invalid actor before report creation.

These successful reports have `source_changes_during_run: []`. Unselected groups were not run. Intermediate failed attempts remain saved and are not presented as a green pass. Neither a full preflight nor a release was performed.

## Remaining boundaries

An exact COUNT of a large unread inbox remains linear. The polling interval remains five seconds, with no coordination between tabs. No persistent per-user counter/cache is being introduced without an invalidation design. Deep numbered pages, filtered statistics, and other filter combinations may still process more data. The cost of the four account indexes in terms of heavy concurrent writes and disk usage has not been quantified.

The inactive-module inventory, avatar fast path, and extremely extensive routing remain proposals. Settings/session locks were not removed. The fixes do not demonstrate universally subsecond responses for arbitrary data or workloads.

Before operational/release sign-off, the deferred preflight and inspection of the specific release package remain outstanding. New source files and schema should be deployed together by the updater; live visual and authenticated smoke tests of this new version have not yet been performed.
