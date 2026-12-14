# Functional module contract

Canonical reference module sources in this repository live in `modules/<Name>/`.
The installation and runtime path remains `App/Modules/<Name>/`; the ignored
development copy created explicitly by `tools/modules/prepare.php` uses that same
path. The following ownership and internal structure rules apply to both copies.
Moving sources does not change IDs, namespaces, or migration checksums.

These rules apply to Social and new applications built with TinyCat. The
[authoring guide](../development/module-authoring.md) shows the workflow and manifest.

## Ownership and entry point

- One module represents one feature that can be disabled. It has one manifest and
  one public registration entry point, `src/Module.php`. Internal folders are the
  owner's implementation; they do not have activation IDs, catalogs, or app startup.
- The manifest declares only the providers it uses: `services`, `routes`, `schema`,
  and `contributions`. Settings, tasks, navigation, and other extensions are typed
  `Contributions`; do not create a second registration mechanism.
- Core must not import optional modules. Importing another module requires its ID
  in `requires`. Dependency checks read namespaces and dependencies from manifests,
  not a list of built-in products.
- The entry point composes registrations and delegates runtime work. SQL, writes,
  files, and domain rules belong to the relevant owner inside the module.

### Standard structure and declarative administration

Modules use one `format: 2` manifest. `providers` lists the types used
(`routes`, `schema`, `contributions`, `services`); each refers to its own
`src/Module.php`. Provider class maps and format 1 are not accepted. With no
`resources`, core selects existing standard `lang/`, `emails/`, `templates/`,
`migrations/`, `assets/module.json`, `assets/components.json`, and
`assets/component-extensions.json`. Explicit `resources` replaces this default
selection; `{}` disables it. Paths undergo the same ownership and symlink checks
as explicit resources. Neither inventory nor these conventions run PHP or activate modules.

Manifest `admin` connects an existing list/editor definition to a named asset
(`assets`) and the owner's lazy callback: `load` returns data for the shared
`Definitions::page()`, or `handler` handles a different HTTP flow. Declare normal
actions as an `actions` component with the same list data. Use exactly one option
in `Class::method` form, relative to the module namespace. Core registers the GET
route atomically with the same provider; before the callback it requires an
administrator and verifies PHP class ownership. It does not make domain queries
during registration. Modules still explicitly register endpoints using the supplied
`Api`, with separate authorization, CSRF, and automatic owner schema checks.

A relative `path` gets `/admin/<httpNamespace>/`; `api`, `endpoint`, and editor
URLs get `/api/<httpNamespace>/`. If `endpoint` is absent, use `api`; absolute
paths must belong to the same owner. The asset name must match exactly one `id`
in the owner's asset manifest. Core derives empty `routes` for that asset from
all connected pages; an explicit scope also retains other pages that use the same
bundle. Do not repeat list and editor definitions in the asset manifest.

An optional module `menu` has a `title` (translation key), `icon`, and integer
`order`. Only pages with an integer `menu` contribute a link in that order. Core
turns the metadata into a regular lazy `NavigationItem` in `Contributions`, not a
second registry. Translations are resolved at render time. PHP callbacks, asset
references, and menu order are not sent to client definitions. Do not register
the same page or menu again manually. See the [authoring guide](../development/module-authoring.md)
for an example and development commands.

## Registration and runtime

### Owner HTTP namespace

A manifest with a `routes` provider must declare `httpNamespace`, for example
`"httpNamespace": "notes"`. This is a stable URL segment, not an activation ID
or PHP namespace. The format is a lowercase ASCII letter followed by letters,
digits, and optional hyphens between nonempty segments. Namespaces must be unique
across the entire metadata-only inventory, including inactive modules. Collisions
exclude all conflicting sources; the first directory found does not win. Core
service roots including `users`, `settings`, `scheduler`, `notifications`, `site`,
`site-health`, `modules`, `updates`, `search`, `installation`, and `cron` are reserved.

Domain APIs use only `/api/<httpNamespace>/...`; administration pages use
`/admin/<httpNamespace>/...`. The provider receives an existing `Api` with
owner context. `whenReady()` and `forPublicWeb()` preserve that context; the prefix
does not change operation permissions, CSRF, schema availability, or public
website availability. The registrar rejects foreign APIs and the router also
validates direct registrations when atomically finalizing the provider.

The registrar still accepts full API paths or paths without the `/api` segment:
for example, `$api->get('/notes/records', ...)` registers `/api/notes/records`.
The namespace is checked, not added a second time or inferred from the PHP class name.

A narrow `legacyReadRoutes` list may declare exact GET/HEAD route patterns for
documented old links. Explicitly declared published API links may use the same
`Api::get` handler, permissions, readiness, and public-web scope as the canonical
path; mutation APIs cannot use them. Exceptions need a reason and removal plan.
This list cannot bypass reserved core roots.

### Runtime registration

- Loading metadata or assembling contributions does not require the database,
  a session, network access, or disk writes. Pass callbacks as callables without
  evaluating them during registration.
- Preserve lazy loading of runtime classes as well: `static fn () => Handler::run()`
  can defer autoload until invocation, while `Handler::run(...)` checks the method
  when building the callback. Do not replace these forms wholesale for brevity.
- `initialize()` only sets process policies and caches. It does not create tables,
  read operational data, or run hidden migrations.
- Modules own their entire aggregate, SQL, authorization, and visibility. They
  use shared DB, HTTP, Tasks, Settings, Mail, and UI mechanisms rather than local copies.
- `Api` registers transport, the application service performs the operation,
  `Pages` prepares pages, and components render. HTTP resources do not return
  HTML or UI definitions.
- When a module is divided into areas, `Module` uses named private methods to
  assemble their API and HTML routes; each area's `Api` declares its own JSON
  endpoints. Do not mix other endpoints into registration helpers. Social profiles
  use `/api/social/profiles`; core identity administration uses `/api/users`.
  Core hosts shared search; owners contribute sources and cursor data, not a
  parallel results API.
- Settings have one PHP definition of sections, fields, validation, and labels.
  Tasks always run through the core runner with locks and history; the CLI is
  not an alternate path.

## Resources and lifecycle

- PHP, migrations, translations, components, email, and private assets stay under
  the module root. The manifest, not a list of domains in core, is their source.
- Server HTML and AJAX share component definitions. Modals, popovers, forms,
  navigation, tokens, and both responsive modes follow the shared UI contracts.
- Pass pages to `Core/Ui/Page::render()`, which selects the admin frame and theme.
  The module provides content and metadata, not theme registration or its own
  global renderer selection. Core selects the public shell. An optional
  [local public layout](../development/themes.md) does not require a functional
  module or override owner components or sign-in pages.
- Build admin listings with `Core/Ui/Admin/Definitions::page()`. The owner may
  supply its own trusted action HTML as the third argument; do not copy the title,
  list, and frame into a module page just to add a button.
- A new module uses one schema stream. Social's multiple historical streams
  support published installations; they are not a model for new applications.
- Published migration IDs and checksums are immutable. Changes require a new
  migration and matching fresh schema. Deactivation retains data; installed
  owners continue to provide required account cleanup and file references.
- A `MaintenanceTask` result includes `changed`, `has_more`, and any `error`.
  Optional `inspected` counts items actually inspected, including retained files
  and subdirectories; it is not the count deleted or the allocated batch size.
  Core retains it in history and displays it in the shared detail view.
- `MaintenanceTask::whenInactive` defaults to `false`. Owners may explicitly
  enable their bounded orphan file cleanup even after deactivation. Core includes
  only these contributions from installed inactive owners, each ID at most once;
  it does not run their initialization, routes, or other callbacks. Uninstalled
  owners do not participate just because sources remain on disk. Cleanup uses the
  protected core runner, checks references from all installed owners and staging
  age, and preserves budgets and checkpoints. A missing manifest or PHP provider
  stops the deletion phase before the first unlink; an incomplete map is not empty.

## Tasks and administrative defaults

`ScheduledTask::adminOptions` may override declared integer defaults for manual
administration only. Explicit options take precedence; CLI and HTTP defaults do
not change. The administrative task list displays these manual defaults. A task
owns its lazy `details` callback, which receives the canonical run and returns
a list of sections (`title`, optional `status`, and `rows` of named values).
Tasks attaches these sections without allowing the owner to replace execution
metadata. Historical domain snapshots remain in the stored summary. Tasks does
not interpret module-specific maintenance IDs or results. Defer a callback in
another class with a closure: creating its first-class callable would autoload
that class during registration.

Module replacement backs up both replaced and retired files before mutation.
It applies the new files and removes retired inputs before invoking lifecycle
callbacks: a callback can rebuild convention-discovered assets, which must not
read an obsolete component extension. Standard rollback restores retired files
alongside the previous package metadata and database snapshot.

Maintenance uses `MaintenanceTask`; the run receives batch size and the owner's
previous `checkpoint` as its second argument. It returns `changed`, `has_more`,
and optionally a new `checkpoint`. Core saves each participant's state in the
`cleanup` task history, passes it to later runs, and retains the last successful
state on failure. Modules do not create their own file or setting for a cursor.
Standalone `runTask()` accepts state explicitly and returns it to its caller.

Use `Database/Retention::task()` for bounded SQL deletion. `Retention::group()`
combines multiple retention rules from the same owner under its existing
maintenance ID and preserves counts from completed steps on failure. SQL and
publication limits stay with the data owner, not in a universal core list.

`Core/Files/FileStorage` cleans files based on identity, minimum retention age,
and declared references, including those from installed inactive owners. Modules
determine identity format and reference shape, not how to walk the filesystem.
The raster policy in `FilePurpose` also provides API and preview limits.
`Core/Notifications/Delivery` writes, removes, and merges inbox notifications.
Modules supply selection and identity mapping for their subjects. The subject
types must remain distinct.

## Required verification

Verify core alone, the individual module, deactivation, and reactivation.
Registration must work without the operational database. Inactive modules must
not supply routes, ordinary tasks, or client resources. Test generic contracts
with a small fixture in `tests/fixtures/modules`, not another distributed product.
Domain scenarios belong to the owner.

Shared entry points are `module-catalog`, `module-resources`, `module-boundaries`,
`dependencies`, and signed `module-lifecycle`. Verify APIs, translations, UI, and
releases according to impact under the [repository rules](../../AGENTS.md#verification).

## Current Social module

`Module.php` assembles one `Contributions` for owner `tinycat.social`.
Core `Registries` checks duplicates and orders contributions across owners.
The module does not create internal registries or more owners. Named private
methods separate the registration of routes, identity policies, and internal
Social publication policies. `Posts` owns posts, writes, reads, feeds, tags, links,
and attachments; `Discussion` owns comments and reactions; `Profiles` owns public
profiles and following; `Bots` owns imports and bots; `Moderation` owns moderation;
`Search` owns search; and `Site` owns public pages and contributions to core
presentation. These divisions do not create another framework or separate
modules. Moves must update all callers and must not change historical IDs,
endpoints, or data just for naming consistency.

Extract a new helper class for a separate responsibility. One forwarding call to
a component, cache accessor, or single query does not automatically warrant a
file. A small adapter is appropriate when it owns a specific contract or policy,
for example `Posts/ImageStorage`. Do not merge HTTP orchestration and domain
writes to reduce file count.

Blog has been removed from current sources. Historical releases and audits
describe the state at that time; they are not a template for new modules. Do not
bypass an installed historical owner by rewriting deployment metadata or deleting data.

The sole schema contract, `ProvidesSchemas::schemas()`, returns a map from
stable historical stream IDs to `ModuleSchema`. `ModuleSchema::tables` is the
authoritative table inventory for registration, builds, and explicit lifecycle
operations. A provider without data needs neither a schema nor an empty table
list. Table and stream collisions are rejected before the first route registration,
without SQL or installation callbacks. All historical Social streams remain intact.

The module PHP API is `coreApi: 3`. `ModuleSchema` declares only version, tables,
history, optional fresh baseline, and `gateRoutes`; there is no installation callback
or `repairOnInstall`. Archived history can be an ordered `ID => checksum` map;
order determines the original numeric versions. `SchemaMigration` declares
executable steps. Published history IDs, order, and checksums do not change.
Direct installation and signed synchronization use the same executor: run the
fresh baseline if declared, otherwise run all executable migrations. A completed
installation does not repeat DDL; schema changes belong in new migrations.
The shared lifecycle recovers interrupted DDL from a snapshot, not by repeating
domain-specific repair when the installer starts.
`gateRoutes` enables automatic readiness for JSON routes and defaults to `true`.
Core and Social preserve existing explicit readiness with `false`.
Internal metadata for the mandatory framework stays at format 1 and `coreApi: 1`:
the previous updater may reread it after file replacement with its already loaded
classes. This does not support old functional-module PHP APIs; the loader accepts
only API 3. The signed updater reconstructs schemas from verified descriptors and
migration files, not from already-loaded PHP providers. Published descriptor
formats, stream IDs, versions, and checksums do not change.

Activation accepts only module IDs and includes their actual dependencies.
Registration order comes from the validated catalog. Activation groups do not exist.

Social directly uses `Posts/PostCreation` and `TextResource`; text policies are
not a contribution contract or owner/kind registry. Comments retain their own URL
rules and authorized history via `Discussion/Comments::readHistory()` /
`appendHistory()` on `comments_diff`. Only `Core/Identity/Views::accountEditorId()`
and `accountEditorUrl()` define the account editor. The module passes the account
ID and optional focus to the authorized JSON resource. Do not duplicate the forms
or modal lifecycle.

### Current schema and bookmark contract

Schema state derives only from contiguous migration journal entries.
`ModuleSchemas::state()` returns only `version`, or null without history.
`ModuleSchema` supports the current fresh baseline and immutable migration history,
including archived prefixes and checkpoint protections. Historical adoption callbacks
and `legacy` operations in schema packages are rejected. Unmanaged existing tables
are not adopted. Deployment requires a completed transition using the original 9.0.5
sources; any remaining `module_installations` table blocks schema changes.

Social no longer registers old redirects `/admin/bots` and `/admin/moderation`, or
the shortcuts `/admin/social/bots` and `/admin/social/moderation`. The module menu
entry `/admin/social` remains. It does not rewrite old modal fragments or history.
Use canonical `/admin/social/...` links. Its `legacyReadRoutes` contains only the two
permanent GET URLs for post and comment link resolvers under
`/api/statuses/.../links/...`, which are stored in content and feeds. General
registration of exact read URLs remains.

## File attachments

See the [file capabilities and lazy owner purposes](files.md) for attachment policy, private documents, reference protection and module examples.

## Export definitions

Owners declare lazy `Contributions(exports: [...])` entries using `ExportDefinition`.
Core supplies PDF/CSV/XLSX generation and download/temporary/stored output lifetimes;
see the [export contract and module example](exports.md).
