# TinyCat updates

TinyCat installs curated signed release packages, not repository snapshots.
Run operational CLI commands from the installed site's root. Source build and
artifact verification commands run from the repository and use isolated outputs.

- [Supported baseline and historical bridge chain](#supported-update-baseline)
- [Product channels and core/Social handoff](#product-update-channels)
- [Installation, module lifecycle and rescue CLI](module-deployment.md)
- [Interrupted installation](#interrupted-web-installation), [task admission](#tasks-and-deployment-admission) and [recovery](#recovery)
- [Generated-file retention](#generated-release-file-retention) and [backup retention](#scheduled-backup-retention)
- [Release signing](#signing-key), [build](#creating-a-release) and [verification](#source-verification-for-a-small-hotfix)

Routine release changes belong in [CHANGELOG](../../CHANGELOG.md). The historical
sections retained here describe still-relevant upgrade prerequisites and recovery;
apply those packages from their original signed releases, not today's builder.

## Upgrading to 12.2.0

Install the signed core update first, then update an installed Social module to
12.2.0 from the module catalog. Keep its saved activation. The module PHP API
remains 3, and this release introduces no schema migration. Take a full
application and database backup before the two operations; built-in rollback
restores the latest operation only.

If you send mail, check the SMTP encryption setting: use `tls` for STARTTLS,
`ssl` for TLS on connect, or `none` only for an explicitly unencrypted relay.
Unknown values are rejected before connecting rather than falling back to
plaintext. Existing welcome-message preferences apply to both active and waiting
accounts. See the [changelog](../../CHANGELOG.md) for the cache and scheduler changes.

## Upgrading to 12.0.0 and the Tasks registration bridge

Core 12.0.0 requires completed 10.0.1 or newer and module PHP API 3.
Manifest format remains 2; mandatory framework metadata stays format 1 / API 1.
Removed PHP and JavaScript entry points make Social 11 and older incompatible.
Keep saved activation: the fresh asset worker suspends those sources until the
matching Social 12 package (minimum Core 12.0.0) is installed, then resumes them.
Take a full application/database backup before this two-operation update; normal
rollback restores only the latest operation. Never deactivate the module just to
bypass rehearsal, and never edit journals to simulate a rollback stack.

This release prepares `Core/Tasks/Schema` with `ProvidesSchemas::schemas()` while
retaining its original `schema()` entry for the already loaded 10/11 updater.
The bridge registrar accepts an explicitly declared Tasks provider without also
adding the historical implicit registration. Stream `tinycat.support`, migration
IDs, versions and published checksums remain unchanged. Core 12 still uses the
original registration in its framework metadata.

The successor may declare the Tasks schema provider and remove the implicit
registration and old method, but its **signed minimum must require completed
12.0.0** before files change. Rehearse that exact transition with the bridge's
original Tasks class and registrar already loaded and an active published module;
also verify that the pre-bridge updater rejects the signed direct jump without
mutation. A fresh install of the successor does not establish this guarantee.

## Supported update baseline

Core 12.0.0 packages require completed **10.0.1 or newer**,
PHP 8.4 and
MySQL/MariaDB through `pdo_mysql`. The release builder takes the minimum from
`TinyCat\Support\Version::MINIMUM_UPDATE` and rejects a lower minimum or
`--legacy-upgrade`. A version label alone does not prove completion.

Before installing current sources, `module_installations` must be absent.
If it remains after an update to 9.0.5, first recover any interrupted operation,
then run the explicit upgrade lifecycle in a new process using the **original
signed 9.0.5 sources** and its standard database snapshot/recovery path. That
lifecycle validates legacy rows against the journal before retirement. Never
remove the table manually, adopt inconsistent state or execute archived retirement
PHP directly. Fresh installations need no retirement journal entry.

For older sites, use the immutable signed releases in this order:

| Installed state | Required next step |
| --- | --- |
| Stable 5.16.0–5.x or 6.0.0–6.0.3 | Original signed 6.0.4 through its supported updater; retain its conversion snapshots. See [stable 5.x recovery](#upgrading-to-602-from-stable-5x). |
| Completed 6.0.4 or 6.0.5 | Signed 6.0.6; failed 6.0.5 must first roll back. |
| Completed 6.0.6 | Signed 6.0.7, then the 6.0.8 archival reader bridge. |
| Completed 6.0.7 | Signed 6.0.8 reader bridge. |
| Completed 6.0.8–6.0.9 | Signed 6.0.10. |
| Completed 6.0.10–8.0.13 | Prepare the [rescue launcher](#retiring-the-autoload-facade) on 6.0.10, then install the signed 8.0.14 HTTP metadata reader bridge. |
| Completed 8.0.14–9.0.4 | Matching signed Core/Social 9.0.5 and its explicit retirement lifecycle. |
| Completed 9.0.5–9.3.0 | The signed 9.3.1 bridge before 10.0.1. Observe the Social/core handoff below. |
| Completed 9.3.1–10.0.0 | Complete the Social/core handoff below where needed, then install published Core 10.0.1 before the next major. |
| Completed 10.0.1 or newer | Current artifact for the same product and compatible module replacements. |

If a historical 9.0.2 asset transition stopped with `Asset transition failed`
and an undefined `ctype_*` function, retain maintenance, restore the backup
recorded in `storage/updates/operation.json` through the private rescue rollback,
then use the signed 9.0.3 correction before continuing the chain. Do not clear
generated assets or maintenance manually to bypass the failed transition.

Installed owners, including inactive modules, must remain represented throughout
the chain. Historical Blog installations are blocked by current distributions;
do not erase ownership or data to force an update. They require a separate
retirement procedure. Keep each bridge backup until the whole sequence is verified.
Standard rollback restores only the latest operation; a full application/database
backup is required to return an entire multi-step sequence.

The only schema journal is `migrations`. Preserve stream names, IDs, sequences,
LF-normalized checksums, opaque version labels (up to 190 characters) and original
application times. Current schema versions come from contiguous completed history.
Distribution format 4 and module ZIP format 2 allow archived records with explicit
`file: null`; installed history must cover every archived prefix before mutation.
Each owner retains an executable fresh baseline. Current fresh installations do
not replay historical conversion scripts. See [schema archival](../development/domain-storage.md#archiving-migration-history).

Pause external scheduler invocation during historical upgrades crossing 7.1.1 and
finish updating all PHP workers/nodes before resuming it: old path-scoped and new
database-scoped task locks cannot coordinate a mixed rollout. Scheduler Bearer
and Basic hosting clients require HTTPS; use the current [API contract](../reference/api.md).

Artifact rehearsals use each signed package's supported baseline in disposable MySQL
and include original updater classes already loaded, long historical labels,
signed update, interruption recovery and exact rollback. An isolated
`--baseline-ref=FULL_COMMIT_HASH` can select an exact candidate bridge commit.
Historical builders and bridge commands belong to their original source tags;
they are not supported options of today's tools.

## Upgrading to 10.0.0

The published 10.0.0 updater transition fails with an active format-1 module
when the original updater's asset compiler is already loaded. Do not retry that
path after a failure: restore the recorded backup through rescue first. The
deactivation sequence below is the supported workaround for that immutable
release. A successful rehearsal of that workaround does not verify the active
module transition.

This is a major module-contract release. Core still accepts a completed 9.0.5
or newer database without `module_installations` and requires PHP 8.4. Published
migrations and checksums are unchanged. Functional module manifests must use
format 2; provider maps and the former page/search contracts are removed.

Before a multi-step major upgrade, take a verified full application and database
backup. Ordinary updater rollback restores only the latest operation; after a
subsequent module replacement or activation it cannot restore an earlier core
operation. Keep this whole-site backup for returning the entire sequence.

For an independent Social installation, use this explicit sequence:

1. On the original supported core, deactivate Social and its dependent modules.
   `php App/Console.php deactivate tinycat.social` preserves its data and installed
   package record. Do not remove its sources or edit deployment metadata manually.
2. Install the signed Core 10.0.0 **update** through the ordinary updater.
3. Install the matching `tinycat.social-10.0.0.zip` through the module manager or
   `php App/Console.php module-install /path/to/tinycat.social-10.0.0.zip`.
   The new module requires Core 10.0.0; do not install it on the old core first.
4. Reactivate Social, then compatible dependents, and reload existing browser
   clients. Keep the core and module backups until the whole sequence is verified.

### Upgrading through the 9.3.1 bridge to 10.0.1

The original updater holds its PHP classes until the request ends. Changing only
the successor's asset compiler cannot repair that already-running process. The
minimal 9.3.1 maintenance branch therefore retains the original 9.3.0 contracts
and moves the availability decision into its fresh asset worker. This is a
separate bridge release, not a legacy parser in the current core.

The corrected successor requires 9.3.1 or newer in its signed minimum-version
metadata. Older updaters can enforce that requirement before changing files;
an unsupported direct jump must never be advertised as a supported transition.
Completed 10.0.0 installations already satisfy this minimum and update directly
to 10.0.1; do not downgrade them to the bridge.
Use this sequence:

1. Take a verified full application and database backup. Install the signed
   9.3.1 core bridge on the original supported core, keeping module activation.
2. Finish that request, then update to the corrected 10.0.1 core. The fresh
   worker suspends incompatible modules and their dependents using the runtime
   availability rule; saved activation, package records and owner data remain.
3. Replace those modules with compatible packages. Previously active modules
   resume automatically as their sources and dependencies become available;
   previously inactive modules remain inactive. No extra activation is needed.
4. Check public/admin surfaces and reload clients. Module features remain
   temporarily unavailable between the core and module replacement operations;
   this is not an atomic multi-package update or a promise of zero downtime.

Each operation has its own latest-operation rollback. Keep the full backup for
returning the entire sequence; never edit journals to emulate a backup stack.
The bridge cannot retrofit an already-cached compiler inside the same request:
rehearsals must exercise it as a completed baseline for the following update.

Old format-1 sources remain unavailable on the new core until replaced; their
presence does not authorize their PHP to run. Third-party modules need matching
format-2 packages and the current contracts before reactivation. Existing combined
Social distributions must first finish the immutable 9.2.0 bridge and explicit
[core separation](module-deployment.md#transitioning-an-existing-distribution-to-standalone-core).

Search challenges move to core `/api/search/challenges`. Blocked URLs use the
shared Settings API. Account search has a common limit of 900 attempts per hour,
independent of Social reputation. Removed APIs have no parallel compatibility path.

The exact-artifact rehearsal can additionally verify a published independent
module before and after the core transition:

```sh
php tools/release/release-update-rehearsal.php --artifact=.work/releases/release-10.0.0/core/update --product=tinycat.core --baseline-version=9.3.0 --direct-web --cached-autoload --baseline-module=/path/to/tinycat.social-9.2.0.zip --module-update=/path/to/tinycat.social-10.0.0.zip
```

It installs and deactivates the old module on its original core, preserves real
data across the core and module updates and reactivates the successor. It verifies
core rollback first, then replays the core transition and independently verifies
latest-operation module and activation rollback. It does not bypass the journal
guard or claim a stack of historical rollbacks. All operations use
isolated MySQL databases and application trees, never the configured installation.

For the corrected bridge path, keep the old module active explicitly. First
rehearse the 9.3.1 artifact against published 9.3.0 with
`--baseline-module=/path/to/tinycat.social-9.2.0.zip --baseline-module-active`.
Then rehearse the 10.0.1 artifact against completed 9.3.1 with those same flags
and `--module-update=/path/to/tinycat.social-10.0.0.zip`. Both runs use
`--product=tinycat.core --direct-web --cached-autoload`. Before bridge publication,
use its exact full candidate commit with `--baseline-ref=FULL_COMMIT_HASH`.
Do not replace the published 9.3.0 baseline's PHP with test fixture code.
When rehearsing the 9.3.1 bridge from 9.3.0, add
`--reject-artifact=/path/to/core-10.0.1/update` to verify the original updater
rejects the signed direct jump before changing files, data, activation or journal.

## Upgrading to 9.3.0

This is a core-only release. Requires completed **9.0.5** or newer without
`module_installations` and PHP 8.4. No schema or published migration changes.
Independent Social 9.2.0 remains compatible and is not republished.

The module manager offers a lazy, signed online catalog. Catalog metadata and
package bytes are verified before installation into `App/Modules/<Name>/`.
First installation leaves a module inactive; updates retain activation and data.
Changed catalog or installation revisions require reopening the catalog, including
concurrent package-only updates detected under the deployment lock.

Existing combined Social distributions first install the immutable **9.2.0**
bridge and complete its explicit core separation below. They cannot directly
apply the core artifact. See [online catalog operation](module-deployment.md#online-module-catalog).

## Upgrading to 9.2.0

Requires completed **9.0.5** or newer with no `module_installations` table and
PHP 8.4. No database migration or published checksum changes are introduced.
Release builds now default to core. This release also supplies the transitional
combined Social artifacts through the original `tinycat` channel and a standalone
Social module ZIP for independently managed installations.

An existing `tinycat.social` distribution must install the matching combined
9.2.0 bridge update first. Then start a new CLI process in that installation:

```sh
php App/Console.php core-separate tinycat.social
```

The handoff preserves activation, module sources, data and migration history,
registers the distributed modules at bridge version 9.2.0 and selects the core
channel. Subsequent core releases need not include Social. See the
[handoff and recovery procedure](module-deployment.md#transitioning-an-existing-distribution-to-standalone-core).
Do not apply a core artifact directly to a Social distribution or edit its
product/registry files manually.

Already independent core installations use the `tinycat.core` update artifacts;
they do not run the handoff. When upgrading independent Social sources older
than 9.1.0, retain maintenance while installing core first and then the supplied
Social ZIP, as required by the 9.1.0 file API transition. Standalone modules still
install into `App/Modules/<Name>/`. Future module versions must exceed their
recorded package version and satisfy their declared minimum core version.

## Upgrading to 9.1.0

Requires completed **9.0.5** or newer with no `module_installations` table,
PHP 8.4 and matching Core/Social packages. Published migrations/checksums and
existing upload paths remain unchanged. No database migration is introduced.

Core provides owner-declared file purposes and structured PDF/CSV/XLSX exports.
Existing Social images retain their paths, metadata and transactional lifecycle.
See [file purposes](../contracts/files.md) and [export authoring](../contracts/exports.md).
PDF bundles its licensed codec/fonts; XLSX additionally requires PHP ZipArchive.
Uploaded opaque document storage does not promise parsing or previews.

Internal PHP integrations using `Core/Security/Images` or subclassing the former
static `RasterStorage` must adopt the new composed file/image capabilities.
Install the matching Social module ZIP when Social is independently managed;
do not leave an older Social implementation running against the new core file
API. For independent deployments, keep the site unavailable to visitors while
applying Core first and then Social through the CLI, and reopen it after both
are installed. Combined Social install/update ZIPs contain the matched pair.
New Social modules require Core 9.1.0. Existing public/API URLs remain unchanged.

## Interrupted web installation

The table and administrator steps each run as an exclusive deployment operation.
Before changes, the installer persists its recovery session and records a
`preparing` installation journal. It then snapshots the dedicated target database,
deployment state and the original configuration (including explicit absence).
The database must be dedicated to this installation: restoration also removes
changes made by other writers after the snapshot. Creating an empty database in
the connection step is outside these operations; recovery never drops that database.

Only the journal's `complete` phase commits a step. Publishing the deployment or
`install.complete` configuration flag alone does not commit it. An unfinished
installation blocks normal HTTP and scheduled entry points even without a
maintenance file. The installer redirects a failed step to `/install/recovery`.
The recovery page and POST require the original session, shared CSRF protection
and the exact operation identity, rechecked under the deployment lock.

Recovery of a table step restores the database before that step; recovery of an
administrator step restores the tables but removes its account, settings and
deployment changes. Configuration bytes and POSIX mode are restored from a
separate private snapshot, outside the package's managed-file namespace. Missing
or corrupt snapshots and a different target database are rejected before restore.
An interrupted restore retains its operation identity and can be repeated.

If the session is lost, the private rescue console accepts:

```text
php storage/updates/console.php rollback BACKUP_ID --installation-stdin < PRIVATE_DATABASE_JSON
```

The private input outside the web root contains a `database` object with `host`,
`name`, `user`, `password`, and optional `port` and `charset`. It is parsed as
bounded JSON, never executed as PHP; credentials are not command arguments or
journal fields. A `preparing` operation has not changed application data: use
`-` as its backup ID to abort preparation. A committed operation must instead
use `finish-deployment BACKUP_ID` if maintenance cleanup was interrupted.

Windows automatic installation and configuration restoration require Windows
PowerShell 5.1 (.NET Framework), PHP `proc_open`, and local NTFS on a Fixed or
Removable drive without reparse paths. Network shares, SMB, ReFS and other
filesystems are rejected. The runtime
[`configuration-windows.ps1`](../../App/Core/Installation/configuration-windows.ps1)
helper is part of both installation and update distributions. It checks root,
storage, updates and backup directory ownership and rejects mutating Allow rights
for identities other than the runtime SID, SYSTEM and Administrators. Existing
directory ACLs are not changed. Missing capabilities or unsuitable permissions
cause rejection before installation mutations.

Configuration and private snapshot files receive a protected DACL granting
FullControl only to the runtime SID, SYSTEM and Administrators before secret
content is written. Same-volume publication is followed by verification of the
resulting file identity and DACL. Restoration deliberately normalizes NTFS ACLs
to this policy instead of preserving the original ACL; different service
identities cannot read the result. See [filesystem storage](../development/storage.md).
Secret staging uses only `storage/updates/installation-private`; the installer
protects this directory when creating it and leaves existing directory ACLs
unchanged. Input is bounded before parsing and errors do not echo secret data.
POSIX configuration publication stages private bytes on the same filesystem,
then renames without a copy/unlink fallback. The guarantees cover process
interruption, not power-loss durability. Deployment-specific web protection and
local filesystem permissions remain required; directory ACLs alone do not prove
the protection of a renamed file.

## Tasks and deployment admission

Every task execution enters the deployment guard in `Core/Tasks/Runner`, before
its per-task lock, history writes and owner callback. This applies to Console,
scheduled CLI, scheduler HTTP triggers/executions, administration and health runs,
including direct Runner calls. Read-only scheduler health/HEAD probes run no tasks.
The existing task result and transport envelopes remain in use; denied admission
is a failed task without a new history row.

Tasks hold a shared `storage/updates/update.lock`; updates, lifecycle snapshots
and rollback require its exclusive mode. Different tasks may run concurrently,
while each task retains its own exclusive lock. Lock acquisition is nonblocking.
Maintenance or an operation journal in `applying`, `failed` or `restoring` also
denies admission after an interrupted deployment releases its process lock.
Restore the recorded backup before resuming work; removing a lock file is not
recovery and can break exclusion with a running owner.

If the operation journal already says `complete` but cleanup failed, do not
restore the backup merely to finish cleanup. Run
`php storage/updates/console.php finish-deployment BACKUP_ID` with the backup
ID from the journal. The command takes the deployment lock and accepts only
the latest committed operation. It is safe to repeat for that operation.

Update retention enters the same shared guard before its exclusive
`storage/updates/cleanup.lock`, including when called directly. It never upgrades
the shared deployment lock. Competing sweeps or closed deployment admission defer
retention. Recovery backups remain protected by the completion/retention rules;
rollback reads and restores its backup under the exclusive deployment lock.
Nested runs of a different task may acquire another shared guard; deployment
operations from inside a task are rejected instead of waiting for a lock upgrade.
Locks are released on normal completion, failure and process exit. A later task
lock owner marks abandoned history interrupted, using the existing recovery rule.

The isolated regression is
`php tests/run.php --only=tests/domains/scheduler/deployment.php`.

## Recovery

Backups are stored under a directory such as:

```text
storage/updates/backups/1.0.12-to-1.0.13-20260805-120000/
```

`files/` contains the previous versions of files changed by the update. For a
release with pending database migrations, `database.sql` with its `database.index.jsonl` also
contains the database snapshot. `backup.json` identifies the source and target
versions and whether a database backup was required. For current format-2 backups,
use the guarded rescue rollback in the
[module deployment guide](module-deployment.md#updates-and-recovery). Keep the
whole directory, including metadata and SQL index. Do not remove maintenance
markers to bypass an unfinished operation. If the journal is already `complete`,
use `finish-deployment BACKUP_ID` instead of restoring committed work.

Older backups without format 2 require manual restoration using their original
release procedure. Preserve a separate copy of the current files and database
first, stop external writers, restore the recorded changed/deleted files and any
required database snapshot as a matching pair, and validate the resulting version
and schema before reopening the site. Such backups may not identify newly added
files or provide modern hash/identity guarantees; do not pass them to current CLI
rollback or infer a full restore from copying `files/` alone.

MySQL snapshots include `database.index.jsonl`. Restoration validates the entire
index before dropping any current objects: entries must cover the SQL file
contiguously, end at statement boundaries, and include the opening and completion
markers. Empty, truncated and structurally incomplete snapshots are rejected
before changing data or foreign-key enforcement. This is structural validation;
SQL semantics are still checked by MySQL during restoration, and deployment's
snapshot hashes remain the integrity check. DDL restoration is not atomic.

Export reads table data without PDO buffering and emits INSERT batches of at
most 250 rows, targeting 256 KiB per statement and respecting the source server's
packet limit. A single large row can exceed the target size. Restore groups
INSERTs in bounded transactions and commits before DDL; historical single-row
INSERTs and two-field statement indexes remain supported. The caller's buffering
option and foreign-key enforcement are restored by their respective operations.

Apache installations are protected by the bundled `.htaccess`. Other web
servers must deny public access to all of `storage/`, including database backups
and signing material.

### Scheduled backup retention

After all update steps succeed, the updater writes `completed.json` beside
`backup.json`. The shared cleanup task retains the complete snapshot referenced
by the latest successful deployment operation, allowing rollback by one step.
Older managed snapshots become eligible immediately after that replacement
commits; removal is bounded and resumes across cleanup runs. A failed replacement
does not retire the previous successful snapshot.
The retained snapshot's file and database hashes must match before any previous
backup is retired. Superseded format-2 backups are retired even if they are
incomplete or lack a completion marker, including backups from failed updates.
They are never retroactively labelled successful. Unknown metadata and unrelated
directories remain untouched. An absent, failed or incomplete current operation
prevents all backup retirement.

The optional `updates.backups.cleanup` configuration defaults to `true`.
Set it to `false` to retain all backups. The former `keep` and `retention_days`
options no longer affect backup retention. This option does not disable
cleanup of abandoned updater downloads and work directories after 48 hours.
The cleanup takes the same `update.lock` as the updater and skips all update
files while maintenance mode is active. Retirement is resumable and removes
recovery metadata only after the payload has been removed.

Backup retention, downloads, staging and verification now have independent scan
cursors and reserved shares of each cleanup batch. A growing work directory
cannot consume the backup scan's share. Snapshot payloads are validated when
reached; retention verifies the latest operation's complete snapshot before
retiring its predecessors. A catalogue exceeding 5000 entries raises a visible cleanup error instead
of silently returning a successful zero-deletion result.

## Generated release file retention

The shared `cleanup` task includes `update_files`, contributed by core
Updates through the same lazy `MaintenanceTask` contract as module maintenance.
It retires recognized hashed files in `assets/build/` and
`App/Core/Support/compiled/`; it never treats these directories as disposable cache.
The current asset manifest, compiled catalogs, referenced payloads and their
client dependencies are protected. The latest operation's rollback snapshot protects its
referenced build files. Assets and backups follow the same one-step rollback
policy: older unreferenced generated files retire immediately, regardless of
age. There is no additional asset grace period. Pages kept open across multiple
deployments may require a reload. Without a usable operation journal or a verified
rollback snapshot, asset retirement is deferred. Backup and asset retention share
`Updates/Cleanup`, the same deployment admission and cleanup lock, and the same
verified backup selection. The `update_files` maintenance contribution performs
both parts in one bounded pass. The redundant `retired_build_files` contribution
is removed; its historical task results remain readable. The scheduled `cleanup`
task still maintains caches, temporary files and owner-defined application data.
Missing or invalid current inventories stop deletion;
an entirely uncompiled source checkout has nothing to retire. Symbolic links and
unrecognized filenames are never followed or removed. The operation uses shared
deployment admission and resumable bounded directory scans, so it cannot run
beside an update or recovery operation.

Manual cleanup defaults to a batch of 5000; scheduled HTTP/CLI cleanup retains
500 unless explicitly overridden. The batch is passed to each maintenance part,
not shared as a global deletion count. Run details show each part's stable ID,
changed count, duration, batch and completed/pending/failed status. Historical
parts remain readable after their owner is removed. Social registers its own
maintenance callbacks; core cleanup contains no Social table or domain list.

Additional technical maintenance participants have separate ownership and retention:

- `update_files` retires obsolete builds and backups. It does not scan historical private asset cache directories.
- `abandoned_module_packages` retires recognized uploaded ZIPs and extracted
  module workspaces older than 48 hours. A package-operation lock protects both
  preparation and installation; cleanup takes it without waiting, then checks
  deployment admission. Retirement checkpoints survive directory timestamp
  changes between batches. Recovery and recent workspaces remain protected.
- `old_debug_logs` expires recognized rotated diagnostic logs after 30 days.
  The diagnostic writer rotates `debug.log` at 5 MiB under the same stable lock;
  cleanup never removes the current log, its lock or unrelated log files.

## Signing key

Generate the Ed25519 release key once:

```bash
php tools/release/update-key.php
```

The command writes the private key to the ignored
`.work/keys/update-signing.key` file and prints the public key. The public key is
pinned in `App/Core/Updates/Manager.php`; the private key must never be committed or uploaded
to a web release.

Back up the private key in a secret manager before publishing the first signed
release. Losing it means existing installations cannot authenticate packages
signed with a replacement key. CI can provide the base64 private key through the
`TINYCAT_UPDATE_SIGNING_KEY` environment variable.

## Creating a release

Set `TinyCat\Support\Version::CURRENT`, commit the release and build from a clean
worktree. Use the [product commands](#product-update-channels) below for the
independent core channel. Select `--assembly=platform` explicitly only when a
combined product is required; the default is core.

`--both` prepares signed update/install variants from one validated compilation,
in separate `update/` and `install/` directories. Each has a ZIP, JSON manifest and
Ed25519 signature. The stem is product-specific (`tinycat.core` for core,
`tinycat` for the combined Social bridge); the manifest declares the ZIP name.
Upload all six files for the product to its matching version tag. Install artifacts
are for empty new installations and cannot be applied by the updater.

The builder captures source bytes once, compiles selected JavaScript/CSS, icons,
components and all locale catalogs, then hashes and signs the resulting inventory.
It does not publish assets into the source checkout or consult a persistent build
cache. Preparation uses private temporary directories and publishes only completed
archives. A `.build.lock` coordinates output replacement. Failed publication may
retain `.build-*` directories with `.previous` recovery copies; these are not
release assets.

Packages contain managed application files, the root README and the license.
The `docs/` tree stays in the source repository and is not shipped in new packages.
Configuration, storage, uploads, tools, tests and keys are also excluded.
Fresh packages include owner-declared fresh schema sources, without replaying
historical migrations. Removed managed files are declared in
`tools/release/update-deletions.json`; do not remove historical entries merely
because their source paths no longer exist.

A new managed top-level directory requires a prior signed updater bridge that
updates the allowlist before a successor populates that directory.
`--without-migrations` remains accepted for older scripts. Current packages
always carry an empty top-level migration list; owner schema sources are
selected by the distribution and are not disabled by this option.
Published releases, manifests, signatures and migration
checksums remain immutable.

### Next-release cleanup

Before publishing each release, update the list below in the release sources.
Record temporary adapters, aliases and other compatibility code introduced or
retained by that release. For each item, state what should go, who owns it, which
consumer still needs it, and how the next release can verify it is safe to remove.
If there are no pending items, record that explicitly.

The next release reviews every item. Remove it if its condition is met; otherwise
record the concrete blocker and carry it forward for the following release. A
core upgrade alone does not prove that independently installed modules have been
upgraded. Check the actual supported core/module pair and update path, including
rollback where affected. When retiring a managed file, add its path under the
removal version in [the deletion manifest](../../tools/release/update-deletions.json).
Removing individual methods does not require a file deletion entry.

Reviewed for 12.3.0. Upgrade Core first and Social second. Back up files and
the database before both operations: standard rollback covers only the latest
operation. Core backfills typed scheduler counters. Social adds source diagnostics
and retry state and permanently drops old duplicate-post redirect mappings.
No manual DDL is needed. The direct Core minimum remains completed 10.0.1.

Carry forward for the next review:

- Core/Support: retain inline client catalogs, deferred triggers and the
  dictionary fallback for language suggestions until supported installations
  and rollback snapshots all use per-locale indexes and suggestion metadata. Verify both inventories in the installed-delivery tests.
- Core/Tasks: keep reading old JSON counters when typed metrics are unavailable.
  The v7 migration preserves old payloads; a protected checkpoint can outlive
  retention. Remove this fallback only after confirming all supported histories
  and restored snapshots have complete typed counters.

Keep the following older paths: independently installed Social 12.2.0 can
still be active after the core update. Also retain the Social/Bots reader for
embedded source snapshots until no retained or restored historical run depends
on them; old source rows may already have expired.

| Pending removal | Owner | Remaining consumer and removal condition |
| --- | --- | --- |
| Missing empty-feed metadata in [Social imports](../../modules/Social/src/Bots/Importer.php) | Social/Bots | Older API 3 cores return no empty flag. Keep the prior failure behavior there until all supported cores distinguish an empty collection from invalid items. |
| [Legacy link parser](../../App/Core/Text/LinkParser.php) and [inline text wrapper](../../App/Core/Text/InlineText.php) | Core/Text | Published Social 12.2.0 uses both PHP classes. Remove once supported installations cannot load a module that still uses them. Exercise the update with the published module active. |
| Avatar editor ID and URL helpers in [Avatars](../../App/Core/Identity/Avatars.php) | Core/Identity | Published Social 12.2.0 calls them when preparing public profiles; current Social does not. Use the same module compatibility check and verify that the profile renders after updating. |
| Legacy `cron.status` and `notifications.load_more` labels | Core/Tasks and Core/Support | Published Social 12.2.0 and older packages reference them in their assets. Remove only when supported active packages no longer request them; verify compiled assets with the published module active. |

### Source verification for a small hotfix

Choose source checks from the complete diff against the last verified release.
A new version number does not turn an isolated bug fix into a change to the
deployment engine. Record the baseline, affected behavior and consumers, selected
test IDs and reports for the exact final sources. Check related fixtures and
configuration as well as production files; a small diff alone is not evidence
of a limited impact.

For an isolated fix, the canonical preflight can run all inexpensive source
checks with selected regression groups, for example:

```sh
composer preflight -- --tests=tests/domains/status/link-parser.php
```

This is targeted verification, not a full preflight. The manual **Quality gates**
workflow accepts the same comma-separated IDs in `test_groups`; an empty input
and automatic push/PR/scheduled runs still execute the full suite. An agent may
use a successful targeted run for a release only with the recorded impact review
and regressions for every affected consumer. A change to security, schema or
deployment code requires the relevant thorough regressions, not automatically
every unrelated suite. A complete source preflight is exceptional: use it for
a broad assembly change or intertwined changes whose integration impact cannot
be covered by a bounded selection after examining contracts and callers, under
the [verification rules](../../AGENTS.md#verification-scope-by-impact).

Always build and verify the exact signed artifacts being published, including
their inventories, hashes, signatures, extracted-install checks and required
supported update/rollback rehearsals. These artifact checks are separate from
the source suite's synthetic package/lifecycle tests. Do not repeat a successful
source run solely for a tag or rebuild unrelated source rehearsals when the
selected scope does not require them. Reports must state their actual scope;
an earlier release's green CI does not verify changed source bytes.

### Product update channels

Every installation selects its update assets using the `product` and `artifact`
from its installed signed distribution. A repository may publish several products
in one GitHub release, but each needs its own update ZIP, manifest and signature.
The updater never substitutes another product when its assets are missing.
The updater first checks the latest stable release. If it lacks the installed
product's manifest, signature, or the ZIP named by the signed manifest, it scans
up to the 90 most recent releases in GitHub's release order (three pages of 30),
skipping drafts and prereleases. Files must belong to the same release. A present
manifest and signature are verified before continuing the search; an invalid
signature or malformed manifest stops the check instead of falling back to an
older release. A missing channel within this bounded window is an error. GitHub
API or download errors are also reported rather than treated as missing assets.
An app may configure `updates.repository` and `updates.public_key` in its local
configuration for its own GitHub release channel and signing authority.

New TinyCat installations use the independent core channel. The builder defaults
to `--assembly=core`; Social and other functional modules are separate packages.
Build and verify the core installation and update from the same clean release
commit. The product/channel separation procedure below is required for existing
Social distributions; publishing core alone does not migrate them.

```sh
php tools/release/build-update.php --version=X.Y.Z --assembly=core --both --output=.work/releases/release-X.Y.Z/core
php tools/release/artifact-preflight.php --artifact=.work/releases/release-X.Y.Z/core/update --product=tinycat.core
php tools/release/artifact-preflight.php --artifact=.work/releases/release-X.Y.Z/core/install --product=tinycat.core --fresh-install
php tools/release/release-update-rehearsal.php --artifact=.work/releases/release-X.Y.Z/core/update --product=tinycat.core --baseline-version=9.3.1 --direct-web --cached-autoload --baseline-module=/path/to/tinycat.social-9.2.0.zip --baseline-module-active --module-update=/path/to/tinycat.social-10.0.0.zip
```

`artifact-preflight.php` already verifies signatures and extracted inventory;
running `verify-update.php` separately over unchanged bytes duplicates that step.
Use the artifact's actual minimum supported baseline: the 9.3.1 bridge itself
also needs a rehearsal from completed 9.0.5, while the corrected 10.0.1 transition
requires the completed bridge and an active published module.

Publish the six core ZIP/JSON/SIG files in the matching core release. Core files use
`tinycat.core`. Never upload
`.build.lock`, extracted installations, keys or evidence reports. Existing signed
releases remain immutable; introduce the new flow in a new version rather than
replacing or extending a published release retroactively.

Existing `tinycat.social` installations first need a signed bridge containing
`core-separate` and product-aware release discovery, delivered as their original
`tinycat` artifact trio. Build that transitional distribution explicitly with
`--assembly=platform`, verify its signed update/rollback against the supported
Social baseline, and publish it before directing those installations to core.
The signed 9.2.0 Social bridge provides this support. After the bridge update,
start a new CLI process and follow [core separation](module-deployment.md#transitioning-an-existing-distribution-to-standalone-core).
The explicit operation transfers all distributed functional modules into the
local package registry and changes product identity under the existing deployment
lock, maintenance and recovery journal. Normal updates still cannot change products
or discard installed owners. Later core releases need no Social artifact.

Module packages continue to install into `App/Modules/<Name>/`. The repository's
root module catalog contains reference sources and signed download metadata;
it is not a runtime search or install path.

Custom applications declare their artifact stem in their distribution profile.
Verification uses `--product=vendor.application` and discovers that product's local
manifest, verifies its signature and archive, and checks the signed artifact name.
No product-name map in the verifier or updater needs editing. Missing or ambiguous
manifests fail verification. An artifact cannot discard an installed owner. Blog has been removed from current
sources; historical Blog installations require an explicit separate retirement
procedure and are rejected by the new distribution without changing their data.

## Migrations

Owner-declared migration plans authenticate files and record their checksums in
`migrations`. Never edit published IDs, sequences, files or checksums. Add a new
delta and update the owner's current fresh baseline; do not chain fresh installs
through old data conversions. See [schema ownership and archival](../development/domain-storage.md)
and [module authoring](../development/module-authoring.md#maintaining-migration-history).

MySQL DDL can commit implicitly. Migrations must inspect existing state and be
safe to resume; wrapping `ALTER TABLE` in a transaction does not make it reversible.
The standard lifecycle owns snapshots, interruption handling and rollback.
The builder normalizes migration files to LF before hashing and uses
`SOURCE_DATE_EPOCH` for ZIP timestamps (ZIP epoch if absent).

## Migration checkpoint (9.0.6)

Release 9.0.6 archives the seven remaining built-in deltas at the
completed **9.0.5** checkpoint. Each owner retains its original stream, migration
IDs, sequences and LF-normalized checksums. Existing journal records, timestamps
and global history remain untouched. Fresh installations use ten current,
self-contained owner baselines and record the same covered history. Identity
and Notifications use new `fresh-current` sources; their published baseline
bytes are preserved as test fixtures.

An independently installed Social package must also have completed its own
9.0.5 schemas before updating to the archived package, even when inactive or
running on current core. Older Social schemas first need the matching immutable
9.0.5 Social package and its standard lifecycle. The owner checkpoint rejects
older history before mutation; existing tables do not authorize adoption.
Third-party modules retain their own declared checkpoint and executable deltas.

Historical global migrations, retired fresh schemas/deltas and the published
9.0.5 retirement source now live in the development
[migration fixtures](../../tests/fixtures/migrations/README.md). Packages contain
only owner-declared executable/fresh migration sources. These fixtures do not
replace original signed recovery releases. In particular, complete retirement
of `module_installations` using the original 9.0.5 lifecycle and snapshot before
deploying current sources; never run the archived retirement PHP directly.
See the [authoring procedure](../development/module-authoring.md#maintaining-migration-history)
for subsequent delta/fresh changes and periodic checkpoint archival.

## Upgrading to 9.0.5

Requires completed **8.0.14** or newer and PHP 8.4. Ship matching Core and
Social packages. Published schema migrations and checksums remain unchanged.

Schema versions now come from the contiguous completed history in `migrations`.
The updater's existing operation journal, lock and database snapshot own progress,
failure and recovery for both framework and module changes. Fresh installations
no longer create `module_installations`.
Published migration identities, checksums and schema stream IDs remain unchanged.

An explicit deployment validates every legacy state row against the journal before
retiring the old table through a new recorded migration. Retirement alone counts
as a pending database change and requires a snapshot. Failed or inconsistent
legacy state requires recovery instead of silent adoption or deletion. Ordinary
HTTP requests neither migrate nor remove tables.

A published updater can finish with its original PHP classes still loaded. Such
an update leaves the old table in place; the next explicit lifecycle operation
using the new code retires it. `php App/Console.php upgrade` performs this step
through the normal backup and recovery path without changing module activation.
Rollback of that operation restores the old table and exact migration history.

## Upgrading to 9.0.0

Requires completed **8.0.14 or newer**, PHP 8.4 and MySQL/MariaDB. Install
the signed 8.0.14 reader bridge first on existing 6.0.10-8.0.13 installations;
older sites first follow the immutable supported chain to 6.0.10. Refresh the
private rescue launcher while still on 6.0.10 as described below. A direct
update from 8.0.13 or older cannot read the new module metadata and is rejected
by the minimum-version gate before changing data or managed files. This is a
major release because Social API paths and third-party route-provider manifest
requirements change. Publish and deploy matching signed Core and Social packages.

For the Social distribution (one signed product containing Core and Social),
install its 8.0.14 update and then its 9.0.0 update. For a Core distribution with
Social installed as an independent module package, install Core 8.0.14, update
the Social module to 9.0.0, and only then install Core 9.0.0. The intermediate
reader bridge accepts the new Social manifest before the new Core requires its
HTTP namespace. Keep each updater backup until the whole sequence is verified;
reverse that order when rolling back. Other independently installed route-provider
modules likewise need a bridge-compatible package declaring their namespace
before Core 9.0.0. Inactive installed modules are part of this inventory too.

The current Social sources use `/admin/social/...` and `/api/social/...`.
Deploy their matching prepared assets together. Third-party clients must migrate
the old Bots, Moderation, Statuses, Profiles, Social search and page/sidebar API
families; old mutation APIs are not redirected. Existing loaded browser clients
need a reload. Core APIs retain their owners and paths. Published status/author/tag
permalinks, feeds and embed entry points remain unchanged.

The two link-resolver GET patterns already published inside HTML/feed content
retain read-only aliases through the same Social handler and visibility policy.
They are not a fallback for old status API reads or mutations; their eventual
removal requires a separate published-link migration plan.

Old admin bookmark redirects and modal-history conversion ended in 9.0.6.
Use canonical `/admin/social/...` paths and `modal=social/...` fragments.
The published read-only link resolvers remain supported.

Route-provider manifests require a unique stable `httpNamespace`, including
inactive installed owners. Update third-party route-provider packages on the
reader bridge before enforcing that contract in new core.

## Retiring the autoload facade

Sources after 6.0.10 remove `App/autoload.php`. HTTP and public CLI entry points
already use `App/Core/Runtime/autoload.php` directly. External scripts must switch
their `require_once` to that loader; call `Application::start()` explicitly only
when the script needs the application runtime.

An update preserves `storage/`, including private rescue launchers generated by
older releases. Being on 6.0.10 alone does not refresh those launchers. Before
installing a successor package, run these commands from each installed site's
root while it is still on the completed 6.0.10 release:

```sh
php App/Console.php rescue
php storage/updates/console.php help
```

The existing 6.0.10 command replaces the inherited launcher with one requiring
the core loader. If either command fails, resolve the error before applying the
update. This is an operator prerequisite; the published 6.0.10 web updater does
not enforce it or rewrite private launchers automatically. The prepared launcher
continues working after the facade is removed and after rollback to 6.0.10.
The normal signed deletion inventory backs up the removed facade and restores
its original bytes on rollback. No database migration is needed for this cleanup.

## Upgrading to 6.0.10

Requires a completed **6.0.8 or newer** installation and PHP 8.4. Sites on 6.0.9
can update directly through **Admin > Updates**. There are no new database
migrations; existing journal records, data, configuration, uploads and module
activation are preserved.

Refresh its rescue launcher before leaving this release; see the prerequisite above.
The next required HTTP metadata reader is the immutable signed 8.0.14 release.

## Upgrading to 6.0.9

Requires a completed **6.0.8 or newer** installation and PHP 8.4. Older supported
sites must first apply the unchanged signed 6.0.8 reader bridge. Update through
**Admin > Updates** using the normal signed package.

The distribution uses format 4 and archives all 24 existing built-in migrations
with their original IDs, sequences and checksums. The updater removes 32 obsolete
PHP files, including historical DDL helpers and data converters. All eleven
schema owners retain independent current fresh baselines; fresh installation
does not replay archived migrations. No new schema migration runs on a completed
6.0.8 installation, and existing journal rows and timestamps remain unchanged.

Standard snapshots and rollback restore deleted PHP and exact database state.
Configuration, uploads, runtime storage and module activation are preserved.
Checking the last published signed release also remains possible after the
source update floor advances; incoming updates still enforce their required
runtime baseline and archival reader.

## Upgrading to 6.0.8

Requires a completed **6.0.7 or newer** installation and PHP 8.4. Apply the signed
update through **Admin > Updates**. This is the reader bridge: it retains
format 3, every published built-in migration PHP file, and the current database
journal. It introduces support for archival format 4 and independent module
ZIP format 2, which both require at least the 6.0.8 reader.

No built-in schema migration or deletion is introduced. Existing migration IDs,
checksums, timestamps, domain data, configuration and activation are preserved.
Physical retirement of built-in historical PHP belongs to a later release.

## Upgrading to 6.0.7

Requires a completed **6.0.6 or newer** installation and PHP 8.4. Apply the signed
update through **Admin > Updates**. Older supported installations first use the
unchanged published 6.0.6 bridge. The 6.0.7 package retains both Social and Blog
sources; installed and active module selections remain installation-owned.

Task-schema step 5 retires the journal writer view while preserving all physical
migration history. Published applied migration bytes, IDs and checksums remain
unchanged. The standard update snapshot and rollback preserve configuration,
media, deployment state and database contents.

The retired `module_migrations` view served an already-loaded pre-6.0.6 writer.
Completed 6.0.6 writes the unified journal directly; snapshot rollback restores
the old view when it was part of the baseline. Do not recreate it in current runtime.

## Upgrading to 6.0.6

Use the signed 6.0.6 update from a completed 6.0.4 or 6.0.5 installation.
Historical version labels up to 190 characters are preserved without changing
their values, checksums or application times. A new schema step widens journals
created by 6.0.5, including when the running updater retains its old PHP classes.
Published migrations remain unchanged. If 6.0.5 is in a failed maintenance state,
first verify its backup and perform the normal rollback, then apply 6.0.6.

## Upgrading to 6.0.5

**Withdrawn from stable updates.** Do not apply 6.0.5: its journal conversion
rejects historical version labels longer than 32 characters. A completed 6.0.4
installation can retain those labels from earlier upgrades. If this failure
leaves a site in maintenance mode, verify its original database/file snapshot
and use the normal update rollback before reopening it. Do not clear the
maintenance marker or rewrite historical migration records to bypass the error.
The original signed 6.0.5 assets remain available unchanged for recovery.
The corrected signed successor is 6.0.6.

The corrected 6.0.6 release preserves the old migration adapter needed by the
original updater. Current sources no longer provide that adapter; use the
original signed packages for recovery.

## Upgrading to 6.0.4

Release 6.0.4 improves core startup and shared UI asset selection. It adds no
schema migration over 6.0.3 and preserves the signed administration upgrade
from stable 5.16.0 and newer, including 5.22.2. Earlier migrations still run when
upgrading an older installation. Use the installation ZIP only for a new site.

## Upgrading to 6.0.2 from stable 5.x

Release 6.0.1 can stop before conversion when OPcache executes the old autoloader after file replacement. Keep maintenance enabled after such an interruption and preserve both backup directories. Do not infer database readiness from the displayed application version.

An installation upgraded through older releases can retain flat email catalogs
`lang/emails-cs.json` and `lang/emails-en.json`. If 6.0.2 completes conversion but
the request fails with "expected locale metadata with a nonempty name" for one
of these files, archive both outside `lang/` and retry the request. These are old
translation resources, not database records. Preserve their contents for any local
customizations. The source deletion manifest includes both paths for subsequent
release packages; the published 6.0.2 assets are unchanged.

Use **Admin → Updates** normally from TinyCat 5.16.0 or newer. In particular,
5.22.2 does not need a manually installed dev runtime. The same release also
updates 6.0.0. New installations must use the separate installation ZIP.

Release 6.0.0's main update manifest required dev.9.2, so the stable web updater
could not offer it as compatible. A manually applied bridge bundle was not an
equivalent replacement for the ordinary update flow. Use 6.0.2 instead.

The original conversion authenticates historical owner migrations and takes a
canonical database/activation snapshot in addition to old updater file backups.
For rollback to 5.x, restore original files and data using that release's recovery
procedure. New private files may remain because the old updater did not record
prior absence. Configuration and uploaded media are preserved. Current rehearsal
tools no longer accept 5.x baselines or legacy bridge options.

## Historical 6.0.0 development bridge

The old development route required two signed steps: dev.9.1 bootstrap replaced
only the updater (`--without-migrations`), then dev.9.2 completed authenticated
historical migrations and the storage provenance checkpoint before 6.0.0.
A file-only dev.9.1 installation is not a completed checkpoint. Preserve its
snapshots and recover with the corresponding immutable release sources.
Stable 5.16.0 and newer use the signed 6.0.4 route above; do not rebuild or apply
this development bridge with current tools. Historical details remain in Git
history and the original release documentation.
