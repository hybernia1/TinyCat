<?php
declare(strict_types=1);

/** Inspect filesystem publication before the snapshot starts emitting SQL. */
final class TinyCatSnapshotProbePDO extends PDO
{
    public ?Closure $snapshotStarted = null;

    public function beginTransaction(): bool
    {
        if ($this->snapshotStarted !== null) { ($this->snapshotStarted)(); }
        return parent::beginTransaction();
    }
}
