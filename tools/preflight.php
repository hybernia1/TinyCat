<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This tool is available only from the command line.\n");
    exit(1);
}
if (PHP_VERSION_ID < 80400) {
    fwrite(STDERR, 'TinyCat preflight requires PHP 8.4; found ' . PHP_VERSION . ".\n");
    exit(1);
}

$root = dirname(__DIR__);
require_once $root . '/tools/support/module-sources.php';
\TinyCat\Tools\ModuleSources::prepare($root);
require_once $root . '/tests/support/execution.php';
require_once $root . '/App/Core/Support/Version.php';
$version = \TinyCat\Support\Version::CURRENT;
if (!is_file($root . '/vendor/bin/phpstan')) {
    fwrite(STDERR, "Development tools are missing. Run composer install first.\n");
    exit(1);
}

$php = escapeshellarg(PHP_BINARY);
$concurrency = \TinyCatTests\Execution::jobs();
$testSelection = null;
foreach (array_slice($_SERVER['argv'] ?? [], 1) as $argument) {
    if ($argument === '--list' || str_starts_with($argument, '--only=') || str_starts_with($argument, '--jobs=')) { continue; }
    if (!str_starts_with($argument, '--tests=')) { throw new InvalidArgumentException('Unknown preflight option: ' . $argument); }
    if ($testSelection !== null) { throw new InvalidArgumentException('Use --tests only once.'); }
    $testSelection = substr($argument, 8);
    if (preg_match('~^tests/[a-z0-9/_.-]+\.php(?:,tests/[a-z0-9/_.-]+\.php)*$~D', $testSelection) !== 1) {
        throw new InvalidArgumentException('Use --tests=ID1,ID2 with PHP group IDs from php tests/run.php --list.');
    }
}
$commands = [
    'Composer metadata' => 'composer validate --strict --no-interaction',
    'Dependency advisories' => 'composer audit --locked --no-interaction',
    'Deterministic code style' => $php . ' ' . escapeshellarg($root . '/tools/quality/style-check.php'),
    'Translation catalogs and client declarations' => $php . ' ' . escapeshellarg($root . '/tools/quality/check-translations.php'),
    'PHP 8.4 lint' => $php . ' ' . escapeshellarg($root . '/tools/quality/php-lint.php'),
    'PHPStan level 8' => $php . ' ' . escapeshellarg($root . '/vendor/bin/phpstan') . ' analyse --configuration=' . escapeshellarg($root . '/phpstan.neon') . ' --no-progress',
    'Repository security' => $php . ' ' . escapeshellarg($root . '/tools/quality/security-check.php'),
    'Monolith boundaries, behavior, route, release and query-baseline tests' => $php . ' ' . escapeshellarg($root . '/tests/run.php')
        . ($testSelection === null ? '' : ' ' . escapeshellarg('--only=' . $testSelection)) . ' --jobs=' . $concurrency,
];

$identify = static fn (string $label): string => 'preflight/' . trim((string) preg_replace('/[^a-z0-9.]+/', '-', strtolower($label)), '-');
$items = array_combine(array_map($identify, array_keys($commands)), array_keys($commands));
if (\TinyCatTests\Execution::listing()) { foreach ($items as $id => $label) { echo $id . ' ' . $label . "\n"; } exit(0); }
$allItems = $items;
$items = \TinyCatTests\Execution::select($items);
if ($testSelection !== null) {
    $testStep = $identify('Monolith boundaries, behavior, route, release and query-baseline tests');
    if (!isset($items[$testStep])) { throw new InvalidArgumentException('--tests requires selecting the test step.'); }
    $allItems[$testStep] = $items[$testStep] .= ' (selected groups; partial run)';
    echo "Targeted verification; this is not a full preflight.\nTest groups: {$testSelection}\n";
}
\TinyCatTests\Execution::plan($allItems, array_keys($items));
foreach ($commands as $label => $command) {
    $id = $identify($label);
    if (!isset($items[$id])) { continue; }
    echo "\n=== {$items[$id]} ===\n";
    $exitCode = \TinyCatTests\Execution::run($id, $items[$id], $command);
    if ($exitCode !== 0) {
        fwrite(STDERR, "\nFAIL TinyCat preflight stopped at: {$label}\n");
        exit($exitCode > 0 ? $exitCode : 1);
    }
}

echo $testSelection === null && count($items) === count($commands) ? "\nPASS TinyCat {$version} monolith preflight\n" : "\nPASS selected preflight checks (partial run)\n";
