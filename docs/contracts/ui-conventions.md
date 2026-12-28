# UI component and style conventions

## Contents

- [One source of structure](#one-source-of-structure)
- [Registered presentation metadata](#registered-presentation-metadata)
- [CSS ownership](#css-ownership)
- [Order and variants](#order-and-variants)
- [JavaScript names and responsibilities](#javascript-names-and-responsibilities)
- [Form helpers](#form-helpers)
- [Checks](#checks)
- [UI scale](#ui-scale)
- [Shared theme surfaces](#shared-theme-surfaces)
- [Form help](#form-help)
- [Typed inputs and validation](#typed-inputs-and-validation)
- [Settings presentation](#settings-presentation)
- [Flash messages and transient toasts](#flash-messages-and-transient-toasts)
- [Code presentation and copying](#code-presentation-and-copying)
- [Public workspaces and search presentation](#public-workspaces-and-search-presentation)
- [Responsive layout boundary](#responsive-layout-boundary)
- [Status decoration](#status-decoration)
- [Link decoration](#link-decoration)
- [Neutral interaction surfaces](#neutral-interaction-surfaces)
- [Client lifecycle and form boundaries](#client-lifecycle-and-form-boundaries)
- [Account avatar fallback](#account-avatar-fallback)
- [Component sizes and global scale](#component-sizes-and-global-scale)

The [shared modal contract](modal-contract.md) applies to all modals, including
record creation, local helper dialogs, and the distinction between filters and
modals. The build and the shared lifecycle/factory API enforce it.

The [shared popover contract](popover-contract.md) applies to interactive anchored
panels. Notifications, filters, and contextual actions share a controller and surface.

Regenerate the current [inventory](../reference/ui-inventory.md) with
`python tools/assets/ui-inventory.py`. It includes definitions, dependencies, PHP
templates, UI services, CSS classes, manifests, and routes for individual styles.

## One source of structure

The [component reference](../reference/component-catalog.md) describes catalog
syntax, editor schema, and boundaries between handlers, resources, and components.
The build rejects unknown node instructions, invalid combinations, and incorrect
operands and reports the exact source path. A component does not require its own file.

Repeated links to specific content have accessible names that combine their
purpose with the target context. For actions, use `ui/action-label` and the shared
post context, which also includes an ID to distinguish identical authors and
excerpts. “Comments,” “Embed,” or a number alone is not enough for repeated links.
A public profile and account management are distinct purposes.

Visible text remains part of the accessible name. For numeric links, add purpose
and context with `.sr-only` next to the actual count instead of replacing it with
a static `aria-label`. The name then updates after AJAX changes. Icon and image
links may use `aria-label`; date links include the visible date and post context.
The comments link has the same canonical URL on a page and in a modal; the shared
loader manages scrolling within the modal.

`node tests/frontend/link-labels.cjs` checks PHP and client rendering, identical
excerpts, missing context, count changes, and axe-core rules for link names.
It runs in WebKit at mobile and desktop widths in three languages.

Empty lists use `ui/empty-state`. Set `compact: true` for sidebars and
autocomplete; do not make separate empty-state messages. Empty results, help,
and request failures are distinct states: `ui/empty-state`, `ui/notice` with
tone `info`, and `ui/notice` with tone `danger`. `ui/notice` takes a simple
`label` or structured `title`, `description`, and `detail`. Preserve both uses:
site health and updates use the structured variant. Tones `critical` and `ok`
are equivalent to `danger` and `success`.

Display stored avatars with `ui/avatar`; clickable controls can use
`ui/avatar-content` inside a custom button. The shared `--avatar-radius` token
determines shape, including on profiles and upload previews; do not add local
circular variants. The upload editor owns the draft image and both avatar editing
entry points use the same resource editor.

`ui/table-head` builds table headers from `columns`: every column has a
`label`, sortable columns also have `order`, and regular columns may supply
`attributes.class`. All header cells use `scope="col"`; without an order, plain
text replaces the sort link. Core owns the `th` cells, `aria-sort`, and composition
of `ui/sort-heading`; the owner provides order and URL.
Static columns and bindings stay in the owner's catalog. The existing
`sortHeadings()` prepares sorting data. Do not duplicate column definitions in
the API or JS. `ui/filter-state` renders hidden search and paging state for filter
forms from `q` and `per_page`; `ui/filter-attributes` supplies form attributes.
The feature owns specific fields, parameter names, and permissions.

Avatar rows use `.identity-row` and `.identity-copy` from shared
`identity-rows.css`. The `identity-row-compact` variant sizes the avatar from
`--control-height-compact` (2.25rem), and the regular variant uses
`--identity-symbol-size` according to the identity rows. `identity-copy-truncate`
serves single-line previews. `identity-row-inset` removes padding when nested in a
larger row. Modules do not define hover, typography, and layout independently.

Simple menu items use `ui/menu-item`: `label`, optional `icon`, and `attributes`
with the `context-menu-action` class. The panel uses `popover-panel menu-panel`;
core controls padding and consistent item appearance. `href` selects a link;
otherwise the item is a button with an explicit `type`. Actions and filter links
share the same core style; `aria-current="page"` marks selection and `is-danger`
marks destructive actions. Owners supply URLs, permissions, and action attributes;
the shared popover provides the frame and interaction.

Option switchers use the core component `ui/switcher` and capability `ui.switcher`.
The owner supplies `label`, `role`, an optional `class`, and `items` with `label`,
optional `icon`, and `attributes`. An item with `href` is a link; otherwise it is
a button with explicit `type="button"`. Navigation uses `aria-current="page"`;
buttons use `aria-pressed`. Domain URLs, actions, and persistence stay with the
owner. The surface has no outer padding; item dimensions use shared control tokens.

Controls for loading the next page use `ui/load-more` and `load-more.css`.
The module provides attributes for its loader and translated labels. The frame
contains both the button and loading state; remove the entire frame once there
are no more pages. Informational notices use `alert-info` and shared status
decoration. The cookie bar uses shared radius and shadow tokens.

Author components under the owner's `templates/components/` directory using the
[HTML syntax](../reference/component-catalog.md#html-authoring). The output is the owner's `assets/components.json`.
PHP and JS render the same catalog. Compose specific content from these components
rather than independently reimplementing the same structure.

`tools/quality/ui-contracts.php` runs for every asset build. It rejects duplicate
JSON keys including in nested objects, duplicate component names across catalogs,
exact copies of definitions under other names, and missing static `component`
or `use` references. For identical structure, use an existing component or a
wrapper that composes it with its own inputs. Recursive structures such as
comment trees are allowed; their termination depends on the input data.

## Registered presentation metadata

A named `ComponentLookup` in `Contributions.componentLookups` supplies a lazy map
from identifiers to presentation fields. A component definition uses `catalog`
and `field` with `lookup` or `options`; the shared loader expands references into
ordinary `cases` before PHP rendering and client delivery. Translation nodes from
the catalog thus become client translation dependencies. The catalog is built
only from currently selected registrations. Unknown historical IDs use the
declared `default`.

The scheduler derives icon, name, and schedule from `ScheduledTask.admin`.
Optional `cadence` gives a short schedule description and `optionLabels` owns the
parameter translation keys. Core components must not list specific module tasks
or their parameters. Adding or removing a module changes registrations, not the
scheduler template. Building metadata must not run SQL, the runner, normalization,
health callbacks, or task-detail hydration. Domain APIs still return only canonical
data without icons, components, or translation identifiers.

## CSS ownership

| Owner | Content |
| --- | --- |
| `App/Core/Ui/assets/styles` | Generic elements, layout utilities, fields, buttons, cards, tables, pagination, modals, menus, tooltips, and toasts |
| `App/Modules/Social/assets/status/styles` | Feed, composer, statuses, comments, and author metadata |
| `App/Modules/Social/assets/users/styles` | Public profiles and relationships |
| `App/Modules/Social/assets/site/styles` | Social layout and sidebar |
| `App/Core/Identity/assets/styles` | Own account, avatar, and user menu |
| `App/Core/Notifications/assets/styles` | Notifications page and menu |

Other modules keep ownership of their existing styles in the same way. Each style
is declared by a manifest in its directory. `php tests/quality/ui-contracts.php`
enforces this boundary.

The installer, diagnostics, and updates all use shared `result-list.css`, so it
stays in UI. Both the public feed and moderation previews need status author
metadata. The account editor and avatar are accessible from the public site and
administration; do not scope their styles only to public profile URLs.

The installer uses shared `result-list`, `result-item`, `badge`, `check-card`,
and layout utilities. `aria-current="step"` marks the active step; language options
retain native radio buttons. The installer has no CSS of its own.

Public modules declare paths that use their components. Shared account and
navigation dialogs have their own common scope; their use does not warrant bundling
all domain assets into every public page.

## Order and variants

The owner's manifest selects files and order for the relevant routes. Shared UI
loads before feature-owner assets; `uses` declares additional dependencies.
There is no central CSS index or parallel ordering list. Root `assets/` contains
only generated public build output. Source images, icons, CSS, and JS stay with
their owners; shared delivery publishes only allowed assets with a content hash.
The shared compiler rewrites relative CSS URLs in explicit builds and releases
so theme directories are portable. HTTP uses only the installed build.

Name files after component families and, where appropriate, variants:
`fields.css`, `table-identity.css`, `pagination-desktop.css`, and
`modal-workspace-desktop.css`. Do not use numeric prefixes: the import index,
not the filename, determines order. A `-mobile` or `-desktop` suffix describes an
actual breakpoint in the file. Do not name a file after its first selector
when it contains a broader group of related rules.

For example, `notification-items.css` styles a nonempty notification list,
`notification-badge-mobile.css` the mobile badge, and
`profile-layout-desktop.css` the desktop profile layout. `status-content.css`
contains media, reactions, and comments; `status-editing.css` contains their forms,
editor, and change history. `home-feed-switch-mobile.css` contains the mobile
feed switcher variant.

A component may have separate blocks for base styles, states, and breakpoints.
Separate files for some variants preserve their original cascade position.
Do not merge them just because they share a selector name. File moves must pass
`node tests/frontend/styles.cjs`, which compares rule content and order. A pure
move does not change the baseline. For an intentional visual change, adjust it
only after reviewing affected rules and verifying browser rendering.

Define colors and general dimensions through `tokens.css`. Spacing shares the
`--space-*` scale in `rem`: the numeric part represents a multiple of a quarter
`rem` (for example, `--space-2` is `0.5rem` and `--space-3-5` is `0.875rem`).
Core utilities, cards, and module layouts use it. Controls use the existing
`--control-height*` and `--control-padding-*` tokens for their purpose.
Use `rem` or `em` for specific widths, heights, and content padding so they track
`--ui-scale`, density, and user text size. Reserve fixed pixels for fine borders,
decorations, and deliberate viewport breakpoints, not ordinary spacing or UI sizes.

The shared component and its named variants control the modal frame; the module
owns its content. A standalone embed document keeps its existing visual variant
and separate stylesheet. It does not load the entire application's CSS.

## JavaScript names and responsibilities

JavaScript uses the same convention of naming by actual responsibility. Location
distinguishes general services in `App/Core/Ui/assets/runtime/`, shared UI behavior
in `App/Core/Ui/assets/`, and domain behavior in the owner's assets. Imports and
manifests determine loading and initialization order. Shared service paths in the
table are relative to `App/Core/Ui/assets/`.

| File / role | Responsibility |
| --- | --- |
| `runtime/api-client.js` | JSON transport, CSRF, and API responses (`TinyCat.api`) |
| `runtime/request-lifecycle.js` | Request ownership, cancellation, and rejection of stale responses |
| `runtime/component-renderer.js` | Rendering the declarative catalog to DOM |
| `component-builders.js` | Building fields, buttons, tabs, and editor dialogs |
| `form-requests.js` | Submitting and binding form requests |
| `ajax-bindings.js` | Delegated AJAX forms and links, autosubmit, and passing results to modules |
| `form-state.js` | Validation, dirty state, and draft protection |
| `confirm-actions.js` | Action confirmation |
| `list-navigation.js` | Navigation, filters, and list refresh |
| `content-updates.js` | Content replacement with the proper dispose/hydrate cycle |
| `image-uploads.js` | Preparing images for upload |
| `avatar-rendering.js` | Avatar rendering and fallbacks |
| Module `controller.js` | Data handling, DOM updates, dialogs, and module lifecycle |
| `site/views.js` | Building sidebar and rich-text DOM only |
| Module `index.js` | Entry point, imports, and module registration |

Name specific behaviors precisely: `bots/workspace.js`, `site/sidebar-data.js`,
`site/sticky-sidebars.js`, `site/page-navigation.js`,
`Core/Ui/assets/global-search.js`, `Core/Identity/assets/avatar-editor.js`,
`status/feed-loader.js`, `status/form-context.js`, or `status/form-actions.js`.
Core paths are relative to `App/`; Social paths to `modules/Social/assets/`.
Do not name a file `views.js` if it manages requests, polling, or data changes.

Renaming a file does not itself change service names, `TinyCat.*` APIs,
registrations, DOM attributes, or endpoints. Public embed scripts `embed.js`
and `embed-frame.js` retain their paths. Historical audits and updater lists of
removed paths remain records of their time.

The [generated inventory](../reference/ui-inventory.md) lists all JS files,
direct imports, and entry points.

## Form helpers

The `ui/component-builders.js` helpers `field(label, name, value, type, attributes)`
and `select(label, name, value, choices, attributes)` support additional HTML
attributes such as `required`, `disabled`, `aria-describedby`, and `data-*`.
Additional attributes override defaults; `class` is added to the base `input`,
`textarea`, or `select` class, with duplicates removed. The input object is not
mutated. Existing calls without attributes remain valid.

```js
U.select("common.status", "status", "active", choices, {
  required: true,
  "aria-describedby": "status-help",
  "class": "custom-control"
});
```

Validation, switching to tabs containing errors, and unsaved change protection
remain in shared services. Do not reimplement those rules in modules.

## Checks

Load existing-resource editors through `data-modal-url` / `dialog.openResource`
and the module's `modal(url, response, id)`. Do not add a form or its values to
the shell, hidden DOM, or a `<template>` ahead of time, or create it during page
hydration. Confirmations and local helper dialogs use the shared factory; they
do not build their own frame or history. Settings follow the resource contract
via `/api/settings/editor`; the old server rendering path has been removed.

The administration manifest selects the Settings controller and its translations.
Public pages and the installer do not load it. The asset report verifies budgets.

- `php tests/quality/ui-contracts.php` — catalogs, dependencies, ownership, and CSS selection.
- `node tests/frontend/styles.cjs` — parity of rule content and order.
- `node tests/frontend/infrastructure.cjs` — shared services, including field attributes.
- `php tests/frontend/run.php` — frontend regression, including native viewport tests.
- `php tools/assets/asset-report.php --check` — asset reachability and distribution budgets.

UI contract checks also run as part of `php tests/run.php`.

## UI scale

The shared root token `--ui-scale` multiplies the browser's base font size.
Its global default is `1`. The reusable `data-ui-density="compact"` document
profile selects a 0.875 density scale and compact control spacing in core CSS.
Administration chooses that profile through document metadata, without its own
metric overrides. Root text combines the browser base, global `--ui-scale` and
`--ui-density-scale`, so one global scale change also enlarges compact pages.
A larger interface uses one override of the global scale, without rewriting component
sizes or adding viewport variants. No separate settings control is implied.

Use rem for component dimensions, spacing and modal size tokens, and em for
text-relative icons. Shared controls derive their height/padding from control
tokens. Keep border hairlines and viewport breakpoints independent of this scale;
viewport caps still constrain dialogs and scroll containers. Mobile input text
has a 16px floor and touch section selectors retain their minimum target size,
while both grow at larger root sizes. Do not use CSS zoom or a visual transform
as a substitute for normal layout reflow.

Native regressions exercise the same scale token at 125%, 150% and 200% in list
fixtures and enlarged editor dialogs, including draft preservation, local table
overflow and reachable save actions.

## Shared theme surfaces

Core defines each light/dark colour pair once with `light-dark()`. Explicit
`data-theme` and the existing system preference rule select `color-scheme`;
layouts do not duplicate palettes. Scoped dark surfaces use the same tokens.
`--surface` is the main content surface, `--surface-panel` distinguishes navigation
and auxiliary panels, and the muted/soft surface tokens express subdued/active
states. Layout owners select these semantic tokens instead of copying colours.
Theme and density primitives are available to every project using core CSS.

## Form help

Optional explanatory hints use the shared `ui/help` component. `ui/field`,
`ui/select` and settings fields accept their owner's `help` text and place the
info control beside the caption. Direct helpers take `text`, optional `label`
and optional `help_id`. Keep hint translations and constraints with their owner.
Do not hide or transform arbitrary `.help` nodes: that typography class is also
used by live validation/status text and operational metadata.

Help reuses the shared tooltip service. Hover/focus, click/touch and Enter/Space
open or dismiss it; Escape dismisses the hint before the surrounding modal.
The span button preserves valid label content and prevents label activation,
checkbox toggling and form submission. Hidden plain-text descriptions retain
existing IDs, are associated with their controls during hydration and survive
validation feedback. Content is escaped and displayed as text, never HTML.
Long descriptions scroll inside the viewport-constrained tooltip. Empty hints
render nothing. No per-field popup is created during initialization.

Place each info control beside the specific caption, task title or cadence it
explains. Do not mechanically replace an introductory paragraph with an isolated
icon in its former row. Remove redundant introductory prose entirely when the
page already explains itself. Helpers inside disclosure summaries must preserve
the disclosure state on click and keyboard activation.

Keep errors, live statuses, maintenance/staleness warnings and actual task
parameters visible. Introductory prose in the isolated embed/share document is
page content, not a core form hint; it does not load the application UI runtime.

## Typed inputs and validation

`ui/field` and settings fields delegate native inputs to `ui/input`. Its shared
semantic type map uses the existing sprite: search, password, email, URL,
telephone, date/month/week and time/datetime-local. Text and number controls,
checkboxes, radios and file pickers do not receive decorative icons. Keep native
input types, labels, names, attributes and browser picker behavior intact.
Search controls reuse `.input-icon`, including the public suggestion control;
do not add per-page icon offsets or duplicate semantic type maps in controllers.
The shared icon size/gap, padding, focus width and error underline use core tokens
and follow the regular/compact density profile and global UI scale.

Validation uses `aria-invalid="true"` on the native control or the existing
`data-validation-for` editor proxy. Core renders a danger underline and danger
focus ring; inline error text and `aria-describedby` remain visible/associated.
Clearing validation removes only the current error and restores normal styling.
Do not use unconditional `:invalid` styling on untouched required fields.

## Settings presentation

Settings use the same ComponentLookup-backed catalog as other shared editors.
Owners declare label/help/placeholder translation expressions in their existing
SettingsSection fields; Sections resolves them for server consumers and retains
them in client component definitions. Nested fields keep their owner and derive
stable presentation paths from their parent key. Date examples are presentation
lookups. The controller prepares canonical values, constraints and native control
attributes, without reading page-level presentation JSON or duplicating labels.

Admin HTML contains only the settings modal trigger. Its authorized resource
still carries values, options and constraints, with secrets blanked and no
component definitions or translation identifiers. Rendering and translating the
form starts after the existing resource loader opens the editor. No separate
presentation endpoint, inline catalog or manually registered JavaScript fields.

## Flash messages and transient toasts

Use success, danger, warning and info tones. A completed operation with findings
uses warning, not a false success claim. Inline validation describes individual
fields; a toast must not replace those messages. Shared toasts use plain text,
accessible status/alert roles, dismiss controls and viewport-aware positioning.

AJAX actions that stay on the page use the common response message/meta.type
path. Actions that return a full-page redirect must queue the localized message
with Session::flash under success/error/warning/info before returning. The next
page emits the shared flash template, and the toast service reads its content
fragment once. Merely returning a message or success code with a redirect does
not preserve a toast across navigation.
Persistent operation reports, such as updater recovery output, remain page
content; do not confuse them with transient flash feedback.

Modals and toasts use one width boundary: mobile below 900px, desktop from 900px.
Pointer/hover capabilities do not select an overlay layout. Toast width, inset
and action size are core tokens; padding and gaps reuse the control density
profile. Mobile dismiss controls retain the shared touch minimum. Visual viewport
measurements constrain available space through the token-based inset rather than
hardcoded margins. Toasts keep focus in the current task, ignore blank messages,
and treat content as text. Unknown tones fall back to info; error aliases danger.

Input icon positioning and padding apply only to direct children of `.input-icon`.
Its descendants can include an entire search popover; empty-state/action icons
inside that surface must retain their own shared component layout. Search-all
is a standard ghost action link with a search icon, not an identity/avatar row.
Full search pages show one shared empty state if all collections are empty and
omit cards for empty collections when matches exist elsewhere.

## Code presentation and copying

Core normalizes code typography with the shared font-mono token, and pre/code
blocks use the shared code-block surface and control spacing. Inline copy actions
use control-height-inline; block actions use control-height-compact. Both follow
the global scale/density, with a minimum inline action target.

The shared code-copy lifecycle service decorates nonempty readonly code after
rendering, including lazy dialogs and refreshed lists. It places one ordinary
icon button beside the code, never inside its text. Repeated hydration reuses the
control and replacement code is retargeted; editable code and code inside links,
buttons or disclosure summaries are left untouched. No domain-specific copy
implementation or parallel server button renderer is needed.

Copy uses the current textContent unchanged, preserving literal markup, Unicode
and whitespace. Clipboard API is preferred; the local selection fallback stays
inside the owning modal, restores focus/selection and removes its temporary
field. A detached source cannot trigger a late fallback. Copy never submits or
marks a form clean. Success/failure uses the existing localized toast service;
a denied/failed copy must not announce success.

The full search page uses the existing public header as its only query input.
Its catalog contributes content, not a second container/search form: one page
heading, collection headings and shared result-list/identity rows. Core Discovery
passes the normalized query to the common page context. Pagination stays with
its owning collection and no optional module layout is required.

Shared alerts are borderless and use the neutral surface/text plus semantic
symbols defined in [status decoration](#status-decoration); do not add per-page
outline variants.


## Public workspaces and search presentation

`Core/Ui/Page::render` accepts optional `navigation` entries (`label`, `icon`,
`url`, `active`). The shared `ui/public-workspace` wraps the page content before
it reaches the selected theme or the core document. It is not a second route
registry: owners supply links to their existing public routes. Desktop uses a
left navigation column; below 900px the same links form a horizontally scrollable
source selector. Width uses `--public-navigation-width`; spacing and controls
reuse core tokens. Links retain native navigation, keyboard focus and
`aria-current="page"`. The workspace does not add another search form.

`Core/Discovery` derives search navigation from active `SearchSource` entries.
A source may supply an icon and a lazy `render(items): string` callback for HTML
presentation. Registration and JSON search never invoke this renderer. Only the
HTML page passes the already selected, bounded items to their owner, wraps the
returned markup as trusted presentation, and places it in the shared group.
Sources without a renderer retain shared identity rows. Query, visibility,
authorization, stable cursors and canonical URLs remain owned by the source.
No domain IDs or source list belong in the shared workspace or core search host.

Social batches visible selected IDs through its feed hydration and reuses
`status/card`.
Optional owner assets must cover `/search/all` when that presentation needs them.
Empty results use one `ui/empty-state`; the header remains the only query input.


## Responsive layout boundary

All viewport-dependent UI CSS and client navigation use mobile below 900px
(max-width 899px) and desktop from 900px. The former 600/760px intermediate
layouts are retired across core and Social. The existing sm:grid-2 and md:grid-2
utility names share the desktop rule; they do not introduce separate breakpoints.
User preferences such as reduced motion and colour scheme are independent of
viewport layouts. Touch event handling may differ, but pointer type does not
select a third layout. Confirm button desktop sizing lives with desktop modal
styles; no confirm-mobile stylesheet remains.


## Status decoration

Severity variants of badges, inline alerts and toasts derive their decorative
symbol from shared CSS pseudo-elements: a coloured square and an icon mask.
Their HTML carries variant classes and
readable text; do not append SVG severity icons or icon wrappers. Info uses
`info`, success uses `check-circle`, warning uses `alert` and danger uses
`x-circle`. General state badges use the information variant when no severity applies. Icon-only indicators and
actual content/action icons keep the shared SVG component where appropriate.

The generated mask section in core UI tokens comes from the canonical sprite
through `php tools/assets/status-icons.php --write`. The UI contract checks its
freshness; do not maintain separate SVG paths. The production stylesheet contains
ordinary CSS and inline SVG masks, with no runtime generation or image fetch.
Readable text and the existing live-region roles carry accessible meaning;
pseudo-elements have empty content and convey no extra announcement.


Status badges, notices and toasts share a neutral surface and readable text.
Severity belongs to the coloured square symbol; its foreground uses the shared
`--on-status-symbol` token in both colour schemes. Badges use the compact symbol;
notices and toasts use the larger symbol aligned with the beginning of the text.
Toasts have no border. Long explanations must wrap without moving the symbol.
Buttons retain their established primary, secondary, danger and ghost variants.
Retain accessible names, focus feedback and the existing confirmation and
notification lifecycle.

## Link decoration

Links share the core reset: no underline at rest, hover or focus. Hover may use
the existing stronger link colour; keyboard focus keeps the shared visible
outline. Do not reintroduce underline overrides in owner styles or link-like
buttons. Standalone embed and fallback documents follow the same rule. Semantic
text-diff removal marks retain their line-through decoration.

## Neutral interaction surfaces

Use `--surface-soft` for transient hover and keyboard-focus backgrounds of
interactive rows, disclosure summaries, menu items, filter chips and selectable
cards. Keep semantic selection, unread and severity surfaces distinct; do not
replace their state colors with hover colors. Reuse existing component selectors
and global focus outlines instead of adding utility classes or per-page colors.

## Client lifecycle and form boundaries

Lifecycle hooks are isolated: a failing initializer, hydration or disposer reports
its exception without preventing unrelated hooks from running. Successful
initializers run once; a subsequent `TinyCat.lifecycle.start()` retries only
unfinished initialization. Owners must keep retries safe after partial side
effects. Returning false from an initializer means initialization is incomplete.
Hydration follows `hydrateOrder`; service disposal reverses that order. Module
hooks use the same error boundary rather than a second implementation.

Modal sequential traversal excludes explicit negative tabindex, effective
`:disabled` controls and inert/hidden ancestors. Editable hosts without an
explicit tabindex remain eligible, including plaintext-only editors; explicit
negative tabindex still opts them out. Programmatic focus and keyboard traversal
must not be confused.

`TinyCat.forms.data(form, submitter)` owns native form serialization for the binder
and delegated AJAX handler, including externally associated submit buttons.
GET serialization reuses shared navigation URL construction while retaining the
binder's empty-value behavior. Interactive custom-constraint checks target the
changed control or its canonical editor source. Hydration and submission retain
whole-form validation; the byte encoder is reused.

Custom validity is composed by `TinyCat.forms.setValidity(control, source, message)`
in the shared constraints service. Each owner clears only its own source with an
empty message. Visual `clearErrors` does not clear blocking validity. Native and
live field errors share `applyErrors`; advisory statuses do not become field
errors. Live checks do not move focus or reveal another tab; submission uses the
shared native error/focus flow. Reset resynchronizes constraints after native
values are restored, and asynchronous owners cancel their pending work.

## Account avatar fallback

Without a custom upload, account avatars use one circular SVG renderer with the first
two Unicode username characters, uppercase via mbstring. Digits are retained; an empty
name uses `?`. Owners supply canonical username alongside ID and upload metadata,
including joined authors, comment authors and notification actors. Core does not infer
names from domain projections or query per rendered row. Username-derived immutable
URLs change when the name changes. The account avatar dialog provides upload/remove
only; no appearance, palette, gender or other generated-avatar editor is registered.

## Component sizes and global scale

`ui/avatar` accepts presentation `size`: `sm`, `xl` or the default size.
It renders `.avatar.sm` (2.125rem), `.avatar.xl` (6rem) or `.avatar` (2.75rem).
Unknown sizes use the default. Legacy `small: true`, `avatar-sm` and `avatar-xl`
remain compatible inputs to the same implementation. Internal callers use `size`.
Identity rows own both the symbol size and matching grid column.

Small buttons use `.btn.sm`; menu actions use `.context-menu-action.sm`.
Legacy `btn-sm` remains an alias. The local `--button-height` controls minimum
height and icon button width. Nested buttons initialize their own metric.
Size modifiers must never define a standalone global `.sm` rule. Typography,
responsive grids and purpose-specific modal sizes remain separate axes.

Scale 0.75 with compact density 0.875 gives a root of 65.625% of the browser
base. Components do not multiply it again. The native Social matrix covers
75/100/125/150/200% in both densities. Viewport breakpoints, hairlines,
decorative effects and explicit mobile input/touch floors retain their purpose.
