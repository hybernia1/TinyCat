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
    $manifest = ['format' => 2, 'coreApi' => 3, 'id' => 'fixture.source', 'namespace' => 'Fixture\\Source\\', 'requires' => [], 'providers' => ['services'], 'resources' => new stdClass()];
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
    // Markup is authoring input only. Merge before copying, never over the canonical JSON.
    mkdir($source . '/assets');
    mkdir($source . '/templates/components/fixture', 0700, true);
    $manifest['resources']->components = 'assets/components.json';
    file_put_contents($source . '/module.json', json_encode($manifest, JSON_THROW_ON_ERROR));
    $base = '{"fixture/leaf":{"tag":"span"}}';
    file_put_contents($source . '/assets/components.json', $base);
    $template = $source . '/templates/components/fixture/list.html';
    file_put_contents($template, '<div tc:each="row in rows"><tc:component name="fixture/leaf" tc:context="row"/></div>');
    \TinyCat\Tools\ModuleSources::prepare($root);
    $prepared = $target . '/assets/components.json';
    $merged = file_get_contents($prepared);
    $catalog = json_decode($merged, true, flags: JSON_THROW_ON_ERROR);
    $assert($catalog['fixture/list']['children']['children']['data'] === ['get' => 'row'] && isset($catalog['fixture/leaf'])
        && file_get_contents($source . '/assets/components.json') === $base && !is_file($target . '/templates/components/fixture/list.html'), 'Only the merged catalog is prepared.');
    $secondTemplate = dirname($template) . '/label.html';
    file_put_contents($secondTemplate, '<p>One</p>');
    $count = \TinyCat\Tools\ComponentTemplates::compilations();
    \TinyCat\Tools\ModuleSources::prepare($root);
    \TinyCat\Tools\ModuleSources::prepare($root);
    $assert(\TinyCat\Tools\ComponentTemplates::compilations() === $count + 1, 'Only the new template is compiled, then both are reused.');
    $timestamp = filemtime($secondTemplate);
    file_put_contents($secondTemplate, '<p>Two</p>');
    touch($secondTemplate, $timestamp);
    \TinyCat\Tools\ModuleSources::prepare($root);
    $assert(\TinyCat\Tools\ComponentTemplates::compilations() === $count + 2
        && json_decode(file_get_contents($prepared), true)['fixture/label']['children'] === 'Two', 'Same-size edits with identical timestamps invalidate only their own entry.');
    $cache = glob($root . '/.work/cache/component-templates/*.json')[0];
    $valid = file_get_contents($prepared);
    file_put_contents($cache, '{broken');
    \TinyCat\Tools\ModuleSources::prepare($root);
    $assert(\TinyCat\Tools\ComponentTemplates::compilations() === $count + 4 && file_get_contents($prepared) === $valid, 'Corrupt acceleration data is rebuilt from source.');
    $corrupt = json_decode(file_get_contents($cache), true);
    $corrupt['fixture/label']['json'] = 'null';
    file_put_contents($cache, json_encode($corrupt));
    \TinyCat\Tools\ModuleSources::prepare($root);
    $assert(\TinyCat\Tools\ComponentTemplates::compilations() === $count + 5 && file_get_contents($prepared) === $valid, 'A damaged entry cannot change the prepared catalog.');
    unlink($secondTemplate);
    \TinyCat\Tools\ModuleSources::prepare($root);
    $assert(file_get_contents($prepared) === $merged && !isset(json_decode(file_get_contents($cache), true)['fixture/label']), 'Deleted entries disappear from output and cache.');
    try {
        \TinyCat\Tools\ComponentTemplates::compile("<div>\n  <script/>\n</div>", 'trace.html');
        throw new LogicException('Invalid nested markup was accepted.');
    } catch (RuntimeException $error) {
        $assert(str_contains($error->getMessage(), 'trace.html:2'), 'A validation failure still identifies the nested source line.');
    }
    $markup = '<tc:let name="active" value="item.enabled and item.status != \'hidden\'"/>'
        . '<button bind:class="$active ? \'selected\' : \'muted\'" tc:if="!blocked or admin">'
        . '{{ t:common.save }}</button>';
    $compiled = \TinyCat\Tools\ComponentTemplates::compile($markup, 'example.html');
    $assert($compiled['attrs']['class']['if'] === [['and' => [['get' => 'item.enabled'], ['not' => ['eq' => [['get' => 'item.status'], 'hidden']]]]], 'selected', 'muted']
        && $compiled['when'] === ['or' => [['not' => ['get' => 'blocked']], ['get' => 'admin']]]
        && $compiled['children'] === ['t' => 'common.save'], 'Conditions, classes and local aliases lower to ordinary operations.');
    $assert(\TinyCat\Tools\ComponentTemplates::compile('<span tc:if="null"/>', 'null.html') === ['tag' => 'span', 'when' => null], 'A null condition stays hidden.');
    $core = $root . '/App/Core/Fixture';
    mkdir($core . '/templates/components/fixture', 0700, true);
    mkdir($core . '/assets');
    $export = $core . '/assets/components.json';
    file_put_contents($export, '{}');
    file_put_contents($core . '/templates/components/fixture/choice.html', '<tc:out value="lookup(item, {\'0\': \'first\', \'1\': \'second\'})"/>');
    $generated = \TinyCat\Tools\ComponentTemplates::coreCatalog($export, '{}');
    $assert(json_decode($generated)->{'fixture/choice'}->cases instanceof stdClass, 'Numeric lookup cases remain an object in a generated core catalog.');
    $validate = require __DIR__ . '/../../tools/quality/ui-contracts.php';
    $reject(static fn (): array => $validate([$export]));
    file_put_contents($export, $generated);
    $assert($validate([$export])['components'] === 1, 'A stale core export is rejected and regeneration restores parity.');
    foreach (['<tc:let name="x" value="$x"/><span/>', '<span tc:if="a ? b"/>', '<span tc:if="a == b == c"/>',
        '<tc:icon name="a" bind:name="b"/>', '<tc:out value="lookup(item, {a: 1, a: 2})"/>',
        '<span tc:attrs="attrs" class="extra"/>', '<tc:out value="admin(1)"/>', '<tc:out value="$missing"/>',
        '<script/>', '<a onclick="bad"/>', '<input>bad</input>', '<a href="/" bind:href="url"/>',
        '<div tc:unknown="x"/>', '<div>{{ row..title }}</div>', '<div>{{ call() }}</div>', '<div><b></div>',
        '<!DOCTYPE html><div/>', '<?php echo 1; ?>', '<tc:component name="fixture/leaf" tc:context="row" bind:title="title"/>'] as $bad) {
        file_put_contents($template, $bad);
        $reject(static fn (): array => \TinyCat\Tools\ModuleSources::prepare($root));
        $assert(file_get_contents($prepared) === $merged, 'A failed compilation preserves the prepared catalog.');
    }
    file_put_contents($template, '<span>{{ label }}</span>');
    file_put_contents($source . '/assets/components.json', '{"fixture/list":{"tag":"p"}}');
    $reject(static fn (): array => \TinyCat\Tools\ModuleSources::prepare($root));
    file_put_contents($source . '/assets/components.json', $base);
    \TinyCat\Tools\ModuleSources::prepare($root);
    $assert(json_decode(file_get_contents($prepared), true)['fixture/list']['children'] === ['get' => 'label'], 'A changed template refreshes the catalog.');
    unlink($template);
    \TinyCat\Tools\ModuleSources::prepare($root);
    $assert(file_get_contents($prepared) === $base, 'Retiring the last template restores the original catalog.');
    file_put_contents($root . '/App/distribution.json', '{}');
    $reject(static fn (): array => \TinyCat\Tools\ModuleSources::prepare($root));
    $assert(file_get_contents($root . '/App/distribution.json') === '{}', 'An installed descriptor prevents development staging');
    // Exercise the real authoring CLI in an isolated source checkout, never the live install.
    $toolRoot = $root . '/tooling'; $sourceRoot = dirname(__DIR__, 2);
    mkdir($toolRoot . '/tools/modules', 0700, true); mkdir($toolRoot . '/tools/support', 0700, true); mkdir($toolRoot . '/App', 0700, true);
    foreach (['tools/modules/module.php', 'tools/support/module-sources.php', 'tools/support/workspace.php'] as $file) { copy($sourceRoot . '/' . $file, $toolRoot . '/' . $file); }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sourceRoot . '/App', FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $file) {
        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($sourceRoot) + 1));
        if ($file->isLink() || $relative === 'App/Modules' || str_starts_with($relative, 'App/Modules/')) { continue; }
        $destination = $toolRoot . '/' . $relative;
        if ($file->isDir()) { if (!is_dir($destination)) { mkdir($destination, 0700, true); } }
        else { copy($file->getPathname(), $destination); }
    }
    $runTool = static function (string $command, string $name) use ($toolRoot): array {
        $output = []; $status = 0;
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($toolRoot . '/tools/modules/module.php') . ' ' . escapeshellarg($command) . ' ' . escapeshellarg($name) . ' 2>&1', $output, $status);
        return [$status, implode("\n", $output)];
    };
    [$status, $output] = $runTool('create', 'Notes');
    $assert($status === 0, 'The minimal module skeleton is created: ' . $output);
    $manifestBytes = file_get_contents($toolRoot . '/modules/Notes/module.json');
    $assert(!is_dir($toolRoot . '/modules/Notes/assets') && !is_file($toolRoot . '/App/Modules/Notes/module.json'), 'Creation adds only metadata and PHP, without empty assets or activation');
    [$status] = $runTool('create', 'Notes');
    $assert($status !== 0 && file_get_contents($toolRoot . '/modules/Notes/module.json') === $manifestBytes, 'Creation never overwrites an existing module');
    [$status] = $runTool('create', '../Escape');
    $assert($status !== 0 && !is_dir($toolRoot . '/Escape'), 'Unsafe module names are rejected');
    [$status, $output] = $runTool('check', 'Notes');
    $assert($status === 0 && str_contains($output, 'PASS example.notes'), 'A generated module passes the core registration and resource validators: ' . $output);
    $assert(!is_file($toolRoot . '/config.php') && !is_dir($toolRoot . '/storage'), 'Authoring validation needs no installation configuration or runtime storage');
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
