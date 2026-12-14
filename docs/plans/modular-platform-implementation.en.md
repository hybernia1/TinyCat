# Modular platform implementation plan

English translation of the [archived original](./modular-platform-implementation.md). This document describes the state at the time, not current operating instructions.

The current follow-up assignment is [one rebuild stage](module-rebuild.en.md): removal of Composition, consistent standalone modules, and final measured tests. A–D below document the previous implementation and verification; their “done” status does not mean the newly clarified target architecture has been achieved.

Starting version: 5.22.2. Follows the [design](modular-platform.en.md) and [historical audit](modularity-6.0.0.en.md). The stages are independent, verifiable slices; the next stage begins after the previous one is verified. This is not a wholesale directory move or the simultaneous introduction of all product builds.

## Complete product separation stages

As agreed with the user, individual service moves are not closed with separate preflights. Targeted checks are used during a stage, and full verification occurs only after its scope is complete. Failures are fixed within the same stage.

| Stage | Scope of joint delivery | Acceptance |
| --- | --- | --- |
| A — Accounts completion (done) | Explicit module, ownership of tables and installation schema, API/routes, pages, read models, frontend, components, and 12 translation catalogs. | Verified standalone startup, installation, API, HTML, and build without Users/Status/Bots; preserved stock URLs and contracts; preflight and an extended test with 395 checks. |
| B — social features and Publishing (done) | Separate Publishing, public author, following, content, reactions, comments, and their dependencies. | Preflight: 84 groups, standalone Publishing: 351 checks, and social boundary: 332; preserved URLs, visibility, text rules, and query budgets. |
| C — blog build (done) | Product composition, long-form articles, pages, API, and installation without mandatory social/bot tables. | Isolated Blog: 380 checks, MySQL 8; coverage of all 86 groups verified, including packages, update, and rollback. Details of interrupted runs and targeted completion are below. |
| D — distribution and lifecycle (done) | Package variants, module installations/migrations, activation, inactive modules, signatures, and recovery. | Signed matrix: 52 checks; SQLite/MySQL snapshots: 16; coverage of all 88 groups verified, including update from 5.16.0, interruption, and rollback. |

Stages A through D are complete and verified. The older records below document service slices already completed and their verification; they are not a new plan for small stages.

### Procedure and verification for each stage

1. Complete the entire scope of the given row, including callers, compatibility, documentation, and relevant regression scenarios. A partial move is not delivery of a stage.
2. During implementation, use targeted checks for the changed area. Do not run the full suite after every move or file edit.
3. After completing the scope, run `composer preflight`. Record the result, the log in the ignored `storage/`, and any skipped integrations. Failure fixes still belong to the same stage; reruns of checks depend on their impact.
4. Provide a summary of the resulting behavior and limitations. Proceed to the next stage only after successful verification. Neither a commit nor a package release is automatic.

### Stage A: completion criteria

- Accounts owns login, registration, password recovery, personal account management, account administration, and avatars, from routes through UI and schema.
- The author's social profile, following, and feed remain in the social section. Accounts receives product policy through explicit composition; it does not import Users, Status, or Bots.
- The moves include manifests, frontend entry points, component definitions, translations, the installation schema, callers, and the update deletion manifest. Published migrations are not rewritten.
- An isolated integration scenario verifies installation, startup, API, HTML, and asset builds without the Users, Status, and Bots source directories. Existing isolated tests of individual services do not replace this acceptance test.
- The stock build retains the current URLs, API envelopes, permissions, CSRF, dialog contracts, and update behavior. A final preflight verifies the entire build.

### Stage B: completion criteria

- Publishing owns content, visibility, cursors, text preparation, tags, links, metadata, media, publication writes, and their installation schema. It does not need social tables or Status/Users/Bots/Notifications sources.
- Status owns the social product: its feed, reactions, comments, and current pages and HTTP adapters. No second implementation of the same writes is introduced.
- Users owns the author and following; Status provides composition of the author's social page and statistics through explicit composition. Dependencies are acyclic: Accounts → Security, Publishing → Accounts, Users → Publishing, Status → Users/Publishing. Product policies remain in Composition.
- Stock URLs, text behavior, visibility, query budgets, media, and transactions remain compatible. Published migrations do not change. Empty registration methods in service modules do not introduce new endpoints without a product reason.
- An isolated integration scenario must actually install, publish, read, paginate, edit, and delete content without social sources and tables; it verifies rollback and owner selection. A final preflight verifies the stock build.
- Blog pages and their product endpoints remain entirely within stage C; distribution and controlled build changes remain within stage D.

### Stage C: completion criteria

- The explicit Security/Accounts/Publishing/Blog build uses the same selection for bootstrap, translations, UI, and assets. The default social selection does not change.
- Blog owns the title and long plain text as a specialization of a publication; Publishing owns the author, date, visibility, and preview. The write is atomic.
- The public archive and detail pages, protected editor, and canonical API must pass through a real HTTP entry point without the physical sources of social modules, Settings, and Site.
- A fresh development installation rejects a non-empty DB. Blog migrations use the existing ModuleSchemas: both SQLite and MySQL verify repeated runs, checksums, and restoration of the state before the first DDL. Published global migrations do not change.
- The development build is not a supported conversion or distribution variant. The build rejects the Blog package until D is complete. An installation wizard, delivery configurator, and supported product upgrade are outside the scope of C.

### Stage D: completion criteria

- The signed distribution declares the product, available modules, their dependencies, schemas, and default active selection. Only sources belonging to available owners are packaged. Runtime, build, translations, and assets use the same selection; local deactivation must not reactivate PHP, jobs, or old compiled catalogs.
- The production CLI uses the same installation, migration, signature, backup, and restore services as the updater. Installation and activation changes are explicit operations; bootstrap never performs DDL. Deactivation preserves data; active dependents and modules required by the product build block it.
- The social product retains the published global history and the update from 5.16.0. New products have their own module history, including Accounts, Publishing, and Security. The signature and product compatibility are verified before changes are made.
- The new module format requires runtime 6.0.0-dev.1 or later so that an old updater cannot apply it without running the required migrations. This stage moves to a development version; neither a commit nor a public release is automatic.
- An interruption leaves maintenance mode enabled and a traceable backup. Restoration of files, the database, and the active selection is verified, including new tables and inactive modules. Conversion of a social database to a blog and destructive uninstallation are not supported automatic operations.
- The matrix covers a fresh blog/manifest module, same-product update, rejection of a different product, activation/deactivation, update of an inactive module, migration failure, interruption, and rollback. Finally, composer preflight is run.

Stages B–D will be refined before they begin based on the outcome of the preceding stage. Their boundaries remain as stated above: social features and Publishing, a working blog build, and finally distribution with lifecycle management. Moving files or testing the catalog alone does not satisfy their acceptance criteria.

| Stage | Output | Completion condition | Status |
| --- | --- | --- | --- |
| 1. Catalog and legacy adapter | Stable IDs for today's modules, clean definitions, a manifest validator, deterministic dependency resolution; bootstrap through an adapter. | Offline catalog, negative tests for metadata/dependencies/paths, preserved routes and table ownership; preflight. | Completed; local verification limitations are listed below. |
| 2. Shared source selection | Translations, components, and assets selected by the catalog, including explicit technical sources. | The same outputs for the social build; an excluded test module disappears from all sources; no independent activation by glob. | Completed; preflight: 73 groups. |
| 3. Registries and core startup | Supplied identity/readiness, separation of Config/Settings, registered jobs, navigation, and health. | Registrations load without SQL, sessions, or side effects; registry consumers do not know domain lists; minimal technical build. | Completed; preflight: 74 groups. |
| 4. Vertical pilot | A module with its own schema, API, translation, asset, and job using real registration contracts. | Addition requires only a directory and build selection; test fresh/upgrade schema, dependencies, and deactivation without data loss. | Completed; 75 groups verified in two runs. |
| 5. Product separation | Accounts without social relationships; Publishing and a blog build without mandatory social content. | Preserved social behavior, URLs, and query budgets; blog without following or bot tables; clear owners of writes. | Completed in stages A–C; distribution variants and lifecycle management await D. |
| 6. Distribution and lifecycle | Tracking of installed/active modules, controlled build changes, compatible migrations, and signatures. | Installation/upgrade/rollback matrix, inactive modules, and interruptions; protection against the wrong package variant. | Pending. |

## Scope of the first slice

- `App/modules.php` remains the sole explicit selection of built-in modules, now as a stable ID → current PHP class map. IDs currently correspond to today's owners (`tinycat.users`, `tinycat.status`), not the yet-to-be-separated Accounts/Publishing.
- `App/Core/Modules/` will provide clean definitions and a catalog. New format 1 manifests can be loaded and validated offline; automatic activation of PHP providers is not yet implemented. There is no installation UI for external modules.
- A legacy adapter will bridge the current `Module`/`StorageModule`. It will check table ownership before registering routes and preserve the original registration order.
- The graph of new declarations will be acyclic and stably ordered. Invented `requires` will not be assigned to current legacy modules: their existing cycles will be addressed in later stages. Empty declarations do not confirm domain isolation.
- No changes to schemas, migrations, domain operations, or update formats. Connecting translations and the frontend is a separate second slice described below.

## Verification and handoff

A new test group will cover unknown/duplicate IDs, missing and cyclic dependencies, stable ordering, malformed manifests, path escapes, and unregistered modules. An offline test must prove that configuration, PDO, and domain classes are not loaded. Legacy adapter regression tests will verify order and duplicate tables.

After targeted tests, `composer preflight` will run because the entire application's bootstrap is changing. The result and any skipped integrations will be recorded here. A commit and a new release are not automatic parts of every stage; the version does not change while an architectural slice is in progress.

### First-stage result from November 11, 2026

Implemented classes: [Definition](../../App/Core/Modules/Definition.php), [Catalog](../../App/Core/Modules/Catalog.php), and LegacyModules (`../../App/Composition/LegacyModules.php`). Bootstrap uses the adapter; according to the token check, the new core must not import code outside `Core`. The public manifest format is currently validated as metadata. Provider loading, their registration interfaces, and new autoload maps are part of later slices.

- `composer preflight` passed: 72 groups, including 38 frontend scenarios, 5,349 API checks, public routes, query budgets, and MySQL tests.
- The new catalog group passed 75 checks: offline loading without domains, configuration, or the DB layer; deterministic dependencies; invalid metadata; path boundaries; original legacy registration order; and table ownership.
- Both signed test packages passed (854 update / 826 install runtime files), as did the upgrade from 5.16.0, repeated and interrupted updates, exact rollback, and fresh-install rehearsal. The MySQL installer passed 65 checks.
- The Memcached integration was skipped because the local server was unavailable. The symlink fixture was skipped because a symlink could not be created on this Windows system. An additional Windows junction command was rejected by the automated check as “blocked by policy”; this option was not verified.
- Windows cleanup of some temporary release directories reported “Directory not empty”. This was not a check failure, nor does it mean that no temporary files remained. The run log is in the ignored `.work/archive/storage-20261115/modular-platform-preflight.log`.

Database migrations, API endpoints, domain operations, and frontend source selection did not change. Legacy modules still contain their original dependencies; a passing catalog does not prove that they are isolated or ready to be disabled.

## Inputs for the second stage

As of the 5.22.2 review, the catalogs also have the technical owners `App/Support/lang` and `App/Mail/lang`; Mail uses its own mail catalog and is not blindly merged into the regular dictionary. Assets also include `assets/ui` and `assets/modules/admin`. Installation, by contrast, has no `App/Installation/lang` of its own. The mapping must therefore explicitly account for technical sources rather than assume a 1:1 relationship between a backend class and each language or frontend directory.

Before switching over, capture an inventory and hashes of both sources and built outputs. Verify equivalence for all scopes and languages; an isolated build must also demonstrate exclusion of an unselected module. Moving the glob into a new helper class alone does not complete this stage.

### Second slice completed

- Resources (`../../App/Composition/Resources.php`) shares the bootstrap catalog with translation and component loading, declaration checks, and the asset compiler. The legacy adapter declares 13 backend and 4 technical definitions. No new directory is activated automatically.
- Translations use a glob only within the selected owner. Mail remains separate, with an explicitly selected source and fallback.
- In-process caches carry the selection revision. Nested selections and exceptions restore the parent; a different build does not inherit compiled caches from the original deployment. No persistent build cache is introduced.
- AssetGraph rejects sources from unselected modules and their indirect JS imports. CSS loads only selected entries from the historical cascade; it includes new styles according to declarations. Nested CSS `@import` is rejected; dependencies belong in the manifest.
- Comparison with the state before the second stage confirmed an exact match for all 165 generated files, 193 input manifests and catalogs, nine scopes, and twelve languages. The inventory and hashes are in the ignored `.work/archive/storage-20261115/module-resources-baseline.json`.
- The new `tests/quality/module-resources.php` group passed 52 targeted checks covering custom JS/CSS, the catalog and components, old compiled caches, exclusion of Bots sources, exceptions, and a return to an exactly matching build.

The first full run exposed an old test setup that replaced dictionaries directly in the cache without resetting the selection revision. `Localization::reset()` now resets data in the context of the current catalog, and the fixture explicitly uses that reset. Subsequently, 32 localization, 137 source translation, and 161 compiled translation checks passed. The final full `composer preflight` passed: 73 groups including 38 frontend scenarios, 5,349 API checks, both signed packages (855 update / 827 install runtime files), an update from 5.16.0, an exact rollback, and the MySQL installer (65 checks). The log is in the ignored `.work/archive/storage-20261115/module-resources-preflight-final.log`. Memcached was skipped because the server was unavailable, and the symlink fixture because a symlink could not be created. The known Windows warnings recurred during cleanup of some temporary release directories; the checks passed.

This slice does not provide a production module lifecycle. New profiles are not offered in administration, tables are not uninstalled, and legacy domain dependencies are not claimed to be resolved. A new external module still requires additional registration contracts and an autoload map from later stages.

## Third stage: startup and registries

[Context](../../App/Core/Runtime/Context.php) and value configuration separate technical startup from a specific product. Application (`../../App/Composition/Application.php`) accepts identity, readiness, and locale as deferred resolvers and passes configuration to technical services. BuiltInApplication (`../../App/Composition/BuiltInApplication.php`) preserves the current Users and Settings policies. The cache and compiler no longer import Settings; the database language overlay remains an explicit policy of the current build.

Modules expose typed `ScheduledTask`, `MaintenanceTask`, `NavigationItem`, and `HealthProbe` definitions through `ProvidesContributions`. The registries validate unique IDs within each category, ownership, and stable ordering. Collecting metadata does not invoke callbacks, render text, or register HTTP routes. Consumers use the same module selection and refresh their registries when it changes.

Bots owns the import parameters, including the administrator-only `source_id`, and their validation. Health monitors intervals supplied by tasks; without Bots, it does not read its tables. Each owner contributes navigation, and labels are translated only at render time. Cleanup tables and conditions moved to the data owners; `Database/Retention` is only a technical adapter for limited deletion and checking for additional rows. The scheduler maintains history, rotation, and batching, not a list of tables owned by others. The original identifiers, order, retention periods, and initial cursor were preserved.

### Third-stage verification

- The new `tests/quality/runtime-registries.php` group passed 38 targeted checks covering collisions, ordering, owners, exclusion, language changes, parameters of a new test task, and scheduler diagnostics without Bots tables.
- A separate minimal startup process passed 19 checks: configured in-memory SQLite, an empty schema, a custom route, and supplied identity and readiness. It did not load the local `config.php`, Users, Status, Bots, Settings, or session.
- A total of 56 file cleanup, 116 retention, and 24 health checks passed, along with PHPStan and style checks. All 165 generated files and 193 input manifests and catalogs still match the second-stage baseline.
- The full `composer preflight` passed: 74 groups including 38 frontend scenarios, 5,349 API checks, both signed packages (870 update / 842 install runtime files), an update from 5.16.0, an exact rollback, and the MySQL installer (65 checks). The log is in the ignored `.work/archive/storage-20261115/runtime-registries-preflight.log`. Memcached was skipped because the server was unavailable, and the symlink fixture because a symlink could not be created. Known Windows warnings during cleanup of temporary release directories did not cause check failures.

### Scope of the completed slice

Minimal technical startup is not a new blog or commerce distribution build. The root `index.php` still serves the current product. Retained presentation integrations, such as Bots source details in scheduler history administration, are not presented as a universal core API. Separating them belongs to the integration slices of the fifth stage. JSON providers, custom autoloading, module installation schemas, and the complete lifecycle remain for later stages.

## Fourth stage: vertical pilot

Implemented on 11 November 2026. Explicit selection accepts a project path to a manifest. `ManifestModules` activates the `routes`, `contributions`, and `schema` interfaces; `ModuleAutoload` maps only selected namespaces to their `src/` directories. Other provider types are rejected. A new module does not require changes to the central lists of routes, tasks, translations, or assets.

The [Notes fixture](../../tests/fixtures/modules/notes/README.md) owns a table, the current version 2 schema, two migrations, a JSON API, a server-rendered page with a shared component, JS/CSS, translations, and a batch task. The default product does not activate it. The shared API provides an authorized identity and combines readiness conditions; an unready module schema returns 503 without automatic DDL.

`Database/ModuleSchemas` separates the current installation from historical steps, verifies checksums, and records version and state. Installation is explicit; the standard installer invokes it only for selected module schemas. SQLite rolls back DDL transactionally on error. MySQL uses a module lock and the `failed` state, but its DDL cannot be described as supporting transactional rollback.

### Fourth-stage verification

- `tests/quality/module-pilot.php`: 55 targeted checks. Fresh installation and upgrade on both SQLite and MySQL preserve data and reach the same schema; reruns, rejection of changed history, downgrades and collisions, and a failed SQLite migration were also verified.
- Real HTTP requests verify 401/403/422/503 responses, shared CSRF protection, and an owner identity resistant to input spoofing; the page escapes content. The task runs through the existing scheduler and writes stable history. Exclusion in a new process removes routes, autoloading, and tasks while preserving rows and schema history.
- Module assets pass the same modal contract check. The default 165 generated files and 193 inputs match the baseline. PHPStan and style checks passed.
- The overall preflight passed metadata, dependency, style, translation, lint, PHPStan, and security checks and the first 72 of 75 test groups, including 38 frontend scenarios, 5,349 API checks, and signed packages (876 update / 848 install runtime files). The run ended without a final result during the update rehearsal. The last three groups subsequently passed separately: signed upgrade from 5.16.0, rerun and recovery after interruption, exact rollback, installation API (22 checks), and restart-safe MySQL installer (65 checks). All 75 groups are therefore covered, but this was not one completed preflight run. Logs: `.work/archive/storage-20261115/module-pilot-preflight.log` and `.work/archive/storage-20261115/module-pilot-release-final.log`. After the final package protection change, the targeted pilot was rerun: 55 checks passed.
- The Memcached integration was skipped because the server was unavailable, and the symlink fixture because a symlink could not be created on Windows. The known `Directory not empty` warnings during release fixture cleanup did not cause check failures.

### Remaining boundaries

The pilot does not move the tables of the thirteen legacy modules or complete the separation of Accounts and Publishing. The production blog build belongs to stage five. The build rejects publication of any build with a JSON manifest until stage six resolves module source paths, migration export, variant signatures, and rollback. The existing distribution path for the social build remains supported.

## Stage five: separating the product in verifiable slices

A code review on November 11, 2026 confirmed several distinct dependencies that cannot be resolved by renaming folders:

- When deleting an account, `Users/Accounts` directly read `content_tags`, `content_links`, and `content_images` and called the Status cleanup. When deactivating a bot account, it directly modified `bot_sources`.
- `Users/Module` currently owns accounts, `user_followers`, the public author, and the author's feed. `Users/Api` registers both account management and following.
- `Users/Pages::author()` assembles posts, the editor, social statistics, and following. `Users/Profiles` also contains social operations and the feed URL.
- `Status` currently includes publishing, reactions, comments, and the social feed. These legacy domains still share an installation schema.

Implementation order:

| Slice | Scope | Evidence of completion |
| --- | --- | --- |
| 5a. Account lifecycle — completed | Independent account writes and selected data-owner integrations. | Accounts work without social tables; deletion and deactivation are preserved in the social build, along with rollback and file cleanup after commit. |
| 5b. Identity and social relationships | Separate login, permissions, and account management from following, statistics, and the public author. | Account API and authentication without `user_followers`, Status, or Bots; compatible social URLs and permissions. |
| 5c. Publishing | Define publishing writes and reads without mandatory reactions, comments, or a following feed. | The same text and visibility rules, stable URLs, and query budgets. |
| 5d. Blog composition | Explicit selection, its own page composition, and installation schema. | Fresh installation and upgrade without bot and following tables; reading, publishing, and account management over real HTTP. |

### Completed slice 5a

Accounts/Lifecycle (`../../App/Accounts/Lifecycle.php`) owns the transactional state change and deletion of the account row. It depends only on Accounts and Database, does not discover modules, and does not access social tables. It receives participants explicitly from the caller; this is not yet a complete standalone Accounts module.

The domain interface ProvidesLifecycle (`../../App/Accounts/ProvidesLifecycle.php`) returns a pure `Participant` definition. The build collects participants from already selected legacy modules or a manifest `contributions` provider, in catalog order. A new participant does not need a central list of domains or a new type of provider. This contract belongs to Accounts, not technical Core.

Status owns preparation and cleanup of publishing data; Bots owns how sources respond to a bot account being banned, and Users owns avatar cleanup. `Users/Accounts` preserves the old entry points and main administrator protection, delegating the actual write to the new service. Deletion preparation and database cleanup run in one transaction; files are cleaned up only after commit. Deletion rejects an open external transaction whose commit it cannot control. A file cleanup failure after commit does not undo the database deletion; a durable recovery queue for file effects is outside this slice.

Deactivating modules or removing their schemas is not a production lifecycle. Owner selection must not be confused with complete handling of installed inactive modules; that remains part of stage six.

### Verification of 5a

`tests/domains/users/account-lifecycle.php` passed 39 checks: pure definitions, selected owners, minimal account schema, manifest-module integration callback, preservation of shared terms/links, rollback, and the commit boundary. Actual avatar and publishing files in a copy of the application remain intact on an SQL error and are removed after a successful commit. Targeted dependency boundaries, runtime registry, PHPStan, and style checks passed. The full `composer preflight` passed in a single run: 76 groups including 38 frontend scenarios, 5,349 API checks, 55 manifest pilot checks, both signed packages (882 update / 854 install runtime files), update from 5.16.0, retries and recovery after interruption, exact rollback, installation API (22 checks), and MySQL installer (65 checks). The log is in the ignored `.work/archive/storage-20261115/account-lifecycle-preflight.log`.

All 165 generated files and 193 sources have the same hashes as the baseline. Published migrations and the application version have not changed. Memcached was skipped because the server was unavailable, and the symlink fixture was skipped because a symlink could not be created on Windows. Slice 5a is complete; 5b–5d and all of stage five remain open.

### Slice 5b: identity without social domains

The first part was completed on November 11, 2026. `Accounts/Authentication` owns the original implementation of identity, sessions, password verification, login, and remembered login. `Accounts/Access` owns access checks, and `Accounts/Readiness` owns account readiness. `BuiltInApplication` wires them directly, as do the other production consumers. The new identity implementation does not import Users or social domains.

Login and administration capabilities for roles have a single owner, `Accounts/Roles`. Users continues to own social capabilities and their presentation; it delegates old queries about login capabilities. Neither unknown roles nor Bots gain login permission. Public names, cookie format, session keys, CSRF, access checks, and login URLs are preserved.

The old `Users/Authentication` and `Users/Access` are thin delegating adapters. They share the same identity and reset behavior as the new owner. No parallel cache or copy of the login implementation is created. This move does not change the database schema or historical migrations.

`tests/domains/accounts/identity.php` passed 47 checks against the `users` table without the social schema. A standalone HTTP worker verifies sessions, CSRF, session ID rotation, name/email, roles, the remember cookie, compatibility with the old format, expiration, password changes, account bans, and logout. It also proves that it did not load Users, Status, Bots, Settings, or Notifications. Additional checks verify the shared state of the compatible entry points.

The full `composer preflight` passed: 77 groups including 38 frontend scenarios, 5,349 API checks, 47 standalone identity checks, 39 lifecycle checks, and 55 manifest pilot checks. Both signed packages passed (886 update / 858 install runtime files), along with upgrade from 5.16.0, retries, recovery after interruption and exact rollback, the installation API (22 checks), and the MySQL installer (65 checks). Log: `.work/archive/storage-20261115/account-identity-preflight.log`. Memcached and the symlink fixture remained skipped because of the same environment limitations as in the previous slice.

Comparison with the original sources confirmed that Authentication and Access preserve the exact implementation except for the namespace and references to the new owner. All 165 generated files and 193 inputs have the same hashes as the baseline. Published migrations and the version have not changed.

After the first failed test, the isolated folder `.work/archive/storage-20261115/account-identity-323d3f3a3af1726c` remained. The automatic approval check rejected its subsequent removal with the reason `blocked by policy`. Successful runs cleaned up their own fixtures.

Registration, password recovery, profile management, following, and the public author still need to be separated, including their UI sources and schema ownership. Slice 5b and stage five are therefore not marked complete. A standalone login test is not a finished blog distribution build.

### Slice 5b: registration and password recovery

Completed on November 11, 2026. `Accounts/Registration` owns validation of registration values and the account write; approval and locale are explicit inputs to the build. `Accounts/Recovery` owns tokens and the transactional password change, and receives delivery from the caller. `Accounts/Usernames`, `Email`, and `Passwords` provide a single implementation of identifiers and password rules. Old Users methods delegate. Canonical authentication now enforces the same password length limit as the login form.

`Composition/BuiltInAccounts` wires in Settings, locale, URLs, and the existing email templates. Successful registration retains the same role, status, default preferences, welcome message, and subsequent login. The API preserves CAPTCHA, rate limits, CSRF, and shared errors. The domain does not activate delivery itself or acquire a second configuration or parallel implementation of these services.

A standalone test revealed a transitive dependency of `Support/Dates` on Settings. The service now uses a policy passed from `Core/Runtime/Context` or a pure configuration. `BuiltInApplication` preserves the existing Settings policy; the read is deferred. The dependency gate also protects this technical boundary.

`tests/domains/accounts/onboarding.php` passed 54 checks against the `users` and `password_reset_tokens` tables: shared validation, approval, role protection, password/token hashing, token exchange, expiration, replay, account bans, and rollback on SQL error. It demonstrates operation without Users, Settings, Mail, Site, Status, or Bots; a callback replaces delivery. It verifies the date policy and old adapters. Targeted checks also passed: 47 identity checks, 40 username checks, 38 registry checks, 19 minimal startup checks, 32 localization checks, PHPStan, and style.

The full `composer preflight` passed: 78 groups including 38 frontend scenarios, 5,349 API checks, standalone account tests (54 onboarding / 47 identity / 39 lifecycle), and 55 manifest pilot checks. Both signed packages passed (892 update / 864 install runtime files), along with update from 5.16.0, retries and recovery after interruption, exact rollback, the installation API (22 checks), and the MySQL installer (65 checks). Log: `.work/archive/storage-20261115/account-onboarding-preflight.log`. Memcached and the symlink fixture were skipped because of the same environment limitations as in the previous slices.

Comparison confirmed identical hashes for all 165 generated files and 193 inputs. The version, schema, and published migrations have not changed. The domain portion of registration and recovery is complete; HTTP/UI integration remains in Users.

Accounts does not yet have its own registered module, HTTP/UI sources, translation catalogs, or standalone installation schema. Profile management, separation of following and the public author, and the subsequent division of UI and data owners remain. Stage five therefore remains open.

### Slice 5b: changes to profile, email, and own password

Completed on November 11, 2026. `Accounts/Profile` owns permissions and normalization for profile writes, email preferences, and changing one's own password. It accepts a trusted identity as input and does not import Users, HTTP, Settings, or social domains. Supported locales are supplied by the build. Role, name, status, and other attributes are not taken from the payload during a profile update.

`Users/Actions` retains the HTTP input, existing errors, and public resources. The internal `Accounts/ValidationException` carries message keys; translation and the API envelope remain in the shared transport. The adapter changes the current request's locale only when editing one's own account. Permission and theme helper methods in Users delegate to the shared Accounts rules.

Changing one's own password in the domain requires the owner and the current password. A conditional SQL write compares the original hash and rejects stale data after a concurrent change. The administrative reset remains a separate, unchanged procedure. Avatar files, the social profile, and administrative roles and statuses are not moved.

`tests/domains/accounts/profile.php` passed 45 checks against the single `users` table: permissions, protection against forged fields, partial changes and null values, Unicode bio, locale, notifications, validation errors, SQL failures, and stale-password writes. It also verifies that the domain does not change the locale or load HTTP request/response/session, Users, or social services. The 54 registration/recovery checks, 47 identity checks, PHPStan, style, and dependency boundaries also passed.

The full `composer preflight` passed: 79 groups, including 38 frontend scenarios, 5,349 API checks, 45 profile checks, and previous account/pilot regressions. Both signed packages passed (894 update / 866 install runtime files), as did the update from 5.16.0, rerun and recovery after interruption, exact rollback, installation API (22 checks), and MySQL installer (65 checks). Log: `.work/archive/storage-20261115/account-profile-preflight.log`. Memcached and the symlink fixture were skipped due to the same environment limitations as in previous slices.

All 165 generated files and 193 inputs have the same hashes as the baseline. The schema, published migrations, and version remained unchanged. The profile changes service slice is complete; the retained HTTP/UI integration remains in Users.

Remaining work includes module ownership of the UI and translations, separation of social relationships and the public author, administrative management, and a separate installation schema. Stage five remains open.

### Slice 5b: administrative writes and preparation for UI separation

Completed on November 11, 2026. `Accounts/Administration` owns creation and modification of managed accounts, administrative password resets, roles and statuses, and protection of the oldest administrator. It accepts a trusted identity explicitly. Standalone writes do not require HTTP, Users, or social tables. Read models and resources remain in Users; this does not yet move the entire administration interface into the new module.

The retained avatar layer owns the lock, file backup, transaction, and restoration. A new optional callback calls `Administration::persist()` inside its transaction. Prepared data is restricted again and validated against the current locked account. The primary administrator's role and status cannot be changed even by a previously prepared payload. The original bot callbacks follow the same path as before. No second avatar storage implementation or outer transaction around the file replacement has been added.

`primaryId()` uses the existing `created_at, id` ordering; mutations always read the current database state. The old cached helper remains only for compatible rendering. Deactivation uses the current locked row. Deletion first locks the account and checks its protection within a transaction before the other lifecycle participants.

`tests/domains/accounts/administration.php` passed 52 checks: permissions, creation and reset, validation, allowed fields, missing transactions, SQL rollback, changes to the protected identity, and rejection of stale preparation. It demonstrates operation without Users, avatars, Settings, HTTP, or social services against a single accounts table. Previous lifecycle checks, PHPStan, style, and dependency boundaries also passed.

The full `composer preflight` passed: 80 groups, including 38 frontend scenarios, 5,349 API checks, and 52 administrative checks. Both signed packages passed (895 update / 867 install runtime files), as did the update from 5.16.0, rerun and recovery after interruption, exact rollback, installation API (22 checks), and MySQL installer (65 checks). Log: `.work/archive/storage-20261115/account-administration-preflight.log`. Memcached and the symlink fixture were skipped due to the same environment limitations as in previous slices.

After adding an API regression for a multibyte password and a parameterized error message, the API suite passed again: 5,356 checks. The first rerun exposed a timing error in the email limiter test: the test filled the `10:29` bucket, but the request had already consumed the new `10:30` bucket. The fixture now fills the observed window and the next two windows, preserving the limit check even at a minute boundary. The production limiter was unchanged. Final log: `.work/archive/storage-20261115/account-administration-api-final.log`. PHPStan, style, and the dependency gate also passed after the final changes. A failed Windows API fixture remained in ignored storage because of a reported SQLite file lock during cleanup; the final run passed.

The comparison confirmed identical hashes for all 165 generated files and 193 inputs. The version, schema, and published migrations did not change. The administrative service slice is complete; moving the UI and giving it separate module ownership is next.

#### Findings and order of the UI move

The current sources were reviewed before the move:

| Source | Current mix | Next slice |
| --- | --- | --- |
| `assets/modules/users/index.js` | Menu, controller, avatar, email checks, and account list registration in one entry point. | Separate the account entry point from the social one; retain a single loader registration and the hydration lifecycle. |
| `assets/modules/users/public.js` | Imports the entire account entry point and adds following/init. | Separate social registration without taking over account initialization. |
| `assets/modules/users/components.json` | Eight definitions: seven account/admin/avatar definitions and `users/following-profile`. | Split ownership while preserving public component IDs and all callers. |
| `App/Users/templates` and Pages | Login, registration, recovery, logout, and a follow button; the author page composes Status and following. | Separate account pages from the public author. |
| `App/Users/lang` | Twelve catalogs jointly own the `auth`, `account`, and `users` namespaces. | Move account text while preserving parity across all languages, client declarations, and plurals. |
| Avatar services and `Users/Resource` | General identity/avatar and the public author under one owner. | First separate shared account resources and avatar services from the social resource; do not return internal rows directly. |
| `Users/Login` | Safe handling of the return URL, but the default user landing points to the author. | Preserve sanitization of next and explicitly pass the product policy for the landing page. |

Before the physical move, prepare the separation of controllers and resources and avatar ownership. Then introduce an explicit Accounts module and move routes, API/read models, translations, templates, and asset declarations together. Users will retain social functions; do not introduce an inactive copy of the same UI or a second set of JSON endpoints. Preserve API URLs, component IDs, the modal/popover contract, and the CSS cascade. A standalone accounts build must pass real HTTP and build checks without following, Status, and Bots. The distribution schema and product builds remain for later slices.

### Slice 5b: account resources and avatar services

Completed on November 11, 2026. `Accounts/Resource` owns identity, profile data, options, the authentication payload, and the shared list formatter. It does not invent an author URL for the profile: `Users/Resource` supplies it and delegates shared serialization. The authentication resource receives the transport policy as input; sanitization of next and the social landing remain explicit responsibilities of the current integration. Private DB rows must not be passed directly to the client; the list formatter accepts already serialized items. Existing responses and API URLs remain compatible.

`Accounts/GeneratedAvatar`, `Avatar`, and `Avatars` own generation, options, URLs, upload, deletion, and file transactions. `AvatarHttp` does not import Site; the current route supplies the original 404 renderer. The old Users PHP classes are thin adapters. The sole JSON options source moved to Accounts together with the frontend fixture reader and API reference. The original path was added to the cumulative deletion manifest; migrations and user media were unchanged.

Member upload exposed a hidden dependency of the limiter on Moderation for calculating the time bucket. `Security/RateLimiter` now owns the single calculation; the old Moderation method delegates to it. Rules, SQL, windows, and limits remained the same. The dependency gate prohibits reverse imports of social domains from the technical limiter.

`tests/domains/accounts/avatars.php` passed 44 checks in a copy without the entire `App/Users`. It verifies resource privacy, an explicit public URL, options, deterministic SVG, 304/cache/session behavior, lookup, real multipart upload, CSRF, the member limiter, SQL failure with file restoration, and subsequent deletion. The upload did not load Users, Status, Bots, Moderation, Settings, or Site. Lifecycle checks, PHPStan, style, and the dependency gate also passed.

A source comparison confirmed an exact match of the generator except for the namespace, and identical JSON options values. All 165 generated files and 193 inputs have hashes matching the baseline.

The first full run exposed a test that called the private `resizeSquare` in the original Users class through reflection. The reference was updated to the actual Accounts owner; the raster and transparency checks themselves were unchanged and passed 50 checks. First-run log: `.work/archive/storage-20261115/account-avatars-preflight.log`.

The subsequent full `composer preflight` passed in a single run: 81 groups, including 38 frontend scenarios, 5,356 API checks, and 44 standalone avatar checks. The signed packages passed (900 update / 872 install runtime files), as did the update from 5.16.0, rerun and recovery after interruption, exact rollback, installation API (22 checks), and MySQL installer (65 checks). Log: `.work/archive/storage-20261115/account-avatars-preflight-final.log`. Memcached and the symlink fixture remained skipped due to local environment limitations. The schema, published migrations, and version remained unchanged.

Users currently registers avatar routes, maintenance and lifecycle with stable IDs. The physical separation of UI/assets, translations and read models, and an explicit Accounts module with its own schema, remain outstanding. A standalone service test is not a finished distribution build; the fifth stage remains open.

### Complete stage A — standalone Accounts module

Completed and verified on November 11, 2026.

- `tinycat.accounts` is an explicit module with a technical dependency on Security. It owns the API, pages, read models, components, client module, styles, 12 language catalogs, avatar routes and maintenance. Existing URLs, component identifiers and registration IDs have been preserved.
- Users registers the public author, following and feed; its old account PHP entry points delegate to Accounts. The social frontend is not loaded in the admin area.
- `Accounts/Integration` supplies the product policy; `Composition/BuiltInAccounts` owns the stock wiring. The standalone build does not create social URLs and uses shared components and a minimal shell. Recovery requires an explicit delivery callback. Captcha and assets have no direct dependency on Settings.
- `Accounts/Schema` owns the fresh DDL for accounts and reset tokens, and `Security/Schema` owns the limiter. The stock installer delegates to the same schema. MySQL DDL preserves the original definitions; published migrations have not changed.
- Registries and lifecycle collect providers from the supplied build, without reloading the default module list. Search owns its challenge route.
- The `tests/domains/accounts/module.php` integration test passed 385 checks in a copy without the Users, Status and Bots sources. It verifies the actual build, asset delivery, HTML, login, registration, recovery, administration, permissions, CSRF, protection of the primary administrator, and deletion of an account and its recovery records.
- The targeted frontend suite passed, including native regressions. The cascade retained 759 rules; all asset limits passed without changing the budgets. All server-side translation outputs (13 files), scopes and metadata for 12 languages also remained identical to the original baseline. Client bundles change intentionally to reflect the new source split.

Stage A is not a standalone package release. Publishing and the blog build belong to B/C, and the unified distribution installation/upgrade lifecycle belongs to D. The version remains 5.22.2; neither a commit nor a release is performed automatically in this stage.

Final verification:

- The first preflight was stopped by the CSS scopes test, which still expected the old avatar-upload and user-menu paths in Users. The expectation was moved to Accounts; neither the production styles nor the check's contract was weakened as a result. Log: `.work/archive/storage-20261115/accounts-module-stage-preflight.log`.
- The subsequent `composer preflight` passed in full: 82 groups, all 38 frontend scenarios, 5,356 API checks, query budgets, both signed packages (919 update / 891 install runtime files), update from 5.16.0, repeated runs, recovery after interruption, exact rollback, installation API (22) and MySQL installer (65). Log: `.work/archive/storage-20261115/accounts-module-stage-preflight-final.log`.
- The Memcached integration was skipped because the local server was unavailable; the symlink fixture was skipped because a symlink could not be created on this Windows system.
- An additional build of the technical UI alone exposed inherited translation dependencies: Support now owns `auth.forbidden` and `auth.login_required`, and Security owns `auth.invalid_captcha`. The UI itself declares `common.save`. Texts, identifiers and scopes remained unchanged; all 165 generated outputs were verified to match the state of the full preflight exactly.
- The expanded Accounts test passed 395 checks, including builds of the technical UI without Accounts, both with and without Security selected. After this change, PHPStan and the test's style and syntax checks also passed; the translation catalogs validate for all 12 languages. The change in ownership of identical texts did not require rerunning the full browser and update suite.


### Complete stage B — Publishing and social boundaries

Completed and verified on November 11, 2026.

- The explicit `tinycat.publishing` module owns seven content tables, the fresh schema, text preparation and the sole implementation of post creation, updates, deletion, visibility, cursors, generic reads, tags, links, metadata, media and catalogs. The existing social API and UI remain part of the Status product; no second REST writer or implicitly activated product endpoints are introduced.
- The dependency order is Security, Accounts, Publishing, Users and Status. Notifications requires Status; Bots requires Publishing and Status. These declarations are explicit and acyclic. The old Status service names share implementation and cache through compatible subclasses. User media retains its original paths.
- Status owns the author's social page and statistics and supplies them through `Users/Integration`. Delivery is optional through `Status/NotificationHooks`; failure of the related cleanup rolls back the shared transaction. `Composition/BuiltInPublishing` supplies publishing policies based on the catalog actually selected.
- The stock installer delegates to the Publishing/Status/Users schemas. The exact MySQL definitions of all 11 moved tables were compared with the published state; published migrations remained untouched. SQLite schemas use integration scenarios with real foreign keys, indexes and transactions.
- A physically isolated Publishing test verifies creation, reads, filters, stable pagination, edits, rejections, external transactions, SQL and file rollback, account deletion, and a build without eight product domains. A separate social scenario verifies relationships, projections and optional notifications without their tables.
- The targeted original API contracts (5,356), query budgets, write-path tests (211), Accounts (395), public routes, and link and thumbnail editing tools passed. Fixtures using only autoload now supply the stock policy explicitly.
- The blog product, long-form article model and distribution lifecycle are not implemented in this stage; they follow in C/D. The version remains 5.22.2.

Final verification of stage B:

- The full `composer preflight` passed: 84 groups, 38 frontend scenarios, 5,356 API checks, query budgets, both signed packages (959 update / 931 install runtime files), update from 5.16.0, repeated runs, recovery after interruption, exact rollback, installation API (22) and MySQL installer (65). Log: `.work/archive/storage-20261115/publishing-stage-preflight.log`.
- The factory for the compatible `Status/PostCreation` preserves both the original draft type and the new Publishing contract; a new regression test among the 211 write-path checks protects this behavior. After the factory was refined, PHPStan and targeted lint passed again.
- Standalone Publishing passed 351 checks and social data passed 332 checks. The original server-side catalogs (13 outputs), scopes and locale metadata remained an exact match for the original baseline.
- After the full run, validation of required Bots/Notifications dependencies was added. Rejection of an incomplete build was verified by 79 catalog checks. The registries (38 + 19), account lifecycle (39), social scenario (332), PHPStan, style, dependency gate, and build snapshot/publication preparation (28) passed again. All 165 generated outputs remained byte-for-byte identical to the state of the full preflight; the full browser and update suite was not rerun for the metadata changes.
- The Memcached integration and symlink fixture remained skipped because the local server was unavailable and this Windows system has limitations. Published migrations did not change.

Separate stages C and D follow stage B; the current result of C is below.

### Complete stage C — blog build

Completed and verified on November 11, 2026. The preflight scope was completed with targeted reruns of failed tests and subsequent groups; it was not one uninterrupted green command run.

- `App/assemblies/blog.php` explicitly selects Security, Accounts, Publishing and Blog. `BlogApplication` does not include the social Site, Settings or their policy. The root HTTP entry point branches according to the same catalog as the build. The default social selection remains preserved.
- `Blog/Articles` owns the title and long plain UTF-8 text in one table; shared Publishing owns publication and preview. Both creation and editing are atomic; a specialization failure rolls back the publishing write. A foreign key ensures cleanup when a publication or account is deleted. Article text is rendered escaped.
- The public archive/detail and private archive/editor use shared visibility and a date/ID cursor. The listing loads only previews; the detail loads the long text. The editor requires an administrator and CSRF, and preserves the draft during validation. The canonical JSON API does not transport HTML; the shared HTTP transport owns the envelope, authorization and CSRF. `Http/Web` shares security headers with the supplied policy.
- A fresh installation creates exactly 13 tables, including module metadata, and rejects a non-empty DB. Blog uses the existing ProvidesSchema/ModuleSchemas; bootstrap performs no DDL. Verification covers repeated upgrades, checksums and an actual migration from the state before the first DDL. Historical global migrations are unchanged.
- Blog owns all 12 language catalogs and its own CSS manifest. The asset report checks reachability within the selected modules so that it does not mark sources from another explicit product as unreachable active assets. The social build's budgets are unchanged.
- A physically isolated test copies sources without eight social product domains. It verifies the actual `index.php`, writes, rollback, hidden/future/ban visibility, API, editor, HEAD, CSRF, locale, asset delivery and that absent classes are not loaded. The MySQL test uses only a randomly named test DB.
- The [guide](https://github.com/hybernia1/TinyCat/blob/fe85392a61fa998f1efcbe7b7c397a1e61dd540f/docs/development/blog-assembly.md) describes the development installation and its limitations. Account email delivery requires an explicit provider; no second Mail adapter dependent on the social product is introduced. The installation wizard and distribution variants belong to D.
- The Blog package build is explicitly blocked until the product lifecycle is implemented. Switching products on an existing social DB is not a supported conversion. The version remains 5.22.2; neither a commit nor a release is performed automatically.

Final verification of stage C:

- Composer metadata/advisories, style (555 files), PHP 8.4 syntax (556 files), PHPStan level 8, all 12 translation catalogs and repository security passed. After the final navigation changes, PHPStan and style passed again; after the test fixes, their syntax and style checks also passed.
- The verified scope covers all 86 test groups, 38 frontend scenarios, 5,356 HTTP API checks, Accounts 395, Publishing 351, Blog 380, Blog MySQL 8, and social boundary 332. Hot-read budgets remained `feed=3/4`, `status=6/7`, `json-feed=3/4`, `json-status=7/7`, `tag=4/5`, `author=6/17`, `search=3/8`; the budgets were not increased.
- The first preflight was stopped by an old test that expected all module directories in the default catalog. The expectation now explicitly lists the original social owners and checks the inactive Blog. All 53 source checks passed, including output parity after selection changes. Log: `.work/archive/storage-20261115/blog-stage-preflight-initial.log`.
- The next run passed the browser, domain, Blog, API, and query budget checks, but was stopped by a time-sensitive cache test. It allowed I/O only within a one-second window. The test now moves mtime into a stale/expired state with a margin; it still distinguishes fresh, permitted stale, and expired values. The production cache was not changed. All 6 checks passed separately. Main run log: `.work/archive/storage-20261115/blog-stage-preflight.log`.
- The remaining 31 groups were run separately without repeating the browser and API checks. Signed artifacts (985 update / 957 install runtime files), build preparation (28), updater (13), update from 5.16.0, retry, interruption, exact rollback, and fresh artifact passed. Log: `.work/archive/storage-20261115/blog-stage-preflight-tail.log`. This continuation run was also stopped by an installation API timeout, so the final two groups have separate results below.
- Installation repeatedly exceeded the 30-second HTTP limit while creating tables. Temporary diagnostics confirmed a timeout after 30.15 seconds while the server request was still running, with no error recorded; the first HTML took 23 seconds. Only the schema creation functional test now waits 120 seconds; other requests remain at 30 seconds. Neither production installer code nor performance limits were changed. All 22 installation API checks passed; measured creation took 24.88 seconds and the retry took 3.68 seconds. The temporary diagnostics were removed from the source. Log: `.work/archive/storage-20261115/blog-stage-installation-api-final.log`.
- The final MySQL installer passed 65 checks, including deterministic import and its retry. Log: `.work/archive/storage-20261115/blog-stage-mysql-installer.log`.
- The Memcached integration was skipped because the local server was unavailable, and the symlink fixture was skipped because a symlink could not be created on this Windows system. `git diff --check` passed; published global migrations and version 5.22.2 remained unchanged. No commit or release was created.

The next stage D must address product identity for packages, selective packaging by owner, active/installed modules, supported composition changes, installation, migrations, signatures, and recovery. Today's stock package still contains the supplied sources of inactive built-in modules; it is not a selective Blog distribution.

### Complete stage D — distribution and lifecycle

Completed and verified on November 11, 2026. Verification covers the full preflight scope, with a targeted rerun of the fixed group and completion of the remaining groups; it was not one uninterrupted green command.

- `Composition/Distribution` declares the signed product, available, required, and default active modules, dependencies, and immutable migration plans. The builder packages only the sources of available owners; Blog has no social sources or global migrations. Manifest modules have the private root `App/Modules/`.
- `Deployment` separates the active and installed selections. `Lifecycle` validates dependencies and sources before writing, and installs and updates explicitly. Deactivation preserves data; cleanup of a deleted account also involves their inactive owners, while routes and regular jobs remain disabled.
- Accounts, Publishing, and Security have their own versioned baselines for new products. Published global migrations for the social product do not change. Module packages require at least `6.0.0-dev.1`; the standard social update still accepts 5.16.0. The current sources are a development version, not a published release.
- The production `App/Console.php` provides installation, activation, upgrade, jobs, signed update, and rollback. It accepts the administrator password only through protected standard input via the shared Accounts writer. A private rescue launcher allows the managed CLI entry point itself to be replaced on Windows.
- The shared engine is in `Support/Updates`; legacy Updates entry points delegate to it. A lock, maintenance mode, and journal protect operations and recovery. `Database/Snapshots` owns DB snapshots; recovery checks checksums and the target DB, restores files, schema, data, and the exact bytes of local activation, and removes introduced objects. An old loaded PHP provider class does not affect the signed migration plan.
- Compiled assets and translations have a fingerprint of the active selection and a source fallback. The minimal compiled translation runtime needs neither the source catalog nor a DB. `GenericApplication` provides the shared non-social HTTP policy.
- The [guide](../operations/module-deployment.md) describes operational procedures and limitations, including transactional MySQL tables, external writers, and offline recovery of SQLite virtual tables. Product conversion and destructive uninstallation are not included.

Final verification:

- Composer metadata and advisories, style (578 PHP files), PHP 8.4 lint (579 files), PHPStan level 8, 12 translation catalogs, and repository security passed. After the compiled runtime fix, style and PHPStan passed again; the last changed PHP inputs passed targeted linting.
- All 88 explicit groups in the main runner and all 38 frontend scenarios are covered. Separate Accounts (397), Publishing (353), Blog (382), Blog MySQL (8), social boundary (332), API (5,356), and original updater (13) checks passed. Hot-read budgets did not change: `feed=3/4`, `status=6/7`, `json-feed=3/4`, `json-status=7/7`, `tag=4/5`, `author=6/17`, `search=3/8`.
- The new signed distribution matrix passed 52 checks: fresh Blog, dependencies, activation/deactivation, HTTP routes, translations and fallback assets, jobs, account cleanup through inactive owners, inactive module update, migrations with an old provider in memory, rejection of a different product, faulty migrations, rescue update on Windows, interruption, rollback, corrupted backup, and changed DB target. SQLite and MySQL snapshots passed 16 checks covering binary values, Unicode, bits, generated columns, views, compound triggers, removal of new tables, and repeated recovery.
- Social signed artifacts passed inventory checks (980 update / 952 install runtime files) and build preparation (28). Update from 5.16.0, retry, interruption, and exact rollback passed, as did the installation API (22) and restart-safe MySQL installer (65). They use only their own copies and temporary databases.
- The first preflight revealed an incorrect test template extension; it is now `.php.tpl`. The next run was stopped by a new dependency of compiled translations on the source catalog. The fix preserves a standalone compiled runtime and rejection of catalogs for a different active selection; the group passed 161 checks in `.work/archive/storage-20261115/modules-stage-compiled-translations.log`.
- Successful browser/API scenarios were not repeated unnecessarily. The main run is in `.work/archive/storage-20261115/modules-stage-preflight.log`; the subsequent 61 groups completed successfully in `.work/archive/storage-20261115/modules-stage-preflight-tail.log`. The separate original distribution matrix is in `.work/archive/storage-20261115/modules-stage-lifecycle.log`; the final 52 checks are part of the continuation log.
- The unavailable local Memcached and the symlink fixture on this Windows system remained skipped. `git diff --check` passed, and published global migrations remained unchanged. The runtime is `6.0.0-dev.1`, and the latest published release is 5.22.2; no commit or public release was created.
