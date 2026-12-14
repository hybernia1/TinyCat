# Stage 3: Shared discussions and reactions

English translation of the [archived original](./social-core-stage3-2026-11-13.md). This document describes the state at the time, not current operating instructions.

Date: November 13, 2026. Follows the [plan](../plans/social-core-capabilities.en.md) and [stage 2](social-core-stage2-2026-11-13.en.md).

Status: completed, verified, and deployed to tinycat.test as `6.0.0-dev.7`.

## Implementation

Core/Publishing owns `Comments`, `Reactions`, the discussion cache, transactional `Interactions`, the canonical `DiscussionResource`, and shared components for comments, reactions, forms, and history display. `LegacyNames` preserves historical names. Social provides its own status entry points and a narrow content policy; Blog registers article entry points on the same service. The difference is more than simply removing the `kind = post` filter from the Social endpoint.

`InteractionPolicy` registers lazy owner decisions. The target contains the owner, type, ID, canonical URL, permissions, and capabilities. A write locks the publication and rechecks access and the associations of the comment and its parent. Repeating a requested reaction state adds nothing. History, changes, and domain callbacks are transactional. Social retains cooldowns, reputation limits, recipients, and notification types; articles are excluded from Social statistics and Social's recent-comments overview. Cleanup of Social notification subjects on account deletion also participates when Social is installed but inactive.

The notification record and quota remain in the transaction; email and the transport cooldown are deferred through shared `Transactions::afterCommit` until after the outer commit. Rollback also discards these effects. Reads inside a transaction do not carry uncommitted comments or reactions into the request cache. Public replies and likes also reject an invisible comment or a parent by an inactive author.

Blog provides SSR discussion, AJAX comments and reactions, and an authorized editor on demand. Initial HTML and dynamic additions use the same components. Updating a comment or reaction does not overwrite other text in progress. Social attaches its menu through an optional extension of the shared component. The article client is a separate `/articles` scope; the Blog archive does not load the discussion editor for it.

## Ownership and migration

Publishing takes over current ownership of `content_comments`, `content_likes`, and `comment_likes`, as well as their original `tinycat.status` stream at version 1. Its own `tinycat.publishing` stream advances from version 2 to 3. The descriptor's `schemaOwners` explicitly records the transfer; Social no longer declares the stream or tables. The historical ID was not renamed and did not become an activatable core module. The original migration file in Social is untouched; an identical copy is under core, with the same migration ID and checksum. Existing installations do not replay the migration. Fresh installs and upgrades use identical DDL with the original names and relationships; existing rows and history are not rewritten. The development runtime is `6.0.0-dev.7`.

A direct upgrade check revealed that dev.6 rejects an empty table list in a schema. The transfer therefore uses the existing multi-stream contract and stable history, not an empty stream or a new copy of the tables. The schema validator is not relaxed for this change. A Blog-only installation without the shared tables explicitly installs the transferred stream during upgrade; Social is not required.

The new `tinycat.publishing.interaction-ownership` checkpoint verifies the readiness of the original stream and the presence of the tables; it changes none of their rows or DDL. Its own new ID does not replace the original history. Advancing the main stream ensures a database snapshot during a standard update, so rollback also restores the exact registry state and original ownership. A Blog-only upgrade without the historical stream installs it separately through the existing schema synchronization.

The live tinycat.test instance comes from a global installation (`legacy: true`), not a separate module installation schema. Its `schema_migrations` therefore remains global, and no fabricated historical stream is added. `20261113_001_shared_interactions` checks existing columns without rewriting tables or rows and provides a standard database snapshot for rollback. In this mode, the descriptor does not list managed framework streams; the framework provider registry verifies the change of current owner.

## Verification and deployment

The style migration preserved exactly all 760 rules, including their counts; the group order changed to favor shared presentation, along with the corresponding cascade references. The new `/articles` scope has a separate budget for the shared discussion editor. In the shared platform, it measured 371,819 B raw JS and 78,931 B gzip; the limit is 376,832 / 81,920 B. For `/`, the raw JS limit increased by 4,096 B to 369,152 B because of shared components and their ownership dependencies. After the generic transport was separated, the gzip limit increased by 512 B to 78,464 B; the check measured 77,977 B, which exceeded the previous limit by 25 B. No other existing limits were increased.

The source asset audit now distinguishes an available named capability from the bundle actually delivered. It checks declared framework exports even without an active consumer, but does not add them to pages by doing so. This allows the default Social build to pass the check without loading the article discussion controller; per-scope budgets still measure only the actual selection. An unassigned file remains an error.

The regression also caught an error when creating a cleanup participant from an inactive module: the factory now runs in the catalog of relevant available owners; callbacks are still evaluated only during explicit cleanup. Two domain fixtures now reject premature termination with an HTTP error and process exit code 0, so the runner cannot mistake it for a successfully completed scenario. Neither the number of main groups nor frontend scenarios increased; MySQL concurrency uses a small worker in an existing group.

The final summary covers all 88 main groups, 38 frontend scenarios, and 7 preflight checks. The entire Memcached test was skipped because the local server was unavailable; a negative symlink scenario on Windows also could not create a symlink. PHPStan, lint, style, translations, boundaries, API, UI, both asset selections, and installation/update/rollback scenarios passed.

These are preflight and subsequent measured runs after specific fixes, not one uninterrupted green preflight. Successful unaffected groups were not rerun; the relevant native scenarios and Blog fixture were rerun after changes to the transport contract. The sum of the latest successful measurements is **14 min 37.627 s**; the sum of all measured attempts, including fixes, is **32 min 47.704 s**. This is not the total work time; separate commands outside the runner are not included.

Largest recorded groups and scenarios:

| Scope | Latest successful time |
| --- | ---: |
| Signed module lifecycle | 164.876 s |
| Update and rollback rehearsal | 116.004 s |
| Native touch regression for popovers | 100.547 s |
| HTTP API contract | 85.971 s |
| Blog in isolation, concurrency, and native UI | 72.335 s |

The 38 frontend scenarios total 231.647 s. Further optimization should focus on these large existing groups and their fixtures' work; duration alone is not a reason to remove a distinct security or rollback guarantee. No new independent full integration copies were created. Detailed times, scopes, attempts, and results are in `.work/archive/storage-20261115/social-core-stage3-20261113/verification.json`, with raw reports in `.work/tests/runs/`.

## Live verification

A private signed dev.7 update package with dev.6 as the minimum version was created for tinycat.test. Its signature and manifest were verified by the actual original dev.6 runtime. The standard updater performed the transition with a shared lock, maintenance mode, a database snapshot, and a restorable backup: `E:/laragon/www/tinycat/storage/updates/backups/6.0.0-dev.6-to-6.0.0-dev.7-20261113-213536-7098dc74`. No public release was issued, and a commit was not part of this stage.

**86 HTTPS checks** passed with TLS verification: article discussion, anonymous permissions, rejection of an article through the social entry point, RSS/oEmbed, languages, errors, private administration, and shared and article assets. The live smoke test was anonymous; isolated installations verified authorized mutations, modals, drafts, and independent activation. The module manager is usable, and Blog and Social remained active.

The hashes of all 1,143 package files and the removal of its declared obsolete files were verified. All 27 table schemas remained identical. The byte hashes of rows in the other 26 tables remained unchanged even after the HTTPS smoke test; the migration registry has exactly one new checkpoint, and all original records remained unchanged. The 11,633 publications, 38 accounts, inventory of 9,142 media files, configuration, and activations were preserved. The provider registry confirms the transfer of `tinycat.status` from Social to Publishing. Maintenance mode is off.

The exact original bytes of 49 published migration files and the preservation of all historical deletion manifest entries were also verified. Results are in `deployment-verification.json`, `live-package-verification.json`, `live-smoke-combined.json`, and the relevant snapshots in the ignored stage directory.

Stage 4 remains: an import mechanism with multiple explicit publication targets and a final assessment of the overall test structure and costs.
