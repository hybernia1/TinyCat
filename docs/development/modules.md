# Modules and HTTP transport

Start with the practical [module authoring guide](module-authoring.md).

[Core and functional modules](core-and-modules.md) describes the current
architecture and registration phases. Functional owners are installed under
`App/Modules/` and shared mechanisms live under `App/Core/`. Edit canonical
checkout sources in `modules/<Name>/`; see the
[authoring guide](module-authoring.md) for preparing the runtime copy.

## Data and presentation

A module owns its entities, queries, foreign keys, permissions, and
transactions. Core has no universal `content` or shared comments. See
[domain data](domain-storage.md) for the exact inventory and migration history.
Social owns posts and social policy. Do not call another owner's repository
just because you share an editor or have the same numeric ID.

`Social/Discussion/InteractionTarget`, `Interactions`, `ThreadTree`, and
`Social/Posts/TextResource` own the social resource and presentation. Social
validates the target and loads authorized attachments, comments, and reaction
state. Writes lock the owner aggregate, check the parent comment and its
relationship, and record the change and rate limiter atomically.
`Social/Discussion/Comments` owns the comment history format, including the
actor and body changes. History reads and writes live in that owner directly;
Social owns the table.

`Database/Transactions::afterCommit` defers side effects until after the
outer managed transaction commits. Rollback discards them. An outer
transaction using these effects must use `Transactions::run`; PDO
`beginTransaction` alone does not guarantee their delivery. Do not delete
files before committing or cache uncommitted reads.

After a successful commit, the entire effect queue runs even if some effects
fail. `Transactions::run` then throws `TinyCat\Database\AfterCommitFailed`
with a `failures` list and the first cause in `getPrevious()`. This exception
means the database has already committed. Do not retry the whole write or
delete stored attachments as you would after a rollback. The exception is
defined with the runner in `App/Core/Database/Transactions.php`. Account
deletion uses the same queue for cleanup by all owners. Outside a transaction,
effects run immediately and their exceptions propagate directly. The queue
is not a persistent outbox: a process crash after commit can prevent delivery.
Nested `run` calls share the outer transaction without savepoints.

The optional second parameter to `afterCommit($callback, $key)` deduplicates
an effect. The first callback with the same namespaced key in a given outer
transaction wins. Commit and rollback both discard the keys; later
transactions are unaffected. Outside a transaction, callbacks still run
immediately. Use keys for shared invalidation, not for distinct emails or
files that must be processed individually.

Social presentation lives in `App/Modules/Social/assets/content/`. Its
`publishing.discussion-base` feature ID belongs to Social and provides its
only comment implementation. Core offers generic forms and dialogs, not a
universal comment domain. The Social menu composes its own comment catalog
directly. Other modules define their own entities, resources, and components
without depending on Social.

HTTP and initial HTML use the same component definitions. Domain endpoints
return canonical data and permissions, not HTML or component definitions.
Authorization, CSRF, and the JSON envelope also apply to AJAX and multipart
`_method`. The shared UI does not create a second hand-written renderer for
modals or lists.

## Public document and UI contributions

### Path boundaries and shared presentation

`Request::path()` decodes the path from an HTTP URL exactly once. The same
holds for an explicitly encoded path received by a resource endpoint.
An already decoded internal path goes only through the idempotent
`Request::normalizePath()`. `Router::dispatch($path)`, `pageResource()`, and
`isApiPath()` take this internal form. The router does not decode parameters
again after matching. A literal `%2F` decoded from `%252F` therefore does not
become a segment separator. Route declarations are structural patterns, not
encoded URLs, and preserve regex escapes. A GET registration includes
implicit HEAD, including metadata and the `Allow` header for HTTP 405.

Server and client share component rules. See the
[catalog reference](../reference/component-catalog.md) for syntax, scalar
conversions, and operators, and [shared rendering](partials.md) for
practical integration.

The optional third parameter to `Page::render($page, $content, $document)`
passes the prepared `Metadata::document()` output for the same page. Core and
the local theme reuse it instead of computing it again. It is not a place for
arbitrary client JSON. Administration retains its own metadata and robots
policy. Social public pages compose query parameters using the shared URL
mechanism and retain `compact` when changing or clearing the media filter in
both SSR and AJAX navigation.

`Core/Runtime/Errors` prepares error HTML with a title, status, and available
actions. The normal `Core/Ui/templates/error.php` template uses the shared
public shell and offers search only if a source is registered. The separate
`errorFallback.php` remains usable without the database, theme, or external
assets. Both templates receive prepared URLs and labels, not hard-coded paths
or branding. The emergency bootstrap can return plain text. Error documents
share `Http/Document::error`, which preserves status, omits ETag, disallows
caching, and sends no body on HEAD. The application API retains its shared
JSON envelope.

XML, TXT, and SVG serialization is separate from delivery through
`Http/Document`. `Support/Xml` provides escaping, CDATA, and flat scalar
elements with validated names. The RSS renderer accepts enclosure metadata
(`url`, `length`, `type`) from the owner without assuming a Social attachment
type. The SVG avatar has its own versioned geometry and CSP but shares HTTP
validators and HEAD behavior. Owner contributions to TXT return a string
without output buffering and do not duplicate shared discovery links. The
HTTP responder also accepts the gzip variant of its ETag, because Apache's
[`mod_deflate`](https://httpd.apache.org/docs/2.4/mod/mod_deflate.html#deflatealteretag)
appends a suffix after PHP runs. Changing the body invalidates both variants.
The application requires no server vhost change or custom compression.

A page calls `Core/Ui/Page::render()` with content and metadata. Core prepares
the document, head, language menu, user menu, and consent UI. An optional
[separate theme](themes.md) supplies a public layout on top of the same
document. Functional modules such as Social supply content; without a theme,
they use the core shell.

`ProvidesContributions::contributions()` can return these lazy contributions:

| `Contributions` entry | Contract | Purpose |
| --- | --- | --- |
| `localizedRoutes` | `LocalizedRoute` | Carries the language prefix for the owner's public paths, with an explicit query parameter allowlist. |
| `information` | `InformationSection` | Owner content for `privacy`, `llms`, or supplemental `llms-full`. |
| `widgets` | `DashboardWidget` | Widget HTML for the shared administration dashboard. |
| `embeds` | `EmbedSource` | Lazily selects public content for shared oEmbed using a local canonical path. |

Example route declaration: `new LocalizedRoute('notes.detail', '^/notes/[1-9][0-9]*$')`.
The pattern has no regex delimiters and must work in PHP and JavaScript.
Changing the language does not translate article content, and its canonical
URL remains unprefixed. Use `translatedDocument: true` for a translated
document such as the privacy page; core then creates a localized canonical
URL and alternatives. Allow query parameters only for actual public page
state, never for drafts or secret values.

Contributions have unique IDs and an ordering; registries check ownership
and conflicts. Render callbacks do not run during registration. Widgets use
shared admin components, but server authorization still belongs to the data
owner. A disabled module contributes no routes, information content, or widgets.

`Social/Posts/PostCreation` prepares social text directly, without a policy
registry. Core has no contract for preparing or rendering posts. The domain
owner determines text normalization, validation, and presentation.

Each module has its own URL blocking and UTM rules. Social retains the
historical keys `moderation.blocked_urls` and `content_links.*`; other
modules declare their own. `Core/Security/UrlRules` and
`Core/Links/Tracking` provide normalization.

`Core/Text/LinkParser` retains query parameters and does not classify
providers. `Core/Links/Metadata` reads generic HTML, Open Graph, audio, and
images through the shared HTTP client. `Social/Posts/Providers` and
`LinkMetadata` own specific services and their metadata without copying the
generic parser or network layer.
`Core/Text/InlineText::parts()` provides a shared tokenizer for text and
literal URLs. `map()` and `withoutLinks()` use the same pass. The Social
resource builds segments on top of it without a second URL scanner.
Social owns the entire `TextResource` renderer, hashtags, emoji, tag layout,
and players. `Social/Posts/ContentLinks` receives authorized text and lazy
access to attachments. Social contributes allowed player origins lazily
through typed `PlayerOrigins` in `Contributions/Registries`, which merges
contributions, checks ID collisions, and validates HTTPS origins before CSP
assembly. Without the module, core allows no external players.

`Core/Ui/Rss::respond` presents outgoing RSS using the shared HTTP response,
including ETag, conditional GET, and HEAD. The module owns the route, row
selection, and visibility. It supplies the final title, description, absolute
URL, language, and items. The renderer does not read installation settings
or know the entity type. Items have `title` and `url`, and optionally
`html`, `published_date` (an RSS date), `creator`, `creator_url`,
`categories`, `image_url`, `image_type`, and `enclosure`. The owner prepares
`html`; it can use the safe `Rss::html` helper for plain text.

`Core/Discovery/Oembed` hosts oEmbed for active `EmbedSource` contributions.
It rejects a foreign origin without fetching it, and the owner verifies public
visibility. `Core/Discovery/Oembed::discoveryUrl` builds the discovery URL from
the owner's canonical URL. `Core/Ui/Oembed` serializes and sends standard
JSON/XML through the shared HTTP document mechanism without an application
JSON envelope. The module supplies the type (`link`, `photo`, `video`, or
`rich`), metadata, and optional embed HTML. The endpoint preserves the type
and adds installation defaults. This does not require Social or its sharing
modal.

Only Social's publication quotas own the bot exception for the `post`
operation. Shared request protections, CAPTCHA, and cooldown still apply.

## Verifying changes

- `php tests/quality/module-boundaries.php` and `php tests/quality/dependencies.php`.
- `php tests/quality/module-catalog.php` for the offline catalog, manifests, and registration contracts.
- `php tests/quality/module-resources.php` for shared source selection, cache, and build parity.
- `php tests/quality/runtime-registries.php` for side-effect-free registries, minimal startup, and provider selection.
- `php tests/http/api-contract.php` for transport, permissions, and data contracts.
- `php tests/quality/render-only-partials.php` for templates without domain logic.

Select checks through the [existing runners](../../tests/README.md), for example
`php tests/run.php --only=tests/quality/module-catalog.php`. Scope follows the
affected consumers under the [verification rules](../../AGENTS.md#verification).
Run a full `composer preflight` only if targeted checks cannot cover the
integration impact.

## HTTP transport boundaries

HTTP uses native TLS information by default. A reverse proxy may supply
`X-Forwarded-Proto: https` only when its exact peer IP is listed in the pure
configuration `http.trusted_proxies` (an array of IPv4/IPv6 addresses, no wildcards).
The proxy must replace client-supplied forwarding headers. Site URL configuration
does not establish transport security.

Remote HTTP transfers pin the connection to an address from the validated DNS
snapshot for each destination. Redirects repeat the same policy. TLS and Host
continue to use the original hostname; the remote client does not use ambient
HTTP proxies. Self-monitoring retains its separate configured-site policy.
