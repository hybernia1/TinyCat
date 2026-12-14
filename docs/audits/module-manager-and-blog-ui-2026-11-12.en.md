# Module manager and Blog UI unification

English translation of the [archived original](./module-manager-and-blog-ui-2026-11-12.md). This document describes the state at the time, not current operating instructions.

Completed and deployed to `https://tinycat.test/` as **6.0.0-dev.5**. This follows the [previous platform completion](platform-discovery-and-tasks-2026-11-12.en.md), which still offered module switching only through the CLI.

## Result

- **Administration → Modules**, `/admin/modules`, belongs to Core/Ui. The overview shows status, required dependencies, active dependent modules, and the Social group. It remains available when Site/Social is disabled.
- `GET /api/modules` and `POST /api/modules/activation` require an administrator; writes also require CSRF protection and the current plan/deployment revision. The server checks required modules and dependencies. Enabling adds the necessary dependencies; disabling preserves data. Changes use the existing lifecycle, shared lock, backup, and full page reload. This does not allow uploading or running arbitrary modules from the filesystem.
- Blog has a shared administration table, publication date, status, separate actions, and a visible article creation action. Public view links are not offered for hidden or future articles. Future publications have the status “Scheduled”. The editor uses shared fields and draft protection; a valid native submission does not trigger an unsaved changes warning. The public list and detail pages have a readable content width, heading, metadata, and legible typography. The duplicate navigation action for creating articles was removed; articles appear after the main dashboard.
- The generic core shell uses shared styles and responsive navigation; Blog does not require the Social layout. No additional set of form or dialog controllers was created. Confirmations use the shared factory.

The operational procedure is in the [guide](../operations/module-deployment.md), and the JSON contract is in the [API reference](../reference/api.md). The database schema does not change in this phase.

## Verification

`composer preflight` passed: **87 test groups PASS, Memcached SKIP**, including **38 frontend scenarios**. The full preflight took **1,050.1 s (17 min 30 s)**; the sum of the test groups was 1,031.6 s. The symlink subscenario remained skipped due to a Windows limitation. Composer metadata/advisories, style, lint, PHPStan level 8, translations, security, boundaries, query budgets, packages, installation, and upgrade from the supported release series with rollback all passed.

Final navigation, label, and packaging changes occurred during the broad run; the report records them as source changes. The relevant Blog fixture, template check, style, lint, and PHPStan were then rerun. The full preflight was not rerun. The final Blog fixture took **58.1 s**: 418 checks of the standalone build and 64 checks of the combined build, API authorization, CSRF, stale revisions, dependencies, and switching.

The browser shares its existing server and database; no additional integration copy or new main test group was created. It verifies twelve desktop and mobile layouts, actual confirmations and disabling/restoring Blog and Social, editor saving, and availability of the core manager without Site. The fixture worker was updated to serve cached assets and public SVGs as standard Apache does, so verification checks pages with their actual styling. The style delivery check would fail on error.

| Most expensive group | Seconds |
| --- | ---: |
| Frontend, 38 scenarios | 248,6 |
| Update/rollback rehearsal | 162,1 |
| Signed module lifecycle | 127,3 |
| HTTP API contracts | 101,9 |
| Blog including native UI, final rerun | 58,1 |

The script count did not change. Because of the shared native save guard, only two small asset budget allowances were adjusted after the size checks: `/ raw_js` 364,544 → 365,056 B and `/admin/moderation gzip_js` 60,672 → 60,800 B. The platform check passed all nine scopes. The UI inventory was regenerated with the standard tool.

## Interrupted fixture cleanup and packaging

Two `selection-probe-3f5b42e9dff7*` directories left by a previously stopped resource fixture were found. They were moved to an ignored working directory, not mistaken for user media. Dev.4 contained 19 of their inactive files. Dev.5 removes them through an explicit signed deletion manifest; they are absent from the new package. The builder now includes `assets/modules/` only according to declared owners from the same catalog. The existing build preparation test verifies both exclusion of the unselected probe and preservation of technical admin assets. This does not introduce glob-based discovery of new runtime modules.

## Live environment

The signed update/install package was built in **7.3 s** in the private `C:/Users/Nikola/AppData/Local/TinyCat/builds/platform-20261112/release5/`. The existing runtime verified the signature and inventory against its trusted key. Deployment used the standard rescue updater and applied no new migration.

**145 HTTPS checks with normal TLS verification** passed: 56 in the combined build, 33 without Social, and 56 after its restoration. They cover assets, the new manager and API as protected endpoints, a public article, Blog, root, search, and sitemap. Authenticated form changes were verified in an isolated fixture, not by bypassing login on the live site. On the live site, Social was switched using the shared CLI lifecycle; after verification, all **17 active modules** were restored.

Preserved: **11,631 publications, 38 users, 9,141 media files, and 27 tables**. The hash of canonical publication fields, local configuration hashes, and media metadata (paths, sizes, and mtime) are unchanged. All **47 published migration files** have the same normalized hash. Only the number of rate-limit buckets changed after the verification queries. Maintenance mode is disabled, and the 19 test asset files are no longer in the live installation.

Retained backups:

- Update: `6.0.0-dev.4-to-6.0.0-dev.5-20261112-170333-aad0b081`.
- Disabling Social: `6.0.0-dev.5-to-6.0.0-dev.5-20261112-170637-0a0376bd`.
- Restoring Social: `6.0.0-dev.5-to-6.0.0-dev.5-20261112-170645-065c94bc`.

Measurement reports: `20261112-163914-80ced833bb`, `20261112-165815-f2af59408d`, `20261112-165915-cc4419a34a`. Comparisons, live checks, the build log, and visual materials are in the ignored `.work/archive/storage-20261115/module-ui-20261112/`. The live installation remains in Laragon outside the repo; no additional Apache or MySQL instance was started.
