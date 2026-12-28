# Core and functional modules

Core is the mandatory framework. A functional module adds a specific feature
and can be disabled. Social is optional; standalone core does not need its
data or UI. Administration and module management remain part of core.

The [core API, UI, and validation contract](../contracts/core-application-contract.md)
defines the shared public entry points and how they are enforced.

Starting a new module? Follow the [authoring guide and examples](module-authoring.md).

```text
modules/
  catalog.json                  # Signed catalog of published ZIPs
  catalog.sig
  Social/                       # Canonical, versioned Social sources
App/
  Console.php
  modules.php                    # Default Social selection
  Core/
    services.json                # Mandatory framework registrations, not module manifests
    Runtime/                     # HTTP/CLI startup and framework loading
    Modules/                     # Contracts, catalog, sources, lifecycle, and deployment
    Http/
    Database/
    Identity/                    # Accounts, permissions, API, and sign-in
    Security/
    Settings/
    Text/                        # Lexical text and URL operations
    Links/                       # Generic metadata and link mechanisms
    Files/                       # File mechanisms and owner references
    Feeds/                       # RSS, Atom, and JSON Feed parser
    Tasks/                       # Task execution, scheduling, API, administration, and history
      Health/                    # Diagnostic probes and alerts
    Mail/
    Notifications/
    Discovery/
    Updates/
    Installation/
    Ui/
      Admin/                     # Shared administration shell and navigation
      templates/
    Support/
  Modules/                       # Installation path; ignored development copy in a checkout
    Social/
      module.json                # One activation for all of Social
      src/
        Module.php               # Single registration and initialization entry point
        Profiles/
        Posts/                   # Posts, feeds, tags, links, and attachments
        Discussion/              # Comments and reactions
        Moderation/
        Search/
        Bots/                    # Bot accounts, sources, and publication queues
        Site/                    # Public pages and UI contributions
      migrations/
      templates/
      lang/
      emails/
      assets/
```

## Where to start

- The [authoring guide](module-authoring.md) takes you from a manifest to a working module.
- [Domain data](domain-storage.md) explains schema ownership and migration archival.
- [HTTP transport](modules.md) describes resources, documents, and UI contributions.
- [Shared rendering](partials.md) covers components and asset delivery.
- [Storage](storage.md) defines file mechanisms and the lifetime of working files.
- [Local development](local-environment.md) covers synchronization and verification on Laragon.

Social has one manifest and one registration entry point, `src/Module.php`.
Profiles, posts, discussion, moderation, search, and imports are internal
parts, not independently activated modules. Fixed dependencies within an
owner can use direct calls. Typed, lazy contributions are for extending core.

## Loading and ownership

`Resources` holds the current catalog and its lazy `Registries`. Changing
the catalog or entering a nested `withCatalog()` scope invalidates the
registries through the same revision mechanism; leaving the scope restores
the original selection. No additional global link between the loader and
registries is needed. The mandatory UI platform contributes through the
standard `ProvidesContributions` contract. Its initialization remains an
explicit part of framework startup.

Selection, availability checks, and administration reuse a single metadata
inventory during a read pass. This is not a permanent cache: mutations
recheck the actual sources under the shared deployment lock. Package handling,
activation, and core separation share a workspace and staging directories
with random 32-character hexadecimal names. Cleanup also recognizes abandoned
older activation and separation staging directories without deleting unrelated
directories.

For installed HTTP requests, the asset worker exports a private, content-addressed
[StartupIndex](../../App/Core/Modules/StartupIndex.php). It carries the validated
active bindings and administration definitions, not a second activation state.
The loader checks the deployment, PHP and application versions, distribution,
framework metadata and package registry digests before using the index. It
still checks the module directory, reads active definitions and verifies
dependencies and provider ownership. A conflict-free inventory can skip parsing
unchanged inactive manifests; a new or changed manifest triggers a full scan.
Missing owners and their dependents remain suspended. Admin definitions are
reused only for the same available selection and matching asset sources.

An absent or stale index falls back to the canonical loader. The full registry
remains authoritative for the CLI, package operations, activation and recovery.
Run the normal installed asset rebuild to refresh an index. The deployment
manifest pins the private file and cleanup retains the rollback copy.
Route handlers are still registered and authorized normally. A mismatching
literal path prefix skips only the parameter regex, without reordering routes.

The HTTP entry point loads `Core/Runtime/autoload.php` directly, explicitly
calls `Application::start()`, and passes the request to
`HttpKernel::respond()`. No separate bootstrap wrapper is needed. Production
CLI entry points use the same loader. The minimum PHP version is checked
before classes are autoloaded.

External scripts and tools load `App/Core/Runtime/autoload.php` with
`require_once`. The loader does not start the application, run SQL, or start a
session. A tool that needs the full runtime then calls `Application::start()`
explicitly. The `App/autoload.php` wrapper has been removed. Before updating
from a completed 6.0.10 installation, refresh the private rescue launcher
with `php App/Console.php rescue` as described in the
[update guide](../operations/updates.md#retiring-the-autoload-facade).

`Core/Runtime/Framework` first reads pure metadata about mandatory services
from `Core/services.json`. `Core/Modules/Loader` adds explicitly selected
and enabled functional manifests, verifies namespaces and dependencies, and
creates a shared catalog. The metadata-only `App/Modules/*/module.json`
inventory determines availability; inventorying an inactive module does not
execute its PHP. For example, the default source activation can be:

```php
return [
    'tinycat.social' => 'App/Modules/Social/module.json',
];
```

An empty selection means the whole framework without any functional modules.
Core services are not listed here or in `storage/deployment.json`. Stable
internal capability IDs identify mandatory framework services. Historical
migration streams such as `tinycat.publishing` are neither capabilities nor
activatable modules.

`Core/Modules/Resources` provides the same catalog to bootstrap, translations,
components, assets, and the build. Private resources belong to their owners.
Core has its own translations and UI. Social has a shared catalog for all of
its parts. The presence of a directory alone does not activate a module.
Inactive sources must not enter the client graph even through an indirect import.

The manifest declares providers for `services`, `routes`, `schema`, and
`contributions`. `src/Module.php` can implement all corresponding contracts.
Loading metadata and registering contributions do not run SQL, start a
session, or perform runtime operations. Callbacks are evaluated when used.
Installation and migrations are explicit lifecycle operations. API handlers
return data, Pages authorizes and prepares inputs, and templates only render.

## Domain boundaries

Core/Identity owns accounts and their administration. Social/Profiles owns
public author profiles and relationships. Account lifecycle operations use
contributions from owners. Deletion also includes installed but inactive
owners of retained data.

Social owns complete posts in `social_posts` and its own discussions,
reactions, tags, links, media, and sources. Core has no universal publication
tables. The [detailed inventory and mechanisms](domain-storage.md) distinguish
technical support from domain SQL. Coexistence or a matching ID does not
establish a relationship between owners.

Core provides a shared document, form controls, lists, and dialogs. Modules
contribute pages, homepages, and dashboards. Core selects `/` and `/admin`
from active definitions. Disabling one module does not remove another
module's accounts or data.

Social public pages pass shared component content to `Core/Ui/Page`, which
uses the shared core public shell. Bot lists use the shared
`Admin/Definitions::page()` and supply only their own actions, such as
passing a bot ID to the new-source form. The module does not assemble a
second copy of the shell.

## Migrations and compatibility

The signed descriptor separates functional module `selection` from the
mandatory `framework`. `schemaOwners` maps historical streams to current
owners; a historical ID is not a unit of activation. Each owner declares its
own history and current fresh baseline. Published bytes, checksums, and
journal records are immutable. See [domain data](domain-storage.md#archiving-migration-history)
for archived prefixes and supported owner schemas.

The runtime requires a completed 9.0.5 installation without the
`module_installations` table. The version number alone does not prove that the
transition completed. Handle older and incomplete installations according to
the [operations guide](../operations/updates.md#supported-update-baseline),
not by restoring historical adapters. An installed but disabled owner retains
its data and activation state. An update cannot silently discard or rename
an unknown module.

Owners supply installer table labels and the client presentation of their own
settings through their translations and assets. Core selects tables from
registrations; installer text does not assume a particular functional module
is present.

Core has no publication renderer or publication text policy registry.
`Social/Posts/TextResource` and `PostCreation` process social text, including
the post or comment context. Core only provides lexical mechanisms; enabling
Social does not affect another owner's text.

The [operations guide](../operations/module-deployment.md) describes
installation, activation, and updates. The binding transport and UI
contracts are in [modules and HTTP transport](modules.md).

## Identity extensions and shared services

`Core/Identity/Integration` provides the lazy extension points `register`,
`recovery`, `landing`, `profile`, and `next`. Mail handles recovery
delivery; a functional module can add account navigation. Registering these
callbacks does not run SQL. Identity protects the primary administrator:
lists use an explicit snapshot of the ID; writes use a current locking read.

`Core/Ui/Platform` registers `HttpPolicy` under `tinycat.core`;
`Core/Runtime/HttpKernel` controls the request flow. The owner contributes
external player origins lazily through `PlayerOrigins` in `Contributions`.
Core validates the origins and assembles the CSP. Without a contributing
module, core does not allow external players.

`Core/Ui` owns rendering, escaping, and trusted `Markup`.
[Component usage](partials.md) must not leak presentation values into the API.
`Core/Text/Text` provides lexical operations, and `Support/Values`
normalizes IDs. `Settings/Sections` owns time-setting catalogs;
`Support/Dates` handles conversions. `Runtime/Debug` owns OPcache diagnostics
and reset; see [debugging](../operations/debugging.md) for operational use.
See [storage](storage.md#generated-assets) for build identity and asset cleanup.

## Schema assembly and package installation

Distribution selection uses only manifest paths; a PHP class name is not
an alternative registration. `Providers::schemaPlan()` validates schemas
and their owners together. A successful result is shared only within the
startup scope and for the same selection revision. A separate operation
checks the current sources again. The historical `tinycat.support` stream
registration is retained, including for an updater that already has the
original schema class loaded in memory.

Installation from a signed catalog passes the verified release identity
directly to the package installer. The ZIP is staged once, and its identity
is compared before the installation changes. The revision must still be
checked under the deployment lock.
