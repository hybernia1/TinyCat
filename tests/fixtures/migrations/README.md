# Immutable migration fixtures

This directory preserves published source bytes under their former repository
paths. `checksums.json` records the original LF-normalized migration checksums;
the migration-journal regression verifies them. Never reformat these PHP files.

`App/` contains retired executable deltas and historical fresh baselines.
`migrations/` contains the 32 historical global migrations formerly at the
repository root. Current domain regressions no longer execute those historical
global conversions. The supported-checkpoint regression uses the historical
sources to compare completed 9.0.5 with current fresh schemas and original
journal identities; runtime and package builders never load this tree.

Some historical globals reference their original installation root or files
that were retired earlier. They are evidence, not a standalone upgrade engine.
When such a scenario needs execution, reconstruct the original paths and
dependencies inside its disposable installation, or use the immutable signed
release. Do not redirect their internal paths or change their checksums.

`App/Core/Database/migrations/schema-state-retirement.php` is the unmodified
published 9.0.5 retirement operation. Current runtime does not execute it.
Recovery must use the original signed 9.0.5 lifecycle, its lock, journal and
database snapshot; this fixture is not a rescue command.

`tests/support/historical-schemas.php` reconstructs selected pre-checkpoint
definitions only for historical regression tests. Current owner definitions
must continue rejecting those schemas until the original checkpoint completes.
