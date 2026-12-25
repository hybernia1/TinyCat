# Social for TinyCat

Social is an optional, independently versioned TinyCat module for pseudonymous
communities. It owns posts, profiles, following, discussions, moderation, search
and bot imports. A username is enough to register; email and recovery details
remain optional through core identity.

Install its signed ZIP through the core module manager and explicitly activate
it. The [module deployment guide](../../docs/operations/module-deployment.md)
covers installation, upgrades and migration from combined distributions.
Requirements and resource ownership are declared in [module.json](module.json).

## Features

- Public and following-only feeds with incremental loading.
- Posts with hashtags, mentions, likes, threaded comments, comment likes, and notifications.
- Shared [post text rules](../../docs/reference/api.md#post-text-preparation) for manual posts, edits and imports.
- Profiles with avatars, bios, language and appearance preferences, activity statistics, and following lists.
- Search across posts, users, tags, and metadata extracted from linked pages.
- HTML5 link previews with Open Graph, video embeds, and cached metadata.
- Direct [YouTube thumbnails](../../docs/operations/youtube-thumbnails.md) with small mobile and medium desktop image sources.
- Moderation reports, account muting, blocked domains and bot administration.
- Built-in passwordless bot accounts with scheduled RSS and Atom imports.
- Author and tag feeds, search and owner-provided sitemap entries.

## Bots and feed imports

Create passwordless bot accounts and RSS, Atom or JSON Feed sources through
Social administration. Sources have independent check and publication schedules
and retain successful import history to prevent duplicates.

Run the module's task from the installed application's root:

```sh
php scheduled-tasks.php --task=feeds --bot-limit=20
```

For example, poll sources every two minutes:

```cron
*/2 * * * * php /path/to/tinycat/scheduled-tasks.php --task=feeds --bot-limit=20
```

A recognized feed with an empty entry collection completes as current. A failed
download, unsupported document or collection with no usable entries remains an error.
After successive failures the next check uses 2, 4 and then 8 times the configured
interval, capped at one day without shortening longer intervals. The first failure
and the first check after recovery use the normal interval. Manual imports can still
run immediately. This affects fetching, not the publication timeline.

Bot source check intervals decide which feeds are due. Each run imports all new usable items returned by the bounded feed parser (up to 100 entries), retaining GUID history to prevent duplicates. The separate publication interval defaults to 30 minutes. Posts append to the RSS source’s own publication timeline; sources sharing a bot account do not delay each other. The first post appears immediately if that source’s timeline is empty or its previous interval has elapsed. Future posts stay hidden until their publication time. Changing the interval affects subsequent imports only.

Bot duplicate housekeeping inspects up to 1000 eligible posts per invocation and merges at most 500 copies. A lightweight text fingerprint prefilter avoids repeating the historical keeper search for unique texts; exact text bytes, author, links, tags and image metadata still decide every match, with a transactional recheck before merging. The run detail reports inspected candidates even when nothing was merged.

See [feed imports](../../docs/operations/feed-imports.md) for preview, templates,
attachments and publication behavior; [duplicate cleanup](../../docs/operations/bot-duplicate-cleanup.md)
for deduplication; and [scheduled tasks](../../docs/operations/scheduled-tasks.md)
for HTTP triggers, authentication and execution history.

## Embed posts

Choose **Embed post** on a public post to open the standard modal with a live
preview and a copyable iframe snippet. Social contributes public posts to core's oEmbed JSON/XML endpoint so compatible editors can
embed the original post URL. The card includes the author avatar, text, attached images, link previews and
click-to-load audio/video players, with no visitor session or account controls. See [the embedding API](../../docs/reference/api.md#embedding-public-posts-oembed-10)
for endpoint details and WordPress configuration.

## Link attribution

Configure UTM source, medium and optional campaign in site analytics settings.
Source defaults to the configured hostname, medium to `referral`; existing UTM
values are preserved. Link attribution does not record clicks or user identifiers.

## Development

Edit these canonical sources under `modules/Social/`. Prepare the ignored
`App/Modules/Social/` development copy with `php tools/modules/prepare.php`
from the repository root. See the [module catalog guide](../README.md).

Use the [test guide](../../tests/README.md) to select relevant Social domain,
HTTP, presentation and frontend regressions. Runtime and schema contracts are
in the [documentation index](../../docs/README.md).
