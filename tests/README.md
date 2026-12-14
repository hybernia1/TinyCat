# TinyCat tests

Archive filters MySQL verifies bounded pages of discussion roots and direct replies, query plans including the total count, and actual concurrency between selection and the visibility check during hydration. The number of returned rows is not a general bound on the number of candidates examined, especially when many authors are inactive.

`tests/infrastructure/cache/settings-consistency.php` coordinates actual concurrency: SELECT → reader pause → writer commit and invalidation → cache fill. It uses an isolated MySQL database and a worker; it verifies the filesystem and a real Memcached instance when available. It requires at most three processes, including the main runner. An unavailable Memcached instance must be reported as a branch not run.

`tests/domains/scheduler/file-recovery.php` verifies an independent fixture with an active, disabled, and uninstalled owner, as well as a missing manifest or an already loaded provider. It includes actual Social retention and complete and partial orphaned branding sets, including protection for fresh files. `tests/domains/users/public-profile-cache.php` verifies that the ranking cache stores only IDs and counts; bio, name, avatar, status, and roles are loaded from current account data.

`tests/domains/accounts/avatar-storage.php` covers concurrent avatar saves, fallback to original files, rapid unique versions, rollback, and forced termination both before and after commit, including repeated orphan cleanup. Run the prepared scenario as a targeted run through the main runner; its registration alone does not demonstrate a pass.

`tests/infrastructure/cache/settings-boot.php` verifies configuration fallback without a database before installation and when only the completion flag is present. It must not mistake an operational connection or SQL error for a valid empty cache. It also verifies preservation of an already loaded request snapshot and isolation of cold transactional reads, with no leakage after rollback.

The installation API regression uses an isolated copy and a temporary MySQL database. It verifies an actual interrupted tables step, session/CSRF recovery, rejection of a missing snapshot and a foreign database, recovery from stdin without a session, and retrying the step. The POSIX branch also verifies configuration recovery with the original `0640` mode after the admin step fails. The Windows branch uses a new isolated root with a protected DACL and verifies the entire admin step, recovery, and resulting file permissions. It requires Windows PowerShell 5.1 and `proc_open`; it does not overwrite the working checkout's ACL. Count nested HTTP and PowerShell processes and any .NET compiler toward the four-process limit; when they run concurrently, run `php tests/release/installation-api.php` directly without an additional parent runner.

Focused Windows checks of the same entry point can be run with `php tests/release/installation-api.php --configuration-only` without a database, HTTP, or schema. They cover private staging in `storage/updates/installation-private`, the resulting DACL and file identity, disallowed ACEs, failures before writing, after flush, and after the move, the restricted input protocol, and missing platform capabilities. `--configuration-capability-only` selects only rejection of a missing helper or PowerShell. These scenarios do not replace a full installation API run.

The POSIX branch is part of the existing Ubuntu 24.04 / MySQL 8.4 quality CI. In an isolated checkout with the CI service, you can use `cp tests/fixtures/config.ci.php config.php` and `php tests/release/installation-api.php`. Do not use these commands to overwrite production or personal configuration. A local Windows run does not demonstrate POSIX guarantees.

Run commands from the repository root. `composer test` runs explicitly selected groups through the [main runner](run.php), including frontend scenarios. The `--list` commands below provide the current list. `composer preflight` also adds metadata, dependency audit, style, lint, PHPStan, translations, and repository security.

The main runner now schedules vetted PHP groups concurrently. The default `--jobs=3` is an upper bound on the number of groups, not permission to run three groups with an arbitrary number of workers. The runner reserves a process for itself, counts inherited parent runners, and each vetted group declares its own process and maximum number of concurrent child processes in the [concurrent groups list](support/parallel-groups.php). A directly invoked main runner has three slots for groups and their workers; under preflight, two remain. For example, a two-process group can run directly alongside one single-process group.

Groups without a vetted declaration run exclusively, without other groups. This currently applies to the frontend runner, installation API, signed lifecycle, and update rehearsal; their internal scenarios do not change. The resources test works with its own copy of resources in `.work/`, so its test manifests do not change the shared checkout. The launch order of independent groups may change; their shared asset preparation always finishes before the groups start.

```sh
php tests/run.php --jobs=3 --only=tests/quality/module-resources.php,tests/presentation/compiled-translations.php,tests/release/package-artifact.php
php tests/run.php --jobs=1 --only=tests/infrastructure/read-indexes.php,tests/infrastructure/settings-writes.php
composer preflight -- --jobs=3 --tests=tests/infrastructure/read-indexes.php,tests/infrastructure/settings-writes.php
```

`--jobs=1` preserves sequential execution for diagnostics. An invalid value fails before the build. A declaration that does not fit within the parent process budget fails without starting a worker; run the corresponding existing runner directly. After a failure is detected, no further groups are started; already running fixtures finish, including database and cache cleanup. Each group has its own log and retains its PASS/FAIL/SKIP status. Concurrent logs are printed after the entire group finishes, rather than interleaved line by line. The report retains groups that were not run as `not-run`; concurrent group times are not added to the parent time.

Run the [runner process regressions](tools/parallel-runner.php) directly: `php tests/tools/parallel-runner.php`. The controller, driver, and two real workers use all four process slots; an additional parent runner would reduce that capacity. The regressions verify overlap using a barrier between workers, slot reservations, exclusive groups, the inherited budget, cache isolation, completion after failure, and reports. Negative cases have their own reports; their combined result is in `.work/tests/parallel-runner-*/results.json`. Quality CI runs the same regression as a separate step before source verification.

Follow the [testing workflow during development](../AGENTS.md#testing-procedure-during-development) for selecting checks, ordering targeted runs, the final preflight, and handling failures. The final run requires stable sources, including with respect to other threads; changes during preflight can invalidate the result and cause an apparent package determinism failure.

The runners measure each PHP group, JS scenario, and preflight step. The result is in `.work/tests/runs/<run-id>/report.json`, live events are in `events.jsonl`, and output is in separate logs. The report includes environment versions, a source fingerprint, times, exit codes, skips, and items not run. A parent group's time includes its children; they must not be counted twice when totaled. `phase_timings` also contains operations within a group. The signed lifecycle records individual builds, CLI and recovery workers without storing their stdin or private arguments. These times are likewise not added to the parent group's time.

`php tests/run.php --list` and `php tests/frontend/run.php --list` list IDs. A targeted run uses `--only=ID1,ID2`, for example `php tests/run.php --only=tests/release/database-snapshots.php` or `php tests/frontend/run.php --only=embed.cjs`. A narrowed run is not a full preflight. The same listing and selection are available through `php tools/preflight.php --list` and `php tools/preflight.php --only=preflight/phpstan-level-8`. `composer preflight -- --tests=tests/domains/status/link-parser.php` runs all inexpensive source checks and only the selected PHP groups. This is targeted verification with groups not run explicitly identified in the report, not a full preflight. The same selection is available in manual quality CI through the `test_groups` input; without a selection, the full run remains the default. For an isolated hotfix, the targeted scope can be used as release source verification under the [impact rules](../AGENTS.md#verification-scope-by-impact). The default scope is the full release run for the current runtime and supported updates.

PHP lint batches the same files in groups of 16. The client asset fixture shares an immutable build only within a single run; each scenario has its own VM. The update artifact verifies determinism against an independent combined build; the fresh artifact still uses two builds. [Measured results and limitations](../docs/audits/test-optimization-and-local-cleanup-2026-11-12.en.md).

Native form validation prepares minified client bundles from a single immutable build for the entire scenario. Each route and language combination has its own PHP read; the repeated English scheduler uses the already loaded bundle. All 24 cases continue to run in separate real Chrome profiles.

The touch popover matrix retains 21 variants across three widths and two surfaces (126 combinations). It uses three browser contexts, one per viewport. Each scenario loads a new document, which resets JavaScript and event listeners; local and session storage are cleared before fixture scripts, and cookies before navigation. A clean-document check detects state leakage. Animations, touch controls, templates, and all combinations remain part of the run.

For four major versions, the module lifecycle builds only the variants used: the initial install and three update ZIPs. It does not produce their four unused counterparts. Separate package tests continue to verify determinism and `--both`; the lifecycle retains installation, activation, invalid packages, a cached provider, rollback, and interruption. The isolated lifecycle product contains two real languages (`en` and `cs`) and checks their client catalogs for every signed generation. Its updater scenarios therefore do not repeatedly generate the full translation matrix; the complete source catalogs and real package tests continue to verify all twelve languages. The reduction applies only to the fixture working copy, not to the sources or released artifacts.

`php tests/domains/accounts/module.php` verifies core identity: installation, startup, API, HTML, and build in a copy physically without Social. Both the PHP and HTTP workers check that no class from the `TinyCat\Social\` namespace is loaded. The same fixture also verifies the core mailbox, a generic opaque item, health warnings, fallback after the owner is disabled, and data preservation during payload migration. `php tests/domains/publishing/module.php` verifies clean core and Social domain storage in an isolated copy. `social-boundaries.php` in the same directory verifies following, social projections, and transactional cleanup without notification tables.

Both isolated copies for identity and domain storage are created under `.work/tests/tmp/`. For the build, they copy only the compiler and its validators, not all tools. The full language catalog build, database regressions, and HTTP identity scenarios remain.

`php tests/release/module-lifecycle.php` builds signed core and optional manifest modules; it verifies fresh CLI, HTTP resources, activation, inactive upgrades, an old loaded provider, migration failure, interruption, and rollback. `php tests/release/database-snapshots.php` verifies MySQL/MariaDB restoration of data, binary values, generated columns, foreign keys, views, and triggers.

## Environment

Independent targeted tests can run locally at the same time, with a maximum of four processes including nested workers. Each run must have its own DB, cache, working directory, and report; HTTP workers must also use non-conflicting ports. Do not pass a shared `TINYCAT_TEST_REPORT` or `TINYCAT_CACHE_DIRECTORY` to multiple separate runs. Run checks that share assets, packages, or installations being written sequentially. The runners themselves continue to preserve their order; do not run multiple full preflights at the same time. Evaluate the results of each targeted run separately.

The live installation for routine manual and browser verification is **https://tinycat.test/** in `E:/laragon/www/tinycat`, outside this checkout, using the existing Laragon installation. Before live verification, deliberately synchronize source changes to this installation; do not overwrite its configuration, storage, or media. The ignored checkout `config.php` is only for CLI and tests and loads credentials from an external configuration. Do not set up a separate Apache/MySQL instance or replacement server for it. MySQL fixtures use the same service but their own temporary databases; isolated HTTP workers are created only by specific runners as needed by the scenario. The live DB is not a fixture, and the `.test` designation does not authorize resetting it. Details: [local environment and isolated test boundaries](../docs/development/local-environment.md).

- PHP 8.4 and Composer dev dependencies as specified in the root README.
- The only database backend is MySQL/MariaDB via `pdo_mysql`. The [fixture helper](support/mysql.php) creates `tinycat_test_*` databases on the local service and cleans up only databases it created itself. HTTP workers share a private JSON descriptor in the working directory; they do not connect to the live DB.
- MySQL configuration and permission to create an isolated test DB for MySQL and installation regressions. CI uses [config.ci.php](fixtures/config.ci.php). The functional installation API test waits at most 120 s for fresh table creation; its other HTTP requests have a 30 s limit. This is not a performance budget.
- Node.js for the frontend; native scenarios also require a Chromium executable (`TINYCAT_TEST_CHROME`) or Playwright/WebKit (`TINYCAT_TEST_PLAYWRIGHT_MODULE`). An example of WebKit installation is in the [CI workflow](../.github/workflows/quality.yml).
- Specific groups determine additional integration requirements such as GD/WebP, ZIP/Sodium, or Memcached. SKIP means a check was not performed, not that the integration was verified.


## Main areas

`tests/domains/scheduler/deployment.php` exercises deployment admission through
Runner, Execution, both CLI entries and the registered scheduler/admin/health API
handlers in child requests. It uses an isolated application copy and disposable MySQL databases with descriptors under
the development workspace. Two task workers prove concurrent different tasks,
per-task exclusion, deployment/snapshot/rollback exclusion and process-death
recovery. The runner plus fixture and workers use at most four processes; this
group does not start an HTTP server. Authorization remains covered by the HTTP
API contract group.

| Area | Entry point or location |
| --- | --- |
| Architecture and UI contracts | `tests/quality/` |
| API and public routes | `php tests/http/api-contract.php`, `php tests/http/public-route-smoke.php` |
| Frontend | `php tests/frontend/run.php` |
| Rendering and translations | `tests/presentation/` |
| Domains | `tests/domains/`: users, status, bots, search, moderation, security, health and scheduler. |
| Cache and network infrastructure | `tests/infrastructure/`, including `cache/` and `network/`. |
| Assets | `tests/assets/` |
| Release, installation and rollback | `tests/release/`, `tests/release/updater/` |
| Development and maintenance tools | `tests/tools/` |

Only the main runner and this index remain in the root. The [audit](../docs/audits/tests-2026-11-10.en.md) and [inventory](../docs/audits/tests-inventory-2026-11-10.json) describe how the files were organized.

PHP generators and workers for client tests are in `tests/presentation/fixtures/`, JavaScript fixtures in `tests/frontend/fixtures/`, the HTTP router and data in `tests/http/fixtures/`, and included scenarios in `tests/http/cases/`. Common support belongs in `tests/support/`; shared data and configuration in `tests/fixtures/`. The runners list the current groups and frontend scenarios with `--list`. `tests/release/build-preparation.php` verifies cache lifetime, invalidation, both ZIP backends, and publication of prepared output. `tests/quality/module-catalog.php` verifies offline metadata loading, dependencies, source path boundaries, and transitional registration of current modules. `tests/quality/module-resources.php` verifies explicit selection of translations, components, and assets; exclusion of unselected sources; cache isolation; and consistency of the default build before and after the composition change. `tests/quality/runtime-registries.php` verifies clean definitions of tasks, maintenance, navigation, and health; their owners, removal, and minimal technical startup. The `tests/fixtures/modules/minimal-boot.php` fixture runs in a separate process with a temporary MySQL database. The fixture setup loads local service access details; runtime startup itself does not load local config or social domains. `tests/performance/hot-read-query-budgets.php` verifies current query budgets against live test queries in the default pass.

## Standalone checks and supporting files

`php tests/performance/mysql-tag-window.php --config=/private/performance/config.php` verifies tag queries against a prepared, isolated `tinycat_perf_*` database. It is not part of the main runner; the test and the [query standard](../docs/contracts/query-selection-standard.md) specify the prerequisites.

`tests/security/` is now an ignored local suite that is absent from a clean clone. It has its own instructions and is not part of the main runner; its older API scenarios require review before being added to CI.

Do not run every PHP/JS file as a standalone test. Some files are routers, workers, fixture generators, and included scenarios; their consumer determines their inputs and lifecycle. Preserve the cache isolation from `support/cache-isolation.php` and separate test databases. UI changes are also subject to the tests specified in the binding [modal](../docs/contracts/modal-contract.md) and [popover](../docs/contracts/popover-contract.md) contracts.

`tests/quality/module-pilot.php` verifies the vertical pilot from `tests/fixtures/modules/notes/`: explicit activation, its own schema and migrations on MySQL/MariaDB, real HTTP/CSRF and identity, shared rendering, assets, translations, task execution, and deactivation with data preservation. The worker and module are fixtures, not additional production applications.

`tests/domains/users/account-lifecycle.php` verifies the minimal accounts schema, selected lifecycle participants including the manifest, ownership of publishing cleanup, transactional rollback, and file effects only after commit.

`tests/domains/accounts/identity.php` verifies authentication using accounts alone, real HTTP sessions, CSRF, permissions, and the login cookie, including the old format, expiration, and password changes. The isolated worker is in `tests/fixtures/accounts/identity-worker.php`; it does not run as a standalone test or introduce production endpoints.

`tests/domains/accounts/onboarding.php` verifies registration and recovery using only accounts and reset tokens, shared validation, approval, expiration, single use, and token rollback when a password write fails. Delivery uses a test callback; it does not send real emails. It also checks the date policy without Settings and compatible Users inputs. The API suite continues to cover HTTP protections.

`tests/domains/accounts/profile.php` verifies profile writes using only the accounts table: permissions, allowed fields, partial requests, locale, bio, email preferences, changing one's own password, and rejection of an outdated hash. It demonstrates operation without Users, an HTTP request or session, and social services.

`tests/domains/accounts/administration.php` verifies administrative writes, password resets, roles and statuses, protection of the oldest administrator, and rechecking previously prepared data in a transaction. It runs only against `users`; the HTTP API suite continues to cover integration with avatar files and rollback on SQL error.

`tests/domains/accounts/avatars.php` copies the application without `App/Modules/Social` into an isolated workspace and verifies account resources, SVG, cache headers, an actual multipart upload, CSRF, the limiter, and file rollback. The HTTP worker `tests/fixtures/accounts/avatar-worker.php` uses only this copy; it does not run independently or expose production routes. Requires GD/WebP and cURL.

Development outputs use ignored `.work/`, separated from application `storage/`.
See [filesystem storage](../docs/development/storage.md#development-outputs).

`tests/infrastructure/read-indexes.php` verifies current account/inbox indexes,
stable ordering and recipient isolation on disposable MySQL databases. Notification polling
regressions cover state-only reads, bounded previews, mutation races, focus and
timer disposal in `notifications-state.cjs` and the native popover touch scenario.

## Update baseline

Preserve a historical fixture if it verifies a currently supported update, rejection of an unsupported state, immutability of published checksums, or recovery. An old name or version number alone is not a reason to remove a test. New domain regression tests should use the current schema; old applications should not be maintained as a second integration suite.

Domain fixtures create the current tables directly; the current moderation schema is verified by the [schema test](domains/moderation/schema.php). Atomic settings writes and cache invalidation are preserved by the [infrastructure test](infrastructure/settings-writes.php).

The declared minimum supported runtime update remains 9.0.5. The [update rehearsal](release/update-rehearsal.php) therefore continues to verify a signed update from this baseline, retries, recovery after interruption, and exact rollback; the `--baseline-version` parameter accepts only the minimum supported or current version according to the `Version::MINIMUM_UPDATE` and `Version::CURRENT` constants. Original PHP classes already loaded remain part of the rehearsal. Outputs are in isolated installations.

The [migration journal test](infrastructure/migrations.php) owns a single pass through the shared fixture: reading original long versions, conflicting history, transactions, and rejection of an unsupported state before data is changed. The checkpoint fixture preserves comparison of the current schema with a completed supported 9.0.5 installation, the original migration identities and checksums, and data belonging to disabled owners. Archived published files are not changed.

`tests/domains/status/write-concurrency.php` uses a disposable MySQL database,
an isolated runtime/media copy and one child worker to exercise replace/replace,
replace/delete, image removal/edit, delete/edit and ownership changes. The worker
starts with an older repeatable-read snapshot; both row and image references must
be rechecked with current locking reads. Parent and worker use at most three
processes including the main runner. `write-path-integrity.php` additionally
injects inbox-write and after-commit delivery failures into real status actions.

Rate-limit regressions in `tests/domains/security/rate-limiter.php` cover
transactional success quotas, request-scoped reputation queries, guest search
without CAPTCHA, and session-independent autocomplete. The MySQL limiter group
uses a disposable `tinycat_quota_*` database and one child worker to verify that
a concurrent reservation with an older snapshot cannot exceed the last slot;
rejected writes roll back. It never changes the live application's counters.

Avatar regressions cover current immutable storage, preserved existing upload
references, rollback on write failures, process-death recovery, concurrent row
locking, Unicode/XML initials and immutable name URLs. HTTP tests retain
upload/removal, authorization, CSRF and image validators; the retired appearance
PATCH endpoint must remain absent.

`tests/infrastructure/exports.php` verifies structured PDF/CSV/XLSX generation,
private output lifetimes, references and binary HTTP downloads in an isolated
core copy. Its single HTTP fixture worker is `tests/fixtures/exports/http-worker.php`;
the group stays exclusive (no audited parallel reservation). It uses no database
or live installation. Representative PDF/XLSX files remain under its `.work/tests/exports-*`
workspace for independent reader and visual checks.
