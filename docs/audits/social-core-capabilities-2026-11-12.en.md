# What Social still incorrectly owns

English translation of the [archived original](./social-core-capabilities-2026-11-12.md). This document describes the state at the time, not current operating instructions.

Date: 2026-11-12. Audit of the current worktree after the framework rebuild and the consolidation of Blog administration. This is a proposal for further changes, not a record of completed moves.

## Conclusion

The separation of directories does not yet amount to a completed separation of responsibilities. Social still contains general mechanisms, their UI, and some global policies. Some apparently social files, however, now only delegate to the existing core. At the same time, the core still contains some hard-coded social rules. The next phase must address both directions and remove unnecessary forwarding layers.

We distinguish three situations:

- **Framework:** the page document, metadata, language URLs, error responses, security mechanisms, general UI, and dashboard host belong in the core.
- **Shared publishing capability:** work with text, media, discussion, reactions, or imports can live in Core/Publishing; the content owner supplies the specific use, permissions, availability, and public meaning. The presence of a service does not automatically enable it for every type of publication.
- **Social features:** the status feed, following, social profile, popularity, reputation, reporting policy, and publishing by a bot account remain with Social.

The mere possibility of reuse is not a reason to move an entire domain into the framework. Product reviews are not automatically likes, and e-commerce orders are not publications.

## Scope and supporting material

The inventory includes 123 PHP files in `Social/src` (11,222 lines), 30 JavaScript files, and 52 component definitions. The audit checked registrations for all six internal areas, the main implementations and their connections to Core/Publishing, Identity, Security, Discovery, Settings, and Ui, as well as manifests, templates, client-side presentation, and compatible names. A static inventory is not proof that every reference found is exercised at runtime.

Supporting material in the ignored `.work/archive/storage-20261115/social-core-audit-20261112/`: `php-inventory.json`, `scope.json`, `probe.php`, and `probes.json`. Hash of all 249 Social files: `76bf30be5e2a81f2078a48aa938d523bb4ec329cbd84b9afe9a9da1b25ec7cec`.

The probes use an explicit synthetic configuration and SQLite `:memory:`. They did not read the live configuration or production database. The application code, schema, and live installation were not changed during the audit.

## Specific findings

### 1. The public document and HTTP handling still depend on Social

Metadata (`../../App/Modules/Social/src/Presentation/Metadata.php`) assembles canonical metadata, Open Graph, images, language, robots, and JSON-LD. This is not a social mechanism. LayoutData (`../../App/Modules/Social/src/Presentation/LayoutData.php`) mixes asset loading, CSRF, flash messages, branding, and analytics consent with the social profile and sidebar presentation.

Errors (`../../App/Modules/Social/src/Presentation/Errors.php`) handles HTTP status codes, headers, JSON, asset errors, and the emergency page that must work without the database. [Registration](https://github.com/hybernia1/TinyCat/blob/fe85392a61fa998f1efcbe7b7c397a1e61dd540f/App/Modules/Social/src/Presentation/Registration.php) installs its callback in the global `Startup::$exception`. Without Social, [HttpKernel](../../App/Core/Runtime/HttpKernel.php) produces a simpler error response. `HttpEntry` still handles installation exceptions and an unready database; `Presentation/Accounts` also configures the shared updater.

**Move:** one document and error-handling mechanism in Core/Ui and Core/Runtime, with shared branding and client-side consent. The Social theme will provide the layout of the public social page, its content, and specific links. It must not globally take over installation, updater, or other modules' error handling. Use the existing Config, Localization, LocalUrls, and HttpKernel; do not create second implementations of them.

### 2. Language URLs are generic, but have a fixed list of social paths

LocaleRouting (`../../App/Modules/Social/src/Presentation/LocaleRouting.php`) owns prefixes, canonical URLs, the language switcher, the Content-Language header, and language recommendations. `supports()` also recognizes the core paths `/login`, `/notifications`, and `/privacy`, but not `/blog`, `/articles/{id}`, or `/social`. The switcher replaces an unknown path with `/`.

Isolated probe: `selector('/articles/123')` offers `/cs/` as the first URL, not a language variant of the same article. This manifests when the Social theme is used for a Blog article. It does not mean that Blog must localize the content itself.

**Move:** move the language routing mechanism and switcher into the core; the route owner declares the supported paths and permitted query parameters. The owner likewise determines the canonical URL and the document's actual language alternatives. Do not put a list of Social/Blog URLs in the core. Keep global APIs, assets, and feeds free of language prefixes.

### 3. Link blocking effectively depends on Social being enabled

Blocking (`../../App/Modules/Social/src/Moderation/Blocking.php`) contains general domain normalization and matching; it does not need a social table. However, [Moderation/Registration](https://github.com/hybernia1/TinyCat/blob/fe85392a61fa998f1efcbe7b7c397a1e61dd540f/App/Modules/Social/src/Moderation/Registration.php) attaches a callback to [Publishing/Integration](https://github.com/hybernia1/TinyCat/blob/fe85392a61fa998f1efcbe7b7c397a1e61dd540f/App/Modules/Social/src/Content/Integration.php) only when Social is initialized. Without the callback, `blockedHost()` returns an empty string. Blog calls this shared entry point when saving an article.

Probe with the same `moderation.blocked_urls = example.org` setting: without Social initialization, the result is `''`; after initialization, `example.org`.

**Move:** move the general matcher into Core/Security and the content policy and its settings into Core/Publishing. A standalone Blog must respect the saved content block. Preserve the existing key during the transition; do not overwrite the configuration. Do not confuse this content policy with the transport-level SSRF protection in `Http/Client`. Status reports, sanctions for social activity, and their reasons will remain with Social.

### 4. General Publishing has the data, but some usable output remains with Social

Specific candidates for separation:

| Current location | Shared part | What remains with the owner |
| --- | --- | --- |
| Posts/Segments (`../../App/Modules/Social/src/Posts/Segments.php`) | Text and link tokenization, safe segments, and tag presentation. | Profile and tag archive URLs, social redirects, and the status truncation policy. |
| [Posts/Mentions](../../App/Modules/Social/src/Posts/Mentions.php) | Stable identity references and conversion for editing; Core/Identity can share the identity resolver. | Recognition of `/author/{id}`, links to the social profile, and social mention notifications. |
| [Posts/Resource::link](../../App/Modules/Social/src/Posts/Resource.php) | Link card data: provider, previews, audio/video, and safe embed parameters. | Permissions and navigation URLs for the specific publication. |
| Posts/Images (`../../App/Modules/Social/src/Posts/Images.php`) | Reading `content_images`, media limits, and shared image resources. | Alt text wording derived from the status and its author. |
| [Posts/ContentLinks::tagged](../../App/Modules/Social/src/Posts/ContentLinks.php) | UTM enrichment without overwriting existing parameters. Core/Publishing already owns the settings. | Resolver for a visible status/comment and the old `/api/statuses/.../links/...` URL. |
| [Posts/Syndication](../../App/Modules/Social/src/Posts/Syndication.php) | RSS serialization and safe text representation. | Selection of statuses and authors/tags, visibility, and names of specific feeds. |
| [Posts/Embed](../../App/Modules/Social/src/Posts/Embed.php) | The oEmbed protocol host and shared security and rendering components. | Lookup of `/status/{id}`, card content, and the social schema.org type. |

The client-side counterparts are primarily `assets/status/media.js`, `media-preview.js`, part of `editor.js`, and `translation.js`; the `status/image`, `status/link`, and `status/segments` components; and related styles. The media playback mechanism, link preview, text editor with menus, and local machine translation are not specific to the feed. They should receive neutral inputs and selectors. The status card, its buttons, and its limits remain part of the social presentation. The existing `assets/ui/image-uploads.js` is already shared.

Blog currently renders the body as plain text. Integration of the shared presentation must be explicit and must respect its longer text; it must not simply inherit the status editor's limits and behavior.

Another dependency is hidden behind callbacks: `Posts/Registration` attaches mention normalization to the single global `Publishing/Integration` slot; the shared `PostCreation::fromText()` subsequently uses it when preparing an article preview as well. `Presentation/Registration` similarly sets the global base URL and language-prefix removal. Simply removing the PHP import is therefore not enough. The installation must have functional, neutral default behavior, and owners must supply only their explicitly selected policies, not a hidden change to all publications.

### 5. Comments and reactions are reusable capabilities; the current code is not general-purpose

Comments (`../../App/Modules/Social/src/Posts/Comments.php`) handles threads, edit history, comment likes, and deletion. However, the query filters on `kind = post`, permissions reference `Posts::status_find()`, and deletion calls social notification hooks. Writes and limits are also scattered across [Posts/Actions](../../App/Modules/Social/src/Posts/Actions.php). Reactions (`../../App/Modules/Social/src/Posts/Reactions.php`) itself mostly handles reads and caching, not a complete write engine.

**Recommendation:** shared storage and transactional discussion/reaction services in Core/Publishing. The publication owner supplies feature availability, target authorization, display URLs, and events. Social retains feed counts, social reputation, recipients, and social notification types. Blog can use the same capability without Social enabled; this does not mean comments are automatically opened everywhere.

The move must include SQL writes, cache, API, JSON resources, components, JS, translations, cleanup, and table ownership. Simply removing `kind = post` would extend social endpoints to other owners' content and violate permissions. Reviews with product ratings remain a potential Shop domain until a genuinely shared contract is demonstrated.

### 6. Import preparation is already in the core; the operational pipeline is still bot-specific

FeedParser, WordPressFeed, and FeedImport are already in Core/Publishing. The forwarding classes in Social are not additional parser implementations.

[Automation/Importer](https://github.com/hybernia1/TinyCat/blob/fe85392a61fa998f1efcbe7b7c397a1e61dd540f/App/Modules/Social/src/Automation/Importer.php) still combines source scheduling, claiming, deduplication, history, and failure handling with `bot_user_id`, the `bot` role, statuses, and the bot queue. `SourcePreview` uses `Posts/Images` and `Moderation/Blocking`. `Queue` explicitly selects bot statuses.

**Split:** Extend the shared publishing import pipeline on top of the existing Core/Publishing and Core/Tasks; the owner supplies the source store and publishing target. Social owns the bot account and status adapter. Blog will supply an article as a second verified target. Do not create another scheduler or a universal ETL framework for hypothetical orders. The bot administration workspace and its specific tables do not move to core merely because of the generic name “automation.”

### 7. Generic UI and technical diagnostics remain in the Social package

- [Dashboard](https://github.com/hybernia1/TinyCat/blob/fe85392a61fa998f1efcbe7b7c397a1e61dd540f/App/Modules/Social/src/Presentation/Dashboard.php) loads accounts, notifications, and Cache/Memcached/OPcache alongside statuses and reactions. The host and technical widgets belong to Core/Ui/Admin and Core/Health; Social supplies its own widgets. The current `dashboards` contribution selects the entire page, not shared widgets.
- `assets/search/global-search.js` can already iterate over collections from the shared Discovery API, but the widget is in Social and also has tag/user branches and social text. Core should host generic autocomplete; the source should supply a description of the result. The social search feed and SQL remain in Social.
- `assets/site/analytics.js`, `language-suggestion.js`, and the generic part of `page-navigation.js` are usable outside Social. Navigation currently contains its own list of social routes, endpoint, and sidebar refresh. Generalize only document/metadata transport on top of the existing `assets/core/navigation.js`; the owner supplies the accepted routes, query parameters, and sidebar callback.
- A workspace with lazy lists in tabs, isolated state, and footer pagination can later be extracted from `bots/workspace.js`. Bot metadata and APIs will remain in Social. The existing `ui.sectionedDialog()` and `ui.tabbedContent()` will not be replaced.
- The privacy page and its consent UI currently mix platform information with descriptions of the feed, public statuses, and reputation limits. Core can compose the page from owner contributions; social rules must not become universal site text. The `llms` document and its status-only selection will be split in the same way.

### 8. The reverse direction: some social policies have leaked into core

[Core/Security/RateLimitPolicy](../../App/Core/Security/RateLimitPolicy.php) contains `new/normal/trusted` tables, `post/comment/like/report/search` quotas, cooldowns for status actions, and `follow`. The generic limiter and its storage properly belong in core; the relevant owners should supply these specific definitions. Limiter retention must be based on declared active windows, not a fixed list of domains. Blog and Social also currently use different ways to protect search. The session budget/CAPTCHA mechanism can be shared; the specific quotas need not be the same.

This audit also reproduced a bug: [Restrictions::moderation_user_post_count](../../App/Modules/Social/src/Moderation/Restrictions.php) counts all of an author's `content` without filtering by kind. One status and two articles returned a value of 3. Articles can therefore affect the social reputation level. This should be fixed with a domain filter; moving the counter to core would conceal the bug.

## What is already in core and should not be moved there again

Social has compatibility subclasses and pass-through classes, such as `Posts/Links`, `PostText`, `LinkParser`, `InlineText`, `ImageStorage`, `Audio`, `Metadata`, `Providers`, `Redirects`, and parts of `Profiles/Login`, `Authentication`, `Accounts`, `Actions`, `Avatar`, `Recovery`, `Usernames`, and `Resource`. Their canonical implementations are in Core/Publishing or Core/Identity.

Switch regular callers to the canonical names and remove unnecessary pass-through classes. The mixed `Profiles/Profiles`, `Roles`, `Pages`, `Views`, and `Posts/Tags` must be split by responsibility: some parts delegate, while others implement actual social profiles, following, URLs, or ranking. Do not move them wholesale. Historical names needed by published migrations will be preserved exclusively by the central `Core/Runtime/LegacyNames`; not all Status classes can be redirected wholesale to Publishing because some still own social behavior.

## What should remain in Social after the change

Statuses and their feed; following and social profiles; social popularity rankings for authors and tags; status search sources and their visibility; social reputation, reports, and sanctions policy; bot identity and the status publishing target; the public social theme, sidebar, and corresponding URLs. All under one manifest and one entry point, `Social/src/Module.php`.

## Audit verification

The current module boundary and dependency checks passed: `.work/tests/runs/20261112-201623-a3a77d1f67/report.json`. They verify imports and declaration ownership, not all semantic boundaries; they therefore do not rule out the findings of this audit. The specified isolated probes passed. The full preflight and browser regression suites were not run for the audit itself.

The implementation order and acceptance scenarios are in the [four-stage plan](../plans/social-core-capabilities.en.md).
