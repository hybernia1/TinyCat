# Shared feed imports: stage 4

English translation of the [archived original](./social-core-stage4-2026-11-14.md). This document describes the state at the time, not current operating instructions.

Date: November 14, 2026. This follows the [shared capabilities plan](../plans/social-core-capabilities.en.md) and the [discussions and reactions stage](social-core-stage3-2026-11-13.en.md).

Status: completed, verified, and deployed to `https://tinycat.test/` as **6.0.0-dev.8**.

## Boundaries and implementation

`Core/Publishing/FeedPipeline` performs a single import pass for both Social and Blog. It has no knowledge of specific accounts or tables. The store implements `FeedSourceStore`: source claim, successful GUID history, URL deduplication, atomic commit, and diagnostics. `FeedTarget` owns the preparation and write of the given publication type; a prepared `FeedEntry` carries the shared preview, links, owner data, and any rejection.

The pipeline uses the existing FeedParser, WordPressFeed, HTTP client, link preparation, and ImageStorage. It prepares metadata and images before the transaction. Writing the publication, specialization, source mapping, and successful GUID forms one transaction. A failure removes the newly prepared image; a rejection does not store a successful GUID. A partially completed batch retains publications already committed and can be retried.

Social retained its bot identities, tables, queues, publication intervals, bounded GUID history, current source management, and the `feeds` task. Domain SQL is in `Social/Automation/FeedStore`, and the status target is in `FeedPublication`. In tests, the removed private orchestration was replaced with actual pipeline and store inputs, not additional production compatibility wrappers.

Blog has an independent `FeedStore` and `FeedPublication` and selects the author from active administrators. It requires neither a bot account nor Social. FeedParser returns the full `content` separately from the short `description`; an article retains its own full body and the shared 2,000-character preview. The manual editor and import share full-text validation. The default import visibility is hidden.

## Data, runner, and administration

The new Blog migration `003-feed-sources.php` introduces `blog_sources`, `blog_feed_history`, and `blog_source_articles`, owned exclusively by Blog. The Blog stream is at version 3. No bot table is moved or renamed; existing migrations and streams are preserved. The DDL accommodates the different account and publication ID types on MySQL and can be rerun after partial execution.

A source has a revision. The commit under lock rechecks the revision, identity, source enabled state, and the author's current permission. A successful GUID is unique within a source; Blog retains it until the source is deleted. URL deduplication is limited to articles by the same author. Removing a source leaves its articles and deletes its history and mappings; deleting an author also cleans up data when the module is inactive.

Only an active Blog registers the `article_feeds` task. The manual API and CLI, as well as the normal scheduled run, use Core/Tasks, its locks, option validation, and persistent `scheduler_runs`. Blog does not introduce a second runner or a copy of the run history table.

Management at `/admin/article-sources` uses the shared list, search, sorting, pagination, filter popover, and resource modals. PHP and AJAX render the same components. Create and edit forms load authorized JSON resources only when opened; refreshing the list preserves the draft. Preview is a read-only preparation step in the open form. The API checks CSRF, roles, and the active author. Translations cover all 12 languages. The new client scope has its own budget; other budgets are not increased. A generic tabbed workspace was not extracted; no second use emerged.

Operations are described in the [import guide](../operations/feed-imports.md), and boundaries in [core and modules](../development/core-and-modules.md).

## Verification and deployment

A total of 88 existing main groups: **87 passed, 1 skipped**. All **38 frontend groups** and **7 preflight checks** passed. No additional main group or copy of the full integration matrix was added. Memcached was skipped because the service was unavailable; a Windows symlink scenario within the catalog test was skipped because the environment does not permit link creation.

The sum of the latest completed runs is **827.050 s (13 min 47.050 s)**; all recorded attempts at these checks total **1,117.310 s (18 min 37.310 s)**. The totals do not count wrapper runners twice and do not represent the continuous elapsed time for all work. This was not one clean green preflight: `composer preflight` stopped on a new test JSON feed missing a required title. After the fix, the remaining 50 groups continued; checks that had already passed were not rerun across the board.

During completion, the full JSON content fallback, canonical diagnostics, and preservation of the original URL alongside the article's other links were adjusted. The affected Blog, MySQL, write-path, and PHP checks were reverified with targeted runs. The latest runs include 604 standalone Blog checks, 88 concurrency checks, 43 MySQL checks, and 217 write-path checks. The native Blog fixture also verifies source management, preview, AJAX CRUD, drafts, and 16 responsive views. MySQL verifies two independent importers against one source: exactly one article, GUID, and mapping are created.

Visual inspection also revealed a clipped empty table state on mobile. Shared mobile CSS for empty tables removes the minimum width and hides unused headers; lists with data remain horizontally scrollable. The existing native UI fixture covers the regression. Admin viewports, Blog, UI contracts, and all 12 distributed asset scopes also passed without increasing the existing budgets.

Longest individual runs: module lifecycle 188.769 s, update test 97.124 s, touch popovers 91.956 s, Blog 54.726 s, HTTP API 50.497 s. This stage removed none of their coverage.

The materials are separate from the live installation in the ignored `.work/archive/storage-20261115/social-core-stage4-20261114/`; runner reports are in `.work/tests/runs/`. The summary is in `verification.json`; each attempt retains its report and source fingerprint. PHP checks and workers use **Laragon PHP 8.4.12 NTS**; MySQL scenarios use the existing service and their own temporary databases.

### Live installation

The standard updater verified the privately signed platform package using the installation’s trusted key and performed the dev.7 → dev.8 upgrade. The backup contains the original files and a complete database snapshot with verified checksums: `storage/updates/backups/6.0.0-dev.7-to-6.0.0-dev.8-20261114-083418-17a4f7ef`. The package was not published publicly.

All **1,170 managed files** were verified against the signed manifest, along with the absence of removed paths and the unchanged state of the **50 existing migration files** and the original deletion manifest. The Blog stream is at version 3 and has status `ready`. Only three empty Blog tables were added; all 27 original schemas remained unchanged, and 25 data tables have matching full-row fingerprints. The remaining two module registry tables contain only the corresponding new migration record and the Blog version increment. The existing migration history, including global and status history, is preserved.

**11,633 publications, 38 accounts, and 9,142 media files** remained. Configuration, media inventory, content, and Blog and Social activation have matching fingerprints before and after the update. The same holds after the subsequent smoke verification. Maintenance mode is off, the module manager is usable, and the runtime registers both `feeds` and `article_feeds`.

**95 HTTPS checks with TLS verification** passed, covering public pages, articles, discussions, exports, authorization of the new source resources, and all five compiled assets for the new administration interface. Authorized writes, imports, and native UI scenarios ran in isolated fixtures; no test sources, articles, or accounts were added to the live installation. The final operational part of this audit was added after the package was built and deployed; the production code was not changed afterward.
