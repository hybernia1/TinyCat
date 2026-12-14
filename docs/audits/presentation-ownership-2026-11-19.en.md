# Presentation structure ownership — 19 November 2026

English translation of the [archived original](./presentation-ownership-2026-11-19.md). This document describes the state at the time, not current operating instructions.

The follow-up cleanup consolidates the product structure of editors and pages into their owners' catalogs. It introduces neither another templating language nor a file for each component.

## Changes made

- The account, avatar, and admin user editors, settings, and status dialogs use components. JavaScript prepares the model, transport, and lifecycle.
- The catalogs also own the followed accounts list, comment history, moderator preview, bot workspace, import confirmation, and Blog source form.
- The notification, scheduler, and Blog pages, and the account and notification menus replace eight PHP templates. The public header, with navigation, search, and language selection, was subsequently converted as well, bringing the total to nine templates. PHP prepares the data and explicit trusted slots. The header is a server component and is not bundled for the client.
- The shared factory `ui.form(url, method, view)` accepts a complete component form and adds shared transport and unsaved-change protection.
- The existing modal build guard checks controllers marked `@component-owned`. It prevents the return of common hand-written DOM builders; it is neither a security sandbox nor a complete analysis of arbitrary JavaScript. The technical preview iframe retains control of same-origin checks and the disposal observer.

## What remains

The post-change inventory records 181 components, 18 PHP templates, and three partials. The remaining templates include document and page wrappers; the PHP extension alone does not mean a legacy dialog. Shared renderers, popovers, dialogs, and technical adapters continue to work with the DOM. Their mechanisms have an owner and are not a second implementation of a product form. This stage therefore does not claim that the application has no hand-written DOM.

Product templates for search, information pages, diagnostics, and the updater also remain, in addition to technical wrappers. The [generated inventory](../reference/ui-inventory.json) lists them. This stage does not convert them.

## Verification

Targeted checks for syntax, style, PHPStan, boundaries, render-only templates, translations, components, and assets passed. Native regression tests verified accounts and avatars, validation, comment modals, history, touch popovers, and responsive administration. Client budgets remained unchanged; the admin form and its specific messages are delivered only to the relevant admin route.

The live check uses an external installation without saving form changes. The account, avatar, status editor, and settings were verified; password fields remain empty. The anonymous header was visually verified in WebKit at widths of 390 and 1280 px, including SVG flags, search, and the absence of horizontal overflow. This is a synchronization of changed runtime files, not a release or a full update of the installation.

The full `composer preflight` passed in **890.18 s**: 137 items passed, one was skipped, and one was not selected. All 39 frontend scenarios passed, as did isolated and combined Blog, the HTTP API, signed packages, updates from 6.0.10, recovery from an interrupted update, and exact rollback. `source_changes_during_run` is empty. Measured report (`../../.work/tests/runs/20261119-093736-7c4d0a3ec0/report.json`).

The Memcached integration was skipped because the extension was missing. The module catalog also skipped a symlink subfixture because the environment does not permit symlink creation. The archival 2.0.25 benchmark was not selected; it does not measure the current application. After the run, only the results documentation was added.

Comparison of prepared public bundles before and after this stage, for the largest language variant and gzip level 9:

| JavaScript transfer on the public route | Before the stage | After the stage |
| --- | ---: | ---: |
| Uncompressed | 365 242 B | 367 461 B |
| Gzip | 78 165 B | 77 701 B |

These are four scripts actually delivered, including components and translations. The difference in transfer size is neither a rendering benchmark nor evidence of faster execution. The local verification record (`../../.work/presentation-ownership/verification.json`) summarizes the evidence and live checks.
