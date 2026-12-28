# Shared UI rendering


Components shown on initial load and through AJAX share one source for their
HTML structure: `App/Modules/<Name>/assets/components.json` or
`App/Core/Ui/assets/components.json`. PHP renders it through
`Core/Ui/Components`; the browser uses
`App/Core/Ui/assets/runtime/component-renderer.js`. Public content remains in
server-rendered HTML and does not require JavaScript.

Individual core services and functional modules own definitions. The
component prefix (such as `users`, `status`, or `publishing`) is not a
module activation ID. Catalogs define elements, conditions, repetition,
safe value bindings, translations, and component composition. They contain
no executable PHP or JavaScript. Change a component's definition rather than
adding a second HTML implementation.

Core also shares table headers (`ui/table-head`) and hidden filter state
(`ui/filter-state`). The module declares the actual columns, fields, and row
contents; the common structure does not require a new renderer operator.
Social uses publication components directly for reactions and comments,
without intermediate `status` adapters. It supplies import-run details as
standard sections through `ScheduledTask::details`; the shared scheduler
uses the same renderer for those details, diagnostics, and cleanup.

## Responsibilities

`Social/Site/PublicPages` prepares the current social feed and renders
`site/public-page`; the client uses the same structure. Resources prepare
canonical data before rendering, including batch preloads. Catalogs own the
HTML wrappers for the dashboard, scheduler list, and domain exports. A
direct link to a bot detail redirects to the list page with a resource
fragment. Shared dialog history handles opening, reload, and Back/Forward.

The setup wizard uses one catalog, `Core/Installation/assets/components.json`,
for steps, fields, and page content. `Installation/Pages::prepare()` assembles
explicit inputs before rendering. Only the table step checks the database.
The handler contains no HTML. Shared `Core/Ui/Document::frame()` receives
prepared `Markup`, locale, and assets without requiring a completed
installation. Installer JavaScript submits forms but does not define their
structure again.

Access pages, the public surface, administration, and setup all use the same
HTML document, `Core/Ui/templates/document.php`. `head.php` only supplies public
metadata; it does not open the document or deliver assets. `Document::frame()`
does not load settings, accounts, sessions, or databases itself. The caller
passes attributes, metadata, assets, flash messages, and any analytics
consent. Sign-in, recovery, and account pages use `Core/Ui/AccessLayout`
without public-surface data. Authentication has its own client module without
the account or avatar editor. See the [public surface contract](../contracts/public-surface.md)
for availability and asset selection. `DocumentData` prepares the public
header, footer, and consent from explicit inputs. The public shell receives
prepared fragments.

New form and content structures belong to the owner's catalog. Do not retain
a PHP template as a pass-through wrapper that only calls another renderer.
Pass inputs explicitly; do not add `get_defined_vars()`. Add renderer
operators only when multiple consumers have a documented need. Put complex
calculations in data preparation.

Account pages call `users/auth-content`, `users/logout-page`, and
`users/account-home` directly from Identity's catalog. Sign-in, registration,
and recovery share `users/auth-content`, which composes `users/auth-form`
or `users/recovery-form`. Pages and dialogs use the same form.
`Resource::authenticationForm()` prepares canonical inputs before rendering.
Password recovery uses shared fields and `ui/captcha` without assembling
trusted HTML strings.

The settings editor owns its structure in
`Core/Settings/assets/components.json`. The controller prepares values,
attributes, and formatted options. Only `settings/sections` and
`settings/field` produce field, preview, and group HTML. The form and dialog
still use shared factories and draft protection. The owner declares supported
nested fields using `fields` inside a SettingsSection field. Mail, for
example, owns SMTP subfields, including defaults and restrictions. The resource
recursively strips labels, callbacks, and defaults and clears passwords.
Core Settings derives a `ComponentLookup` for labels and presentation metadata
from registrations, including subfields. Translation expressions stay in
the component catalog rather than being sent as JSON in an HTML attribute.
JavaScript does not maintain a second list of SMTP fields or labels.
`fields` describes the editor; it does not change server rules for storing or
validating the composite SMTP value.

- `App/Modules/<Name>/src/Resource` prepares canonical JSON data, including
  permissions, safe URLs, and form constraints. Presentation owns translated
  labels; the resource returns no HTML or CSS instructions.
- `App/Modules/<Name>/src/Views` composes components on the server. It fetches
  data beforehand; templates do not query the database or decide permissions.
- Client modules take the same data and attach behavior. For content shared
  with the server, they call `TinyCat.components.render()` rather than
  constructing a second DOM implementation.
- The remaining PHP partials compose pages or render server-only fragments.
  Client dialogs without a server counterpart have one client composition
  and use the shared field, avatar, and modal shell.
- The API handles authorization, validation, and writes. Hiding a button is
  not a permission check.

`Social/Posts/Resource` and `TextResource` prepare canonical data and the
presentation of posts and comments. Server composition runs shared batch
preloads before rendering. `Resource::preloadPosts()` and `preloadComments()`
receive the user explicitly; `Feed` row selection does not load reactions
using global sign-in state. `TextResource` prepares text segments and splits
them into text and tags once. `ImageStorage` owns attachment URLs, `ViewData`
owns captions, and `StructuredData` owns JSON-LD. The HTTP action reads
uploads through `Request::files()`.

Client modules register `result`, `hydrate`, `init`, and any navigation
behavior through `TinyCat.modules`. Each relevant module owns posts, profiles
and following, search, notifications, or the sidebar. Shared services handle
dialogs, focus, validation, and other UI behavior. HTTP forms share their
lifecycle through `TinyCat.forms.request`, including deduplication, restoring
controls, and cancellation.

## Installed build

The release builder compiles assets into a signed
`assets/build/manifest.json`. `Support/CompiledAssets` reads them through
shared `Modules/DeploymentIdentity`, which verifies module selection, the
package registry, and availability of the selected generation. JSON API and
mail translation reads verify server catalogs and components independently
of browser assets. A later client request cannot reuse this narrower check:
it must verify the locale index and all its delivery variants. HTTP never
compiles or publishes a fallback.
A missing or invalid build requires explicitly rebuilding the assets.

The main manifest points to an immutable client index for each locale. Each
scope stores shared triggers and editor styles once; the locale index stores
raw/min editor scripts and the catalog variants. The server verifies the
index hash and all referenced URLs for the active scope. Browsers still receive
the same complete descriptor in the catalog script. Old inline manifests remain
readable. Cleanup follows the index references of current and rollback builds
and stops before sweeping if a referenced locale index is corrupted.

After synchronizing changed sources, run `php App/Console.php assets` in the
target installation. It uses the same compiler as releases without Composer
or development tools, with standard maintenance mode, backup, and journaling.
See [local development](local-environment.md#building-assets-during-development)
and [module deployment](../operations/module-deployment.md).

## Client lifecycle

Shared services work without implementations in `tinycat.js`.
`ui/dialogs` owns the dialog stack, focus, viewport, confirmation, and JSON
resource loading. The registered domain module supplies the dialog resolver.
`core/navigation` restores history based on module registrations; it does not
know Users or Status endpoints. `ui/form-state` guards drafts through an
explicit confirmation callback.

`core/lifecycle` initializes services once and hydrates new DOM roots as they
appear. Module renderers hydrate first. Forms are snapshotted only after
controls are created. Removing a dialog calls `dispose`, which cancels form
work. DOM and icons each have one implementation in `core/dom` and
`core/icons`. The component renderer uses these primitives directly, with no
reverse dependency on `ui` widgets.

Core shares generic forms, tables, pagination, and the modal shell. Identity
owns account components; Notifications owns the inbox. Social owns social
cards, discussion, the post editor, and the bot UI. Another module must
explicitly depend on Social to use those components.

## PHP and JavaScript value parity

Server and client share component scalar rules: numeric zero, including
`0.0`, is false, while the string `"0"` is true. Text conversion retains
PHP behavior (`true` → `"1"`, `false` and `null` → empty text), and lookup
does not discard the numeric key `0`. Explicit text conversion serializes
arrays and objects as JSON. Numeric `eq` treats ints and floats alike but
does not convert numeric strings to numbers. Parity regressions use
`tests/fixtures/component-contexts.json`. See the
[catalog reference](../reference/component-catalog.md) for operator syntax
and allowed properties.

## Security and transport

Application resources return JSON according to the
[API contract](../reference/api.md). Component definitions are a static part
of the page, not HTML API responses. There is no `?view=html` switch. Text is
escaped; the client must not insert untrusted text as HTML. Both interpreters
reject executable elements, event attributes, and disallowed URL schemes.

Client-side modal slots accept only actual DOM nodes. For internal
composition, the server requires explicit `Core/Ui/Markup` from an already
rendered template. Plain API strings or user text are not trusted slot content.

## Verification

`tests/frontend/modules.cjs` loads the actual serialized definitions
delivered by the PHP page. For the same fixtures, it compares elements,
attributes, and text from PHP and the client, including guest and authenticated
states, avatars, media, forms, and modals. The comparison normalizes the CSRF
token and sprite version.

`tests/presentation/components.php` verifies administration against an isolated
MySQL fixture, including administrator locking, correct actions, and rejection
of unsafe attributes or slots. `tests/quality/render-only-partials.php`
checks dependencies of the remaining partials. HTTP contracts check that
responses contain only JSON; query budgets check the number of database queries.

Old removal-manifest entries may be necessary for supported updates. Do not
remove an entry just because the source file no longer exists.

## Frontend asset ownership

Shared infrastructure lives in `App/Core/Ui/assets/runtime`, UI primitives in `App/Core/Ui/assets`, and domain controllers, component definitions and styles in `App/Modules/<Name>/assets`. Each asset manifest declares route scopes, entry points, component roots and styles. Local side-effect imports declare JavaScript dependencies; `Support/AssetGraph` validates and orders them, rejects cycles and builds classic script bundles without a browser module waterfall.

Owner manifests define stylesheet order; there is no central CSS import index. Selected styles are composed into one CSS asset. Pages receive four JavaScript assets: shared runtime, selected component definitions, locale catalog and application bundle. Public, administration and installer scopes include their own dependencies. Release compilation produces immutable content hashes and raw/minified variants; source deployments explicitly compile the same graph before HTTP delivery.

Minification preserves selector whitespace and opaque HTML attributes/protected blocks.
The dependency-free JavaScript minifier is conservative: class syntax keeps the
source intact rather than guessing grammatical slash contexts. Raw and minified
variants remain available through the same asset lifecycle.

Owner features may declare `defer: {"resources": ["/api/users"], "selectors": ["[data-avatar-upload]"]}`.
`resources` contains same-origin API path prefixes, matched on segment boundaries;
`selectors` identifies inline controls requiring the feature. Deferred features keep
their own entries, component roots, translations, styles and `uses` dependencies.
They are excluded from the initial selection and combined into one additive editor
payload per delivery scope and locale, plus an optional stylesheet. Sources and
component definitions already delivered initially are excluded from that payload.
Dependencies explicitly selected by an initial feature remain eager.

The locale script declares the immutable editor URLs. The common resource-dialog
loader waits for the authorized JSON response and then for matching editor assets,
while retaining request cancellation and draft guards. Inline editors request the
same payload during hydration. Concurrent requests share one load; failed network
loads can retry. Late modules initialize once and hydrate the existing document,
preserving current field values. JSON resources never carry asset URLs or UI definitions.
The release compiler and explicit installation rebuild use the same selection. Component
catalog URLs remain independent of language. `ClientAssets`' complete selection is
used by source reachability and translation checks, including deferred code.

Choose targeted checks from [the test guide](../../tests/README.md) for the affected consumers. Frontend scenarios exercise source fixtures, compiled/minified delivery, scoped ownership and parity. `tests/assets/graph.php` checks graph ordering and invalid imports; a full preflight is required only for the broad integration scope defined in [AGENTS.md](../../AGENTS.md#verification-scope-by-impact).

`php tools/assets/asset-report.php` reports release payload sizes for each scope, using the largest locale and the sum of separately gzipped minified JavaScript responses. Icons are reported separately by the browser and are outside the JS/CSS budgets. `--check` rejects unreachable JS/CSS sources, changed scopes and exceeded limits from `tests/fixtures/asset-budgets.json`. Limits allow approximately 15% growth rounded up to KiB; changing them requires reviewing the size report. This detects unreachable files, not unused branches or selectors, which require behavior-aware review.

The shared Unicode/byte constraint implementation is exported as
`ui.form-constraints`; editors opt in through their asset manifests. The generic
form transport retains only its validation hook.

## Page composition and test data

A module's `Pages` handler prepares data before rendering. `Core/Ui/Page`
selects the public or administration shell. `Core/Ui/DocumentData` prepares
metadata, assets, and account data, and `Core/Ui/Document` provides the shared
document. `Core/Ui/View` renders templates. `View::part('Module/name', $data)`
loads only that module's partial from `templates/parts`, with explicit inputs.

## Client asset scopes

Manifests distinguish shared UI, public features, and administration. The
`public` scope is for genuinely shared public elements such as the header
and search. Each feature declares its own paths: Social loads its feed,
profiles, and public navigation only on `/`, `/social`, `/status`,
`/author`, and `/tag`. Sign-in, rules, announcements, and shared search do
not need those resources.

Declaring specific paths also creates separate release build scopes. Verify
changes in both source and compiled/minified variants. The same selection
determines JavaScript, CSS, component definitions, and client translations.

Tables are declared by the named capability `ui.tables`. Administration and
setup use it automatically; other owners can opt in explicitly via `uses`.
List pagination and filter chips belong to the admin scope. Admin entry
points load admin filter handlers, not the shared form helpers. Shared
form and dialog transport remains usable on both surfaces without any admin
consumers.

To create a visual fixture for an isolated test installation, run
`php tools/data/demo-import.php --profile=small --users=120 --prefix=demo --ui-fixtures=1 --anchor="YYYY-MM-DD HH:MM:SS"`.
It requires GD/WebP and adds offline avatars, text and image posts, account
states, and disabled bot sources with run history. Source URLs use the
reserved `example.invalid` domain; imports stay disabled. See the
[benchmark guide](../performance/benchmark.md) for general import and
resume rules.

### Shared document preparation

`DocumentData::base` prepares session data, identity, client attributes and assets
for each surface. Access pages do not load public menus or the inbox. Public
preparation adds its header, footer and consent. Theme templates receive the
canonical metadata in `document` and shared frame data in `frame`; metadata is
not flattened into separate `metaTitle` or `metaImage` aliases.
`Document::frame` remains a pure renderer. HTML responses use `Document::respond`
to apply the prepared `minifyHtml` flag once on every surface, including setup.
The finalizer reads no settings or database. Setup derives this flag from pure
configuration; normal surfaces prepare it through their runtime policy.
The canonical metadata also carries `prev`, `next` and language `alternatives`;
client navigation replaces these links together with the rest of the head.

Admin definitions are immutable snapshots per resource revision and asset scope.
SQL sorting uses `Database/Query::sortOrder` with explicit normalized input;
presentation owns query-string selection, headings and navigation URLs.
Client request cancellation supports DOM owners and named dialog slots. Form
submission retains its distinct deduplication and write semantics. Account title
presentation belongs to Identity, CAPTCHA refresh to Security, and DOM traversal
including its root is part of the shared DOM helper.

The setup scope now includes the root-inclusive DOM utility in the common DOM
runtime. Its gzip JavaScript budget gains one 256-byte allocation (16,896 to
17,152 bytes); it still serves four scripts and one stylesheet. Other delivery
budgets remain unchanged. CAPTCHA provider code keeps its existing public scope;
the common transport imports only the small Security-owned refresh operation.
