# YouTube thumbnails

YouTube cards use direct `i.ytimg.com` URLs. On viewports up to 759 CSS pixels wide, `<picture><source media>` selects `default.jpg`; wider viewports use `mqdefault.jpg`. The small thumbnail is typically 120 × 90 px and the medium one 320 × 180 px; see [YouTube thumbnail sizes](https://developers.google.com/youtube/data/reference/rest/v3/thumbnails). The choice depends on viewport width, not pixel density: high-DPI phones do not automatically download a medium or large thumbnail.

`Social/Posts/Providers::youtubeThumbnails()` derives the URL from a validated video address, including short links, Shorts, and live videos. It does not accept an arbitrary host or ID from metadata. The same resource serves PHP rendering, JSON/AJAX, and the exported player. oEmbed uses the medium thumbnail.

`social_links.image_url` remains empty for these videos. Both metadata preparation and storage reject retaining a local image; YouTube does not enter the image download queue. The import also does not download the thumbnail as an image attachment, even when the source has `{{image}}` in its template. Titles, descriptions, and playback remain unchanged. Other providers and custom image attachments continue to use their existing paths.

## Repairing existing records

CLI only, from the root of a source checkout with the Social module properly prepared and the target database configured. This tool has no `--root` parameter; before running it, verify which installation the configuration belongs to. The distribution ZIP does not include the tool. A development checkout can point to a live DB; it is not an isolated fixture.

```sh
php tools/maintenance/youtube-thumbnail-cleanup.php
php tools/maintenance/youtube-thumbnail-cleanup.php --apply --backup=/private/path/new-backup.json
```

The default mode is read-only. A write backs up the original values, locks and checks rows for concurrent modification, and transactionally clears only `image_url` for recognized YouTube videos. It does not delete links, posts, or their associations. Repeating the operation schedules no further changes. The backup contains the original IDs, URLs, and image paths.

The returned `paths` are candidates for a separate file review. Before deleting them, check the remaining references and the exact `/uploads/links/YYYY/MM/<40 hex>.webp` path. Shared images must not be deleted. For a remote deployment, first deploy the runtime, shared components, and built assets with the manifest, then repair the database, and finally delete the verified files.

Regression checks: `php tests/domains/status/link-parser.php`, `php tests/tools/youtube-thumbnails.php`,
`php tests/domains/bots/run.php`, `php tests/presentation/view-templates.php`,
`php tests/http/api-contract.php` a `node tests/frontend/youtube-thumbnails.cjs`.
