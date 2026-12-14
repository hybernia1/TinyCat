# Mandatory framework and one Social — 12 November 2026

English translation of the [archived original](./framework-and-social-rebuild-2026-11-12.md). This document describes the state at the time, not current operating instructions.

The stage has been implemented and deployed to `https://tinycat.test/` as `6.0.0-dev.6`. It is not a public release. The current structure is described in [core and modules](../development/core-and-modules.md).

## Result

- Mandatory services are in `App/Core/`: identity, including the account API and UI, Publishing, security, settings, installation, mail, notifications, scheduler, diagnostics, and updates. The updater has its own `Core/Updates`.
- The framework registers a clean `Core/services.json` through `Core/Runtime/Framework`. It has no module manifests that can be disabled or entries in the module manager.
- `App/Modules/` contains only `Social` and `Blog`. Social has one manifest, one activation, and one `src/Module.php` entry point; profiles, statuses, moderation, search, automation, and public presentation are its internal parts.
- Social's translations and client definitions share an owner. Imports, templates, tools, test fixtures, and documentation links use the new paths.
- `Core/Ui/Admin` owns administration; Core/Identity owns the user menu. Shared administration does not require a public social theme. The manager offers two actual modules and does not display mandatory core services as module dependencies.
- Social contributes blocked URL normalization to its own settings schema. Core/Settings does not import Social moderation; the server-side callback is not sent to the API.

## Updates and data

The format 2 descriptor separates the mandatory `framework`, functional `selection`, and `schemaOwners`. The single Social module retains the original Users, Status, Moderation, and Bots migration streams. `Core/Modules/Upgrade` converts only activation IDs; it does not rewrite database history or allow an unknown installed owner to be discarded.

All **47 published migration files** have the same normalized checksum as before the stage. All 24 language and email catalogs also contain the same keys and values after consolidation. The deletion manifest retains older entries and adds 656 exact application paths that have already been replaced; it contains no operational data.

The live modular installation was upgraded by the standard signed updater through `6.0.0-dev.5.1` to `6.0.0-dev.6`. The transition package retained the previous domain code and added metadata reading and activation conversion. Both steps ran without new migrations and with verification against an existing trusted key. They used a private rescue CLI, not repository mirroring to the web server.

Backups of these updates:

```text
6.0.0-dev.5-to-6.0.0-dev.5.1-20261112-185733-74fe2bf1
6.0.0-dev.5.1-to-6.0.0-dev.6-20261112-190737-5a9b349d
```

The original 11,631 publications have a matching checksum of ID, author, text, publication time, and status. Configuration files and 9,141 media files also remained unchanged. One article was added during concurrent manual use; the live database now has 11,632 publications, two articles, and 38 accounts. Operational limiter records and two settings were also added; the access log confirms a successful settings write from the browser. No table's row count decreased.

## Verification and measurements

After fixes, the measured `composer preflight` was resumed using existing runners only for failed or not yet run groups. Final targeted runs verified the latest registration, boundary, UI, and Blog changes. **This was not a single uninterrupted green preflight**; the summary combines the latest results of individual checks.

- 87 main groups passed; one was skipped because Memcached was unavailable.
- All 38 frontend tests passed, including native browser regression tests.
- All seven separate preflight checks, PHPStan level 8, and PHP 8.4 lint passed.
- Signatures, package inventories, module lifecycle, interrupted operation recovery, exact rollback, upgrade from 5.16, and installation in isolated MySQL passed.
- Blog passed both standalone and alongside Social; the browser verified the editor, module switching, and twelve layouts at widths of 1440 and 390 px.
- `asset-report --check` passed for all nine scopes of the default build. Public JS is 77,870 B gzip; the budget increased by 128 B due to a change in source order. The number of script and style requests did not change. The UI inventory has no unresolved references.
- The catalog symlink scenario was skipped because symlink creation was unavailable.

The sum of the latest recorded runs of the main groups is **1,023.572 s (17 min 4 s)**; all attempts, including corrective runs, consumed 1,175.419 s. These figures exclude editing, deployment, and waiting for Laragon.

| Group | Latest run |
| --- | ---: |
| Frontend, including native browsers | 336.696 s |
| Signed module lifecycle | 153.977 s |
| HTTP API contract | 96.265 s |
| Updates and rollback | 91.803 s |
| Signed distribution package | 45.284 s |
| Blog alongside Social | 28.344 s |
| Module pilot | 26.812 s |
| Source selection and cache | 21.167 s |

The first four groups account for approximately 66% of the time. Touch popovers alone took 147.337 s within the frontend suite. The number of main groups remained at 88 and frontend tests at 38; no additional full integration copy was added. The existing Blog fixture now waits for actual navigation after switching, avoiding a race with the old loaded page.

Live HTTPS verification passed with both modules enabled, with Social disabled, and after restoration: 46 + 9, 23 + 10, and 46 + 10 checks. It verified assets, protection of administration and API endpoints, removal of Social routes, and preservation of Blog and core services. One attempt conflicted with a simultaneous switch from the browser; the subsequent uninterrupted run passed. The final state has both modules active and maintenance mode disabled. A Laragon service outage between the two updates was resolved when the user restarted the services; no additional stack was created.

Detailed timings, results, UI screenshots, parity checks, and live checks are in the ignored `.work/archive/storage-20261115/core-social-rebuild-20261112/`; measurement reports are in `.work/tests/runs/`. Signed development packages are outside the repo in `%LOCALAPPDATA%/TinyCat/builds/framework-20261112/`.
