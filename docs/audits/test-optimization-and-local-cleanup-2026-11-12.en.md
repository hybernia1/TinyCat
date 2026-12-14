# Test optimization and local copy cleanup

English translation of the [archived original](./test-optimization-and-local-cleanup-2026-11-12.md). This document describes the state at the time, not current operating instructions.

Status as of November 12, 2026. This follows the [rebuild measurements](module-rebuild-verification-2026-11-11.en.md). These are the first optimizations implemented; a new full run has yet to confirm the target of 15–20 minutes for the entire suite.

## Changes made

- PHP lint processes the same files in batches of 16. For 588 files, it launches 37 PHP processes instead of 588. The batch size keeps the command below the Windows limit. An error in the middle of a batch was also verified: PHP checked the subsequent file and returned a nonzero exit code. Error diagnostics are preserved.
- The update branch of `package-artifact.php` skips the second standalone build. It still verifies byte-for-byte equality between the standalone build and an independent `--both` build. The fresh branch retains two independent builds. Signatures, artifact boundaries, both variants, and protection of published files on failure are still checked.
- `client-assets.cjs` compiles the shared release inputs once per run. It passes the output to individual PHP fixtures via stdin; no persistent cache is created and no writes are made to production assets. Identical requests share only the JSON input; each scenario parses the data again and starts its own VM. All 177 checks and all routes, languages, and source/compiled/minified modes remain.
- `.gitignore` uses the new location for generated server translations, `App/Core/Support/compiled`, which replaced `App/Support/compiled`.

## Verification

The tests use Laragon PHP 8.4.12 NTS with the same ini, a 512 MB limit, unlimited CLI execution time, CLI OPcache disabled, and no Xdebug. The limits were not changed. The times are actual command durations; the conditions of the earlier measurement were not a controlled benchmark, so the entire difference is not attributed to the code change.

| Check | Last rebuild time | This run | Result |
| --- | ---: | ---: | --- |
| PHP lint, the same 588 files | 171.885 s | 6.250 s | passed |
| PHP style | 0.572 s | 0.326 s | passed |
| Client-side assets, 177 checks | 112.148 s | 21.100 s | passed |
| Update artifact | 152.726 s | 33.501 s | passed |
| Fresh artifact | 142.874 s | 15.242 s | passed |

The fresh check has the same two builds as before. Its large timing variability shows why the percentage speedup of the entire suite cannot be inferred from comparing these individual runs. The documented structural savings are the number of lint processes, one skipped compilation of the update artifact, and one shared client build preparation instead of compilation for each request.

The reports have UTC identifiers, although it was already November 12 locally:

- Style and lint (`../../.work/tests/runs/20261111-230228-86d8262a70/report.json`).
- Client-side assets (`../../.work/tests/runs/20261111-230236-2ae9c90e64/report.json`).
- Both package tests (`../../.work/tests/runs/20261111-230259-8bef0ca368/report.json`).

All three reports have an empty list of source changes during the run. The full suite, the other browser scenarios, and the new preflight were not rerun; the application in `App`, public inputs, and published migrations were unchanged during this cleanup.

## Local copies and retention

Retention of working release artifacts uses the three most recently published versions: 5.22.2, 5.22.1, and 5.22.0. It does not limit Git history, tags, supported migrations, or operational rollback backups.

- The published 5.22.2 packages remain in `dist/release-5.22.2`. Their duplicate downloads were compared using SHA-256 before deletion.
- Only one install/update pair of the 5.22.1 audit builds remains in `.work/archive/storage-20261115/release-archive/5.22.1-audit`. This is an audit build, not a newly published official release. The original measurement JSON and logs were preserved.
- No local 5.22.0 package was present; the version remains available through a Git tag. No new package was created or downloaded for archiving.
- Removed old worktrees 4.2.0, 5.8.0, and 5.11.0, ZIPs 4.0.1/4.6.0, old source snapshots, two old update fixtures, 33 API databases, and 12 redundant audit build outputs.
- Configuration, keys, media, and recovery data from historical local installations are kept separately in `storage/local-preserved-installations`. Data was preserved for the 4.2.0/4.6.0 configurations, five old benchmark installations, and two update fixtures; the main `config.php`, `uploads`, and `storage/updates` were unchanged.
- The old standalone Bots clone contained history outside the main repository. Before the sources were removed, that history was saved in the verified `storage/local-preserved-installations/bots-core-source.bundle`.

The inventory records approximately **124.56 MiB of removed file copies** after subtracting preserved files that were moved. This is not a measurement of free space on the entire disk: both sides of the inventory exclude runtime/cache/backup directories, symlinks, and tool installations. The machine-readable cleanup record (`../../.work/archive/storage-20261115/cleanup-result-20261112.json`) lists specific paths and exceptions.

The automated check rejected removal of the three remaining read-only Git pack files in `.work/archive/storage-20261115/bots-core-source/.git/objects/pack` with the reason `blocked by policy`. Approximately 68 kB of metadata remains; the clone's sources are gone and its complete history is preserved in the bundle. Other active worktrees outside this repository and development tools were not removed.

Registrations for worktrees that no longer exist were cleaned up through Git.

The next phase should measure build phases and browser fixture preparation and reduce repeated page creation. It should not add back entire integration test copies.

The subsequent separation of `tinycat.test` moved the preserved archive of local installations from `storage/local-preserved-installations` to `C:/Users/Nikola/AppData/Local/TinyCat/relocation-backup-20261112/historical-local-installations`. The [local environment guide](../development/local-environment.md) gives the current locations of the live installation, media, configuration, and backups. The paths above reflect the original state when the cleanup itself was completed.
