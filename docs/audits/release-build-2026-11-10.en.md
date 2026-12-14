# Release package build audit

English translation of the [archived original](./release-build-2026-11-10.md). This document describes the state at the time, not current operating instructions.

Date: November 10, 2026. HEAD: `a1fa193`, current runtime 5.22.1. Measurements were taken from the worktree after docs/tools/tests cleanup, not from a clean release tag. The builder, compiler, runtime, and test implementations were not changed during the audit. No release was published, and no tag or commit was created.

## Conclusion

The greatest opportunity for improvement is repeated work during asset compilation and validation. In the measured runs, compilation accounted for 68–83% of total time. ZIP timestamp normalization followed at 9–19%. Hashing and signing are not significant bottlenecks.

The first change should preserve the same package contents and eliminate repeated reading, parsing, and data selection within a single run. The second can share a completed compilation between update and install. Persistent build caching and compression changes should follow only after these simpler steps have been verified.

The complete [measurement data](release-build-measurements-2026-11-10.json) include timing events, memory, file counts, package hashes, the inventory fingerprint, size distribution, and detailed calls for four classes.

## How it is built today

1. `tools/release/build-update.php` checks the CLI, version, supported update base, worktree, and signing key.
2. It traverses the allowed App/Public/assets/docs/lang/migrations roots and selects the application, root files, and two public documents. Generated files are skipped during traversal; their directories are not pruned in advance.
3. It calculates SHA-256 hashes of source files. It normalizes migration PHP content to LF.
4. `tools/assets/compile-assets.php` reruns modal/UI guards, loads and validates translations and client declarations, and builds server catalogs, runtime, applications, components, CSS, and catalogs for all scope/language combinations.
5. It adds generated files and hashes, migrations, and the deletion manifest.
6. It builds the ZIP, sets its timestamps, and then repairs both central and local ZIP headers using a custom normalizer.
7. It hashes the resulting ZIP, writes the manifest, and signs it with Ed25519.

A fresh install calls the same compiler again. It differs by omitting migrations and deletion entries and by its output names. `--without-migrations` is not the same as a fresh install: in compatibility update mode, migrations are not scheduled, but migration files may still be included in the update inventory.

## Measurement method

Windows, PHP 8.4.12 CLI, `opcache.enable_cli=0`, ZipArchive 1.22.6 / libzip 1.11.2. Each build was a separate PHP process using the same source tree and `SOURCE_DATE_EPOCH=315532800`. Measured peak PHP allocation was 60 MiB; this is not the RSS of the entire process.

Four baseline runs: two instrumented updates, one instrumented install, and one control build using the original builder. Timers were inserted only into copies of the scripts under `.work/archive/storage-20261115/release-build-audit-20261110/`. A fifth separate run loaded audit copies of AssetGraph, ClientAssets, Components, and Minifier through a temporary autoloader to count calls and measure their inclusive times.

Each process created a one-time signing key in memory. The production key and config were neither read for signing nor changed. `--allow-dirty` was used, and outputs are isolated in an ignored audit directory. **These ZIPs and signatures are measurement artifacts only, not a distribution trusted by the production updater.** Their signature mathematics were verified, not trust in the production pinned key.

## Total times and phases

Times are in seconds, rounded. The phase columns do not include every minor step.

| Run | Total | Compilation + guards | ZIP creation | ZIP timestamp normalization | Peak PHP |
| --- | ---: | ---: | ---: | ---: | ---: |
| Update A, instrumented | 15,35 | 12,66 | 0,91 | 1,43 | 60 MiB |
| Install, instrumented | 7,20 | 4,92 | 0,89 | 1,22 | 60 MiB |
| Update B, instrumented | 11,22 | 7,68 | 1,24 | 2,11 | 60 MiB |
| Update, original builder | 10,26 | not measured separately | not measured | not measured | 60 MiB |

Source hashing alone took approximately 63–105 ms, hashing the completed ZIP took 24–30 ms, and writing the manifest and signature took 3–12 ms. Source traversal and selection took 46–90 ms. According to these data, optimizing signing first or generally speeding up directory scanning would have little effect.

The variation is substantial. The first run was not a controlled cold-cache experiment; OS cache, filesystem, CPU load, and security software were not isolated. It cannot be claimed that update is inherently slower than install, nor can the difference between the control and instrumented runs be treated as measured timer overhead. This is a small local sample, not a p95 or a promise of timing in Linux CI.

## Repeated work during compilation

In the deeper run, the build took 7.32 s. Method times are **inclusive and overlap**; do not add them as independent phases.

| Method | Calls | Inclusive time | Findings |
| --- | ---: | ---: | --- |
| `AssetGraph::read` | 18 935 | 1.58 s | Only 206 unique paths. |
| `AssetGraph::imports` | 753 | 0.30 s | 75 distinct JS files. |
| `AssetGraph::order` | 28 | 0.31 s | Repeated graph calculations. |
| `Components::select` | 225 | 0.10 s | The same scope roots select components again. |
| `Components::labels` | 216 | 0.08 s | Language-independent traversal of definitions. |
| `ClientAssets::catalog` | 216 | 0.20 s | 9 scopes × 12 languages × validation and emission. |
| `Minifier::minifyJavaScript` | 12 | 2.28 s | Significant CPU work. |
| `Minifier::minifyCss` | 10 | 0.14 s | A smaller item. |

`client-translations.php` repeatedly loads and scans the same JS sources with several regexes within each scope and language. Checking whether a key exists for a language is justified, but repeatedly discovering those keys from the same JS source is not. In the baseline runs, this validation phase took 1.56–3.95 s.

AssetGraph reads a file during imports and reads discovered dependencies again during resolve, then reloads them to build the output. It has no per-run content/import cache. For example, lifecycle.js was read 759 times and dom.js 698 times. This is not merely the number of emitted files or HTTP requests.

The compiler deduplicates resulting paths by hash, but only after creating the content. Nine scopes have eight unique app bundles and five unique stylesheets. The same content can therefore be repeatedly built and minified even though it ends up in the ZIP only once. Deduplication of ZIP entries itself already partly works.

## ZIP and size

| Property | Update | Fresh install |
| --- | ---: | ---: |
| Files | 851 | 823 |
| Generated files | 165 | 165 |
| Migration files / declared migrations | 28 / 28 | 0 / 0 |
| Deletion entries | 129 | 0 |
| ZIP | 2 537 875 B | 2 514 564 B |

The update is 10,190,500 B uncompressed. Generated browser assets occupy 5,815,788 B and server catalogs 952,762 B, together approximately 66% of the uncompressed content. Content equality across all 165 generated outputs may provide a suitable basis for sharing between variants.

Raw and minified variants are deliberately used in the package: the runtime selects them according to the minification setting. Simply removing them would change supported behavior, not merely speed up the build. Likewise, source modules and language catalogs are not automatically waste just because a compiled manifest is present.

The normalizer loads the entire ZIP and applies `substr_replace` twice per file to the shared string for the four timestamp bytes in the headers. The measured 1.22–2.11 s justifies a separate comparison of direct buffer byte changes or safely batched patching. Do not remove this phase without a replacement: it ensures both local and central headers and determinism, including for the Phar fallback.

A change to the ZIP compression level is not yet supported by measurements of different levels. It could change the archive size and hash; first evaluate time and size and verify both backends. The current audit measured only ZipArchive.

## Repetition in the release workflow and tests

The builder currently compiles everything from scratch every time. Separate update and install builds do this twice. `asset-report.php` also invokes the full compilation. Artifact tests perform two independent builds to check determinism for both variants. Catalog and client asset tests perform additional compilations. A full preflight is therefore not a measurement of one release builder's speed.

An independent repeated build is a useful test and should not be removed just to produce a shorter stopwatch time. Any sharing in the normal release workflow must remain separate from verification of reproducibility from clean inputs.

## Robustness that optimizations must preserve

- An initially clean Git state is not a substitute for an immutable snapshot. A source is currently typically hashed and then read again into the archive; a concurrent change can cause a mismatch. A single consistent content snapshot would improve correctness and reduce repeated I/O.
- The final ZIP path is overwritten before completion, and the manifest and signature are written separately directly to their final paths. A failure midway can leave an incomplete set. A separate working directory and making the result available only after complete verification would be appropriate.
- The return values of `ZipArchive::close()` and the final manifest/signature writes are not checked. Improve diagnostics for incomplete writes when modifying this part.
- Preserve the byte hash of every item, LF migration content and checksums, the signature, prohibited paths, the package whitelist, update/install differences, and the supported base.
- The cache must not bypass modal, popover, or UI guards, translation parity, or invalid declarations. These checks are part of the build, not optional test decoration.

## Recommended order of changes

1. **Cache and preparation within a build only:** load validated assets, imports, and manifests once; select components and translation keys for the scope once; perform JS regex analysis outside the language loop. Retain per-language checks against a single prepared set of keys. Limit the cache to the lifetime of a particular build so that repeated development builds behave as before.
2. **CPU work deduplication and ZIP patch:** minify identical input once per type and content; optimize timestamp normalization separately. Compare each change against the same baseline to make the source of each benefit clear.
3. **Combined build of both variants:** prepare sources and 165 generated outputs once; derive separate ZIPs, manifests, and signatures. Preserve the existing standalone CLI usage and output names.
4. **Persistent cache only afterward:** only if a substantial benefit remains. The key must include sources, manifests, catalogs, definitions, the compiler, minifier, validation rules, and relevant settings and versions. Neither mtime nor the release number alone is sufficient. A change to any input must invalidate the result.

The first two stages should be content-neutral wherever possible: the same inventory, the same file hashes, and, with the same environment and epoch, the same ZIP. Format changes, removal of raw variants, a new minifier, and parallel workers are not needed for the initial optimization.

## How to evaluate the implementation

Use the same source snapshot and multiple alternating baseline/candidate runs in separate processes. Measure standalone update, install, combined build, and any empty and warm cache separately. Evaluate wall time, peak allocation, read and minification counts, and archive size; do not limit the result to a single best run.

Preserve and run tests for signed update/install packages, repeated deterministic builds, compiled translations and client assets, budgets and graph, UI/modal/popover guards, and update/rollback/installation. Add targeted invalidation scenarios only where a new cache is actually introduced. A new build must not use older compiled output from the worktree as its source of truth.

## Audit verification performed and limitations

All baseline builds completed the build guards, and their signatures, archive hashes, ZIP inventories, and the SHA-256 of every item were verified. Two instrumented update ZIPs and a control ZIP from the original builder were byte-identical; the ZIP from the deeper profile also matched. This demonstrates the content neutrality of the instrumented copies used. The full functional suite was not rerun during the audit; the implementation was not changed.

The Phar fallback, Linux CI, a controlled cold filesystem cache, disk error conditions, and production signing trust were not measured. The results cannot promise a specific speedup from changes that have not yet been implemented. Measurement data and test artifacts remain in a separate ignored storage directory for subsequent comparisons.
