# Installing and managing module deployments

TinyCat separates the required framework from functional modules. Social is one optional module. Core is not part of the activation list.

The canonical sources of reference modules are in the repository under `modules/<Name>/`, so Social is under `modules/Social/`. In a development checkout, prepare them with `php tools/modules/prepare.php`; the standalone ZIP builder accepts `--module=modules/Social`. The installer and runtime continue to use only `App/Modules/<Name>/`. The Core build requires neither module sources nor development preparation.

Updates require a completed 9.0.5 or later installation without the `module_installations` table. The version number alone is not enough. The exact completion requirements, retirement using the original 9.0.5 sources, and historical bridge steps are defined by the [supported update baseline](updates.md#supported-update-baseline).

## Managing modules in administration

Availability is determined by the presence of a valid `App/Modules/<Name>/module.json`, not by the list in the distribution descriptor. A folder can be added manually: the manager will offer it as disabled without executing PHP. Explicit activation validates dependencies and sources, saves an ownership snapshot and migration metadata in the existing package registry, and performs installation through the shared lifecycle, lock, and backup. Manually added modules without a package version receive the internal snapshot version `0.0.0`.

Removing a module that has never been activated removes it from the list. An installed module with missing sources remains registered, and the manager displays the problem. The runtime starts neither the module nor its dependent modules; their saved activation state and data are not changed automatically. A missing module can be explicitly disabled. Restoring its files is not a new activation: it respects the saved state. An invalid inactive manifest does not block the manager.

Blog and its build preset have been removed. Historical installations with Blog registered are not a target for the new build; the updater continues to refuse to remove an installed data owner. Do not bypass this check by rewriting the deployment or deleting data.

A signed-in administrator opens **Modules** in the navigation or visits `/admin/modules`. The page shows available modules, their status, required dependencies, and active modules that depend on them. Enabling a module adds the required dependencies; disabling one preserves data and refuses changes that would break the remaining assembly. Social has a single switch for all of its functionality. Core is not offered in the list. A change requires confirmation, CSRF, and the current selection revision. After success, the full page reloads with the new routes, navigation, translations, and assets.

The manager is part of the core UI, so it remains available without Social; Settings and Updates are required parts of the framework. It uses the same lifecycle, lock, backup, and checks as the CLI. It provides access to distribution modules and standalone ZIPs. The **Upload module** button accepts a trusted PHP package up to 32 MiB; it requires confirmation, administrator privileges, and CSRF. The first upload leaves the module disabled and does not run its SQL or PHP initialization. Enabling it is a separate operation. For ZIP build details, see the [authoring manual](../development/module-authoring.md#8-standalone-installation-zip). In a raw checkout without a descriptor, the overview is read-only. The CLI below remains available for recovery.

## Build

From the source root, with the signing key prepared:

```powershell
php tools/release/build-update.php --assembly=core --version=X.Y.Z --both --key=C:/private/signing.key --output=.work/releases/core
```

The default `--assembly=core` creates the framework without optional modules. For a standard installation, use core and a standalone module ZIP; a combined assembly is an explicit choice. Explicit `--assembly=source` uses the selection in `App/modules.php`. `--assembly=platform` loads production manifests `App/Modules/*/module.json` through `SourceModules::production()`, excluding modules with `development: true`. `--assembly=development` also includes development modules. A new module does not require an entry in a central list. `--product=vendor.product` defines the identity of a custom assembly and `--active=id1,id2` its default active modules; without this option, all available modules are active. Functional modules are optional; their functional dependencies must be active. Core is always present. A manifest-based module must reside under `App/Modules/` with its own `src/`, sources, and immutable migration history. The builder validates providers and tables, includes available owners, and builds assets and translations only for the active selection. The production package does not need tools, Composer, or Node. Core artifacts have the prefix `tinycat.core`, Social artifacts `tinycat`.

The signed manifest contains the artifact type (`install`/`update`), product identity, available and active modules, the required framework, schema ownership, dependencies, and migration plans with checksums. The same description is inside the package in `App/distribution.json`. Local activation is owned by the protected `storage/deployment.json`; do not edit it manually.

During the build, the historical deletion list is restricted to module directories owned by the distribution. The Core package therefore does not delete files belonging to separately installed modules; their cleanup is the responsibility of the owner's update. This rule also applies to disabled modules and nonexistent paths. Old paths outside `App/Modules/` remain in the plan for supported transitions. The runtime continues to reject a package that affects an independently installed module before changing files or data.

Public discovery outputs use the same registry of active owners. Core contributes the homepage and privacy page to `SitemapSection`; modules add their own sections, `InformationSection`, `CrawlerHint`, and feed routes. When an owner is disabled, its sections disappear and its feed and sitemap URLs return
404. Dynamic sitemap, robots, LLM, and RSS documents use the shared `Http/Document` with ETag and mandatory revalidation; permanent caches without revalidation are reserved for explicitly versioned outputs.

## Fresh installation

Extract the installation artifact into a separate installation and prepare its `config.php` with a connection to an **empty** database. Run the commands from the installation root:

```powershell
php App/Console.php status
php App/Console.php install
```

`install` reads one JSON object from standard input: `username`, `password`, `password_confirm`, `locale`. Supply it through a secret manager or protected input; do not put the password in command arguments, shell history, or the repository. In an interactive terminal, the command requires redirected input. Both validation and password writes use Core/Identity. A repeated installation or a non-empty DB is rejected.

Core has no required content, discussions, or media. Declared schema owners create the current tables; see the [inventory and data ownership](../development/domain-storage.md). Bootstrap never performs DDL. The web server must use the root `.htaccess` or equivalent rules: `App/`, configuration, and private `storage/` are not public files. New assets are served from `/assets/build/`, not from the private cache.

Static WebP files must return `Content-Type: image/webp`. Apache has an explicit mapping in the root `.htaccess`. If nginx serves the files directly, load its `mime.types` table and verify the `image/webp webp;` mapping in the effective context. Nginx does not read `.htaccess`. Do not fix an incorrect MIME type by disabling `nosniff` or changing the cache parameter in the URL; verify both the GET and HEAD responses for the specific file.

## Activation and operation

```powershell
php App/Console.php activate vendor.notes vendor.reports
php App/Console.php deactivate vendor.reports vendor.notes
php App/Console.php upgrade
php App/Console.php task vendor.notes.cleanup batch=500
```

Modules available in the distribution or registered through ZIP installation can be activated. Activation adds their dependencies; on deactivation, the entire remaining graph is revalidated. The required framework has no activation switches. The operation validates the entire selection and sources before making changes. Activation installs or applies outstanding module migrations under a shared lock with a DB backup. The state is published only after success.

Deactivation removes routes, navigation, jobs, assets, and translations from the active selection starting with the next request. It preserves tables, data, and migration history. Installed owners remain involved in cleanup when an account is deleted; this does not activate their normal jobs or status reactions. Destructive uninstallation is not part of this interface.

### Optional Social

From the root of the **deployed installation**, for tinycat.test that is `E:/laragon/www/tinycat`:

```powershell
php App/Console.php status
php App/Console.php deactivate tinycat.social
php App/Console.php activate tinycat.social
```

`tinycat.social` is one module with its own initialization and internal components for profiles, statuses, moderation, search, automation, and public pages. Disabling it preserves the entire framework, including identity, settings, the scheduler, diagnostics, the general mailbox, and mail delivery. It does not delete statuses or relationships.

Social has `/social` and the existing `/status/{id}`. At the root `/`, core selects from the `homepages` contributions: the `site.homepage` setting selects, for example, `tinycat.status.home`. An empty value selects the first active option; if the selected option is disabled, an active fallback is used. `site.theme` selects a [standalone theme](../development/themes.md); modules do not register themes. Without a selected theme, the shared core layout is used. Both options are in the site settings editor. Only active owners contribute settings, their client-side labels, and email templates.

### Asset, component and translation build

Release and local deployments use the same `AssetCompiler`, output format and
`/assets/build/<name>.<24hex>.<ext>` URLs. One `assets/build/manifest.json`
references public files, PHP components and locale catalogs in
`App/Core/Support/compiled/`. PHP catalogs benefit from OPcache. There is no
prepared-cache generation or source compilation during HTTP rendering.

Installation, application/module updates and activation changes build the target
selection before publishing its deployment state. Builds run in a fresh PHP CLI
worker so already loaded old providers cannot contaminate new output. Hosting
must allow `proc_open` and provide PHP CLI alongside web PHP. All locales,
raw/min variants, deferred editors and standalone theme assets build together.

The existing updater lock, maintenance, journal and rollback protect publication.
Compilation finishes before output writes; hashed dependencies precede the single
manifest commit. Compiler failure leaves the previous build intact. An explicit
rebuild rolls back its own uncommitted failure automatically. Application/module
deployment failure retains maintenance and standard recovery. Rollback restores the exact
previous manifest. HTTP never attempts a repair; an incomplete build returns 503
and the existing emergency document without external assets. Source checkouts
need a build just as release installations do.

After manual source changes, use **Admin > Cache > Rebuild assets** or run in
the target installation:

```sh
php App/Console.php assets
```

After a successful explicit rebuild, the same deployment cleanup immediately
retires superseded backups and unreferenced public/PHP outputs. It runs only
after the deployment lock is released and preserves the preceding build for
the single rollback. Large backlogs continue in bounded passes; remaining work
is left to scheduled cleanup. A failed build never starts this retirement.
The Cache page shows disk usage for application cache, public build files,
compiled PHP and update backups; service memory usage is shown separately.

Content changes produce new immutable URLs. Minification selects existing raw/min
variants. `update_files` cleans obsolete
build files immediately when neither the current build nor the sole rollback needs them.
Historical private cache directories are neither served by Apache nor scanned by build cleanup.
Local configuration, media and unknown files are kept.

Historical asset reader transitions belong to their signed release lifecycle.
Current fresh installations use owner-declared baselines and do not replay those
transitions; see the [migration checkpoint](updates.md#migration-checkpoint-906).

## Updates and recovery

```powershell
php App/Console.php rescue
php storage/updates/console.php update /private/tinycat.core-update.json /private/tinycat.core-update.sig /private/tinycat.core-VERSION.zip
php storage/updates/console.php rollback BACKUP_ID
```

`rescue` prepares a private CLI launcher outside the files being updated. Use it for updates and recovery, especially on Windows, where a running `App/Console.php` cannot be replaced. The launcher is not another updater: it calls the same shared engine. Before a new version is published, the signature, files, product, minimum runtime, and history of all installed modules, including inactive ones, are verified. A different product, an installation artifact, or the removal of an installed module's source files is rejected. User activation is preserved; a new required module is added.

The updater backs up changed managed files and activation state, and, when migrations are pending, a consistent transactional MySQL/MariaDB snapshot and an index of SQL statement boundaries. Migrations come from the verified signed plan, not from an already loaded old PHP provider class. The MySQL snapshot assumes transactional tables and no concurrent manual DDL; external writers must also be stopped during maintenance.

After an interruption or error, maintenance mode and the `storage/updates/operation.json` journal remain in place. Further operations are rejected until recovery finishes. If the journal is already `complete` and only maintenance cleanup was interrupted, use `php storage/updates/console.php finish-deployment BACKUP_ID`; otherwise restore the recorded backup. `rollback` restores only the last operation: before writing, it checks checksums and the identity of the target DB, restores the schema and data, files, and exact bytes of the activation state, and removes newly introduced files and tables. It does not overwrite local configuration, keys, uploads, or media. After success, it clears the cache and exits maintenance mode. After a successful deployment, rollback also returns the DB to the time of the snapshot; if there have been writes since that snapshot, decide separately how to preserve them and make a backup before rolling back.

Restore old backups without format 2 using the [manual procedure](updates.md), not the new CLI. Keep complete backup directories, including metadata and the statement index, not just the SQL file.

Verification: `tests/release/module-lifecycle.php` builds real signed releases and runs them in a temporary installation; `tests/release/database-snapshots.php` tests MySQL/MariaDB in a separate randomly named database.

## Standalone modules and updates

```powershell
php App/Console.php module-install C:/packages/vendor-notes-1.0.0.zip
php App/Console.php activate vendor.notes
```

Upload a newer version using the same command or button. The update preserves activation and data, and runs new migrations for a previously activated module even if it is currently disabled. The ID, directory, namespace, and published migration history remain unchanged. On failure, the updater's shared recovery mechanism is used.

`App/module-packages.json` owns the local registry. The signed distribution descriptor remains untouched. Core updates preserve local modules and reject file collisions with them. A module bundled with the distribution is updated with the distribution until core separation, described below, takes place. Removing data during uninstallation is outside the scope of this interface.

A ZIP is not an author signature: install only trusted PHP code. Validation checks checksums, versions, paths, ownership, and dependencies; it does not replace checking the source. Lower limits imposed by `upload_max_filesize`, `post_max_size`, or the web server also apply here.

### Transitioning an existing distribution to standalone core

First, publish and install a signed bridge release in the **original** product channel (for Social, `tinycat.social`, artifacts `tinycat`). It must include the `core-separate` command and the new release discovery mechanism. For Social, signed release 9.2.0 introduced this support; already published tags remain unchanged. Uploading the core ZIP to the old updater alone will not perform the transition.

After the bridge update is complete, in a new CLI process of the deployed installation:

```sh
php App/Console.php status
php App/Console.php core-separate tinycat.social
```

The argument is the expected original product ID. The operation requires a completed deployment matching the running source files and prepared installed schemas. It preserves all distribution modules as standalone packages, including disabled modules and those never activated. Existing standalone packages, activation lists, data, and migration history remain intact. The initial package version of the transferred modules matches the bridge version; the next module ZIP must have a higher version. The minimum core version for a transferred package is also the bridge version.

Under the shared lock and maintenance mode, a DB snapshot and backups of the original descriptor, package registry, deployment, and asset manifest are created. Only then are the core descriptor and registry published, shared assets built, and the deployment saved. On error, maintenance mode and the journal remain in place; restore the entire recorded operation using `rollback BACKUP_ID`. The same rollback is available after a successful conversion until another deployment operation replaces it. Do not edit the metadata manually.

Subsequent core updates use `tinycat.core` and no longer bundle Social. Modules continue to be installed and updated in `App/Modules/<Name>/`. The root [catalog](../../modules/README.md) contains reference module sources and download metadata; it is neither an installation directory nor a new runtime inventory.

### Online module catalog

In `/admin/modules`, open **Module catalog**. Only this action loads the catalog; simply opening the page does not download any remote catalog. Core verifies the Ed25519 signature over `tinycat.module-catalog.v1` + LF and the exact JSON bytes. The default source is `https://raw.githubusercontent.com/hybernia1/TinyCat/main/modules/catalog.json` and the adjacent `catalog.sig`. A custom source and public key can be configured through `modules.catalog_url` and `modules.catalog_public_key`; the same restrictions on HTTPS, public addresses, and GitHub hosts apply as for downloading updates.

The server offers the latest compatible version. A confirmed installation sends only the ID, version, and revision, never a client-provided URL. Before installation, the catalog is verified again and both the catalog revision and the installation revision are checked; the installation is checked again under the shared deployment lock. A change requires reopening the catalog. Validation of the downloaded ZIP checks the signed hash and length, identity, version, and minimum core and PHP versions. Metadata is limited to 1 MiB and the ZIP to 32 MiB.

The module is extracted exclusively to `App/Modules/<Name>/`. A first installation does not activate it; an update preserves activation and data. A distribution-owned module, an unmanaged local folder, or the same or an older version is not overwritten online. A signature or network error causes the operation to be rejected; manual upload of a trusted ZIP remains available. The online catalog has been a core feature since release 9.3.0; it does not change the already published 9.2.0 installation packages.

### Completing a fresh installation

The CLI installer and the final web installation step share
`Lifecycle::completeInstallation()`. It verifies the declared schema readiness
and writes the initial deployment with the product's explicit active/installed
module lists. The web wizard keeps staged table creation, account validation,
configuration writing and login; source checkouts without a distribution do not
invent a product descriptor. An existing deployment cannot be finalized again
as a fresh installation. Subsequent module operations use the normal lifecycle.

### Application release channels

The installed signed distribution retains both the product ID and artifact stem.
The updater uses that stored stem even when the module declaring the original
profile is inactive. A custom application therefore keeps its asset identity
without a hardcoded core product list. Configure its repository and public signing
key through `updates.repository` and `updates.public_key` when using a separate
channel. Each product needs a complete signed asset trio within one release;
product releases may be independent. Existing installations first require the
bridge and explicit core separation above. See
[product update channels](updates.md#product-update-channels).
