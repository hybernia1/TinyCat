# Stage 2: shared Publishing and content policies

English translation of the [archived original](./social-core-stage2-2026-11-13.md). This document describes the state at the time, not current operating instructions.

Date: November 13, 2026. This follows the [plan](../plans/social-core-capabilities.en.md) and [stage 1](social-core-stage1-2026-11-13.en.md).

## Implementation

- Core/Publishing owns `Segments`, `Resource`, `Images`, the editor, local translation, link cards, and players. Social provides inline semantics for mentions and tags and navigation for statuses and comments. `TextPolicy` is tied to the owner and a specific `content.kind`; Blog prepares `article` without the side effect of Social initialization.
- `Core/Security/UrlRules` only normalizes and compares rules. Publishing owns their configuration, evaluation, and API, including the retained key `moderation.blocked_urls` and URL `/api/moderation/blocked-urls`. Disabling Social no longer removes article settings or protection.
- `Publishing/Outbound` shares UTM handling and checks that a link is associated with authorized text and attachments. Social validates statuses, comments, and redirects; Blog validates articles. The core resolver contains no Social SQL or list of domain URLs.
- Social/Moderation/ActionPolicy owns reputation quotas and cooldowns. The Social post count filters by `kind = post`; articles do not grant Social reputation. Social declares the follow budget, and the general limiter derives retention from the declared windows and mandatory framework rules.
- `Publishing/Rss` serializes owner data. Blog contributes `/blog/feed`, while Social continues to select its author, tag, and search feeds. Core hosts `/oembed`; owners contribute lazy `EmbedSource` instances. A foreign origin is rejected without fetching; the owner callback rechecks public visibility. Blog provides an article summary, while Social retains its embed frames and rules.

Blog uses the same text and media components and the shared editor. It accepts a multipart image and image removal. Metadata for up to three preview links is prepared before the transaction. The article specialization and shared publication are written atomically; the owner record is locked during updates. A new file is cleaned up on failure; the previous file is removed only after commit. For media changes, the service rejects an external transaction owned by another caller because it must own the commit point. Neither the schema nor published migrations change at this stage.

## Client-side dependencies and size

An asset manifest can declare a passive named capability (`id`, `routes: []`), and a consumer can select it via `uses`. The loader checks for collisions, missing dependencies, and cycles within the currently active catalog. Selection includes scripts, components, styles, and translations. Core provides `publishing.editor`, `publishing.media`, and `publishing.presentation`. This does not add the Social feed or Social controller to Blog.

The limits for shared scopes remain unchanged. Only `/admin/articles` receives a limit of 249,856 B of raw JS and 57,344 B gzipped instead of 223,232 / 51,200 B: it now loads the shared editor and image handling, which the original textarea did not include. The measured size at introduction was 246,055 / 55,941 B; CSS remained below its original limit. The distribution superset build test directly verifies subsequent minor changes and the resulting limits. The server-side article body renderer is not sent to the client catalog until the client flow actually needs it.

The style split preserved all 759 original rules, including their counts, and added one for article text. The order of the core/Social groups is now captured in a new cascade reference. Existing CSS class and data attribute names were retained for compatibility with contracts; this is not another Social implementation inside core.

## Verification

The existing Blog fixture now covers blocking without Social, normalization isolation, RSS/oEmbed and their visibility and origin, authorized outbound links, shared HTML components, a multipart image, replacement rollback, and removal after commit. Concurrent tests check both oEmbed providers and that articles are excluded from reputation counts. The registration test verifies lazy embed callbacks; the resource test verifies named client dependencies, a missing owner, a cycle, and a conflict. The counts remain 88 main groups and 38 frontend scenarios.

The first preflight stopped at a test that still assumed Social suggestions were present in every editor. The test now passes an explicit policy. Further corrections included the cascade reference and the old blocked-URL payload, which Publishing now owns. Follow-up runs do not repeat all groups that already passed. The final summary covers all 88 main groups, 38 frontend scenarios, and 7 preflight entry checks. The only skip is the Memcached integration because the local server is unavailable. These are preflight and follow-up runs after fixes, not a single uninterrupted green run.

The sum of the latest successful measurements is **14 min 14.382 s**; the sum of all measured attempts, including fixes, is **22 min 35.865 s**. These are sums of individual durations, not total work time; checks run separately outside the runner are excluded. Final PHP lint, style, PHPStan, module boundary, dependency, translation, UI, and modal contract checks also passed. The final Blog scenario also verified OG/JSON-LD image metadata, isolated database scenarios, and native UI. No new universal runner or additional full copy of the integration suite was created.

Detailed results and timings are in the ignored `.work/archive/storage-20261115/social-core-stage2-20261113/verification.json`; individual reports remain in `.work/tests/runs/`.

## Deployment to tinycat.test

Deployed using the shared deployment lock: 221 verified runtime file changes, including 8 deletions. The backup is outside the repository: `E:/laragon/backup/tinycat-core-stage2-20261113-203935.zip`. The version remains `6.0.0-dev.6`; no new distribution release was issued.

58 HTTPS checks passed, including articles, RSS, JSON/XML oEmbed, rejection of a foreign origin, and rejection of an invalid outbound link. Blog and Social remained active, and the module manager remained accessible. The live smoke test was anonymous; isolated test installations verified authorized writes and editor operation.

Checks before and after deployment confirmed the same 11,633 publications, 38 accounts, 9,141 media files, and 27 tables, as well as matching publication content hashes, media inventory, configuration, and activation metadata. Maintenance mode is off. Neither schema nor data was migrated. Details are in `deployment-verification.json` alongside the test summary.

The existing configuration advertises the canonical article URL with `http://tinycat.test`. The oEmbed smoke test therefore passes this advertised URL; the requests themselves use HTTPS. Neither the configuration nor strict origin checking was changed for the test.

## Remaining stages

Discussions, reactions, their permissions, and the transfer of table ownership are a separate stage 3. Final verification and assessment of test costs belong to stage 4.
