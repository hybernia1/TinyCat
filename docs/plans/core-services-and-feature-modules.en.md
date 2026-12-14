# Platform services and composable feature modules

English translation of the [archived original](./core-services-and-feature-modules.md). This document describes the state at the time, not current operating instructions.

The implementation plan of November 12, 2026 builds on the [boundary audit](../audits/core-module-boundaries-2026-11-12.en.md). Stages 1A and 1B moved shared mechanisms into core. The subsequent completion of installation adapters, settings, templates, and Blog and Social coexistence implements the same runtime and independent feature activation. The original scope of the proposal is below; the actual contract is described in the [architecture reference](../development/core-and-modules.md). The [completion report](../audits/platform-completion-2026-11-12.en.md) documents the implementation, measured verification, and deployment of 6.0.0-dev.3.

Implemented in the subsequent work package: separate installation baselines for owners, legacy installer DDL from the selected catalog, lazy settings sections and their client-side labels, owner-provided email templates, general task detail extensions, homepage/theme/dashboard selection, publication type, and safe feature deactivation. The combined scenario continues from an existing isolated Blog database, adds Social, verifies HTTP/API, and deactivates and restores both owners without data loss.

The subsequent dev.4 extends Core/Discovery: active owners contribute to search and sitemap; Blog works independently and alongside Social. Publishing owns the general feed parsers and import preparation. The CLI uses the shared runner and core history even without the Scheduler adapter. The original specialized social search remains intact. The implementation, measurements, and deployment of dev.4 are documented in the [follow-up report](../audits/platform-discovery-and-tasks-2026-11-12.en.md).

## Target contract

Core provides identity, transport, DB, configuration, tasks, mail, the notification inbox, diagnostics, and the UI host. Services have an explicit owner, lazy initialization, and configuration. Neither the catalog nor registration opens a DB or session, runs callbacks, or performs DDL.

Each functional module has one location and its own initialization, declared dependencies, API, schema, translations, assets, and contributions to shared services. Core does not import its classes or know its tables or URLs. The owner supplies specific tasks, notifications, settings, search sources, and UI items through narrow contracts. Do not introduce Composition, an alternative bootstrap, or a general event bus without a need.

Publishing remains a shared domain module. Social, Blog, imports, and moderation are features that can be combined. Homepage/theme selection is separate configuration; an installation preset can be a list of IDs and defaults, not another PHP application. Core can have its technical resources in the same catalog.

## Stage 1: platform foundation and removal of reversed dependencies

Implementation breakdown: first complete **1A – tasks, settings store, and SMTP**; then **1B – identity, notification inbox, health, and shared HTTP/admin flow**. The original stage also includes data contract changes with their own migrations; 1A does not pretend to implement them merely by moving files. Each of these work packages has one final measured check. The second stage continues to address concurrent operation of functional modules.

**1A completed and verified on November 12, 2026:** the full preflight passed in 12 min 52 s; the [stage report](../audits/core-services-stage-1a-2026-11-12.en.md) describes the scope, skips, and remaining boundaries.

In 1A, the runner, history, context, diagnostics, and maintenance implementations are in `Core/Tasks`, the store is in `Core/Settings`, and SMTP is in `Core/Mail`. The existing names are compatible aliases. Their owners declare bot details, list ordering, domain config overrides, and temporary directories. Scheduler/Settings/Mail remain registration and presentation adapters for now; the installation schema and technical resources have not yet moved to separate core owners. This does not complete all of stage 1 or remove social dependencies from Notifications.

The subsequent part 1B moves identity, the general inbox, and health into core, social events into Status, and the shared HTTP flow into the kernel. It introduces a new non-destructive payload contract; the [1B report](../audits/core-services-stage-1b-2026-11-12.en.md) distinguishes completed services from the remaining installation and presentation moves. This part was verified across all 88 groups in subsequent runs (87 passed, Memcached skipped). The remaining installation adapters, settings, templates, and feature combinability are not marked as complete.

One cohesive rebuild of platform services:

1. Define the contracts for Identity, Settings, Tasks, Notifications, Mail, Health, shared administration, and the HTTP flow. Preserve public compatible entry points.
2. Move technical implementations into the corresponding Core areas; remove knowledge of Bots from the runner, Status from the general inbox, and social rules from general ordering and security mechanisms.
3. Hand over action rules, tasks, retention paths, settings, templates, and notification types to their owners. A notification supports an optional actor and an owner-provided subject.
4. Prepare new migrations and backfill for changed data ownership; preserve IDs, task history, read status, and deduplication. Do not change published migrations.
5. Integrate a unified administration host and mandatory technical HTTP flow. Modules can no longer override responsibility for the entire application with a global callback.
6. Update existing boundary checks and documentation to match the actual implementation. Do not allow arbitrary schema providers solely to move directories.

Done means: a task, a system health notification, login, and password recovery work without Status, Users, and Publishing. The default social installation preserves API, permissions, URLs, and data. The catalog itself can still be loaded without a DB or session.

## Stage 2: concurrent features and publication ownership

1. Remove Blog's and Site's global claims on the frame, root, and administration; the shared runtime selects the homepage and theme from the installation configuration.
2. Introduce an explicit publication type/owner and canonical links in Publishing, including backward-compatible conversion of existing rows through a new migration.
3. Update the shared feed, search, counts, sitemap, notifications, redirects, and cache together. A Blog must not be mistaken for a status. A shared view must be an explicit choice with the correct URL and permissions.
4. Split Site into platform services and social pages/widgets. Convert the dashboard, navigation, sitemap, and search to owner contributions.
5. Separate general import into Publishing from the Bots social adapter. Clean up facades and declare the actual dependency graph without masking cycles.
6. Update the build, installation selection, manifests, assets, translations, and guides so that Social and Blog can be enabled together or separately.

Done means: Blog has its own pages and articles; Social has its own statuses and relationships; both use the same identity, administration, and platform services without collisions. Deactivating a feature does not delete its data or break cleanup and updates.

## Verification by stage

Use inexpensive targeted checks during development. At the end of each complete stage, run one measured, appropriate set of checks through the existing runner and preflight; do not create another universal runner or repeat full package/browser scenarios after every move. Justify reruns by a bug fix or a change since the last run.

| Scenario | What it must demonstrate |
| --- | --- |
| Minimal core/catalog | No DB/session access or side effects during registration. |
| Identity without Social | Login, authorization, recovery, and lifecycle without social tables. |
| Tasks + Health + Notifications | A system message without Publishing and without a fabricated actor. |
| Blog | Article, canonical URL, permissions, admin, and own resources. |
| Social | Preserved feeds, reactions, moderation, imports, and existing contracts. |
| Social + Blog | No provider/route collisions, correct separation and content links. |
| Existing non-publication fixture | The module does not need the content table or the social runtime. |
| Activation and deactivation | Data preservation, safe notification fallback, owner cleanup. |
| Installation and supported update | New schema, data conversion, signatures, rollback, and compatibility. |

Extend existing scenarios where installations and fixtures can be shared; do not generate a separate full installation test for every method or module. Each stage report must list the groups run, times, skipped checks, cost of individual scenarios, and decisions on duplication. Preserve security, API/UI contracts, query budgets, and translation parity.

Deploy to the live installation only after acceptance of the relevant stage, a backup, and migration verification. Use the existing Laragon and external `tinycat.test` installation; do not start a separate Apache/MySQL instance or confuse the worktree with the deployed site.
