# Public website and presentation surfaces

The runtime setting `site.public_enabled` controls the public website independently
of module activation, the selected homepage, and the public theme. New installations
save `false`; existing installations without a saved value retain their existing
public availability. Toggling it requires no installation, migration, or asset rebuild.

## HTTP availability

Register public content pages with `Router::page()`. The same registration controls
availability for HTML, `pageResource()`, and client navigation definitions.
Declare standalone public transports with `Router::route(..., publicWeb: true)`.
Register public JSON and interaction endpoints with `$api->forPublicWeb()`.
The flag is independent of `public`, `user`, or `admin` permissions. Anonymous
sign-in is not public content and does not have this flag.

When the website is disabled, the router blocks public routes before invoking
handlers or advertising allowed methods. JSON uses the shared HTTP 404 envelope.
No public resource callbacks are evaluated. The flag also applies to RSS, embeds,
oEmbed, search, sitemaps, and crawler exports. Core does not keep a list of domain
paths. Active modules retain their administration, tasks, and data.

The root temporarily redirects to sign-in or a safe destination for the signed-in
account. An administrator can access the administration area; ordinary accounts
retain `/account`. Sign-in must not return users to a closed public page or create
a redirect loop. Sign-in, recovery and account APIs, branding, and privacy remain
available under their own permissions. Registration remains controlled by its own
setting. The inbox is a core service and its authenticated endpoints remain available.
Robots does not advertise sitemaps or crawler hints when the website is closed.

The switch does not protect previously public files in uploads or revoke already
downloaded copies. Private media require separate authorization at delivery.

## Presentation and themes

The page passes `surface` to `Page::render()`: `access`, `admin`, or `public`.
If omitted, it uses the same path classification as assets. The former switches
`layout=auth`, `adminShell`, and `public` do not select a surface. A surface is not
a permission.

`access` uses a minimal core frame without public navigation, search, inbox
preview, or analytics. `admin` retains a separate administration frame.
`public` selects a local theme or the default core public frame. All use the
shared `Document::frame()` and the same component catalogs.

A public theme owns the area around content, not endpoint availability or domain
data. It receives prepared `publicHeader`, `content`, `consent`, and
`publicFooter` fragments. It must retain one `main-content` and the required
consent UI. The public layout owns the footer; the shared HTML document does not
add it. A page with its own footer sets `privacyFooter=false`. Do not infer the
presence of a sidebar from rendered HTML. A missing theme falls back to the core frame.

An unavailable explicitly selected homepage does not fall back to another module.
The root displays a core message and preserves the saved ID. An empty selection
still uses the registered homepage order, including the compatible Identity homepage.

## Assets

The page surface also determines the asset family through `Surface::assetPath()`.
A nonstandard URL with an explicit admin or access surface uses that surface's
default profile. Owners may pass `asset_path` for a specific profile on the same
surface; profiles for other surfaces are rejected. Layout and manifest selection
share path classification.

Administrative operations must not depend on public APIs. Bot post management
uses authorized endpoints under `/api/social/bots/accounts/{id}/posts/{postId}`,
including editor suggestions, while sharing write preparation and the editor
with public presentation. Notifications linking into the disabled public site lead
to the inbox, preserving the original event. Error pages respect the visitor's
surface and permissions.

The manifest's `access` scope selects shared access and account dependencies.
`public` does not include sign-in, registration, recovery, sign-out, or account
routes. Sign-in pages select their own precompiled profiles, such as `/login`,
without account and avatar editors. Accounts use `/account`; specialized core pages
may use a profile under `/access/` without account editors. These profiles are not
separate HTTP applications. Manifest owners declare specific client dependencies.

ClientAssets and the release compiler use the same list of scopes, including access
profiles. CompiledAssets selects a built variant using the same prefix rule.
Declare lazy dialog dependencies in the profile of the host page. Do not build
packages per visitor identity or create a second frontend build mechanism.

HTTP reads the installed build only; it never compiles or publishes asset cache
fallbacks. Releases, explicit rebuilds and module lifecycle use one build format.
Missing or incomplete output returns 503 through the existing emergency document.

## Verification

Regressions belong in the existing Identity, presentation, HTTP, and client-assets
scenarios. They cover toggling off and back on, installations without modules,
all roles, localized deep links, HTML and JSON transports, and source and release
assets. Choose checks based on affected consumers and the
[verification rules](../../AGENTS.md#verification). A shared runtime or asset selection
change does not by itself require a full preflight; required regressions for affected
behavior still apply.
