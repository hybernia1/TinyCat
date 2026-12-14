# Blog: unified administration

English translation of the [archived original](./blog-administration-ui-2026-11-12.md). This document describes the state at the time, not current operating instructions.

Date: 2026-11-12. Implemented and synchronized to `https://tinycat.test/`. The runtime remains `6.0.0-dev.6`; this stage does not release a new public version.

## Findings and fix

Blog used the shared administration shell but had its own HTML list and full-page editor. It was not connected to the existing list transport, filters, or resource modals. Merely wrapping it visually with `AdminViews::listCard` was insufficient.

The administration interface now uses the shared `ui/list-toolbar`, `ui/sort-heading`, `ui/pagination`, `ui/modal-trigger`, and `ui/api-action` components, an empty state, and status indicators. PHP and AJAX both render from the same `App/Modules/Blog/assets/components.json` catalog. Row actions are small icon controls with contextual accessible names. The list has standard search, visibility and author filters, removable chips, sorting, and page size controls.

`Blog/src/Administration.php` owns data selection and the SQL allowlist. Search escapes `%`, `_`, and `!` as literals; it distinguishes published, hidden, and scheduled articles. It paginates a bounded set of IDs and only then loads metadata. Long bodies are not included in the list. Every sort uses the unique ID as its final key.

The administrator retrieves the list from `/api/articles/management`. The `/api/articles/creation` or `/api/articles/{id}/management` resource supplies the editor with current data, permissions, and constraints. It does not insert HTML or translation identifiers into the API. All management resources check administrator access; writes also check CSRF.

`Blog/assets/index.js` registers the module and list with `TinyCat.modules` and `TinyCat.lists`. Only the resource loader creates the editor, using `ui.form()` and `ui.adminDialog()`. Filters use `ui.filterPanel()` and the shared popover. Mutations refresh the current list while preserving its parameters; an open draft survives a background refresh. Delete confirmation, validation, focus, history, and closing remain in shared services. The old editor templates and their actions have been removed; direct GET links to a new or existing article open the same editor over the list.

Blog has no client-side dependency on Social. Its administration JS and components are delivered only for `/admin/articles`, not to all administration pages. A separate measured asset scope was added with four scripts and one stylesheet. Existing budgets for other pages were not increased. The source assembly check permits a subset of optional-module scopes; the combined platform still verifies the full budget inventory.

The [Blog guide](https://github.com/hybernia1/TinyCat/blob/fe85392a61fa998f1efcbe7b7c397a1e61dd540f/docs/development/blog-assembly.md) also describes a concrete pattern for another module. The mobile part of the administration contract was corrected to match the actual implementation and existing regressions: native tables with local horizontal scrolling and sorting in the original headers. A nonexistent mobile card renderer is no longer presented as the current implementation.

## Verification and measurements

One full `composer preflight` was run on PHP 8.4.12:

| Check | Result / time |
| --- | --- |
| Full preflight | 590.087 s, or 9 min 50 s; passed |
| Main suite | 87 groups passed, 1 skipped |
| Frontend scenarios | 38/38; 152.024 s for the entire frontend group |
| Blog: isolation, HTTP, concurrency, and browser | 40.982 s |
| Signed module lifecycle | 106.430 s |
| Update and exact rollback | 72.723 s |
| HTTP API contracts | 45.702 s |

The Memcached integration was skipped because a local server was unavailable. The catalog test also skipped a symlink subscenario that the environment could not create. PHP lint, style, PHPStan 8, translations, dependencies, and security checks passed.

During preflight, a visual check revealed a missing `icon_only` on the edit action. After the definition was fixed and a browser check of the dimensions was added, a targeted run covered the three affected groups: UI contracts, Blog, and asset budgets. All passed in 44.901 s; Blog took 39.146 s. The full-run report accurately records these two file changes. This was not a second full preflight.

The existing Blog fixture was extended, rather than adding another full integration copy: AJAX search and empty results, chips, automatic filters and keeping the popover open, sorting, page size, pagination, creation, editing, confirmed deletion, draft preservation during refresh, and disabling Social separately. It verifies fourteen responsive layouts and the dimensions of row actions. The number of main groups remains 88.

The measurement reports are in ignored storage:

- `.work/tests/runs/20261112-195752-4986eda316/report.json`
- `.work/tests/runs/20261112-200434-ee48c2aff2/report.json`
- `.work/archive/storage-20261115/blog-admin-20261112/verification-summary.json`
- `.work/archive/storage-20261115/blog-admin-20261112/screenshots/`

The UI inventory was refreshed: 103 components, with no duplicate names or unresolved dependencies. All 10 platform and 9 source asset scopes passed.

## Live installation

36 specific changes were transferred to the external root `E:/laragon/www/tinycat`: 12 module paths, including the removal of two old templates, and 24 generated assets. Published migration files were not copied. Synchronization held the existing deployment mechanism's shared lock through `Manager::runTask` to prevent overlap with module activation or the updater. Every changed target was checked against its original and resulting hashes. Backup of the original files: `E:/laragon/backup/tinycat-blog-admin-20261112-210808.zip`.

The module selection was not changed. At completion, only Blog is active; Social remains installed and disabled according to the installation's current configuration. Maintenance mode is off.

41 HTTPS checks passed with standard TLS verification: Blog, core, access rules, new protected resources, and five actual administration assets for the current active selection. Eight additional read scenarios verified the new SQL against the live MySQL database. No test articles were created or deleted on the live site.

The publications hash, all table counts, configuration, and media inventory matched before and after the transfer: 11,632 publications, 2 articles, 38 accounts, and 9,141 media files. Configuration, activation, data, keys, and media were neither copied nor overwritten.

The tool stopped the Computer Use check of the authenticated live page because it could not determine the window's current URL reliably enough. The window was not interacted with afterward. Browser interactions and screenshots therefore come from an isolated fixture; live verification consists of the HTTPS and read-only MySQL checks listed above.
