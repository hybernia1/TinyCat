<?php
declare(strict_types=1);
namespace TinyCat\Support {
    // Let a second process publish after the sweeper reads the old record.
    function file_get_contents(string $path): string|false
    {
        $contents = \file_get_contents($path);
        if ($path === ($GLOBALS['refreshAfterRead'] ?? null)) {
            unset($GLOBALS['refreshAfterRead']);
            $process = proc_open([PHP_BINARY, __FILE__, dirname($path), 'refresh'], [], $pipes);
            if (!is_resource($process) || proc_close($process) !== 0) { throw new \RuntimeException('Concurrent refresh failed.'); }
        }
        return $contents;
    }
}

namespace {
    use TinyCat\Support\{Cache, Config};
    define('TINYCAT', true);
    require dirname(__DIR__, 3) . '/App/Core/Runtime/autoload.php';
    Config::configure(new TinyCat\Core\Runtime\Configuration(['cache' => ['driver' => 'filesystem', 'directory' => $argv[1]]]));
    set_exception_handler(static function (Throwable $error): never { fwrite(STDERR, $error->getMessage() . "\n"); exit(1); });
    if (($argv[2] ?? '') === 'refresh') { exit(Cache::put('overlap', 'fresh') ? 0 : 1); }
    $file = Cache::file(hash('sha256', 'overlap') . '.json');
    Cache::put('overlap', 'old', 1, 0);
    $entry = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    $entry['written_at'] -= 60;
    file_put_contents($file, json_encode($entry, JSON_THROW_ON_ERROR));
    $GLOBALS['refreshAfterRead'] = realpath($file);
    Cache::cleanupExpired(500);
    if (isset($GLOBALS['refreshAfterRead'])) { throw new RuntimeException('The cleanup never inspected the selected file.'); }
    if (Cache::read('overlap') !== 'fresh') { throw new RuntimeException('Cleanup discarded a concurrent refresh.'); }
    echo "PASS concurrent refresh survives expiry cleanup\n";
}
