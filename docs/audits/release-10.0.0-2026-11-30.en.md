# Release 10.0.0: process and material for evaluation

English translation of the [archived original](./release-10.0.0-2026-11-30.md). This document describes the state at the time, not current operating instructions.

Status as of November 30, 2026, after publication. These are observations of the actual release, not an approved plan for further refactoring of the release tools.

## Result

- [Stable release 10.0.0](https://github.com/hybernia1/TinyCat/releases/tag/v10.0.0).
- Release commit: `842486cb05842299acb3f806ec258b9c1be0447e`.
- [Successful targeted Linux CI](https://github.com/hybernia1/TinyCat/actions/runs/46449100657) for this exact commit. Nine PHP groups and shared inexpensive source checks; this was not a full preflight or the entire frontend suite.
- Seven distribution files: core update/install ZIPs, their JSON/SIG files, and the Social ZIP. After publication, all were downloaded again and their SHA-256 hashes compared with the verified local bytes. Social also matches both the signed catalog and the source files.
- Core update SHA-256:
  `843570d6aa7dc119c7d6de23f154d4206f31ec860c429c9d149d997ccea49d1a`.
- Social ZIP SHA-256:
  `6c9d142b4efb0d5e1e6630f758c03789c0b0bc1fe71aafeb96a482eba28977ba`.
- The live development installation was neither reinstalled nor updated using the release ZIP. Installation, update, and rollback scenarios used their own temporary databases on the existing MySQL service and separate application trees.

## Important findings

### 1. A normal rollback is not an operation stack

It was demonstrated that `Manager::rollback` allows only the last operation to be restored, even after it has already been rolled back. The sequence “core update → module update → activation” therefore cannot be reversed simply by traversing older backup IDs in reverse order. The first attempt at such a rehearsal failed because of this existing safeguard.

The safeguard was not weakened and the journal was not edited manually. The rehearsal now first verifies the core update/rollback, then repeats the transition and separately tests rollback of the module replacement before the next activation and rollback of the activation itself. The [10.0.0 guide](../operations/updates.md#upgrading-to-1000) explicitly requires a verified full application and DB backup to restore the entire multi-step sequence.

**For evaluation:** a joint update plan for core and independent packages under one journal, or an unambiguous and verified full recovery procedure. Separate module ownership must be preserved. Successful partial rollbacks must not be presented as proof of automatic reversal of the entire sequence.

### 2. The current fixture does not replace the published version combination

Source lifecycle fixtures use current implementations with test versions. They passed, but actual Core 9.3.0 with Social 9.2.0 exposed a bug: when replacing the module, the new core attempted to reload its old manifest.

The fix in [ModulePackage](../../App/Core/Modules/ModulePackage.php) excludes the owner being replaced before loading the other available definitions. The new package is still fully validated. The old format was not restored to the runtime. The existing [release rehearsal](../../tools/release/release-update-rehearsal.php) received paired `--baseline-module` and `--module-update` options, not a new runner.

**For evaluation:** retain the actual published combination as an explicit regression test when changing module contracts; do not merge its purpose with a generic fixture.

### 3. Local costs differ significantly from Linux CI

| Check | Environment | Measured |
| --- | --- | ---: |
| Module lifecycle before the replacement fix | Windows, PHP 8.4.12 | 352.281 s |
| The same source lifecycle after the fix | Windows, PHP 8.4.12 | 363.003 s |
| The same lifecycle in targeted CI | Linux, PHP 8.4.28 | 43.116 s |
| The entire targeted source check in CI, including lifecycle | Linux | 73.598 s |
| Final update artifact preflight | Windows | 43.552 s |
| Final install artifact preflight | Windows | 42.635 s |
| Published Core 9.3.0 / Social 9.2.0 pair → 10.0.0 | Windows | 156.726 s |
| Direct core update from a completed 9.0.5 installation and rollback | Windows | 62.821 s |

These are individual measurements, not a controlled benchmark. The OS, PHP, database environment, hardware, and process launching differ. Parent time includes child processes; the rows do not add up to the total release time. The local lifecycle was repeated for a specific reason: the shared module replacement mechanism changed.

**For evaluation:** determine the cost of individual worker startups and builds on Windows, and make appropriate use of CI for the same commit. The difference in times alone is neither a reason to skip necessary scenarios nor proof of savings after a code change.

### 4. Some steps overlap or run without being used

- `artifact-preflight.php` internally calls `verify-update.php`. During the final build, the standalone verifier was not needlessly repeated on the same bytes. The install and update manifests are still verified separately.
- Linux CI installed WebKit tooling (1 s), system dependencies (67 s), and the browser (2 s), even though the nine selected PHP groups did not launch a browser. **For evaluation:** make environment preparation conditional on actual consumers.
- An automatic push triggered the full check; a targeted workflow dispatch replaced it through the existing concurrency rule. The account was allowed to push even before the expected status, so a successful push was not treated as proof of green CI.
- The CI artifact also includes intentionally failing reports from the test scheduler's fixture test. The decisive evidence is the main report for the correct commit and scope, not a naive count of all `report.json` files found.

### 5. The relationship between the package, catalog, and signature requires manual coordination

The Social ZIP must be frozen before its hash and size are written to the catalog. The catalog is signed over its exact bytes. On Windows, writing through Python `write_text` created CRLF in a file deliberately marked as `-text` in Git; before the commit, it was normalized to LF, signed again, and verified with the pinned key.

The module ZIP was created before the release commit; each of its files was subsequently verified to match the frozen sources. The core update/install packages were built from a clean commit. **For evaluation:** coordinate freezing outputs, the catalog, and signatures in the existing tools so that it is not easy to rebuild a ZIP after signing the catalog. Also verify the determinism of ZIP entry timestamps in the module builder, which does not use the same timestamp preparation as the core builder.

### 6. Orchestration errors must be distinguished from tool errors

Agent errors also prolonged the process: an invalid workspace category containing dots, a Python typo, and tricky quoting of `php -r` through PowerShell. In an unchecked command sequence, a later success also concealed the exit code of an earlier failure. These delays are not regressions in the repository runners. Required dependent steps must check individual exit codes; more complex PHP verification was moved to a working file instead of adding more layers of shell escaping.

The rehearsal itself originally continued to JSON parsing after a worker error and added a generic “Syntax error”. New dependent phases now stop immediately with the original cause.

## Evidence and verification limits

- Local release checks: `.work/tests/runs/20261130-143829-080d4cbcf8/report.json`.
- Lifecycle after the fix: `.work/tests/runs/20261130-145551-3152cb3e88/report.json`.
- [Targeted CI](https://github.com/hybernia1/TinyCat/actions/runs/46449100657).
- The work log, timing data, downloaded CI reports, and checksums of the published files are in `.work/releases/release-10.0.0/`; they are not part of the distribution.
- One symlink fixture was unavailable locally. The Linux module catalog check passed. The main CI report has an empty `source_changes_during_run`.
- The affected native frontend regression tests passed during implementation. This release does not claim a new full preflight or a complete pass of all frontend scenarios.

## Production incident after publication

On November 30, 2026, at 16:25:47 CET, apokalypsa.net began upgrading from 9.3.0 to 10.0.0 with the old Social module active. The new asset worker rejected its manifest with the error `Unsupported module format or core API`; the operation remained in the `failed` state. This was an actual failed transition after the files had been replaced, not a download error or a missing feed. Earlier errors in the supplied debug log were separate incidents.

The standard private rescue console, run through PHP 8.4, restored the recorded backup. The subsequent state confirmed Core 9.3.0, Social installed and active, maintenance mode off, and the journal in state `rolled_back`. Both the public page and the administration login returned HTTP 200. No manual changes were made to the journal and no data was deleted. A new major update attempt was not part of the recovery.

The successful rehearsal verified the documented sequence with prior deactivation, not safe rejection of a normal update with an active old module. This is a significant gap: the required condition exists only in the documentation, and the normal updater allows installation to proceed to a predictable failure only after changing files. The assessment must address a compatibility check before the first change and a regression test for this actual scenario. Restoring site availability does not demonstrate that all authenticated operations work.

Further assessment should start with the limitations of restoring the entire sequence and the measured costs, not by automatically adding another universal layer or broadly removing tests.

## Local fix after the incident: 9.3.1 and 10.0.1

Release 10.0.0 was not sufficiently verified for the normally offered update with an active old module. The original successful rehearsal deactivated Social beforehand; its green result demonstrated only that explicit path. The cause of the failure lies in update procedure compatibility, not in an error by the site operator.

### Changes made

- [AssetCompiler](../../App/Core/Support/AssetCompiler.php) checks the availability of selected modules only in a fresh worker, using the currently installed sources. [Deployment](../../App/Core/Modules/Deployment.php) passes the original selection; its redundant check in the old parent process was removed. Both runtime and assets use the same suspension of incompatible owners and dependencies. Saved activation state, package records, and data are preserved.
- The fix cannot change the original PHP class that is already loaded. The separate branch `fix/9.3-module-transition`, commit `f3e2d9ba6eead52dbf018225a8f2d11cb242d6d8`, prepares a minimal 9.3.1 based on the original 9.3.0: the worker, version, and changelog. The historical contract remains in this maintenance branch. The current core continues to strictly reject old manifests; no new compatible class or parser was added to it.
- The 10.0.1 candidate has a signed minimum version of 9.3.1. The original 9.3.0 updater actually enforced this condition before changing files, the database, activation state, or the journal. The bridge must complete in a separate request/process.
- Updating a compatible package restores its saved activation state. Social, if originally active, no longer needs to be enabled separately after replacement; modules that were originally disabled remain disabled. The existing published Social 10.0.0 is compatible with the fixed core. A completed 10.0.0 installation updates directly without downgrading to the bridge.
- The existing [rehearsal](../../tools/release/release-update-rehearsal.php) gained `--baseline-module-active` and `--reject-artifact`. It verifies an active published module, rejection of an unsupported signed version jump, and consistency between assets and runtime after replacement. On failure, it preserves the original error and verifies standard rescue recovery.
- The [operational procedure](../operations/updates.md) distinguishes the workaround for the immutable 10.0.0 release from the prepared bridge. Two duplicate `verify-update.php` commands already run by `artifact-preflight.php` were removed, as was incorrect advice to roll back multiple packages by stepping through old backup IDs. The [working instructions](../../AGENTS.md) record the need to test the original loaded asset compiler and an active published module.

### Specific candidate verification

| Scenario | Result | Private work log |
| --- | --- | --- |
| Original 9.3.0 / active Social 9.2.0 → unchanged published 10.0.0 | The expected format error was reproduced; rescue restored the exact files, database, and activation state and turned off maintenance mode | `published-10.0.0-active-reproduction.log` |
| Original 9.3.0 / active Social 9.2.0 rejects signed 10.0.1, then accepts the bridge and restores the exact files and database through rollback | Passed; 120.185 s for the entire rehearsal | `bridge-from-9.3.0.log` |
| Completed 9.3.1 / active Social 9.2.0 → 10.0.1 → published Social 10.0.0, with the original compiler loaded, activation preserved, and partial rollbacks | Passed; 158.016 s for the entire rehearsal | `core-from-bridge.log` |
| Completed 9.0.5 → 9.3.1 and exact rollback | Passed | `bridge-from-9.0.5.log` |
| Published 10.0.0 / active Social 10.0.0 → 10.0.1 and exact rollback | Passed | `core-from-10.0.0.log` |
| Signature, inventory, routes, and fresh MySQL installation checks for the core 10.0.1 update/install artifacts | Both passed | `core-update-artifact.log`, `core-install-artifact.log` |
| The same checks for the 9.3.1 update, using the tool from its own sources | Passed | `bridge-update-artifact-own-source.log` |

`.work/releases/module-transition/` retains the logs and signed candidates. Reproduction of the original incident is a negative test: published 10.0.0 failed as expected, and the rehearsal returned an error with the original cause. It was separately verified that the rehearsal had first completed an exact standard rescue recovery. This expected outcome is not counted among the successful updates of candidates 9.3.1 and 10.0.1. SHA-256 of the verified 9.3.1 update ZIP: `5a9a47e5dd4e1aa8d1f37ec19a72fd99a76a13a2db36894ed74498e889a398c0`. SHA-256 of the verified 10.0.1 update ZIP: `260c1e1a6f7476877efc55a9a801907cd0b35d04d9eec5a770aa6d53aecf06bd`.

The module availability and signed lifecycle source regression tests passed in report `.work/tests/runs/20261130-153943-ce747d85f1/report.json` (150.014 s and 346.119 s). Runtime files did not change during the run. The report records concurrent edits to the operational documentation, the tools README, and the rehearsal tool; it is not a complete final preflight. The rehearsal was subsequently verified separately against the specified signed artifacts, including the explicitly loaded original compiler. PHP lint, style checks, PHPStan, UI contracts, and the asset report also passed. After both runtime files were synchronized, the task overview loaded normally on the existing Laragon installation.

The targeted frontend scenarios `modules.cjs` and `client-assets.cjs` passed in `.work/tests/runs/20261130-160642-31cf7cb9dd/report.json` (4.782 s and 28.059 s). They verify request status, domain renderers, and loading of public and administration assets, including minified variants. These are their existing VM checks; no new native Playwright scenarios were run. The local site does not have Social installed, and its authenticated screens were not manually clicked through.

The first attempt to check the 9.3.1 artifact was mistakenly run using the tool from the 10.0.1 sources. It correctly rejected the version and minimum-version mismatch. The correct check from the 9.3.1 branch subsequently passed against the unchanged bytes. This orchestration error is not a bridge compatibility failure; historical artifacts are checked using tools from the corresponding sources, without weakening their safeguards.

The first frontend attempt after the version bump failed because the source asset build was still for 10.0.0. The standard `php tools/assets/compile-assets.php --publish` prepared 10.0.1, and the targeted scenarios subsequently passed. The signed candidates had their own correct assets and did not change. When changing the release version, this development input must be refreshed before a standalone frontend runner execution; the asset report compiles assets for checking and does not publish them itself.

### Status and remaining limitations

The candidates are local; no new release or production update has been performed. The current core candidate was built from working sources with `--allow-dirty`; publication requires a clean final commit and checks of the specific final bytes according to the release procedure. The bridge installation variant is not intended for publication at this stage and was not verified separately. Production remains on 9.3.0 after recovery.

The transition still consists of separate deployment operations: the module's functions are temporarily unavailable between the core change and the module replacement. A verified full backup is required for a complete rollback. Protection of the last operation remains in place. A new full preflight, the entire frontend suite, and remote CI fixes were not part of this local verification. Conditional installation of browser dependencies in CI remains a proposal for further assessment; this audit does not claim any measured savings from that change.
