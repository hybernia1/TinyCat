# TinyCat tools

Run `php tools/maintenance/debug-summary.php <local-debug.log>` on a private log copy for a read-only JSON summary. [Grouping and privacy](../docs/operations/debugging.md).

## Reference module sources

`php tools/modules/module.php create Notes` creates a minimal inactive module in `modules/Notes/`: a format 2 manifest and `src/Module.php` with a public page. It does not overwrite an existing directory. Replace the ID `example.notes` with your own stable ID. `php tools/modules/module.php check Notes` first prepares ignored runtime copies using the same safe procedure as `prepare.php`, then checks metadata, providers, registries, routes, admin callbacks, and asset references against the sources, including canonical dependencies. It does not perform initialization, installation, migrations, or operational callbacks. The check loads PHP declarations from the selected module; use it only with trusted sources.

`php tools/modules/prepare.php` prepares an ignored development copy from `modules/<Name>/` to `App/Modules/<Name>/`. It preserves file bytes, including migration checksums, refuses to overwrite local changes, and does not run module PHP. Canonical sources belong in `modules/`; the runtime and installer continue to use `App/Modules/`. Test runners and non-core distribution builds use the same preparation. The core build remains independent of module availability.

`php tools/release/build-module.php --module=modules/Social --version=X.Y.Z` builds a standalone ZIP. An explicitly specified local `App/Modules/Name` is also a supported input. The ZIP contains installation paths and metadata for an existing runtime, not the root development directory.

`php tools/modules/sign-catalog.php` signs the exact bytes of `modules/catalog.json` with an Ed25519 private key from protected development storage. The output `modules/catalog.sig` is public. The `--catalog`, `--key`, and `--output` options change the inputs/output; the key can also be supplied via `TINYCAT_UPDATE_SIGNING_KEY`. The signature has its own context, `tinycat.module-catalog.v1` + LF, so it is not confused with update manifest signatures. Private keys do not belong in the catalog or Git history.

`tools/release/release-update-rehearsal.php --artifact=PATH` verifies a signed update and rollback against the published tag `v<baseline-version>`. To verify the chain through an as-yet-unreleased bridge candidate, you can also specify `--baseline-ref=<full-40-character-commit-SHA>` and the corresponding `--baseline-version`. This is input to the same isolated runner; it does not create or publish a tag. Always label such a result as candidate verification, not verification of a published version.

`--product=tinycat.core` verifies a standalone signed core update and rollback. The default historical variant is `tinycat.social`; `--direct-web --cached-autoload` applies to both. The core baseline contains no functional module sources. The `tools/release/build-update.php` builder now creates core without `--assembly`; the original product bridge requires explicit `--assembly=platform`.

`--asset-worker-no-ctype` leaves ctype enabled in the original updater but verifies that it is disabled for its new PHP processes. It reproduces differing web and CLI PHP configurations during asset builds in a signed update.

Run commands from the repository root. The main entry point for development and CI is `composer preflight`; its [runner](preflight.php) combines the individual checks. The production application does not load these tools, and distribution packages do not include them. The Composer timeout is disabled only for preflight because the full native browser test suite may exceed its default 300 seconds. Individual test and CI limits remain in effect.

## Common checks and assets

For an isolated fix, you can combine all inexpensive source checks with selected PHP groups in the existing runner:

```sh
composer preflight -- --tests=tests/domains/status/link-parser.php
```

Choose IDs according to impact from `php tests/run.php --list`; the list can be comma-separated. The `--tests` option is passed to the main runner as its existing `--only`. Both the output and report identify the targeted scope; this is not the full preflight. An empty or invalid selection fails. Without this option, the preflight scope remains complete. The manual GitHub workflow **Quality gates** offers the same `test_groups` input; an empty input and automatic push, PR, and scheduled runs retain the full preflight. The `--jobs=1|2|3` option sets the concurrency limit for vetted PHP groups (default 3). The runner also counts the parent and reserves declared nested workers within the four-process limit; unvetted groups run exclusively. Manual CI offers the `jobs` input. Details and a direct process regression test are in the [test guide](../tests/README.md).

| Purpose | Input |
| --- | --- |
| PHP syntax | `php tools/quality/php-lint.php` |
| Style | `composer style` |
| Security and dependencies | `composer security` |
| Translation catalogs and client declarations | `php tools/quality/check-translations.php` |
| UI/modal/popover contracts | `php tests/quality/ui-contracts.php` |
| Asset reachability and sizes | `php tools/assets/asset-report.php --check` |
| Generated UI inventory | `python tools/assets/ui-inventory.py` |
| Generated component schema for the editor | `php tools/quality/component-schema.php` |
| Experimental PHP functions vs. the interpreter (CLI only) | `php -d opcache.enable_cli=1 -d opcache.file_update_protection=0 tools/experiments/components/php-functions.php` |
| Warm PHP component rendering (fixture name optional) | `php -d opcache.enable_cli=1 tools/experiments/components/render.php status/card` |
| Measure Social HTML templates; optionally pass a full reference JSON catalog to compare all Social definitions | `php tools/experiments/components/authoring.php` |
| Check or regenerate core component exports and format module JSON | `php tools/quality/component-format.php --check` or `--write` |

`tools/assets/compile-assets.php`, `tools/quality/modal-contracts.php`, `tools/quality/ui-contracts.php`, `tools/quality/translation-catalogs.php`, and `tools/quality/client-translations.php` provide loadable build functions; they are not all standalone CLI commands. Use their runner or release builder.

`php tools/assets/compile-assets.php --publish` builds an inventory of the source test runtime without connecting to a database or invoking the deployment lifecycle. The canonical test runner prepares it once before the selected groups. For a live installation, use `php App/Console.php assets` with a lock and backup.

`component-syntax.php` owns the component authoring grammar used by both the build validator and the JSON schema generator. Diagnostics include the source, component name, and path to the invalid field. The [syntax reference](../docs/reference/component-catalog.md) describes the division of responsibilities and how to connect the schema to an editor.

`asset-report.php --check --assembly=platform` checks the combined selection of production modules against the same budgets. `tests/assets/budgets.php` also checks this superset; it does not add a second full build to the test group.

## Release, data, and measurement

Local Memcached on Windows is managed by [tools/support/memcached.ps1](support/memcached.ps1):

```powershell
& tools/support/memcached.ps1 start -Executable E:/laragon/bin/memcached/memcached-1.6.8-win64-mingw/memcached.exe
& tools/support/memcached.ps1 status
& tools/support/memcached.ps1 stop
```

`-Executable`, or PATH, specifies the path to the installed binary. The tool downloads nothing and changes neither services nor PHP configuration. It listens only on `127.0.0.1` and disables UDP; the optional `-Port` and `-MemoryMB` default to 11211 and 64. It stores the PID, start time, and logs in `.work/tools/memcached/` through the workspace helper. It stops only a process matching the stored identity; it neither takes over an unrelated server nor runs `flush_all`. The server remains running after the command finishes. The PHP client requires the **memcached** extension, not **memcache**. For a one-time check, use `php -d extension=memcached --ri memcached`; for tests with child processes, their PHP configurations must also load the extension. The test runner uses its own keys; do not switch the live configuration for tests.

The live installation `tinycat.test` has root `E:/laragon/www/tinycat`, not this checkout. Operational CLI commands belong in the external installation; for development tools, verify the supported target parameter and actual root before any data operation. The checkout's local configuration is only a CLI/test reference. [Paths and synchronization](../docs/development/local-environment.md).

Keep local release copies only for the last three published versions; do not accumulate duplicate downloaded packages and working builds. This retention policy does not delete Git history, published migrations, keys, media, or rollback backups. Audit builds are not official releases. The completed [cleanup and measurements](../docs/audits/test-optimization-and-local-cleanup-2026-11-12.en.md) list retained paths and exceptions; the builder deletes nothing automatically.

- [Updates and signatures](../docs/operations/updates.md): `tools/release/build-update.php`, `tools/release/update-key.php`, `tools/release/verify-update.php`. Use `tools/release/artifact-preflight.php` to manually check an existing package; the product MySQL update scenario uses `tools/release/release-update-rehearsal.php` to test the supplied artifact on a separate MySQL database against completed published 9.0.5, including data and standard rollback. The existing `tests/release/update-rehearsal.php` exercises this supported baseline. These are not ordinary parameterless checks.
- [Version import and comparison](../docs/performance/benchmark.md):
  `tools/data/demo-import.php`, `tools/performance/compare-performance.php`, `tools/performance/scale-benchmark.php`.
- [HTTP and SQL profiling](../docs/performance/profiling.md):
  `tools/performance/prepare-performance.php`, `tools/performance/profile-performance.php`, `tools/performance/instrument-performance.php`.
- [Post text](../docs/contracts/post-text-contract.md): `tools/maintenance/post-text-cleanup.php`.
- [Links](../docs/operations/link-optimization.md): `tools/maintenance/optimize-links.php`. `tools/maintenance/audit-links.php` uses the same optimizer plan for the current social tables, always without writing.
- [YouTube thumbnails](../docs/operations/youtube-thumbnails.md): `tools/maintenance/youtube-thumbnail-cleanup.php`.
- [SQL attribution of RSS feeds](maintenance/sql/bot-source-attribution/README.md).

Commands for import, DB preparation, data maintenance, and product rehearsal have side effects; the relevant guide and implementation determine the specific arguments and prerequisites. Do not run the entire directory as a test suite.

For a release, `php tools/release/build-update.php --version=X.Y.Z --both --output=dist/release-X.Y.Z`
prepares signed update/install variants from one compilation. `release/zip-timestamps.php`
and `release/publish-artifact.php` are internal build helpers, not standalone commands.

New 10.0.1 packages require completed TinyCat 9.3.1 or newer across all assemblies,
with `module_installations` absent. The builder
rejects older minimum versions and the retired `--legacy-upgrade` option.
`release-update-rehearsal.php --baseline-version=9.3.1 --direct-web --cached-autoload`
checks the successor against the completed bridge in a disposable MySQL database;
use its full candidate `--baseline-ref` before bridge publication. The 9.3.1 bridge
itself is also checked from completed 9.0.5. Older installations first follow the immutable
signed bridge chain described in the [update procedure](../docs/operations/updates.md#supported-update-baseline).
Before a historical update from 6.0.10, refresh inherited rescue launchers with
that installation's original CLI
(`php App/Console.php rescue`) and verify their `help`; see the
[operator prerequisite](../docs/operations/updates.md#retiring-the-autoload-facade).
Published migrations and local rollback backups remain intact.

`--product=vendor.product` and `--active=id1,id2` define the custom identity and default activation. Distribution, the production CLI `App/Console.php`, migrations, and rescue rollback share an [operations guide](../docs/operations/module-deployment.md). The CLI is part of the application, not the development tools.

## Structure

Build a standalone module with `php tools/release/build-module.php --module=App/Modules/Notes --version=1.0.0 --output=.work/releases/modules`. The input is a module directory containing its manifest; the ZIP contains the inventory, checksums and migration history. Set `--minimum-core` and `--minimum-php` to declare compatibility. The [module authoring guide](../docs/development/module-authoring.md#8-standalone-installation-zip) covers installation through administration or `module-install`. Use `build-update.php --assembly=core` for core without optional modules; an explicit `--active=` sets an empty default activation list.

| Folder | Content |
| --- | --- |
| `quality/` | Lint, style, security, and UI and translation contracts. |
| `assets/` | Asset compilation, report, and UI inventory generator. |
| `release/` | Build, signatures, verification, rehearsal, and deletion manifest. |
| `data/` | Demo importer, its libraries, and a compatible seed alias. |
| `maintenance/` | Data maintenance and SQL attribution of RSS feeds. |
| `performance/` | General measurement commands and supporting `lib/`. |
| `experiments/` | Component authoring and rendering, AJAX, critical assets, query experiments, and their shared transport. |

The stable `preflight.php` and this index remain in the root. The ignored local `captcha-test/` remains separate and is not part of the version-controlled development tools.

The [tools audit](../docs/audits/tools-2026-11-10.en.md) and [inventory with dates and target paths](../docs/audits/tools-inventory-2026-11-10.json) distinguish active files, historical procedures, and experiments. The moves into subfolders have been completed; the inventory preserves the original paths and includes the current locations. The historical Stage 8 suite and the completed one-time cleanup script were removed. Old browser experiments remain pending review. `tools/data/seed.php` is a compatibility alias for the importer.

The release update rehearsal accepts `--snapshot=/path/to/indexed-snapshot` to restore a supplied snapshot into its newly created temporary database instead of synthetic rows. The source snapshot and configured database are never modified. `--cached-autoload` enables CLI OPcache with timestamp validation disabled to exercise already loaded baseline code during replacement.

Development outputs use ignored `.work/`, separated from application `storage/`.
See [filesystem storage](../docs/development/storage.md#development-outputs).


### Status symbols

`php tools/assets/status-icons.php --write` refreshes the marked generated CSS-mask
section in the core UI tokens from the four canonical symbols in `App/Core/Ui/assets/icons.svg`.
Without `--write` it checks freshness. The existing UI-contract check also verifies
this output. Do not edit generated SVG mask data by hand. Runtime uses ordinary
CSS and needs no generator, JavaScript hydration or additional image requests.

### Verifying multiple application products

`php tools/release/verify-update.php DIRECTORY --product=vendor.application`
selects exactly one local update manifest for that product. Add `--fresh-install`
for its install variant. Product metadata is used only for discovery; successful
verification still requires the configured signing key, exact archive inventory
and the signed artifact filename. Several products may share a directory or a
GitHub release without adding product-specific branches to the verifier.
The [release procedure](../docs/operations/updates.md#product-update-channels)
requires core and Social assets for standard TinyCat releases.

The existing release update rehearsal accepts `--baseline-module=ZIP` with
`--product=tinycat.core` and optionally `--module-update=ZIP`. Add
`--baseline-module-active` to keep the published module active during the core
transition; omission explicitly exercises the deactivation workaround. Use the
active case for the 9.3.1 bridge and the following corrected core transition.
Replacement verifies matching runtime/assets and saved activation, alongside
independent latest-operation rollback. A failed core update reports its original
error and verifies rescue recovery before failing the rehearsal. ZIPs and data
are consumed only inside the disposable installation. See the
[upgrade sequence](../docs/operations/updates.md#upgrading-to-1000).
`--reject-artifact=PATH` additionally exercises a signed successor requiring a
newer baseline through the original updater before the ordinary rehearsal.
It must reject the jump without changing files, data, activation or journal.
