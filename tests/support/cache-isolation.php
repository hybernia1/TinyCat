<?php
declare(strict_types=1);

require_once __DIR__ . '/../../tools/support/workspace.php';
require_once __DIR__ . '/../../tools/support/module-sources.php';
\TinyCat\Tools\ModuleSources::prepare(dirname(__DIR__, 2));

// Test failures must remain visible even when a fixture boots production debug=off.
if (PHP_SAPI === 'cli') {
    set_exception_handler(static function (Throwable $error): never {
        fwrite(STDERR, (string) $error . PHP_EOL);
        exit(1);
    });
}

// Child HTTP servers inherit this directory. Never share a fixture cache with
// the developer's running app, even when a fixture replaces raw configuration.
if (getenv('TINYCAT_CACHE_DIRECTORY') === false || getenv('TINYCAT_CACHE_DIRECTORY') === '') {
    $testCache = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tinycat-test-cache-' . bin2hex(random_bytes(12));
    if (!mkdir($testCache, 0700, true)) {
        throw new RuntimeException('Unable to create the isolated test cache.');
    }
    putenv('TINYCAT_CACHE_DIRECTORY=' . $testCache);
    register_shutdown_function(static function () use ($testCache): void {
        if (!is_dir($testCache)) { return; }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($testCache, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
            if ($entry->isDir()) { rmdir($entry->getPathname()); }
            else { unlink($entry->getPathname()); }
        }
        rmdir($testCache);
    });
}

// Public assets need their own explicit override after separation from private cache.
putenv('TINYCAT_RUNTIME_ASSET_DIRECTORY=' . getenv('TINYCAT_CACHE_DIRECTORY'));
