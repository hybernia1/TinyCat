# TinyCat as a modular platform

English translation of the [archived original](./modular-platform.md). This document describes the state at the time, not current operating instructions.

Status: target design, November 11, 2026. Starting implementation: 5.22.2, commit `ddc5768`. The interfaces, directories, and new module names below describe the target structure, not an already completed application restructuring.

The [implementation plan](modular-platform-implementation.en.md) tracks rollout progress and the scope actually implemented. The design as a whole remains the target state; the first catalog does not mean the modular platform is complete.

TinyCat should provide a technical core on which a social website, blog, store, or other application can be built. An explicit selection of modules and their connections determines the product type. The core does not require posts, public profiles, or a social feed. There remains one application, one database, and one deployment.

## What is missing from the current concept

The [original audit](modularity-6.0.0.en.md) describes data ownership, transactions, and the migration transition well. However, its starting product is social TinyCat; it does not sufficiently define the minimum application without social features or the exact way to register all module contributions.

Verified obstacles in the current code:

| Location | Current state | Required boundary |
| --- | --- | --- |
| [Module list](../../App/modules.php), [bootstrap](../../App/Core/Runtime/Application.php) | 13 explicit modules; the interface supports registration of routes and optionally table names. Bootstrap directly selects Users for authentication and installation readiness. | One catalog for the entire composition and injected identity and readiness contracts. |
| Status (`../../App/Status/Module.php`) | Registers `/`, posts, and tags. | The composition selects the home page; publishing is not required. |
| Users (`../../App/Users/Module.php`), role (`../../App/Users/Roles.php`) | Accounts include following, author feeds, social role properties, and links to Status. | Separate identity from the social profile and relationships. |
| Installer (`../../App/Installation/Installer.php`) | Contains DDL, domain settings, and account creation. | The module owns the schema and default values; the installer coordinates. |
| Tasks (`../../App/Scheduler/Tasks.php`), cleanup (`../../App/Scheduler/Cleanup.php`) | The scheduler knows specific Bots/Health jobs, their parameters, and maintenance owned by others. | The core runs registered jobs; the owner supplies their content and validation. |
| ClientAssets (`../../App/Support/ClientAssets.php`), Components (`../../App/Support/Components.php`), TranslationSources (`../../App/Support/TranslationSources.php`) | Independent globs select frontend resources and translations from directories. | The same catalog will provide source paths as it does for the backend. |
| Navigation (`../../App/Site/Navigation.php`), sitemap (`../../App/Site/Sitemap.php`), HTTP headers (`../../App/Http/Web.php`) | Knowledge of specific domains, content SQL, or Status providers. | Registration of navigation, public URLs, and limited CSP contributions. |
| Notifications (`../../App/Notifications/Delivery.php`) | Delivery directly uses content/comment IDs and Status mention logic. | A generic inbox separated from social producers and destination links. |

This is a targeted verification of these locations, not a new complete measurement of the dependency graph. Counts from the historical 5.16.1 inventory are not the current baseline.

## Three layers

```mermaid
flowchart TD
    Product["Product assembly: social / blog / shop"] --> Catalog["Catalog and wiring of selected modules"]
    Catalog --> Accounts["Accounts and identity"]
    Catalog --> Publishing["Publishing, blog, social features"]
    Catalog --> Commerce["Catalog, orders, payments"]
    Accounts --> Core["TinyCat core"]
    Publishing --> Core
    Commerce --> Core
```

**Core** provides technical services and their contracts. A **module** owns a particular feature and its data. A **build** selects modules, their configuration, service providers, and the landing page. A build has no business SQL of its own.

### Core

| Area | Belongs to core | Provided by modules |
| --- | --- | --- |
| Startup | Pre-database configuration, catalog, autoload maps, dependency checks, service assembly, HTTP/CLI entry points. | Service contracts and factories; no arbitrary execution on import. |
| HTTP and security | Router, request/response, JSON envelope, session, CSRF, rate-limiting mechanism, evaluation of registered permissions. | Access rules for specific data, authentication adapters, CAPTCHA integration. |
| Data | PDO, transactions, migration and installation coordination, module and migration records. | Domain tables, migrations, defaults, and data operations. |
| Settings | Typed registry, value persistence, separation of configuration and secrets. | Keys, validators, sensitivity, defaults, and editing forms. |
| Background execution | Scheduler, locks, batches, history, and retry mechanism. | Tasks, their parameters, retention, specific cleanup, and idempotence. |
| Operations | Signed updates, backups/rollback, logging, and composition of health checks. | Domain health probes, declarations of data needed for backup. |
| Infrastructure | Cache, clock, storage adapters, safe URLs, mail transport. | Cache keys and invalidation, file ownership, recipients, and mail templates. |
| Presentation | Translator, renderer, asset build, shared components, modals, popovers, and lifecycle. | Pages, text, custom components, assets, and UI contributions. |

Core owns only its technical tables, such as records of migrations, the active build, settings, and task runs. Tables and prefixes do not need to be renamed in the first step. Core has no `content`, `user_followers`, products, or orders. A general registry must not contain branches such as `if ($module === 'bots')`.

### Base and domain modules

A base module is a regular module supplied with TinyCat. Its widespread use does not make it part of core.

| Proposed scope | Ownership and boundaries |
| --- | --- |
| `tinycat.accounts` | Identity, login, passwords and recovery, account status, roles, and permission assignments. No following, feed, bot imports, or notification rules. |
| `tinycat.site` | Site identity, public layout, menu, SEO, and sitemap assembly. Modules provide URL content. No post SQL inside sitemaps. |
| `tinycat.media` | Optional media library: metadata, storage, variants, and lifecycle. Rules for using a product or article image remain with its owner. |
| `tinycat.publishing` | Published content, its visibility, and publishing operations; a candidate for extraction from the current Status module. Validate the scope of articles and short posts in a pilot. |
| `tinycat.blog` | Blog pages, archive, and their presentation based on Publishing contracts. |
| Social modules | Timeline, following, comments, reactions, mentions, and public profiles. Split by independent usability and ownership, not by individual endpoint. |
| `tinycat.notifications` | Optional user inbox and delivery. The producer registers the notification type, its content, and the destination resolver. |
| `tinycat.search` | Optional search with registered sources. Each source enforces visibility; results must not bypass module rules. |
| Moderation and Bots | Optional features with actual dependencies on account and content contracts. Generic import can be separated from the adapter that creates posts. |
| Commerce modules | Catalog, cart, orders, payments, and optionally inventory. They do not require Publishing or social modules. |

There is no reason to create all the listed directories in advance. Status and Users will be split in functional slices while preserving data and performance. A general table of “all objects” with EAV attributes is not a requirement for modularity. A product has its own model; it does not have to be a special kind of social post.

Accounts will be mandatory in the first managed builds for administration. The kernel itself, however, will receive `IdentityResolver` and an authorization contract, not a hard-coded call to a specific Users class. A minimal technical test build can work with an anonymous resolver and no account tables; private administration will not be registered at all without a selected secure authentication adapter.

## A single module definition

The recommended entry point is `module.json`: data that can be validated before PHP implementations are loaded and without a database. PHP providers register more complex definitions through narrow, typed registries. Do not create another universal routing or SQL language in JSON.

The following manifest shows the **target scope of format 1**. The pilot supports `routes`, `contributions`, and `schema`; it currently rejects other runtime types. The current example and contracts are described in the [module documentation](../development/modules.md).

```json
{
  "format": 1,
  "id": "tinycat.publishing",
  "coreApi": 1,
  "namespace": "TinyCat\\Modules\\Publishing\\",
  "requires": ["tinycat.accounts", "tinycat.site"],
  "exports": [
    "TinyCat\\Modules\\Publishing\\Contracts\\Posts",
    "TinyCat\\Modules\\Publishing\\Contracts\\PostQueries"
  ],
  "providers": {
    "services": "TinyCat\\Modules\\Publishing\\Registration\\Services",
    "routes": "TinyCat\\Modules\\Publishing\\Registration\\Routes",
    "schema": "TinyCat\\Modules\\Publishing\\Registration\\Schema",
    "settings": "TinyCat\\Modules\\Publishing\\Registration\\Settings",
    "permissions": "TinyCat\\Modules\\Publishing\\Registration\\Permissions",
    "tasks": "TinyCat\\Modules\\Publishing\\Registration\\Tasks"
  },
  "resources": {
    "translations": "lang",
    "templates": "templates",
    "assets": "assets/module.json",
    "components": "assets/components.json",
    "migrations": "database/migrations"
  }
}
```

Only `format`, `id`, `coreApi`, and `namespace` are required. All other fields are optional; a missing contribution means no registration. A module without a UI, tables, or tasks does not create empty files and methods. `src/` is a fixed convention for the specified namespace; other resource paths are relative to the module root. The loader rejects unknown fields, invalid types, and paths that escape the module, including through symlinks. A provider must implement the interface of the relevant registry.

The primary `providers` keys are `services`, `routes`, `schema`, `settings`, `permissions`, `tasks`, `navigation`, and `health`. Registration with optional Search or Site sitemaps is performed by an integration provider in `services` through their exported registration contracts during declaration assembly. The kernel does not import Search/Site or add its own knowledge of their models for this purpose. Once the registration phase closes, definitions do not change while requests are being handled.

`requires` contains stable IDs of direct dependencies. Permission to use another module's contract follows from this declaration; a transitive dependency is not enough. `exports` lists public interfaces, and their public data types belong in `Contracts/`. Importing another module's `Internal/`, repository, handler, or template is prohibited. Registries verify the availability and unambiguous implementation of exported services.

In the first stage, all selected modules are released in one controlled package. `coreApi` is an integer indicating registration API compatibility; it is neither the database version nor the application version. Version-range handling for independent packages is not being introduced prematurely. Separate module distribution would later require dependency versions, trusted signatures, a lockfile, and compatibility rules.

### Module directory

```text
modules/Publishing/
  module.json
  src/
    Contracts/             # public services, DTOs, results, and errors
    Registration/          # only the registrations the module provides
    Http/                  # API adapters and pages
    Internal/              # use cases, pravidla, repository, implementace
  database/
    schema.php             # current installation schema
    migrations/            # immutable change history
  lang/                    # owner translation catalogs
  templates/               # private server templates
  assets/
    module.json            # frontend entry points and dependencies
    components.json        # shared PHP/JS component definitions
    index.js
    styles/
  tests/                   # tests for the feature itself
  README.md                # kontrakty, konfigurace a provoz modulu
```

Core has a similar technical structure under `App/Core/`; entry points remain thin. `tests/` at the root holds shared core, architecture, build integration, and release tests. The shared runner can select private module tests from the catalog. This is the target structure, not an instruction to move everything before introducing the catalog. A temporary adapter will first register existing resources at their current paths.

## What is registered and how

| Contribution | Core registry and validation | Owner's responsibility |
| --- | --- | --- |
| Services | Unambiguous contract → factory bindings; validation of construction cycles. | Explicit inputs and implementations. The handler does not receive the global container. |
| Web and API | Named route, method, path, handler, authorization policy, frontend scope. | Domain input validation, resource permissions, and result. |
| Schema | A single owner for each table, index, and foreign key; installation order based on dependencies. | Current DDL, table metadata, schema validation, and default data. |
| Migration | Stable ID, owner, checksum, order, and execution status. | Immutable schema/data change; without starting the HTTP kernel. |
| Translations | Catalogs from selected modules, unique ownership of keys, language parity, parameters/plurals. | Text and client dependencies. For new keys, for example, `publishing.*`. |
| Assets and components | Paths from the manifest, import graph, scopes, public client exports, cache, and build checks. | JS/CSS and component definitions without a custom UI framework. |
| Tasks | Unique ID, runner, parameter validator, default schedule, lock/retry, and shared result. | Specific batch, idempotence, checkpoints, retention, and limits. |
| Settings | Unique key, type, validator, default, sensitivity, and whether it can be changed. | Domain rules. Secrets are not exported to the client or ordinary reports. |
| Permissions | Registry of names and evaluation of policies against the supplied actor. | Decision on a specific resource; a hidden menu does not replace authorization. |
| Navigation and UI slots | Named groups/slots, route IDs, ordering, and visibility based on permissions. | Link, label, icon, and custom slot content. No overriding other modules' templates. |
| Health, sitemap, search | Typed registries of probes and sources; batch reads and limits. | Domain readiness, public URLs, and safely visible results. |

Names have an owner: for example, `publishing.posts.show`, `publishing.posts.create`, `publishing.cleanup-drafts`. Each module registers a unique prefix. The URL itself does not have to contain the module ID: `/articles/{slug}` is acceptable. A duplicate route ID or identical method/path is an error; overlapping dynamic paths require explicit priority or constraints and a dispatch test. Module order must not accidentally change which route wins.

For new routes, the target is registration like the following; the signatures are illustrative:

```php
$routes->api(
    name: 'publishing.posts.create',
    method: 'POST',
    path: '/api/posts',
    handler: CreatePost::class,
    permission: 'publishing.posts.create',
);
```

The shared transport still handles CSRF and authentication. A webhook with a payment signature has an explicitly registered policy for external calls; it must not accidentally be exposed as an unprotected public mutation. Both API and CLI use cases accept the actor explicitly. The HTTP adapter maps domain errors to the current JSON envelope. Permission names do not replace ownership checks for individual records.

## Application composition and startup order

The composition contains an explicit ID → manifest path map. Code found in a directory is never enabled automatically. Local configuration may select only modules included and verified in the given distribution package.

| Build | Example selected features |
| --- | --- |
| Blog | Accounts, Site, Publishing, Blog; Media and Search as needed. |
| Social website | Accounts, Site, Publishing, social features, Moderation; Notifications and Bots as needed. |
| Shop | Accounts, Site, Catalog, Cart, Orders, and a payment adapter; without Publishing or social features. |

These compositions are target examples, not existing packages. A shared product release may contain multiple compositions. If separate ZIPs are released later, the update manifest must identify the specific composition and reject use of the wrong variant; they cannot be published as interchangeable assets.

1. Load the configuration, trusted module map, and their clean metadata.
2. Validate the format, dependency availability, and the acyclic dependency graph. The order is topological; items ready at the same time are sorted stably by ID.
3. Assemble all declarations and validate global collisions. Providers only describe services, schema, and registries; they do not execute SQL, read the session, send email, or write to files. The catalog can be loaded offline.
4. For installation or update, run a separate controlled installation plan. For a normal request, open required services only when used and verify composition readiness.
5. Dispatch the selected route or CLI command. The translation and asset build uses the same resolved catalog. Its fingerprint is part of the build cache key.

The composition maps `/` to a named page of the selected module; two competing handlers are not submitted for `/`. The default social composition must preserve today's URLs. A readiness check does not hard-code “a Users account exists”; it checks that the composition's declared requirements are met. Module selection changes through a controlled deploy and asset regeneration, not a switch in the middle of a running request.

## Dependencies and integrations

The permitted direction is module → core and module → public contract of a declared dependency. The core does not import a specific module. Service composition may know their implementations; domain code uses the contracts passed to it.

An optional integration is a separate small module. For example, `tinycat.blog-search` requires Blog and Search and registers a search source. Blog therefore does not need a mandatory dependency on Search or dozens of conditions checking for its presence. An integration module makes sense for a genuinely optional connection; within one module, ordinary method calls continue to be made directly.

The data owner performs writes. A shared use case may call multiple owners in one DB transaction; the contract specifies lock order and repeatability. Writes to another module's data are not hidden in a generic repository. Reads use batch queries or an explicit read model; a justified read-only JOIN is allowed with visibility and performance tests.

A foreign key to another module's table implies a hard dependency. A join table connecting two optional features is owned by the integration module. A provider without a dependency cannot assume another module's table or column exists. A named workflow coordinates account or content deletion with its participants; it must also include files and cache. A new feature does not add its columns to another module's table; it stores account extensions in its own table with a declared relationship. Today's shared fields, such as account restrictions in `users`, require an explicit owner decision and a transitional contract.

Events are not a substitute for a transaction. Irreversible effects occur after commit; reliable payments and emails and repeated processing require an outbox and idempotence. Activating such a feature must provide its specific transaction contract and tests, not just a generic event bus.

The frontend uses the same module selection. JS, component, and translation dependencies must have a declared owner and public export. The current bundler does not yet provide general ESM exports; the new format must not rely on them without an implementation. Modals, popovers, `hydrate`/`dispose`, the API envelope, and asset limits remain shared. A module does not bring its own second router, translation system, or dialog framework.

## Installation, disabling, and updates

A module's **delivered**, **installed**, and **active** states are distinct. The mere presence of files does not activate it. An active module must have a compatible schema installed and all dependencies active. The kernel tracks both desired and actual state; an installation failure must not be recorded as a successful activation.

- A fresh install assembles the current schemas of only the selected modules and their dependencies. Seeds are idempotent. Accounts creates the first administrator through the installation contract selected by the composition.
- An update also evaluates installed inactive modules. The package either supplies their required migrations or blocks them as incompatible; it must not later activate them with an old schema and new code.
- Deactivation removes routes, jobs, and UI contributions and requires a new asset build. Dependent modules block deactivation. Running jobs must be allowed to finish or stopped in a controlled manner, not lose their implementation during execution.
- Deactivation does not delete tables, media, or migration records. Data uninstallation is a separate explicit plan with dependency checks, export or backup, and confirmation of the specific losses. The first stage does not have to offer destructive uninstallation.
- PHP modules are trusted server-side code with the same privileges as the application. The manifest is not a sandbox. Installing arbitrary code from the admin interface and a plugin marketplace are not part of the initial design.

Historical 5.x migrations retain their IDs, contents, and checksums. The update transition must respect the old updater and its supported paths. The procedure for exporting module migrations to the old distribution format from the [original proposal](modularity-6.0.0.en.md#8-migration-transition-from-5x) is a candidate that requires a compatibility test; it is not an existing builder capability. MySQL DDL cannot be treated as a single reversible transaction: installation steps must record completion, support controlled resumption, and provide recovery from backup.

## First implementation slice

1. **Catalog without moves.** Introduce a metadata validator and an adapter for today's modules. Add negative tests for duplicates, dependencies, cycles, and paths. The current social composition must behave the same way and produce the same assets.
2. **Unified sources.** Connect the backend, translations, components, and assets to the same catalog. Eliminate independent decisions by globs about active modules.
3. **Offline startup and technical core.** Separate Config/Settings, pass identity and policies, and convert the scheduler and navigation to registries. Verify a technical composition without Status, Bots, Moderation, Notifications, and account tables.
4. **Schema for one pilot module.** A small test module with a table, API, translation, asset, and job must work without changing the core. Then convert a real module and verify that fresh install and upgrade schemas match.
5. **Separate identity and publishing from social features.** Migrate specific use cases and data ownership in slices; preserve URLs, performance, and supported updates. The first real proof of generality will be a blog composition without following, bots, and social tables.
6. **Expand according to the verified contract.** Only then decide the final breakdown of business modules, independent packages, and user switching between compositions.

### Criteria for a complete foundation

- Adding the pilot module changes only its directory and the composition selection; it does not require additions to a central list of DDL, translations, jobs, or navigation.
- Removing a module removes its API, UI, assets, and jobs from the active composition, preserves its data, and rejects broken dependencies.
- Loading the catalog and registration definitions works without a DB, session, or side effects.
- Architecture tests reject imports of modules from the core, imports of another module's internals, undeclared dependencies, and writes to another module's data. Legacy exceptions are explicit and decrease over time; a simple regex alone cannot guarantee detection of dynamic SQL.
- Tests for the current social composition remain green. The new minimal and blog compositions have their own integration tests, including checks for the absence of social features.
- The fresh schema matches the supported upgrade; signatures, rollback, data preservation, API/UI contracts, and query budgets remain verified.

The first concrete task should therefore be the catalog and its contract with the legacy adapter. Bulk file moves, a schema rewrite, and a new plugin manager should follow only as warranted by the results of this slice.
