# Platform services: identity, inbox, health, and HTTP

English translation of the [archived original](./core-services-stage-1b-2026-11-12.md). This document describes the state at the time, not current operating instructions.

Date: 12 November 2026. Follows the [boundary audit](core-module-boundaries-2026-11-12.en.md) and [stage 1A](core-services-stage-1a-2026-11-12.en.md). It describes the completed part of 1B, not the completion of all previously proposed platform and domain moves.

## Implementation

| Owner | Responsibility |
| --- | --- |
| Core/Identity | Authentication, passwords, registration, recovery tokens, profile, roles, administrative writes, lifecycle, deletion participants, and account locale. |
| Core/Notifications | General storage, deduplication, marking as read and deletion, cursors, selection of active subject providers, and a neutral schema helper. |
| Core/Health | Probes, HTTP measurements, evaluation, daily run, history, and system notifications to administrators without an actor. |
| Core/Runtime/HttpKernel | Security headers, maintenance, readiness, dispatch, and discarding partial output on error. |
| Status | Social events, historical references, SQL over publications and comments, subject visibility, and canonical social URLs. |
| Existing technical adapters | Manifests, registration entry points, and presentation resources for Accounts, Notifications, Health, Scheduler, Settings, and Mail. |

Internal consumers use core names; the original names remain as aliases or narrow compatibility facades. The presentation-layer `legacyUser` belongs to Accounts/Resource, not the core read model. The lifecycle still collects installed inactive owners and performs irreversible file cleanup only after commit.

The Exception, Participant, Deletion, and lifecycle interfaces have compatible type aliases registered as soon as the core type is loaded. This also preserves legacy `catch` and `instanceof`, which do not themselves trigger autoloading of the original name.

`NotificationType` is a lazy owner contribution: a stable ID, batch subject enrichment, and a target link. Registries reject duplicate types and multiple inboxes. A hydration group shares one query among types belonging to the same owner; it does not merge callbacks from different owners. Core does not JOIN content or comments and does not know their URLs. An inactive owner results in a general fallback without a subject, link, or old excerpt.

Social does not require the inbox or mail to be enabled. The inbox provider declares its availability in the catalog; availability is not determined by searching directories or silently activating modules. A disabled inbox does not make social writes require a nonexistent table. Mail remains an optional channel; a core write alone does not automatically send an email.

Site no longer takes over the entire response through `Startup::$response`. It provides a single-owned `HttpPolicy` for locale and paths, installation exceptions, and error presentation. Kernel maintains the shared flow. The fix also preserves safe behavior if rendering fails: partial HTML is discarded before the error response.

## Data and compatibility

The new global migration `20261112_001_notification_payload.php` adds a nullable `payload_json` for opaque producer data. It does not change IDs, keys, read status, timestamps, or existing foreign keys. Social `content_id` and `comment_id` remain authoritative compatibility references for now and are not destructively converted. New subjects from other domains can use the payload without a publication table.

The fresh inbox schema references only user identity; it does not require content or content_comments. The module provider declares its own baseline and migration sources through the standard contract. Historical migration files were not changed; new migration snapshots do not reference the mutable helper implementation.

The live installation `tinycat.test` was not synchronized, and the migration was not applied to it. No commit or release has been created.

## Verification

The existing physical Accounts fixture without Social was extended with:

- a fresh inbox without social foreign keys;
- an opaque subject from another module, system delivery, and an optional actor;
- deduplication that preserves read status and rejects access by another account;
- health delivery without social tables;
- fallback after provider removal;
- rerunning the new migration while preserving the old row.

No additional full installation runner was created. The minimal runtime also verifies lazy HTTP policies, owner conflicts, dispatch, and discarding partial output. The original API contract passed with 5,356 checks after the buffering fix. The UI inventory was regenerated using the existing tool.

Verification consists of successive runs and is not presented as one clean preflight:

| Run | Result | Time |
| --- | --- | ---: |
| Original preflight (`../../.work/tests/runs/20261112-065627-1b1278b3a5/report.json`) | Stopped on a presentation regression after 43 successful PHP groups and the frontend matrix. | 440.608 s |
| Next 45 groups (`../../.work/tests/runs/20261112-070659-b65be7bc5f/report.json`) | 44 passed, Memcached skipped; including the fixed rendering, API, installation, update, and rollback. | 577.577 s |
| Final static checks (`../../.work/tests/runs/20261112-071508-0d5c0240a9/report.json`) | Style, lint, PHPStan, and security checks passed. | 60.941 s |
| Final identity and registries (`../../.work/tests/runs/20261112-071801-c929a14087/report.json`) | Passed against the latest autoloader, including legacy catch and instanceof. | Targeted addition |

Composer metadata, dependency audit, and translations also passed in the static run (`../../.work/tests/runs/20261112-071323-47c8aed192/report.json`). That run stopped at static analysis of the compatibility alias guard; the final guard passed PHPStan without suppressing errors.

Combined coverage is **88/88 groups: 87 passed, one was skipped**. The machine-readable coverage map (`../../.work/archive/storage-20261115/core-module-audit-20261112/platform-1b-coverage.json`) lists a successful report for each group. The Memcached server is unavailable; the symlink escape fixture also could not create a symlink, while the rest of that group passed.

The two main runs took **16 min 58 s** combined, including the failed check. Parent runner times are not added again. Targeted fixes and additional static checks are outside this total. This is not a controlled benchmark against 1A. The most expensive individual scenarios were update/rollback at 174.675 s, module lifecycle at 113.749 s, touch popovers at 103.150 s, and the API contract at 64.421 s.

Presentation revealed a database query while building a link. The final `Types::target` is a pure callback over a prepared row; Inbox performs hydration outside the renderer. The fixture now supplies an explicit visibility result. The successful browser matrix was not repeated after this fix; rendering and HTTP scenarios were verified again.

The reports capture source changes during the runs: additions for the inactive-type fallback, regressions, and compatibility aliases. The affected rendering and API scenarios passed in a subsequent run; the final static checks and a separate identity/registry run reverified the latest autoloader. This does not claim that all checks ran simultaneously against one immutable snapshot.

## What remains open

- Not all technical resources and registration adapters are physically in Core yet. The Scheduler/store installation schema and the general CLI fallback from 1A need to be unified before the entire technical stack can be deployed independently without the legacy installer.
- Central administration settings definitions, email templates, and old UI copies of social notifications still need to be converted to contributions from their owners.
- Blog and Social continue to compete for the frame/root, and their publications do not yet have a complete type distinction. That is the next cohesive stage; this change does not combine them on its own.
- Lock identity and the complete removal of compatibility reference columns and facades are outside the scope of this change. Existing history and supported updates take precedence.
