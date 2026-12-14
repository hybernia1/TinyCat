# TinyCat 6.0.0 — modularity audit and transition proposal

English translation of the [archived original](./modularity-6.0.0.md). This document describes the state at the time, not current operating instructions.

Date: November 1, 2026. Status: open proposal for a decision before implementing 6.0.0.

The [modular platform proposal](modular-platform.en.md) of November 11, 2026 builds on the goal of TinyCat as a foundation for blogs, shops, and social websites. It clarifies the core boundary, compositions, module format, and registration. This document remains a historical audit and a reference for transactions and migration compatibility; its product limitations are not the target scope of the new proposal.

The inventory captures the 5.16.1 baseline, not current file and dependency counts. Recheck the findings against the current code before implementation. Links to moved files were updated during the documentation cleanup; the measured values remain unchanged.

The audit covers the current 5.16.1 worktree, including moderation work in progress and the new post status. It does not assess only the latest commit. The starting Git HEAD is `dccaa09a54f415ec1cdacb65fa3c7b4b36751870`; the fingerprint of the analyzed PHP sources, table ownership, and measured dependencies are in the [inventory](modularity-6.0.0-inventory.json).

This step does not change the runtime, database, installation, or version number.

## 1. Conclusion

TinyCat has a working modular monolith foundation, but module boundaries are not yet a complete contract. Route ownership and table names are divided among modules; installation, seeding, parts of maintenance, integration writes, and some presentation configuration remain centralized or access another domain's internal data.

Moving `CREATE TABLE` from the installer into several files would solve only one part of the problem. For 6.0.0, schema ownership, public module interfaces, application composition, and the rules that enforce these boundaries need to be updated together.

Recommended target: **one application, one database, and one deployment; modules with explicit dependencies and their own schema, use cases, and public interface**. This does not require a new framework, microservices, or reinstating the plugin system.

## 2. What already works and should remain

- [App/modules.php](../../App/modules.php) contains an explicit list of modules. The [bootstrap](../../App/Core/Runtime/Application.php) composes their registrations instead of using a single list of all application routes in the transport layer.
- Modules own `Api`, `Pages`, and most presentation resources. The shared `Http/Api` transport, JSON envelope, validation, and CSRF are suitable building blocks.
- `StorageModule::tables()` already gives tables a declared owner.
- `Status/PostCreation` provides a single shared path for creating posts, which the import also uses. This invariant must not be lost during modularization.
- PHP and the client share component definitions; module asset manifests, consistent modals and forms, and lifecycle management are in place.
- Tests cover behavior, SQL limits, MySQL, signed packages, installation, updates, and rollback. These guarantees are more important than cosmetic file splitting or a change in the number of interfaces.

## 3. Inventory and what the numbers mean

| Indicator | Current state |
| --- | --- |
| Registered backend modules | 13 |
| PHP files under `App/` | 236 |
| Tables created by the installer | 22 |
| Tables declared through `StorageModule` | 21, each owned by exactly one module |
| System table outside these declarations | `schema_migrations` |
| Migration files in the root `migrations/` | 26 |
| Unique PHP file → foreign class/namespace references | 964 |
| File/foreign table pairs with a detected write | 13 |

`schema_migrations` is a legitimate system table; the 22/21 difference alone is not evidence of a missing business table. However, it needs an explicit system owner in the new schema catalog.

Writes are detected from literal SQL names and `Connection::insert/update/delete`. The number 13 does not represent the total number of SQL statements: multiple writes to the same table in one file form one pair. Dynamic SQL, column ownership, and FK cascades must be assessed manually. Reading another module's table is not automatically an architectural error.

The aggregated namespace graph contains one strongly connected group of 16 areas: `Bots`, `Database`, `Health`, `Http`, `Mail`, `Moderation`, `Notifications`, `Scheduler`, `Search`, `Security`, `Settings`, `Site`, `Status`, `Support`, `Updates`, `Users`. This demonstrates structural coupling between packages, not infinite runtime recursion. The broad `Support` and `Http` packages also aggregate different roles.

## 4. Specific findings

The priorities here indicate the order of architectural work for 6.0.0, not a list of current security vulnerabilities.

| ID | Priority | Documented problem | What needs to change |
| --- | --- | --- | --- |
| M01 | P1 | Installer::create_tables (`../../App/Installation/Installer.php#L97`) contains the DDL for all 22 tables; default_settings (`../../App/Installation/Installer.php#L441`) knows about settings from other domains, and `create_admin_account` creates users directly. `StorageModule` declares only names. | Each module owns its current schema and its defaults. Installation coordinates schema providers and invokes account bootstrapping through Users. |
| M02 | P1 | Module (`../../App/Module.php`) and StorageModule (`../../App/StorageModule.php`) are the only PHP interfaces. The contract does not include stable IDs, dependencies, exported services, or installation capabilities. | Introduce a lightweight module catalog and separate provider capabilities. Distinguish public domain contracts from internal classes. |
| M03 | P1 | Moderation/Reports (`../../App/Moderation/Reports.php#L19`) writes to `content`; Status/Actions (`../../App/Status/Actions.php#L281`) creates `content_reports`; Status/Posts (`../../App/Status/Posts.php#L232`) removes them during deletion. | Moderation owns reporting; a public Status operation changes visibility. A shared use case preserves the transaction and lock order. |
| M04 | P1 | Bots/Actions (`../../App/Bots/Actions.php#L23`) creates a `users` row, while Users/Accounts (`../../App/Users/Accounts.php#L18`) disables `bot_sources`. Account deletion also knows about Status tables and files. | Users creates accounts; an application workflow coordinates account changes with contributions from Bots and Status. The data owner provides the required operation. |
| M05 | P1 | Scheduler/Tasks (`../../App/Scheduler/Tasks.php#L11`) knows about the specific `feeds`, `cleanup`, and `site-health` tasks and their parameter validation. Cleanup (`../../App/Scheduler/Cleanup.php#L24`) contains a list of other modules' maintenance operations and their SQL. Health/Checks (`../../App/Health/Checks.php#L69`) knows about `bot_sources` and task names. | Scheduler owns execution, locks, scheduling, and history; modules provide tasks, validators, retention policies, and health probes. |
| M06 | P1 | Cache (`../../App/Support/Cache.php#L676`) and Localization (`../../App/Support/Localization.php#L35`) read `Settings/Store`; Store itself uses cache. Bootstrap uses this facade before module registration. | Separate pure pre-DB configuration from application settings. Pass configuration explicitly to the cache and translator during composition. An allowlist and guards currently mitigate the runtime cycle; the bootstrap call alone does not prove that settings are loaded from the DB. |
| M07 | P1 | Moderation/Reports (`../../App/Moderation/Reports.php#L30`) handles HTTP errors, current authentication, the transaction, and writes to other modules' data in one place. Delivery::create (`../../App/Notifications/Delivery.php#L89`) can send an email while the caller's transaction is still open. | Keep HTTP and session handling in the adapter. The use case accepts the actor and input explicitly and returns a result or typed error. Perform external effects after commit, or use an outbox. |
| M08 | P2 | Site/Navigation (`../../App/Site/Navigation.php#L10`) knows about specific modules; Support/AdminSorting (`../../App/Support/AdminSorting.php#L10`) owns their SQL aliases, endpoints, and targets. Settings/Store (`../../App/Settings/Store.php#L205`) contains a global list of domain keys. | The owner contributes navigation, sort definitions, settings, and their sensitivity. Shared services only validate and compose them. |
| M09 | P2 | The backend uses an explicit `App/modules.php`, but assets (`../../App/Support/ClientAssets.php#L91`), components (`../../App/Support/Components.php#L19`), and translations (`../../App/Support/TranslationSources.php#L32`) discover other directories using glob. Bots/controller (`../../assets/modules/bots/controller.js`) relies on `T.status.modal` without declaring it as a public frontend contract. | A single catalog selects both the backend and the corresponding assets and catalogs. Declare dependencies and public client APIs, and preserve the existing build and lifecycle. |
| M10 | P1 | Updater (`../../App/Updates/Manager.php#L407`) accepts migrations only from `migrations/`; the [builder](../../tools/release/build-update.php#L182) shares this assumption. Moving migrations into modules is not an isolated folder change. | Separate module ownership from the distribution format. Preserve historical IDs and checksums, and prepare a compatible transition from 5.x. |
| M11 | P1 | The [boundary test](../../tests/quality/module-boundaries.php) and [dependency test](../../tests/quality/dependencies.php) pass, but they do not require an acyclic module contract or generally enforce restrictions on foreign DML, column ownership, or declared dependencies. | Turn architectural rules into positive and negative tests before major moves begin. |

Neither high fan-out in Site/Search nor an SQL JOIN across multiple owners is an error in itself. The problem is an unnamed contract and the ability to change another module's internal data without following its rules. Read models and aggregations need different rules from writes.

A simplified illustration of the current dependencies:

```mermaid
flowchart LR
    Moderation -->|SQL content| Status
    Status -->|SQL content_reports| Moderation
    Bots -->|SQL users| Users
    Users -->|SQL bot_sources| Bots
    Settings -->|cache| Support
    Support -->|cache and locale settings| Settings
    Scheduler -->|specific tasks and maintenance| Bots
    Scheduler --> Health
    Health -->|task history| Scheduler
```

An arrow indicates knowledge of or access to the other area's data; it does not necessarily mean a call to its API.

## 5. Target boundaries for 6.0.0

### Module

A module owns its schema, migrations, defaults, and business operations. It exposes a small, explicit set of commands and queries; other classes are internal. PHP namespaces alone do not enforce this privacy—tests must enforce it.

The catalog uses stable IDs, such as `users`, `status`, and `moderation`, and keeps each ID separate from the PHP class name and physical file location. It declares actual dependencies on contracts, not arbitrary access to other namespaces.

Not every module needs to implement eight empty methods. A small module description and optional providers are more suitable: schema, migrations, routes, settings, tasks, navigation, assets/translations, and health checks. A provider must not execute SQL or HTTP requests, write files, or read the session merely by having its definition loaded.

### Application composition and platform

The composition root may know about all selected modules—that is its job. It should wire them together and validate missing dependencies, duplicates, and initialization order; it should not take over their SQL or decision rules. The catalog must not become a new `Core` with instructions such as “if Bots, perform this specific operation.”

The platform provides transport, DB/transactions, storage, cache, clocks, and basic validation. It does not read domain settings directly or know about a post provider or a specific scheduler token. Today, for example, `Http/Web` calls `Status/Providers` and middleware knows about `Scheduler/Tokens`; such policies should be supplied through registration or an adapter.

Essential service inputs, such as the actor and configuration, should be explicit. There is no need to mechanically convert every helper from a static method or introduce a general service locator or an external DI container. A good starting point is the actual boundaries and services that currently hide session access, DB access, and side effects.

### Data ownership and shared transactions

Default rule: a module writes to its own tables; another domain uses its public operation. For example, Moderation evaluates a report but asks Status to change visibility, rather than using `Connection::update('content', ...)`.

A single database allows these operations to remain in one transaction. Hiding a post, resolving reports, and restricting an account must not be split into independent asynchronous events. Lock order and command retries are part of the contract.

A post-commit phase is appropriate for email, files, and other irreversible effects; use a transactional outbox where reliable delivery and retries are required. Do not introduce an event bus for every ordinary method call.

Cross-module FK cascades may remain if they are an explicit part of the integration contract. They do not by themselves handle deletion of files, cache entries, and other related resources. Account deletion therefore needs a coordinated plan among participants, rather than Users maintaining a manual list of every other module's tables and media.

Field ownership must be decided separately, for example for `users.muted_*`. Merely moving SQL into an arbitrary repository will not resolve the ownership cycle. A reasonable first step is for Users to own account state and Moderation to own the restriction rule, communicating through an explicit contract. Splitting the table is a further data decision, not an automatic requirement of modularity.

### Reading and performance

The Site dashboard and Search may need data from multiple modules. Use bulk read contracts or dedicated read models with explicitly permitted dependencies. Well-justified read-only JOINs may remain; do not replace them with N+1 calls, internal HTTP, or a global repository for arbitrary tables.

Post visibility should have one owner. Today's repeated SQL conditions in Status, Search, Site, Users, and Notifications are an example of a read contract that must be named and tested. Selecting IDs before loading details, exact counts, ordering, and applying filters before the limit remain mandatory under the [query selection standard](../contracts/query-selection-standard.md).

### Frontend

Preserve components, shared UI services, and their `hydrate`/`dispose`. Add declared dependencies and public APIs for the Status editor and preview in place of the implicit assumption that “some other manifest has already loaded `T.status`.”

Backend module selection and asset builds should use the same catalog. Physical JSON/CSS/JS files may remain where they are for now. A glob may be used to read sources within a selected module, but must not independently decide which application features are enabled.

The existing bundler orders imports and combines them into shared scripts; true ESM exports cannot be added without changing this contract. Modularity alone is not a reason to introduce a Vite/Node build or change the limit of four scripts and one stylesheet.

## 6. What installation should look like

1. Load a clean base configuration and an explicit module catalog without DB/session.
2. Validate dependencies and unique schema owners, and calculate the installation order.
3. Create the platform's system schema, including migration tracking.
4. Invoke the current schema of each selected module; for example, Users before Status, and both domains before Moderation/Bots integration FKs.
5. Have the owners register their defaults and create the first account through the Users installation contract.
6. Record a consistent migration state and verify that the declared schemas are ready.

The installation UI only guides the user and presents the overall result. It does not need to derive translations of table descriptions from a global `install.purpose_<table>` convention; the owner supplies its schema metadata.

The current schema for a fresh install and historical upgrades are distinct artifacts of the same owner. Their equality should be checked automatically by comparing normalized columns, indexes, FKs, and defaults, rather than maintained manually without verification.

## 7. Recommended order of work

| Stage | Content | Completion condition |
| --- | --- | --- |
| 0 — baseline | Separate and record the 5.16.x work in progress, ownership, and public integration scenarios. | A reproducible baseline for behavior, schema, API, assets, and performance; no lost work in progress. |
| 1 — rules and catalog | An ADR on boundaries, lightweight module definitions, stable IDs, dependencies, and system providers. | Duplicate IDs or tables, missing dependencies, and disallowed cycles each have a negative test that actually fails. |
| 2 — startup and installation | Separate platform/config/cache; module schemas and seeds; a thin installer. | Loading the catalog and registrations before the DB check does not execute domain SQL; fresh install and upgrade produce the same schema. |
| 3 — Moderation vertical pilot | Moderation owns reporting; Status owns visibility; Users owns account restrictions; explicit notifications. | No direct DML into each other's tables, shared transactions preserved, and all new reporting/hidden rules retained. |
| 4 — further integrations | Users ↔ Bots, account/post deletion, scheduler registries, retention, health, settings, and navigation. | Adding a task or domain setting does not require editing a central list of other modules' functions. |
| 5 — reading and frontend | Named read contracts/projections, public client APIs, and assets from the catalog. | No implicit dependencies between client modules; no increase in N+1 queries and no leakage of hidden content. |
| 6 — release 6.0.0 | Compatible migration exports, signatures, and installation and update/rollback matrices. | Demonstrated upgrade from a supported 5.x version, interruption/retry, rollback, and fresh install; only then change the version and release. |

Make changes in vertical functional slices with temporary narrow adapters. Moving all files first and fixing behavior afterward would create a large, hard-to-review diff and a risk to the updater.

`requires` cannot be generated blindly from the current import graph: it already contains cycles. The new graph of contracts and installation dependencies needs its own design. Temporary legacy adapters need a specific, shrinking list of permitted exceptions; new code must not add further writes to other modules' tables or internal imports. This allows the new rules to be enabled gradually without pretending that the entire old tree already satisfies them.

## 8. Migration transition from 5.x

The existing updater checks `migrations/*.php` paths, the file hash, and the ID derived from the filename. Historical files must therefore not be renamed or modified merely to match the new structure. Their applied checksums remain valid.

The preferred compatible approach for the first 6.0.0 release: the new module owns the source and metadata of its migration, but the builder exports it as a signed artifact to the existing root `migrations/` with a globally unique ID. The migration callback must be able to work with the supplied PDO without starting the new application kernel. The resulting file and checksum must be stable, and its location must not change the behavior of relative paths. This requires a separate test of the builder and the old updater. The export is a generated distribution artifact, not a second manually maintained migration source. The fresh-install package must evaluate the new module migration sources against the catalog; merely excluding the root `migrations/` folder, as today, will no longer be sufficient.

An alternative is a separate transitional updater version. Make the choice before moving files; do not ship a direct update with module paths that the installed 5.x updater will reject. The minimum supported 5.x version cannot be changed merely for the convenience of the refactor without a documented update path.

## 9. What the 6.0.0 tests must enforce

- Module catalog: stable IDs, dependencies, and exports; detection of duplicates and disallowed cycles. Orchestration may depend on multiple contracts, but this must not create a hidden cycle between implementations.
- The platform must not import a specific business module. Shared domain values must have a narrow, named location; `Support` must not be an exception for everything.
- Writes to another module's tables from outside the owner fail. Dynamic SQL has a traceable owner repository; negative fixtures exist for fully qualified calls and SQL text, not just filename checks.
- A cross-module import is permitted only into a public contract or an explicitly declared read integration. HTTP, session, translation, and redirection do not belong in a business operation.
- Adding a test module with a schema and a task works without changing Installation, Scheduler, or central navigation. This fixture does not claim that Users can be disabled at will in the real product.
- Fresh schema = supported upgrade; preservation of data, reports, and media; correct FKs, IDs, and checksums. Failure before or after commit does not trigger premature email or irreversible file cleanup.
- Preserve API and frontend contracts, access permissions, query budgets, asset limits, and behavior when installation or an update is interrupted.

In this audit, the existing checks `php tests/quality/module-boundaries.php` (806 checks) and `php tests/quality/dependencies.php` (1,132 recorded edges) passed again. Their green result does not confirm the new rules proposed above—they do not yet cover those rules. The full preflight was not rerun; no runtime change was made.

## 10. Decisions before the first implementation stage

1. Confirm the modular monolith goal and which modules form the mandatory product foundation. The ability to disable modules and a plugin store are not automatic parts of this proposal.
2. Confirm ownership of account/restrictions, post/visibility, reporting, and deletion workflows. Define small public interfaces for actual integrations.
3. Choose migration distribution compatibility for 5.x → 6.0.0 and preserve signatures, checksums, backups, and rollback.
4. Implement stage 1 and the pilot scenario, assess the impact on query count and complexity, and only then continue with other modules.

I recommend starting with the catalog, schema ownership, and installation tests. Success in 6.0.0 should be measured by whether a change to one domain can be made without modifying the central installer, scheduler, and several other modules' writers—not by folders moved.
