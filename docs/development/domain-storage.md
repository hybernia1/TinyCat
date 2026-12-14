# Domain data and standalone core

Core provides identity, security, and technical mechanisms. It does not create
generic publications, comments, tags, or media. A CRM does not need to install
any of these features. Functional modules own entire aggregates, including
their tables, rules, and HTTP interfaces.

## Fresh schema

Core alone has seven tables:

```text
users, password_reset_tokens, ip_action_limits, settings,
notifications, scheduler_runs, migrations
```

Social adds sixteen tables:

```text
social_posts, social_post_redirects, social_post_images,
social_terms, social_post_tags, social_links, social_post_links,
social_comments, social_post_likes, social_comment_likes,
user_followers, social_reports,
bot_sources, bot_feed_history, bot_source_runs, bot_source_posts
```

Core with Social has 23 tables. The authoritative ownership declarations are
`ModuleSchema` and the corresponding `Schema`, not this overview.
The shared `migrations` journal distinguishes `kind = global` from
`kind = schema`. The `stream` field retains the original migration stream ID.
The global release version is in `release_version`; the numerical schema
sequence is in `sequence`. Imported historical records may have an unknown
`applied_at`; new records contain the actual time. The schema version is
derived from the complete, contiguous history for `kind = schema`. It is not
written a second time to `module_installations`. Installation and update
progress, failures, and recovery belong to the shared updater journal and
its backup. HTTP only reads history and checks table readiness; it never
runs migrations.

The `module_installations` table must not exist before a schema change.
Version 9.0.5 alone is not enough: its updater may have kept older PHP classes
in memory. First complete the transition through the explicit lifecycle of
the original 9.0.5 sources with a database snapshot. Restore an inconsistent
state before proceeding. The current sources reject the leftover table
without changing data. The published retirement migration and journal remain
unchanged; a fresh database does not need its record. Historical stream IDs
still belong to the framework and Social; they are not module activation IDs.
Other historical tables are not automatically candidates for deletion.

Social retains its local `content_id` column and the historical
`kind = post` value, but its foreign keys point to `social_posts`. Entities
with different owners may have the same numeric ID. Identity is determined by
the owner and endpoint, not a global ID space.

## Shared mechanisms

| Core | What the module owns |
| --- | --- |
| `Core/Text`: URL parser and lexical text transformations | Publication policies, segments, limits, mentions, tags, and comment history |
| `Core/Links`: generic metadata, local URL classification, and applying UTM rules | Providers, presentation, authorized outbound links, and URL rules |
| `Core/Files`: raster validation and conversion, file references | Preview cache, variants, paths, attachments, permissions, quotas, and database references |
| `Core/Feeds`: parser for incoming formats | Import workflow, source, claim, GUID history, attachment preparation, and the write itself |
| `Core/Ui`: forms, dialogs, component renderer, AJAX, and RSS presentation | Post editor, discussion, resource, permissions, feed selection, actions, and transport URLs |
| `Core/Database`: transactions and stable cursors | Queries, row locks, and foreign keys for the feature |
| `Core/Discovery`: search, sitemap, and oEmbed | Visibility and canonical URL of the result |

Social owns the publication files in `App/Modules/Social/assets/content/`
and the `publishing.*` components, including translations, styles, and
explicit client dependencies. These do not imply a core service or a
Publishing module. A new module does not need Social to use forms or dialogs
and does not declare a `tinycat.publishing` dependency.

The aggregate and its relationships are written atomically. Prepare
attachments before the transaction and delete old files only after commit.
`ProvidesFileReferences` protects a file used by another installed owner,
including a disabled module. The retained `/uploads/status-images/...` paths
keep existing media working; do not make redundant copies just to rename URLs.

Core Notifications does not read any publication table. `subject_id` and
`payload_json` carry the producer's opaque subject and data without a domain
foreign key to a publication. The owner provides the type, meaning,
hydration, and cleanup; see the [notification contract](../contracts/notifications.md).
Account deletion includes installed but disabled owners.

<a id="archivace-migrační-historie"></a>

## Archiving migration history

The current runtime accepts completed 9.0.5 and newer installations without
`module_installations`. Older installations require the signed intermediate
releases listed in the [operations guide](../operations/updates.md#supported-update-baseline).
See the [authoring guide](module-authoring.md#maintaining-migration-history)
for making a new schema change.

`SchemaMigration` distinguishes an executable file from an archived record
with the original checksum. The archive is a contiguous prefix from version
1; only executable changes follow it. The prefix establishes the minimum
supported **owner schema**, independently of the core version or whether the
module is enabled. A schema with an archived prefix must have a separate,
executable current `fresh` baseline and must not use legacy adoption of
unassigned tables. A new installation still records the original history
covered by the fresh schema; it does not pretend to run missing files.

A signed format 4 descriptor uses explicit `file: null` for an archived entry,
alongside the original `version`, `id`, and `checksum`. The archived file
is not in the file inventory and is never executed. The installed history is
checked against this metadata; original records and timestamps are not
rewritten. Format 3 rejects archived entries. The remaining PHP and the fresh
baseline still undergo checksum and ownership checks. Independent module ZIPs
use format 2 for the same contract and require at least the checkpoint-aware
6.0.8 runtime.

The first release publishes the new reader with the original files in format
3. The next release may remove PHP only for a verified prefix, raises the
minimum to a checkpoint-aware runtime, and uses format 4. Original signed
releases remain unchanged. Supported intermediate releases are explicit; the
updater neither skips a missing transition nor assumes it happened because
tables exist. The same rule applies to installed but disabled owners and
independent module ZIPs.

Rollback still restores the standard snapshot of the database, sources, and
activation state, including PHP files removed by archiving. It does not
require rerunning those files or changing the original checksums.

## Supported updates

The current runtime does not split historical shared tables or convert data
for removed modules. Do not write new adapters for those cases. Preserve
original migration IDs, checksums, and journal entries; the original signed
releases are responsible for converting older installations. The baseline and
recovery requirements for a leftover `module_installations` table apply even
when the installation reports the correct version. The
[update procedure](../operations/updates.md#supported-update-baseline)
specifies the complete path.
