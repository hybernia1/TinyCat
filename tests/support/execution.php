<?php
declare(strict_types=1);

namespace TinyCatTests;

use TinyCat\Tools\Workspace;

require_once __DIR__ . '/../../tools/support/workspace.php';

/** Shared reporting for the existing runners; never loaded by the application. */
final class Execution
{
    private static bool $owner = false;
    private static string $directory;
    private static int $started;

    /** @param array<string, string> $items
     * @param list<string>|null $selected */
    public static function plan(array $items, ?array $selected = null): void
    {
        self::initialize();
        foreach ($items as $id => $label) {
            self::event(['type' => 'planned', 'id' => $id, 'label' => $label, 'parent' => self::parent(), 'selected' => $selected === null || in_array($id, $selected, true)]);
        }
    }

    /** @param array<string, string> $items @return array<string, string> */
    public static function select(array $items): array
    {
        $only = null;
        foreach ($_SERVER['argv'] ?? [] as $argument) {
            if (str_starts_with($argument, '--only=')) {
                $only = explode(',', substr($argument, 7));
            }
        }
        if ($only === null) {
            return $items;
        }
        foreach ($only as $id) {
            if (!isset($items[$id])) {
                throw new \InvalidArgumentException('Unknown test ID: ' . $id);
            }
        }
        echo 'Selected ' . count($only) . ' of ' . count($items) . " entries; this is a partial run.\n";
        return array_intersect_key($items, array_flip($only));
    }

    public static function listing(): bool
    {
        return in_array('--list', $_SERVER['argv'] ?? [], true);
    }

    /** Maximum concurrent groups; the runner and declared child workers still count toward four processes. */
    public static function jobs(): int
    {
        $jobs = 3;
        $seen = false;
        foreach (array_slice($_SERVER['argv'] ?? [], 1) as $argument) {
            if ($argument !== '--jobs' && !str_starts_with($argument, '--jobs=')) {
                continue;
            }
            if ($seen || preg_match('/^--jobs=([1-3])$/D', $argument, $match) !== 1) {
                throw new \InvalidArgumentException('Use --jobs=1, --jobs=2 or --jobs=3 once; workers and the runner share a four-process limit.');
            }
            $seen = true;
            $jobs = (int) $match[1];
        }
        return $jobs;
    }

    /** @param array<string, array{label: string, command: list<string>, processes?: int}> $jobs */
    public static function batch(array $jobs, int $concurrency): int
    {
        if ($concurrency < 1 || $concurrency > 3) {
            throw new \InvalidArgumentException('Invalid test concurrency.');
        }
        $capacity = 3 - self::depth();
        if ($capacity < 1) {
            throw new \RuntimeException('No child-process slots remain; run the existing test runner directly.');
        }
        $running = [];
        $failure = 0;
        echo 'Test scheduling: up to ' . min($concurrency, $capacity) . ' concurrent groups, ' . $capacity . " child-process slots; undeclared groups run exclusively.\n";
        try {
            while ($jobs !== [] || $running !== []) {
                if ($failure === 0) {
                    foreach ($jobs as $id => $definition) {
                        $cost = $definition['processes'] ?? null;
                        if ($cost !== null && ($cost < 1 || $cost > 3)) {
                            throw new \InvalidArgumentException('Invalid process reservation: ' . $id);
                        }
                        if ($cost !== null && $cost > $capacity) {
                            throw new \RuntimeException('Insufficient child-process slots for ' . $id . '; run the existing test runner directly.');
                        }
                        if ($cost === null || $concurrency === 1) {
                            if ($running !== []) {
                                continue;
                            }
                            unset($jobs[$id]);
                            echo "\n=== {$definition['label']} (exclusive) ===\n";
                            $failure = self::run($id, $definition['label'], $definition['command'], true);
                            break;
                        }
                        $used = array_sum(array_column($running, 'processes'));
                        if (count($running) >= $concurrency || $used + $cost > $capacity) {
                            continue;
                        }
                        unset($jobs[$id]);
                        echo 'START ' . $id . ' (' . $cost . " process slots)\n";
                        $running[$id] = self::start($id, $definition['label'], $definition['command'], true, $cost);
                    }
                }
                foreach ($running as $id => &$job) {
                    $exit = self::poll($job, false);
                    if ($exit === null) {
                        continue;
                    }
                    if ($failure === 0 && $exit !== 0) {
                        $failure = $exit;
                    }
                    unset($running[$id]);
                }
                unset($job);
                if ($failure !== 0 && $running === []) {
                    break;
                }
                if ($running !== []) {
                    usleep(50000);
                }
            }
        } finally {
            // Do not kill an in-flight fixture: its shutdown owns database/file cleanup.
            while ($running !== []) {
                foreach ($running as $id => &$job) {
                    if (self::poll($job, false) !== null) {
                        unset($running[$id]);
                    }
                }
                unset($job);
                if ($running !== []) {
                    usleep(50000);
                }
            }
        }
        return $failure;
    }

    /** Time a phase inside an existing test without changing its outcome or process isolation.
     * @template T
     * @param callable(): T $operation
     * @return T */
    public static function measure(string $label, callable $operation): mixed
    {
        self::initialize();
        $started = hrtime(true);
        $error = null;
        try {
            return $operation();
        } catch (\Throwable $failure) {
            $error = $failure::class;
            throw $failure;
        } finally {
            self::event(['type' => 'phase', 'id' => $label, 'parent' => self::parent(),
                'seconds' => (hrtime(true) - $started) / 1e9, 'error' => $error]);
        }
    }

    /** @param string|list<string> $command */
    public static function run(string $id, string $label, string|array $command, bool $isolatedCache = false): int
    {
        $job = self::start($id, $label, $command, $isolatedCache);
        do {
            $exit = self::poll($job, true);
            if ($exit === null) {
                usleep(50000);
            }
        } while ($exit === null);
        return $exit;
    }

    public static function finish(): void
    {
        if (!self::$owner) {
            return;
        }
        self::$owner = false;
        $phases = [];
        $items = [];
        $metadata = [];
        foreach (file(self::$directory . '/events.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $event = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            if ($event['type'] === 'run') {
                $metadata = $event;
                continue;
            }
            if ($event['type'] === 'phase') {
                $phases[] = $event;
                continue;
            }
            $key = ($event['parent'] ?? '') . ':' . $event['id'];
            if ($event['type'] === 'planned') {
                $items[$key] = $event + ['status' => 'not-run'];
            } elseif ($event['type'] === 'started') {
                $items[$key] = array_merge($items[$key] ?? [], $event, ['status' => 'interrupted']);
            } elseif ($event['type'] === 'finished') {
                $items[$key] = array_merge($items[$key] ?? [], $event);
            }
        }
        $endFiles = self::sourceFiles();
        $sourceChanges = [];
        foreach (array_unique([...array_keys($metadata['source_files']), ...array_keys($endFiles)]) as $name) {
            if (($metadata['source_files'][$name] ?? null) !== ($endFiles[$name] ?? null)) {
                $sourceChanges[] = $name;
            }
        }
        $summary = [];
        foreach ($items as $item) {
            $summary[$item['status']] = ($summary[$item['status']] ?? 0) + 1;
        }
        $report = ['metadata' => $metadata, 'finished_at' => gmdate(DATE_ATOM), 'seconds' => (hrtime(true) - self::$started) / 1e9, 'summary' => $summary,
            'end_tree_sha256' => hash('sha256', json_encode($endFiles, JSON_THROW_ON_ERROR)), 'source_changes_during_run' => $sourceChanges,
            'phase_timings' => $phases, 'items' => array_values($items)];
        file_put_contents(self::$directory . '/report.json', json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
        echo 'Results: ' . self::$directory . "/report.json\n";
    }

    private static function initialize(): void
    {
        if (isset(self::$directory)) {
            return;
        }
        self::$started = hrtime(true);
        $inherited = getenv('TINYCAT_TEST_REPORT');
        if (is_string($inherited) && is_dir($inherited)) {
            self::$directory = $inherited;
            return;
        }
        self::$owner = true;
        self::$directory = Workspace::directory('tests/runs') . '/' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(5));
        if (!mkdir(self::$directory, 0700, true)) {
            throw new \RuntimeException('Cannot create test report directory.');
        }
        putenv('TINYCAT_TEST_REPORT=' . self::$directory);
        $root = dirname(__DIR__, 2);
        $inventoryStart = hrtime(true);
        $files = self::sourceFiles();
        $inventorySeconds = (hrtime(true) - $inventoryStart) / 1e9;
        $revision = [];
        exec('git rev-parse HEAD 2>' . (PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'), $revision);
        $node = [];
        exec('node --version', $node);
        $browserCandidates = array_values(array_filter([getenv('TINYCAT_TEST_CHROME'), 'C:/Program Files/Google/Chrome/Application/chrome.exe', 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', '/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser'], static fn (mixed $path): bool => is_string($path) && is_file($path)));
        $playwright = getenv('TINYCAT_TEST_PLAYWRIGHT_MODULE') ?: $root . '/.work/tools/ui-webkit-tools/node_modules/playwright';
        $package = is_file($playwright . '/package.json') ? json_decode((string) file_get_contents($playwright . '/package.json'), true, 512, JSON_THROW_ON_ERROR) : [];
        self::event(['type' => 'run', 'started_at' => gmdate(DATE_ATOM), 'php' => PHP_VERSION, 'node' => $node[0] ?? null, 'os' => PHP_OS_FAMILY,
            'browser_candidates' => $browserCandidates, 'playwright_package' => $package['version'] ?? null,
            'pdo_drivers' => \PDO::getAvailableDrivers(), 'revision' => $revision[0] ?? null,
            'previous_report' => getenv('TINYCAT_TEST_PREVIOUS_REPORT') ?: null,
            'source_hash_algorithm' => 'git-blob-oid', 'inventory_seconds' => $inventorySeconds,
            'tree_sha256' => hash('sha256', json_encode($files, JSON_THROW_ON_ERROR)), 'source_files' => $files]);
        echo 'Measured report: ' . self::$directory . "\n";
        register_shutdown_function(self::finish(...));
    }

    /** @param string|list<string> $command @return array<string, mixed> */
    private static function start(string $id, string $label, string|array $command, bool $isolatedCache, ?int $processes = null): array
    {
        self::initialize();
        $parent = self::parent();
        $start = hrtime(true);
        $log = self::$directory . '/' . hash('sha256', ($parent ?? '') . ':' . $id) . '.log';
        $displayCommand = is_array($command) ? implode(' ', array_map(escapeshellarg(...), $command)) : $command;
        self::event(['type' => 'started', 'id' => $id, 'parent' => $parent, 'command' => $displayCommand, 'started_at' => gmdate(DATE_ATOM), 'process_slots' => $processes]);
        $environment = array_merge(getenv(), ['TINYCAT_TEST_PARENT' => $id, 'TINYCAT_TEST_PROCESS_DEPTH' => (string) (self::depth() + 1)]);
        if ($isolatedCache) {
            unset($environment['TINYCAT_CACHE_DIRECTORY'], $environment['TINYCAT_RUNTIME_ASSET_DIRECTORY']);
        }
        $process = proc_open($command, [0 => STDIN, 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, null, $environment);
        return ['id' => $id, 'label' => $label, 'parent' => $parent, 'start' => $start, 'log' => $log,
            'process' => $process, 'reader' => is_resource($process) ? fopen($log, 'rb') : false, 'processes' => $processes];
    }

    /** @param array<string, mixed> $job */
    private static function poll(array &$job, bool $stream): ?int
    {
        ['id' => $id, 'label' => $label, 'parent' => $parent, 'start' => $start, 'log' => $log, 'process' => $process, 'reader' => $reader] = $job;
        $exit = 1;
        if (is_resource($process)) {
            if ($stream && is_resource($reader)) {
                echo stream_get_contents($reader);
            }
            $status = proc_get_status($process);
            if ($status['running']) {
                return null;
            }
            if (is_resource($reader)) {
                if ($stream) {
                    echo stream_get_contents($reader);
                } fclose($reader);
            }
            $closed = proc_close($process);
            $exit = $status['exitcode'] >= 0 ? $status['exitcode'] : $closed;
        }
        $source = is_file($log) ? (string) file_get_contents($log) : '';
        if (!$stream) {
            echo "\n=== {$label} ===\n" . $source;
        }
        preg_match_all('/^SKIP[^\r\n]*/m', $source, $matches);
        $skip = array_values(array_unique($matches[0]));
        $state = $exit !== 0 ? 'failed' : ($skip !== [] && preg_match('/^(?:PASS|\[OK\])/m', $source) !== 1 ? 'skipped' : 'passed');
        $seconds = (hrtime(true) - $start) / 1e9;
        self::event(['type' => 'finished', 'id' => $id, 'label' => $label, 'parent' => $parent, 'status' => $state,
            'seconds' => $seconds, 'exit_code' => $exit, 'skips' => $skip, 'finished_at' => gmdate(DATE_ATOM), 'log' => basename($log)]);
        printf("MEASURE %s %.3fs %s\n", $state, $seconds, $id);
        return $exit;
    }

    private static function depth(): int
    {
        $depth = getenv('TINYCAT_TEST_PROCESS_DEPTH');
        if ($depth === false) {
            return 0;
        }
        if (preg_match('/^[0-9]+$/D', $depth) !== 1) {
            throw new \InvalidArgumentException('Invalid inherited process depth.');
        }
        return (int) $depth;
    }

    private static function parent(): ?string
    {
        $value = getenv('TINYCAT_TEST_PARENT');
        return is_string($value) && $value !== '' ? $value : null;
    }

    /** Hash only versioned/nonignored source inputs; never walk local data or tool installations.
     * @return array<string, string> */
    private static function sourceFiles(): array
    {
        $root = dirname(__DIR__, 2);
        $listing = self::$directory . '/source-list.raw';
        self::git(['ls-files', '--cached', '--others', '--exclude-standard', '-z'], $listing);
        $paths = [];
        foreach (explode("\0", (string) file_get_contents($listing)) as $name) {
            if (preg_match('~^(?:App|Public|assets|lang|tests|tools|\.github|migrations|modules)/~', $name) !== 1 && !in_array($name, ['index.php', 'scheduled-tasks.php', 'composer.json', 'composer.lock', 'phpstan.neon', '.htaccess', '.gitignore', '.gitattributes', 'README.md', 'LICENSE', 'docs/reference/api.md', 'docs/operations/updates.md', 'docs/operations/module-deployment.md', 'docs/operations/debugging.md', 'docs/contracts/error-handling.md'], true)) {
                continue;
            }
            if (is_file($root . '/' . $name) && !is_link($root . '/' . $name)) {
                $paths[$name] = true;
            }
        }
        ksort($paths);
        $names = array_keys($paths);
        $input = self::$directory . '/source-names.txt';
        $output = self::$directory . '/source-oids.txt';
        file_put_contents($input, implode("\n", $names) . "\n");
        self::git(['hash-object', '--stdin-paths'], $output, $input);
        $hashes = file($output, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        if (count($hashes) !== count($names)) {
            throw new \RuntimeException('Incomplete source fingerprint.');
        }
        foreach ($hashes as $hash) {
            if (preg_match('/^[a-f0-9]{40,64}$/D', $hash) !== 1) {
                throw new \RuntimeException('Invalid source fingerprint.');
            }
        }
        return array_combine($names, $hashes);
    }

    /** @param list<string> $arguments */
    private static function git(array $arguments, string $output, ?string $input = null): void
    {
        $process = proc_open(['git', ...$arguments], [0 => $input !== null ? ['file', $input, 'r'] : ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'],
            1 => ['file', $output, 'w'], 2 => ['file', self::$directory . '/git-inventory.log', 'a']], $pipes, dirname(__DIR__, 2));
        if (!is_resource($process) || proc_close($process) !== 0) {
            throw new \RuntimeException('Cannot fingerprint repository sources.');
        }
    }

    /** @param array<string, mixed> $event */
    private static function event(array $event): void
    {
        if (file_put_contents(self::$directory . '/events.jsonl', json_encode($event, JSON_THROW_ON_ERROR) . "\n", FILE_APPEND | LOCK_EX) === false) {
            throw new \RuntimeException('Cannot write test measurement.');
        }
    }
}
