# Feed imports

The current Social module lets administrators connect RSS, Atom, and JSON Feed sources to bot accounts. A source preview does not add publications, record GUIDs, or change the schedule. Scheduled and manual imports use the shared Core/Tasks runner and the `feeds` task. Sources have separate check and publication intervals; progress and errors are available in administration and task history.

A successful write of a status and its GUID is atomic. Neither a rejected item nor a technical error consumes the GUID. Attachments and link metadata are prepared before the write; network requests are subject to shared checks. Scheduling details and run examples are in the [Social module guide](../../modules/Social/README.md#bots-and-feed-imports).

Core/Feeds contains the input format parser. The parser returns text and the original HTML (`description_html`, `content_html`) without editorial cleanup. HTML fields are untrusted data, not content ready for direct rendering. Social/Bots owns the import process, source state, WordPress enrichment, and conversion of annotations into post text. The parser returns categories as data; Social converts them into hashtags.

## Templates and attachments

A source can discover available feeds from a URL. Preview uses the same text preparation as import, but does not write publications, tags, links, GUIDs, or the source schedule. Images in the preview remain remote; WordPress enrichment may use a technical metadata cache.

To include an image attachment, explicitly add `{{image}}` to the template. Actual import downloads it under the standard file rules; it will not automatically add attachments without this token. A feed image takes precedence over verified WordPress REST enrichment. A YouTube thumbnail is not downloaded as an attachment; see [YouTube previews](youtube-thumbnails.md).

Each source has a separate publishing queue. Changing the publishing interval affects subsequent imports, not posts already scheduled. Deleting a source preserves its publications. An item is also skipped if another post by the same bot already links to its normalized article URL, including a pending post or an item from another source. A changed GUID alone therefore does not allow the item to be repeated.

For manual deployment, use matching versions of Core and Social and the built assets.
