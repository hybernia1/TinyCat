# Core performance audit — November 24, 2026

English translation of the [archived original](./core-performance-2026-11-24.md). This document describes the state at the time, not current operating instructions.

The largest measured problem at this stage is repeated preparation of source translations and assets when the distribution inventory is invalid. Social is active on `tinycat.test`, but the compiled assets and translations do not match the current installation identity. Core correctly rejects them. A valid build in an isolated copy substantially reduced the time for both pages examined. Even with a valid build, specific unnecessary operations remain in core: repeated hashing of the package registry and a second assembly of framework metadata.

The original audit and measurements below were performed without runtime changes. The [implementation stage](#follow-up-implementation-without-preflight) describes subsequent fixes, new benchmarks, and synchronization of the live site. Work in progress on limiters and Social was preserved. The findings distinguish proven work from candidates requiring further verification.

## Scope and environment

- Starting commit `2683cce59b87140c7fa53056b7d3f008468a9e08` with existing uncommitted changes. The export contains the current working sources; it is not identical to the clean commit.
- PHP 8.4.12, Windows, filesystem cache, existing Laragon MySQL instance. The HTTP profiling workers reported that OPcache was enabled.
- Live read through verified HTTPS and the existing Apache server: `/login`, `/privacy`, `/api`. No accounts, cookies, settings changes, or application data writes.
- Isolated database `tinycat_perf_4aba60c1386f`: the canonical preparation tool copied only the definitions of 24 tables, with no live data. Reports and private configuration are in `.work/performance/core-audit-20261124/`.
- The isolated exports inherit the live distribution descriptor, activation, and package registry. The active assembly contains core and Social. This is not a measurement of core alone without modules.
- First, a profile of named PHP methods in an instrumented copy, followed by separate measurements without instrumentation. Instrumented times are not used as evidence of faster responses.

## Measured results

### Actual Apache

Five warm-up and 25 retained anonymous GET requests per path, sequentially, with no other benchmark running. Redirects were not followed; the response body was discarded. Compression was enabled.

| Path | Status | TTFB p50 / p95 | Median TTFB after subtracting connection setup | Transferred body |
| --- | --- | --- | --- | --- |
| `/login` | 200 | 147.957 / 194.878 ms | 122.014 ms | 1 704–1 713 B |
| `/privacy` | 200 | 302.258 / 325.935 ms | 276.063 ms | 4 836–4 844 B |
| `/api` | expected 404 | 66.119 / 75.882 ms | 43.567 ms | 137 B |

The wait after connection setup still includes transport and server scheduling; it is not pure PHP time. `/api` measures an error path, not a minimal successful API endpoint. Source: `live.json` in the working directory above.

### Valid build and source fallback

The canonical [compiler](../../tools/assets/compile-assets.php) created 900 files for the current selection in an isolated export. A second copy has the same runtime and build outputs, but two input inventories were renamed; it therefore uses the standard source fallback. No files were copied back to or changed on the live site.

The measurement order was build A, fallback A, fallback B, build B. Each round used one loopback worker, with the first request and two warm-up waves handled separately, and 25 measured requests per path. Each run had a separate cache. All measured responses were 200, and warm requests executed **0 SQL**.

| Path | Fallback A / B, p50 | Valid build A / B, p50 |
| --- | --- | --- |
| `/login` | 169.020 / 144.087 ms | 47.502 / 55.679 ms |
| `/privacy` | 362.371 / 334.796 ms | 63.148 / 63.026 ms |

The difference reproduces the cost of the fallback; it is not evidence of a change in production performance or full HTML content parity. Generated asset URLs naturally differ between the variants. Runs were not interleaved as individual pairs, and computer load fluctuated; therefore, no specific percentage saving is promised.

A separate valid build run with two workers and 30 measured requests per path: `/login` p50/p95 47.969/65.821 ms, `/privacy` 53.988/63.692 ms, all responses 200, and warm SQL again 0. This small test verifies concurrent application handling. It does not determine Apache capacity, behavior with hundreds of clients, concurrent use of the same session, or performance with a large database. At most three benchmark processes were available, including the parent.

Raw results: `compiled-a.json`, `fallback-a.json`, `fallback-b.json`, `compiled-b.json`, `compiled-concurrent.json` and adjacent request traces. The first `calls.json` uses the original export without valid inventories; `compiled-calls.json` uses the newly compiled build.

## Findings by priority

### 1. An invalid build causes significant overhead on every request

A live check using the existing [matchesSelection](../../App/Core/Support/CompiledTranslations.php) rejected both the asset and translation inventories. The presence of files alone therefore does not prove that the distribution path is used. This is not an invalidation bug: using a catalog from a different assembly could return incorrect components or resources.

In the uncompiled `/privacy` profile, [language_packages](../../App/Core/Support/Languages.php) triggered 30 calls to [TranslationSources::packages](../../App/Core/Support/TranslationSources.php). Each scans and fully validates 12 language JSON files, including duplicate-key detection. There were 371 calls to `document` in total: 360 for the language list and 11 more when reading the catalog. In the last instrumented sample, `document` alone took approximately 130 ms of self time. `/login` had 4 passes over the language list and 70 parsed documents in total.

In addition, source-mode `/privacy` performed 561 asset reads and 576 asset validations; the valid build had 15 validations and no need to assemble client bundles from source. These are call counts, not counts of unique files or physical disk operations.

**Recommendation:** first ensure a valid build that matches the activation and package registry. For the development fallback, load the list of available languages once per request, while preserving direct fresh reads for builds and validators. Then separately investigate a snapshot of repeatedly read assets. Do not hide inventory mismatches or bypass the ownership check. This audit did not deploy a new build to the live installation.

### 2. The package registry hash is recalculated every time catalogs are used

[matchesSelection](../../App/Core/Support/CompiledTranslations.php) uses `is_file` and `hash_file` on the package registry on every call. The live registry is 31,993 B. With a valid build, the profile captured 15 checks on `/login` and 49 on `/privacy`. The last `/privacy` sample showed approximately 6.0 ms of self time for this method; this is not an uninstrumented saving that can automatically be subtracted from TTFB.

**Recommendation:** use one explicit identity snapshot for a normal HTTP request, shared by readers, with invalidation when the selection or a package changes and during a lifecycle operation. Do not use a global persistent cache or `mtime` alone as proof that content is unchanged. The build and updater can change registries in the same process, and this must remain visible. First add a regression test for a registry change in the same process, then compare uninstrumented variants.

### 3. An independent module triggers a second framework build

[PackageRegistry::extend](../../App/Core/Modules/PackageRegistry.php) builds `Loader::fromSelection($root, [])->schemas(true)` to check for table conflicts. The framework is built again later for the actual runtime selection. Profiling both pages confirms two calls to `Framework::definitions`, two to `Loader::fromSelection`, and 26 to `Definition::parse`.

The last instrumented `/privacy` sample had approximately 7.2 ms of self time parsing definitions; the entire `PackageRegistry::extend` took approximately 7.4 ms including child calls. These times are not additive. They apply to an installation with an independent package, not automatically to every TinyCat build.

**Recommendation:** Share validated framework definitions within one explicit startup, or obtain the framework portion of the checked schema without a second catalog. Preserve conflict detection for tables, streams, paths, and metadata changes. Do not introduce a second manually maintained list of core tables.

### 4. Warm settings still use an exclusive coordination lock

[Store::settings](../../App/Core/Settings/Store.php) enters [Cache::synchronized](../../App/Core/Support/Cache.php) on first use in a request, even on a cache hit. Subsequent reads in the same request use the request cache. The profile confirms one lock per page, not one lock per settings item. In the latest instrumented samples, the lock's self time was approximately 0.27–0.31 ms.

The lock coordinates cache fills and invalidation; simply removing it or returning to an unprotected fill can publish stale settings after a concurrent write. **Recommendation:** Measure contention separately during slow reads and invalidation. Any split between read and write paths must have regression coverage for concurrency and transaction isolation. The current short test does not show that this lock is a practical capacity limit.

### 5. The global HTML shell loads a notification preview for the signed-in user

[DocumentData::prepare](../../App/Core/Ui/DocumentData.php) loads `Inbox::state` and six preview items for a signed-in user. For state, [Inbox](../../App/Core/Notifications/Inbox.php) uses a separate unread count and highest ID; the items require another query and ownership hydration. This is baseline work added for consumers of the shared shell. The preview is part of the current UI and is not automatically unnecessary.

**Recommendation:** On isolated signed-in fixtures with a large inbox, measure the query count, query plan, and hydration cost; only then compare combining aggregations or loading the preview when it is opened. This audit did not measure a visitor account or a large inbox, so it reports neither latency nor an N+1 finding here.

### 6. Sessions and small repeated operations

[Authentication::auth](../../App/Core/Identity/Authentication.php) opens a session, and [Session](../../App/Core/Http/Session.php) normally holds it until the end of the request. `withoutLock` is available for slow operations. Concurrent requests from the same visitor therefore behave differently from a benchmark without cookies. Globally closing the session early is not a safe minor optimization: CSRF, flash messages, and authentication may still write to it.

[Config::get](../../App/Core/Support/Config.php) creates a new immutable snapshot on every read. The `/privacy` profile recorded 103 snapshots, but only approximately 0.21 ms of self time. Routing made 148 `routeMatch` calls there, with approximately 0.12 ms of self time. [Resources](../../App/Core/Modules/Resources.php) repeatedly normalizes the root path and searches definitions for partials. These are candidates for simple local simplification, not the main causes of the hundreds of milliseconds measured. They do not justify a new general cache layer or the removal of validation.

## Production PageSpeed and page size

The supplied [mobile report](https://pagespeed.web.dev/analysis/https-apokalypsa-net/vxh1xef91vyjlcbq6y3fjv?form_factor=mobile) shows Performance 100, FCP/LCP/Speed Index of 0.9 s, TBT of 0 ms, and CLS of 0. This is a lab load of one page with a simulated mobile connection; the report has no field data from users. It does not establish maximum server latency under concurrent load.

The report also estimates 36 KiB of unused JavaScript, 13 KiB in image savings, and 130 ms from blocking resources. These are prompts to examine the specific asset and image selection, not measured savings or a reason to introduce a framework or break the current client runtime. This audit did not change frontend bundles or images.

## Verification and limits of the conclusions

- `php tests/run.php --only=tests/performance/hot-read-query-budgets.php` passed: feed 3/4, status 6/7, JSON feed 3/4, JSON status 7/7, tag 4/5, author 6/17, search 3/8. Each pair is the measured count / budget. Report: `.work/tests/runs/20261124-022151-f1dcf77e46/report.json`. This does not measure query plans against a large production database.
- When building the isolated build, the canonical compiler ran its own checks of modals, UI, and translations. No alternative build or test runner was created.
- Anonymous HTTP responses, a valid build, source fallback, and low concurrency with two workers were measured. The SQL profiler opens PDO before dispatch; zero SQL does not mean zero connection cost in a normal Apache request.
- The runtime was not changed; the full preflight, frontend suite, migrations, updater, rollback, and visual regression were not run. No change was made that required a final run of those checks.
- No high-volume import, EXPLAIN ANALYZE on representative large data, signed-in/admin benchmark, concurrency with the same session, Memcached test, or long-running Apache load test was performed. The result cannot be presented as a complete audit of all core services or a guarantee of subsecond responses under arbitrary load.
- The live site's data, configuration, modules, and build remained unchanged. The isolated database and exports are retained for reproduction; do not publish the private configuration.

Implementation order based on the evidence: a valid distribution path; limit repeated language loading in fallback; a snapshot of catalog identity with correct invalidation; eliminate the second preparation of framework metadata; only then address settings concurrency, sessions, and a large notification inbox. After each change, measure the relevant path and preserve ownership, transaction, and invalidation checks.

## Follow-up implementation without preflight

Following a subsequent request, the first four items in that order were implemented, including limiting repeated asset loading in source fallback. Settings locks, sessions, and notification queries were not changed. The full preflight was not run, as explicitly requested.

### Changes and cache boundaries

- [Languages](../../App/Core/Support/Languages.php) loads source language names once per current selection revision. Direct calls to `TranslationSources::packages` remain fresh, so build validators still detect file changes in the same process. Switching or leaving the selection invalidates the runtime list.
- [ClientAssets](../../App/Core/Support/ClientAssets.php) uses the existing `AssetGraph::withSnapshot` when assembling scripts and styles from source. Repeated reads within that assembly share sources and imports. The original state is restored afterward, and changing the selection clears the cache. The compiled branch does not create this snapshot.
- [CompiledTranslations](../../App/Core/Support/CompiledTranslations.php) shares the package registry hash only within an explicit read snapshot. [HttpKernel](../../App/Core/Runtime/HttpKernel.php) uses it for GET/HEAD. Write requests and direct build reads remain outside the snapshot; the selection and individual manifests are still checked. A selection revision change also refreshes package identity. Nested snapshots and exceptions restore the previous state.
- [Framework](../../App/Core/Runtime/Framework.php) also owns the three existing auxiliary resource definitions moved from the loader. It shares all 12 core definitions only within a single [Loader::load](../../App/Core/Modules/Loader.php); a second schema retrieval for an independent package does not need to parse them again. A separate subsequent load and build revalidate metadata and paths. The active build has 13 definitions in total, including Social.

No persistent metadata cache, new general cache system, or list of domains in core was introduced. SQL, schema, domain permissions, and published migrations were not changed.

### New measurement without instrumentation

The baseline and candidate use the same isolated dataset and matching inventories. Two independent workers serve requests sequentially; variant order is reversed for each pair. Eight warm-up pairs and 40 retained pairs per path and mode, with OPcache enabled and no concurrent tests or compilation. All responses are 200, and warm SQL is 0. This measures application cost in profiling workers, not Apache/TLS cost or production capacity.

| Mode / path | Baseline p50 | Candidate p50 | Median savings within pairs |
| --- | --- | --- | --- |
| Valid build, `/login` | 51.97 ms | 46.25 ms | 4.43 ms |
| Valid build, `/privacy` | 59.08 ms | 52.51 ms | 8.71 ms |
| Source fallback, `/login` | 143.23 ms | 106.40 ms | 35.63 ms |
| Source fallback, `/privacy` | 310.14 ms | 104.18 ms | 206.19 ms |

The median of paired differences is not the difference between two medians. Raw results are in `.work/performance/core-fixes-20261124/compiled-paired.json`, `fallback-paired.json`, and adjacent traces. This is not a promise of the same savings on another host.

A separate instrumented profile confirms that on `/privacy`, `Definition::parse` calls fell from 26 to 14, fallback language list loads from 30 to 1, document parses from 371 to 23, and asset validations from 576 to 147. Calls to `AssetGraph::read` fell from 561 to 354; some now return already loaded sources. These counts are not counts of physical disk operations. With a valid build, 49 manifest checks remain, but the registry hash is shared within the normal read scope. Attribution evidence: `calls-compiled.json.requests.jsonl`, `calls-fallback.json.requests.jsonl`, `call-summary.json`. Instrumented times are not additional evidence of the size of the latency savings.

### Synchronization and actual Apache

The build was created by the canonical compiler in a copy of the actual live installation, using its activation and package registry. Only six modified core PHP files were transferred to the copy and then to the site; all six original live files had previously matched the repository HEAD. The work-in-progress limiter and Social were not copied to the site. Before synchronization, the build inputs and activation were rechecked against the live files.

Six PHP files and 900 canonical build outputs were synchronized, with input inventories synchronized after their dependencies. Overwritten files are backed up in `.work/performance/core-fixes-20261124/live-backup/`; `sync.json` contains the original and new hashes. Old hashed bundles are not deleted. Configuration, deployment state, package registry, database, storage, and media were not overwritten.

Fresh before/after measurements over the same verified HTTPS connection: five warm-up and 25 retained anonymous GET requests per path, without cookies or concurrent tests.

| Path | TTFB p50 before → after | TTFB p95 before → after |
| --- | --- | --- |
| `/login` | 142.00 → 95.77 ms | 162.62 → 115.15 ms |
| `/privacy` | 303.27 → 95.13 ms | 309.49 → 122.17 ms |
| Control `/api` 404 | 66.89 → 72.98 ms | 81.03 → 91.44 ms |

The control 404 had a median of 45.51 → 43.91 ms after subtracting connection setup. A single block series proves neither a regression nor a speedup for this path; transport and load fluctuate. The large improvement in HTML pages includes both the invalid build fix and core changes; the interleaved benchmark above isolates the contribution of the core changes. Compressed HTML size changed slightly because of build output URLs; no reduction in page size is claimed.

Both live inventories now pass the identity check (`live-after-identity.json`). A native browser verified `/login` and `/privacy` at 390/1280 px: no horizontal overflow, `TinyCat` client loaded, and correct form elements and titles. Login loads four JS files and one CSS file from `/assets/build/`; subsequent HTTP checks returned 200 for them, and a separate curl request also confirmed immutable cache headers. This is a DOM/resource smoke test, not a pixel-level visual regression test, a login test, or a live administration test. Raw HTTP: `live-before.json`, `live-after.json` in the implementation working directory.

### Targeted verification

PHP lint, deterministic style checks, and PHPStan passed. Existing targeted runners were run; there was no full preflight or universal new profile. Each of the following reports has `source_changes_during_run: []`:

- First regression (`../../.work/tests/runs/20261124-024005-d343ccc6e8/report.json`): catalog, resources, registration, boundaries, failure recovery, languages, and compiled catalogs/assets.
- Invalidation and read paths (`../../.work/tests/runs/20261124-024211-d34f216819/report.json`): a new isolated worker verifies the runtime language list against fresh sources; source/compiled parity, snapshots, public routes, and query budgets passed.
- Final metadata and lifecycle (`../../.work/tests/runs/20261124-024426-a498ad3b6e/report.json`): catalog, resources, lazy registration, signed installations/activations/updates/rollback/restore, and build invalidation passed. The single lifecycle run took 434.915 s including child processes; their times are not added separately.
- Final source asset path (`../../.work/tests/runs/20261124-025336-883f1e5cf5/report.json`): UI contracts, components, public smoke including five authenticated admin renders, and asset graph passed after the source snapshot was added.
- Client scenarios (`../../.work/tests/runs/20261124-025404-a266361ba1/report.json`): `client-assets.cjs`, `translation.cjs`, `locale-urls.cjs`, and `language-menu.cjs` passed, including the deferred editor in source and compiled/minified bundles.

The catalog symlink escape fixture was skipped because the system could not create a symlink. Unselected groups are not presented as having been run. A full preflight before closing the entire stage, large-data testing, long-term load testing, Memcached, and concurrent access to the same session remain. This implementation does not mark the last three original candidates (settings, notifications, session/miscellaneous) as resolved.
