<?php
declare(strict_types=1);

require_once __DIR__ . '/../../support/cache-isolation.php';
require_once __DIR__ . '/../../support/execution.php';
$directory = $argv[1]; $scenario = $argv[2];
$specifications = match ($scenario) {
    'parallel' => [['a', 'pair', 1], ['b', 'pair', 1]],
    'failure' => [['a', 'fail', 1], ['b', 'slow', 1], ['queued', 'normal', 1]],
    'weighted' => [['heavy', 'normal', 2], ['leaf', 'normal', 1], ['exclusive', 'normal', null]],
    'overbudget' => [['heavy', 'normal', 2]],
    'no-capacity' => [['heavy', 'normal', 1]],
    'skip' => [['skipped', 'skip', 1]],
    'serial', 'inherited' => [['a', 'normal', 1], ['b', 'normal', 1]],
    default => throw new RuntimeException('Unknown scheduler regression.'),
};
$jobs = [];
foreach ($specifications as [$id, $mode, $cost]) {
    $jobs[$id] = ['label' => $id, 'command' => [PHP_BINARY, __DIR__ . '/worker.php', $directory, $id, $mode, (string) ($cost ?? 1)]];
    if ($cost !== null) { $jobs[$id]['processes'] = $cost; }
}
\TinyCatTests\Execution::plan(array_map(static fn (array $job): string => $job['label'], $jobs));
exit(\TinyCatTests\Execution::batch($jobs, $scenario === 'serial' ? 1 : 3));
