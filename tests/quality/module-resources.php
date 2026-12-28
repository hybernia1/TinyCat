<?php
declare(strict_types=1);

use TinyCat\Core\Modules\Resources;
use TinyCat\Core\Modules\Catalog;
use TinyCat\Core\Modules\Definition;
use TinyCat\Support\AssetGraph;
use TinyCat\Support\ClientAssets;
use TinyCat\Core\Ui\Components;
use TinyCat\Support\Localization;
use TinyCat\Support\TranslationSources;

define('TINYCAT', true);
require_once __DIR__ . '/../../tools/support/workspace.php';
$sourceRoot = dirname(__DIR__, 2);
$root = \TinyCat\Tools\Workspace::directory('tests/module-resources-' . bin2hex(random_bytes(8)));
$copy = static function (string $source, string $target) use (&$copy): void {
    if (is_dir($source)) {
        if (!is_dir($target)) { mkdir($target, 0700, true); }
        foreach (new DirectoryIterator($source) as $entry) {
            if ($entry->isDot() || $entry->isLink() || in_array($entry->getFilename(), ['compiled', 'build'], true)) { continue; }
            $copy($entry->getPathname(), $target . '/' . $entry->getFilename());
        }
    } else { copy($source, $target); }
};
foreach (['App', 'assets', 'tools'] as $directory) { $copy($sourceRoot . '/' . $directory, $root . '/' . $directory); }
require $root . '/App/Core/Runtime/autoload.php';
$compile = require $root . '/tools/assets/compile-assets.php';
$checks = 0;
$assert = static function (bool $condition, string $message) use (&$checks): void {
    $checks++;
    if (!$condition) { throw new RuntimeException($message); }
};
$reject = static function (callable $action, string $message) use ($assert): void {
    try { $action(); } catch (RuntimeException|InvalidArgumentException $error) { $assert($error->getMessage() !== '', $message); return; }
    throw new RuntimeException($message . ' was accepted');
};
$normalize = static fn (array $files): array => array_map(static fn (string $file): string => str_replace('\\', '/', $file), $files);
$resourceRoots = [
    'App/Core/Identity', 'App/Core/Ui/assets/admin', 'App/Core/Installation',
    'App/Core/Mail', 'App/Core/Notifications', 'App/Core/Publishing', 'App/Core/Tasks',
    'App/Core/Security', 'App/Core/Settings', 'App/Modules/Social', 'App/Core/Updates',
];
$ownedFiles = static fn (string $name): array => array_values(array_filter(array_map(static fn (string $path): string => $root . '/' . $path . ($path === 'App/Core/Ui/assets/admin' ? '/' : '/assets/') . $name, $resourceRoots), is_file(...)));
$assert($normalize(ClientAssets::manifests()) === $normalize([$root . '/App/Core/Ui/assets/module.json', ...$ownedFiles('module.json')]), 'One Social manifest and the explicit framework own the complete ordered asset catalog');
$assert($normalize(Resources::files('components')) === $normalize([$root . '/App/Core/Ui/assets/components.json', ...$ownedFiles('components.json')]), 'Components use the same framework and functional ownership');
$expected = [];
$owners = ['Identity' => 'tinycat.accounts', 'Mail' => 'tinycat.mail', 'Notifications' => 'tinycat.notifications', 'Tasks' => 'tinycat.scheduler', 'Security' => 'tinycat.security', 'Settings' => 'tinycat.settings', 'Support' => 'tinycat.support', 'Ui' => 'tinycat.ui', 'Updates' => 'tinycat.updates', 'Social' => 'tinycat.social'];
foreach ($owners as $owner => $id) {
    $directory = $root . ($owner === 'Social' ? '/App/Modules/Social' : '/App/Core/' . $owner);
    foreach (['translations' => 'lang', 'emails' => 'emails'] as $kind => $folder) {
        foreach (glob($directory . '/' . $folder . '/*.json') ?: [] as $file) { $expected[$id . '/' . $kind][basename($file, '.json')] = str_replace('\\', '/', $file); }
    }
}
ksort($expected);
$assert(TranslationSources::files() === $expected, 'Every translation source has a stable module ID and resource kind');
$default = Resources::catalog();
$baseline = $compile();
foreach (['core' => [], 'social' => ['tinycat.social' => 'App/Modules/Social/module.json']] as $assembly => $selection) {
    $catalog = \TinyCat\Core\Modules\Loader::fromSelection($root, $selection)->catalog;
    Resources::withCatalog($catalog, static function () use ($assembly, $selection, $assert): void {
        $socialSelected = isset($selection['tinycat.social']);
        $messages = Localization::catalog('en');
        $assert(isset($messages['settings.sections.content_images']) === $socialSelected, $assembly . ': Social owns its image-settings section label');
        $assert(isset($messages['install.purpose_social_posts']) === $socialSelected && isset($messages['install.purpose_user_followers']) === $socialSelected, $assembly . ': Social table descriptions follow the selected data owner');
        $assert(!isset($messages['install.purpose_content']), $assembly . ': Retired global content descriptions are not shipped');
        $assert(str_contains($messages['install.tables_intro'], 'selected modules'), $assembly . ': Installation text describes the selected owners');
        foreach (['/login', '/privacy', '/social', '/status/1', '/fixture'] as $route) {
            $scripts = AssetGraph::order(ClientAssets::entries($route));
            $assert(!in_array('App/Core/Identity/assets/admin.js', $scripts, true), $assembly . ': public pages exclude the account list adapter');
            $social = array_filter($scripts, static fn (string $file): bool => str_starts_with($file, 'App/Modules/Social/'));
            $assert(($social !== []) === ($socialSelected && ($route === '/social' || str_starts_with($route, '/status/'))), $assembly . ': Social imports follow activation and the owner page scope');
        }
        foreach (['/admin', '/admin/users', '/admin/social/bots', '/admin/fixture'] as $route) {
            $assert(in_array('App/Core/Identity/assets/admin.js', AssetGraph::order(ClientAssets::entries($route)), true), $assembly . ': administrative account actions retain the list adapter');
        }
    });
}
$assert(!isset(Localization::catalog('en')['selection_probe.value']), 'Default translation cache starts without the probe');
$assert(!isset(Components::templates()['probe/selection']), 'Default component cache starts without the probe');
ClientAssets::definitions('/selection-probe');
$baselineEmails = TinyCat\Core\Mail\Templates::email_catalog('en');

$name = 'selection-probe-' . bin2hex(random_bytes(6));
$relative = 'App/Modules/' . $name;
$directory = $root . '/' . $relative;
$unselected = $directory . '-unselected';
mkdir($directory, 0700, true);
mkdir($directory . '/lang', 0700);
mkdir($unselected, 0700);
try {
    $billing = [];
    foreach (['vendorone.billing' => 'VendorOne\\Billing\\', 'vendortwo.billing' => 'VendorTwo\\Billing\\'] as $id => $namespace) {
        $billingRoot = $directory . '/' . str_replace('.', '-', $id); mkdir($billingRoot . '/lang', 0700, true);
        file_put_contents($billingRoot . '/lang/en.json', json_encode([str_replace('.', '_', $id) => ['value' => $id]], JSON_THROW_ON_ERROR));
        $billing[] = \TinyCat\Core\Modules\Definition::fromMetadata((object) ['format' => 1, 'coreApi' => 1, 'id' => $id, 'namespace' => $namespace, 'resources' => (object) ['translations' => 'lang', 'emails' => 'lang']], $billingRoot);
    }
    Resources::withCatalog(new Catalog($billing), static function () use ($assert, $reject): void {
        $sources = Resources::translations();
        $assert(count($sources) === 4 && isset($sources['vendorone.billing/translations'], $sources['vendortwo.billing/translations']), 'Independent namespaces with the same leaf retain distinct translation owners');
        $assert(Resources::translationDomain('vendorone.billing/translations') === 'app' && Resources::translationDomain('vendorone.billing/emails') === 'emails', 'Resource kind selects the domain even when two kinds share a directory');
        $reject(static fn () => Resources::translationDomain('vendorone.billing/unknown'), 'Unknown translation resource kind');
        $messages = Localization::catalog('en');
        $assert(($messages['vendorone_billing.value'] ?? '') === 'vendorone.billing' && ($messages['vendortwo_billing.value'] ?? '') === 'vendortwo.billing', 'Both independent translation catalogs remain readable together');
    });
    file_put_contents($directory . '/index.js', 'window.moduleSelectionProbe = true;');
    file_put_contents($directory . '/probe.css', '.module-selection-probe { color: red; }');
    file_put_contents($directory . '/module.json', json_encode([[
        'routes' => ['/selection-probe'], 'entries' => [$relative . '/index.js'], 'components' => [],
        'styles' => [$relative . '/probe.css'], 'translations' => ['selection_probe.value'],
        'admin' => ['fixture.probe' => ['path' => '/admin/probe', 'endpoint' => '/api/probe', 'api' => '/api/probe', 'target' => '#probe-list', 'component' => 'probe/selection', 'filter' => '', 'filterId' => '', 'title' => 'selection_probe.value', 'icon' => 'settings']],
    ]], JSON_THROW_ON_ERROR));
    file_put_contents($directory . '/components.json', '{"probe/selection":{"tag":"span","attrs":{"data-probe":{"admin_ref":"fixture.probe","field":"target"}},"children":["Selection probe"]}}');
    foreach (TranslationSources::packages() as $locale => $_) { file_put_contents($directory . '/lang/' . $locale . '.json', '{"selection_probe":{"value":"Selected"}}'); }
    file_put_contents($unselected . '/module.json', '{broken');
    file_put_contents($unselected . '/components.json', '{broken');
    file_put_contents($unselected . '/index.js', 'window.unselectedProbe = true;');
    $assert($compile() === $baseline, 'Merely adding module directories does not activate their assets, components or translations');
    $probe = Definition::fromMetadata((object) [
        'format' => 1, 'coreApi' => 1, 'id' => 'fixture.selection', 'namespace' => 'Fixture\\Selection\\',
        'resources' => (object) ['assets' => $relative . '/module.json', 'components' => $relative . '/components.json', 'translations' => $relative . '/lang'],
    ], $root);
    $selected = new Catalog([...$default->definitions(), $probe]);
    Resources::withCatalog($selected, static function () use ($compile, $assert): void {
        $compile();
        $assert(isset(ClientAssets::definitions('/selection-probe')['probe/selection']), 'Build cache restoration retains the selection identity of saved entries');
        $assert(isset(Components::templates()['probe/selection']), 'Component snapshot restoration retains the selection identity of saved templates');
        $assert(Components::templates()['probe/selection']['attrs']['data-probe'] === '#probe-list', 'Unknown owners resolve admin wiring into the shared PHP/browser component catalog');
        $assert(\TinyCat\Core\Ui\Admin\Definitions::get('fixture.probe')['api'] === '/api/probe', 'Metadata-only admin declarations need no runtime provider');
        try { \TinyCat\Core\Ui\Admin\Definitions::value('fixture.probe', 'missing'); throw new RuntimeException('Unknown admin field was accepted'); }
        catch (LogicException $error) { $assert(str_contains($error->getMessage(), 'fixture.probe.missing'), 'Unknown wiring references identify their owner and field'); }
    });
    $assert(!isset(\TinyCat\Core\Ui\Admin\Definitions::all()['fixture.probe']), 'Leaving the owner selection removes its admin declarations');

    // A scoped selection rejects the default inventory through the shared public contract.
    $registry = $root . '/App/module-packages.json';
    $defaultIdentity = ['version' => \TinyCat\Support\Version::CURRENT, 'generation' => str_repeat('a', 64),
        'selection' => Resources::fingerprint(), 'server_components_packages' => is_file($registry) ? hash_file('sha256', $registry) : null];
    $assert(\TinyCat\Core\Modules\DeploymentIdentity::matchesSelection($defaultIdentity), 'The default inventory identity matches before entering another selection');
    Resources::withCatalog($selected, static function () use ($assert, $reject, $compile, $default, $baseline, $relative, $unselected, $directory, $baselineEmails, $defaultIdentity): void {
        $assert(!\TinyCat\Core\Modules\DeploymentIdentity::matchesSelection($defaultIdentity), 'A custom selection rejects the default compiled inventory identity');
        $assert(Localization::catalog('en')['selection_probe.value'] === 'Selected', 'Selection invalidates server translation caches and ignores stale compiled catalogs');
        $assert(TinyCat\Support\CompiledTranslations::packages() === null, 'A custom selection cannot reuse another deployment language manifest');
        $assert(TinyCat\Support\CompiledAssets::client('/', 'en') === null, 'A custom selection cannot reuse another deployment client bundles');
        $assert(TinyCat\Support\CompiledAssets::components() === null, 'A custom selection cannot reuse another deployment server components');
        $assert(TinyCat\Core\Mail\Templates::email_catalog('en') === $baselineEmails, 'Mail invalidates its cache and ignores stale compiled email data');
        $withoutMail = new Catalog(array_values(array_filter($default->definitions(), static fn (Definition $definition): bool => $definition->id !== 'tinycat.mail')));
        Resources::withCatalog($withoutMail, static function () use ($assert): void { $catalog = TinyCat\Core\Mail\Templates::email_catalog('en'); $assert(isset($catalog['templates']['welcome']) && !isset($catalog['signature']), 'Domain templates remain owned by Accounts when the delivery bundle is excluded'); });
        $assert(TinyCat\Core\Mail\Templates::email_catalog('en') === $baselineEmails, 'Mail templates return after the parent selection is restored');
        $assert(isset(Components::templates()['probe/selection']), 'Selected components are available after priming another selection');
        $assert(isset(ClientAssets::definitions('/selection-probe')['probe/selection']), 'Selected route definitions invalidate old path caches');
        $files = $compile();
        $manifest = json_decode($files['assets/build/manifest.json'], true, 512, JSON_THROW_ON_ERROR);
        $assert(str_contains($files['App/Core/Support/compiled/' . $manifest['server_components']], "'probe/selection'"), 'Server components are compiled from the current selection');
        $assert(isset($manifest['clients']['/selection-probe']), 'The selected module contributes a compiled scope');
        $scope = \TinyCat\Support\AssetCompiler::inspectClients($files)['/selection-probe'];
        $assert(str_contains($files[ltrim($scope['styles']['raw'], '/')], '.module-selection-probe'), 'New module styles compile without editing the central legacy cascade');
        $assert(str_contains($files[ltrim($scope['app']['raw'], '/')], 'window.moduleSelectionProbe = true;'), 'The selected module entry is compiled');
        foreach ($scope['catalogs'] as $locale => $url) { $assert(str_contains($files[ltrim($url, '/')], 'selection_probe.value'), 'Selected client catalog: ' . $locale); }
        $assert(!str_contains(implode("\n", $files), 'window.unselectedProbe'), 'Unselected code never enters the compiled outputs');
        AssetGraph::withSnapshot(static function () use ($relative, $default, $assert, $reject): void {
            $assert(AssetGraph::read($relative . '/index.js') !== '', 'Selected source primes the build snapshot');
            AssetGraph::imports($relative . '/index.js');
            Resources::withCatalog($default, static function () use ($relative, $assert, $reject): void {
                $assert(!isset(Localization::catalog('en')['selection_probe.value']), 'Nested selection excludes server translations');
                $assert(!isset(Components::templates()['probe/selection']), 'Nested selection excludes cached components');
                $assert(!isset(ClientAssets::definitions('/selection-probe')['probe/selection']), 'Nested selection excludes cached route components');
                $reject(static fn () => AssetGraph::read($relative . '/index.js'), 'Cached source from an unselected module');
                $reject(static fn () => AssetGraph::order([$relative . '/index.js']), 'Cached imports from an unselected module');
            });
            $assert(AssetGraph::read($relative . '/index.js') !== '', 'Outer source selection is restored');
        });
        $assert(Localization::catalog('en')['selection_probe.value'] === 'Selected', 'Outer translation selection is restored');
        $assert(isset(Components::templates()['probe/selection']), 'Outer component selection is restored');
        $assert(Resources::withCatalog($default, $compile) === $baseline, 'Removing a module restores every compiled output byte for byte');
        $manifestFile = $directory . '/module.json'; $manifestBytes = file_get_contents($manifestFile);
        try {
            $probeFeatures = json_decode($manifestBytes, true, 512, JSON_THROW_ON_ERROR);
            $duplicateFeatures = $probeFeatures;
            $duplicateFeatures[0]['admin']['fixture.duplicate'] = $probeFeatures[0]['admin']['fixture.probe'];
            file_put_contents($manifestFile, json_encode($duplicateFeatures, JSON_THROW_ON_ERROR));
            try { ClientAssets::withBuildCache(static fn (): array => \TinyCat\Core\Ui\Admin\Definitions::all()); throw new RuntimeException('Duplicate admin wiring was accepted'); }
            catch (LogicException $error) { $assert(str_contains($error->getMessage(), 'duplicate admin list'), 'Duplicate targets or page paths fail before client delivery'); }
            file_put_contents($manifestFile, json_encode([
                ['id' => 'fixture.shared', 'routes' => [], 'components' => ['probe/selection'], 'admin' => $probeFeatures[0]['admin']],
                ['routes' => ['/selection-probe'], 'uses' => ['fixture.shared']],
            ], JSON_THROW_ON_ERROR));
            $assert(isset(ClientAssets::withBuildCache(static fn (): array => ClientAssets::definitions('/selection-probe'))['probe/selection']), 'Owners select a reusable named client feature without copying its resources');
            file_put_contents($manifestFile, json_encode([['routes' => ['/selection-probe'], 'uses' => ['fixture.absent']]], JSON_THROW_ON_ERROR));
            $reject(static fn () => ClientAssets::withBuildCache(static fn (): array => ClientAssets::definitions('/selection-probe')), 'An unavailable named client dependency');
            file_put_contents($manifestFile, json_encode([
                ['id' => 'fixture.first', 'routes' => [], 'uses' => ['fixture.second']],
                ['id' => 'fixture.second', 'routes' => [], 'uses' => ['fixture.first']],
                ['routes' => ['/selection-probe'], 'uses' => ['fixture.first']],
            ], JSON_THROW_ON_ERROR));
            $reject(static fn () => ClientAssets::withBuildCache(static fn (): array => ClientAssets::definitions('/selection-probe')), 'Cyclic named client dependencies');
            file_put_contents($manifestFile, json_encode([['id' => 'fixture.duplicate', 'routes' => []], ['id' => 'fixture.duplicate', 'routes' => []]], JSON_THROW_ON_ERROR));
            $reject(static fn () => ClientAssets::withBuildCache(static fn (): array => ClientAssets::definitions('/selection-probe')), 'Conflicting named client feature ownership');
        } finally { file_put_contents($manifestFile, $manifestBytes); }
        file_put_contents($directory . '/index.js', 'import "../' . basename($unselected) . '/index.js";' . "\n");
        $reject($compile, 'Selected module importing code from an unselected module');
        file_put_contents($directory . '/probe.css', '@import "../' . basename($unselected) . '/probe.css";');
        $reject(static fn () => AssetGraph::stylesheet([$relative . '/probe.css']), 'CSS bypassing the declared stylesheet selection');
        $reject(static fn () => Resources::withCatalog($default, static function (): never { throw new RuntimeException('scope probe'); }), 'Scope exception');
        $assert(isset(Components::templates()['probe/selection']), 'A failed nested action restores its parent selection');
    });
    $assert(!Resources::isScoped(), 'Selection scopes close after completion');
    $reject(static fn () => Resources::withCatalog($selected, static fn (): bool => true, $directory . '/missing'), 'Invalid selection root');
    $assert(!Resources::isScoped(), 'Invalid scope setup does not mutate the active selection');
    $withoutBots = new Catalog(array_values(array_filter($default->definitions(), static fn (Definition $definition): bool => $definition->id !== 'tinycat.social')));
    Resources::withCatalog($withoutBots, static function () use ($assert): void {
        $assert(!in_array('App/Modules/Social/assets/bots/index.js', ClientAssets::entries('/admin/social/bots'), true), 'Removing a real legacy module removes its manifest entries');
        $styles = AssetGraph::stylesheet(ClientAssets::sourceStyles('/admin/social/bots'));
        $assert($styles !== '', 'Legacy cascade ignores unselected module imports while preserving other styles');
    });
} finally {
    foreach (glob($directory . '/lang/*.json') ?: [] as $file) { unlink($file); }
    rmdir($directory . '/lang');
    unlink($directory . '/probe.css');
    foreach (['index.js', 'module.json', 'components.json'] as $file) { unlink($directory . '/' . $file); unlink($unselected . '/' . $file); }
    foreach (['vendorone-billing', 'vendortwo-billing'] as $fixture) {
        unlink($directory . '/' . $fixture . '/lang/en.json');
        rmdir($directory . '/' . $fixture . '/lang');
        rmdir($directory . '/' . $fixture);
    }
    rmdir($directory);
    rmdir($unselected);
}
$assert($compile() === $baseline, 'After scope and exception recovery the default build remains unchanged');
echo 'PASS unified module resources, scoped caches, exclusion and compiled output parity (' . $checks . " checks)\n";
