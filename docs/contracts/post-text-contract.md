# Shared post text rules

`Social/Posts/PostCreation::fromText()` prepares the body of new and edited Social posts.
Manual input, API, bot preview, and import use the same owner-provided preparation.
`PostCreation::normalize()` owns shared whitespace and text normalization.
Social handles mentions, tags, links, and limits directly, without a policy registry.
Before this preparation, comments also validate their own limit and remove external
URLs in `Discussion/Interactions::body()`; rendering preserves comment IDs.
Manual posts, edits, and comments keep “Read more” prompts and boilerplate such as
“The post … appeared first on …”. Only bot imports and their non-writing previews
call `FeedPublication::cleanImportBoilerplate()` before shared preparation.
The editorial rules below apply to imports and card descriptions, not manual bodies.

The same cleanup applies to link card descriptions when storing metadata and when
displaying a stored preview. Older cache entries therefore do not expose removed
boilerplate.

- Line endings are LF. Use one space between words on a line; normalize tabs and
  nonbreaking spaces and trim leading and trailing spaces on each line.
- Preserve individual lines and paragraphs. Use at most one blank line between
  paragraphs. Remove invisible U+200B and U+FEFF outside URLs; preserve emoji and ZWJ.
- Normalize excerpt markers `[…]` and `[...]` to `…`. Do not fill in missing text
  or delete the last incomplete sentence.
- Remove standalone prompts `Read more`, `Continue reading`, `Keep reading`, `Číst dál`,
  `Číst dále`, `Číst více`, `Přečíst více`, `Přečíst celý článek`, `Celý článek`,
  and `Pokračovat ve čtení`. This includes a trailing prompt after a period,
  question mark, exclamation mark, or ellipsis, and a prompt before a URL.
  Ordinary sentences such as “I want to read more about fiction.” remain.
- Remove trailing automatic boilerplate `The post … appeared first on …`.
- Preserve URLs, their parameters, fragments, hashtags, and mentions. Do not
  translate, restyle, or impose a new paragraph template on the text.

`Social/Bots/FeedPublication` explicitly applies the same cleanup to excerpts.
It also removes HTML links whose labels exactly match a prompt (including the short
forms `More` and `Více`), preserves spaces between HTML blocks, and applies the same
rules to the resulting excerpt. The existing rule for excerpt links remains:
the standalone article link replaces ordinary URLs, while supported video URLs
remain. The core parser preserves the original HTML and text without these
editorial rules. This Social import rule does not apply to manually written posts.

`Core/Text/Text::htmlText()` owns generic HTML-to-text conversion. It preserves
block boundaries as spaces, normalizes whitespace, and limits length in Unicode
characters. By default, input can include entity-encoded tags. Metadata uses
`encodedMarkup: false`: remove actual tags before decoding entities so escaped
literal text from providers stays text. Decoding is not recursive. The result is
not safe HTML; the output destination still escapes it. For manually entered text,
`plain_text_limit()` does not decode entities and preserves `<3` and comparisons.
`excerpt()` uses HTML-to-text conversion while keeping its existing truncation suffix.

`Core/Text/InlineText::map()` separates literal URLs from editable prose.
Social uses it for text normalization and emoticons. This pass does not rewrite
the query, fragment, or punctuation inside a recognized URL.

## Manual input and import limits

Social declares the body limit in `PostCreation::rules()`. Manual creation and
editing validate the original input with the shared validator before casting and
preparing text. An invalid type or more than 2000 Unicode characters returns HTTP
422 with a `body` field error; the editor keeps the entire draft. An empty body
is allowed if an image is attached. `Validator::constraints()` derives editor
metadata from the same rules.

Feed import uses `PostCreation::fromText()` and retains existing excerpt truncation
to the owner's limit before deriving relationships. Comments have their own rules
in `Interactions::rules()` and return a `comment` field error if over the limit.

## Transaction and publication result

Edits lock the current post and image reference, then recheck existence, Social post kind,
ownership/authorization and the text-or-image invariant. A previously loaded
image is not a write input. Deletion takes the same parent lock before reading
cleanup references. Link and image preparation happens before the transaction;
superseded files are deleted after the outer commit, new files on rollback.

Manual creation and editing persist inbox mentions atomically with the post.
Email runs after commit. Delivery, moderation-counter and result-projection
failures are diagnosed without reporting a committed write as failed. The
response retains its success code and post ID; unavailable projections can be
`null`. Imports keep their own policies and the shared transaction for the post,
GUID history and source mapping, without adopting manual notifications or quotas.

## One-time database cleanup

This CLI-only tool is not a migration and does not run automatically:

```sh
php tools/maintenance/post-text-cleanup.php plan /private/path/post-text-plan.json
php tools/maintenance/post-text-cleanup.php apply /private/path/post-text-plan.json
php tools/maintenance/post-text-cleanup.php restore /private/path/post-text-plan.json
```

The plan contains original and proposed bodies, IDs, authors, and publication times.
Store it outside the public web root because it includes nonpublic and scheduled
posts. An existing file is not overwritten. Review the specific changes before
writing. The transactional write locks rows and rejects concurrent edits, rolling
back the entire batch on conflict. Restore likewise checks current bodies so it
does not overwrite later edits.

Cleanup processes posts from all authors. It changes only `social_posts.body`,
without recalculating timestamps, moderation states, media, relationships, or
import history. The plan skips cases where the resulting body would be empty or
recognized links, hashtags, or mentions would change. Do not fix them automatically.
Preview again after cleanup to verify no further safe changes remain.

Verification: `php tests/domains/status/post-text.php`, `php tests/domains/status/write-path-integrity.php`,
`php tests/domains/bots/run.php`, and the shared suite `php tests/run.php`.

Tag normalization, token extraction and storage preparation use the canonical
`Social/Posts/Tags::normalizeTag()`, `tagTokens()`, `extractTags()` and
`normalizeTagText()` methods. `Tags::MAX_BYTES` is the shared storage byte limit.
They preserve URL text, reject numeric tags and deduplicate normalized tags.
