# Application JavaScript audit — 2026-11-19

English translation of the [archived original](./application-javascript-2026-11-19.md). This document describes the state at the time, not current operating instructions.

Source audit after release 6.1.3, commit `f73c56c1ef3422a748255bcf66a19c4a81cf59f3`. It includes an inventory of 92 source JS files (8,285 lines), the import graph, asset declarations, and a review of the shared lifecycle, requests, lists, forms, notifications, and their main module consumers. Generated bundles are not additional implementations. This is neither a complete security audit nor a benchmark.

## Result

The shared foundation is usable: transport, request cancellation, dialog history, forms, components, and lists already have central mechanisms. Cleanup is not complete, however. The following findings require fixes or a narrowing of existing interfaces; neither a new framework nor another registration layer is needed.

### 1. P1: Core notification pagination depends on Social

The [notifications page](https://github.com/hybernia1/TinyCat/blob/8ea06845aa9030d4c62f93cea38b1d0da230ad29/App/Core/Notifications/templates/parts/page.php) creates `data-status-feed-more` and `data-status-feed-load`. The only handler for these attributes is in the [Social feed loader](../../App/Modules/Social/assets/status/feed-loader.js), which directly distinguishes `notifications-list` and calls the core notifications renderer. The [notifications manifest](../../App/Core/Notifications/assets/module.json) does not declare this loader, and the core build correctly excludes it.

Impact: without Social, the first page of notifications renders, but the next-page button has no handler. This also applies to standalone Blog. An isolated probe verified both that the button was rendered and that its handler was absent from the core graph.

Fix: notification pagination must be owned by core notifications, or by a narrow shared cursor loader. Leave Social virtualization, pruning, and status forms to Social. Do not solve this by importing all of Social into core.

### 2. P2: The avatar editor does not terminate its asynchronous work

[The avatar controller](../../App/Core/Identity/assets/avatar-editor.js) only checks the order of selections after `await prepareClientImageInput`. It does not check the editor's lifetime, has no dispose method, and the FileReader callbacks are not bound to the editor's lifetime either. Closing the dialog therefore does not invalidate a selection currently in progress.

An isolated probe ran the actual change handler, detached the root, and then rejected image preparation: the controller still displayed one global error toast. The success branch can similarly continue updating a detached preview. This does not prove a persistent memory leak; it proves a missing lifetime boundary.

Fix: dispose must invalidate the selection generation and file reading; both success and error paths must check the current lifetime. Check the same principle for the [composer image](https://github.com/hybernia1/TinyCat/blob/8ea06845aa9030d4c62f93cea38b1d0da230ad29/assets/ui/content/media.js), [general upload](https://github.com/hybernia1/TinyCat/blob/8ea06845aa9030d4c62f93cea38b1d0da230ad29/assets/ui/image-uploads.js), and [loading followed accounts](../../App/Modules/Social/assets/users/following.js). This probe did not functionally reproduce those other paths.

### 3. P2: Shared content is hydrated and disposed through two paths

[Content presentation](https://github.com/hybernia1/TinyCat/blob/8ea06845aa9030d4c62f93cea38b1d0da230ad29/assets/ui/content/presentation.js) and the [editor](https://github.com/hybernia1/TinyCat/blob/8ea06845aa9030d4c62f93cea38b1d0da230ad29/assets/ui/content/editor-entry.js) are registered separately in `TinyCat.modules`. The [Social entry point](../../App/Modules/Social/assets/status/index.js) also calls them again through the [Publishing facade](https://github.com/hybernia1/TinyCat/blob/8ea06845aa9030d4c62f93cea38b1d0da230ad29/assets/ui/content/index.js).

A probe against the actual registration files measured two editor hydration calls per `modules.hydrate` pass. Ready flags generally prevent duplicate listeners, but not repeated DOM traversal. The dispose paths are duplicated in the same way. [Discussion](https://github.com/hybernia1/TinyCat/blob/8ea06845aa9030d4c62f93cea38b1d0da230ad29/assets/ui/content/discussion.js) also hydrates the editor directly, although its registration already belongs to the shared lifecycle.

Fix: give each capability one registration owner. Social should hydrate only its own forms and feed, leaving shared presentation and the editor to their own registrations. Preserve explicit hydration of newly inserted roots and test both ordering and disposal.

### 4. P2: The transition to returning specific changed roots is incomplete

The [module registry](https://github.com/hybernia1/TinyCat/blob/8ea06845aa9030d4c62f93cea38b1d0da230ad29/assets/core/modules.js) supports `false`, legacy `true`, and arrays of roots. For any result other than an array, the [AJAX adapter](https://github.com/hybernia1/TinyCat/blob/8ea06845aa9030d4c62f93cea38b1d0da230ad29/assets/ui/ajax-bindings.js) hydrates the entire target or document. [Accounts](../../App/Core/Identity/assets/controller.js) and [notifications](../../App/Core/Notifications/assets/controller.js) still return `true`, while newer lists and settings use arrays.

Impact: even an operation that changes only text, state, or an existing avatar can rerun all hydration services. Combined with finding 3, this multiplies the work. The audit does not quantify the time or memory savings.

Fix: standardize the handled result on `Node[]`, including an empty array. When inserting new DOM, return its specific roots. Before removing the legacy branch, verify all callbacks and supported external module contracts.

### 5. P3: Controllers publish too many internal helpers

The [feed loader](../../App/Modules/Social/assets/status/feed-loader.js) exposes 26 methods and the [editor](https://github.com/hybernia1/TinyCat/blob/8ea06845aa9030d4c62f93cea38b1d0da230ad29/assets/ui/content/editor.js) exposes 23 methods through global controller objects. Some helpers are used only by their own file or by tests and tools. For example, the feed's viewport, gap, and spacer helpers do not need a public application API. The [admin entry point](https://github.com/hybernia1/TinyCat/blob/8ea06845aa9030d4c62f93cea38b1d0da230ad29/assets/modules/admin/index.js) also contains an empty IIFE after its imports with an unused alias; a similar alias exists in the Social entry point.

Fix: separate necessary cross-file operations from implementation details, preserving actual test and experimental consumers. The absence of an internal caller alone is not proof that removing a public interface is safe. Do not introduce additional facade files for this.

## Verification and limitations

- Syntax: all 92 source JS files passed `node --check` without errors.
- UI contracts: passed, 130 active components; asset report: passed, 10 scopes.
- Targeted frontend run: `feed-lifecycle.cjs`, `notifications-state.cjs`, `ajax-races.cjs`, `list-state.cjs`, `form-validation.cjs`; all five passed, with no selected scenarios skipped. This was a targeted run, not the full preflight.
- Measured report (`../../.work/tests/runs/20261119-074100-e9fa7f8a51/report.json`).
- Local reproductions are in the ignored working directory (`../../.work/audits/javascript-2026-11-19/`). They use actual source functions and isolated VM/render inputs; they do not replace native end-to-end regression testing of the newly discovered bugs.
- Neither data nor runtime was changed on the live installation. The new findings were not manually verified in a live browser. The full preflight was not repeated for this read-only audit.
- Suspicions of a missing AJAX error helper and mismatched notification template data were disproved: a later alias and an intermediate template exist, respectively.

## Order of subsequent work

First, remove the notifications dependency on Social and add a core/Blog regression covering more than one page of notifications. Then address the asynchronous lifetime of editors. Next, unify hydration and result roots in one stage, including measuring the number of calls. Finally, narrow the helper interfaces and remove empty wrappers. Verify changes to the shared lifecycle with a full preflight only at the end of the entire stage.

## Subsequent fix — 2026-11-19

All five points were implemented in a single subsequent stage:

- Notifications use their own cursor-based control over the shared AJAX transport, including automatic loading when the control approaches the viewport. Social no longer imports the notification controller or treats the notification list separately.
- The avatar, composer, and general upload invalidate any selection in progress on disposal; previews cancel FileReader. Followed accounts use shared request ownership.
- Presentation, the editor, and images have a single lifecycle owner; the import entry point adds no further facade calls. Discussion does not hydrate the entire editor a second time.
- Built-in result handlers return specific roots or `[]`. `false` does not trigger fallback document hydration. The older `true` remains only as a compatibility adapter for external modules.
- Feed exposes 13 operations that are actually used instead of 26, and the editor exposes 11 instead of 23. Test and experimental consumers remain supported. Empty IIFEs and unused aliases have been removed from the entry points.

Regressions cover a single hydrate/dispose pass, late upload success and error responses, FileReader cancellation, and native pagination of more than 40 notifications in separate core and Blog dependency graphs without Social. The historical results above belong to the original audit; a separate final run records the result of the subsequent implementation stage.

### Implementation stage result

The final `composer preflight` passed in 951.25 s: 137 successful items, one skipped group, and one intentionally unselected historical check. All 39 frontend scenarios passed. `source_changes_during_run` is empty. The full report (`../../.work/tests/runs/20261119-075731-67f290f1bb/report.json`) contains individual results, timings, and environment details.

The symlink fixture was unavailable, and the Memcached extension is missing; the archival benchmark is explicitly outside the default suite. The test runtime was synchronized with a backup in place. A live list of eight notifications loaded without overflow, and the avatar resource dialog opened and was removed through the shared close lifecycle without a write. An isolated native test verified multipage notifications without Social, not the live database. After preflight completed, only the audit results were added and the test group count in the documentation was corrected; application and test inputs did not change.
