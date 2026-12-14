# Clean TinyCat core audit

English translation of the [archived original](./core-performance-and-code-2026-11-14.md). This document describes the state at the time, not current operating instructions.

Date: November 14, 2026. Revision c78ea3b355f38c0cf2a9ed0eb25f37a1314ace51 and eight in-progress files from the previous dashboard and administration stage. Runtime 6.0.2, product tinycat.core, environment https://tinycat.test/.

**This is an audit and material for discussion, not an approved implementation plan.** Application code, server configuration, schema, and user data were not changed at this stage. Previous in-progress changes were preserved.

## Conclusion

The first candidate is application startup and repeated metadata work. Even without functional modules, UI platform initialization runs twice, along with 215 provider checks and 67 definition validations. The database is not established as the main bottleneck on the small measured installation: a warm login has zero queries in the supplementary SQL trace, and the dashboard has three.

A separate low-cost option is asset delivery. Login loads 230,769 B of JavaScript, and the local Apache does not compress it in the verified responses. Other work is maintenance: more precise types, long positional calls, and large classes. Shortening a file or reducing the number of classes does not by itself speed up a request.

## Scope and method

- The clean core has eight tables and one administrator. It has no functional modules available, active, or installed; Social and Blog are absent from the measured runtime.
- All 508 source files in [App/Core](../../App/Core) were verified to match between the checkout and the installation after line-ending normalization. Generated files are excluded from the count.
- The runtime, registries, transport, configuration, cache, UI, translations, account read model, and selected parts of the updater were reviewed in detail. Other areas are in the inventory. This is not a security audit of every method.
- HTTP: existing Laragon Apache, HTTPS, and OPcache enabled. The final series has five sequential GET requests for each of seven routes. No concurrency, restart, cache clearing, large dataset, or server configuration change.
- SQL: fresh CLI processes against the same installation and database, using the existing ProfileDatabase. Read-only, no DDL. CLI times are not Apache times.
- Call counts: profiler in a private runtime copy. Its error was worked around only in that copy; see A10. Absolute instrumented times are not used as a performance promise.
- No preflight, load test, new server stack, or large-scale seeding was run. Mobile browser layout and CPU usage were not measured. Apokalypsa.net was not touched.

## Core map

Inventory: **314 PHP files, 26,762 lines of PHP**. Includes templates and migrations; these are not class counts or a complexity metric.

| Area | PHP files | Lines of PHP |
| --- | ---: | ---: |
| [Database](../../App/Core/Database) | 11 | 1 415 |
| [Discovery](../../App/Core/Discovery) | 4 | 208 |
| [Feeds](../../App/Core/Feeds) | 8 | 722 |
| [Files](../../App/Core/Files) | 3 | 408 |
| [Health](https://github.com/hybernia1/TinyCat/tree/fe85392a61fa998f1efcbe7b7c397a1e61dd540f/App/Core/Health) | 8 | 359 |
| [Http](../../App/Core/Http) | 13 | 1 741 |
| [Identity](../../App/Core/Identity) | 47 | 3 672 |
| [Installation](../../App/Core/Installation) | 6 | 803 |
| [Links](../../App/Core/Links) | 7 | 1 421 |
| [Mail](../../App/Core/Mail) | 4 | 314 |
| [Modules](../../App/Core/Modules) | 47 | 2 105 |
| [Notifications](../../App/Core/Notifications) | 14 | 576 |
| [Runtime](../../App/Core/Runtime) | 14 | 722 |
| [Security](../../App/Core/Security) | 13 | 1 217 |
| [Settings](../../App/Core/Settings) | 11 | 943 |
| [Support](../../App/Core/Support) | 32 | 4 307 |
| [Tasks](../../App/Core/Tasks) | 24 | 1 170 |
| [Text](../../App/Core/Text) | 8 | 643 |
| [Ui](../../App/Core/Ui) | 30 | 1 845 |
| [Updates](../../App/Core/Updates) | 10 | 2 171 |

Typical flow: index → Application.start → catalog selection → service initialization → contribution registries → route registration → HttpKernel → authorization → resource/UI.

80 routes are registered. The count alone is not an error: the core owns accounts, settings, updates, and other required functions. The data foundation consists of users, password_reset_tokens, settings, notifications, ip_action_limits, scheduler_runs, module_installations, and module_migrations.

## Measured baseline

### HTTP through actual Apache

TTFB includes a new TLS connection. The second time is time_starttransfer minus time_pretransfer: an approximate wait after transfer setup, not pure CPU time. Five samples are enough for orientation, not for p95, capacity, or an SLA.

| Route | Identity | HTTP | Median TTFB | Median wait after transfer setup |
| --- | --- | ---: | ---: | ---: |
| /login | anonymous | 200 | 76.4 ms | 51.6 ms |
| /privacy | anonymous | 200 | 62.6 ms | 36.6 ms |
| /admin | admin | 200 | 85.7 ms | 63.3 ms |
| /admin/users | admin | 200 | 119.3 ms | 81.2 ms |
| /admin/modules | admin | 200 | 109.8 ms | 87.7 ms |
| /api/users | admin | 200 | 70.1 ms | 47.7 ms |
| /api/settings/editor | admin | 200 | 76.2 ms | 43.9 ms |

/admin/settings is not a page: settings use the /api/settings/editor modal. /robots.txt is not registered without sitemap contributors. Their 404 responses in the indicative series are not established regressions or performance problems.

### Supplementary SQL trace

The settings cache was warm. File counts include the diagnostic wrapper. Peak memory of 6–8 MiB belongs to the entire CLI process, not an Apache/PHP worker.

| Route | SQL queries | Recorded SQL time | Loaded files |
| --- | ---: | ---: | ---: |
| /login | 0 | 0 ms | 158 |
| /privacy | 0 | 0 ms | 153 |
| /admin | 3 | 1.195 ms | 152 |
| /admin/users | 4 | 2.439 ms | 160 |
| /api/users | 5 | 2.585 ms | 144 |
| /admin/modules | 1 | 0.333 ms | 150 |

The helper time includes command execution and PDO buffering, but not subsequent PHP transformation. These are individual supplementary runs. They cannot establish performance with tens of thousands of accounts or identical SQL counts across all web states.

### Assets

| Page | JavaScript | CSS | Compression when requesting --compressed |
| --- | ---: | ---: | --- |
| /login | 230 769 B | 45 372 B | none, identity |
| /admin | 216 768 B | 45 302 B | none, identity |

This is the initial load of four scripts and one stylesheet; it excludes HTML, SVG, and other APIs. A repeat visit with a browser cache has a different profile. The variants actually referenced were measured. The httpd -M output confirmed filter_module, but not the compression modules deflate_module and brotli_module.

## Findings

Priorities are recommendations for discussion: address P1 first, P2 as follow-up work, and P3 only after evidence of benefit.

### A1 — Double runtime initialization, P1

[Application](../../App/Core/Runtime/Application.php), lines 26–56, sets up Resources and initializes Platform in start() and again in boot(). The profile confirms that both operations run twice on both /login and /admin.

Candidate: clear ownership of preparation and a single completion step. Preserve standalone boot(Context) for isolated scenarios, lazy callbacks, and service order. Do not introduce a product layer or a new DI container. Verify the result: one initialization, the same routes, contributions, and permissions, and a functioning core without modules.

### A2 — Repeated provider and descriptor checks, P1

[Providers](../../App/Core/Modules/Providers.php) repeatedly verifies class ownership using reflection and paths through validate, provider, checked, schemas, and schemaOwners. [Loader](../../App/Core/Modules/Loader.php) and [Deployment](../../App/Core/Modules/Deployment.php) reread or revalidate distribution metadata.

Login and dashboard each showed **215 provider calls, 67 validate calls** across 12 framework/technical definitions. Distribution::validate runs seven times.

Candidate: share validation results and derived metadata within a request for a specific immutable catalog. Do not remove ownership checks or trust the directory alone. A scoped catalog, module changes, and installation must have corresponding invalidation. Verify the benefit again with HTTP measurements, not just the profiler.

### A3 — Client code transfer and selection, P1/P2

The existing [.htaccess](../../.htaccess) supports compression, but the current Apache lacks the required module. First evaluate existing minified variants and compression of static text assets. This is a separate configuration change; the audit did not perform it and does not establish that all production servers have the same configuration.

The [Identity manifest](../../App/Core/Identity/assets/module.json) selects a shared entry for public and admin. Its [index](../../App/Core/Identity/assets/index.js) imports the avatar editor and registration of the admin user list. Login therefore receives more account functionality than it directly uses.

Another candidate: finer-grained client features in existing manifests, if their selection mechanism permits it. Preserve declared dependencies and account modals on public pages. Do not split Identity into optional modules, write a second loader, or edit generated files by hand. Also measure browser CPU usage.

### A4 — Repeated fingerprints, P2

[Resources::fingerprint](../../App/Core/Modules/Resources.php), line 34, repeatedly selects IDs, sorts, serializes, and hashes them. Login calls it 31 times, the dashboard 30 times. [CompiledAssets](../../App/Core/Support/CompiledAssets.php) and [CompiledTranslations](../../App/Core/Support/CompiledTranslations.php) already cache manifests, but repeatedly check their validity.

Candidate: cache the catalog fingerprint and verified manifest for the lifetime of the same selection revision. Preserve the fallback for a different activation. This is a smaller optimization than A1/A2; the number of calls is not the number of file reads.

### A5 — Account read model and SQL scaling, P2

[ReadModel](../../App/Core/Identity/ReadModel.php), line 27, uses SELECT *. [Query::count](../../App/Core/Database/Query.php), line 123, wraps the base query in a derived table. The SQL trace confirms both forms.

Candidate: use explicit projections for each read purpose and verify the plans for filtering, searching, and counting. MySQL may optimize the nested count; without EXPLAIN and a larger isolated dataset, we cannot claim otherwise or add indexes. Authorization must retain the data it needs, and the resource must not return internal columns. N+1 queries have not been demonstrated in the measured routes.

### A6 — Components and document preparation, P2

[Components::templates](https://github.com/hybernia1/TinyCat/blob/fe85392a61fa998f1efcbe7b7c397a1e61dd540f/App/Core/Support/Components.php), line 29, reads JSON catalogs and traverses their tree for extensions on first use. Subsequent calls use memoization. Compiled assets and translations therefore do not imply a compiled server-side component tree.

Candidate for later measurement: a prebuilt catalog in the build, tied to validation and correctly invalidated according to the selection. A single component structure must continue to serve both PHP and AJAX presentation.

The public [DocumentData](../../App/Core/Ui/DocumentData.php) and admin [Layout](../../App/Core/Ui/Admin/Layout.php) independently prepare parts of the identity, assets, flash messages, and document. Some of this can be unified without merging the different shells. Preserve noindex, authorization, and admin actions. For now, this is primarily a maintenance finding, not a proven significant performance problem.

### A7 — Type precision and readable code, P2

[Contributions](../../App/Core/Modules/Contributions.php), line 27, has 21 constructor parameters on one line. [Registries](../../App/Core/Modules/Registries.php), line 54, passes them positionally. Checking the bindings and safely adding a field are difficult.

Candidate: use named arguments, multiline formatting, and precise array shapes for fixed data structures. Closed internal states can use named types; do not unnecessarily close open module contracts with an enum. Do not create a DTO for every local array merely for form's sake.

Further specific cleanup: historical tc_admin_* names in Identity, mixed snake_case and camelCase, redundant imports within the same namespace, and vague `array<mixed>` at boundaries. Identify callers first. Do not rename compatible names, published migrations, or their identifiers wholesale.

### A8 — Large multipurpose classes, P2/P3

The largest are [Updates/Manager](../../App/Core/Updates/Manager.php) (1,152 lines), [Minifier](../../App/Core/Support/Minifier.php) (820), [Cache](../../App/Core/Support/Cache.php) (772), and [Links/Providers](https://github.com/hybernia1/TinyCat/blob/fe85392a61fa998f1efcbe7b7c397a1e61dd540f/App/Core/Links/Providers.php) (732).

Candidate: define responsibilities and then, if appropriate, separate private parts behind the existing facade. For Cache, separate backends, generated files, and diagnostics; for the updater, separate transport, path safety, journal, backup, and completion. Do not create duplicate implementations of shared services or move code solely based on file length.

### A9 — Operational performance of DB restore, P2, not yet measured

[Snapshots::restore](../../App/Core/Database/Snapshots.php), line 96, executes commands from the index individually. This branch has no explicit batching of INSERTs or transaction control for data blocks. The overhead may be significant on a larger dataset; today's audit did not run a restore.

Candidate: measure on a temporary DB, separate DDL with implicit commits from data, use bounded batches, and verify that restoration actually works. Do not disable backup guarantees. This is not a hot path for a normal page, so it does not belong in the first startup cleanup.

### A10 — Profiling tool bug, P1 before deeper profiling

[Instrumenter](../../tools/performance/instrument-performance.php), lines 66–67, stores insertions for the start and end of a function in a map keyed by offset. For a {} body, both offsets are identical and the second insertion overwrites the first. This causes an unexpected token finally syntax error, for example in the Loader constructor.

On a clean core, the problem occurred in 13 empty bodies. Failed profiles are not used as results. For supplementary call counts, these bodies were left uninstrumented only in a private copy. The tool's source remained unchanged.

Candidate: merge insertions at the same offset and add a small fixture for an empty function and constructor. A fatal error or incomplete bootstrap must result in a measurement error, not an apparent HTTP 200 and zero work.

## What to preserve

- Ownership of data and resources: core without universal content, Social/Blog separately.
- A single implementation of HTTP, DB, session, mail, jobs, cache, and updater.
- Lazy callbacks and registration without SQL, DDL, or operational side effects.
- Provider ownership checks, safe paths, and package verification.
- Authorization, CSRF, JSON contract, stable pagination, and visibility.
- Consistent components, modals, and popovers, including build checks.
- Immutable published migrations and checksums, and verified restore and rollback.
- Existing memoization of identity, settings, and catalogs; these measurements do not justify a new cache or Redis.

Readiness includes expensive check paths. However, according to [Platform](../../App/Core/Ui/Platform.php), line 26, and the SQL trace, normal hot requests on a completed installation do not execute them. It would be incorrect to claim that every page checks all tables through INFORMATION_SCHEMA here.

## Basis for agreement

Recommended order: **A10 → A1/A2 → repeat the same measurement → A3/A4 → A7**. A3 can be discussed separately as local configuration work. For A5/A6/A8/A9, first obtain evidence of benefit before undertaking a major refactor.

I would limit the first small implementation phase to a single initialization and sharing already verified metadata within the request. It is complete only when contracts and routes are preserved and a repeatable comparison has been made on the same setup. We are not promising a percentage reduction or target latencies now.

Short, targeted checks are sufficient during development: syntax and style, registries, offline startup, and HTTP smoke tests. For client features, also run the relevant UI and modal/popover regression tests. Run the full preflight before release, at the end of a complete phase. Release smoke tests must check actual HTML and resources after the update, not just the version and DB readiness.

## Measurement data

Routine supporting data is in the ignored working directory:

- HTTP (`../../.work/performance/core-audit-20261114/http-refined.json`)
- SQL and footprint (`../../.work/performance/core-audit-20261114/cli-sql-probes.json`)
- Login calls (`../../.work/performance/core-audit-20261114/calls-login.json`)
- Dashboard calls (`../../.work/performance/core-audit-20261114/calls-admin.json`)
- Assets (`../../.work/performance/core-audit-20261114/asset-footprint.json`)
- Inventory (`../../.work/performance/core-audit-20261114/inventory.json`)
- Source parity (`../../.work/performance/core-audit-20261114/source-parity.json`)

The results apply to a small local installation with one account. They do not prove throughput under concurrency, MySQL scaling, or production server speed.

## Follow-up phase of small changes

After agreement, a separate implementation phase followed. The figures above remain the original audit; the comparison below is after the changes:

- A1: the platform and resource selection are initialized only once. A repeated start is rejected before shared state is changed.
- A4: the fingerprint is retained for the current catalog revision. Both changing and leaving a scoped selection invalidate the cache.
- A7: the Contributions constructor uses multiline formatting, and Registries passes all items as named arguments. The public contract remains unchanged.
- A10: profiler insertions at the same offset are merged. The regression test covers an empty function, method, and constructor; the private profiling modification is no longer needed.

| Check | Before | After |
| --- | ---: | ---: |
| Platform::initialize on /login and /admin | 2 | 1 |
| Resources::configure on /login and /admin | 2 | 1 |
| Catalog::definitions on /login | 43 | 13 |
| Catalog::definitions on /admin | 40 | 11 |
| Provider verification on both /login and /admin | 215 | 215 |
| Registered routes | 80 | 80 |

Provider ownership checks remain unchanged. Any memoization of them belongs in a separate later phase. The comparison does not prove a percentage HTTP speedup; it reduces documented repeated work.

Targeted profiler, registry, and minimal startup tests, PHP lint, style checks, and PHPStan passed. Login, dashboard, account management, and the account API passed HTTP smoke tests. Four runtime files were synchronized to the clean tinycat.test installation, with the original files backed up. The database and Apache configuration were unchanged. The full preflight was not run in this phase.

Comparison data (`../../.work/performance/core-easywins-20261114/comparison.json`)

## A2 — follow-up optimization on November 15, 2026

Working changes after the 6.0.3 release share successful provider checks only for the duration of a single application startup over a catalog. The cache uses the identity of the immutable definition, keeps nested catalogs separate, and is invalidated when the Resources revision changes. It is discarded on both completion and exception; a subsequent installation or update in the same CLI process therefore verifies ownership again. The required interface is checked even when an already verified owner is reused.

Distribution retains only an immutable data fingerprint of the last successful validation. A change, including one through a PHP reference, requires revalidation; errors are not cached. The descriptor, activations, and package registry are still read fresh from disk. This is not a file cache or persistent cache, and it does not skip signature or path checks.

Comparison of separately instrumented copies of the same core 6.0.3:

| Check on both /login and /admin | Before | After |
| --- | ---: | ---: |
| Calls to Providers::provider | 215 | 71 |
| Ownership verification through reflection and the source root | 215 | 26 |
| ModuleSchema construction during metadata preparation | 45 | 15 |
| Registered routes | 80 | 80 |

SQL remained at 1 query for login and 3 for the dashboard; HTML sizes were 12,876 and 12,402 B. This is the current pair of runs, not a change from the original warmed SQL baseline. HTTP 200 responses were confirmed through the actual Apache server. Seven sequential samples after two warm-ups showed median TTFB for login of 54.04 → 58.92 ms and for privacy of 58.27 → 49.67 ms. The mixed result of this small series does not prove an HTTP speedup; the documented result is the elimination of repeated work. Verified TLS was used through system curl. The original attempt using the PHP HTTP sampler failed because the local certificate was not trusted and is not a latency measurement.

Registry tests (67 checks), minimal startup (44), module catalog (77, symlink fixture unavailable), module pilot (69), isolated core/accounts (541), resource selection (57), module boundaries (1,620), dependency checks, lint, style, and PHPStan passed. The full preflight was not run in this intermediate phase. Three runtime files are synchronized to tinycat.test with backups, without changes to the DB or server configuration. The changes are not part of the already released 6.0.3 packages.

Supporting data: counts before login (`../../.work/performance/core-metadata-20261115/before-login.json`), counts after login (`../../.work/performance/core-metadata-20261115/final-login.json`), counts before dashboard (`../../.work/performance/core-metadata-20261115/before-admin.json`), counts after dashboard (`../../.work/performance/core-metadata-20261115/final-admin.json`), and verified HTTP comparison (`../../.work/performance/core-metadata-20261115/http-verified-comparison.json`).

## A3 — Client dependencies and transfer, November 15, 2026

The working changes separate the user list, its filters, refresh, and hydration into the existing Identity admin entry point. The public entry point no longer loads this adapter. Account resource dialogs and the avatar editor remain shared because signed-in users also use them on public pages. No new loader or duplicate dialog implementation was created. List components remain selected only for user administration, while the adapter is also available in the admin area for subsequent actions.

The current live installation already used minified variants before this stage. The figures are therefore not directly comparable with the original raw baseline in the audit table. Separating the adapter alone reduced the four login scripts from 187,695 to 186,148 B. The main gain comes from gzip: the same current set transfers 46,655 B, approximately 75% less than the original uncompressed transfer. CSS is 37,925 B uncompressed and 8,021 B with gzip. These are not measurements of browser CPU or full-page latency.

In the local Laragon Apache installation, the already available mod_deflate was enabled after backing up the configuration and successfully running `httpd -t`. A native graceful restart refreshed the existing Apache without creating a new stack; MySQL was not restarted. The existing `.htaccess` specifies the compressed MIME types. Actual responses confirm `Content-Encoding: gzip`, `Vary: Accept-Encoding`, HTTP 200, and immutable caching of static assets. SHA-256 confirms that all four downloaded and decompressed scripts match the compiled files. This server change applies only to local Laragon; it is neither part of the distributed application nor a production change.

Checks passed for client sources and compiled bundles (184 checks), UI contracts, translations, the asset graph and budgets including the platform build, compiled translations (173), shared JSON renderers (5,833), native dialog validation (133), sidebar refresh, sorting, and list refresh races. The test wrappers for admin scenarios now explicitly load the admin entry point. The full preflight was not run. The Identity runtime and generated core assets are on tinycat.test, with backups.

Evidence: original JS (`../../.work/performance/core-assets-20261115/before-js.json`), current JS including gzip (`../../.work/performance/core-assets-20261115/after-js.json`), and verified compression headers (`../../.work/performance/core-assets-20261115/compression-headers.txt`).

## A2/A3 — verification with modules, 15 November 2026

The next stage compared explicit core, Social, Blog, and Social+Blog builds. It did not activate modules on the live tinycat.test, which remains core-only. The startup comparison uses separate instrumented exports of the 6.0.3 release and the working changes, the actual Application::start, and a clean technical configuration. Domain-page dispatch and queries against the operational database are outside this profile.

| Build | Providers::provider before | After | Routes before and after |
| --- | ---: | ---: | ---: |
| Core | 215 | 71 | 80 |
| Social | 252 | 80 | 163 |
| Blog | 251 | 83 | 120 |
| Social + Blog | 288 | 92 | 195 |

The registered task IDs remained the same in all builds. The current client dependency check also confirms that no public route receives the admin account-list adapter, even through module imports. The admin area retains it for direct and subsequent account actions.

Blog declared CSS on all public and admin pages and publishing.presentation on all public pages. The declaration now matches its homepage, archive, articles, and admin editors/resources. In the Blog-only build, /login and /privacy shrank by 16,146 B of source JS and 9,937 B of CSS; these are aggregated source lengths, not minified transfer sizes. When Social is also active, its interface still needs the presentation dependencies, so the selection correctly shares them and this JS saving does not add up. General admin pages, login, privacy, and /social no longer receive Blog CSS.

Social had two public entry points, the second of which imported the first. AssetGraph already deduplicated them; the declarations were consolidated without claiming any further transfer savings. Social's broader public bundle remains an open item: the feed, search, profiles, and status detail share AJAX navigation, while the public shell provides global dialogs. Further reduction requires separating actual client capabilities and respecting document transitions; narrowing routes alone could break subsequent navigation or the editor.

The regression matrix in module-resources has 161 checks for selection, imports, cache, and compilation. Blog-only scenarios (601), combined Blog/Social scenarios (90), AJAX CRUD, drafts, module switching, and 16 responsive layouts passed. The platform asset report passed for 14 scopes. The new /blog has the same budget as the existing public homepage; existing limits were not increased. Translations, lint, and style checks passed. The full preflight was not run at this intermediate stage; the module changes have not been released.

Evidence: matrix before declaration changes (`../../.work/performance/module-assets-20261115/before.json`), matrix after changes (`../../.work/performance/module-assets-20261115/after.json`), platform report (`../../.work/performance/module-assets-20261115/platform-report.json`), and combined startup after optimization (`../../.work/performance/module-assets-20261115/start-after-combined.json`).

## Shared UI instead of module branches — 15 November 2026

The mobile `.toast` and `.toast-stack` rules moved from Social feedback-mobile to the shared toast stylesheet. Social retained its feed alert rule. The check confirmed that the set of all 762 rules remained the same; the approved cascade baseline records their new ownership and order. Core and Blog-only now receive the same mobile toast behavior without enabling Social.

`ui.filterPanel` centrally prepares the reset of text field, textarea, checkbox, and select values. Repeated loops were removed from accounts, the scheduler, Blog, bots, their workspace, and moderation. Hydration itself does not change default values. Partial synchronization of an existing filter uses an explicit list of names so that unrelated fields with unsaved input are not adopted as the new default state.

The old Blog editor URLs remain available, but after authorization they redirect to the canonical list with a resource fragment. The hidden data-article-open marker and the module hydration that opened the editor were removed. The existing dialog-history and resource loader now own initial opening, reload, and Back/Forward navigation.

Both simple Blog lists declare an API prefix in the existing T.lists.register and delegate shared handling of read/write responses to T.lists.result. Domain forms, components, and URLs remain in Blog. Core checks the endpoint boundary and origin; refreshes continue to use existing cancellation and stale-response protection. More complex workspaces were left to their owners. An unnecessary empty account hydration call was also removed; existing asset limits were not increased.

Blog-only scenarios (603), combined Blog/Social scenarios (90), AJAX CRUD and 16 layouts, native dialog and filter reset validation (135), history including both article fragments (82), popovers (782), mobile sizes (85), admin viewport (252 cases), JSON renderers (5,833), list races, toasts, client bundles (184), UI contracts (192), the CSS baseline, source and platform asset budgets, lint, style, and PHPStan passed. The popover touch matrix timed out while opening the notification panel in the first parallel run; its full standalone rerun passed (21 variants, 198 checks). Without further evidence, this is not described as a fixed bug or a suppressed test.

Shared runtime files and core bundles were synchronized to tinycat.test with backups; HTTP returns 200 and the domain remains core-only. Blog and Social were verified in isolated fixtures. The full preflight was not run at this intermediate stage, and the changes are not part of the published 6.0.3 release.
