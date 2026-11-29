<?php
declare(strict_types=1);

// Run directly: this controller, a driver and two workers use all four slots.
require_once __DIR__ . '/../support/cache-isolation.php';
if ((int) (getenv('TINYCAT_TEST_PROCESS_DEPTH') ?: 0) !== 0) {
    echo "SKIP scheduler process regressions: run php tests/tools/parallel-runner.php directly within the four-process budget.\n";
    exit(0);
}
$directory = \TinyCat\Tools\Workspace::directory('tests/parallel-runner-' . bin2hex(random_bytes(8)));
$checks = 0; $results = [];
$assert = static function (bool $condition, string $message) use (&$checks): void {
    $checks++;
    if (!$condition) { throw new RuntimeException($message); }
};
foreach (['tests/run.php', 'tools/preflight.php'] as $script) {
    foreach ([['--jobs=0'], ['--jobs=4'], ['--jobs'], ['--jobs=1', '--jobs=2'], ['--only']] as $arguments) {
        $log = $directory . '/invalid-' . bin2hex(random_bytes(4)) . '.log';
        $process = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/' . $script, ...$arguments],
            [0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'], 1 => ['file', $log, 'w'], 2 => ['redirect', 1]], $pipes);
        if (!is_resource($process)) { throw new RuntimeException('Cannot start CLI validation regression.'); }
        $exit = proc_close($process); $output = (string) file_get_contents($log);
        $assert($exit !== 0 && !str_contains($output, 'Measured report:') && !str_contains($output, 'Source test asset build')
            && preg_match('/Use --jobs=|Unknown (?:test runner|preflight) option/', $output) === 1, 'Invalid runner input must fail before build or tests: ' . $script);
    }
}
foreach (['parallel', 'weighted', 'failure', 'skip', 'serial', 'inherited', 'overbudget', 'no-capacity'] as $scenario) {
    $case = $directory . '/' . $scenario; mkdir($case, 0700);
    $environment = getenv(); unset($environment['TINYCAT_TEST_REPORT'], $environment['TINYCAT_TEST_PARENT']);
    $environment['TINYCAT_TEST_PROCESS_DEPTH'] = in_array($scenario, ['inherited', 'overbudget'], true) ? '2' : '1';
    if ($scenario === 'no-capacity') { $environment['TINYCAT_TEST_PROCESS_DEPTH'] = '3'; }
    $log = $case . '/driver.log';
    $process = proc_open([PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=0', __DIR__ . '/../fixtures/execution/driver.php', $case, $scenario],
        [0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'], 1 => ['file', $log, 'w'], 2 => ['redirect', 1]], $pipes, null, $environment);
    if (!is_resource($process)) { throw new RuntimeException('Cannot start scheduler regression.'); }
    $exit = proc_close($process); $output = (string) file_get_contents($log);
    $rejectedBudget = in_array($scenario, ['overbudget', 'no-capacity'], true);
    $assert($rejectedBudget ? $exit !== 0 : $exit === ($scenario === 'failure' ? 7 : 0), $scenario . ': unexpected exit: ' . $output);
    preg_match('/^Results: (.+)\/report.json$/m', $output, $match);
    $report = json_decode((string) file_get_contents(trim($match[1]) . '/report.json'), true, 512, JSON_THROW_ON_ERROR);
    if ($rejectedBudget) {
        $assert(!is_file($case . '/heavy.started') && $report['items'][0]['status'] === 'not-run', 'An oversized reservation must fail without starting the worker');
        $assert(str_contains($output, $scenario === 'overbudget' ? 'Insufficient child-process slots' : 'No child-process slots remain'), 'Budget rejection must have the expected cause');
        $results[$scenario] = ['exit_code' => $exit, 'report' => trim($match[1]) . '/report.json'];
        echo 'PASS scheduler ' . $scenario . "\n";
        continue;
    }
    $state = json_decode((string) file_get_contents($case . '/state.json'), true, 32, JSON_THROW_ON_ERROR);
    $assert($state['active'] === 0, $scenario . ': all started fixtures must finish');
    $assert($state['peak'] <= ($scenario === 'inherited' || $scenario === 'serial' ? 1 : 2), $scenario . ': process reservations must fit the ancestor budget');
    $assert(count(array_unique($state['caches'])) === count($state['caches']), $scenario . ': sibling caches must be distinct');
    foreach ($state['caches'] as $cache) {
        $assert($cache !== getenv('TINYCAT_CACHE_DIRECTORY') && !is_dir($cache), $scenario . ': isolated cache cleanup must finish before returning');
    }
    if ($scenario === 'parallel') { $assert($state['peak'] === 2, 'Two workers must actually overlap, proven by a peer barrier'); }
    if ($scenario === 'weighted') {
        $assert($state['events'] === [['heavy', 'start'], ['heavy', 'finish'], ['leaf', 'start'], ['leaf', 'finish'], ['exclusive', 'start'], ['exclusive', 'finish']], 'Heavy reservation and undeclared group prevent overlap');
    }
    if ($scenario === 'failure') {
        $assert(!is_file($case . '/queued.started') && is_file($case . '/b.finished'), 'Failure must drain active fixtures without starting the queue');
        $queued = array_values(array_filter($report['items'], static fn (array $item): bool => $item['id'] === 'queued'))[0];
        $assert($queued['status'] === 'not-run', 'Unstarted selected work remains not-run in the report');
    }
    if ($scenario === 'skip') { $assert($report['items'][0]['status'] === 'skipped' && $report['items'][0]['skips'] !== [], 'SKIP remains distinct from a passing test'); }
    $assert($report['source_changes_during_run'] === [], $scenario . ': fixtures must not alter repository sources');
    $results[$scenario] = ['exit_code' => $exit, 'peak_slots' => $state['peak'], 'report' => trim($match[1]) . '/report.json'];
    echo 'PASS scheduler ' . $scenario . "\n";
}
file_put_contents($directory . '/results.json', json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
echo "PASS bounded parallel scheduling, cache isolation, exclusive work, failure draining and reports ({$checks} checks)\nResults: {$directory}/results.json\n";
