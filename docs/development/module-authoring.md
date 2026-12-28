# How to build a TinyCat module

In this repository, create sources under `modules/<Name>/` (for example,
`modules/Social/`). The `App/Modules/<Name>/` examples below show the installed
runtime layout. `php tools/modules/prepare.php` prepares an ignored development
copy for existing tools; edit the sources in `modules/`. The builder accepts
`--module=modules/<Name>` directly. Installation ZIPs and runtime paths still
use `App/Modules/<Name>/`, including asset paths in manifests.

This guide is for authors of functional modules. Start by deciding what your
module owns, then define the manifest, registration, and a page. Add other
capabilities as needed. The [module contract](../contracts/module-contract.md)
summarizes the binding rules. Use the same [PHP style](php-style.md) as core
and the Social reference module. See also the
[architecture](core-and-modules.md), [HTTP transport](modules.md), and
[installation and activation](../operations/module-deployment.md) guides.
Audits and open plans do not describe the current API.

Core handles debugging according to the installation configuration. A
module does not register its own handlers or a local debug switch. Let
unexpected exceptions reach the shared error boundary. If you handle an
exception and continue with a fallback, report it through
`TinyCat\Core\Runtime\Failure::report($error)`. For expected rejections,
use shared validation or an explicit public HTTP error according to the
[error contract](../contracts/error-handling.md).

## What core provides and what a module owns

The [core API, UI, and validation contract](../contracts/core-application-contract.md)
defines shared behavior and public entry points.

Declare field limits and allowed values once in the owner's rules. Use
`Validator::constraints($rules)` for editor metadata and the same rules on
the server. The module owns defaults and input preparation. Validate
prepared input even when saving outside HTTP. Components read
`constraints` rather than a duplicate set of values. Map character limits
to `data-max-length` and `data-min-length` and UTF-8 byte limits to
`data-max-bytes`; shared forms handle checks and preserve drafts. Declare
`uses: ["ui.form-constraints"]` in the editor's asset manifest.

For full-page transitions, use
`TinyCat.navigation.registerPage({ accepts, target, load, apply })`.
Import `App/Core/Ui/assets/runtime/page-navigation.js` in your client entry
point. `load(url, signal)` fetches your data through the shared API client
and also returns the canonical `url`. `apply(target, data)` renders the
content. Core handles history, scroll, cancellation of reads, and draft
guards. Ordinary lists still use shared list navigation. The core contract
linked above has more details.

Use the shared AJAX submission mechanism for forms; update domain results
through your callback. Set preview confirmation or another condition with
`TinyCat.forms.setSubmitGuard(form, callback)`, not another submit listener.
For public pages with an AJAX resource, register through `Router::page()`
and provide `Router::pageDefinitions()` to the client. Do not duplicate the
route list in PHP and JavaScript. Core is the mandatory framework. A module
owns a feature from registration through data, rules, and UI. Disabling it
removes runtime contributions and preserves data.

| Need | Core provides | The module supplies |
| --- | --- | --- |
| Accounts | Identity, sign-in, administration, and permissions | Domain relationships and rules. |
| Domain data | Database access, transactions, text/link parsers, and file mechanisms | Its own entities, tables, foreign keys, rules, and repositories. |
| Discussion and reactions | Generic forms, dialogs, and components | Its own editor, renderer, revisions, tables, authorized target, transactions, and events. |
| Imports | FeedParser for RSS, Atom, and JSON Feed | Its own import workflow, sources, history, and publication. |
| Tasks | Tasks, locks, history, and interfaces | ScheduledTask and a work callback. |
| Settings | Settings and the shared editor | Its own keys, sections, validation, and translations. |
| Notifications and mail | Notifications and Mail | Events, recipients, links, and its own templates. |
| Search and sitemap | Discovery and source composition | SQL, visibility, and canonical URLs. |
| Presentation | The shell, components, AJAX, forms, and dialogs | Pages, fields, data, and actions for its feature. |

A module need not use every capability. A public page works without Social.
Do not create a second HTTP client, database layer, scheduler, translator,
or modal system. Dependencies on other functional modules must be explicit
and necessary.

For an ASCII URL segment, use `TinyCat\Core\Text\Text::slug($text)`.
Conversion uses ICU, with iconv as a fallback, and supports a custom
separator. The module owns stable identity, URL construction, and redirect
rules. Do not recalculate stored identifiers when consumers change.

<a id="udržování-migrační-historie"></a>

## Maintaining migration history

Each owner maintains one standalone current fresh schema and only the
deltas from its oldest supported schema. `ModuleSchema::migrations` remains
the single source of IDs, ordering, and checksums for both runtime and the
signed descriptor. Write short histories as readable lists of entries
without a separate metadata loader.

For a new change, add the next contiguous `SchemaMigration` with a new ID
and executable file, and create the corresponding fresh schema at the
current version. Do not change published PHP files, including fresh
baselines, or their checksums. The new baseline must not depend on a
historical delta. Include any shared DDL in the new source. If an old
baseline is needed for a regression, move it without changing its bytes to
[`tests/fixtures/migrations`](../../tests/fixtures/migrations/README.md).
Update callers and explicit copies into disposable source roots.

When advancing the supported checkpoint, regularly archive the completed
contiguous prefix. Keep the ID, sequence, and original LF checksum; set only
`file: null`. Each owner's prefix determines `minimumVersion`. The core
version and presence of tables cannot replace proof of a completed schema
for an external or disabled module. Verify fresh install, upgrade from the
checkpoint, rejection of older, incomplete, or damaged history, and
snapshot rollback. Do not delete or rewrite the journal. Archiving requires
an already published, checkpoint-aware updater. Current distribution format
4 and module format 2 support it.

The product builder and `PackageRegistry::capture` use
`Distribution::migrationSources` with the same owner catalog. They include
only the executable and fresh sources referenced by the descriptor from the
declared `resources.migrations` directory. Do not package unreferenced
historical PHP. An executable schema's dependencies must be standalone
runtime services outside that resource directory or part of the schema's
self-contained source. At release, add runtime paths actually removed to
a new deletion entry; do not change older entries.

## 1. Directory and manifest

Start with `php tools/modules/module.php create Notes`. It creates only the
manifest and `src/Module.php`, without activating the module or creating
empty directories. Replace `example.notes` with your own stable ID.
`php tools/modules/module.php check Notes` uses the canonical sources to
prepare the ignored runtime copy and verify metadata, providers, registries,
routes, and asset relationships. It does not initialize modules, call data
callbacks, or run migrations. It loads the module's trusted PHP declarations.
`prepare.php` still prepares the development runtime copy.

The following `Notes` example is a minimal information module without a
database, not a preinstalled module. Its ID, namespace, URLs, and components
have their own prefixes.

A route provider must declare a stable `httpNamespace` in the manifest
(`notes` in the example). It is not derived from the last segment of the ID
or the PHP namespace. Use `/admin/notes/...` and `/api/notes/...`; other
owners' prefixes and reserved prefixes are rejected. The inventory also
checks for collisions with inactive sources before activation. See the
[owner HTTP contract](../contracts/module-contract.md#owner-http-namespace)
for the narrow compatibility exceptions.

```text
App/Modules/Notes/
  module.json
  src/Module.php
  src/Pages.php
  assets/module.json
  assets/components.json
  lang/cs.json
  lang/en.json
  … other supported languages
```

Add `templates/`, `migrations/`, `emails/`, JavaScript, and CSS as needed. For optional multi-file component sources see the [HTML authoring](../reference/component-catalog.md#html-authoring).
You do not have to declare empty resource directories. `module.json`:

```json
{
  "format": 2,
  "coreApi": 3,
  "id": "tinycat.notes",
  "namespace": "TinyCat\\Notes\\",
  "httpNamespace": "notes",
  "requires": [],
  "providers": ["routes", "contributions"]
}
```

`resources` paths are relative to the module root, and PHP classes live in
`src/`. With format 2, `resources` may be omitted. Core selects existing
conventional resources: `lang/`, `emails/`, `templates/`, `migrations/`, and
three catalogs under `assets/`: `module.json`, `components.json`, and
`component-extensions.json`. An explicit map replaces that selection; `{}`
selects no resources. The provider list uses one entry point,
`src/Module.php`. Core rejects old manifests and provider class maps; a
module does not need a second compatibility registration.

Declare only framework capabilities and functional modules that you actually
use. `tinycat.publishing` is no longer a core capability or a new module.
Define the whole entity and its relationships in your own schema; see
[domain data](domain-storage.md).

Add the manifest to the source checkout's selection in `App/modules.php`:

```php
return [
    'tinycat.notes' => 'App/Modules/Notes/module.json',
];
```

If you are keeping Social, keep its manifest in the selection. A directory
alone does not activate a module. Availability comes from the manifest in its
directory; explicit activation state and lifecycle control activation. A
custom distribution profile is needed only for a standalone installation
build, not every module.

## 2. Register pages and navigation

Keep registration together. The manifest declares standard admin pages, their
menus, and asset relationships. The existing `src/Module.php` owns
`register()` for API and other HTML routes, `contributions()` for other
typed contributions, and `initialize()` for runtime policies. Larger
modules may delegate API work to existing domain handlers. Do not add
registration classes or methods that only forward calls. Domain processing
stays with its owner.

Declare assets, components, and their client dependencies in the existing
JSON resources referenced by the manifest so the build can read them
without executing PHP. For admin lists, put `admin` directly in the module
manifest. Do not repeat the title, icon, URL, or menu in PHP or in the asset
manifest. Core creates the existing lazy `NavigationItem` only for
explicitly selected pages. You can still register custom information pages
directly, as shown below. For lists, use the definition in section 5 and do
not repeat its menu or route in PHP.

`src/Module.php`:

```php
<?php
declare(strict_types=1);

namespace TinyCat\Notes;

use TinyCat\Core\Modules\{Contributions, Module as ModuleContract, NavigationItem, ProvidesContributions};
use TinyCat\Http\{Api, Router};
use TinyCat\Support\Localization;

final class Module implements ModuleContract, ProvidesContributions
{
    public static function register(Api $api): void
    {
        Router::route(['GET', 'HEAD'], '/notes', Pages::listing(...));
        Router::route('GET', '/admin/notes', Pages::administration(...));
    }

    public static function contributions(): Contributions
    {
        return new Contributions(navigation: [
            new NavigationItem('tinycat.notes.admin', static fn (): array => [
                'href' => '/admin/notes',
                'icon' => 'file-text',
                'label' => Localization::t('notes.title'),
            ], 40),
        ]);
    }
}
```

Registration assembles definitions. It does not run SQL, start a session,
run DDL, send mail, or perform runtime writes. Menu translations therefore
resolve only in the render callback. Lower order values place items higher;
a submenu is a `children` array. The icon must be a symbol in the shared
[`App/Core/Ui/assets/icons.svg`](../../App/Core/Ui/assets/icons.svg). A menu
does not create a route or replace authorization in the route handler.

`src/Pages.php`:

```php
<?php
declare(strict_types=1);

namespace TinyCat\Notes;

use TinyCat\Core\Identity\Access;
use TinyCat\Core\Ui\Page;
use TinyCat\Core\Ui\Components;
use TinyCat\Support\Localization;

final class Pages
{
    public static function listing(): void
    {
        $title = Localization::t('notes.title');
        $content = Components::render('notes/intro', [
            'title' => $title,
            'description' => Localization::t('notes.description'),
        ]);
        Page::render(['title' => $title, 'current' => '/notes', 'public' => true], $content);
    }

    public static function administration(): void
    {
        Access::require_admin();
        $content = Components::render('ui/empty-state', [
            'label' => Localization::t('notes.description'),
            'icon' => 'file-text',
        ]);
        Page::render(['title' => Localization::t('notes.title'), 'current' => '/admin/notes'], $content);
    }
}
```

Core assembles the document, metadata, languages, and shell. The public
example has a heading of its own; in administration the top bar provides it.
A more complex page can render its own PHP template through `View::render()`
and pass the result to the same `Page::render()`. The template only renders
prepared data; the handler authorizes the request and runs queries.

Offer homepages and dashboards through `Contributions.homepages` and
`dashboards` using `EntryPage`. Core selects the handlers for `/` and
`/admin` according to settings. Core Identity also offers
`tinycat.accounts.login`: it renders sign-in at `/` for guests and sends
authenticated users to a safe destination from the account owner. If the
destination remains `/`, it shows the account overview without another
redirect. The option has the lowest priority, so automatic selection still
prefers a functional module. `EntryPage` can offer a homepage with
`navigation: false` without adding another public navigation entry. Do not
use `/login`, `/register`, or an external URL as a custom sign-in
destination; Identity substitutes a safe homepage. A valid explicit `next`
still takes precedence.

The module's own route remains separate. Declare language prefixes for its
public URLs through `LocalizedRoute`, including allowed query parameters.
Core supplies the shared public layout; functional modules supply its content.

## 3. Components, assets, and translations

Create `assets/components.json` containing `{}` and write the shared view in
`templates/components/notes/intro.html`:

```html
<section class="section stack stack-gap-16">
  <h1>{{ title }}</h1>
  <p>{{ description }}</p>
</section>
```

Preparation compiles the template into the module catalog. Only the resulting JSON
is needed in a package; the [authoring reference](../reference/component-catalog.md)
covers expressions, forms, and composition.

The server calls `Components::render('notes/intro', $data)`; the client calls
`TinyCat.components.render('notes/intro', data)`. Values are rendered safely
as text. Do not hand-build a second HTML implementation for the same list or
editor in JavaScript. Use `ui/*` for common elements; `publishing/*` belongs
to Social.

`assets/module.json` defines asset delivery:

```json
[
  {
    "routes": ["/notes"],
    "entries": [],
    "components": ["notes/intro"],
    "styles": [],
    "translations": []
  }
]
```

JavaScript and CSS paths here are relative to the repository root, for
example `App/Modules/Notes/assets/index.js`. `routes` selects a specific URL
prefix or the `public` or `admin` group. Use `uses` to select named
capabilities declared by their owners. Social owns `publishing.*`; a separate
module must not rely on it without an explicit Social dependency. These are
not core services. Do not copy their internal file lists.

Example `lang/cs.json`:

```json
{
  "notes": {
    "title": "Poznámky",
    "description": "Informační stránka modulu Poznámky."
  }
}
```

Add the same keys to all 12 supported languages, with matching parameters
and plurals. Declare keys called by JavaScript in the appropriate scope's
`translations`. Component translations have declarative dependencies.
This example passes translated text from the server and needs no custom
JavaScript. Do not edit generated catalogs or `assets/build/` by hand. See
the [translation contract](../contracts/translations.md) for details.

## 4. Data, migrations, and API

A module without tables does not need a schema provider. If you own data,
implement `ProvidesSchemas`, declare the `schema` provider in the manifest,
and return a map from stable stream ID to `ModuleSchema` in `schemas()`.
Specify the current version, owned tables, fresh installation, and complete
`SchemaMigration` sequence from version 1. Put files in the module's own
`migrations/` directory, declared in `resources`. The
[Notes test fixture](../../tests/fixtures/modules/notes/src/Module.php)
verifies module lifecycle; it is not a full CRUD editor example.

A fresh schema has one execution path. Direct `ModuleSchemas::install` and
signed deployment through `ModuleSchemas::synchronize` both run the
standalone executable `baseline` if declared, otherwise they run all
migration files in order. Do not declare an installation callback; a
completed installation does not repeat DDL. Signed deployment does not
need to load the new provider. An archived prefix can be an ordered
`ID => checksum` map; the resulting descriptor retains the original numeric
version and `file: null`. An archived prefix requires an executable
baseline. Do not chain it to historical data conversions or modify
published migrations.

Use your own prefix, for example `notes_entries`. The module owns the
complete record and its relationships. It does not reference universal
`content` or distinguish other owners' entities through `kind`. Where
needed, comments and attachments use real foreign keys to the module's own
entity. Do not claim ownership of core tables.

Published migration files, IDs, and checksums are immutable. Changes require
a new migration and an updated current installation schema. Fresh installs
and upgrades must reach the same state. The single `ProvidesSchemas`
contract also preserves multiple historical streams. `ModuleSchema::tables`
is the sole source of table ownership; a provider without data does not
implement an empty list. `gateRoutes` controls automatic readiness checks for
JSON routes and defaults to `true`. Declare it directly at the owner's
registration entry point; no forwarding class is needed for each stream.
MySQL accounts use `INT UNSIGNED`; account references must use a matching
type. Write your own entities and their relationships atomically. Prepare
media and metadata before the transaction and delete old files after
commit.

The mandatory framework always initializes before functional manifests.
`coreApi` declares the module's PHP contract version, currently `3`;
older API versions are rejected before PHP loads. Use `requires` for
functional module dependencies, not to activate mandatory core services.

Register the API through the supplied `TinyCat\Http\Api`. Wrap
database-backed API handlers in a schema-readiness check through
`whenReady`. The server checks authorization on every read and write.
Writes honor CSRF and the shared JSON envelope. Resources return data,
permissions, and constraints, not HTML, component definitions, or translation
IDs. See the [HTTP API](../reference/api.md).

## 5. Admin lists and modals

Follow the [administration contract](../contracts/admin-ui-conventions.md).
The module owns data selection and rules; core provides shared behavior:

- PHP and AJAX render the same list component.
- `Core\Ui\Admin\Views::listCard`, `ui/list-toolbar`, the table, and
  `ui/pagination` make up the shell.
- Search, filters, sorting, and pagination share URL state and `TinyCat.lists`.
- Creation and editing load an authorized JSON resource only when opened.
- The client's `modal(url, response, id)` builds the form through `TinyCat.ui`
  and the shared dialog factory. Hydration does not create hidden editors.
- Refreshing the list preserves drafts. Core manages history, focus,
  validation, and closing; filters use shared popovers.

See the binding contracts for
[administration](../contracts/admin-ui-conventions.md),
[modals](../contracts/modal-contract.md),
[popovers](../contracts/popover-contract.md), and
[data selection](../contracts/query-selection-standard.md).

Basic CRUD does not require a Social controller. In its manifest, the
module declares an `admin` definition with `path`, `endpoint`, `api`,
`target`, `component`, `filter`, `filterId`, `title`, and `icon`. Its
`editor` may include `creation` (the creation resource URL), `management`
(a URL with one `{id}`), `fields` (the owner's field component), `title`,
and optionally `method` and `submit`. Core's `admin-resources` loads the
resource when the editor opens and assembles the shared form. It submits
creation with POST to `api` and edits with `method` to `api/{id}`; `item.id`
in the resource identifies edits. The owner supplies authorized endpoints,
validation, list data, components, and their asset and translation
dependencies. Deletion or other domain-specific behavior needs an authorized
endpoint and corresponding declared action.

Example fragment for a module with `httpNamespace: "notes"`:

```json
{
  "menu": {"title": "example.records", "icon": "list", "order": 40},
  "admin": {
  "example.records": {
    "path": "records", "api": "records",
    "load": "Records::listing", "assets": "notes.admin", "menu": 10,
    "target": "#records-list", "component": "example/records-list",
    "filter": "example/records-filter", "filterId": "records-filter",
    "title": "example.records", "icon": "list",
    "editor": {
      "creation": "records/creation", "management": "records/{id}/management",
      "fields": "example/record-fields", "title": "example.new_record", "method": "PATCH"
    }
  }
  }
}
```

`Records::listing()` is the owner's callback returning list data. Core adds
GET `/admin/notes/records`, requires an administrator before loading data,
and calls the shared `Definitions::page()`. For special page actions,
provide an `actions` component that takes list data and renders only
triggers through `ui/modal-trigger`. Set `editor.icon` to change the icon of
the standard create button. Use `handler` only if you really need a
different HTTP flow, not to assemble a button and the shared list shell.

The module registers API endpoints and supplies the list resource and both
editor resources. Their URLs can still use `Definitions::route()`. The
fields component receives the resource data and `dialog_id`. `endpoint`
controls list reads and navigation; `api` is the write URL base, and
`target` identifies the list to refresh.

In the existing `assets/module.json`, name the matching bundle
`id: "notes.admin"`. With `routes: []`, core selects the bundle on all pages
that reference it. Explicit `routes` can also cover other pages. Keep
components and translations in that bundle without repeating the `admin`
definition there. The item-level `menu` is the integer order of the link
in its group. Without it, the page is available but has no menu entry.
PHP callbacks and menu ordering are not sent to the client. Do not write a
second `NavigationItem` contribution or register the same GET route again.

## 6. Other contributions and initialization

`contributions()` returns `Contributions`. Add only the entries you use.
Callbacks do not run during registration.

| Field | Contract and purpose |
| --- | --- |
| `navigation` | `NavigationItem`: administration menu. |
| `homepages`, `dashboards` | `EntryPage`: candidates for `/` and `/admin`. |
| `widgets`, `localizedRoutes` | `DashboardWidget`, `LocalizedRoute`: dashboard and URL languages. |
| `tasks`, `maintenance` | `ScheduledTask`, `MaintenanceTask`: tasks and maintenance. |
| `componentLookups` | `ComponentLookup`: lazy presentation metadata for shared components. |
| `settings`, `configOverrides` | `SettingsSection` and owner runtime settings; the editor derives its presentation from the same declaration (see below). |
| `notificationTypes` | `NotificationType`: notification types, hydration, and links. |
| `search`, `sitemaps`, `embeds` | `SearchSource`, `SitemapSection`, `EmbedSource`: search, sitemap, and oEmbed. |
| `health`, `temporaryDirectories` | `HealthProbe`, `TemporaryDirectory`: diagnostics and temporary files. |

Run tasks through Core/Tasks, including manual buttons and the CLI. Do not
call the work callback outside the runner. Core provides `FeedParser`
without publication rules. The module owns the import workflow and mapping
to its domain; see [Social imports](../operations/feed-imports.md).

`ScheduledTask` IDs match `[a-z][a-z0-9_.-]{0,39}`; `all` is reserved for
selecting all tasks. Default parameters are integers, and `modeOptions`
declares additional allowed parameters for individual transports. The
optional `batchOption` names a default parameter the HTTP trigger also
accepts as `batch`. Core does not know domain parameter names. Normalize
once before running selected tasks and pass the same values to history and
the callback. Reject an invalid specific target instead of running the
whole batch.

`healthAge` and `details` are lazy owner callbacks. Registration does not
read the database. `details` receives the canonical run resource. For the
shared detail view, it can add `details`: a list of entries with `title`,
optional `status` (`name`, `code`), and `rows` (`name`, `value`). Tasks
renders them in the shared modal and table. The owner can attach
domain-specific UI through `componentExtensions` on the shared
`scheduler/run-detail`. The API returns no HTML or component names. The
basic detail remains available without an active owner.

Pass task definitions as `ScheduledTask` in `Contributions::tasks`. Do not
also register the array from `definition()`. Tasks owns registration,
parameters, execution, scheduling, concurrency, locks, history, and shared
administration. Scheduler is its internal mechanism. `ScheduledTask`
remains the contract name for manually runnable work as well. A new task
needs a definition and a handler, not a separate application or history.

Health owns probes, evaluation, and alerts. `site-health` contributes to
Tasks just like `cleanup` and module imports. `Tasks/Health/Checks::scheduler`
monitors run age and errors according to lazy `healthAge`; it does not run
diagnostics. `Tasks/History::recent` supplies recent runs and excludes
selected statuses before applying the limit. Administration adapters use
`Tasks/Actions::execute`. Connect new clients to
`POST /api/scheduler/tasks/{task}/runs`. See [HTTP transport](modules.md)
for how these pieces fit together.

For runtime extensions, implement `InitializesModule`, declare the
`services` provider, and attach your policies or callbacks in
`initialize()`. Initialization does not replace installation or
migrations. Extend the account lifecycle through `ProvidesLifecycle`.
Cleanup must also work for installed but inactive owners. Simple
relationships can be cleaned up by database cascades.

An orphan-file cleanup can explicitly declare
`new MaintenanceTask('owner_file_orphans', $cleanup, whenInactive: true)`.
The default is `false`; opting in does not enable the disabled module's
normal tasks. The callback must be repeatable, bounded, and protect files
in recent preparations. Check references from all installed owners before
deleting. See the [module contract](../contracts/module-contract.md#resources-and-lifecycle)
for the requirements.

## 7. Verification and deployment

Complete the feature, including its API, UI, translations, and lifecycle.
During development, use existing targeted runners based on affected
consumers. Run the full `composer preflight` only for broad impact that
targeted checks cannot cover. Follow the
[verification scope rules](../../AGENTS.md#verification-scope-by-impact).
Do not duplicate the whole integration suite for every module.

| Area | Verify |
| --- | --- |
| Registration | Dependencies, unique IDs, side-effect-free registries, and route conflicts. |
| Data | Fresh installation, upgrade, rollback, atomic writes, and data removal. |
| API | Permissions, CSRF, other owners' IDs and kinds, and hidden or future content. |
| UI | PHP/JavaScript parity, lazy modals, drafts, mobile behavior, and existing icons. |
| Resources | Translations, asset dependencies, and per-scope budgets. |
| Combinations | The module on its own, with other modules, and after disabling without losing data. |

See [AGENTS.md](../../AGENTS.md#verification) and the
[test suite](../../tests/README.md) for commands.
`tests/quality/module-boundaries.php` and `dependencies.php` enforce
boundaries; `module-catalog.php`, `module-resources.php`, and
`runtime-registries.php` check metadata and resources. Refresh inventory
with `python tools/assets/ui-inventory.py`.

A module can ship in a distribution, as a standalone ZIP, or as a manually
added directory. Copying the directory makes it visible as disabled in the
module manager without executing PHP. Only an explicit operation in the
module manager installs its schema and activates it. The
[operations guide](../operations/module-deployment.md) covers CLI commands
and signed packages. Use the [Laragon environment](local-environment.md)
for live local verification; destructive scenarios belong in isolated
fixtures.

<a id="8-samostatný-instalační-zip"></a>

## 8. Standalone installation ZIP

```powershell
php tools/release/build-module.php --module=modules/Notes --version=1.0.0 --output=.work/releases/modules
```

The builder verifies the manifest, providers, resources, and migrations.
The ZIP contains root `package.json`, `module.json`, and the module files.
The package descriptor records the ID, package version, minimum PHP and core
versions, checksums of all files, and immutable migration history. Package
version is independent of core version. The default minimum core version is
the builder's current version. Lower it with `--minimum-core=X.Y.Z` only
after verifying compatibility with all contracts the module uses.

An administrator opens `/admin/modules`, selects **Upload module**, and
confirms PHP code access to the application. Upload only trusted packages:
checksums verify integrity, not authorship. The maximum ZIP size is 32 MiB;
PHP and the web server may impose lower limits. The first upload only
registers the module as disabled. Enabling it installs its schema and
attaches runtime contributions.

For the equivalent installation and activation commands, see
[Standalone modules and updates](../operations/module-deployment.md#standalone-modules-and-updates).

A newer ZIP with the same ID, directory, and namespace updates the standalone
module, preserves its activation state and data, and runs new migrations
for its installed schema. It must not change historical migrations. The
update uses the same lock, maintenance mode, journal, and recoverable backup
as the updater. Disabling preserves data; the manager does not offer a
destructive uninstall. The online catalog uses the same installation and
recovery mechanisms. See the
[operations guide](../operations/module-deployment.md#online-module-catalog)
for the procedure and signature rules.

The local registry `App/module-packages.json` supplements the signed
distribution. Do not edit it by hand. A core update preserves standalone
modules and rejects file collisions. A module shipped directly in a
distribution is updated through the distribution updater, not a standalone
ZIP. Build standalone core with `build-update.php --assembly=core`;
`--active=` leaves all available optional modules disabled.

## Shared inventory of available modules

Full platform builds and development checks read manifests directly from
`App/Modules/*/module.json`; there is no second central list to edit. A
standalone module build selects its manifest and transitive dependencies.
The inventory reads only JSON and does not execute module PHP. It also
determines availability in the module manager. Discovering a module does
not activate it. Activation remains explicit in `App/modules.php`, the
distribution plan, and the installed package registry.

## Settings without client registration

For typical admin lists and editors, use an `admin` declaration; see the
[administration contract](../contracts/admin-ui-conventions.md#declared-list-and-editor-wiring).
The owner still implements HTTP handlers, queries, permissions, and
specialized UI.

The module contributes a lazy `SettingsSection` through
`Contributions.settings`. Its callback returns a section with `label`,
`icon`, and `fields`. Each field has `key`, `type`, `label`, and if
needed, `default`, constraints, `help`, `placeholder`, or `span`. Declare
translatable `label`, `help`, and `placeholder` values as
`['t' => 'owner.key']`. Core translates them for server consumers and
preserves the expressions for client components. Literal text is also
supported. Sections in the same group merge; each field key has one owner.

Core Settings derives one `ComponentLookup` named `settings.metadata` for section
labels, field presentation and format examples. Owners are evaluated once per
lookup operation. PHP and browser components share the result, including inferred
translation dependencies; values, defaults, options and callbacks stay outside
this presentation catalog. Forms and dialogs are created only when opened.

`GET /api/settings/editor` still returns authorized data and constraints
without HTML, translation keys, or component definitions. The shared
resource loader fetches current values only when the editor opens. The
module does not need `settings-presentation.js` or to repeat translation
dependencies for these labels in the asset manifest. It still owns the
catalogs and definitions. Core does not know its name or settings keys. A
disabled or missing owner contributes no section or presentation metadata.

### Settings values and private storage

`Core/Settings/Sections::normalize` validates values for both initial installation
and later saves. An optional `normalize` callback receives the already validated
value and returns `[value, storageType]`. It must not rebuild its field definition
or call the HTTP administration layer. Use `group` with `fields` for nested data;
partial writes retain omitted children and blank passwords, while unknown children
are rejected. Use `flags` with `options` for a complete named checkbox selection;
omitted flags are false.

`password` fields are private automatically; other fields may declare
`sensitive: true`. A group containing a private child is also private. The editor
removes private values recursively and the settings list returns private entries
as `null`. Technical writes outside the editor must call
`Store::setSetting(..., sensitive: true)`. The existing `autoload = 0` flag keeps
private values out of the shared cache. The cache contains only their names so
unknown ordinary keys still use their fallback without an extra database query.
Changing an existing field's sensitivity requires an explicit data migration.

Saves validate before writing and commit atomically. A failed deferred effect
returns `settings_post_commit_failed` with `details.committed = true`, preserving
committed values and file references rather than claiming complete success.

### Public search presentation

`SearchSource` declares a translation key in `label`, a lazy search callback
returning `items`, `cursor` and `done`, and optionally a suggestion callback.
Use named arguments for `minimum`, `suggestMinimum`, `order` and `icon`.
Core normalizes and bounds input and consumes one technical budget for the
whole request. It owns CAPTCHA and `/api/search/challenges`; do not register
a challenge endpoint or attach the same rate-limit callback to every source.
The optional `authorize` callback checks source-specific access before its SQL;
it does not own the shared request budget. SQL, visibility and cursors stay with
the module. Stateless search feeds call `Search::guard(stateless: true)` before
selecting data, sharing the IP ceiling without authentication or CAPTCHA state.
Account search allows 900 attempts per hour independently of Social reputation;
autocomplete allows 120 per minute and guests 120 searches per five minutes.

An existing `SearchSource` can declare named `icon` and `render` arguments.
The optional renderer accepts the selected canonical items and returns HTML
rendered through the owner's shared component catalog. It is lazy and used only
by the public HTML search page, never by registration, suggestions or JSON query.
Do not rerun candidate selection in it; batch-hydrate only the selected visible
IDs if rich cards need additional data. Keep canonical API items free of HTML,
component names and translation identifiers. Sources without a renderer use the
core identity rows. Core derives source navigation and cursor links from the same
active registrations; no extra endpoint or sidebar registration is necessary.
For other public pages, `Page::render` accepts `navigation` entries with `label`,
`icon`, `url`, `active` and renders the same responsive public workspace.


### Dashboard widgets

Add `DashboardWidget` entries to the existing `Contributions.widgets` collection.
No second endpoint, registry or core domain switch is required. For example, a
shop owner can supply a bounded order list lazily:

```php
new DashboardWidget(
    'shop.recent-orders',
    static fn (): array => DashboardData::recentOrders(limit: 5),
    order: 40,
    type: 'list',
    title: static fn (): string => Localization::t('shop.recent_orders'),
    icon: 'file-text',
    visible: static fn (): bool => Access::canViewOrders(),
)
```

Here `DashboardData` and `Access` belong to the example shop module. The callback
returns `['items' => [['label' => '...', 'url' => '/admin/...', 'detail' => '...',
 'time' => '...']], 'url' => '/admin/...']`. The owner controls SQL, permissions,
ordering, formatting and translations; the host controls the frame and responsive
layout. Do not fetch orders during registration or add shop tables to core.
Metrics and status widgets use the same registration. The custom type accepts an
owner component-rendered body where a standard type is insufficient. See the
[dashboard contract](../contracts/admin-ui-conventions.md#registered-dashboard-widgets-and-cache-diagnostics).

Statistics can instead join the core selector through `Contributions(statistics:
[new DashboardStats(...)])`. Supply a stable owner-scoped ID, translated group
label, lazy `load` callback and metadata-only `fields` callback. The loader returns
`['items' => [['key' => 'orders', 'value' => 12]], 'url' => '/admin/orders']`;
`fields` returns `['orders' => ['label' => ['t' => 'shop.orders']]]`. Counts stay
canonical integers; the shared component catalog owns their labels. Registration
and field metadata must not execute SQL. Add `visible` for narrower authorization.

## Provider kinds and translation ownership

The manifest accepts exactly `routes`, `schema`, `contributions` and `services`.
Settings, tasks, navigation and health checks are typed contributions; they are
not separate provider kinds. Metadata and runtime validate the same contracts.

Translation-source ownership uses `<module-id>/translations` and
`<module-id>/emails`, independent of the PHP namespace leaf. Different modules
may both end their namespace with `Billing`. Their actual message keys must
still have distinct ownership and keep the translation-contract locale parity.
This internal source identity does not rename application or email message keys.

## File attachments

See the [file capabilities and lazy owner purposes](../contracts/files.md) for attachment policy, private documents, reference protection and module examples.

## Export definitions

Owners declare lazy `Contributions(exports: [...])` entries using `ExportDefinition`.
Core supplies PDF/CSV/XLSX generation and download/temporary/stored output lifetimes;
see the [export contract and module example](../contracts/exports.md).
