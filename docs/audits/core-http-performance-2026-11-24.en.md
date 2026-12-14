# Core: accounts, module inventory, and technical HTTP — November 24, 2026

English translation of the [archived original](./core-http-performance-2026-11-24.md). This document describes the state at the time, not current operating instructions.

Subsequent database and application fixes are described in the [implementation stage](core-list-performance-fixes-2026-11-24.en.md); the inventory and technical HTTP proposals remain open.

The third stage follows [bootstrap and assets](core-performance-2026-11-24.en.md) and [inbox and concurrency](core-data-performance-2026-11-24.en.md). The main new findings are account administration aggregates and unsupported sorts, the inventory cost of even inactive modules, and a full application startup before serving a deterministic avatar. Neither the runtime nor the live schema changed in this stage; preflight remains deferred.

## Method and evidence

The new isolated database `tinycat_perf_49c8d5a51403` was created using the canonical `prepare-performance.php` against the existing Laragon MySQL instance. It inherited the definitions of 24 tables and no live data. It contains 100,000 synthetic accounts with two managed roles, three statuses, synthetic bios, and uncorrelated creation and update dates. None were used to log in to the live site.

The SQL matches the current account selection and sorting. Each query and variant had two warm-up runs and 15 retained runs; time includes execute and fetchAll. The `EXPLAIN ANALYZE` plans are separate; instrumented plan analysis is excluded from the latency table. All variants returned identical result checksums. Measurements were taken sequentially, with no concurrent tests or other benchmarks.

Raw evidence is in `.work/performance/core-http-audit-20261124/`: `users-plans.json`, `mechanisms.json`, `avatar-http.json`, `avatar-calls.json`, and adjacent traces. The reproduction scripts are `.work/core-audit3-*.php` and `.work/core-audit3-avatar.py`. Do not publish the private configuration in the `database` subdirectory.

## 1. Account administration processes the entire population before returning a short list

[Actions::tc_admin_users_api_payload](../../App/Core/Identity/Actions.php) prepares the page and, separately, the overall statistics. For the default unfiltered selection, [ReadModel](../../App/Core/Identity/ReadModel.php) uses the same range of managed roles for the count and statistics. The statistics query already returns `total` as well.

| Operation on 100,000 accounts | Original SQL P50 |
| --- | --- |
| pagination count | 102.168 ms |
| overall status statistics including count | 184.667 ms |
| first page of 25 accounts by ID | 0.340 ms |
| page with offset 99,975 | 319.723 ms |
| first page sorted by `updated_at ASC, id DESC` | 414.623 ms |
| first page sorted by `status ASC, id DESC` | 530.614 ms |
| roles for a separate dashboard widget | 56.003 ms |

The count and statistics each scan 100,000 entries in the covering index `users_role_status_index`; a small number of queries does not mean little work. By contrast, the first page sorted by ID reads 25 rows through a reverse PRIMARY scan. Two global aggregates are not needed to load the 25 items themselves.

**Candidate:** for a truly unfiltered selection, use `stats.total` for pagination as well, or otherwise share the same aggregate. For a filtered list, the count of selected rows cannot be equated with global statistics. Any separate or lazy loading, or short-lived cache of statistics, must account for account changes and the meaning of the UI; these are not automatically equivalent behavior changes.

These are SQL operations of a specific administrative feature, not overhead added to every public request. Full authenticated HTTP was not measured in this stage. The existing `--user` profiler issue from the previous audit remains open.

## 2. Some sorts and deep offsets process all accounts

The original sort-by-update plan read all 100,000 rows and sorted them before returning 25 results. The experimental index `(updated_at ASC, id DESC)` changed the plan to a limited index scan:

| Query | P50 before | P50 with experimental index |
| --- | --- | --- |
| `updated_at ASC, id DESC`, first page | 414.623 ms | 0.580 ms |
| `status ASC, id DESC`, first page | 530.614 ms | 533.420 ms |
| deep offset sorted by ID | 319.723 ms | 311.602 ms |

Results remained identical. A single index does not, however, solve other sort orders or deep numbered pagination. The offset plan still processed 100,000 rows to discard the first 99,975.

**Candidate:** verify the actual combinations of allowed sort fields, directions, and filters from [AdminSorting](https://github.com/hybernia1/TinyCat/blob/af9a5b93e51f7223601051b75eb353184fcd6e8c/App/Core/Support/AdminSorting.php), then choose targeted indexes and potentially a narrower data selection. The added mixed-direction index was tested only for the stated direction; the opposite direction with a fixed ID tie-breaker must be verified separately. Do not automatically create an index for every column. Numbered admin pages cannot simply be replaced with a cursor without changing the UI contract.

This stage did not measure write amplification, index size, or repeated runs in the opposite order. The specific plan change supports the large difference, but this is not a final migration validation suite. The experimental index was removed; all 100,000 accounts remained in the isolated DB. Any implementation requires a new migration and a matching current fresh schema, preservation of published files, and verification of supported databases.

## 3. Inactive modules still incur an inventory cost

[Loader::availableSelection](../../App/Core/Modules/Loader.php) calls the full [SourceModules::inventory](../../App/Core/Modules/SourceModules.php) even for an empty selection. It loads the manifests of all available directories and also uses `Definition` to validate the source paths of their declared resources. Each request therefore incurs work dependent on available modules, not just active ones.

The experiment used small independent fixtures with three resources each (assets, translations, templates), without providers or activation. Each also has a PHP file that would throw an error if executed. Fifteen separate fresh CLI processes per variant measured only the `availableSelection(root, [])` operation, not PHP process startup:

| Available fixture modules | Active modules | Operation P50 |
| --- | --- | --- |
| 0 | 0 | 2.060 ms |
| 10 | 0 | 8.523 ms |
| 100 | 0 | 49.597 ms |

Fixture PHP was never loaded, so metadata-only safety works. The figures are neither Apache TTFB nor a benchmark with web OPcache. Fresh PHP processes have separate request, stat, and realpath caches; the filesystem may be warm.

**Candidate:** separate inexpensive availability and identity checks from repeated full validation of unselected resources, or use an explicitly invalidated inventory data snapshot. The shared runtime/build interpretation, detection of directory changes, duplicate IDs and missing sources, and suspension of dependent modules must be preserved. PHP from inactive modules must not be executed. With the current small setup, the impact is much smaller than with a hundred fixtures; this is not evidence of a current 50 ms TinyCat overhead.

## 4. A generated avatar goes through the full application startup

[GeneratedAvatar::respond](https://github.com/hybernia1/TinyCat/blob/af9a5b93e51f7223601051b75eb353184fcd6e8c/App/Core/Identity/GeneratedAvatar.php) constructs deterministic SVG from the ID and allowed parameters without a DB query. Its route, however, is reached only after [Application::start](../../App/Core/Runtime/Application.php).

Read-only HTTP measurements against the existing `https://tinycat.test/avatar/generated/v1/1.svg`, with HTTPS verification, five warm-up requests and 25 retained curl requests per variant:

| Response | TTFB p50 / p95 | Median after subtracting connection setup | Compressed body |
| --- | --- | --- | --- |
| normal GET 200 | 92.742 / 123.343 ms | 61.607 ms | 618 B |
| conditional GET 304 | 81.185 / 95.299 ms | 55.117 ms | 0 B |

The cache header is correctly set to `public, max-age=31536000, immutable`; `Set-Cookie` was absent. Curl has no browser cache and actually sent the requests to the origin. These figures therefore do not apply every time a normal browser displays an already cached avatar; they are mainly relevant to new or different URLs and actual revalidations. The number of HTTP requests also depends on the number of distinct authors, not directly on the number of content cards.

A separate instrumented profile in an isolated export with OPcache enabled confirmed 0 SQL queries, no session opening, and no source translation reads. Final sample: `svg()` itself 0.039 ms inclusive, application startup 22.685 ms inclusive; the process included 171 PHP files, including profiling helpers. These instrumented times are neither added to nor subtracted from live TTFB.

**Candidate:** consider a narrow technical delivery path for such a pure representation that requires less module registration. Preserve shared security headers, parameter validation, GET/HEAD, ETag/304, and installation and maintenance rules. The cost here is not in drawing the SVG; disk caching the SVG itself therefore has no demonstrated large saving without addressing startup, and unrestricted caching of arbitrary IDs would require a retention policy. The audit did not implement such a fast path.

## 5. Routing grows with the number of routes; the normal case is still inexpensive

[Router](../../App/Core/Http/Router.php) traverses routes sequentially. For dynamic routes, it rebuilds the regex; it evaluates `publicWebEnabled()` before comparing the path for every public route. `registerModule` also keeps a snapshot of existing fields for atomic registration rollback and validates new keys. These mechanisms serve a purpose and incur work as the configuration grows.

Synthetic warm in-process benchmark: modules of 20 routes each, 30% dynamic and 50% public, matching the last route, three warm-up dispatches and 40 retained dispatches. The availability callback was only an inexpensive `true`, with no DB or settings access:

| Routes | Registration | P50 dispatch of the last route | Public callbacks per dispatch |
| --- | --- | --- | --- |
| 200 | 0.750 ms | 0.228 ms | 100 |
| 1 000 | 5.150 ms | 1.104 ms | 500 |
| 5 000 | 81.480 ms | 8.693 ms | 2 500 |

This is a stress model, not the size or TTFB of the current installation. Candidates include a precomputed regex in the route record and a single availability evaluation per dispatch. Any optimization must preserve route order and overlaps, 405/Allow, parameters, disabled public web, and registration rollback. Without these conditions, a direct map of static paths could change their priority relative to an earlier registered dynamic route.

In the same inspection, [Api](../../App/Core/Http/Api.php) does not authorize all registered endpoints: the selected route checks identity and permissions. This is not a candidate for removing server-side authorization. In a typical small setup, routing has lower priority than large database scans.

## 6. Repeated `Request::input` merges arrays on every read

[Request::payload](../../App/Core/Http/Request.php) decodes the body only once, but `input()` repeats `array_replace_recursive(query, payload)`. A control experiment compared 25 reads of `field0` with obtaining the inputs once and using the same `Values::get` 25 times. The JSON was decoded before measurement; 40 retained warm samples:

| Keys / JSON size | Repeated `input`, p50 | One merge by the caller, p50 |
| --- | --- | --- |
| 10 / 441 B | 0.0192 ms | 0.0048 ms |
| 100 / 4 491 B | 0.0746 ms | 0.0076 ms |
| 1 000 / 45 891 B | 0.6533 ms | 0.0318 ms |
| 5 000 / 233 891 B | 4.5726 ms | 0.1625 ms |

A typical small form has a small cost here. For larger settings or bulk resources, obtaining the input once in the handler may be worth considering. Global memoization must first resolve the contract for changes to native query/post fields within the same process; this microbenchmark alone does not justify changing how fresh they are. This is not a measurement of the entire JSON parser or the entire HTTP request.

## 7. The readiness COUNT is more expensive, but a normal completed installation bypasses it

[Identity\Readiness](https://github.com/hybernia1/TinyCat/blob/af9a5b93e51f7223601051b75eb353184fcd6e8c/App/Core/Identity/Readiness.php) counts all matching accounts to determine whether at least one account has a password. With 100,000 records, the query had a p50 of 66.858 ms; an equivalent existence probe with `LIMIT 1` took 0.251 ms. The behavior for an empty table and a failed connection must also be preserved.

This cost is not automatically incurred on every production request: the core [HTTP policy](../../App/Core/Ui/Platform.php) skips database readiness when `install.complete` is set, and [Installer::isComplete](../../App/Core/Installation/Installer.php) uses short-circuit evaluation of the same flag. The original anonymous profiles had no readiness SQL. Optimizing the existence check makes sense for actual callers during setup or fallback, but has less impact than fixing the standard admin list.

[Providers::schemas](../../App/Core/Modules/Providers.php) also omits managed schemas of built-in owners from the standard non-managed collection. The existence of `ModuleSchemas::ready` alone therefore does not mean that every built-in API performs two SQL checks. Other module contracts may require explicit readiness; do not remove it or cache it indefinitely without preserving fail-closed behavior.

## Verification and next priorities

The targeted existing tests for module availability passed, including inactive PHP isolation, as did the admin sorting tests, including pagination, defaults, and invalid inputs: report (`../../.work/tests/runs/20261124-032851-9953449531/report.json`), `source_changes_during_run: []`, with no skips. This checked current contracts, not a new migration or a new HTTP fast path.

The documentation was verified against the diff, local links, and raw results. No preflight, frontend suite, supported upgrade of the new index, or authenticated HTTP load test was run. Previous fixes and work in progress were preserved.

Priorities for the next implementation: first, the still unresolved notification indexes and polling, and the auth profiler fix from the previous stage; then shared aggregation of admin accounts and the documented expensive sorts; followed by an inventory of larger module builds and technical delivery of avatars. Routing, merging small forms, and setup readiness are substantially smaller or narrower candidates. The measurements do not show a need for another general cache layer.
