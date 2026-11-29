<?php
declare(strict_types=1);

require_once __DIR__ . '/../support/cache-isolation.php';
require_once __DIR__ . '/../../tools/support/module-sources.php';
$temporary = \TinyCat\Tools\Workspace::directory('tests/tmp');
$root = $temporary . '/module-sources-' . bin2hex(random_bytes(8));
$checks = 0;
$assert = static function (bool $condition, string $message) use (&$checks): void { $checks++; if (!$condition) { throw new RuntimeException($message); } };
$reject = static function (callable $action) use ($assert): void {
    try { $action(); }
    catch (RuntimeException|InvalidArgumentException) { $assert(true, 'Unsafe source preparation is rejected'); return; }
    $assert(false, 'Unsafe source preparation unexpectedly succeeded');
};
try {
    mkdir($root . '/modules/Fixture/src', 0700, true);
    mkdir($root . '/App/Modules', 0700, true);
    $source = $root . '/modules/Fixture'; $target = $root . '/App/Modules/Fixture';
    $manifest = ['format' => 1, 'coreApi' => 1, 'id' => 'fixture.source', 'namespace' => 'Fixture\\Source\\', 'requires' => [], 'providers' => (object) ['services' => 'Fixture\\Source\\Module'], 'resources' => new stdClass()];
    file_put_contents($source . '/module.json', json_encode($manifest, JSON_THROW_ON_ERROR));
    $bytes = '<?php throw new RuntimeException("Source PHP must not execute during preparation");';
    file_put_contents($source . '/src/Module.php', $bytes);
    file_put_contents($source . '/old.txt', 'owned old source');
    $selection = \TinyCat\Tools\ModuleSources::prepare($root);
    $assert($selection === ['fixture.source' => 'App/Modules/Fixture/module.json'], 'Preparation maps canonical metadata to the existing runtime inventory');
    $assert(file_get_contents($target . '/src/Module.php') === $bytes, 'Source preparation preserves every PHP byte without executing it');
    $assert(!defined('TINYCAT'), 'Preparation does not boot or define the runtime');
    touch($target . '/src/Module.php', 1234567890);
    \TinyCat\Tools\ModuleSources::prepare($root); clearstatcache();
    $assert(filemtime($target . '/src/Module.php') === 1234567890, 'Unchanged preparation does not rewrite files');
    file_put_contents($source . '/src/Module.php', $bytes . "\n// canonical edit\n");
    \TinyCat\Tools\ModuleSources::prepare($root);
    $assert(file_get_contents($target . '/src/Module.php') === file_get_contents($source . '/src/Module.php'), 'Canonical changes refresh their owned development copy');
    unlink($source . '/old.txt');
    \TinyCat\Tools\ModuleSources::prepare($root);
    $assert(!is_file($target . '/old.txt'), 'Only previously owned retired source files are removed');
    $before = file_get_contents($target . '/src/Module.php');
    file_put_contents($target . '/custom.txt', 'unowned local file');
    file_put_contents($source . '/src/Module.php', $before . "// next canonical edit\n");
    $reject(static fn (): array => \TinyCat\Tools\ModuleSources::prepare($root));
    $assert(file_get_contents($target . '/custom.txt') === 'unowned local file' && file_get_contents($target . '/src/Module.php') === $before, 'An unknown local file rejects the entire preparation before overwriting anything');
    unlink($target . '/custom.txt');
    \TinyCat\Tools\ModuleSources::prepare($root);
    file_put_contents($target . '/src/Module.php', 'independent local edit');
    $reject(static fn (): array => \TinyCat\Tools\ModuleSources::prepare($root));
    $assert(file_get_contents($target . '/src/Module.php') === 'independent local edit', 'An independent development edit is preserved');
    copy($source . '/src/Module.php', $target . '/src/Module.php');
    file_put_contents($root . '/App/distribution.json', '{}');
    $reject(static fn (): array => \TinyCat\Tools\ModuleSources::prepare($root));
    $assert(file_get_contents($root . '/App/distribution.json') === '{}', 'An installed descriptor prevents development staging');
    echo "PASS canonical module source preparation, runtime paths, no PHP execution, idempotence and ownership guards ({$checks} checks)\n";
} finally {
    $resolved = realpath($root); $base = realpath($temporary);
    if ($resolved !== false && $base !== false && str_starts_with($resolved, $base . DIRECTORY_SEPARATOR . 'module-sources-')) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($resolved, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($resolved);
    }
}
