# Product pages and the presentation boundary in 6.1.4

English translation of the [archived original](./presentation-pages-6.1.4-2026-11-19.md). This document describes the state at the time, not current operating instructions.

The follow-up stage converts eight PHP templates: module management, diagnostics, two updater sections, search, core privacy, the Social information section, and consent. Together with the previous stage, the release removes seventeen duplicate presentation files.

Ten catalogs with 190 components own the structure. Ten PHP templates remain: the shared document and head, public and admin layouts, error documents, flash transport, lazy sidebar slot, and a standalone embed document. This is the chosen boundary for this stage; no new templating languages or files for individual components are added. Server pages are not bundled into client catalogs.

PHP prepares presentation models: status names, formatted metrics, history, and action conditions. Update availability, compatibility, and permission checks, module activation, and write endpoints remain with their original owners. The catalogs preserve CSRF, confirmation, and DELETE transport for ending maintenance mode.

Regression tests verify the installation action across availability, compatibility, and extension states, historical migration names, error escaping, and empty diagnostics. PHP/JS parity covers search, consent, module activation, and updater actions. During conversion, a missing translation for the search pagination button was fixed by using the existing shared label. The generated UI inventory was refreshed.

The live check uses `https://tinycat.test/` after a backed-up synchronization of runtime files and compiled assets only. It does not configure the site, activate modules, or run installation or write update actions. Current historical diagnostic findings, such as a local TLS error and an old scheduler run, are not the result of this presentation change.

The live surfaces were verified at mobile and desktop widths. The mobile check revealed that the limits table widened the privacy page; a local container now keeps the page within its width, and the table scrolls independently. The native regression test verifies the table’s actual dimensions and scrolling, not a copy of CSS values. The previous order of CSS rules remains unchanged; one local rule was added to the controlled cascade baseline.

Final source and artifact verification will be recorded with release 6.1.4.
