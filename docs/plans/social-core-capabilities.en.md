# Completion of shared core capabilities

English translation of the [archived original](./social-core-capabilities.md). This document describes the state at the time, not current operating instructions.

Status: plan following the [Social audit of November 12, 2026](../audits/social-core-capabilities-2026-11-12.en.md). Stage 1 is complete and [verified and deployed](../audits/social-core-stage1-2026-11-13.en.md); stage 2 is also [verified and deployed](../audits/social-core-stage2-2026-11-13.en.md). Stage 3 is [verified and deployed](../audits/social-core-stage3-2026-11-13.en.md); stage 4 is also [verified and deployed](../audits/social-core-stage4-2026-11-14.en.md). All four stages of this plan are complete. The plan is based on the current Core + Social + Blog, not the earlier product composition layer.

## Target rule

Core provides a functional framework and shared publishing services. A module registers its own data, content types, availability, permissions, routes, UI contributions, and events. A shared capability does not require Social to be enabled. Social remains one module with one manifest. New core services have no activation switches; the owner decides whether to use them on its content.

A move is complete only with the corresponding API, UI, translations, assets, installation, cleanup, and checks. Do not add pass-through domain adapters as a substitute for the proper contract. Preserve lazy registration without SQL or operational side effects.

## Stage 1: standalone public framework

**Result:** Neither Blog nor any other module needs the social theme for metadata, error pages, languages, analytics consent, or usable search.

- A shared document model and HTML head in Core/Ui; move the generic parts of Metadata/LayoutData and the shared Errors/HttpEntry handlers into the existing HttpKernel. The social theme retains its content, layout, and specific links.
- Connect the locale URL mechanism to the existing Router/LocalUrls/Localization. Owners declare paths, allowed query parameters, and canonical/alternate URLs; core contains no list of social or blog URLs.
- Move the generic language and consent UI, global search widget, and their assets and translations. Separate shared and social parts of the privacy/LLM presentation.
- Core/Admin gains a host for dashboard widgets and technical widgets; Social contributes social statistics. Preserve named landing pages.
- Remove pure pass-through Identity/Publishing facades from Social and move ordinary calls to the canonical classes. Preserve demonstrably necessary historical names through LegacyNames, without changing published migrations.

**Acceptance:** core without modules, Blog, Social, and their concurrent operation have the same technical document/error contract; the language switcher preserves the article; no shared path gains functionality only when Social is activated. Verify HEAD, JSON errors, a missing asset, an unavailable DB, and fallback without a DB; data and drafts must not leak into URLs. The social sidebar and feed must not appear in Blog alone.

## Stage 2: complete shared Publishing presentation and security policies

**Result:** Blog can use the same text and media infrastructure that Social previously wrapped for the most part.

- Move shared text segments, media/link resources, link cards, client-side players/previews, and optional local translation. Separate the editor mechanism from status settings. Integrate Blog into the shared presentation.
- Remove the dependency of shared default URLs and mention preparation on global callbacks set by Social. Apply extensions for an explicit owner context; activating Social must not inadvertently change article processing.
- Connect the UTM function to Core/Publishing, which already owns its settings. The safe destination resolver receives an authorized owner context; do not move social URLs and comment access into core as hard-coded branches.
- Extract RSS serialization and the oEmbed host, with contributions from owners. Blog will provide a real second source; Social will continue to select its own statuses and public URLs.
- Move general URL rules to Core/Security and content policy and settings to Core/Publishing. Preserve stored `moderation.blocked_urls` and their effect without Social. Network SSRF protection remains a separate transport-level control.
- Preserve the shared limiter/CAPTCHA; move social reputation quotas, cooldowns, and follow definitions to their actual owners. Derive retention from declarations. Fix the counting of articles toward social reputation.

**Acceptance:** the same safe rendering of text, links, and media in Social and Blog; distinct content limits and permissions remain intact. Disabling Social does not remove blocked domains or the shared UTM policy. Preserve query budgets, visibility, canonical URLs, SSR/JS parity, and local translation of the original text. Articles do not change social reputation. Shared assets must not load the status feed.

## Stage 3: discussion and reactions usable without Social

**Outcome:** Blog can explicitly enable comments and reactions through shared services; Social uses the same implementation with its own policy.

- First introduce a narrow target contract: owner/kind and publication ID, read/interact/manage permissions, canonical URL, and available capabilities. An inactive owner provides neither read access nor interaction.
- Move the entire transactional behavior of discussion and reactions: reads, writes from Actions, history, parent relationships, cache, cleanup, resources, and client-side presentation.
- Generic services emit an event; Social provides social notification types, recipients, reputation, and feed updates. The inbox and transport remain owned by Core/Notifications and Core/Mail.
- Preserve the existing status endpoints as authorized entry points to the same service. Blog registers its own use. Never merely extend the social endpoint by removing the `kind = post` filter.
- Prepare an explicit transfer of ownership of `content_comments`, `content_likes`, and `comment_likes`. Preserve IDs, relationships, history, read status, and notification deduplication. Do not change published migrations or checksums.

**Migration condition:** the historical `tinycat.status` stream cannot simply be renamed in its entirety to a core stream. The transition of current table ownership, the fresh schema, and any new core migration stream must respect the original history, schemaOwners metadata, disabled installed owners, and exact rollback. No table may be declared by two owners at the same time.

**Acceptance:** a real article comment/reaction in an isolated Blog-only installation, the same flow for a status, concurrent operation of both, and rejection of a foreign kind and an inactive owner. Verify permission boundaries, direct IDs, hidden/future content, parents, concurrent writes, deletion, and accounting cleanup even with an inactive module. The transition from dev.6 preserves existing data; fresh and upgraded installations have the same current schema.

## Stage 4: import mechanism with multiple publication targets

**Outcome:** Social and Blog both use a shared feed pipeline; it does not need another copy of the bot importer for each target.

- Build on the existing FeedParser, WordPressFeed, and FeedImport in Core/Publishing and the Core/Tasks runner. Separate fetch/claim/preparation/deduplication/diagnostics from source storage and the specific publication target.
- Social provides the bot identity, current source store, and status writer. Blog provides the article, its full body, and the relevant publication policy.
- Preview uses the same preparation as import, but does not claim the item, write success history, or change scheduling. A publication failure must not consume the external item or leave files without an owner.
- Preserve the `feeds` task, its modes and locks, history, GUID deduplication, intervals, and current bot UI. Extract a generic tabbed workspace only when there is a real second use, using the existing form/modal/list services.
- Do not rename or move bot tables wholesale. Any shared persistence requires a separately justified migration design, not a side effect of extracting the import function.

**Acceptance:** the same input feed creates both a status and an article through two explicit targets; importing an article requires neither a bot account nor Social. Retry, concurrency, interruption, duplicate items, and rejection do not change earlier guarantees. Both manual and scheduled runs use Core/Tasks, with no parallel runner or new server stack.

## Verification by stage

Run targeted checks during implementation; at the end of each complete stage, run one timed preflight and any targeted follow-up needed after a specific fix. Reuse existing fixtures and runners. Verify the owner matrix in the relevant domain fixture, not with four new complete update/rollback suites.

Add only scenarios for the new contract or reproduced bugs. Preserve relevant native modal/popover/UI regressions, SQL budgets, and released migration checksums. Report time, scope, skips, and any source changes during the run. Deployment to tinycat.test does not change activations, accounts, or operational content.
