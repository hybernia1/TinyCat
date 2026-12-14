# Public website and separation of core presentation

English translation of the [archived original](./public-surface-2026-11-22.md). This document describes the state at the time, not current operating instructions.

Date: 22 November 2026. Source audit and proposal for the next phase; the proposed behavior has not yet been implemented.

TinyCat must work without functional modules and allow the public website to be enabled or disabled in settings at any time. The recommended solution retains the shared HTML document, component catalogs, local themes, and asset dependency graph. It adds an explicit page surface and a declaration of endpoint availability on the public website. The template controls presentation; core controls public website availability.

## Current state

| Area | Finding and source |
| --- | --- |
| Homepage | [EntryPages](../../App/Core/Runtime/EntryPages.php) selects the stored ID, or the first registered contribution if none is stored. There is no separate public website toggle. A change in the available contributions can therefore change the automatic selection. |
| Installation without modules | [Identity ServiceProvider](../../App/Core/Identity/ServiceProvider.php) contributes a login homepage with the lowest priority. [Pages](../../App/Core/Identity/Pages.php) renders the login page for a guest, sends an administrator to their landing page, and can display an account landing page for a regular account. A base without Social already exists. |
| Settings | [Settings](../../App/Core/Settings/Settings.php) contains `site.homepage` and `site.theme`. Both values are runtime settings; the new mode must not be an installation profile or module activation. [Store](../../App/Core/Settings/Store.php) has an explicit list of keys that override configuration. |
| Presentation selection | [Page](../../App/Core/Ui/Page.php) first selects the admin interface, then the `layout=auth` branch, and otherwise a local theme or the core frame. It combines the path, `public`, `adminShell`, and `layout`. |
| Administration | [Admin Layout](../../App/Core/Ui/Admin/Layout.php) already has its own preparation and calls the shared `Document::frame()` directly. It does not go through `DocumentData::prepare()`. The previous assumption that the public header is prepared for the regular admin interface was inaccurate. |
| Login | The `auth` branch in Page only bypasses the local theme. It still calls `Document::render()`, preparing public data and the [public shell](../../App/Core/Ui/templates/public-shell.php). There is no separate minimal access frame yet. |
| Public data | [DocumentData](../../App/Core/Ui/DocumentData.php) combines metadata, assets, account, navigation, language, search, header, and consent. For a signed-in user outside the admin interface, it prepares inbox status and a preview. The presence of search sources affects the header. |
| Document | [Document](../../App/Core/Ui/Document.php) has a suitable clean entry point, `frame()`. The [Document template](../../App/Core/Ui/templates/document.php) is a shared document, but it also contains a conditional public footer. The placement of the privacy link is also derived by searching the content string for sidebar attributes. |
| Themes | [Theme](../../App/Core/Ui/Theme.php) loads local theme metadata and renders its layout inside the core document. Themes are not modules. A missing theme returns a fallback; an invalid existing manifest can throw an exception. The checkout has no production themes directory; a [fixture](../../tests/fixtures/themes/App/Themes/example/theme.json) exists. |
| Components | The [core catalog](../../App/Core/Ui/assets/components.json) and owner catalogs are the shared source for PHP and client-side rendering. There is no reason to change this mechanism or allow themes to override domain components. |
| Assets | [ClientAssets](../../App/Core/Support/ClientAssets.php) derives `public` negatively: everything outside `/admin` and `/install`. Login and recovery therefore fall within the public scope. The [UI manifest](../../App/Core/Ui/assets/module.json) has extensive styles and several interactions in the `*` group; the [public entry](../../App/Core/Ui/assets/public.js) imports analytics, language recommendations, and search. |
| Release assets | [Compiler](../../tools/assets/compile-assets.php) assembles scope bundles in advance. [CompiledAssets](../../App/Core/Support/CompiledAssets.php) selects them by path prefix. Changing only the development selection would not be enough. |
| HTTP a API | [Router](../../App/Core/Http/Router.php) records methods, paths, and content type; pages have a group, resource, and query parameters. There is no unified declaration of whether an endpoint belongs to the public website. API `access=public` in [Api](../../App/Core/Http/Api.php) means anonymous access, not membership in the public website. |

## Main boundaries of the change

The presentation surface and access policy are two different things. Login must be available anonymously even when the public website is disabled. The same applies to access recovery, required branding assets, and privacy information. Conversely, simply not rendering the public template will not stop public JSON resources, RSS, or embeds.

An active module can provide both admin and public functions. Disabling the website must therefore not deactivate the module, its schema, jobs, or data administration. Core must not contain a list of Social paths or capabilities. Their owner declares their classification.

A signed-in account is not necessarily an administrator. A rule to “send every signed-in user to `/admin`” would violate existing behavior. The separate core account surface and safe choice of post-login destination will be retained.

## Recommended model

### Public website setting

Add one core setting, provisionally `site.public_enabled`. The existing SettingsSection owns it; it respects Store autoload and invalidation. No installation toggle or second list of fields in JavaScript.

For new installations, we recommend disabling the public website regardless of the number of modules. For existing installations, preserve current availability through an explicit compatible transition. Changing the fallback for a missing value to false is not enough: that would close existing websites on update. The transition must distinguish an existing installation from the new installation default; any migration must be new.

`site.theme` remains the presentation selection and `site.homepage` the content selection. Their values are not deleted when the website is disabled. Adding a module or theme alone does not enable the public website.

A stored but unavailable homepage ID must not automatically select another module. The recommended fallback is a simple core page without module content; the administrator is informed of the unavailable selection in settings. For automatic selection, retain the clearly documented order of the existing registry. Retain the existing Identity homepage ID as a compatible option, not as a substitute for the website toggle.

### Explicit presentation surfaces

| Surface | Frame and preparation |
| --- | --- |
| Access and account | A minimal core frame for login, recovery, logout, and the account landing page. Without public search or an inbox preview. |
| Administration | The existing admin frame. Preserve authorization and its own preparation. |
| Public website | The selected local theme or the default core public template. Prepare only the data needed by the specific page and frame. |
| Installation and technical errors | The existing separate preparation and shared document; works even if the database or settings fail. |

Introduce a single validated surface value for selecting the frame and assets. Choose the specific object or enum form according to existing conventions; adapter registries or a new Composition layer are not needed. Gradually remove the `public`, `adminShell`, and `layout` flags from decision-making after migrating their callers. The surface does not replace server-side authorization.

Retain `Document::frame()` as the shared renderer for prepared data. Move the public footer and its placement into the public frame. Consent remains a core component that the surface explicitly includes according to the services used. Error pages must use a safe frame for their surface without recursive failure when loading a broken theme.

The public template owns the geometry and surroundings of the content. It receives prepared content and explicit data or fragments; it does not perform SQL, decide permissions, or take ownership of forms, dialogs, or lifecycle. Remove implicit sidebar detection in HTML from the default frame. Responsibility for the footer and sidebar must be clear from the page and frame contract.

### Endpoint availability

Recommended policy when the website is disabled:

| Request | Result |
| --- | --- |
| `/` and the localized root | A guest is redirected to login; an account is redirected to an allowed internal destination or the account landing page. Use a temporary redirect. |
| Public content page | 404 without invoking the domain resource callback. This also applies to a signed-in administrator; content administration uses admin endpoints. |
| JSON for public navigation, search, and public lists | 404 in the shared JSON envelope before content is prepared. |
| RSS, public embeds and oEmbed, public sitemap sections, LLM exports | Do not serve public content. Each transport must be covered by its owner’s declaration. |
| Login, recovery, required Identity API, and privacy | Preserve access; registration continues to be controlled by its own existing setting. |
| Admin, account API, scheduler, internal integrations | Preserve their own permissions. The public toggle is not a blanket API shutdown. |
| Robots | An available technical response, without promoting public sitemaps when the website is disabled. Robots is not a security measure. |

Extend existing route registration with an explicit availability policy, such as membership in the public website. The shared HTTP layer evaluates it before the handler. Use the same declaration for HTML pages and their JSON resources; do not create two separate lists. The API needs this property independently of `access`, because an anonymous login resource is not public content.

Use the existing [Router::page](../../App/Core/Http/Router.php) to associate a page with its resource; owners of standalone feeds, embeds, and exports declare their own transports. [Discovery routes](../../App/Core/Discovery/Routes.php), [Search](../../App/Core/Discovery/Search.php), and [Information](../../App/Core/Ui/Information.php) must respect the same policy in responses and when creating links and lists. Do not prohibit everything except a central list of allowed URLs.

Disabling the web does not guarantee protection of files already publicly accessible in uploads, third-party caches, or previously exported data. Protecting private media is a separate storage and authorization contract; this switch must not pretend to provide it.

### Asset selection

Selection should use the same explicit surface as the renderer and the page's existing declared dependencies. The path remains an input for its specific functions, but must not itself determine that login is part of the public web.

Narrow the `*` group to the actual shared foundation after auditing its consumers. Dialogs, popovers, or validation may also be needed on login; their removal is governed by the components and imports used, not by the filename. Split search, language recommendations, and analytics into optional dependencies instead of requiring an import of the entire public entry.

Preserve AssetGraph, component roots, and translation catalogs. Change the scope simultaneously in ClientAssets, the list of build variants, CompiledAssets, and their cache keys. Precompiled variants must cover login, account, admin, and public pages; an operational configuration change must not require a build or source traversal. Changing web availability selects a ready-made variant; it does not create a package combination for each user. Resumable navigation and lazy dialogs must have their dependencies declared in the page variant.

## Implementation procedure

1. Document the contract for surfaces and endpoint availability, and complete the consumer inventory, including Identity, Notifications, Discovery, Social transports, and error pages. Define a compatible default configuration and the behavior when the homepage is unavailable.
2. Separate the access and account frame from public DocumentData. Migrate callers to an explicit surface while preserving existing web availability. Retain a single document and the catalogs.
3. Migrate the asset scope together with the release compiler and runtime selection. Verify that development and signed builds match before introducing the availability switch.
4. Add the setting and consistent evaluation of declared route availability. Migrate owners' public endpoints, including JSON, feeds, embeds, and discovery. Address the root, localization, and login destinations.
5. Complete the public template contract, default core page, explicit footer placement, and fallback when a theme or module is removed. Update guides and generated inventories using the appropriate tools.
6. Complete shared verification against stable sources. Do not defer the public API and transports to an indefinite later phase after making the switch available.

## Verification of the follow-up change

This affects the shared runtime and asset delivery, so implementation requires a final full `composer preflight`. Use targeted checks throughout as specified by AGENTS; do not create a new universal runner.

Extend the existing [core Identity scenario](../../tests/domains/accounts/module.php), [view templates](../../tests/presentation/view-templates.php), [asset graph](../../tests/assets/graph.php), [asset budgets](../../tests/assets/budgets.php), HTTP contracts, and frontend scenarios. Retain the existing tests verifying that login redirects terminate; a fresh administrator installation alone is not enough.

The required matrix covers installations with no modules and with an active module; the web disabled and enabled; a guest, a regular account, and an administrator; root and localized paths; direct HTML and JSON links; toggling the setting in both directions without a build; a removed homepage and theme; and development and release assets. With the web disabled, verify that public callbacks actually did not run and that login does not prepare the inbox or search. Base budgets on a measured baseline, not on assumed savings or the number of assertions.

After syncing only runtime files, browser verification on the existing `https://tinycat.test/` should cover desktop and mobile: login, recovery, the account landing page, admin, the public homepage, privacy, and errors. Use isolated fixtures to switch between combinations that would affect live accounts or data. Do not reinstall the live installation.

This audit changes documentation only. The sources were reviewed; browser behavior, transfer sizes, and SQL query counts were not measured here. Application tests and preflight are not required for the audit itself.
