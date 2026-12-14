# Release 10.0.1 and production transition

English translation of the [archived original](./release-10.0.1-2026-11-30.md). This document describes the state at the time, not current operating instructions.

The November 30, 2026 entry follows up on the [10.0.0 evaluation](release-10.0.0-2026-11-30.en.md).

- [Bridge 9.3.1](https://github.com/hybernia1/TinyCat/releases/tag/v9.3.1): commit `f3e2d9ba6eead52dbf018225a8f2d11cb242d6d8`, three update files.
- [Core 10.0.1](https://github.com/hybernia1/TinyCat/releases/tag/v10.0.1): commit `4537488f81cdf516cf2850c7532fba78933ef75f`, six core files and unchanged compatible Social 10.0.0.
- Targeted source CI passed for both exact commits: [bridge](https://github.com/hybernia1/TinyCat/actions/runs/46460804349), [core](https://github.com/hybernia1/TinyCat/actions/runs/46460797760). These are selected PHP regression tests and shared low-cost checks, not a full preflight.
- All ten uploaded files were downloaded again and compared by SHA-256 with the verified local bytes. The final core update/install artifacts passed signature, inventory, route, and fresh MySQL installation checks. The final signed core update passed from a completed bridge with the published Social module active, the original PHP classes loaded in memory, module replacement, and partial rollbacks. The unchanged bridge uses previously verified artifacts, including the transition from 9.0.5.

SHA-256 of the final core update ZIP:
`11983d582d7400e9c3087cb62c6f2e4be719bc843babed3b8b304d02f1b64e97`.
Bridge update ZIP:
`5a9a47e5dd4e1aa8d1f37ec19a72fd99a76a13a2db36894ed74498e889a398c0`.

## Production

Apokalypsa.net transitioned through 9.3.1 to 10.0.1 using the standard CLI updater, then to Social 10.0.0 using the standard module installer. Social remained saved as active; its operation resumed after the compatible package was replaced. The schema is ready, the latest deployment is `complete`, and maintenance mode is off. Neither the journal nor domain data was manually overwritten.

Before the transition, a complete backup was created outside the public directory: the application, configuration, storage, uploads, and a consistent SQL snapshot with an index. The database was actually restored into a separate local MySQL database; all 24 tables and 278,942 rows matched the snapshot. The archive passed a hash check of the captured files. Immediately after the transition, the original snapshot data, including the original job history and configuration, and the user files remained intact. Newer operational scheduler records were permitted based on the verified snapshot ID boundary. Assets matched the actual runtime selection.

HTTP and browser checks verified the homepage, login, a public post, an author, a tag, RSS, and the Czech homepage. An anonymous request to `/admin` correctly redirected to login. Referenced client files were available, and a fresh browser loaded 10.0.1 without a JavaScript exception. Authenticated admin writes were not manually tested.

## Deployment findings

The first backup was valid, but a bot import ran while it was being verified. The preflight check stopped the transition before any application changes. A fresh snapshot was therefore verified while deployment admission and maintenance remained in effect.

After the lock was released, ordinary `scheduler_runs` rows with status `not_due` continued to appear. The live-site check therefore verified exactly all original rows up to the snapshot boundary and permitted new operational records. The `storage/deployment.json` file was checked structurally: the version change is part of the update, and the saved activation must remain. The original, overly broad byte-level check of this file stopped the procedure after the bridge succeeded; after the cause was verified, the transition continued. These were fixes to the operational check; neither the runtime nor the released artifacts were changed during deployment.

The new tags triggered automatic full CI on the same commits that had already been verified. These duplicate runs were canceled; the targeted CI linked above and the separate verification of the final signed files remain valid. Neither the full preflight nor the entire frontend suite was rerun because of the tag.

Private logs, hashes, HTTP results, and full restore instructions are in `.work/releases/release-10.0.1/`. Neither the production backup contents nor credentials are included in the repository or published files. Standard rollback still restores only the last operation; the entire sequence is reverted from the full backup.
