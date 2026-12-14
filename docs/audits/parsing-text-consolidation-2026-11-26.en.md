# Parsing and text consolidation — November 26, 2026

English translation of the [archived original](./parsing-text-consolidation-2026-11-26.md). This document describes the state at the time, not current operating instructions.

This stage changes 9 existing runtime files, 5 existing test files, and 2 existing documents; this audit is the only new file. The number of affected runtime files before/after is **9 → 9**. No new runtime class or facade was created. Text already existed as the uncommitted result of an earlier move from Support; that move was neither a file removal nor a result of this stage.

## Confirmed findings and changes made

- [Text](../../App/Core/Text/Text.php) provides shared HTML conversion for the feed parser, metadata, excerpts, and bot annotations. It separates blocks with a space, preserves `<3`, normalizes whitespace, and truncates by Unicode characters. The existing excerpt contract continues to own its length and suffix.
- The distinction between encoded markup and escaped literal text is a real input contract. `htmlText()` decodes before removing markup by default; metadata explicitly uses `encodedMarkup: false`, meaning decoding occurs afterward. The X provider regression showed that mechanically unifying the order would remove legitimate literal `<b>bez HTML</b>`. Decoding is not recursive.
- [Metadata](../../App/Core/Links/Metadata.php) creates the document once and passes it to the protected `parseDocument()`; the [Social extension](../../App/Modules/Social/src/Posts/LinkMetadata.php) uses the same DOM for provider discovery. Metadata precedence, HTTP security, redirect/SSRF checks, and the oEmbed fallback are preserved. Use of a single DOM is verified by inspecting the code flow, not by a test counting internal calls.
- [PostCreation](../../App/Modules/Social/src/Posts/PostCreation.php) and [InlinePresentation](https://github.com/hybernia1/TinyCat/blob/3f7d08eec2cdd1d85b69647ff461bbc0580cf66a/App/Modules/Social/src/Posts/InlinePresentation.php) use the existing `InlineText::map()` instead of their own offset loops. A regression test protects URLs including an invisible character, query, fragment, and punctuation.
- [FeedParser](../../App/Core/Feeds/FeedParser.php) shares candidate validation between XML images and HTML images. It deduplicates repeated nonempty HTML inputs before DOM parsing while preserving attachment order and limits. JSON URLs are data strings and are not subject to HTML entity decoding, which has a separate regression test.
- FeedParser now owns XML audio enclosure extraction and also respects the `xml:base` of each enclosure. [Audio](../../App/Core/Links/Audio.php) retains `direct/isDirect/remote`; the public `enclosure()` remains a compatible delegate. This moves extraction; it does not remove a public API.
- [Importer](../../App/Modules/Social/src/Bots/Importer.php) formats errors through Text, without making this operation dependent on the feed parser. The public `FeedParser::text()` remains available.

## Ownership and body writes

Storing raw HTML as a post body **was not demonstrated**. The verified flow is:

1. FeedParser returns structured fields and temporary `description_html/content_html`.
2. [FeedPublication](../../App/Modules/Social/src/Bots/FeedPublication.php) selects the annotation and applies import editorial rules, removes ordinary URLs, and preserves supported videos. These policies remain exclusively in Bots.
3. `prepare()` creates the final `PostCreation` through the same input path as manual text; the object has a private constructor. Preview uses this pure preparation.
4. `publish()` calls `PostCreation::create()`. The SQL write to `social_posts.body` receives only `$draft->body`; links and media have separate writes.
5. [FeedStore](../../App/Modules/Social/src/Bots/FeedStore.php) wraps the GUID claim, publication, source mapping, and source state in a single transaction. Preview does not call this write flow.

The [write regression test](../../tests/domains/status/write-path-integrity.php) now prepares a real successful bot write from HTML paragraphs and verifies the exact stored plain-text body with a canonical mention/tag. Existing scenarios also verify rollback on link/history errors, retries, and duplicate claims. Manual-text tests protect entities as literal text, comparison characters, and `<3`. No ban on all `<` characters or automatic cleanup of historical user data was introduced.

The write test and its included image fixture had an incomplete migration from the old reflection-based configuration reading. They were fixed to use the public `snapshot()/configure()`; runtime configuration, data, and schema remain unchanged.

## Areas explicitly left separate

- The RSS HTML renderer remains in Ui: it escapes prose, creates links, and uses `splitTail()`. The similarity of a short loop alone does not justify a new token stream.
- The [embed card](../../App/Modules/Social/src/Posts/Embed.php) does render `status/card` and then modifies it through DOM/XPath. It is a candidate for a separate functional step with an explicit presentation variant and export tests; it is unchanged in this stage. Neither the root-relative `frame_url` fix nor the dialog controller was touched.
- The safe HTML sanitizer, network URL security, lexical URL parser, Social tracking/provider rules, and standalone `feeds/` application remain separate. Core did not take ownership of bot publication policy or domain SQL.
- Migrations, checksums, updater snapshots, translations, assets, and live-site settings were not changed in this stage.

## Verification

This is targeted verification, not a full preflight. The full suite and preflight were deferred until the release decision as explicitly requested. No benchmark, production import, commit, or release was performed. No speedup is claimed.

PHP lint, `composer style`, `composer analyse`, and the diff whitespace check passed. Successful groups were repeated only after a relevant fix; the results are spread across the following reports rather than presented as a single complete run:

| Report v `.work/tests/runs/` | Valid successful results |
| --- | --- |
| `20261126-204526-3d6eb782c9/report.json` | Module boundaries, dependencies, RSS; the following metadata step failed on X literal text and was fixed. |
| `20261126-204556-57fb05b776/report.json` | Metadata/DNS, audio, content-links; link-parser had a warning from a new regex, fixed later; the write was stopped by an old config fixture. |
| `20261126-204630-5902316965/report.json` | Link-parser without warnings; the write was stopped by another included config fixture, fixed later. |
| `20261126-204717-4310d93360/report.json` | Inline tokens, render-only partials, sanitizer, public exports, feed queue; post-text and Bots have newer, additional regression tests below. |
| `20261126-204729-6aa68e1ef9/report.json` | Final write-path integrity, including a real SQL write from HTML. |
| `20261126-204857-6d84e819ba/report.json` | Final post-text and Bots, including JSON URLs and manual entity literals. |

The intermediate report `20261126-204701-8ae8362a23` records an unsuccessful draft of the write regression test that changed the shared expected content; the final regression test keeps the same content and changes only the HTML preparation input. This run is not evidence of success. No SKIPs were reported in the selected groups that ultimately passed.

The frontend/native suite, full HTTP API contract, and build/asset report were not run: JS, CSS, templates, the dialog mechanism, and asset delivery were unchanged. Domain write tests use real Actions/import services and isolated MySQL fixtures. A browser smoke test on `https://tinycat.test/` verified that the feed and `/status/34` loaded, including the literal `< š`, without writing data. No visual screenshot or mobile check was performed; this is not a layout change.

## Deployment and compatibility

After a complete step, the dev PHP changes were synchronized to the external Laragon installation, and hashes of all 9 runtime files were compared at the end. No config, storage, uploads, tests, or dev dependencies were transferred; no build or deletion mirror was used.

New Social consumers must be deployed together with the corresponding core Text/Metadata: the old core lacks `htmlText()` and the `parseDocument()` hook. The retained public `FeedParser::text()` and `Audio::enclosure()` reduce breakage for old callers, but arbitrary combinations of old and new files are not a supported deployment. Published snapshots and migration files were not modified.
