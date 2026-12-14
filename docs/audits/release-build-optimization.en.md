# Build optimization for 5.22.2

English translation of the [archived original](./release-build-optimization.md). This document describes the state at the time, not current operating instructions.

Follows the [audit](release-build-2026-11-10.en.md). The change is part of release 5.22.2, including the earlier reorganization of documentation, tools, and tests.

## Changes made

- AssetGraph retains content and imports only within an explicit build snapshot. Outside a build, reads remain live. Nested snapshots and errors restore the previous state.
- ClientAssets prepares components and translation keys once for the scope. Components reloads source definitions on every build; the runtime cache is restored afterward. The next build sees changes to manifests and components.
- The client translation validator analyzes each JS file once; it still checks required keys for every language. Modal, popover, UI, and catalog checks remain in place.
- Content of the same type is minified once per compilation.
- The ZIP timestamp helper modifies individual bytes directly in the buffer instead of reconstructing the entire archive twice for each item. The format and epoch remain unchanged.
- `--both` compiles once and creates separate update/install outputs. Standalone commands remain supported.
- Source hashes and the ZIP use the same captured bytes. ZIP closure and manifest/signature writes are checked. Completed files are renamed from a private working directory while holding a lock; if publication fails, the previous set is restored, and any backups that cannot be restored are retained for recovery. This does not claim that a filesystem can make multiple files available in a single atomic operation.

No persistent cache or new production dependency was introduced. ZIP compression, raw/min variants, manifest format, signing key, migration checksums, and the minimum supported update base remain unchanged. The shared classes are an application change, so a normal signed patch package is being prepared, not just a commit of tooling files.

## Comparison

[Results](release-build-optimization-results.json) contain the initial comparison and further alternating baseline/candidate measurements. For the paired runs, the original compiler, validator, and four classes were loaded from `a1fa193` in audit copies. Both pipelines packaged the same current source bytes at version 5.22.1 and a fixed ZIP epoch, allowing full binary archive equality to be compared as well.

| Paired run | Time |
| --- | ---: |
| Baseline A | 11.66 s |
| Candidate A | 4.06 s |
| Baseline B | 11.87 s |
| Candidate B | 3.29 s |
| Candidate update + install | 5.21 s |

The ratio of medians for a standalone update is approximately 3.2×. All five update ZIPs were byte-identical. The standalone install also matched the install from the combined build; all 165 generated files remained identical to those in the audit. The signatures of the measurement artifacts were verified with a one-time audit key.

This is a small local Windows sample with uncontrolled OS cache and load. It is not a guaranteed CI speedup or a p95 figure. The version was bumped only after this comparison, so the released packages naturally have different source hashes from the 5.22.1 measurement ZIPs.

## Verification

The new build-preparation group covers snapshot nesting, error recovery, source changes between builds, replacement of components and manifest keys, checks for missing translations, normalization of both ZIP backends, and protection against incomplete publication. The artifact test also verifies `--both`, signatures, equality with the standalone update, and the exact exclusion of migrations and deletions from the install inventory. The existing checks for repeated deterministic builds remain in place.

The release must pass the full preflight, production signature verification, and a product MySQL update rehearsal before asset publication.

The full `composer preflight` for 5.22.2 passed: 71 groups, including the native frontend, 5,349 API checks, the new build group and both packages, update/rollback, and MySQL installation. Memcached integration was skipped because a local server was unavailable. Cleanup of some temporary directories on Windows produced warnings, not verification failures. The production signing key matches the distributed public key.
