# Filesystem storage

`TinyCat\Support\Storage` owns filesystem primitives shared by runtime modules:

- `path(relative)` resolves paths below the existing `storage/` directory. It normalizes separators and rejects absolute paths, empty segments and traversal.
- `ensureDirectory(absolute, mode)` creates a directory recursively and tolerates concurrent creation.
- `write(absolute, content, mode, replaceDisposable)` checks the complete write, applies permissions and publishes a temporary file from the destination directory by rename. Temporary files are removed after failure. The default file mode is `0600`.

Absolute write targets must be validated by their owner. This supports configured cache directories and public uploads without relocating existing data. This API is not a sandbox for untrusted paths or symlink trees.

On Windows, `chmod` and the permissions of the destination directory do not
establish the effective NTFS ACL of a file published by rename. A file moved
within a volume can retain its staging ACL. Code publishing or restoring a
private configuration must verify protection of the resulting file in the
actual installation; verifying only the staging directory is insufficient.
`Storage::write` does not perform that verification or preserve an existing
file's ACL. Apache rules protect HTTP access only and do not isolate local OS
accounts. Do not claim Windows ACL safety where it cannot be verified.
The Windows installer uses its runtime helper
[`configuration-windows.ps1`](../../App/Core/Installation/configuration-windows.ps1)
through Windows PowerShell 5.1 (.NET Framework) and PHP `proc_open`. It requires a
local NTFS filesystem on a Fixed or Removable drive without reparse paths.
Network shares, SMB, ReFS and other filesystems are rejected. Root, storage, updates and backup
directories must be owned by the runtime SID, SYSTEM or Administrators and must
not grant mutating Allow rights to another SID. Existing directory ACLs are
verified, never rewritten. An unsuitable deployment is rejected before secrets
are written or installation data is changed.

Secret staging files are created with an explicit protected DACL before content
is written, inside `storage/updates/installation-private` on the same volume.
Only this new private staging directory receives a protected directory DACL;
existing root, storage, updates and backup directory ACLs are not rewritten.
The helper verifies
the resulting file identity and DACL after publication and restoration. Private
configuration and snapshot files allow FullControl only to the runtime SID,
SYSTEM and Administrators. Restoring configuration normalizes its NTFS ACL to
this policy; it does not preserve the original ACL. Other service identities
cannot read the normalized file. POSIX restoration preserves bytes and mode.
These controls do not protect against the runtime account, SYSTEM or an
administrator acting maliciously; Apache access restrictions are still required.
The helper bounds stdin before JSON parsing and accepts at most 1 MiB of content.
Malformed input is rejected without echoing its potentially secret bytes.

Cache retains its private namespaces, configured directory, TTL, Memcached fallback and `0664` disposable files. Only disposable cache writes enable the Windows unlink replacement fallback. Update state never enables it, so failed replacement preserves the previous state. Upload owners retain image validation, encoding and naming; they share directory creation.

New filesystem consumers should use these primitives. Format, retention, cleanup predicates and domain validation stay with the owning module. Developer tooling with explicit external output destinations remains independent.

File publication and reference-aware recovery are composed through
`Core/Files/FileStorage`. Raster and opaque private document capabilities compose
it; owners declare lazy `FilePurpose` contributions and supply their own policy.
See the [file contract and module example](../contracts/files.md).
`ProvidesFileReferences` retains lazy queries for installed inactive owners.
The core file layer has no publication SQL. Delete superseded files only after
commit and check retained references before unlinking. Legacy physical paths do
not imply shared database ownership; see [domain storage](domain-storage.md).

## Uploaded file publication and recovery

Identity stores a nullable `users.avatar_version`, independent of `updated_at`.
New uploads have immutable `id-32hex.webp` paths; a null version retains the
legacy `id.webp?v=updated_at` URL. Publication creates a fresh file exclusively and checks the complete copy
before opening the account transaction; it does not require hard-link support
or replace a live file. The locked account transaction switches the reference;
rollback removes only the new file. After commit, the owner rechecks the current
reference before deleting a superseded path, protecting both immutable and
legacy current avatars. An uncommitted deletion view is refused. A process
crash leaves an unreferenced file rather than changing a committed avatar.
The bounded avatar scan removes unreferenced files after 24 hours. Existing
unidentified recovery backups remain preserved.

Branding uploads reserve random identities and prepare their WebP/PNG sets
before the settings transaction. Settings owns their path and URL references.
A rollback discards only the unreferenced new set; replaced, removed or partial
sets are recovered by the bounded branding scan after one hour. Fresh members
protect an entire set from cleanup. Disposable image preparations retain their
48-hour grace period, including orphan scans explicitly enabled for inactive
owners. Neither scan follows symlinked upload directories or files.

`Core/Files/References::owners()` shares the installed-owner selection with file
recovery. Missing deployment metadata or provider source stops deletion before
unlink. Inactive maintenance is an explicit owner opt-in, not module activation;
see the [module contract](../contracts/module-contract.md#zdroje-a-životní-cyklus).

## Settings and public profile cache

Computed JSON records use one timestamped format on disk and in Memcached.
Freshness and stale retention use the stored write time; file modification times
do not extend a value's lifetime. Unrecognized old formats are cache misses and
are recomputed, without migrating disposable data. Cleanup shares the reader's
expiry rule and leaves operational namespaces and lock files intact.


Settings uses `Cache::synchronized()` to coordinate the whole cold DB read/fill
with postcommit invalidation on the application node. It does not use the stale
fallback intended for computed rankings. Cache coordination failure can fall
back to an uncached DB read; an operational SQL failure propagates and never
publishes an empty settings array. Pre-DB and complete-only configuration still
use the existing pure configuration fallback. A warm request snapshot stays
stable; cold transactional reads never enter shared or request cache, so a
rollback cannot leak their uncommitted values. Filesystem coordination applies
to the node's configured cache directory with either filesystem or Memcached
storage; it is not a distributed lock across unrelated application nodes.

Social rankings cache only IDs, counts and ordering facts. Every result is
boundedly hydrated from current users, including status, ranking role, profile
text and avatar identity. Stale order or counts cannot resurrect a deleted,
inactive or superseded personal projection.

## Development outputs

The repository's `storage/` is reserved for application runtime state. Developer
outputs belong to ignored `.work/`, through `TinyCat\Tools\Workspace` in
[tools/support/workspace.php](../../tools/support/workspace.php). Explicit CLI
output arguments remain supported. This helper is development-only and must not
be loaded by application runtime or included in release packages.

| Directory below `.work/` | Contents |
| --- | --- |
| `tests/runs/` | Test execution reports |
| `tests/tmp/` | Isolated test installations and fixtures |
| `performance/` | Measurements and instrumented copies |
| `cache/` | Static-analysis cache |
| `tools/` | Local browser tooling and its dependencies |
| `keys/` | Private local signing keys; never commit or publish |
| `releases/` | Local release build workspaces |
| `imports/` | Import checkpoints and reports, separated by installation path |
| `archive/` | Preserved historical outputs; not automatically disposable |
| `cleanup/` | Local inventories and verified move manifests |

Never sweep `.work/` indiscriminately: it can contain private keys, recovery
copies and resumable import state. Existing runtime state and keys in `storage/`
require an ownership review before any move or deletion. Historical move manifests
under `.work/cleanup/` are records, not instructions to repeat a relocation.

Local performance measurements stay in `.work/performance/`.

## Ownership and lifetime

| Location | Owner | Lifetime |
| --- | --- | --- |
| `deployment.json`, `maintenance.json`, `updates/operation.json` | Modules and Updates | Current installation state; never disposable cache |
| `updates/backups/` | Updates and Database/Snapshots | One verified rollback; no retirement during failed deployment/recovery |
| `updates/downloads`, `updates/staging`, `updates/verification` | Updates | Workspaces; abandoned recognized content after 48 hours |
| `modules/uploads`, `modules/staging` | Modules/ModulePackage | Workspace lock, normal finalization and bounded abandoned-work cleanup |
| configured cache root JSON | Support/Cache and data owners | TTL/stale TTL; explicit computed-cache invalidation |
| cache lock/coordination/invalidation namespaces | Support/Cache | Independent synchronization/fallback lifetime; never bulk-unlinked by an updater |
| cache cleanup and maintenance cursors | FileSweep and the domain owner | Resumable operation progress; preserved across cache invalidation |
| `debug.log` and recognized rotations | Runtime/Debug | Append under its lock; rotation at 5 MiB; rotated logs expire after 30 days |
| `health-probes` | Tasks/Health | Immediate cleanup; abandoned preparations after 48 hours |

The updater delegates computed-cache invalidation to `Cache::clearComputed()`.
It removes only root JSON cache entries. Namespaced state, stable lock files,
legacy asset directories and unknown root file types remain under their owners'
retention policies. Keeping lock paths intact prevents new callers from opening
a different inode while existing callers still hold or wait on the original lock.
Invalidation does not claim to interrupt producers already computing a value.

Small replaceable state and staged module-catalog JSON documents use
`Storage::write()`, including its full-byte-count check. SQL snapshots and verified
archive/download streams keep bounded streaming; log append and flock keep their
specialized semantics. Snapshot streams are created under a temporary POSIX
`0077` umask before any data is emitted; the caller's umask is restored before
DB work. This does not establish or replace Windows NTFS ACL protections.

Deployment cleanup also visits only the direct storage root, updates root and
`updates/installation-private` for recognized `.tinycat-write-*` and
`.install-config-*` preparations older than 48 hours. Shared updater admission
excludes active or interrupted installation/recovery. These scans never recurse
into a retained backup, and preserve fresh/unknown files. Generic temporary
cleanup continues to own disposable cache, health, module and upload preparations.

Apache access/error logs may be configured inside `storage/logs`; they belong to
the web server and its log rotation, not application Debug cleanup. Unknown keys
and historical development artifacts require explicit ownership review.

## Generated assets

Public immutable files are installed below `assets/build/`; compiled PHP arrays
are below `App/Core/Support/compiled/`. The asset manifest pins client assets,
components and translation catalogs to one installed generation. HTTP reads this
build; updates, module lifecycle and explicit rebuilds prepare it in a fresh PHP
worker. See [module deployment](../operations/module-deployment.md).

`Updates/Cleanup` protects the current build and the single verified rollback,
then retires unreferenced outputs and recognized legacy `storage/cache/assets`
and `prepared-assets` files without a separate age-based grace period. Unknown
files are preserved. `Assets` only resolves owned source paths through the build. Source selection belongs
to `ClientAssets`, payload generation to `AssetCompiler`, and installed delivery to
`CompiledAssets`; readers use the common deployment identity.
Administration assembles and validates its definitions in `Core/Ui/Admin/Definitions`.
Asset type ownership belongs to `AssetGraph`; `Minifier` only transforms text.
HTML minification runs once in the shared document after page composition.

`cache.directory` and `TINYCAT_CACHE_DIRECTORY` relocate private computed cache
and its operational namespaces. Test bootstrap additionally sets
`TINYCAT_RUNTIME_ASSET_DIRECTORY` to isolate retirement of legacy public-cache
files. It is a fixture override, not a production asset relocation setting.

## Generated exports

Core export preparations and expiry-named outputs live in private `storage/exports`.
`expired_export_files` performs bounded Tasks cleanup. Stored exports belong in
the declaring owner's private `FileStorage`, with its references and transactional
lifecycle. See [export lifetimes](../contracts/exports.md).

## Database execution and schema inspection

The shared connection enforces PDO exceptions, associative results and native
prepared statements for configured and injected MySQL connections. Optional PDO
settings cannot override those requirements. `Core/Database/Statements` binds
integers, booleans, null and LOB resources explicitly; decimal values retain
string binding because PDO has no floating-point parameter type.

`Database/Schema::requiredTables()`, `status()` and `ready()` expose application
readiness. `existing(PDO, tables)` is the shared bounded inventory and rejects
invalid identifiers. SQL identifier validation and quoting belong to `Statements`;
module metadata retains its stricter lowercase naming policy.

Snapshots require exception-enabled MySQL PDO before creating files or executing
restore DDL. Journal statements also detect execution failure explicitly.

Install, upgrade and synchronization share one migration executor while retaining
their distinct preconditions. History is verified inside the owner lock without
process-wide caching; installation records its history only after declared tables
exist. Published migration sources, checksums and snapshot formats are unchanged.
