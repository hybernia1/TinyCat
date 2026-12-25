<?php
declare(strict_types=1);

/** Run a destructive fixture only in a private application tree. */
function tinycat_run_isolated_app(string $script, string $name): never
{
    $root = sys_get_temp_dir() . '/tinycat-' . $name . '-' . bin2hex(random_bytes(10));
    if (!mkdir($root, 0700)) { throw new RuntimeException('Cannot create isolated root.'); }
    $source = dirname(__DIR__, 2) . '/App';
    try {
        mkdir($root . '/App', 0700);
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $entry) {
            $target = $root . '/App/' . substr($entry->getPathname(), strlen($source) + 1);
            if ($entry->isDir()) { mkdir($target, 0700, true); } else { copy($entry->getPathname(), $target); }
        }
        passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' --isolated ' . escapeshellarg($root), $exitCode);
    } finally {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
            if ($entry->isLink() || $entry->isFile()) { unlink($entry->getPathname()); } else { rmdir($entry->getPathname()); }
        }
        rmdir($root);
    }
    exit($exitCode);
}
