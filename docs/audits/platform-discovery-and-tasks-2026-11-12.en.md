# Completion of search, sitemap, import, and core tasks

English translation of the [archived original](./platform-discovery-and-tasks-2026-11-12.md). This document describes the state at the time, not current operating instructions.

This follows the [dev.3 state](platform-completion-2026-11-12.en.md). This stage closes the four gaps identified there. The implementation is in `6.0.0-dev.4`; the rules and interfaces are described in the [reference](../development/core-and-modules.md).

## Implementation result

| Area | Core / shared service | Owner of the specific function |
| --- | --- | --- |
| Search | Core/Discovery: bounded fan-out, API, and shared HTML page | Search supplies social sources; Blog supplies articles. |
| Sitemap | Core/Discovery: XML, index, pagination, and robots | Site supplies pages, Users supplies authors, Status supplies statuses/tags, and Blog supplies articles. |
| Import | Publishing: FeedParser, WordPressFeed and FeedImport | Bots: sources, GUID history, queues, and automatic publishing. |
| Tasks | Core/Tasks: validation, locks, execution, and persistent history | The active module provides the callback; Scheduler provides the HTTP/admin adapter. |

The shared form leads to `/search/all`; JSON is at `/api/search/query`. Autocomplete at `/api/search` discovers collections from active owners. Social `/search` and `/api/search/results` remain available. Articles have their own canonical URLs, visibility, and cursor, and are not presented as statuses. The new search adds neither a frontend framework nor a separate implementation of social cards. Blog uses bounded LIKE search over the title and body, not a new FULLTEXT index.

Source registrations remain lazy, without SQL or sessions and without product lists in core. Deactivation removes a contribution from the next request; the sitemap catalog cache is keyed by the active selection. XML entries always use current visibility. Specialized social search retains its existing limits and CAPTCHA; Blog has separate IP limits. The editor retains autocomplete from one character and its limit of up to 12 suggestions; public autocomplete starts at two characters.

## History and compatibility

`scheduler_runs` takes over the `tinycat.support` technical schema with baseline `App/Core/Tasks/migrations/001-history.php`. An existing table can be taken over only by this specific migration, after checking its structure and any published Scheduler history. IDs and rows are preserved. The original Scheduler migration remains unchanged; its old checksum is also verified during subsequent deployment changes. The CLI no longer has a branch that executes a direct callback without a lock and history. MySQL uses the existing advisory lock; SQLite uses a file flock without the advisory lock's test substitute.

A new global migration, `20261112_003_core_task_history`, migrates legacy installations. The standalone module distribution includes the technical schema in the signed plan and requires runtime dev.4. The platform package built on global history does not need this new type of plan entry, so it retains the dev.1 update baseline. The default Social source package continues to support updating the published series from 5.16.0. This is neither a publicly released stable release nor an automatic conversion between distribution identities.

The old parser names in Bots are compatibility aliases for Publishing implementations. The generic import service does not create a new Blog import editor; it prepares data for the owner, who decides whether to publish it.

## Verification and deployment

Across the final resumed runs, **87 of 88 groups** passed; Memcached was skipped because the service was unavailable. All **38 frontend scenarios** passed. Windows also did not permit the catalog symlink subscenario. All technical preflight checks passed as well: Composer metadata and advisories, style, translations, PHP lint, PHPStan level 8, and repository security. The platform asset budget passed for all nine scopes. PHP is Laragon 8.4.12 NTS, and MySQL is its existing service; mutation fixtures used their own temporary databases and copies.

This was not a single clean `composer preflight` run. After an error, the remaining groups were resumed; successful results were retained. URL preparation was moved out of templates, bot tests switched from reflection on private methods to the public service, and the health fixture respects Search's actual dependencies. One accidentally overbroad resume was stopped before the frontend suite. After the last change to localized URLs, the three relevant frontend scenarios were rerun separately. No new universal runner or test group was created.

The sum of the latest group results is **975.5 s (16 min 16 s)**. Frontend is already included, and its 38 scenarios took approximately **257.5 s (4 min 17 s)**. The entire final sequence, from the first broad run to the last installation check, took 20 min 24 s, including the stop, fixes, and resumptions. The previous stage reported 27 min 25 s as the sum of the latest results; this is an indicative comparison of different source snapshots, not a controlled benchmark. Heavy package and MySQL scenarios did not run concurrently this time. No tests were removed because of their duration.

| Most expensive group | Seconds |
| --- | ---: |
| `tests/frontend/run.php` — all 38 scenarios | 257,7 |
| `tests/release/update-rehearsal.php` | 158,8 |
| `tests/release/module-lifecycle.php` | 122,9 |
| `tests/http/api-contract.php` | 100,3 |
| `tests/quality/module-resources.php` | 44,2 |

These results do not support adding more package copies across the board for every individual contract. The new scenarios in this stage extended existing Blog, Publishing, registry, and lifecycle fixtures. Isolated Blog has 416 checks, the combination with Social has 46, and signed module lifecycle has 54. They also verify pagination when timestamps match, hidden/future articles matching the query, an inactive author, source deactivation, preservation of history IDs, and rejection of a corrupted old checksum.

The resulting update/install artifacts were created in **8.4 s** in the private directory `C:/Users/Nikola/AppData/Local/TinyCat/builds/platform-20261112/release4/`. The existing live runtime dev.3 also verified the signature and the entire update package inventory against its own trusted key. Deployment used the standard rescue CLI updater, with no manual file copying or configuration changes.

`https://tinycat.test/` is now running **6.0.0-dev.4**, maintenance mode is off, and all 17 modules are active. **141 HTTPS checks with TLS verification** were performed: 55 with all sources, 31 with Social disabled, and 55 after it was restored. With Social disabled, search contained only articles and the sitemap contained no statuses. All sources returned after restoration. Assets, protected endpoints, public pages, the localized shared page, and core history readiness with its checksum were also verified. Authenticated mutations and the editor were tested in isolated HTTP fixtures; authentication was not bypassed and import or cleanup jobs were not run on the live site.

Before/after: **11,631 publications**, **38 users**, **9,141 media files**, 27 tables. The verification hash of canonical publication fields, the local configuration hashes, and the media paths, sizes, and mtimes are unchanged. All **45 previously deployed migration files** have the same normalized hash. Only the counts of migration records and rate-limit buckets used during verification changed.

| Operations | Preserved backup |
| --- | --- |
| dev.3 → dev.4 | `6.0.0-dev.3-to-6.0.0-dev.4-20261112-152733-bacb2c42` |
| Disabling Social | `6.0.0-dev.4-to-6.0.0-dev.4-20261112-152930-a3be1f69` |
| Restoring Social | `6.0.0-dev.4-to-6.0.0-dev.4-20261112-152947-810d0093` |

`.work/archive/storage-20261115/module-finish-20261112/verification-union.json` contains the full list of tests and their durations; the source reports are `20261112-150421-aa03592955`, `20261112-151247-de1f902a32`, `20261112-151713-ba40ff4ba8`, `20261112-152018-a2d3d42063`, and `20261112-151759-ccca76fcb2`. Reports `20261112-150325-c01d251bec` and `20261112-151740-884fa96d22` document the technical preflight. Supporting evidence, data comparisons, and individual live HTTP results are in the same ignored directory for this stage. Backups are not deleted.
