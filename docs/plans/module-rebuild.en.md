# One rebuild stage: core and standalone modules

English translation of the [archived original](./module-rebuild.md). This document describes the state at the time, not current operating instructions.

Brief dated 11 November 2026. This plan supersedes the previous target architecture, which used a `Composition` layer. Stages A–D in the previous plan are a historical record of changes made and their verification; they are not evidence of completed target modularity.

This is one stage delivered as a whole. The work steps below are not additional separate stages with full testing between them. A timed full suite and cost assessment will be performed at the end. Tests are not deleted before results are obtained.

## Target state

```text
App/
  Core/                   # Independent mechanisms, contracts, and runtime
  Modules/
    Accounts/
      module.json
      src/Module.php
      migrations/
      templates/
      lang/
      assets/
    Publishing/
    Blog/
    …
  modules.php             # Explicit selection; no PHP wiring between domains
  bootstrap.php
  autoload.php
  Console.php
```

Neither `Composition/` nor `Products/` exists in the target state. Core must not contain conditions that distinguish Accounts, Blog, Status, or a specific social configuration. An installation may have the identity and profile needed for signed update compatibility; these details do not authorize runtime branching by product name.

A module has one directory, a stable ID, a manifest declaring its dependencies, and its own registration entry point. Core loads only explicitly available and active owners, verifies dependencies, and runs the registration and startup phases in the specified order. Registration describes providers; it does not perform DDL, SQL, session operations, or other operational effects. Installation and migration have a separate, explicit lifecycle.

Accounts works without social resources or tables. A social extension registers with the Accounts contract from its own module. Accounts does not call Composition, look for Status, or require the social layout, Settings, or Mail. The same principle applies to Publishing and other shared domains. Required dependencies are declared; optional extensions have a designated owner, order, and conflict resolution, not an unspecified callback map in central glue code.

## Scope of the shared implementation

1. **Ownership and contracts.** Map direct and reverse dependencies, configuration, rendering, identity, locale, delivery, and lifecycle. Separate the actual technical services in Support, Security, and Mail from the domains. Do not blindly move all of Support into Core.
2. **Core loader and runtime.** Unify manifest-based and built-in loading. Registration of routes, data schemas, translations, assets, navigation, jobs, and extensions uses one set of contracts. Bootstrap and the HTTP entry point start core; they do not select BlogApplication/BuiltInApplication.
3. **Independent module initialization.** Move the current BuiltInAccounts, BuiltInPublishing, and BlogApplication behavior to the respective owners. Remove central decisions about pairs of modules. Before each hook, determine who owns the contract and who owns the implementation. Do not create a replacement “integration module” containing all the old connections.
4. **Unified directories.** Move functional modules, including their assets, translations, templates, and schema histories, into App/Modules. Update namespaces, autoloading, manifests, source roots, component and asset paths, fixtures, development tools, documentation, and architectural checks. External APIs and URLs remain unchanged. Do not create another permanent legacy hierarchy.
5. **Distribution and compatibility.** Move selection, activation, migrations, CLI, signed inventory, and rollback to the new model. Stable job and module IDs, history, and published checksums remain. Historical global migrations are not rewritten; necessary compatibility entry points have a precise reason and an owner. The deletion manifest must cover old paths without affecting configuration or data.
6. **Measuring existing runners.** Before the final run, add timing for preflight steps, PHP groups, and individual JS scenarios. Use the existing tools/preflight.php, tests/run.php, and tests/frontend/run.php; do not create another universal runner. Support listing and explicitly selecting groups for fixes; do not silently change the full default scope.
7. **One final measured pass.** After the entire implementation is complete, run composer preflight. If it fails, fix the same stage and rerun the affected groups selectively. The report must not present incremental completion as a single uninterrupted green run or carry an old result across a relevant change.
8. **Test evaluation.** Review the most expensive groups, repeated builds, fixture preparation, and browser startups. For each proposal to keep, merge, replace, or remove a test, state the behavior protected and the remaining coverage. In this first run, do not remove anything solely because of its duration or number of assertions.

## Breakdown of the current Composition

| Current part | Target owner and condition |
| --- | --- |
| Application, GenericApplication | Core runtime and shared HTTP entry point without product-specific branches. |
| Resources, Registrations, ModuleAutoload | Core catalog/registry and source loader without knowledge of specific modules. |
| LegacyModules, ManifestModules | One core loader; remove the different treatment of built-in domains. |
| Distribution, Deployment, Lifecycle | Generic distribution and lifecycle in Core; owner declarations supply selections, schemas, and the compatible baseline. |
| Console | Core CLI; App/Console.php remains a thin entry point. |
| AccountParticipants | Accounts owns the contract, core owns the generic registry mechanism; installed owners provide cleanup for their own data. |
| BuiltInAccounts, BuiltInPublishing | Split specific policies and extensions among their owners and remove the original classes. |
| BuiltInApplication, BlogApplication | Remove specialized application startups; Blog registers its own routes and default behavior within the module. |

This table is not a mechanical list of renames. Moving the same domain-specific branching under Core would not meet the requirements.

## Measured output

Results belong in the ignored `storage/`, with a unique ID for each run. The structured report contains:

- The revision and fingerprint of the tested worktree, PHP/Node versions, OS, available databases, and browser engines, without secret configuration values.
- Both planned and actually executed items, stable IDs, command, parent group, start/end, elapsed time measured with a monotonic clock, and exit code.
- A status of passed/failed/skipped/not-run. Exit 0 with SKIP in the output does not mean the integration was executed; mixed groups may contain both passed and skipped scenarios.
- The item log and links between retry attempts. Items not executed after a failure remain in the report, and successful previous results are not deleted.
- Separate total and descendant times; frontend is not counted twice in the sum. Timeouts and interruptions must not be recorded as successes.

The report compares actual costs and coverage. Without a comparable earlier measurement, we will not claim a percentage rebuild speedup. This run will provide a baseline for subsequent test optimization.

## Stage acceptance

- No directory, namespace, import, or runtime dependency on Composition; historical documents may describe the original state.
- All functional modules have a consistent location and their own registration; adding a module does not require editing core or a central linking class.
- Accounts and Publishing pass isolation checks without social resources; both Blog and social installations start through the same core bootstrap. Core has no reverse domain imports or special list of known domain policies.
- Preserved HTTP/UI contracts, permissions, CSRF, translations, query budgets, activation and cleanup of inactive data, signatures, supported update, and rollback.
- All relevant checks performed so far have a traceable measured result or an explicit reason for not being performed. New tests verify new boundaries; they do not add more complete copies of existing scenarios.
- Documentation and AGENTS reflect the result; no release is published and no commit is created automatically. Operational configuration, keys, and data remain unchanged.

Status: implementation and verification of the stage are complete. `App` contains Core and Modules, Composition has been removed, and module manifests own selection and initialization. The full plan of 88 groups and 38 JS scenarios was verified in measured follow-up runs after fixes; this was not one uninterrupted green preflight. The Memcached integration and symlink fixture have explicit reasons for being skipped. The final package and static checks have the same source fingerprint, with no changes during the runs.

The results, timings for each item, limitations, and a specific candidate for eliminating a repeated build are in the [stage report](../audits/module-rebuild-verification-2026-11-11.en.md). No test group was removed during this stage. Further work concerns optimization of the measured builds and fixtures, not continuation of the Composition layer.
