# Core and module boundary audit

English translation of the [archived original](./core-module-boundaries-2026-11-12.md). This document describes the state at the time, not current operating instructions.

Date: 12 November 2026. Audit of the worktree at revision `ddc5768d5cfbe75939d1b9b2a6b3ccfbb8f5b7a3`, including the uncommitted rebuild. These are findings and an ownership proposal, not a description of a completed fix.

## Conclusion

Directory separation already exists, but semantic boundaries are incomplete. Technical services remain among optional modules, domain rules leak into shared services, and some manifests do not describe the actual dependencies. Blog and Social cannot yet safely be considered features that can be used simultaneously.

Core should own platform mechanisms: runtime, transport, database, identity and administration permissions, configuration, task scheduling, delivery, the shared notification inbox, diagnostics, and the UI host. Feature modules own the semantics of publications, user relationships, articles, imports, and moderation. Core can have its own tables, endpoints, translations, and administration. Its presence does not imply immediate opening of the database or session, or automatically available public registration pages.

Sharing among multiple modules is not in itself a reason to move something into core. `Publishing` is a shared publication domain; future e-commerce orders should not be forced into being posts. There is no need to bring back `Composition` or add runtime classes for individual products.

## Scope and method

I reviewed all 17 modules, seven core areas, their manifests, registrations, SQL, and principal service consumers, as well as assets and installation dependencies. The token-based inventory contains 268 module PHP files, 92 core PHP files, and 1,587 unique static file/class references. The counts include templates and migrations; they are not class counts.

In 13 of the 17 modules, there are references outside the transitive graph of declared dependencies. The scanner also captures compatible names and conditional branches; this is not proof that every reference occurs on every run. Static cycles do not prove recursive bootstrap. References in SQL, URLs, and configuration required manual review.

Local materials ignored by Git:

- Inventory and references (`../../.work/archive/storage-20261115/core-module-audit-20261112/inventory.json`).
- Isolated Social + Blog test (`../../.work/archive/storage-20261115/core-module-audit-20261112/social-blog-probe.json`).
- Boundary check output (`../../.work/archive/storage-20261115/core-module-audit-20261112/current-boundaries.log`).
- Measured checks report (`../../.work/tests/runs/20261112-001417-65b7217e46/report.json`).

The inventory records a fingerprint of 710 `App` files: `7ac787063adc3796e06f44a6029e24466f379870615526937a82d7315cb48286`. The supporting materials are not part of the distributed documentation. The audit did not read the production database or change the schema or the live `tinycat.test` installation.

## Map of all modules

| Area | Current mixing of responsibilities | Recommended owner |
| --- | --- | --- |
| Accounts | Login, recovery, roles, profile, and lifecycle; email notification preferences. | Core/Identity for the identity of a managed installation; Core/Notifications for channel preferences. The social profile remains outside identity. |
| Users | Social authors, following, and compatible Accounts facades. | The social module; neutral identities through a core contract. |
| Scheduler | Runner, locks, history, maintenance, administration, and bot details. | Core/Tasks for the mechanism and history; tasks, retention, and detailed panels belong to their respective owners. |
| Notifications | Inbox, deduplication, social types, SQL over statuses/comments, and email. | Core/Notifications for the inbox and channels; the producer owns the meaning, recipient, permissions, and link to the subject. |
| Health | Technical probes, daily policy, Scheduler history, and social delivery. | Core/Health built on Core/Tasks and Notifications; owners contribute probes. |
| Mail | SMTP, rendering, user selection, and all domain templates. | Core/Mail for transport and rendering; the event owner supplies templates and recipients. |
| Security | Limits, CAPTCHA, images, and specific social quotas. | Core/Security mechanisms and media services; action rules and exceptions belong to their respective owners. |
| Settings | Generic store and a central list of all domain fields. | Core/Settings for storage and the form; definitions, defaults, and validation belong to their respective owners. |
| Site | HTTP pipeline, page shell, branding, navigation, social homepage, dashboard, and sitemap. | Platform runtime, UI, and web protocols go to core; social pages and posts go to the social module. |
| Installation | A shared wizard that assumes a global social schema. | Core/Installation as orchestrator; selected owners supply schemas and initial data. |
| Updates | Facades of the existing core updater, administration, and maintenance. | One Core/Updates module with administration; preserve compatible entry points and supported updates. |
| Publishing | Publications, text, publication media, links, tags, and redirects. | A shared domain module; technical file and network operations use core. |
| Status | Statuses, feed, comments, reactions, mentions, export, and Publishing facades. | The social domain; separate comments/reactions only if an actual need to share them arises. |
| Blog | Articles built on Publishing, but with their own global frame and entry routes. | A domain module that can be enabled alongside others without taking over the runtime of the entire installation. |
| Bots | Imports, queue, parsers, and service actors; dependency on Status. | The import domain with an explicit publication target; the Social adapter must not be a requirement of the core runner. |
| Moderation | Reports, reputation, blocking, and direct changes to publication and user data. | An optional domain built on owners' contracts; basic transport security remains in core. |
| Search | Hard-coded SQL for users/tags/statuses, social URLs, and the feed. | Shared aggregation and UI can be in core; domains supply sources, SQL, visibility, and URLs. |

This map does not prescribe immediately renaming stable IDs or merging Users and Status. Dependencies and ownership must be fixed first, followed by physical organization.

## Key findings

### 1. The scheduler is a platform service; its tasks are not

Runner (`../../App/Modules/Scheduler/src/Runner.php`) provides validation, a database lock, measurement, and history. Task contracts are already in Core/Modules and Core/Support/TaskContext. By contrast, administration (`../../App/Modules/Scheduler/src/Administration.php`) calls Bots/Resource and renders bot results. The specific panel belongs to Bots. FileCleanup knows the status, avatar, and link directories: a shared sweeper can be in core, but the data owner must supply the paths and retention policy.

The current mechanism is not a general persistent queue or a complete cron DSL; individual tasks also determine when they are due, and an external cron triggers execution. The refactor should not introduce another parallel engine. Preserve task IDs and `scheduler_runs`. Review the lock identity derived from the application's physical path, especially when moving an installation.

### 2. Notifications combine the inbox with the social domain

Delivery (`../../App/Modules/Notifications/src/Delivery.php`) knows about content, comments, mentions, users, and social email types; ordinary creation requires an actor. The system health type has a special branch without an actor. Inbox (`../../App/Modules/Notifications/src/Inbox.php`) assembles social URLs, JOINs, and types. As a result, Health (`../../App/Modules/Health/src/Service.php`) needs a module that depends on Status for a system alert.

The core inbox must also accept a system notification without an actor and a subject belonging to another module. The producer supplies a stable type, a subject reference, and presentation and availability rules. Core should not JOIN `content_comments` or know about `/status/…`. When the owner is inactive, a safe fallback must exist without leaking hidden data. Preserve IDs, read state, deduplication, and history. A schema change requires a new migration and data conversion; moving PHP alone is insufficient.

### 3. Social and Blog compete for the entire application

Site/Module (`../../App/Modules/Site/src/Module.php`) and [Blog/Module](https://github.com/hybernia1/TinyCat/blob/fe85392a61fa998f1efcbe7b7c397a1e61dd540f/App/Modules/Blog/src/Module.php) both provide a global frame. Isolated initialization of the current Social selection with Blog added ends in `Conflicting page presentation providers.`, before PDO or the session is opened. Blog also takes over entry and administration routes.

Core must own the shared HTTP flow and administration host. The choice of homepage and theme is installation configuration separate from the list of active features. Blog can own `/blog`; Social can own its pages; shared administration can own their entries. Passing the entire response through Startup.response currently moves technical checks into Site. This is an ownership and verifiability issue, not a proven vulnerability.

### 4. Publications do not yet have a safe contract for multiple kinds

[Blog/Articles](https://github.com/hybernia1/TinyCat/blob/fe85392a61fa998f1efcbe7b7c397a1e61dd540f/App/Modules/Blog/src/Articles.php) stores the preview in `content` and the specialization in `blog_articles`. The Publishing schema (`../../App/Modules/Publishing/migrations/v1/mysql.php`) does not distinguish publication kind or owner. The social feed (`../../App/Modules/Status/src/Feed.php`) and search (`../../App/Modules/Search/src/Queries.php`) read the shared `content` without separating articles. Static analysis therefore does not guarantee that an article will not appear as a status.

Publishing needs an explicit kind/ownership, selection rules, and a solution for the canonical link. Review the feed, search, sitemap, redirects, counts, and notifications together. Existing rows must be given backward-compatible meaning; new filters and indexes must respect query budgets. Orders and other non-publication domains do not thereby become records in `content`.

### 5. Settings, Mail, and Security need to separate mechanisms from rules

Settings has a shared store, but the central administration definitions know about moderation, content, SMTP, and templates. Adding Blog must not require editing this list. Mail should share SMTP and the renderer; Identity owns welcome messages, and Social owns reactions. Password reset must not require a social notification inbox.

Security contains specific quotas and roles for publishing, comments, and bots alongside technical limits. General limit counting belongs in core; their meaning belongs to the owner. CAPTCHA for login is an Identity policy; the favicon variant is branding, not a general security operation on images.

### 6. Core contains domain dependencies even without imports

[AdminSorting](https://github.com/hybernia1/TinyCat/blob/fe85392a61fa998f1efcbe7b7c397a1e61dd540f/App/Core/Support/AdminSorting.php) contains a fixed list of bot runs, sources, reports, endpoints, DOM targets, and SQL aliases. The general sorting parser and validation can remain in core; the list owner supplies the definition. Namespace checks do not reveal these string dependencies.

Core/Database, Http, and most of Support remain shared infrastructure. RichText, general sanitization, pagination, and formatting are not automatically social features. Core/Modules should remain a clean catalog and validator; Core/Runtime needs clear ownership of services instead of unrestricted overwriting of global callbacks. Core/Ui should be a host, not a catalog of social widgets.

### 7. Manifests and checks do not reflect all actual boundaries

Bots, Health, Installation, Moderation, Notifications, Scheduler, Search, Security, Settings, Site, Status, Updates, and Users have references outside the declared transitive graph. For example, Search declares an empty `requires`, but uses Status, Users, Site, Accounts, Moderation, and Security.

The static graph forms a large group of Accounts, Installation, Mail, Moderation, Notifications, Publishing, Search, Security, Settings, Site, Status, Updates, and Users, and a separate Bots–Scheduler cycle. Simply adding all dependencies would entrench the mixing; first separate responsibilities, then refine the manifests.

## Other cross-cutting areas

- Identity: Accounts is the platform foundation; Users handles social profiles and following. Moderation must change accounts through an authorized contract, not own their SQL. Preserve lifecycle callbacks, cleanup for inactive installed owners as well, and file operations after a successful commit.
- Sitemap, search, navigation, and dashboard: put the shared protocol and host in core, and data sources and visibility in the domains. Site currently knows about social tables and sections.
- Assets and translations: retain one catalog of selected owners. The legacy CSS index determines order, but AssetGraph filters the selected styles; it is not correct to say that all modules are always loaded. Remove central knowledge of their order only after verifying the cascade. Technical admin assets are not a business module.
- Installation and updates: the shared orchestrator uses owners' schemas. The old global base exists for compatibility, not as a model for new modules. Preserve signatures, manifests, rollback, and validation of schema provider ownership.
- Storage: shared I/O and path security belong in core; domain directories, retention, and permissions belong to the owner. Ignored files are not automatically waste.
- Feeds is a separate application; the audit does not establish a reason to merge it. Tools and test runners are not runtime modules. Tests should also verify feature combinations, not just namespaces and the default social installation.

## Verification and limitations

Only `module-boundaries.php` (1,193 checks, 0.206 s) and `dependencies.php` (1,592 edges, 0.264 s) were run through the existing measured runner; both passed. The difference from the inventory reference count results from a different methodology and scope. Passing these checks does not confirm a clean semantic separation. The other 86 groups and the full preflight were not run for the documentation audit. The Social + Blog test confirmed an initialization conflict, not HTTP or DB behavior.

Follow-up work and acceptance: [implementation plan](../plans/core-services-and-feature-modules.en.md).
