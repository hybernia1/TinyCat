<?php
declare(strict_types=1);

require_once __DIR__ . '/../support/mysql.php';

// Run against a copied application: the real installation and its modules are untouched.
if (($argv[1] ?? '') !== '--isolated') {
    require_once __DIR__ . '/../../tools/support/workspace.php';
    $source = dirname(__DIR__, 2);
    $fixture = \TinyCat\Tools\Workspace::directory('tests/tmp') . '/module-availability-' . bin2hex(random_bytes(6));
    $copy = static function (string $from, string $to) use (&$copy): void {
        if (is_file($from)) { copy($from, $to); return; }
        mkdir($to, 0700, true);
        foreach (scandir($from) ?: [] as $name) { if ($name !== '.' && $name !== '..') { $copy($from . '/' . $name, $to . '/' . $name); } }
    };
    try {
        foreach (['App', 'assets'] as $directory) { $copy($source . '/' . $directory, $fixture . '/' . $directory); }
        passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --isolated ' . escapeshellarg($fixture), $code);
    } finally {
        $base = realpath($fixture); $parent = realpath(\TinyCat\Tools\Workspace::directory('tests/tmp'));
        if ($base !== false && $parent !== false && dirname($base) === $parent && str_starts_with(basename($base), 'module-availability-')) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
                if ($entry->isFile() || $entry->isLink()) { unlink($entry->getPathname()); } else { rmdir($entry->getPathname()); }
            }
            rmdir($base);
        }
    }
    exit($code);
}

define('TINYCAT', true);
$root = $argv[2];
require $root . '/App/Core/Runtime/autoload.php';

use TinyCat\Core\Modules\{Administration, Deployment, Distribution, Lifecycle, Loader, PackageRegistry, SourceModules};
use TinyCat\Database\Connection;

$checks = 0;
$assert = static function (bool $condition, string $message) use (&$checks): void { $checks++; if (!$condition) { throw new RuntimeException($message); } };
$inventory = SourceModules::selection($root);
$plan = Distribution::describe($root, 'tinycat.social', $inventory, []);
file_put_contents($root . '/App/distribution.json', json_encode($plan, JSON_THROW_ON_ERROR));
mkdir($root . '/storage', 0700, true);
$pdo = \tinycat_test_database($root . '/storage/test.database.json');
Connection::set($pdo);
Lifecycle::install($plan);
$before = Deployment::read($root);
$requestRoot = \TinyCat\Support\Paths::basePath();
$startup = static function () use ($requestRoot): Loader {
    \TinyCat\Core\Modules\DeploymentIdentity::release(true);
    return Loader::forRequest($requestRoot);
};
$initial = $startup();
$assert($initial->admin !== null && !$initial->catalog->has('tinycat.social'), 'A fresh installed HTTP index does not activate inactive modules.');
$index = \TinyCat\Core\Modules\StartupIndex::read($requestRoot);
$assert(isset($index['manifests']['App/Modules/Social/module.json']), 'A clean inactive manifest is fingerprinted.');
$assert(SourceModules::inventory($root, $index['manifests'], [])['definitions'] === [], 'Inactive providers do not need a second metadata parse.');
$assert(isset(SourceModules::inventory($root)['definitions']['tinycat.social']), 'Administration retains complete inventory discovery.');
$indexFile = $root . '/App/Core/Support/compiled/' . \TinyCat\Core\Modules\DeploymentIdentity::release()['assets']['startup_index'];
$originalIndex = file_get_contents($indexFile);
file_put_contents($indexFile, $originalIndex . ' ');
$assert($startup()->admin === null, 'A damaged startup index falls back to canonical validation.');
file_put_contents($indexFile, $originalIndex);
$metadata = $root . '/App/Core/Tasks/assets/module.json';
$source = file_get_contents($metadata);
file_put_contents($metadata, $source . ' ');
$assert($startup()->admin === null, 'An edited administration source invalidates the precompiled definitions.');
file_put_contents($metadata, $source);
$assert($startup()->admin === $initial->admin, 'Restoring the original metadata restores the same index.');

rename($root . '/App/Modules/Social', $root . '/removed-social');
$snapshot = Administration::snapshot();
$assert(!in_array('tinycat.social', array_column($snapshot['items'], 'id'), true), 'A removed never-active module disappears from the manager');
$assert(Deployment::read($root) === $before, 'Discovery does not alter installed state');
$assert(!Loader::load($root)->catalog->has('tinycat.social'), 'Core boots when an inactive distributed module is absent');

$directory = $root . '/App/Modules/LocalNotes';
mkdir($directory . '/src', 0700, true);
mkdir($directory . '/migrations', 0700);
file_put_contents($directory . '/migrations/1.php', <<<'PHP'
<?php return static function (PDO $pdo): void { $pdo->exec('CREATE TABLE local_notes (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, body TEXT)'); };
PHP);
file_put_contents($directory . '/module.json', json_encode(['format' => 2, 'coreApi' => 3, 'id' => 'fixture.localnotes', 'httpNamespace' => 'local-notes', 'namespace' => 'Fixture\\LocalNotes\\', 'providers' => ['routes', 'schema'], 'resources' => ['migrations' => 'migrations']], JSON_THROW_ON_ERROR));
file_put_contents($directory . '/src/Module.php', <<<'PHP'
<?php
namespace Fixture\LocalNotes;
file_put_contents(__DIR__ . '/loaded', 'yes');
final class Module implements \TinyCat\Core\Modules\Module, \TinyCat\Core\Modules\ProvidesSchemas
{
    public static function register(\TinyCat\Http\Api $api): void {}
    public static function schemas(): array
    {
        $file = dirname(__DIR__) . '/migrations/1.php';
        return ['fixture.localnotes' => new \TinyCat\Core\Modules\ModuleSchema(1, ['local_notes'], [new \TinyCat\Core\Modules\SchemaMigration(1, 'fixture.localnotes.initial', $file)])];
    }
}
PHP);

$dependent = $root . '/App/Modules/LocalDependent';
mkdir($dependent, 0700);
file_put_contents($dependent . '/module.json', json_encode(['format' => 2, 'coreApi' => 3, 'id' => 'fixture.dependent', 'namespace' => 'Fixture\\Dependent\\', 'requires' => ['fixture.localnotes']], JSON_THROW_ON_ERROR));
$snapshot = Administration::snapshot();
$assert(in_array('fixture.localnotes', array_column($snapshot['items'], 'id'), true), 'A copied module appears without editing a central list');
$assert(!is_file($directory . '/src/loaded') && !is_file($root . '/' . PackageRegistry::FILE), 'Discovery loads no module PHP and writes no package registry');
$assert(!Loader::load($root)->catalog->has('fixture.localnotes'), 'A copied module starts inactive');
$result = Administration::change('fixture.dependent', true, $snapshot['revision']);
$assert(in_array('fixture.localnotes', $result['active'], true) && in_array('fixture.dependent', $result['active'], true) && Loader::load($root)->catalog->has('fixture.localnotes'), 'Explicit activation registers and enables a copied module');
$assert(isset(PackageRegistry::read($root)['fixture.localnotes']), 'Activation retains local ownership for updates and rollback');
$historicalPackage = PackageRegistry::read($root)['fixture.localnotes'];
$historicalPackage['manifest']['coreApi'] = 1;
$assert(\TinyCat\Core\Modules\ModulePackage::validate($historicalPackage)['manifest']['coreApi'] === 1, 'Stored package metadata remains readable independently of PHP API compatibility');
$pdo->exec("INSERT INTO local_notes VALUES (1, 'Keep this record')");
$savedState = file_get_contents($root . '/storage/deployment.json');
$savedPackages = file_get_contents($root . '/' . PackageRegistry::FILE);
$hot = $startup();
$assert($hot->admin !== null && $hot->catalog->has('fixture.dependent'), 'Activation rebuilds the HTTP selection and admin index.');
$assert(array_keys($hot->catalog->resources('components')) === array_keys(Loader::load($root)->catalog->resources('components')), 'Fast and full selection have the same component owners.');
file_put_contents($root . '/' . PackageRegistry::FILE, $savedPackages . ' ');
$assert($startup()->admin === null, 'A new registry digest forces a full package read.');
file_put_contents($root . '/' . PackageRegistry::FILE, '{}');
try { $startup(); $assert(false, 'Invalid packages must not reuse a previous runtime index.'); }
catch (RuntimeException $error) { $assert(str_contains($error->getMessage(), 'module catalog'), 'Malformed package inventory fails closed.'); }
file_put_contents($root . '/' . PackageRegistry::FILE, $savedPackages);
$changed = json_decode($savedState, true);
$changed['active'] = [];
file_put_contents($root . '/storage/deployment.json', json_encode($changed));
$assert(!$startup()->catalog->has('fixture.localnotes'), 'A changed activation list cannot use the old selection.');
file_put_contents($root . '/storage/deployment.json', $savedState);
$manifest = file_get_contents($directory . '/module.json');
$selection = Deployment::selection($root, []);
$incompatible = json_decode($manifest, true, flags: JSON_THROW_ON_ERROR);
$incompatible['coreApi'] = 2;
file_put_contents($directory . '/module.json', json_encode($incompatible, JSON_THROW_ON_ERROR));
try { Loader::fromSelection($root, $selection); $assert(false, 'Explicit invalid selections must remain strict'); }
catch (InvalidArgumentException) { $assert(true, 'The previous module PHP API is rejected before loading its provider'); }
// Model a parent updater that selected modules before replacing core sources.
// The fresh worker must resolve availability itself, just like HTTP boot.
\TinyCat\Support\AssetCompiler::rebuild($selection, \TinyCat\Support\Version::CURRENT);
$build = json_decode(file_get_contents($root . '/assets/build/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
$runtime = Loader::load($root);
$assert(!$runtime->catalog->has('fixture.localnotes') && !$runtime->catalog->has('fixture.dependent'), 'Incompatible owners and dependents are suspended together');
\TinyCat\Core\Modules\Resources::withCatalog($runtime->catalog, static function () use ($assert, $build): void {
    $assert($build['selection'] === \TinyCat\Core\Modules\Resources::fingerprint(), 'Fresh asset worker and runtime use the same available selection');
}, $root);
$assert(file_get_contents($root . '/storage/deployment.json') === $savedState && file_get_contents($root . '/' . PackageRegistry::FILE) === $savedPackages, 'Suspension preserves activation and package records byte for byte');
$assert($pdo->query('SELECT body FROM local_notes')->fetchColumn() === 'Keep this record', 'Suspension preserves owner data');
file_put_contents($directory . '/module.json', $manifest);
\TinyCat\Support\AssetCompiler::rebuild($selection, \TinyCat\Support\Version::CURRENT);
$runtime = Loader::load($root);
$build = json_decode(file_get_contents($root . '/assets/build/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
\TinyCat\Core\Modules\Resources::withCatalog($runtime->catalog, static function () use ($assert, $build): void {
    $assert($build['selection'] === \TinyCat\Core\Modules\Resources::fingerprint(), 'Replacing compatible sources restores the matching build');
}, $root);
$assert($runtime->catalog->has('fixture.localnotes') && $runtime->catalog->has('fixture.dependent') && file_get_contents($root . '/storage/deployment.json') === $savedState, 'Compatible owners and dependents resume their saved activation');
rename($directory, $root . '/removed-notes');
$suspended = $startup();
$assert($suspended->admin === null && !$suspended->catalog->has('fixture.localnotes') && !$suspended->catalog->has('fixture.dependent'), 'Cached startup still suspends missing owners and dependents.');
$snapshot = Administration::snapshot();
$item = array_values(array_filter($snapshot['items'], static fn (array $item): bool => $item['id'] === 'fixture.localnotes'))[0];
$assert($item['active'] && !$item['available'], 'Missing active sources remain visible as a problem');
$assert(!Loader::load($root)->catalog->has('fixture.localnotes'), 'Missing active code is suspended without breaking core');
$assert(!Loader::load($root)->catalog->has('fixture.dependent'), 'Dependent modules are suspended when their dependency is missing');
try { Administration::change('fixture.localnotes', false, $snapshot['revision']); $assert(false, 'A required module cannot be disabled alone'); }
catch (DomainException $error) { $assert($error->getCode() === 422, 'Activation dependency rules remain enforced'); }
Administration::change('fixture.dependent', false, $snapshot['revision']);
Administration::change('fixture.localnotes', false, Administration::snapshot()['revision']);
$assert(Deployment::read($root)['active'] === [] && in_array('fixture.localnotes', Deployment::read($root)['installed'], true), 'Missing module can be disabled without removing its installed record');

$assert($pdo->query('SELECT body FROM local_notes')->fetchColumn() === 'Keep this record', 'Removing source files and disabling never deletes domain data');
rename($root . '/removed-social', $root . '/App/Modules/Social');
rename($dependent, $root . '/removed-dependent');
$assert(SourceModules::production($root) === ['tinycat.social' => 'App/Modules/Social/module.json'], 'Production inventory contains the restored Social module');
rename($root . '/removed-notes', $directory);
$assert(!Loader::load($root)->catalog->has('fixture.localnotes'), 'Restoring an explicitly disabled module does not activate it');
mkdir($root . '/App/Modules/Broken', 0700, true);
file_put_contents($root . '/App/Modules/Broken/module.json', '{invalid');
$assert(count(Administration::snapshot()['problems']) === 1, 'Malformed inactive metadata is reported without breaking the manager');
echo "PASS file-based module availability, inactive PHP isolation and local activation ({$checks} checks)\n";
