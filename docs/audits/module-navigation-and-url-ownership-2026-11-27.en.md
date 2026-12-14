# Navigation and module URL ownership audit

English translation of the [archived original](./module-navigation-and-url-ownership-2026-11-27.md). This document describes the state at the time, not current operating instructions.

## Implemented state of the subsequent phase

The subsequent implementation realizes the mapping below. The rest of the audit records the initial state and proposal, not an additional list of unfinished work.

- Social owns `/admin/social/bots/accounts`, `/admin/social/bots/sources`, `/admin/social/bots/queue`, and `/admin/social/moderation/reports`. A single lazy navigation registration provides Social with four direct links. The `/admin/social` entry leads to accounts; a bot account detail opens the same workspace above the account list. The core shell contains no module-specific branching.
- All Social domain endpoints are under `/api/social`: `bots`, `moderation`, `statuses`, `profiles`, `search/challenges`, `search/suggestions`, `pages`, and `sidebar`. Methods, per-operation permissions, CSRF, readiness, public availability, and the JSON envelope remain shared.
- The metadata-only `httpNamespace` is mandatory for route providers. The inventory detects collisions involving inactive modules and reserved Core roots. Scoped `Api` preserves the owner when deriving readiness/public web; the existing router also validates direct registrations atomically. Admin metadata must not refer to another namespace. Updating a standalone package preserves an already declared namespace; a previously missing value may be added for the first time.
- Manifests, delivery scopes, resources, forms, modals, pagination, return URLs, Tasks links, JS pathname checks, and active guides/fixtures use canonical paths. The two old navigation registrations and the original bot menu helper have been removed. No second set of API handlers or list of modules in Core was created. Activation/task IDs, tables, and migrations remain unchanged.

### Precisely defined compatibility

| Preserved entry | Reason and behavior | Removal plan |
| --- | --- | --- |
| `/admin/bots` | A saved entry distinguishing `bot`; the owner redirect selects the canonical account or source list directly. | After the 8.x compatibility period, when moving to 9.x. |
| `/admin/bots/accounts`, `/admin/bots/list`, `/admin/bots/queue` | Bookmarks and historical links to lists; one owner redirect with permitted query parameters, `list` changes to `sources`. | The same 8.x period. |
| `/admin/bots/{id}` | Historical links to a bot account, including saved results; same authorization and canonical workspace. | The same 8.x period. |
| `/admin/moderation`, `/admin/moderation/reports` | Bookmarks and historical links to reports; owner redirect. | The same 8.x period. |
| GET `/api/statuses/{id}/links/{hash}` a `/api/statuses/{id}/comments/{commentId}/links/{hash}` | These specific resolver URLs have already been published in HTML and feeds. They use the same handler as `/api/social/statuses/.../links/...`, with the same visibility, readiness, public-web scope, and JSON/native response. They are not aliases for reading or changing a status. | Only after a separate plan for migrating published links; removing them is not automatically part of the end of 9.x admin compatibility. |
| Old resource fragments and modal history `bots/…`, `moderation/…`, `statuses/…`, `profiles/…` | The server cannot see the fragment. Only the Social [conversion](https://github.com/hybernia1/TinyCat/blob/b5468dcec223b377355f9e4a34ee64efd5cd8852/App/Modules/Social/assets/legacy-modal-links.js) changes the fragment and saved stack to the new resource URL before the shared dialog restoration; it preserves the query, tab, and surrounding history. It is not a network API alias. | Remove together with the admin redirects listed above after 9.x. |
| Published `/status/{id}`, `/author/{id}`, `/tag/{tag}`, their feeds, and embed/snippet inputs | Public permalinks and integrations; Social still registers them. Core discovery/oEmbed remains an extension point. | They are not being moved at this stage; any change requires a separate permalink plan. |

The other legacy domain API prefixes have been retired and return the shared 404 envelope. External clients must transition to the specified canonical endpoints; no reason has been established to retain parallel mutation aliases. The web application and its client assets are deployed together, and a client opened earlier requires a reload. Core `/api/users`, `notifications`, `settings`, `scheduler`, shared search, and technical `site` resources are not being moved. Historical reports, release fixtures that explicitly expect removed endpoints, and published migration files remain historical records.

### Implementation verification

- Metadata, collisions and reserved roots, atomic registration, read-only exceptions, registries, boundaries, UI and render-only contracts, and component parity (`../../.work/tests/runs/20261127-133909-34239f2cd1/report.json`) passed.
- HTTP contract checks (`../../.work/tests/runs/20261127-133607-9954721b53/report.json`) passed for new and retired URLs, admin/user/guest, CSRF, lists and editors, moderation, profiles, the state without Social, and both published link resolvers, including mutation prohibition and loss of visibility.
- The independent module pilot (`../../.work/tests/runs/20261127-134023-5bf44afc34/report.json`) verified its own namespace, MySQL data, HTTP permissions, activation, and assets. The targeted package lifecycle checks (`../../.work/tests/runs/20261127-131843-be7bedce51/report.json`) passed, including rejection of renaming an already declared HTTP namespace, inactive updates, loaded providers, and restoration. This run did not include Social; the HTTP and metadata checks listed above verify Social's subsequent read-only exceptions.
- The final frontend selection (`../../.work/tests/runs/20261127-134115-1bbe3b1d2f/report.json`) passed: sources and previews, feed/cursor lifecycle, filtered mutations, sidebar, public navigation, comment modals, Back/Forward/reload and legacy serialized modal states including explicit IDs, form validation, bot lists, embed, stylesheet inventory, and source/compiled/minified assets.
- PHP lint, Composer style, PHPStan, parity across all 12 languages, catalog formatting, and the diff check passed. The generated UI inventory has been refreshed. The asset report passed for 24 scopes; the final measured values (`../../.work/audits/module-http/assets-final.json`) preserve the budgets, four scripts, and one stylesheet. The namespace stage only renamed the keys of two admin scopes in the budget fixture; it did not increase their limits.
- On a clean panel without prototype injection, all four pages were verified on `tinycat.test` at widths of 375 and 1280 px, with the Social group open, four direct items, and the correct active link without horizontal overflow. The live bot detail, source editor, legacy bookmark, saved modal stack, and reload/close use canonical resources. The deployed prepared minified assets were verified. Forms were not submitted.

The only recorded skip in the targeted checks was the symlink escape fixture, because the Windows environment did not permit creation of the test symlink. The complete preflight, full frontend suite, full release/updater run, POSIX, and a physical mobile device were not tested. Older stopped or failed partial reports are not the final run; the corrected groups have the successful runs listed above.

Runtime files and prepared assets were continuously synchronized to the external Laragon environment. Historical migrations, checksums, the package registry, userdata, and backups were not overwritten. Changes remain uncommitted on top of checkpoint `3e17cf67`; no push or release publication took place.

Date: November 27, 2026. Scope: the permanent form of the approved Social preview in admin navigation, module URLs and API, migration impacts, and the general contract for future modules. This is an audit and proposal; this document does not change routes or the navigation implementation.

## Goal and conclusion

**The URL should identify the owning module. Social should not appear as a set of seemingly core features, Bots and Moderation.** The same rule should apply to any other module, such as a shop: `/admin/eshop/…` and `/api/eshop/…`.

Recommended division:

- Owner's admin pages: `/admin/<modul>/…`.
- Owner's domain API: `/api/<modul>/…`, regardless of whether a visitor, user, or administrator is permitted to perform a given operation.
- Public entry points for the module: `/<modul>` and any new pages under its prefix; already published permalinks have a separate compatibility plan.
- Required Core services remain the owners of accounts, settings, Tasks, notifications, and other shared mechanisms. Their endpoints are not moved under Social merely because Social uses them.

The user clarified that they had merely omitted the admin prefix in the original `/social/bots` example. For this stage, therefore, use `/admin/social/bots` rather than moving administration into the public `/social` space.

The change has two parts: simply merge the menu in Social's registration, and consistently migrate its domain routes and their consumers. Grouping the menu alone does not address the second part. The first step requires no database or migration stream changes.

## Confirmed current state

### Navigation

The [Social Module](../../App/Modules/Social/src/Module.php) adds two separate `NavigationItem` items: `tinycat.bots.admin` with order 30 and `tinycat.moderation.admin` with order 40. The first owns the Bot accounts, Sources, and Post queue links; the second owns Reports.

[Core admin navigation](../../App/Core/Ui/Admin/Navigation.php) only receives registered contributions. [Shared normalization](../../App/Core/Ui/Navigation.php) derives links and active state. The [Shell](../../App/Core/Ui/Admin/templates/shell.php) already supports a single expandable group with direct links. The agreed result therefore requires neither a new tree renderer nor a new registration system.

The permanent form should be one **Social** item with four links directly beneath it, without Bots and Moderation subheadings or further nesting.

### Administration pages and API

Admin lists and editors have metadata in the [Social manifest](../../App/Modules/Social/assets/module.json). Some paths are declared there, others directly in PHP or JavaScript. For example:

- [Bots Api](../../App/Modules/Social/src/Bots/Api.php) registers bot accounts, sources, the queue, and their operations.
- [Moderation Api](../../App/Modules/Social/src/Moderation/Api.php) registers reports, blocked URLs, and publication changes.
- [Bots Pages](https://github.com/hybernia1/TinyCat/blob/b5468dcec223b377355f9e4a34ee64efd5cd8852/App/Modules/Social/src/Bots/Pages.php), [Queue](../../App/Modules/Social/src/Bots/Queue.php), [Resource](../../App/Modules/Social/src/Bots/Resource.php), and [Sorting](https://github.com/hybernia1/TinyCat/blob/b5468dcec223b377355f9e4a34ee64efd5cd8852/App/Modules/Social/src/Bots/Sorting.php) construct additional canonical links, redirects, and pagination.
- The [bots controller](../../App/Modules/Social/assets/bots/controller.js) and [workspace](../../App/Modules/Social/assets/bots/workspace.js) also construct `/api/bots/…` directly in the client. [Status dialogs](../../App/Modules/Social/assets/status/dialog-controller.js) have direct references to `/api/moderation/…`.

An indicative static check found 69 literal occurrences of the prefixes `/admin/bots`, `/admin/moderation`, `/api/bots`, `/api/moderation` across 13 Social files and 255 occurrences across 26 test files. These are text occurrences, not route counts. The check excludes the generated UI inventory, older release packages, and dynamically constructed prefixes. No literal occurrence of these four prefixes was found in the Core sources checked.

### Social has more domain APIs than Bots and Moderation

The remaining components currently register social endpoints without a prefix:

| Owner within Social | Current public API path | Important characteristic |
| --- | --- | --- |
| [Posts](../../App/Modules/Social/src/Posts/Api.php) | `/api/statuses/…` | Publication, discussion, reactions, comment history, embed, and outbound links. |
| [Profiles](../../App/Modules/Social/src/Profiles/Api.php) | `/api/profiles/…` | Social profile and following; this is not Core account management. |
| [Search](../../App/Modules/Social/src/Search/Api.php) | `/api/search/challenges`, `/api/search/suggestions` | Social search protection and editor suggestions; not all of shared Core search. |
| [Site](../../App/Modules/Social/src/Site/Api.php) | `/api/site/pages`, `/api/site/sidebar` | Social public pages and sidebar; these are not a general core page resource. |

If the goal is to identify the owner of all domain APIs, migrating only `/api/bots` and `/api/moderation` is not enough. They are a suitable first self-contained stage, but the remaining social APIs must be included in a subsequent migration plan.

## Proposed canonical paths

### Social administration

| Current path | Target path | Note |
| --- | --- | --- |
| `/admin/bots/accounts` | `/admin/social/bots/accounts` | Bot accounts. |
| `/admin/bots/list` | `/admin/social/bots/sources` | Align source naming with the API; `list` only describes the display method. |
| `/admin/bots/queue` | `/admin/social/bots/queue` | Post queue. |
| `/admin/bots/{id}` | `/admin/social/bots/{id}` | Preserve access to the detail and subsequent opening of the account workspace. |
| `/admin/moderation/reports` | `/admin/social/moderation/reports` | Reports. |
| `/admin/bots`, `/admin/moderation` | Redirect to the specific new list | Preserve the meaning of old query parameters, such as `bot`. |
| New entry point `/admin/social` | Redirect na `/admin/social/bots/accounts` | An entry-point index only, with no additional Social dashboard. |

The menu does not need both a general Social link and its contents. The expandable Social group contains four direct links. It should remain open and mark the corresponding active link on all pages and detail views in these areas.

### Social API

| Current family | Target family |
| --- | --- |
| `/api/bots/accounts/…` | `/api/social/bots/accounts/…` |
| `/api/bots/sources/…` | `/api/social/bots/sources/…` |
| `/api/bots/queue/…` | `/api/social/bots/queue/…` |
| `/api/moderation/…` | `/api/social/moderation/…` |
| `/api/statuses/…` | `/api/social/statuses/…` |
| `/api/profiles/…` | `/api/social/profiles/…` |
| `/api/search/challenges` | `/api/social/search/challenges` |
| `/api/search/suggestions` | `/api/social/search/suggestions` |
| `/api/site/pages` | `/api/social/pages` |
| `/api/site/sidebar` | `/api/social/sidebar` |

The last two paths no longer need the vague `site` segment: Social is the owner, and the resources are its pages and sidebar. The proposal does not change response data structures, methods, authorization, or operation limits.

## Main findings and impacts

### 1. The admin prefix has a real technical meaning

[Surface](../../App/Core/Ui/Surface.php) recognizes the admin surface by `/admin` and its descendants. [Admin Definitions](../../App/Core/Ui/Admin/Definitions.php) requires a `path` starting with `/admin/` for lists and `/api/` for APIs. Simply moving a page under `/social/bots` would therefore require a more general change to surface classification, definition validation, and asset selection. The agreed `/admin/social/…` preserves the current mechanism.

Adding a prefix does not in itself provide authorization. Authorization remains the responsibility of the [shared API registrar](../../App/Core/Http/Api.php), middleware, and the owner's specific Pages/Actions.

### 2. A module API prefix must not imply a shared permission

The Bots API is administrative. Moderation also includes user reporting of posts and retrieval of report reasons, however. Therefore, the entire `/api/social/moderation` cannot simply be restricted to administrators. Preserve the current roles for each operation, target object visibility, CSRF, throttling, and the bot account/post association when managing publication.

Likewise, preserve `forPublicWeb()` and the availability of module schemas. Path conventions, authentication, authorization, and operational availability are separate properties.

### 3. Changing route registration alone is not a complete migration

Migrate the manifest's `path/api/endpoint/editor.creation`, PHP redirects and resources, modal URLs, client forms, and pathname comparisons together. Also migrate pagination, sort/filter state, `next_url`, links to bot accounts, manual imports, and return URLs.

`Definitions::modalId()` derives some IDs from resource URLs. The [bot account detail page](https://github.com/hybernia1/TinyCat/blob/b5468dcec223b377355f9e4a34ee64efd5cd8852/App/Modules/Social/src/Bots/Pages.php) also redirects to the fragment `#modal=bots/accounts/{id}`. The server does not receive fragments, so an HTTP redirect alone will not migrate every old modal history entry. Preserve stable logical dialog identifiers where possible; any new identifiers must include a considered approach to reading old fragments in the shared modal mechanism.

### 4. Asset scopes and component selection must match the new paths

The [Social manifest](../../App/Modules/Social/assets/module.json) selects bot and moderation assets based on `/admin/bots` and `/admin/moderation`. Migrate them to the new prefixes together with the list definitions; otherwise, a valid HTML route may not receive its controller, components, or translations. Preserve the actual scopes: migration is not a reason to send all of Social to every administration page.

Regenerate the inventory, check both built and source delivery, and verify the corresponding asset budgets. Do not create a second URL registration in JavaScript instead of using owner metadata and canonical resources.

### 5. The new general contract must have an unambiguous namespace and guard against collisions

The current [Definition](../../App/Core/Modules/Definition.php) separates the module activation ID from the PHP namespace, but has no separately declared HTTP namespace. `tinycat.social`, the PHP namespace `TinyCat\\Social\\`, and the URL segment `social` are not interchangeable. A unique HTTP prefix cannot be generated automatically from the last part of the vendor ID without validation: two different owners may choose the same name.

For future modules, I recommend adding a stable HTTP namespace to the metadata-only contract and validating its format, uniqueness in the inventory, and conflicts with reserved core paths. The exact name of the new field and the transition of its format belong in the implementation design. This proposal does not claim that such a field already exists.

Use the existing [provider registration](../../App/Core/Modules/Providers.php), [API](../../App/Core/Http/Api.php), and [Router](../../App/Core/Http/Router.php). The owner and prefix can be carried in a general registration context; any extension must preserve `whenReady`, the role, the public surface, and the shared JSON envelope. Do not create a local copy of the router, another HTTP stack, or a central list of Social/Shop/Notes in Core. API rules must be enforceable during registration and in quality checks, not merely recommended in text.

Core may have explicitly registered extension points and compatible legacy aliases; such exceptions must be named. A module must not arbitrarily claim unprefixed endpoints belonging to another owner. A prefix must not activate a module and does not change its activation ID, dependencies, or data ownership.

### 6. Preserve the boundary between Core and public social links

`/api/users`, `/api/notifications`, `/api/settings`, and `/api/scheduler` remain in Core. The social identity extension must not take over the account API. Similarly, core search, Tasks, the oEmbed host, and mail delivery do not acquire a Social prefix merely because the content of a served result belongs to Social.

[Social PublicPages](../../App/Modules/Social/src/Site/PublicPages.php) already has the entry point `/social`, but published posts use `/status/{id}`, profiles use `/author/{id}`, and tags use `/tag/{tag}`. [Embeds](../../App/Modules/Social/src/Posts/Embed.php) and `/assets/embed.js` are published integration entry points. Renaming them is not required to unify administration paths and the module API. Moving all public permalinks under `/social/…` would require a separate decision covering canonical URLs, RSS, sitemaps, localized paths, oEmbed discovery, and permanent redirects.

The Core API currently has no universal `/api/core/` prefix. This audit proposes reserving and documenting its existing paths; moving the entire Core API would be a separate change, not a side effect of migrating Social.

## Compatibility

- **HTML GET links:** redirect old bot and moderation pages to the new canonical paths, preserving allowed filters and parameter semantics. Handle modal fragments on the client as well.
- **API:** if a transitional compatibility period remains, old paths must call the same handler with the same role, CSRF, and module check. In particular, do not redirect mutations like ordinary HTML GET requests. Set and document the support period for old paths before release.
- **Output:** new HTML, forms, resources, and pagination must always generate the new canonical paths. Old aliases must not be propagated into new links.
- **Disabled module:** its new routes and compatibility aliases must become unavailable together; Core administration remains usable.
- **Persistent data:** do not rename tables, migrations, activations, or task IDs because of URLs. Old stored links must have either a working alias or an explicit owner-managed migration, not an undocumented bulk SQL replace.

## Recommended stages

1. Establish general namespace ownership in the [module contract](../contracts/module-contract.md), [HTTP API](../reference/api.md), [authoring manual](../development/module-authoring.md), and validation checks. The existing documentation contains the examples `/api/profiles`, `/api/records`, and `/admin/records`, so simply adding a new paragraph is not enough.
2. Merge Social's two navigation registrations into one lazy `NavigationItem` with four direct links and a Social-owned translation of its name. No special Social branching in the core shell.
3. Migrate the bot and moderation HTML and API, all their consumers, asset scopes, and compatible entry points as one consistent stage. At the same time, standardize `list` to the semantically appropriate `sources`.
4. Complete the migration of Social's remaining domain APIs under `/api/social`, checking public publication, profiles, search, and page resources. Every stage must be deployable; document any temporary split.
5. Verify the general contract against regressions with a small independent fixture module that has its own namespace and attempts a collision, not by restoring the removed application or copying Social into Core.

## Verification and audit status

The audit was static and included reading registrations, routes, manifests, the renderer, the authorization flow, and representative consumers. Occurrences were counted by a text scan of the sources. This document's links were verified against the checkout. No runtime changes were made, and preflight was not run.

During implementation, use targeted checks as instructed by the user, not an automatic full preflight. The minimum, depending on the stage, is: lint/style/analyse, module boundaries and dependencies, metadata/registries, UI and modal contracts, render-only and translations for a new label, asset report, and component parity. From existing scenarios, select HTTP API authorization and the relevant bot/moderation cases, `client-assets.cjs`, `bot-admin-lists.cjs`, `source-preview.cjs`, `dialog-history.cjs`, and the corresponding navigation/responsive tests.

Regression tests must verify new and old entry points, ordinary users versus administrators, CSRF, filters and pagination after a mutation, a direct modal link and reload/Back/Forward, minified assets, disabled Social, and an independent new module. On `tinycat.test`, after ongoing synchronization, verify the active Social group, all four items, bot account detail, source editor, queue, and reporting on both desktop and mobile. The browser prototype in this thread is only a preview and does not verify the new server routes.
