# Completion of installation adapters and coexistence of Blog and Social

English translation of the [archived original](./platform-completion-2026-11-12.md). This document describes the state at the time, not current operating instructions.

Date: November 12, 2026. This follows stages [1A](core-services-stage-1a-2026-11-12.en.md), [1B](core-services-stage-1b-2026-11-12.en.md), and the [implementation plan](../plans/core-services-and-feature-modules.en.md).

The specified scope has been implemented and deployed at **https://tinycat.test/** as **6.0.0-dev.3**. Both Blog and Social are active. This is a development package, not a new public release; the latest published version remains 5.22.2.

## Implementation

- Core selects `/` and `/admin` from named contributions. The homepage, dashboard, and theme are not global overrides made by Blog or Site. The `site.homepage` and `site.theme` options are in settings; an active fallback applies when the owner is disabled. Navigation provides access to both `/blog` and `/social`.
- Publishing stores the publication kind: `post` or `article`. The social feed, search, sitemap, statistics, exports, embeds, editor, links, and bot queues must not present an article as a status. Blog has its own canonical URL `/articles/{id}` and administration at `/admin/articles`.
- Settings, Publishing, Accounts, Security, Moderation, and Mail contribute setting definitions, their client-side labels, and translations. The shared editor uses only active owners; fresh defaults come from the same definitions.
- Accounts owns the welcome and recovery templates, Status owns social emails, and Mail owns the shared signature. `resources.emails` separates these texts from application translations. The general renderer remains in Core/Mail, and branding remains in Core/Ui.
- Users, Status, Settings, Scheduler, Bots, and Moderation also have separate installation baselines. The compatible installer obtains DDL from the selected owners. It does not have a second copy of their tables; the migration mechanism directly creates the specialization with module history. Site no longer owns the installation partial.
- Bots and Health attach their own run details through `componentExtensions`. Scheduler has no mandatory client-side dependency on their components.
- `--assembly=platform` makes 17 modules available. The `tinycat.social` group includes Site, Status, Users, Bots, Moderation, and Search. Activation adds dependencies; deactivation preserves data and rejects actions that would violate the remaining dependency graph. The signed distribution identity `tinycat.social` remains for updater compatibility; it does not determine activation of social features.

Specific commands and options are in the [operations guide](../operations/module-deployment.md). No Composition, additional product bootstrap, or new universal runner was created.

## Schema and compatibility

The new global migrations are `20261112_001_notification_payload` and `20261112_002_publication_kinds`. The first adds a neutral inbox payload; the second adds the publication kind and an index. Blog has a follow-up migration to classify its earlier publications. The original rows remain statuses; the migrations do not delete data. All 28 earlier migration files from the live installation remained unchanged.

The old 6.0.0-dev.1 development runtime did not recognize the new manifest resource kinds. Deployment therefore used a signed 6.0.0-dev.1.1 intermediate step on top of its existing resources: it changed metadata loading and the version number, not domain behavior. This was followed by an update to 6.0.0-dev.2 and a smaller 6.0.0-dev.3 package after Blog's client assets were adjusted. The shared updater performed all steps from the private rescue CLI, using standard signatures, maintenance mode, journaling, and backups.

## Verification

Across the measured runs: **87 successful groups, 1 skipped**, including **38 successful frontend scenarios**. Memcached was skipped because a local server was unavailable. The catalog also skipped one symlink subscenario because Windows did not allow the symlink to be created.

Composer metadata, the dependency audit, style checks, PHP lint, PHPStan level 8, 12 translation catalogs, and repository security all passed. PHP came from the existing Laragon installation: 8.4.12 NTS; MySQL tests used its running service and separate temporary databases. Because of live verification, no additional Apache or MySQL instance was started.

The extended existing Blog fixture has 393 checks for isolated Blog and another 39 checks covering the combined setup, separate schemas, HTTP, CLI activation and deactivation, settings, templates, and data preservation. It also verifies that social editing and embedding of an article are prohibited and that social AJAX navigation does not overwrite the Blog homepage.

This was not a single clean green `composer preflight` run. After errors were found, the suite continued with only the unrun and affected groups; the original failed results were retained. The remaining frontend scenarios were completed in the same way, without repeating long browser tests that had already passed. Individual times and source fingerprints are in the original reports; the total below is not the wall time of a single preflight and does not count frontend child runs twice.

The latest successful results for the groups total approximately **27 min 25 s**, including **5 min 11 s** for frontend. The largest costs were the update/rollback rehearsal (477.7 s), signed module lifecycle (144.9 s), and HTTP API (121.1 s). Some heavy filesystem and MySQL checks ran concurrently; these measurements are not a clean speed comparison with the previous stage. For further optimization, these existing expensive scenarios take priority over adding more copies.

The unpacked 6.0.0-dev.2 package passed 2,387 checks, including a fresh MySQL installation. One check previously revealed premature creation of the Blog table; the adapter was fixed and verified on rerun. Another attempt encountered a temporary lock on the demo import checkpoint in Windows. The checkpoint now preserves the original file until the rename succeeds and has limited retries; the import test and the full artifact verification subsequently passed.

In 6.0.0-dev.3, the version and Blog's client-side selection changed, not the schema. Blog does not need to send server-rendered components to the client. After those roots were removed, the combined fixture passed again, and all **9 scopes of the actual signed ZIP** met the original budgets. The `tests/assets/budgets.php` check now verifies the platform superset in the same single run; the limits were not raised. Compression is assessed by the same PHP `gzencode` as the existing check, not by a different zlib implementation in Python.

Measured reports and consolidated overview:

- `.work/archive/storage-20261115/platform-completion-20261112/verification-union.json`
- `.work/tests/runs/20261112-085039-a364112cbb/`
- `.work/tests/runs/20261112-085734-9e7294cd9a/`
- `.work/tests/runs/20261112-090316-dfdda0aea9/`
- `.work/tests/runs/20261112-090419-2ed7724276/`
- `.work/tests/runs/20261112-090847-90ec9a6473/`
- `.work/tests/runs/20261112-091023-90f87b844b/`
- `.work/tests/runs/20261112-085709-b50bb8f36b/`
- `.work/tests/runs/20261112-090316-d6b7890a35/`
- `.work/tests/runs/20261112-092039-53569390e2/`
- `.work/tests/runs/20261112-093040-484bd16ea3/`
- `.work/tests/runs/20261112-094414-dcdd895bfc/`

## Live installation

The root remains `E:/laragon/www/tinycat`, outside the repository. At the end, 17 of 17 installed modules are active, including Blog and Social, and maintenance mode is off. There were 46 HTTPS checks of the combined assembly, 23 without Social, and another 46 after it was restored, with normal TLS verification. They checked public pages, API contracts, assets, the manifest, sitemap, and protection of administration and private files. Social was always restored after the test.

| Data check before / after | Result |
| --- | --- |
| Publication | 11 630 / 11 630 |
| Accounts | 38 / 38 |
| Existing media | 9,141 / 9,141, matching paths, sizes, and timestamps |
| Fingerprint of publication IDs, authors, texts, dates, and statuses | Identical |
| Fingerprints of the private configuration and monitored key | Identical |
| Row counts of the original domain tables | Identical |
| New tables | `blog_articles`, `module_installations`, `module_migrations` |

Live verification used anonymous HTTP/API and operational CLI. The authenticated UI and article write were tested in isolated fixtures, not under an emulated live session. No demonstration article was created and no passwords were changed on the live site.

Backups under `E:/laragon/www/tinycat/storage/updates/backups/`:

| Operations | Backup ID |
| --- | --- |
| Compatible intermediate step | `6.0.0-dev.1-to-6.0.0-dev.1.1-20261112-092651-2cc25ecb` |
| Platform update and data migrations | `6.0.0-dev.1.1-to-6.0.0-dev.2-20261112-092813-53574308` |
| Smaller client package | `6.0.0-dev.2-to-6.0.0-dev.3-20261112-093444-797e3252` |
| Blog schema installation | `6.0.0-dev.3-to-6.0.0-dev.3-20261112-093542-f326484a` |
| Disabling Social | `6.0.0-dev.3-to-6.0.0-dev.3-20261112-093728-4b65f279` |
| Restoring Social | `6.0.0-dev.3-to-6.0.0-dev.3-20261112-093734-f943681e` |

Backups are not deleted. Direct CLI restore is limited to the last operation; an older backup does not automatically roll back the entire subsequent chain of changes. The resulting update/install artifacts are in the private directory `C:/Users/Nikola/AppData/Local/TinyCat/builds/platform-20261112/release3/`. Detailed results and comparisons are in the ignored `.work/archive/storage-20261115/platform-completion-20261112/`; they do not contain printed credentials.

## Scope of this completion (historical state of dev.3)

The following gaps are addressed by the [follow-up dev.4 stage](platform-discovery-and-tasks-2026-11-12.en.md).

Social Search and sitemap continue to belong to the social feature. They do not automatically aggregate long-form Blog articles. A general search/sitemap aggregator and separation of the general import from the Bots social adapter remain part of the broader original design. Technical adapters and compatible facades are not presented as completely removed; the minimal CLI without the Scheduler adapter retains the existing one-time callback execution without its persistent history. The deployed platform assembly uses the shared runner, history, and locks through the Scheduler adapter.

## Latest successful measured groups

<!-- measured-groups -->

| Group | Status | Seconds |
| --- | --- | ---: |
| `tests/quality/module-catalog.php` | PASS | 0,4 |
| `tests/quality/module-resources.php` | PASS | 36,5 |
| `tests/quality/runtime-registries.php` | PASS | 0,6 |
| `tests/quality/module-pilot.php` | PASS | 27,5 |
| `tests/quality/module-boundaries.php` | PASS | 0,3 |
| `tests/quality/dependencies.php` | PASS | 0,3 |
| `tests/quality/ui-contracts.php` | PASS | 0,7 |
| `tests/infrastructure/storage.php` | PASS | 0,2 |
| `tests/infrastructure/run.php` | PASS | 0,3 |
| `tests/presentation/admin-sorting.php` | PASS | 0,3 |
| `tests/frontend/run.php` | PASS | 310,5 |
| `tests/quality/monolith-inventory.php` | PASS | 1,9 |
| `tests/infrastructure/network/metadata-dns.php` | PASS | 3,6 |
| `tests/infrastructure/network/http-client-reuse.php` | PASS | 1,4 |
| `tests/domains/status/link-parser.php` | PASS | 0,7 |
| `tests/domains/status/audio.php` | PASS | 1,2 |
| `tests/domains/status/content-links.php` | PASS | 0,3 |
| `tests/domains/security/rate-limiter.php` | PASS | 0,4 |
| `tests/domains/security/rate-limiter-mysql.php` | PASS | 0,6 |
| `tests/domains/status/write-path-integrity.php` | PASS | 1,1 |
| `tests/domains/status/post-text.php` | PASS | 0,3 |
| `tests/domains/moderation/moderation-migration.php` | PASS | 2,6 |
| `tests/domains/security/runtime-hardening.php` | PASS | 1,7 |
| `tests/domains/users/language-detection.php` | PASS | 0,6 |
| `tests/presentation/localization.php` | PASS | 0,8 |
| `tests/presentation/translation-catalogs.php` | PASS | 4,4 |
| `tests/presentation/compiled-translations.php` | PASS | 17,2 |
| `tests/domains/status/inline-tokens.php` | PASS | 0,5 |
| `tests/domains/status/numeric-tags-mysql.php` | PASS | 5,9 |
| `tests/domains/users/usernames.php` | PASS | 0,7 |
| `tests/domains/users/account-lifecycle.php` | PASS | 5,0 |
| `tests/domains/accounts/identity.php` | PASS | 8,3 |
| `tests/domains/accounts/onboarding.php` | PASS | 10,4 |
| `tests/domains/accounts/profile.php` | PASS | 9,8 |
| `tests/domains/accounts/administration.php` | PASS | 4,0 |
| `tests/domains/accounts/avatars.php` | PASS | 4,7 |
| `tests/domains/accounts/module.php` | PASS | 13,1 |
| `tests/domains/publishing/module.php` | PASS | 4,3 |
| `tests/domains/blog/module.php` | PASS | 21,5 |
| `tests/domains/blog/mysql.php` | PASS | 2,9 |
| `tests/domains/publishing/social-boundaries.php` | PASS | 0,3 |
| `tests/quality/render-only-partials.php` | PASS | 0,3 |
| `tests/domains/security/html-sanitizer.php` | PASS | 0,3 |
| `tests/presentation/view-templates.php` | PASS | 0,8 |
| `tests/presentation/components.php` | PASS | 0,5 |
| `tests/presentation/dashboard.php` | PASS | 0,5 |
| `tests/domains/status/public-exports.php` | PASS | 0,3 |
| `tests/domains/status/archive-filters.php` | PASS | 0,5 |
| `tests/domains/status/archive-filters-mysql.php` | PASS | 1,1 |
| `tests/http/public-route-smoke.php` | PASS | 10,4 |
| `tests/http/api-contract.php` | PASS | 121,1 |
| `tests/performance/performance-baseline.php` | PASS | 0,1 |
| `tests/performance/hot-read-query-budgets.php` | PASS | 19,2 |
| `tests/tools/performance-profiler.php` | PASS | 0,6 |
| `tests/infrastructure/cache/run.php` | PASS | 1,3 |
| `tests/infrastructure/cache/memcached.php` | SKIP | 2,2 |
| `tests/infrastructure/cache/concurrency.php` | PASS | 1,7 |
| `tests/assets/run.php` | PASS | 2,0 |
| `tests/assets/budgets.php` | PASS | 8,4 |
| `tests/assets/graph.php` | PASS | 0,3 |
| `tests/domains/bots/run.php` | PASS | 0,4 |
| `tests/domains/bots/csfd-premieres.php` | PASS | 0,2 |
| `tests/domains/bots/queue.php` | PASS | 0,4 |
| `tests/domains/bots/feed-queue.php` | PASS | 0,7 |
| `tests/domains/bots/duplicate-cleanup.php` | PASS | 1,5 |
| `tests/domains/bots/publication-migration.php` | PASS | 0,4 |
| `tests/release/updater/run.php` | PASS | 0,5 |
| `tests/release/database-snapshots.php` | PASS | 0,8 |
| `tests/release/module-lifecycle.php` | PASS | 144,9 |
| `tests/release/updater/mysql-registry.php` | PASS | 2,0 |
| `tests/domains/scheduler/files.php` | PASS | 0,8 |
| `tests/domains/scheduler/retention.php` | PASS | 10,4 |
| `tests/domains/health/health.php` | PASS | 5,0 |
| `tests/domains/health/health-http.php` | PASS | 2,7 |
| `tests/domains/scheduler/run.php` | PASS | 2,4 |
| `tests/domains/scheduler/cli.php` | PASS | 2,3 |
| `tests/tools/demo-import.php` | PASS | 0,4 |
| `tests/tools/bot-source-attribution.php` | PASS | 1,6 |
| `tests/tools/link-optimizer.php` | PASS | 1,6 |
| `tests/tools/youtube-thumbnails.php` | PASS | 0,5 |
| `tests/domains/search/search.php` | PASS | 0,7 |
| `tests/domains/search/search-mysql.php` | PASS | 7,5 |
| `tests/release/package-artifact.php` | PASS | 64,2 |
| `tests/release/build-preparation.php` | PASS | 1,9 |
| `tests/release/fresh-package-artifact.php` | PASS | 65,6 |
| `tests/release/update-rehearsal.php` | PASS | 477,7 |
| `tests/release/installation-api.php` | PASS | 76,6 |
| `tests/release/mysql-installer-rehearsal.php` | PASS | 91,6 |

### Frontend scenarios

| Scenario | Seconds |
| --- | ---: |
| `source-preview.cjs` | 0,2 |
| `embed.cjs` | 0,2 |
| `feed-cursor.cjs` | 0,2 |
| `feed-lifecycle.cjs` | 0,1 |
| `filtered-home-actions.cjs` | 0,1 |
| `email-availability.cjs` | 0,2 |
| `images.cjs` | 0,1 |
| `youtube-thumbnails.cjs` | 9,1 |
| `infrastructure.cjs` | 2,2 |
| `modules.cjs` | 5,3 |
| `user-menu.cjs` | 0,2 |
| `toasts.cjs` | 0,2 |
| `translation.cjs` | 0,2 |
| `tag-layout.cjs` | 11,4 |
| `locale-urls.cjs` | 0,5 |
| `language-menu.cjs` | 0,1 |
| `sidebar-viewport.cjs` | 0,2 |
| `sidebar-refresh.cjs` | 0,2 |
| `scheduler-live.cjs` | 0,1 |
| `search-navigation.cjs` | 1,0 |
| `notifications-state.cjs` | 0,1 |
| `admin-sorting.cjs` | 0,1 |
| `ajax-races.cjs` | 0,2 |
| `search-races.cjs` | 0,2 |
| `list-state.cjs` | 0,2 |
| `popovers.cjs` | 4,5 |
| `popover-sizing.cjs` | 19,9 |
| `popover-touch.cjs` | 127,5 |
| `comment-modals.cjs` | 13,5 |
| `ui-consistency.cjs` | 7,3 |
| `link-labels.cjs` | 10,9 |
| `dialog-history.cjs` | 19,8 |
| `form-validation.cjs` | 24,7 |
| `admin-viewport.cjs` | 15,3 |
| `dashboard.cjs` | 3,2 |
| `bot-admin-lists.cjs` | 0,3 |
| `client-assets.cjs` | 29,7 |
| `styles.cjs` | 1,1 |
