# TinyCat contracts

These are binding rules for the current implementation. Start with [core authority](core-application-contract.md), then select the contract for the behavior being changed. For practical interface examples, see the [API reference](../reference/api.md) and [component reference](../reference/component-catalog.md); for module creation, see the [authoring guide](../development/module-authoring.md).

## Architecture and transport

| Area | Contract |
| --- | --- |
| Shared authority, HTTP, validation and client lifecycle | [Core](core-application-contract.md) |
| Registration, ownership, namespaces, schemas and contributions | [Functional modules](module-contract.md) |
| Public availability, presentation surfaces and asset selection | [Public surfaces](public-surface.md) |
| Expected rejections, technical errors and diagnostics | [Error handling](error-handling.md) |

## Presentation and interaction

| Area | Contract |
| --- | --- |
| Components, styles, tokens, accessibility and forms | [UI conventions](ui-conventions.md) |
| Administration lists, editors and dashboards | [Administration](admin-ui-conventions.md) |
| Resource loaders, drafts, history and closing | [Modals](modal-contract.md) |
| Anchored menus, filters, autocomplete and focus | [Popovers](popover-contract.md) |
| Catalogs, parameters, plurals and client dependencies | [Translations](translations.md) |

## Data and lifecycle

| Area | Contract |
| --- | --- |
| Social text preparation, imports and atomic writes | [Post text](post-text-contract.md) |
| Visibility, bounded selection, stable cursors and measurement | [Data selection](query-selection-standard.md) |
| Event types, inbox and history retention | [Notifications](notifications.md) |
| Uploads, references, transactions and file recovery | [Files](files.md) |
| Structured PDF/CSV/XLSX and output lifetime | [Exports](exports.md) |

## Using the contracts

The detailed contract governs its area; a summary elsewhere does not replace it. The administration rules supplement shared UI conventions for specific surfaces. Modal and popover lifecycles each have a single shared mechanism. Authorization, CSRF, data ownership and visibility also apply when using shared renderers and client helpers.

Paths under `App/Modules/<Name>/` identify the installation and runtime. Edit the canonical reference-module sources in `modules/<Name>/` in this repository; see the [module contract](module-contract.md).

Compatibility rules and the immutability of published migrations apply even when they refer to older releases. The [update guide](../operations/updates.md) defines supported upgrade paths. A description of a published migration is not an instruction to repeat it during registration or an ordinary request. [Historical audits](../audits/README.md) and [old plans](../plans/README.md) are separate from current contracts.

When changing behavior, update its contract and regression scenarios together. Required UI regressions are specified in the modal and popover contracts. Select the verification scope according to the [verification rules](../../AGENTS.md#verification): a text-only correction requires a diff, factual review and link checks, not an application preflight.
