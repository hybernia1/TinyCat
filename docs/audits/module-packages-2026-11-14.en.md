# Standalone module packages: 14 November 2026

English translation of the [archived original](./module-packages-2026-11-14.md). This document describes the state at the time, not current operating instructions.

This stage extends the module manager with manual ZIP installation and updates. An online catalog and destructive uninstallation remain out of scope. The target runtime is `6.0.0-dev.9`; this is not a publicly released version.

## Initial problem

The activation interface supported only modules prepackaged in the signed distribution. Merely uploading a directory to `App/Modules` correctly did not activate it, but there was no supported way to register it afterward. A clean core therefore could not receive its first standalone module through administration.

## Implementation

- The root `package.json` records the package identity and version, compatibility, its own manifest, file inventory, and migration history with checksums.
- `Core/Modules/ModulePackage` validates a restricted ZIP without executing its PHP. `PackageRegistry` adds an explicit local registry alongside the signed distribution. There is no automatic discovery or activation based on directories.
- Administration uses the shared lazy resource modal and multipart transport. Upload requires an administrator, CSRF, and confirmation that PHP can access the application. First installation leaves the module disabled; SQL runs only upon explicit activation.
- A newer package preserves activation and data. It also updates the schema of a module that was previously enabled but is now disabled. It must not change published migration history.
- Module files and the registry use the same updater, lock, maintenance mode, journal, backups, and rollback as the distribution. A core update preserves local modules and rejects any overlap with their files or owners.
- Authors have `tools/release/build-module.php`, operators have `App/Console.php module-install`. The distribution builder supports a clean `--assembly=core` and an empty `--active=`.

A module already bundled with the distribution is still updated by the distribution updater. ZIPs are not a signed catalog; the installer checks integrity and structure, not the author's trustworthiness. The maximum archive size is 32 MiB; extraction is limited to 100 MiB and 5,000 files. PHP or the web server may impose lower upload limits.

## Verification

The scenarios extend the existing lifecycle and native Blog fixture; they do not add another complete integration matrix. An isolated test verifies installation of a clean core with 18 tables, an additional module, deferred DDL, a core update that preserves the module, migrations, and recovery. Negative cases reject altered data, foreign paths, and namespace, dependency, and table collisions. The browser verifies upload, confirmation, activation, deactivation, and a newer ZIP without initializing the disabled module.

The first browser pass revealed a missing autoload context when checking distribution module tables; the check now retains their catalog throughout.

The full `composer preflight` scope is complete: 86 main groups outside the frontend wrapper passed, with Memcached skipped because the local service was unavailable; all 38 frontend scenarios and seven initial checks passed. The original preflight stopped at the CSS reference. The new scope included two existing empty-table rules that the reference did not contain; after review, exactly those two rules were added. Only the targeted `styles.cjs` test and the remaining 77 main groups were run afterward. The original failure remains in the report; this is not a single uninterrupted green command.

The total for the latest completed runs, excluding parent wrappers, is **986.067 s (16 min 26 s)**. The total for all completed attempts in the stage, including upload diagnostics and fixes, is **1,784.464 s (29 min 44 s)**. This is not elapsed wall-clock time; interrupted, incomplete scenarios are excluded from the total. Measurements are in `.work/archive/storage-20261115/module-packages-20261114/verification.json` and the individual `.work/tests/runs/` reports. The number of main groups remained 88.

Further practical verification used an actually built clean core installation ZIP and a separate Blog ZIP: 18 tables before and after upload, 22 after activation, and working runtime assets and translations without tools, Composer, or Node in the target installation. The preparatory import using Phar without the ZipArchive extension also passed. Signed platform installation and update artifacts and the clean core installation artifact are in the stage's ignored directory; this is not a published release.

## Deployment to tinycat.test

The standard signed updater updated the external installation from `dev.8` to `dev.9`. The backup is `storage/updates/backups/6.0.0-dev.8-to-6.0.0-dev.9-20261114-124152-9730523d` in the live installation. No new migrations were needed; verification covered 29 backed-up changed files and all 1,187 files in the new runtime against the manifest.

The comparison confirmed that the exact data and schema hashes of all 30 tables, 11,634 publications, 38 accounts, an inventory of 9,142 media items, configuration, migration history, and activation of Blog and Social were preserved. Maintenance mode is off. Ninety-one HTTPS smoke checks and five additional module manager assets passed, including the new upload input; the articles icon was also preserved. The test module was not uploaded to the live database. Evidence is in `deployment-verification.json`, `live-smoke-combined.json`, and `live-module-assets.json` in the stage directory.

Guides: [module author](../development/module-authoring.md#8-standalone-installation-zip), [installation and management](../operations/module-deployment.md).
