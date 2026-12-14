# Platform services: stage 1A

English translation of the [archived original](./core-services-stage-1a-2026-11-12.md). This document describes the state at the time, not current operating instructions.

Date: 12 November 2026. Follows the [boundary audit](core-module-boundaries-2026-11-12.en.md) and [open plan](../plans/core-services-and-feature-modules.en.md).

## Implementation scope

- `Core/Tasks`: Runner, History, Execution, Tasks, HealthCheck, Cleanup, and FileCleanup. The mechanism uses a catalog of contributions, not specific domains.
- `Core/Settings/Store`: the same store, cache, sensitive values, and typing; the original name is an alias with the same static state.
- `Core/Mail/Smtp`: the SMTP transport uses the core store and address validation without requiring Accounts. Domain templates remain in their own adapter.
- `ScheduledTask::detail`: bot SQL and summary enrichment are owned by Bots/RunDetails. A historical run belonging to an inactive owner returns a generic detail without that owner's tables.
- `TemporaryDirectory`: owners provide lazy paths to temporary directories; the shared task preserves the ID, disposable file patterns, age criteria, and backup protection.
- `Contributions::configOverrides`: publishing UTM and moderation keys are declared by their owners, not by the generic store. Registries check uniqueness.
- `Sorting::LISTS`: the SQL allowlist and navigation belong to the list owner. The generic AdminSorting receives a definition; it does not contain a catalog of domain endpoints.

Internal consumers use canonical core names. The old Scheduler names, Settings/Store, Mail/Smtp, and Support/TaskContext remain compatible aliases, with no second implementation. Tables, task IDs, and published migrations did not change. No commit, release, or deployment to the external installation `tinycat.test` was performed.

## Verification

The final `composer preflight` has a measured report (`../../.work/tests/runs/20261112-054155-70c61c7322/report.json`) and complete log (`../../.work/archive/storage-20261115/core-module-audit-20261112/platform-preflight.log`). It passed with exit code 0. The full preflight took **771.698 s (12 min 52 s)**, including **758.221 s (12 min 38 s)** for the test suite. All 88 PHP groups were selected, including nested frontend and infrastructure checks. The report records 133 successful commands and one skipped command; this count includes parent runners and does not mean 133 independent integration scenarios. Memcached integration was skipped because the server was unavailable; the symlink escape fixture could not create a symlink, while the other checks in that group passed.

| Most expensive completed scenarios excluding parent runners | Time |
| --- | ---: |
| Update and rollback rehearsal | 114.836 s |
| Signed distribution and module lifecycle | 95.921 s |
| Popover touch matrix | 95.760 s |
| HTTP API contracts | 56.006 s |
| Module resource selection and consolidation | 26.756 s |

These timings are not a controlled benchmark against previous stages. The rebuild with schema, packages, and activation must preserve release and lifecycle scenarios. There is no need to multiply the touch matrix for every backend class move; retain one shared final check and the scenarios required by UI contracts. None of these checks were removed or duplicated in this stage.

The extended minimal runtime verifies that core services are available without loading Accounts, Scheduler, Settings, Mail, Bots, or Status. Constructing registrations does not evaluate paths and rejects duplicate owners. The original sorting test still runs real SQL against allowlists and additionally verifies the historical import detail without bot tables. No additional full integration copy of the same installation is introduced.

The added history regression was also verified separately: report (`../../.work/tests/runs/20261112-054336-433b97674f/report.json`), 70 checks, 0.336 s. The subsequent style check and PHP lint passed. This addition does not change the application implementation verified by the concurrent preflight.

The report correctly records changes to two test files during preflight: `tests/presentation/admin-sorting.php` and its viewport fixture. The former received an additional regression test and was verified separately; the viewport fixture was converted to the owner's sorting definitions before the relevant frontend scenario ran and passed. Application PHP did not change during the final preflight.

## Remaining boundaries

1A does not complete the entire original stage 1. Scheduler, Settings, and Mail still contain registration and presentation adapters and some installation assumptions. The production CLI still distinguishes between a general fallback and a Scheduler runtime callback; unification requires shared ownership of the history installation schema. Runner lock identity did not change in this part.

In 1B, identity, the general notification inbox, and health remain to be moved, along with their data contracts, settings and template sources, technical administration, and HTTP pipeline. Until then, Notifications still contains social types and SQL. Stage 2 then addresses the coexistence of Blog and Social and ownership of publication types. These goals must not be marked complete merely because a new core directory exists.
