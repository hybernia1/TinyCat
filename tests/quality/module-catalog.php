<?php
declare(strict_types=1);

require_once __DIR__ . '/../../tools/support/workspace.php';

use TinyCat\Core\Modules\Loader;
use TinyCat\Core\Modules\Catalog;
use TinyCat\Core\Modules\Definition;
use TinyCat\ModuleFixture\Calls;

define('TINYCAT', true);
$root = dirname(__DIR__, 2);
require $root . '/App/Core/Runtime/autoload.php';
$checks = 0;
$failures = [];
$assert = static function (bool $condition, string $message) use (&$checks, &$failures): void {
    $checks++;
    if (!$condition) { $failures[] = $message; }
};
$reject = static function (callable $action, string $message) use ($assert): void {
    try { $action(); $assert(false, $message . ' was accepted'); }
    catch (InvalidArgumentException $error) { $assert($error->getMessage() !== '', $message); }
};

// This must run before loading any fixture or the application bootstrap.
$legacy = Loader::load($root);
$seenFunctional = false; $frameworkFirst = true;
foreach ($legacy->catalog->definitions() as $definition) {
    if ($definition->manifest !== null) { $seenFunctional = true; }
    elseif ($seenFunctional) { $frameworkFirst = false; }
}
$assert($frameworkFirst, 'Mandatory framework initializes before functional modules without redundant activation dependencies');
$selection = require $root . '/App/modules.php';
$assert(count($legacy->catalog->definitions()) === count($selection) + count(TinyCat\Core\Runtime\Framework::CAPABILITIES), 'Every functional module and mandatory framework capability has offline metadata');
foreach (['TinyCat\\Support\\Config', 'TinyCat\\Core\\Settings\\Store', 'TinyCat\\Database\\Connection', 'TinyCat\\Http\\Router', ...array_values($selection)] as $class) {
    $assert(!class_exists($class, false), 'Offline selection did not load ' . $class);
}
$assert($legacy->catalog->get('tinycat.social')->namespace === 'TinyCat\\Social\\', 'The Social activation ID identifies its declared namespace');
$assert((new Catalog([]))->definitions() === [], 'The technical catalog does not require a business module');
$framework = TinyCat\Core\Runtime\Framework::withSnapshot(static function () use ($root, $assert): array {
    $first = TinyCat\Core\Runtime\Framework::definitions($root);
    $assert($first === TinyCat\Core\Runtime\Framework::definitions($root), 'A loader snapshot reuses immutable framework definitions');
    $nested = TinyCat\Core\Runtime\Framework::withSnapshot(static fn (): array => TinyCat\Core\Runtime\Framework::definitions($root));
    $assert($nested[0] !== $first[0] && TinyCat\Core\Runtime\Framework::definitions($root)[0] === $first[0], 'Nested loader snapshots restore their parent');
    return $first;
});
$assert(TinyCat\Core\Runtime\Framework::definitions($root)[0] !== $framework[0], 'A later load validates fresh framework metadata');
$failedFramework = [];
try {
    TinyCat\Core\Runtime\Framework::withSnapshot(static function () use ($root, &$failedFramework): void {
        $failedFramework = TinyCat\Core\Runtime\Framework::definitions($root);
        throw new RuntimeException('fixture');
    });
} catch (RuntimeException) { }
$assert(TinyCat\Core\Runtime\Framework::definitions($root)[0] !== $failedFramework[0], 'Failed loader snapshots do not persist definitions');
$reject(static fn () => Loader::fromSelection($root, ['tinycat.bots' => TinyCat\Social\Module::class]), 'Removed bot activation ID cannot select the Social provider');
$reject(static fn () => Loader::fromSelection($root, ['tinycat.notifications' => TinyCat\Core\Notifications\ServiceProvider::class]), 'Notifications without account identity');
$inbox = Loader::fromSelection($root, []);
$assert(!$inbox->catalog->has('tinycat.social') && $inbox->catalog->has('tinycat.accounts') && !$inbox->catalog->has('tinycat.publishing'), 'Framework-only selection provides identity without Social or publication storage');

$temporary = \TinyCat\Tools\Workspace::directory('tests/tmp') . '/module-catalog-' . bin2hex(random_bytes(6));
mkdir($temporary, 0775, true);
$remove = static function (string $path) use (&$remove, $temporary): void {
    $resolved = realpath($path);
    $base = realpath($temporary);
    if ($resolved === false || $base === false || ($resolved !== $base && !str_starts_with($resolved, $base . DIRECTORY_SEPARATOR))) {
        throw new RuntimeException('Refusing to remove a path outside the test fixture.');
    }
    foreach (scandir($path) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') { continue; }
        $child = $path . '/' . $entry;
        if (is_link($child)) { unlink($child); }
        elseif (is_dir($child)) { $remove($child); }
        else { unlink($child); }
    }
    rmdir($path);
};
$metadata = static fn (string $id, array $requires = []): stdClass => (object) [
    'format' => 1, 'coreApi' => 1, 'id' => 'fixture.' . $id,
    'namespace' => 'Fixture\\' . ucfirst($id) . '\\', 'requires' => $requires,
];
$definition = static fn (string $id, array $requires = []): Definition => Definition::fromMetadata($metadata($id, $requires), $temporary);

try {
    $sourceRoot = $temporary . '/source';
    mkdir($sourceRoot . '/App/Modules/Notes', 0775, true);
    mkdir($sourceRoot . '/App/Modules/Extra', 0775, true);
    mkdir($sourceRoot . '/App/Modules/NoManifest', 0775, true);
    $notes = ['format' => 2, 'coreApi' => 3, 'id' => 'fixture.notes', 'namespace' => 'Fixture\\Notes\\', 'requires' => ['fixture.extra']];
    $extra = ['format' => 2, 'coreApi' => 3, 'id' => 'fixture.extra', 'namespace' => 'Fixture\\Extra\\'];
    file_put_contents($sourceRoot . '/App/Modules/Notes/module.json', json_encode($notes, JSON_THROW_ON_ERROR));
    file_put_contents($sourceRoot . '/App/Modules/Extra/module.json', json_encode($extra, JSON_THROW_ON_ERROR));
    file_put_contents($sourceRoot . '/App/Modules/Notes/Module.php', '<?php throw new RuntimeException("Module PHP must not execute");');
    $sources = TinyCat\Core\Modules\SourceModules::selection($sourceRoot);
    $assert(TinyCat\Core\Modules\SourceModules::production($sourceRoot) === $sources, 'Production inventory preserves the validated metadata-only source selection');
    $assert(array_keys($sources) === ['fixture.extra', 'fixture.notes'], 'Source inventory reads new module IDs from JSON without a central list or PHP execution');
    $assert(TinyCat\Core\Modules\SourceModules::selection($sourceRoot, 'fixture.notes') === $sources, 'Standalone source selection includes transitive dependencies');
    $assert(array_keys(TinyCat\Core\Modules\SourceModules::selection($sourceRoot, 'fixture.extra')) === ['fixture.extra'], 'Standalone source selection excludes unrelated modules');
    $reject(static fn () => TinyCat\Core\Modules\SourceModules::selection($sourceRoot, 'fixture.missing'), 'Unknown source module');

    $notes['httpNamespace'] = 'same-route'; $extra['httpNamespace'] = 'same-route';
    file_put_contents($sourceRoot . '/App/Modules/Notes/module.json', json_encode($notes, JSON_THROW_ON_ERROR));
    file_put_contents($sourceRoot . '/App/Modules/Extra/module.json', json_encode($extra, JSON_THROW_ON_ERROR));
    $collision = TinyCat\Core\Modules\SourceModules::inventory($sourceRoot);
    $assert($collision['selection'] === [] && count($collision['errors']) === 2, 'Metadata-only inventory quarantines every colliding owner before PHP is loaded');
    unset($notes['httpNamespace'], $extra['httpNamespace']);
    file_put_contents($sourceRoot . '/App/Modules/Extra/module.json', json_encode($extra, JSON_THROW_ON_ERROR));
    $notes['requires'] = ['fixture.missing'];
    file_put_contents($sourceRoot . '/App/Modules/Notes/module.json', json_encode($notes, JSON_THROW_ON_ERROR));
    $reject(static fn () => TinyCat\Core\Modules\SourceModules::selection($sourceRoot, 'fixture.notes'), 'Missing source dependency');
    $extra['id'] = 'fixture.notes';
    file_put_contents($sourceRoot . '/App/Modules/Extra/module.json', json_encode($extra, JSON_THROW_ON_ERROR));
    $reject(static fn () => TinyCat\Core\Modules\SourceModules::selection($sourceRoot), 'Duplicate discovered module ID');
    $reject(static fn () => TinyCat\Core\Modules\SourceModules::production($sourceRoot), 'Production inventory rejects duplicate metadata too');
    $activationPlan = ['selection' => ['fixture.leaf' => 'leaf', 'fixture.middle' => 'middle', 'fixture.base' => 'base'], 'requires' => ['fixture.leaf' => ['fixture.middle'], 'fixture.middle' => ['fixture.base'], 'fixture.base' => []]];
    $assert(TinyCat\Core\Modules\Distribution::activationIds($activationPlan, ['fixture.leaf', 'fixture.leaf'], true) === ['fixture.leaf', 'fixture.middle', 'fixture.base'], 'Activation deduplicates IDs and includes transitive module dependencies');
    $assert(TinyCat\Core\Modules\Distribution::activationIds($activationPlan, ['fixture.leaf'], false) === ['fixture.leaf'], 'Deactivation never expands to dependencies');
    $reject(static fn () => TinyCat\Core\Modules\Distribution::activationIds($activationPlan, ['fixture.group'], true), 'Undeclared IDs cannot enter activation through contribution groups');
    $alpha = $definition('alpha');
    $beta = $definition('beta', ['fixture.alpha']);
    $gamma = $definition('gamma');
    $ids = static fn (Catalog $catalog): array => array_map(static fn (Definition $item): string => $item->id, $catalog->definitions());
    $assert($ids(new Catalog([$gamma, $beta, $alpha])) === ['fixture.alpha', 'fixture.beta', 'fixture.gamma'], 'Dependencies precede dependants with stable ID tie breaking');
    $assert($ids(new Catalog([$alpha, $gamma, $beta])) === $ids(new Catalog([$gamma, $beta, $alpha])), 'Input order does not change the resolved catalog');
    $reject(static fn () => new Catalog([$alpha, $alpha]), 'Duplicate module ID');
    $httpA = $metadata('httpalpha'); $httpA->httpNamespace = 'independent';
    $httpB = $metadata('httpbeta'); $httpB->httpNamespace = 'independent';
    $reject(static fn () => new Catalog([Definition::fromMetadata($httpA, $temporary), Definition::fromMetadata($httpB, $temporary)]), 'Different activation IDs cannot claim one HTTP namespace');
    foreach (['users', 'admin', 'UPPER', 'nested/path', '', 'social?x'] as $invalidNamespace) {
        $badHttp = $metadata('httpinvalid'); $badHttp->httpNamespace = $invalidNamespace;
        $reject(static fn () => Definition::fromMetadata($badHttp, $temporary), 'Invalid/reserved HTTP namespace');
    }
    $legacyHttp = $metadata('legacyhttp'); $legacyHttp->httpNamespace='independent';
    $legacyHttp->legacyReadRoutes=['/api/users/escape'];
    $reject(static fn () => Definition::fromMetadata($legacyHttp, $temporary), 'Read exceptions cannot claim a reserved Core API');
    $legacyHttp->legacyReadRoutes=['/api/fixture-old/read'];
    $readOwner=Definition::fromMetadata($legacyHttp, $temporary);
    $readApi=(new TinyCat\Http\Api())->forModule($readOwner->httpNamespace, $readOwner->legacyReadRoutes)->whenReady(static fn (): bool => true)->forPublicWeb();
    $readApi->get('/fixture-old/read', static fn (): array => []);
    $assert(TinyCat\Http\Router::isPublicWebPath('/api/fixture-old/read'), 'Read exception scope survives readiness and public-web copies');
    try { $readApi->post('/fixture-old/read', static fn (): array => []); $assert(false, 'A read exception cannot register mutations'); }
    catch (LogicException) { $assert(true, 'Mutation registration cannot use a read exception'); }
    $reject(static fn () => TinyCat\Http\Router::registerModule(static fn () => TinyCat\Http\Router::route('POST', '/api/fixture-old/read', static fn (): array => []), 'independent', ['/api/fixture-old/read']), 'Direct router mutations cannot use read exceptions');
    $router = new ReflectionProperty(TinyCat\Http\Router::class, 'routes');
    $beforeRoutes = $router->getValue();
    $reject(static fn () => TinyCat\Http\Router::registerModule(static function (): void {
        TinyCat\Http\Router::route('GET', '/api/independent/valid', static fn (): array => []);
        TinyCat\Http\Router::route('POST', '/api/users/escape', static fn (): array => []);
    }, 'independent'), 'Direct router escape from provider namespace');
    $assert($router->getValue() === $beforeRoutes, 'Failed owner registration rolls back every partial route');
    try {
        (new TinyCat\Http\Api())->forModule('independent')->whenReady(static fn (): bool => true)->forPublicWeb()->post('/users/escape', static fn (): array => []);
        $assert(false, 'Scoped API rejected foreign ownership');
    } catch (LogicException) { $assert(true, 'Availability/public-web copies preserve API owner scope'); }

    $reject(static fn () => new Catalog([$beta]), 'Missing dependency');
    $reject(static fn () => new Catalog([$definition('alpha', ['fixture.beta']), $beta]), 'Two-module dependency cycle');
    $reject(static fn () => new Catalog([$definition('alpha', ['fixture.beta']), $definition('beta', ['fixture.gamma']), $definition('gamma', ['fixture.alpha'])]), 'Three-module dependency cycle');
    $reject(static fn () => $definition('alpha', ['fixture.alpha']), 'Self dependency');
    $reject(static fn () => $definition('alpha', ['fixture.beta', 'fixture.beta']), 'Duplicate dependency');
    $reject(static fn () => $definition('alpha', ['INVALID']), 'Invalid dependency ID');
    $reject(static fn () => (new Catalog([$alpha]))->get('fixture.other'), 'Unselected module lookup');
    foreach ([
        'format' => 3, 'coreApi' => '1', 'id' => 'Alpha', 'namespace' => 'Fixture',
        'requires' => (object) [], 'exports' => ['Foreign\\Contract'],
        'providers' => ['routes' => 'Fixture\\Alpha\\Routes'],
        'resources' => (object) ['unknown' => 'x'], 'unknown' => true,
    ] as $key => $value) {
        $data = $metadata('alpha');
        $data->$key = $value;
        $reject(static fn () => Definition::fromMetadata($data, $temporary), 'Malformed metadata field ' . $key);
    }
    foreach ([(object) ['unknown' => 'Fixture\\Alpha\\Provider'], (object) ['routes' => 'Foreign\\Routes'], (object) ['routes' => 123]] as $providers) {
        $data = $metadata('alpha');
        $data->providers = $providers;
        $reject(static fn () => Definition::fromMetadata($data, $temporary), 'Invalid provider declaration');
    }
    foreach (['settings', 'permissions', 'tasks', 'navigation', 'health'] as $kind) {
        $data = $metadata('alpha'); $data->providers = (object) [$kind => 'Fixture\\Alpha\\Provider'];
        $reject(static fn () => Definition::fromMetadata($data, $temporary), 'Unsupported provider rejected during metadata parsing: ' . $kind);
    }
    foreach (['requires', 'exports', 'providers', 'resources'] as $field) {
        $bad = $metadata('alpha');
        $bad->$field = null;
        $reject(static fn () => Definition::fromMetadata($bad, $temporary), 'Null optional metadata ' . $field);
    }
    $overlap = $metadata('other');
    $overlap->namespace = 'fixture\\Alpha\\Internal\\';
    $reject(static fn () => new Catalog([$alpha, Definition::fromMetadata($overlap, $temporary)]), 'Overlapping namespace ownership, including case');

    mkdir($temporary . '/lang');
    mkdir($temporary . '/assets');
    file_put_contents($temporary . '/assets/module.json', '[]');
    $data = $metadata('alpha');
    $data->httpNamespace = 'fixture-alpha';
    $data->format = 2; $data->coreApi = 3; $data->providers = ['routes'];
    $data->resources = (object) ['translations' => 'lang', 'assets' => 'assets/module.json'];
    file_put_contents($temporary . '/module.json', json_encode($data, JSON_THROW_ON_ERROR));
    $catalog = Catalog::fromManifests(['fixture.alpha' => $temporary . '/module.json']);
    $assert($catalog->get('fixture.alpha')->resources['translations'] === realpath($temporary . '/lang'), 'Resource paths are canonical and module owned');
    $assert(!class_exists('Fixture\\Alpha\\Routes', false), 'Loading providers only records class names');
    file_put_contents($temporary . '/assets/module.json', json_encode([['admin' => ['fixture.foreign' => ['path' => '/admin/other/records', 'api' => '/api/fixture-alpha/records']]]], JSON_THROW_ON_ERROR));
    try {
        TinyCat\Core\Modules\Resources::withCatalog($catalog, static fn (): array => \TinyCat\Core\Ui\Admin\Definitions::all());
        $assert(false, 'Module administration cannot be registered through an asset manifest');
    } catch (RuntimeException) { $assert(true, 'Module administration has one canonical declaration without executing PHP'); }
    file_put_contents($temporary . '/assets/module.json', '[]');

    // An unselected malformed manifest must never be inspected or activated.
    mkdir($temporary . '/unselected');
    file_put_contents($temporary . '/unselected/module.json', '{broken');
    $assert(count(Catalog::fromManifests(['fixture.alpha' => $temporary . '/module.json'])->definitions()) === 1, 'Only explicitly selected manifests are loaded');
    $reject(static fn () => Catalog::fromManifests(['fixture.other' => $temporary . '/module.json']), 'Selection/manifest identity mismatch');
    foreach (['../outside', '/absolute', 'C:/absolute', 'assets/../lang', 'assets//module.json', 'missing', "lang\0suffix", 'assets'] as $path) {
        $bad = clone $data;
        $bad->resources = (object) ['assets' => $path];
        $reject(static fn () => Definition::fromMetadata($bad, $temporary), 'Invalid resource ' . json_encode($path));
    }
    $bad = clone $data;
    $bad->resources = (object) ['translations' => 'assets/module.json'];
    $reject(static fn () => Definition::fromMetadata($bad, $temporary), 'File used as resource directory');
    $reject(static fn () => Definition::fromManifest($temporary . '/missing.json'), 'Missing manifest');
    foreach (['{broken', '[]', 'null', '1'] as $source) {
        file_put_contents($temporary . '/invalid.json', $source);
        $reject(static fn () => Definition::fromManifest($temporary . '/invalid.json'), 'Malformed manifest JSON');
    }
    mkdir($temporary . '/outside');
    file_put_contents($temporary . '/outside/module.json', '[]');
    if (@symlink($temporary . '/outside/module.json', $temporary . '/assets/escape.json')) {
        // Narrow the module root so the link's target is genuinely outside it.
        $bad = $metadata('escape');
        $bad->resources = (object) ['assets' => 'escape.json'];
        $reject(static fn () => Definition::fromMetadata($bad, $temporary . '/assets'), 'Symlink escaping module root');
    } else { echo "SKIP symlink escape fixture: symlink creation unavailable\n"; }

    $compactRoot = $temporary . '/compact';
    mkdir($compactRoot . '/src', 0700, true); mkdir($compactRoot . '/assets'); mkdir($compactRoot . '/lang');
    file_put_contents($compactRoot . '/src/Module.php', '<?php namespace Fixture\Compact; final class Module implements \\TinyCat\\Core\\Modules\\Module { public static function register(\\TinyCat\\Http\\Api $api): void {} }');
    file_put_contents($compactRoot . '/src/Pages.php', '<?php namespace Fixture\Compact; final class Pages { public static function show(): void { $GLOBALS["compact_page_called"] = true; } }');
    file_put_contents($compactRoot . '/assets/module.json', '[{"id":"compact.client","routes":[]}]');
    file_put_contents($compactRoot . '/assets/components.json', '{"compact/list":{"tag":"div"},"compact/filter":{"tag":"form"}}');
    file_put_contents($compactRoot . '/lang/en.json', '{"compact":{"title":"Compact","first":"First","second":"Second"}}');
    $compactEntry = ['path' => 'records', 'api' => 'records', 'target' => '#compact-records', 'component' => 'compact/list', 'filter' => 'compact/filter', 'filterId' => 'compact-filter', 'title' => 'compact.first', 'icon' => 'list', 'assets' => 'compact.client', 'handler' => 'Pages::show', 'menu' => 20];
    $compactData = ['format' => 2, 'coreApi' => 3, 'id' => 'fixture.compact', 'namespace' => 'Fixture\\Compact\\', 'httpNamespace' => 'compact', 'providers' => ['routes'],
        'menu' => ['title' => 'compact.title', 'icon' => 'list', 'order' => 40],
        'admin' => ['compact.first' => $compactEntry, 'compact.second' => array_replace($compactEntry, ['path' => 'other', 'api' => 'other', 'target' => '#compact-other', 'filterId' => 'compact-other-filter', 'title' => 'compact.second', 'menu' => 10])]];
    $compactFile = $compactRoot . '/module.json';
    file_put_contents($compactFile, json_encode($compactData, JSON_THROW_ON_ERROR));
    $compact = Definition::fromManifest($compactFile);
    $assert($compact->providers === ['routes' => 'Fixture\\Compact\\Module'] && isset($compact->resources['assets'], $compact->resources['components'], $compact->resources['translations']), 'Format 2 expands explicit provider kinds and existing standard resources without PHP execution');
    $assert(!class_exists('Fixture\\Compact\\Module', false) && !class_exists('Fixture\\Compact\\Pages', false), 'Compact metadata never loads its PHP entry or page handler');
    $assert($compact->admin['compact.first']['path'] === '/admin/compact/records' && $compact->admin['compact.first']['endpoint'] === '/api/compact/records', 'Admin paths use the declared owner and the endpoint defaults to the API');
    $compactCatalog = new Catalog([$compact]);
    TinyCat\Core\Modules\Resources::withCatalog($compactCatalog, static function () use ($compactCatalog, $assert): void {
        $bundle = TinyCat\Core\Modules\Providers::contributions($compactCatalog)['fixture.compact'];
        $definitions = TinyCat\Core\Ui\Admin\Definitions::all();
        $assert(array_intersect_key($definitions['compact.first'], array_flip(['handler', 'load', 'assets', 'menu'])) === [], 'Client definitions contain presentation metadata without PHP handlers or menu registration');
        $assert(isset(TinyCat\Core\Ui\Admin\Definitions::all('/admin/compact/records')['compact.first'], TinyCat\Core\Ui\Admin\Definitions::all('/admin/compact/other')['compact.second']), 'Every page sharing a named asset receives its client definitions');
        $assert(TinyCat\Core\Ui\Admin\Definitions::all('/unrelated') === [], 'A named admin asset does not leak onto unrelated pages');
        TinyCat\Support\Localization::locale('en');
        $menu = ($bundle->navigation[0]->render)();
        $assert($menu['label'] === 'Compact' && array_column($menu['children'], 'href') === ['/admin/compact/other', '/admin/compact/records'], 'The existing lazy navigation contract derives translated ordered links from the same page declarations');
        TinyCat\Core\Modules\Providers::routes($compactCatalog, new TinyCat\Http\Api());
        $assert(!class_exists('Fixture\\Compact\\Pages', false), 'Page registration and menu rendering keep domain handlers lazy');
        $routes = (new ReflectionProperty(TinyCat\Http\Router::class, 'routes'))->getValue();
        $page = array_values(array_filter($routes, static fn (array $route): bool => $route['path'] === '/admin/compact/records'))[0];
        try {
            TinyCat\Core\Identity\Authentication::reset(['id' => 1, 'role' => 'admin'], true);
            ($page['handler'])();
            $assert(($GLOBALS['compact_page_called'] ?? false) === true, 'An administrator reaches the declared lazy page handler');
        } finally { TinyCat\Core\Identity\Authentication::reset(); unset($GLOBALS['compact_page_called']); }
    });
    $bad = $compactData; $bad['admin']['compact.first']['assets'] = 'compact.missing';
    file_put_contents($compactFile, json_encode($bad, JSON_THROW_ON_ERROR));
    try {
        TinyCat\Core\Modules\Resources::withCatalog(new Catalog([Definition::fromManifest($compactFile)]), TinyCat\Core\Ui\Admin\Definitions::all(...));
        $assert(false, 'A missing named admin asset was accepted');
    } catch (RuntimeException $error) { $assert(str_contains($error->getMessage(), 'admin asset'), 'Missing named assets fail before delivering incomplete UI'); }
    foreach ([['path', '/admin/other/records'], ['api', '../records'], ['path', 'records?unsafe=1'], ['handler', 'Pages::show::extra'], ['assets', ''], ['menu', true], ['editor', 'invalid']] as [$field, $value]) {
        $bad = $compactData; $bad['admin']['compact.first'][$field] = $value;
        file_put_contents($compactFile, json_encode($bad, JSON_THROW_ON_ERROR));
        $reject(static fn () => Definition::fromManifest($compactFile), 'Malformed compact admin field ' . $field);
    }
    $bad = $compactData; $bad['providers'] = ['unknown'];
    file_put_contents($compactFile, json_encode($bad, JSON_THROW_ON_ERROR));
    $reject(static fn () => Definition::fromManifest($compactFile), 'Unknown compact provider kind');
    foreach ([['format', 1], ['providers', (object) ['routes' => 'Fixture\\Compact\\Module']]] as [$field, $value]) {
        $bad = $compactData; $bad[$field] = $value;
        file_put_contents($compactFile, json_encode($bad, JSON_THROW_ON_ERROR));
        $reject(static fn () => Definition::fromManifest($compactFile), 'Retired manifest syntax is rejected: ' . $field);
    }
    $bad = $compactData; $bad['resources'] = new stdClass(); unset($bad['admin'], $bad['menu']);
    file_put_contents($compactFile, json_encode($bad, JSON_THROW_ON_ERROR));
    $assert(Definition::fromManifest($compactFile)->resources === [], 'Explicit resources replace standard defaults, including an explicit empty selection');

    require $root . '/tests/fixtures/modules/legacy.php';
    foreach (['Alpha' => ['alpha', 'fixture_alpha'], 'Beta' => ['beta', 'fixture_beta'], 'Duplicate' => ['invalid', 'fixture_alpha'], 'Invalid' => ['invalid', 'invalid-table'], 'CoreClaim' => ['coreclaim', 'fixture_core_claim']] as $owner => [$id, $table]) {
        $directory = $temporary . '/App/Modules/Fixture' . $owner; mkdir($directory . '/src', 0700, true);
        $namespace = 'TinyCat\\Fixture' . $owner;
        $stream = $owner === 'CoreClaim' ? 'tinycat.support' : 'fixture.' . strtolower($owner);
        mkdir($directory . '/migrations');
        file_put_contents($directory . '/migrations/initial.php', '<?php return static function (\PDO $pdo): void { throw new \RuntimeException("Offline registration must not run DDL"); };');
        $source = '<?php namespace ' . $namespace . '; final class Module implements \\TinyCat\\Core\\Modules\\Module, \\TinyCat\\Core\\Modules\\ProvidesSchemas { public static function schemas(): array { \\TinyCat\\ModuleFixture\\Calls::$schemas["' . strtolower($owner) . '"] = (\\TinyCat\\ModuleFixture\\Calls::$schemas["' . strtolower($owner) . '"] ?? 0) + 1; return ["' . $stream . '" => new \\TinyCat\\Core\\Modules\\ModuleSchema(1, [' . var_export($table, true) . '], [new \\TinyCat\\Core\\Modules\\SchemaMigration(1, "fixture.' . strtolower($owner) . '.initial", dirname(__DIR__) . "/migrations/initial.php")])]; } public static function register(\\TinyCat\\Http\\Api $api): void { \\TinyCat\\ModuleFixture\\Calls::$registered[] = ' . var_export(strtolower($owner), true) . '; } }';
        file_put_contents($directory . '/src/Module.php', $source);
        file_put_contents($directory . '/module.json', json_encode(['format' => 2, 'coreApi' => 3, 'id' => 'fixture.' . $id, 'httpNamespace' => 'fixture-' . strtolower($owner), 'namespace' => $namespace . '\\', 'providers' => ['routes', 'schema'], 'resources' => ['migrations' => 'migrations']], JSON_THROW_ON_ERROR));
    }
    $adapter = Loader::fromSelection($temporary, [
        'fixture.beta' => 'App/Modules/FixtureBeta/module.json',
        'fixture.alpha' => 'App/Modules/FixtureAlpha/module.json',
    ]);
    Calls::$schemas = [];
    $tables = TinyCat\Core\Modules\Providers::duringStartup($adapter->catalog, static function () use ($adapter, $assert): array {
        $tables = $adapter->register(new TinyCat\Http\Api());
        $schemas = $adapter->schemas();
        $assert($adapter->schemas() === $schemas && Calls::$schemas === ['alpha' => 1, 'beta' => 1], 'Registration, route gates and ownership share one startup schema snapshot');
        TinyCat\Core\Modules\Providers::duringStartup(new Catalog($adapter->catalog->definitions()), static fn (): array => $adapter->schemas());
        $assert(Calls::$schemas === ['alpha' => 2, 'beta' => 2] && $adapter->schemas() === $schemas, 'A nested startup uses fresh schemas and restores the parent snapshot');
        TinyCat\Core\Modules\Resources::configure($adapter->catalog);
        $assert($adapter->schemas() !== $schemas && Calls::$schemas === ['alpha' => 3, 'beta' => 3], 'Selection revisions invalidate startup schemas');
        return $tables;
    });
    TinyCat\Core\Modules\Resources::configure($legacy->catalog);
    $adapter->schemas();
    $assert(Calls::$schemas === ['alpha' => 4, 'beta' => 4], 'Schema snapshots never escape startup');
    $assert(Calls::$registered === ['alpha', 'beta'], 'Module routes follow dependency order');
    $assert($tables === ['fixture_alpha', 'fixture_beta', 'migrations'], 'Module table inventory follows dependency order');
    foreach ([TinyCat\FixtureDuplicate\Module::class, TinyCat\FixtureInvalid\Module::class] as $invalid) {
        Calls::$registered = [];
        $adapter = Loader::fromSelection($temporary, ['fixture.alpha' => 'App/Modules/FixtureAlpha/module.json', 'fixture.invalid' => 'App/Modules/' . (str_contains($invalid, 'Duplicate') ? 'FixtureDuplicate' : 'FixtureInvalid') . '/module.json']);
        $reject(static fn () => $adapter->register(new TinyCat\Http\Api()), 'Invalid/duplicate table ownership');
        $assert(Calls::$registered === [], 'Invalid table inventory fails before any routes are registered');
    }
    $reject(static fn () => Loader::fromSelection($temporary, [TinyCat\FixtureAlpha\Module::class]), 'Legacy selection without stable ID');
    $reject(static fn () => Loader::fromSelection($temporary, ['fixture.alpha' => 123]), 'Invalid legacy class binding');
    $reject(static fn () => Loader::fromSelection($temporary, ['fixture.alpha' => 'Foreign\\Module']), 'Foreign legacy class binding');
    $allSchemas = $legacy->schemas();
    $schemaProviders = $legacy->providers(TinyCat\Core\Modules\ProvidesSchemas::class);
    $assert(array_keys($schemaProviders) === ['tinycat.security', 'tinycat.accounts', 'tinycat.notifications', 'tinycat.settings', 'tinycat.social'], 'One schema provider contract enumerates core and optional owners in catalog order');
    $assert(isset($allSchemas['tinycat.accounts'], $allSchemas['tinycat.publishing'], $allSchemas['tinycat.status'], $allSchemas['tinycat.bots']), 'Runtime table inventory includes every explicitly managed historical schema');
    $assert(!$allSchemas['tinycat.accounts']->gateRoutes && !$allSchemas['tinycat.publishing']->gateRoutes, 'Existing route readiness policies survive schema consolidation');
    // Load the bridge class before introducing the successor's registration metadata.
    $bridgeSchema = TinyCat\Core\Tasks\Schema::schema();
    $assert(is_subclass_of(TinyCat\Core\Tasks\Schema::class, TinyCat\Core\Modules\ProvidesSchemas::class), 'The bridge preloads Tasks with its successor provider contract');
    $successor = $legacy->catalog->get('tinycat.scheduler');
    $entries = json_decode(file_get_contents($root . '/App/Core/services.json'), false, 512, JSON_THROW_ON_ERROR);
    foreach ($entries as $entry) {
        if ($entry->metadata->id !== 'tinycat.scheduler') { continue; }
        $entry->metadata->providers->schema = TinyCat\Core\Tasks\Schema::class;
        $successor = Definition::fromMetadata($entry->metadata, $root . '/App/Core/Tasks');
    }
    $successorCatalog = new Catalog(array_map(static fn (Definition $definition): Definition => $definition->id === 'tinycat.scheduler' ? $successor : $definition, $legacy->catalog->definitions()));
    $successorPlan = TinyCat\Core\Modules\Providers::schemaPlan($successorCatalog);
    $assert($successorPlan['owners']['tinycat.support'] === 'tinycat.scheduler' && $successorPlan['schemas']['tinycat.support']->migrations == $bridgeSchema->migrations, 'Already loaded bridge accepts the successor registration once with unchanged migration history');
    $claimedCore = new Catalog([...$legacy->catalog->definitions(), Definition::fromManifest($temporary . '/App/Modules/FixtureCoreClaim/module.json')]);
    $reject(static fn () => TinyCat\Core\Modules\Providers::schemaPlan($claimedCore), 'A functional module cannot replace the technical stream during the bridge');
    // End-to-end inventory against all current built-ins, still without executing a handler.
    $expected = [];
    foreach ($legacy->schemas() as $schema) { $expected = [...$expected, ...$schema->tables]; }
    $expected = [...array_values(array_unique($expected)), 'migrations'];
    $expected = array_values(array_unique($expected));
    $assert($legacy->register(new TinyCat\Http\Api()) === $expected, 'All current table declarations are preserved');

    $lazyRoot = $temporary . '/lazy-selection';
    mkdir($lazyRoot . '/App', 0700, true);
    $emptyPlan = ['format' => 3, 'framework' => TinyCat\Core\Runtime\Framework::CAPABILITIES, 'schemaOwners' => [], 'product' => 'fixture.runtime', 'selection' => [], 'active' => [], 'required' => [], 'requires' => [], 'schemas' => [], 'legacy' => false];
    file_put_contents($lazyRoot . '/App/distribution.json', json_encode($emptyPlan, JSON_THROW_ON_ERROR));
    file_put_contents($lazyRoot . '/App/modules.php', '<?php throw new RuntimeException("Source selection must remain lazy.");');
    $assert(Loader::load($lazyRoot)->catalog->has('tinycat.ui'), 'A distribution loads without evaluating source module selection');
    unlink($lazyRoot . '/App/distribution.json');
    file_put_contents($lazyRoot . '/App/modules.php', '<?php return "invalid";');
    $reject(static fn () => Loader::load($lazyRoot), 'Non-array source selection');
    $sourceCalls = 0;
    $sourceSelection = TinyCat\Core\Modules\Deployment::selection($lazyRoot, static function () use (&$sourceCalls): array { $sourceCalls++; return []; });
    $assert($sourceSelection === [] && $sourceCalls === 1, 'Source selection is evaluated once when no distribution exists');

    // Current activation IDs preserve installed owners without historical remapping.
    $plan = TinyCat\Core\Modules\Distribution::describe($root, 'tinycat.social', \TinyCat\Core\Modules\SourceModules::production($root));
    $assert($plan['format'] === 4 && $plan['required'] === [] && array_keys($plan['selection']) === ['tinycat.social'], 'Signed selection archives history and contains only optional functional modules');
    $standalone = TinyCat\Core\Modules\Distribution::describe($root, 'tinycat.social', \TinyCat\Core\Modules\SourceModules::production($root));
    foreach (['tinycat.users', 'tinycat.moderation', 'tinycat.bots'] as $stream) {
        $assert($standalone['schemaOwners'][$stream] === 'tinycat.social', 'Social owns the unchanged historical stream: ' . $stream);
    }
    $assert($standalone['schemaOwners']['tinycat.status'] === 'tinycat.social', 'Publishing owns shared interactions under the unchanged historical stream');
    $assert($plan['schemaOwners']['tinycat.support'] === 'tinycat.support', 'The shared schema plan preserves the published technical stream owner');
    $migrationSources = TinyCat\Core\Modules\Distribution::migrationSources($plan, $root);
    foreach ($migrationSources['directories'] as $directory) {
        $assert(!TinyCat\Core\Modules\Distribution::includes($directory . 'historical-fixture.php', $plan, $migrationSources), 'Unreferenced migration sources are excluded through their declared owner resource');
    }
    foreach ($plan['schemas'] as $stream => $schema) {
        $assert(isset($schema['fresh']) && is_file($root . '/' . $schema['fresh']['file']) && !isset($schema['legacy']), 'Each archived built-in owner has an independent fresh baseline: ' . $stream);
        $assert(TinyCat\Core\Modules\Distribution::includes($schema['fresh']['file'], $plan, $migrationSources), 'Declared fresh source remains distributable');
        foreach ($schema['migrations'] as $migration) {
            $assert(preg_match('/^[a-f0-9]{64}$/D', $migration['checksum']) === 1 && ($migration['file'] === null || hash_equals($migration['checksum'], hash_file('sha256', $root . '/' . $migration['file']))), 'Built-in history retains archived checksums and verified current executable steps: ' . $migration['id']);
        }
    }
    $transitionRoot = $temporary . '/transition';
    mkdir($transitionRoot . '/App', 0700, true); mkdir($transitionRoot . '/storage', 0700);
    $oldPlan = $plan; $oldPlan['active'] = [];
    file_put_contents($transitionRoot . '/App/distribution.json', json_encode($oldPlan, JSON_THROW_ON_ERROR));
    TinyCat\Core\Modules\Deployment::write($transitionRoot, $oldPlan, $oldPlan['active'], array_keys($oldPlan['selection']), '6.0.6');
    $before = file_get_contents($transitionRoot . '/storage/deployment.json');
    $transition = TinyCat\Core\Modules\Deployment::transition($transitionRoot, $plan);
    $assert($transition === ['active' => [], 'installed' => ['tinycat.social']], 'A completed current deployment retains disabled installed data owners without enabling them');
    $assert(file_get_contents($transitionRoot . '/storage/deployment.json') === $before, 'Upgrade discovery does not mutate deployment state');
    $withoutSocial = $plan; unset($withoutSocial['selection']['tinycat.social'], $withoutSocial['requires']['tinycat.social']); $withoutSocial['active'] = [];
    try { TinyCat\Core\Modules\Deployment::transition($transitionRoot, $withoutSocial); $assert(false, 'Removing installed Social must fail'); }
    catch (RuntimeException) { $assert(true, 'A new artifact cannot discard retained Social sources or data'); }
    foreach ([1, 2] as $format) {
        $invalid = $plan; $invalid['format'] = $format;
        try { TinyCat\Core\Modules\Distribution::validate($invalid); $assert(false, 'Historical distribution format was accepted'); }
        catch (RuntimeException) { $assert(true, 'Historical distribution requires the unchanged 6.0.6 bridge'); }
    }
    $invalid = $plan; $invalid['selection']['fixture.extra'] = 'App/Modules/Extra/module.json'; $invalid['requires']['fixture.extra'] = [];
    $assert(isset(TinyCat\Core\Modules\Distribution::validate($invalid)['selection']['fixture.extra']), 'Additional functional owners use the same registration contract without a core allowlist');
    $invalid = $plan; $invalid['selection']['tinycat.social'] = TinyCat\Social\Module::class;
    try { TinyCat\Core\Modules\Distribution::validate($invalid); $assert(false, 'Removed class binding was accepted by distribution validation'); }
    catch (RuntimeException) { $assert(true, 'Distribution and runtime both require manifest bindings'); }
    $invalid = $plan; $invalid['selection']['tinycat.settings'] = 'App/Modules/Extra/module.json'; $invalid['requires']['tinycat.settings'] = [];
    try { TinyCat\Core\Modules\Distribution::validate($invalid); $assert(false, 'Framework capability was accepted as a functional module'); }
    catch (RuntimeException) { $assert(true, 'Mandatory framework ownership cannot be overridden by a functional module'); }
    $invalidState = json_decode($before, true, 512, JSON_THROW_ON_ERROR); $invalidState['installed'][] = 'fixture.removed';
    file_put_contents($transitionRoot . '/storage/deployment.json', json_encode($invalidState, JSON_THROW_ON_ERROR));
    try { TinyCat\Core\Modules\Deployment::transition($transitionRoot, $plan); $assert(false, 'An unknown installed owner was silently discarded'); }
    catch (RuntimeException) { $assert(true, 'Unrecognized installed IDs are rejected without silently rewriting ownership'); }
    file_put_contents($transitionRoot . '/storage/deployment.json', $before);
    $invalid = $plan; $invalid['framework'] = [];
    try { TinyCat\Core\Modules\Distribution::validate($invalid); $assert(false, 'Incomplete core must fail'); }
    catch (RuntimeException) { $assert(true, 'A signed plan cannot deactivate mandatory framework capabilities'); }
} finally { $remove($temporary); }

if ($failures !== []) {
    foreach ($failures as $failure) { fwrite(STDERR, 'FAIL ' . $failure . "\n"); }
    exit(1);
}
echo 'PASS offline module catalog, manifest validation and source selection (' . $checks . " checks)\n";
