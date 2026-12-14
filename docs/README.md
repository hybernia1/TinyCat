# TinyCat documentation

Current documentation is organized by purpose. Run commands from the repository
root unless a guide says otherwise.

## Contracts

Binding rules for implementation and review. The [contracts index](contracts/README.md)
defines their scope and relationship to references, operational guides and historical material:

- [Core authority over API, UI and validation](contracts/core-application-contract.md).
- [Functional modules](contracts/module-contract.md).
- [Error handling and diagnostics](contracts/error-handling.md).
- [Public surface and asset selection](contracts/public-surface.md).
- [UI components and styles](contracts/ui-conventions.md).
- [Admin lists and editors](contracts/admin-ui-conventions.md).
- [Modals](contracts/modal-contract.md) and [popovers](contracts/popover-contract.md).
- [Post text](contracts/post-text-contract.md).
- [Data selection and pagination](contracts/query-selection-standard.md).
- [Translations and catalogs](contracts/translations.md).
- [Notifications](contracts/notifications.md).
- [Files, attachments and references](contracts/files.md).
- [Structured exports and output lifetime](contracts/exports.md).

## Reference

- [HTTP API](reference/api.md).
- [Component catalog format](reference/component-catalog.md) and [JSON schema](reference/component-catalog.schema.json).
- [Generated UI inventory](reference/ui-inventory.md) and [machine-readable output](reference/ui-inventory.json).

## Development

- [PHP style in core and modules](development/php-style.md).
- [Module authoring: standard structure, declarative administration and development commands](development/module-authoring.md). Includes Settings field normalization and private storage.
- [Core, module ownership and initialization](development/core-and-modules.md).
- [Modules and HTTP transport](development/modules.md), including trusted proxies and pinned outbound connections.
- [Domain data](development/domain-storage.md).
- [Shared rendering and partials](development/partials.md). Shared document preparation and UI lifecycle.
- [Filesystem storage and development outputs](development/storage.md).
- [Public theme authoring](development/themes.md).
- [Local installation and Laragon](development/local-environment.md).
- [Development and release tools](../tools/README.md).
- [Test suite and environment](../tests/README.md).
- [Canonical module sources](../modules/README.md).

## Operations

- [Signed updates, releases and recovery](operations/updates.md).
- [Module installation and activation](operations/module-deployment.md).
- [Runtime diagnostics](operations/debugging.md).
- [Task scheduling, cleanup and site health](operations/scheduled-tasks.md).
- [Social feed imports](operations/feed-imports.md).
- [Bot duplicate-post cleanup](operations/bot-duplicate-cleanup.md).
- [One-time link optimization](operations/link-optimization.md).
- [YouTube thumbnails and old-image cleanup](operations/youtube-thumbnails.md).

## Measurement

- [Profiling](performance/profiling.md).
- [Comparative benchmark](performance/benchmark.md).

## Historical material

- [Audits and verification results by topic](audits/README.md).
- [Release 10.0.0 and lessons for the release process](audits/release-10.0.0-2026-11-30.en.md).
- [Release 10.0.1 and verified production transition](audits/release-10.0.1-2026-11-30.en.md).
- [Original plans and their status](plans/README.md).
- [Release history](../CHANGELOG.md).

These records describe the state at their stated dates. They may refer to removed
modules, original paths and earlier decisions; they are not guides to the current runtime.

## Where to put new documentation

Put rules in `contracts/`, interface descriptions in `reference/`, development
procedures in `development/`, operational guides in `operations/`, and repeatable
measurement procedures in `performance/`. Before creating a document, consider
extending an existing guide. Add a new standalone document to this index.

An open proposal belongs in `plans/` and must state its date and status. Once
complete, move valid rules into the appropriate guide and remove the proposal from
active work. Dated audits and closed reports in `audits/` are not rewritten.

Update contracts alongside implementation. Do not edit generated inventories or
schemas by hand; regenerate the UI inventory with `python tools/assets/ui-inventory.py`.
Working logs and run reports belong in the ignored `.work/`, not among guides.
See [storage](development/storage.md#development-outputs) for storage rules.

Write new documentation in English. A contract should state the owner, the guarantee and
how to verify it. A runbook should explain when to use it, what it changes and how to
confirm success. Link to the authoritative rule instead of copying it into every guide.
Keep quoted examples, protocol values and user-facing translations in their actual language.

Release packages include the [API reference](reference/api.md), [update guide](operations/updates.md),
[module deployment guide](operations/module-deployment.md), [diagnostics guide](operations/debugging.md)
and [error-handling contract](contracts/error-handling.md). The other guides stay in the source repository.
