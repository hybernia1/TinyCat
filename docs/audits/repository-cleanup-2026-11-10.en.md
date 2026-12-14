# Repository cleanup audit

English translation of the [archived original](./repository-cleanup-2026-11-10.md). This document describes the state at the time, not current operating instructions.

Date: November 10, 2026. Starting HEAD: `a1fa193` (5.22.1). Scope: tracked files, local ignored files, documentation, and tool entry points. The original audit was read-only; the status sections below record the subsequent changes made. Runtime and the database are unchanged by the cleanup. Sizes are logical file sizes, not disk usage; they exclude `.git`.

## Findings

### Documentation cleanup — current status

At the user's request, the documentation was reduced and organized. It contains 23 files, including the new `docs/README.md`. Only this index remains at the root of docs; the rest belongs in contracts, reference, operations, development, performance, plans, and audits.

Twenty-three obsolete files were removed: the 2.0.25 baseline, the 2.0.26 stage plan and reports including their result JSON files, dated performance/AJAX reports and manifest, the critical assets prototype, and closed audits of modals, UI, moderation, and release 5.18. Their history remains in Git. Active contracts and guides are preserved; completed migration tasks and historical measurements were removed from the translation document, while catalog rules and API presentation boundaries remain.

The 6.0 modularity proposal and its original inventory remain in plans as an open proposal, explicitly distinguished from the current implementation. An invalid link to the original Bots/views was redirected to the current controller. The UI inventory generator writes to reference and was rerun; its methodological limitations are stated directly in the generated document instead of linking to the removed audit.

Links in README, CHANGELOG, and AGENTS, relative links in documents, the documentation whitelist in the release builder, and package checks have been updated. The package still contains only the API and update guides, now at new paths; the old distributed paths are on the list of files removed by the updater. The acceptance aggregator and benchmark examples write results to storage. README no longer states that there are two languages alongside twelve or describes the 2.x installation schema. The historical API inventory was replaced with the current guide `development/modules.md`; completed stages and notes about the old local DB were removed from the partials guide.

Verification of the change: all local Markdown links, regeneration of the UI inventory, PHP syntax of changed tools, deterministic style, UI contracts (183 checks), updater (13 tests), and signed update and install packages (851 and 823 runtime files). Both package tests passed; while cleaning up temporary directories on Windows, they produced `Directory not empty` warnings. Only empty dist-b directories remained under two randomly named package-artifact directories, not additional release packages. The full preflight and browser tests were not run for this documentation and distribution change.

The following original findings and inventory reflect the state before these fixes. Ignored security tests and consolidation of the browser bootstrap remain open.

### Follow-up cleanup — November 10, 2026

After verification of origin, the user expressly approved removing backups whose local origin could not be established as well. The following specific scope was selected for the first cleanup:

- `storage/db-backups/` — SQL dump and task settings backup, approximately 331.60 MiB.
- `storage/backups/` — backups of changes to posts, YouTube images, and related code, approximately 10.91 MiB.
- `storage/updates/backups/` — historical rollback backups, approximately 863.21 MiB.
- `.work/cache/phpstan/` — regenerable analysis cache, approximately 154.84 MiB.

**Completed and verified after manual removal by the user.** All four directories no longer exist. Earlier automated attempts were rejected by a check with the reason `blocked by policy`; the user subsequently performed the cleanup themselves. A new inventory found 37,171 ignored files totaling 1,012.11 MiB. Compared with the initial inventory, there were 2,005 fewer files and approximately 1,360.57 MiB (1.33 GiB) less data. The original table below shows the state before cleanup. Configuration, keys, media, runtime cache, dev dependencies, distributions, and other working installations were not included in this removal attempt.

Verification found that the current configuration uses local hosts and `http://tinycat.test`; post backups specify the `apokalypsa` database, which differs from the current demo DB. The rollback backups include an explicit test of an update to `9.9.9-test`, but the origin of all other backups cannot be confirmed from the available metadata. Consent to remove them is therefore based on the user's decision, not on a claim that they were all demonstrably created on localhost.

- The repository has 993 tracked files, including 44 in `docs/`, 80 in `tools/`, and 154 in `tests/`. The working tree was clean before the audit.
- Git ignores 39,176 local files totaling 2,372.68 MiB (2.32 GiB). Being ignored does not in itself mean a file is unnecessary.
- `storage/` mixes runtime data, backups, secret keys, development dependencies, historical release artifacts, test installations, and one-off experiments.
- Current contracts and operational guides in `docs/` sit alongside historical audits, measurement results, and plans, without a shared index or clear status.

## Priority fixes

1. **Security tests are not reproducible from a clone.** The README links to `tests/security/README.md`, but `.gitignore` ignores all of `tests/security/`. `README.md` and `run.php` exist locally; the main `tests/run.php` does not run this suite. `tools/security-check.php`, `tools/style-check.php`, and `tools/monolith-inventory.php` also explicitly exclude it. Review the contents, track portable tests in version control, and determine where they belong in the checks; keep local configuration and results separate. Fixing the README link is not enough.
2. **Historical acceptance tools have outdated default paths.** `prepare-acceptance.php` uses `.work/performance-2.0.25/app` and `storage/apache-release-stage/app`; `run-acceptance.php`, `aggregate-acceptance.php`, and `cleanup-acceptance.php` depend on stage 8. Before removing these directories, archive the entire procedure or convert it to use explicit parameters. Do not confuse it with the current release preflight.
3. **Browser test dependencies have two installation methods.** CI installs Playwright 1.52.0 and axe-core 4.10.3 into a temporary directory and sets `TINYCAT_TEST_PLAYWRIGHT_MODULE`; several local tests use the fallback `.work/tools/ui-webkit-tools/node_modules/playwright`. Standardize installation, module resolution, and documentation. This directory cannot simply be deleted at present.
4. **The documentation contains specific drift.** Alongside a reference to twelve languages, the README also says there are only English and Czech; it describes installation as a 2.x schema and contains broken separators `Admin ? Settings`. The start of `feeds/README.md` has corrupted diacritics even when read as UTF-8. The local bot TODO from August 4 describes an old `cron.php` and a flow that must be compared again with the current scheduler.
5. **A historical audit has an invalid link.** A check of relative Markdown links in tracked documents found the missing `assets/modules/bots/views.js` in `modularity-6.0.0-audit.md`. The existence of a target does not verify the validity of anchors or whether the document is factually current.

## Ignored files: proposed handling

| Area | Files | MiB | Recommendation |
| --- | ---: | ---: | --- |
| `storage/updates/` | 109 | 863,21 | Keep; distinguish rollback backups from working data according to the updater and its retention policy. |
| `storage/db-backups/` | 2 | 331,60 | Keep; evaluate the backup policy and the availability of another copy. |
| `dist/` | 395 | 256,18 | Candidate for deletion of old distributions after comparison with published releases. |
| `.work/cache/phpstan/` | 1 810 | 154,84 | Reproducible cache; a cleanup candidate when analysis is not running. |
| `storage/cache/` | 1 493 | 116,92 | Operational cache; use application rules rather than deleting storage wholesale. |
| `storage/release-4.6.0-downloaded/` | 1 818 | 104,38 | Historical extracted release; a candidate after checking dependencies. |
| `.work/performance/` | 3 521 | 100,47 | Separate retained baselines and reports from reproducible working installations. |
| `vendor/` | 78 | 83,80 | Active dev dependencies from composer.lock; keep. |
| `uploads/links/` | 8 913 | 35,72 | Media; cannot be classified as waste without checking database references. |
| `.work/tools/ui-webkit-tools/` | 210 | 20,49 | Active test fallback; standardize the bootstrap first. |
| `storage/update-rehearsal-75da73a72eba/` | 2 317 | 18,48 | Potential test remnant; check whether the test completed and inspect related DBs and processes. |
| `.work/tools/ui-webkit-legacy-tools/` | 485 | 13,29 | A candidate after checking users and standardizing browser tooling. |
| `storage/backups/` | 85 | 10,91 | Do not include in automatic cleanup without classifying the contents. |

Other candidates: directories `storage/patch-mysql-*` (approximately 7.6–18.9 MiB each), `fresh-artifact-*-extracted`, old `release-*-downloaded`, QA browser profiles, screenshots, HTML previews, logs, and one-off PHP/Python scripts in the storage root. These are candidates based on structure and dependencies, not an approved removal list. A date or name alone does not establish that something is unnecessary.

Protect `config.php`, `feeds/config.php`, media, backups, and keys. Storage contains, among other things, `update-signing.key`, `integrations.key`, `extension-signing.key`, and test signing keys. The audit did not read their values. Even a key with a historical name cannot safely be classified as unnecessary based on its name. `feeds/var/` belongs to a separate feed application; it is not a TinyCat test artifact. `.agents/plans/` contains the local plans `custom-pages.md` and `modular-json-api.md`; determine their status first. `TODO.bot-logic.local.md` is ignored by `.git/info/exclude`; the audit also accounts for this local mechanism, not just the tracked `.gitignore`.

## Documentation

### Second approved cleanup wave

The user approved removal of old distributions, releases, test installations, and QA profiles while retaining configuration, keys, media, and active tools. A review of candidates found the junction `vendor` inside `storage/release-4.6.0-downloaded/` and `signing.key` inside `storage/update-rehearsal-75da73a72eba/`. Both entire folders were excluded for now. No other data was removed: the automatic check also rejected a separate attempt to remove `dist/` with the reason `blocked by policy`.

`tools/cleanup-local-artifacts.ps1` is ready for manual execution of the remaining selected scope, with checks for paths, links, and keys and support for `-WhatIf`. It covers dist, named release artifacts, patch-mysql working directories, fresh-artifact extractions, and four specific QA/preview profiles. It does not remove performance baselines, historical acceptance installations, or legacy browser dependencies, which still require tool dependencies to be untangled. **Completed and verified after the user ran the script manually.** `dist/` and all other directories targeted by the script no longer exist. Both deliberately excluded installations remain, including their key, as do the main and feed configurations, signing and integration keys, uploads, vendor, active ui-webkit-tools, and runtime cache. The check confirms that these protected paths exist; it does not compare the contents of every file in them with their previous state.

After the second wave, 21,172 ignored files totaling 547.68 MiB remain. Compared with the state after the first wave, there are 15,999 fewer files and approximately 464.43 MiB less data. Since the original audit, the total decrease is 18,004 files and approximately 1,825.00 MiB (1.78 GiB). Git reports no changes to or deletions of tracked files; the only new files are this audit and the cleanup script. Application tests were not run because this wave removed only ignored local artifacts.

Proposed organization:

- Active contracts: modal, popover, post text, UI, query selection, and partials. Keep these as normative documents, including their checks and tests.
- Operations and development: API, updates, storage, profiling, benchmark, link optimization, thumbnails, and bot cleanup. Add an index, prerequisites, and commands.
- History: baseline 2.0.25, plan 2.0.26, stages 4–9, dated measurements, release audits, and closed UI/translation audits. Move them to the archive only after checking their status, together with the JSON results and fixes to all links.
- Open proposals: the modularity 6.0.0 audit still explicitly identifies itself as a proposal. Do not automatically consider it complete based on age alone.
- Generated inventories: `ui-inventory.md/json` have the generator `tools/ui-inventory.py`. Keep the pair and indicate that they are generated; do not treat them as manually maintained documentation.

The release builder explicitly packages only `docs/reference/api.md` and `docs/operations/updates.md`. Moving documents must therefore also account for `tools/build-update.php`, not just links. CHANGELOG, SECURITY, licenses, and supported migrations are not candidates for deletion solely because of historical content.

## Tool consolidation

Keep `composer preflight` as the main entry point: it already combines metadata, dependency audit, style, translations, lint, PHPStan, security check, and the main tests. CI actually uses it; there is no reason to create a parallel universal runner.

Separate ordinary quality tools, release/signing tools, reproducible performance experiments, and data maintenance. Move items in `tools/` only after checking `__DIR__`, require paths, tests, and documentation. `seed.php` is an intentional compatibility wrapper for `demo-import.php`, not a second seeder to remove immediately. `prepare-performance.php` creates an isolated DB; the historical acceptance suite compares two installations. Similar names are not evidence of duplication.

For future working outputs, introduce a shared run directory with metadata: tool, time, starting commit, result, any test database, and retention. Keep the development dependency bootstrap separate from these outputs. Cleanup should first list specific candidates and protected paths; a blanket `git clean -fdX` would also remove configuration, keys, backups, and media.

## Recommended implementation order

1. Reproduce the dev/test environment from a clean clone, resolve the ignored security tests, and establish a shared browser bootstrap.
2. Add an index and document statuses, and fix the identified drift; archive closed reports together with their results and fix links and generators.
3. Create an exact manifest of local candidates, including sizes and dependencies; decide separately on retention of release artifacts and backups. Check active processes and test DBs before removing working installations.
4. Remove verified reproducible outputs, then standardize tools and their output paths. Retain compatible entry points where they have users.
5. After implementation, run the relevant checks and `composer preflight`. Retain the modal/popover build checks and native regression tests specified in their binding contracts.

## Verification limits

The audit inventoried Git-tracked and ignored files, including their physical sizes, read the entry points and CI configuration, and checked relative Markdown links and selected references. It did not perform a complete reachability analysis of every file or check database references to media, processes, published release copies, or backup contents. It did not run tests, a build, imports, the scheduler, or database commands. The estimated amount of space that can be safely reclaimed therefore cannot yet be equated with the total size of ignored data.
