<?php
declare(strict_types=1);

define('TINYCAT', true);
$root = dirname(__DIR__, 2);
require $root . '/App/Core/Runtime/autoload.php';
use TinyCat\Support\AssetGraph;
use TinyCat\Support\ClientAssets;

$name = 'build-snapshot-' . bin2hex(random_bytes(8));
$directory = $root . '/App/Modules/' . $name;
mkdir($directory, 0700, true);
$path = 'App/Modules/' . $name . '/probe.js';
$checks = 0;
$assert = static function (bool $ok, string $message) use (&$checks): void { $checks++; if (!$ok) { throw new RuntimeException($message); } };
$dictionary = \TinyCat\Support\Localization::catalog('en') + ['snapshot.first' => 'First', 'snapshot.second' => 'Second'];
$manifest = [['routes' => ['/snapshot-probe'], 'entries' => [], 'components' => ['probe/snapshot'], 'styles' => [], 'translations' => ['snapshot.first']]];
try {
    file_put_contents($directory . '/probe.js', 'first');
    file_put_contents($directory . '/module.json', json_encode($manifest, JSON_THROW_ON_ERROR));
    file_put_contents($directory . '/components.json', json_encode(['probe/snapshot' => ['tag' => 'span', 'children' => ['first']]], JSON_THROW_ON_ERROR));
    $plan = \TinyCat\Core\Modules\Distribution::describe($root, 'tinycat.social', require $root . '/App/modules.php');
    $assert(!\TinyCat\Core\Modules\Distribution::includes($path, $plan), 'Unregistered asset probes cannot enter a signed package');
    $assert(!\TinyCat\Core\Modules\Distribution::includes('App/Themes/local/layouts/public.php', $plan), 'Retired local layouts cannot enter a signed package');
    $assert(\TinyCat\Core\Modules\Distribution::includes('App/Core/Ui/assets/admin/index.js', $plan), 'Explicit core-owned administration assets remain distributable');
    $catalog = new \TinyCat\Core\Modules\Catalog([
        ...\TinyCat\Core\Modules\Resources::catalog()->definitions(),
        \TinyCat\Core\Modules\Definition::fromMetadata((object) [
            'format' => 1, 'coreApi' => 1, 'id' => 'fixture.snapshot', 'namespace' => 'Fixture\\Snapshot\\',
            'resources' => (object) ['assets' => 'App/Modules/' . $name . '/module.json', 'components' => 'App/Modules/' . $name . '/components.json'],
        ], $root),
    ]);
    $withBuild = static fn (callable $action): mixed => \TinyCat\Core\Modules\Resources::withCatalog($catalog, static fn (): mixed => ClientAssets::withBuildCache($action));
    \TinyCat\Core\Modules\Resources::withCatalog($catalog, static function () use ($path, $directory, $assert, $withBuild, $manifest, $dictionary): void {
    AssetGraph::withSnapshot(static function () use ($path, $directory, $assert): void {
        $assert(AssetGraph::read($path) === 'first', 'Build starts with current source.');
        file_put_contents($directory . '/probe.js', 'second');
        $assert(AssetGraph::read($path) === 'first', 'A build uses one source snapshot.');
        AssetGraph::withSnapshot(static function () use ($path, $assert): void { $assert(AssetGraph::read($path) === 'second', 'Nested snapshot has independent contents.'); });
        $assert(AssetGraph::read($path) === 'first', 'Nested build restores the parent snapshot.');
    });
    $assert(AssetGraph::read($path) === 'second', 'Outside a build reads remain live.');
    try {
        AssetGraph::withSnapshot(static function () use ($path, $directory): void { AssetGraph::read($path); file_put_contents($directory . '/probe.js', 'third'); throw new RuntimeException('probe'); });
    } catch (RuntimeException $error) { $assert($error->getMessage() === 'probe', 'Build exceptions propagate.'); }
    $assert(AssetGraph::read($path) === 'third', 'A failed build releases cached source.');
    $withBuild(static function () use ($directory, $manifest, $dictionary, $assert): void {
        $assert(ClientAssets::definitions('/snapshot-probe')['probe/snapshot']['children'][0] === 'first', 'Build reads component sources.');
        ClientAssets::catalog('/snapshot-probe', 'en', $dictionary);
        $manifest[0]['translations'] = ['snapshot.second'];
        file_put_contents($directory . '/module.json', json_encode($manifest, JSON_THROW_ON_ERROR));
        file_put_contents($directory . '/components.json', json_encode(['probe/snapshot' => ['tag' => 'span', 'children' => ['second']]], JSON_THROW_ON_ERROR));
        $assert(ClientAssets::definitions('/snapshot-probe')['probe/snapshot']['children'][0] === 'first', 'Build keeps its selected component snapshot.');
    });
    $withBuild(static function () use ($assert, $dictionary): void {
        $assert(ClientAssets::definitions('/snapshot-probe')['probe/snapshot']['children'][0] === 'second', 'Next build refreshes component templates.');
        $catalog = ClientAssets::catalog('/snapshot-probe', 'en', $dictionary);
        $assert(isset($catalog['snapshot.second']) && !isset($catalog['snapshot.first']), 'Next build refreshes manifest and catalog keys.');
        try { ClientAssets::catalog('/snapshot-probe', 'en', []); throw new LogicException('Missing translation accepted.'); }
        catch (RuntimeException $error) { $assert(str_contains($error->getMessage(), 'Missing client translation'), 'Cached key selection still validates each dictionary.'); }
    });
    });
} finally {
    foreach (['probe.js', 'module.json', 'components.json'] as $file) { if (is_file($directory . '/' . $file)) { unlink($directory . '/' . $file); } }
    rmdir($directory);
}
$temporary = sys_get_temp_dir() . '/tinycat-build-output-' . bin2hex(random_bytes(8));
mkdir($temporary, 0700);
$normalize = require $root . '/tools/release/zip-timestamps.php';
$publish = require $root . '/tools/release/publish-artifact.php';
try {
    foreach (['zip', 'phar'] as $backend) {
        if ($backend === 'zip' && !class_exists('ZipArchive')) { continue; }
        $archivePath = $temporary . '/' . $backend . '.zip';
        if ($backend === 'zip') {
            $archive = new ZipArchive(); $archive->open($archivePath, ZipArchive::CREATE);
            $archive->addFromString('a.txt', 'alpha'); $archive->addFromString('b.txt', 'beta'); $archive->close();
        } else {
            $archive = new PharData($archivePath, 0, null, Phar::ZIP);
            $archive->addFromString('a.txt', 'alpha'); $archive->addFromString('b.txt', 'beta'); unset($archive);
        }
        $normalize($archivePath, 315532800);
        $data = (string) file_get_contents($archivePath);
        foreach (["PK\x03\x04" => 10, "PK\x01\x02" => 12] as $magic => $offset) {
            $position = 0; $entries = 0;
            while (($position = strpos($data, $magic, $position)) !== false) {
                $assert(substr($data, $position + $offset, 4) === pack('vv', 0, 33), 'ZIP epoch agrees in both headers: ' . $backend);
                $position += 4; $entries++;
            }
            $assert($entries === 2, 'Both entries retain complete headers: ' . $backend);
        }
        $read = new PharData($archivePath);
        $assert($read['a.txt']->getContent() === 'alpha' && $read['b.txt']->getContent() === 'beta', 'Timestamp normalization preserves contents: ' . $backend);
        unset($read);
    }
    file_put_contents($temporary . '/old.txt', 'previous');
    try { $publish($temporary, ['old.txt' => $temporary . '/missing']); throw new LogicException('Incomplete release accepted.'); }
    catch (RuntimeException) { $assert(file_get_contents($temporary . '/old.txt') === 'previous', 'Incomplete preparation preserves the published artifact.'); }
    file_put_contents($temporary . '/new.txt', 'replacement');
    $publish($temporary, ['old.txt' => $temporary . '/new.txt']);
    $assert(file_get_contents($temporary . '/old.txt') === 'replacement', 'Complete prepared output replaces the previous artifact.');
} finally {
    foreach (glob($temporary . '/*') ?: [] as $file) { unlink($file); }
    if (is_file($temporary . '/.build.lock')) { unlink($temporary . '/.build.lock'); }
    rmdir($temporary);
}
echo "PASS build snapshot/invalidation, ZIP backends and prepared publication ({$checks} checks)\n";

$compile = require $root . '/tools/assets/compile-assets.php';
$files = $compile();
$assetManifest = json_decode($files['assets/build/manifest.json'], true, flags: JSON_THROW_ON_ERROR);
$translationManifest = $assetManifest['translations'];
$assert(array_key_exists('server_components_packages', $translationManifest), 'Translation build declares its package registry identity.');
$assert($translationManifest['server_components_packages'] === $assetManifest['server_components_packages'], 'All compiled readers share the same deployment identity.');
$assert(\TinyCat\Core\Modules\DeploymentIdentity::matchesSelection($translationManifest), 'Fresh compiled catalogs match the current installation.');
echo "PASS compiled asset and translation deployment identity\n";
