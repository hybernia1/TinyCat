# Stage 1: standalone public framework

English translation of the [archived original](./social-core-stage1-2026-11-13.md). This document describes the state at the time, not current operating instructions.

Date: November 13, 2026. This follows the [Social audit](social-core-capabilities-2026-11-12.en.md) and the [four-stage plan](../plans/social-core-capabilities.en.md).

## Ownership changes

Core/Ui prepares the shared document, head and metadata, public header, language menu, analytics consent, and global search. Social owns its theme, sidebar, and content. Blog uses the shared framework and supplies article metadata, including Article JSON-LD. Core/Runtime controls shared HTTP policy, errors, and the database-free fallback.

Locale routing is in Core/Http. Active owners contribute `LocalizedRoute`: a path, allowed query parameters, and whether the document itself is translated. The client receives the same list of routes. Switching languages preserves the article and archive cursor; it does not copy arbitrary query parameters. The canonical article remains without a language prefix.

Core/Ui/Information hosts the privacy and LLM documents. `InformationSection` attaches lazy owner contributions. Social terms, the reputation overview, and a sample of statuses appear only when Social is active. The technical dashboard and cache diagnostics belong to Core/Ui/Admin; `DashboardWidget` attaches social statistics. The `/api/site/cache-resets` endpoint remains the same; its implementation is in core.

Pure Identity/Publishing delegation classes were removed from Social, and callers were switched to canonical implementations. LegacyNames maps historical names used by published migrations; migration files and checksums remain unchanged. Removed runtime paths are included in the update deletion manifest.

## Verification scope

The existing Blog fixture covers Blog without Social files, concurrent operation, independent disabling of both modules, and the framework without functioning modules. Coverage was added for article and archive language links, metadata, the privacy/LLM document, the technical dashboard, HTML and asset errors, cache reset authorization/CSRF, HEAD, and an unavailable database. The fallback is also verified before connecting to the database. A registration test checks lazy callbacks, ownership, and conflicts among new contributions. The number of main groups remains 88.

## Results and measurements

Verification is complete across all 88 main groups, including all 38 frontend scenarios. The only skipped main group is Memcached, which is unavailable in the environment. Composer, security, translation, lint, style, and PHPStan checks passed, as did UI/modal contracts, module boundaries, and asset budgets without increasing limits. Published migrations are byte-identical to the initial snapshot.

The first `composer preflight` stopped on an outdated expectation for translation ownership. Subsequent runs resumed from the point of failure; successful portions were not repeated wholesale. Fixes covered test references to removed facades, expectations for the split dashboard, preservation of the installation readiness policy, privacy JSON-LD, and a fixed CAPTCHA endpoint in shared search. One run stopped because Laragon was turned off; after the user started it, the same services were used. This was not a single clean green preflight; the full scope is evidenced by aggregating the individual measured runs.

In the collected reports, the sum of the latest successful checks is **1,264.233 s (21 min 4 s)**, and the sum of all measured attempts for those checks is **1,605.233 s (26 min 45 s)**. These are sums of check durations, not elapsed time since work began; some runs overlapped. Direct targeted checks outside the measured runners are not included in these totals. The verification summary (`../../.work/archive/storage-20261115/social-core-stage1-20261112/verification.json`) preserves the original logs, failed attempts, scope, and links to reports.

| Most expensive completed checks | Seconds |
| --- | ---: |
| Signed module lifecycle | 237,283 |
| Update and rollback | 188,925 |
| Popover touch matrix | 135,129 |
| Blog, concurrent operation, and independent module disabling | 102,859 |
| HTTP API contracts | 73,356 |
| Resource selection and compilation consistency | 36,241 |

The results inform further assessment of testing costs; no groups were removed and no additional full integration copy was added in this stage.

## Deployment to tinycat.test

On the external installation `E:/laragon/www/tinycat`, 170 changed runtime/compiled files were transferred under the shared deployment lock, including the explicit removal of 38 replaced paths. The backup is `E:/laragon/backup/tinycat-core-stage1-20261113-005721.zip`. The version remains `6.0.0-dev.6`; no new package was released.

Both Blog and Social were already active before deployment. Activation and its metadata were unchanged. A total of 52 anonymous checks passed over verified HTTPS, including an article in another language, privacy, Social LLM sections, errors, access restrictions, and actual assets. Authenticated interactions were verified in isolated browser fixtures, not with an account on the live installation. Isolated integration tests cover both Blog-only and core-only modes.

After deployment and the HTTPS smoke test, the counts of all 27 tables, the content of 11,633 publications, 38 accounts, the configuration, and all 9,141 media files remained unchanged. Checksums of the changed runtime files match, and maintenance mode is not active. Deployment log (`../../.work/archive/storage-20261115/social-core-stage1-20261112/deployment-verification.json`).

## Remaining work

Stages 2–4 remain open: shared Publishing presentation and security policies, discussions/reactions, and final lifecycle verification. This stage does not address articles being counted toward social reputation or Social's registration of blocked URLs; those belong to stage 2.
