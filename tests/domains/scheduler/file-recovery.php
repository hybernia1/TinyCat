<?php
declare(strict_types=1);

require_once __DIR__ . '/../../support/mysql.php';
require_once __DIR__ . '/../../support/cache-isolation.php';
require_once __DIR__ . '/../../support/http-client-double.php';
$source = dirname(__DIR__, 3); $root = TinyCat\Tools\Workspace::directory('tests/file-recovery-' . bin2hex(random_bytes(6)));
$copy = static function (string $from, string $to) use (&$copy): void { if (is_file($from)) { copy($from, $to); return; } if (!is_dir($to)) { mkdir($to, 0700, true); } foreach (scandir($from) ?: [] as $entry) { if ($entry !== '.' && $entry !== '..') { $copy($from . '/' . $entry, $to . '/' . $entry); } } };
$copy($source . '/App', $root . '/App'); mkdir($root . '/App/Modules/FileFixture/src', 0700, true); copy($source . '/tests/fixtures/files/Module.php', $root . '/App/Modules/FileFixture/src/Module.php');
$manifest = ['format' => 2, 'coreApi' => 3, 'id' => 'fixture.files', 'httpNamespace' => 'fixture-files', 'namespace' => 'TinyCat\\Fixture\\Files\\', 'requires' => [], 'providers' => ['services', 'routes', 'contributions'], 'resources' => new stdClass(), 'distribution' => ['product' => 'fixture.files', 'legacy' => false, 'required' => [], 'artifact' => 'fixture']];
file_put_contents($root . '/App/Modules/FileFixture/module.json', json_encode($manifest, JSON_THROW_ON_ERROR));
define('TINYCAT', true); require $root . '/App/Core/Runtime/autoload.php';
use TinyCat\Core\Modules\{Loader, Distribution, Deployment, Resources};
use TinyCat\Core\Tasks\Cleanup\Task as Cleanup;
use TinyCat\Core\Ui\Branding;
use TinyCat\Database\Connection;
TinyCat\Support\Config::configure(new \TinyCat\Core\Runtime\Configuration(['datetime' => ['timezone' => 'UTC']]));
$checks = 0; $assert = static function (bool $ok, string $message) use (&$checks): void { $checks++; if (!$ok) { throw new RuntimeException($message); } };
$db = \tinycat_test_database(); Connection::set($db);
\TinyCat\Database\ModuleSchemas::synchronize($db, ['tinycat.accounts' => \TinyCat\Core\Identity\ServiceProvider::schemas()['tinycat.accounts']]); \TinyCat\Database\ModuleSchemas::synchronize($db, ['tinycat.settings' => \TinyCat\Core\Settings\ServiceProvider::schemas()['tinycat.settings']]);
$selection = ['fixture.files' => 'App/Modules/FileFixture/module.json', 'tinycat.social' => 'App/Modules/Social/module.json'];
$all = Loader::fromSelection($root, $selection); Resources::configure($all->catalog);
$plan = Distribution::describe($root, 'fixture.files', $selection, []); file_put_contents($root . '/App/distribution.json', json_encode($plan, JSON_THROW_ON_ERROR));
$activate = static function (array $active, array $installed) use ($root, $plan, $selection): void {
    Deployment::write($root, $plan, $active, $installed, TinyCat\Support\Version::CURRENT);
    $loader = Loader::fromSelection($root, array_intersect_key($selection, array_fill_keys($active, true))); Resources::configure($loader->catalog); Resources::configureRegistries($loader->registries());
};
$activate([], ['fixture.files', 'tinycat.social']);
\TinyCat\Database\ModuleSchemas::synchronize($db, ['tinycat.publishing' => \TinyCat\Social\Module::schemas()['tinycat.publishing']]);
$db->exec('CREATE TABLE fixture_files(path TEXT)'); $db->exec("INSERT INTO fixture_files VALUES ('retained.bin')");
TinyCat\Core\Files\References::withOwners(static function () use ($assert, $db): void {
    $owners = TinyCat\Core\Files\References::owners();
    TinyCat\Core\Files\References::withOwners(static function () use ($assert, $owners): void {
        $assert(TinyCat\Core\Files\References::owners() === $owners, 'Nested operations share the verified owner inventory');
    });
    $assert(TinyCat\Core\Files\References::retained('fixture.files', ['retained.bin', 'new.bin']) === ['retained.bin'], 'Inventory scope reads current references');
    $db->exec("INSERT INTO fixture_files VALUES ('new.bin')");
    $assert(TinyCat\Core\Files\References::retained('fixture.files', ['new.bin']) === ['new.bin'], 'Inventory reuse never caches database references');
    $db->exec("DELETE FROM fixture_files WHERE path = 'new.bin'");
});
try { TinyCat\Core\Files\References::withOwners(static function (): void { throw new RuntimeException('scope failure'); }); }
catch (RuntimeException) {}
$assert((new ReflectionProperty(TinyCat\Core\Files\References::class, 'operationOwners'))->getValue() === null, 'Failed operations release the inventory');
mkdir($root . '/uploads/fixture', 0700, true);
foreach (['retained.bin', 'orphan.bin', 'fresh.bin'] as $name) { file_put_contents($root . '/uploads/fixture/' . $name, $name); if ($name !== 'fresh.bin') { touch($root . '/uploads/fixture/' . $name, time() - 7200); } }
$ids = Cleanup::taskIds();
$assert(in_array('fixture_file_orphans', $ids, true) && !in_array('fixture_active_only', $ids, true), 'Installed inactive owners contribute only opted-in file recovery');
Cleanup::runTask('fixture_file_orphans', 500); Cleanup::runTask('fixture_file_orphans', 500);
$assert(is_file($root . '/uploads/fixture/retained.bin') && is_file($root . '/uploads/fixture/fresh.bin') && !is_file($root . '/uploads/fixture/orphan.bin'), 'Repeated inactive recovery protects references and active preparation');
$activate(['fixture.files'], ['fixture.files', 'tinycat.social']);
$ids = Cleanup::taskIds(); $assert(count(array_filter($ids, static fn (string $id): bool => $id === 'fixture_file_orphans')) === 1 && in_array('fixture_active_only', $ids, true), 'Active contributions are deduplicated and keep default tasks');
$activate([], ['tinycat.social']); $assert(!in_array('fixture_file_orphans', Cleanup::taskIds(), true), 'Uninstalled sources do not execute even while their folder remains');
$activate([], ['fixture.files', 'tinycat.social']);
file_put_contents($root . '/uploads/fixture/protected.bin', 'do not lose'); touch($root . '/uploads/fixture/protected.bin', time() - 7200);
$provider = $root . '/App/Modules/FileFixture/src/Module.php'; rename($provider, $provider . '.missing');
$rejected = false;
try { Cleanup::runTask('fixture_file_orphans', 500); }
catch (Throwable) { $rejected = true; }
$assert($rejected && is_file($root . '/uploads/fixture/protected.bin'), 'Even a previously loaded missing provider stops before unlink');
rename($provider . '.missing', $provider);
$manifestPath = $root . '/App/Modules/FileFixture/module.json'; rename($manifestPath, $manifestPath . '.missing');
$rejected = false;
try { Cleanup::runTask('orphan_status_image_files', 500); }
catch (Throwable) { $rejected = true; }
$assert($rejected && is_file($root . '/uploads/fixture/protected.bin'), 'An incomplete owner map never partially deletes');
rename($manifestPath . '.missing', $manifestPath);
// Real Social orphan recovery remains available with Social inactive.
mkdir($root . '/uploads/status-images/2026/11', 0700, true);
$retained = '2026/11/' . str_repeat('a', 32) . '.webp'; $orphan = '2026/11/' . str_repeat('b', 32) . '.webp';
$db->exec("INSERT INTO users (id, username) VALUES (1, 'retained')");
$id = TinyCat\Core\Modules\ModuleAutoload::withCatalog($all->catalog, static fn (): int => TinyCat\Social\Posts\PostCreation::create(1, TinyCat\Social\Posts\PostCreation::fromText('Retained'), [], ['path' => $retained, 'width' => 1, 'height' => 1, 'bytes' => 1]));
foreach ([$retained, $orphan] as $path) { file_put_contents($root . '/uploads/status-images/' . $path, 'image'); touch($root . '/uploads/status-images/' . $path, time() - 7200); }
file_put_contents($root . '/uploads/status-images/2026/11/.image-abandoned', 'abandoned preparation');
touch($root . '/uploads/status-images/2026/11/.image-abandoned', time() - 172801);
file_put_contents($root . '/uploads/status-images/2026/11/.image-active', 'active preparation');
Cleanup::runTask('orphan_status_image_files', 500);
$assert(is_file($root . '/uploads/status-images/' . $retained) && !is_file($root . '/uploads/status-images/' . $orphan), 'Inactive Social still protects its current data while recovering abandoned files');
$assert(!is_file($root . '/uploads/status-images/2026/11/.image-abandoned') && is_file($root . '/uploads/status-images/2026/11/.image-active'), 'Inactive owner recovery also removes aged preparations while preserving active ones');
// Branding orphan sets include variants left by an interrupted preparation.
$directory = $root . '/uploads/site/2026/11'; mkdir($directory, 0700, true);
$set = static function (string $stem, bool $fresh = false) use ($directory): void { foreach (['.webp', '-32.png', '-apple-touch.png', '-192.png', '-512.png', '-maskable-512.png'] as $suffix) { file_put_contents($directory . '/' . $stem . $suffix, 'raster'); if (!$fresh) { touch($directory . '/' . $stem . $suffix, time() - 7200); } } };
$set('retained'); $set('retained-maskable'); $set('orphan'); $set('fresh', true); $set('partial'); unlink($directory . '/partial.webp');
TinyCat\Core\Settings\Store::setSetting('site.favicon_path', '2026/11/retained.webp');
TinyCat\Core\Settings\Store::setSetting('site.logo_path', '2026/11/retained-maskable.webp');
Branding::cleanupOrphans(500); Branding::cleanupOrphans(500);
$assert(is_file($directory . '/retained.webp') && is_file($directory . '/retained-512.png') && is_file($directory . '/retained-maskable-512.png') && is_file($directory . '/retained-maskable-maskable-512.png') && is_file($directory . '/fresh.webp'), 'Branding scan preserves complete referenced sets and active preparation');
$assert(!is_file($directory . '/orphan.webp') && !is_file($directory . '/orphan-32.png') && !is_file($directory . '/partial-512.png') && !is_file($directory . '/partial-maskable-512.png'), 'Branding scan recovers whole orphan and incomplete sets');
$set('bounded');
for ($attempt = 0; $attempt < 60; $attempt++) {
    $batch = Branding::cleanupOrphans(1);
    $assert($batch['changed'] <= 1, 'Branding recovery honors even a one-file batch while deleting variants');
    if (!is_file($directory . '/bounded-maskable-512.png') && !is_file($directory . '/bounded.webp') && !$batch['has_more']) { break; }
}
$assert(!is_file($directory . '/bounded.webp') && !is_file($directory . '/bounded-maskable-512.png'), 'Small checkpointed batches eventually recover the complete orphan set');
$assert(($GLOBALS['fixture_regular_runs'] ?? 0) === 0, 'Loading inactive definitions never executes regular maintenance callbacks');
// Valid raster paths must not escape into a sibling with the same directory prefix.
$base = $root . '/uploads/images'; mkdir($base, 0700, true);
$sibling = $base . '-outside'; mkdir($sibling . '/11', 0700, true);
$relative = '2027/11/' . str_repeat('c', 32) . '.webp';
$outside = $sibling . '/11/' . str_repeat('c', 32) . '.webp'; file_put_contents($outside, 'protected');
if (@symlink($sibling, $base . '/2027')) {
    try {
        (new TinyCat\Core\Files\FileStorage('uploads/images', '/uploads/images', 'raster-images:uploads/images', 'webp'))->delete($relative);
        $assert(is_file($outside), 'Raster deletion rejects a symlink into a sibling prefix');
    } finally { unlink($base . '/2027'); }
} else { echo "SKIP raster sibling-prefix regression: directory symlinks unavailable.\n"; }
mkdir($base . '/2027/11', 0700, true); file_put_contents($base . '/' . $relative, 'orphan');
(new TinyCat\Core\Files\FileStorage('uploads/images', '/uploads/images', 'raster-images:uploads/images', 'webp'))->delete($relative);
$assert(!is_file($base . '/' . $relative), 'Raster deletion still removes an unreferenced file inside its base');

$rasterFiles = new TinyCat\Core\Files\FileStorage('uploads/images', '/uploads/images', 'raster-images:uploads/images', 'webp');
$raster = new TinyCat\Core\Files\RasterStorage($rasterFiles, new TinyCat\Core\Files\ImagePolicy(
    true, 10_485_760, 8192, 16_777_216, ['image/jpeg', 'image/png', 'image/webp'], 800, 102400,
    [82, 76, 70, 64, 58, 52, 46, 40], static fn (string $url): bool => !str_ends_with($url, '/denied'),
));
$remote = 'https://93.184.216.34/raster';
$beforeTemporary = glob(sys_get_temp_dir() . '/tinycat-image-*') ?: [];
$beforeDownload = glob(sys_get_temp_dir() . '/.download-*') ?: [];
$GLOBALS['sourceImageFixtures'][$remote] = 'invalid image';
if (extension_loaded('gd') && function_exists('imagewebp')) {
    try { $raster->fromRemote($remote); $assert(false, 'Malformed remote images must fail'); }
    catch (TinyCat\Core\Files\InvalidFile) {}
    $canvas = imagecreatetruecolor(4, 3); ob_start(); imagepng($canvas); $GLOBALS['sourceImageFixtures'][$remote] = ob_get_clean(); imagedestroy($canvas);
    $image = $raster->fromRemote($remote);
    $assert($image['width'] === 4 && $image['height'] === 3 && is_file($base . '/' . $image['path']), 'Streamed remote raster passes normal validation and WebP publication');
    $rasterFiles->delete($image['path']);
} else { echo "SKIP remote raster validation and WebP conversion: GD/WebP unavailable.\n"; }
$GLOBALS['sourceImageHeaders'] = ['HTTP/1.1 302 Found', 'Location: /denied'];
$denied = false;
try { $raster->fromRemote($remote); }
catch (RuntimeException) { $denied = true; }
$assert($denied && !in_array('https://93.184.216.34/denied', $GLOBALS['sourceImageRequests'], true), 'Remote policy checks redirect destinations before transfer');
unset($GLOBALS['sourceImageHeaders']);
$GLOBALS['sourceImageFixtures'][$remote] = str_repeat('x', 10_485_761);
$oversized = false;
try { $raster->fromRemote($remote); }
catch (RuntimeException $exception) { $oversized = !$exception instanceof TinyCat\Core\Files\InvalidFile; }
$assert($oversized, 'Transfer limit rejects oversized input before decoding');
$assert(array_diff(glob(sys_get_temp_dir() . '/tinycat-image-*') ?: [], $beforeTemporary) === [], 'Remote success and failures clean raster temporary files');
$assert(array_diff(glob(sys_get_temp_dir() . '/.download-*') ?: [], $beforeDownload) === [], 'Remote success and failures clean download temporary files');

// Document capability stores opaque private bytes without inventing a media domain.
$documents = new TinyCat\Core\Files\FileStorage('storage/documents', '', 'fixture.files', 'bin');
$documentStore = new TinyCat\Core\Files\DocumentStorage($documents, 4096, ['application/pdf']);
$documentSource = $root . '/input.pdf'; $pdf = "%PDF-1.4\nopaque fixture\n%%EOF\n"; file_put_contents($documentSource, $pdf);
$document = $documentStore->storeFile($documentSource, strlen($pdf));
$documentPath = $root . '/storage/documents/' . $document['path'];
$assert(file_get_contents($documentPath) === $pdf && $document['mime'] === 'application/pdf' && $documents->url($document['path']) === '', 'Private documents preserve bytes without rendering or a public URL');
$db->prepare('INSERT INTO fixture_files(path) VALUES (?)')->execute([$document['path']]);
$documents->delete($document['path']);
$assert(is_file($documentPath), 'Installed inactive document owner prevents deletion');
$db->prepare('DELETE FROM fixture_files WHERE path = ?')->execute([$document['path']]);
$documents->delete($document['path']);
$assert(!is_file($documentPath), 'Released document reference permits deletion');
foreach ([strlen($pdf) + 1, 0, 4097] as $size) {
    try { $documentStore->storeFile($documentSource, $size); $assert(false, 'Invalid document length was accepted'); }
    catch (TinyCat\Core\Files\InvalidFile) {}
}
file_put_contents($documentSource, '<?php echo "untrusted";');
try { $documentStore->storeFile($documentSource, (int) filesize($documentSource)); $assert(false, 'Executable MIME was accepted as PDF'); }
catch (TinyCat\Core\Files\InvalidFile) {}
try { $documentStore->upload(['error' => UPLOAD_ERR_CANT_WRITE]); $assert(false, 'Server upload failure was accepted'); }
catch (RuntimeException $error) { $assert(!$error instanceof TinyCat\Core\Files\InvalidFile, 'Operational document failures remain distinct from invalid input'); }
try { $documentStore->upload(['error' => UPLOAD_ERR_OK, 'tmp_name' => $documentSource]); $assert(false, 'Untrusted local path was accepted as HTTP upload'); }
catch (TinyCat\Core\Files\InvalidFile) {}
try { new TinyCat\Core\Files\DocumentStorage($rasterFiles, 4096, ['application/pdf']); $assert(false, 'Public document storage was accepted'); }
catch (InvalidArgumentException) {}
$failedTarget = '';
try {
    $documents->publish(static function (string $target) use (&$failedTarget): void { $failedTarget = $target; file_put_contents($target, 'partial'); throw new RuntimeException('injected writer failure'); });
    $assert(false, 'Writer failure was swallowed');
} catch (RuntimeException $error) { $assert($error->getMessage() === 'injected writer failure' && !is_file($failedTarget), 'Publication failure preserves the cause and removes only its preparation'); }
file_put_contents($documentSource, str_repeat('x', 4097));
try { $documentStore->storeFile($documentSource, 4097); $assert(false, 'Oversized actual document was accepted'); }
catch (TinyCat\Core\Files\InvalidFile) {}
try { $documentStore->storeFile($root . '/missing-document', 12); $assert(false, 'Missing input was accepted'); }
catch (RuntimeException $error) { $assert(!$error instanceof TinyCat\Core\Files\InvalidFile, 'Missing trusted source is an operational failure'); }
$assert((glob(dirname($failedTarget) . '/.file-*') ?: []) === [] && (glob(dirname($failedTarget) . '/.tinycat-write-*') ?: []) === [], 'File publication leaves no reservation or copy preparations');
$assert($documents->url('../escape') === '', 'Invalid file identities cannot produce a URL');

echo "PASS installed inactive file owners and branding recovery ($checks checks); workspace: $root\n";
