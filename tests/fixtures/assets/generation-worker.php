<?php
declare(strict_types=1);
define('TINYCAT', true);
$root = $argv[1]; $mode = $argv[2];
require $root . '/App/Core/Runtime/autoload.php';
use TinyCat\Core\Modules\{DeploymentIdentity, Loader, Resources};
use TinyCat\Support\{AssetCompiler, Assets, CompiledAssets, CompiledTranslations, Config};
Config::configure(new TinyCat\Core\Runtime\Configuration([]));
set_exception_handler(static function (Throwable $error): never { fwrite(STDERR, (string) $error . "\n"); exit(1); });
Resources::configure(Loader::fromSelection($root, require $root . '/App/modules.php')->catalog);
$assert = static function (bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$publish = static function (array $files) use ($root): void {
    foreach ($files as $path => $text) { $file = $root . '/' . $path; if (!is_dir(dirname($file))) { mkdir(dirname($file), 0700, true); } file_put_contents($file, $text); }
};
if ($mode === 'build') {
    $style = TinyCat\Support\ClientAssets::sourceStyles('/')[0];
    $directory = dirname($root . '/' . $style);
    file_put_contents($directory . '/fixture-image.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');
    file_put_contents($directory . '/fixture-font.woff2', 'fixture font bytes');
    file_put_contents($root . '/' . $style, "\n.fixture-asset { background: url(./fixture-image.svg#view); } @font-face { font-family: Fixture; src: url(./fixture-font.woff2); }\n", FILE_APPEND);
    $files = AssetCompiler::compile();
    $publish($files);
    file_put_contents($root . '/fixture.json', json_encode($files, JSON_THROW_ON_ERROR));
    echo "PASS coherent release generated\n"; exit;
}
$files = json_decode((string) file_get_contents($root . '/fixture.json'), true, 512, JSON_THROW_ON_ERROR);
if ($mode === 'no-ctype') {
    foreach (['ctype_alpha', 'ctype_digit', 'ctype_space', 'ctype_alnum'] as $function) { $assert(!function_exists($function), 'The restricted CLI fixture must really lack ctype.'); }
    AssetCompiler::publish();
    foreach ($files as $path => $text) { $assert(file_get_contents($root . '/' . $path) === $text, 'Restricted CLI publishes the identical build: ' . $path); }
    $old = $root . '/assets/build/old.' . str_repeat('a', 24) . '.js'; file_put_contents($old, 'retired');
    mkdir($root . '/storage/updates', 0700, true);
    TinyCat\Core\Updates\Cleanup::run(5000);
    $assert(!is_file($old), 'Restricted CLI retires unreferenced build files without ctype.');
    echo "PASS identical complete build and build cleanup without ctype\n"; exit;
}
$manifest = json_decode($files['assets/build/manifest.json'], true, 512, JSON_THROW_ON_ERROR);
$server = $manifest['translations'];
$client = AssetCompiler::inspectClients($files)['/'];
$restore = [];
register_shutdown_function(static function () use (&$restore): void { foreach ($restore as $path => $text) { file_put_contents($path, $text); } });
$remove = static function (string $path) use (&$restore): void { $restore[$path] = file_get_contents($path); unlink($path); };
$rewrite = static function () use ($root, &$manifest, &$server, &$restore): void {
    $manifest['translations'] = $server;
    $file = $root . '/assets/build/manifest.json'; $restore[$file] = file_get_contents($file);
    file_put_contents($file, json_encode($manifest, JSON_THROW_ON_ERROR));
};
$expectedSource = true;
switch ($mode) {
    case 'release':
    case 'expanded-deferred':
        $expectedSource = false;
        $triggers = $client['deferred_triggers'];
        $assert(isset($triggers['resources'], $triggers['selectors']) && !isset($client['deferred']['en']['min-min']['resources']), 'Triggers are stored once per scope.');
        if ($mode === 'expanded-deferred') {
            $manifest['clients'] = AssetCompiler::inspectClients($files);
            unset($manifest['locale_indexes'], $manifest['clients']['/']['deferred_triggers']);
            foreach ($client['deferred'] as $language => $variants) {
                foreach ($variants as $key => $urls) {
                    $manifest['clients']['/']['deferred'][$language][$key] = $triggers + $urls;
                }
            }
            $rewrite();
        }
        foreach ($client['deferred']['en'] as $key => $urls) {
            [$js, $css] = explode('-', $key);
            $payload = CompiledAssets::client('/', 'en', $js === 'min', $css === 'min');
            $assert($payload['deferred'] === $triggers + $urls, 'All variants keep the full editor metadata.');
        }
        $assert(CompiledAssets::client('/install', 'en')['deferred'] === [], 'An editor-free scope uses a single catalog per locale.');
        break;
    case 'missing-module':
        $remove($root . '/App/Modules/Social/module.json');
        Resources::configure(Loader::load($root)->catalog);
        $assert(!Resources::catalog()->has('tinycat.social'), 'Missing module PHP is suspended.');
        $assert(CompiledAssets::client('/admin', 'en') !== null && CompiledTranslations::application('en') !== null, 'The installed build keeps core recovery usable without source compilation.');
        echo "PASS missing module suspension retains installed recovery assets\n"; exit;
    case 'old-version': $manifest['version'] = $server['version'] = '0.0.0'; $rewrite(); break;
    case 'legacy': unset($manifest['generation'], $server['generation']); $rewrite(); break;
    case 'mismatch': $server['generation'] = str_repeat('f', 64); $rewrite(); break;
    case 'server-only':
        $_SERVER['REQUEST_URI'] = '/api/fixture';
        $remove($root . $client['runtime']['raw']);
        $assert(CompiledTranslations::application('en') !== null, 'API translations do not depend on browser scripts.');
        $assert(CompiledTranslations::emails('en') !== null, 'Mail does not need browser bundles.');
        try {
            CompiledAssets::client('/api/fixture', 'en');
            throw new LogicException('Server-only admission leaked into frontend delivery.');
        } catch (TinyCat\Http\HttpException $error) {
            $assert($error->status === 503, 'A later browser read must still validate its own assets.');
        }
        echo "PASS server-only and browser generation checks\n"; exit;
    case 'missing-client-scope': $manifest['clients'] = []; $rewrite(); break;
    case 'missing-script': $remove($root . $client['runtime']['raw']); break;
    case 'missing-asset-entry':
        $asset = array_key_first($manifest['assets']); unset($manifest['assets'][$asset]); $rewrite();
        CompiledAssets::components();
        try { CompiledAssets::asset($asset, false); throw new RuntimeException('Missing mapping mixed source assets.'); }
        catch (TinyCat\Http\HttpException $error) { $assert($error->status === 503, 'Missing used asset mapping fails after pin.'); }
        echo "PASS missing used standalone mapping after pin\n"; exit;
    case 'missing-style': $remove($root . $client['styles']['min']); break;
    case 'missing-variant': $remove($root . $client['catalog_variants']['en']['min-min']); break;
    case 'missing-deferred-script':
    case 'missing-deferred-style':
        $field = $mode === 'missing-deferred-script' ? 'script' : 'style';
        $url = null;
        array_walk_recursive($client['deferred']['en'], static function ($value, $key) use (&$url, $field): void { if ($key === $field && is_string($value)) { $url = $value; } });
        $assert($url !== null, 'Representative client must have deferred ' . $field); $remove($root . $url); break;
    case 'missing-locale-index':
        $remove($root . $manifest['locale_indexes']['en']);
        break;
    case 'corrupt-locale-index':
        $file = $root . $manifest['locale_indexes']['en'];
        $restore[$file] = file_get_contents($file);
        file_put_contents($file, $restore[$file] . ' ');
        try {
            TinyCat\Core\Updates\Cleanup::run(5000);
            throw new LogicException('Cleanup accepted a damaged language index.');
        } catch (RuntimeException $error) {
            $assert(str_contains($error->getMessage(), 'Damaged language index'), 'Retention rejects damaged nested references before sweeping assets.');
        }
        break;
    case 'unrelated-locale-index':
        $remove($root . $manifest['locale_indexes']['pl']);
        $assert(CompiledAssets::client('/', 'en') !== null, 'Unrelated languages are not needed by the active scope.');
        try { CompiledAssets::client('/', 'pl'); throw new RuntimeException('Missing locale reused a pinned index.'); }
        catch (TinyCat\Http\HttpException $error) { $assert($error->status === 503, 'A missing language fails when requested.'); }
        echo "PASS locale index isolation\n"; exit;
    case 'missing-component': $remove($root . '/App/Core/Support/compiled/' . $manifest['server_components']); break;
    case 'missing-catalog': $remove($root . '/App/Core/Support/compiled/' . $server['catalogs']['en']); break;
    case 'corrupt-index':
        $file = $root . '/assets/build/manifest.json'; $restore[$file] = file_get_contents($file); file_put_contents($file, '{broken'); break;
    case 'packages':
        $file = $root . '/App/module-packages.json';
        $original = is_file($file) ? file_get_contents($file) : null;
        file_put_contents($file, '{"format":1,"packages":[]}');
        register_shutdown_function(static function () use ($file, $original): void { if ($original === null) { unlink($file); } else { file_put_contents($file, $original); } }); break;
    case 'source-snapshot':
        $sprite = 'App/Core/Ui/assets/icons.svg';
        DeploymentIdentity::withDeploymentSnapshot(static function () use ($root, $sprite, $remove, $assert): void {
            $url = Assets::asset($sprite);
            $assert(Assets::asset($sprite) === $url, 'Repeated icon delivery keeps its build URL.');
            $remove($root . '/' . $sprite);
            try {
                DeploymentIdentity::withDeploymentSnapshot(static fn (): string => Assets::asset($sprite));
                throw new LogicException('Nested request reused source validation.');
            } catch (RuntimeException $error) { $assert(str_contains($error->getMessage(), 'Missing or invalid asset'), 'Nested request checks its sources.'); }
            $remove($root . $url);
            try { Assets::asset($sprite); throw new LogicException('Cached source bypassed missing output.'); }
            catch (TinyCat\Http\HttpException $error) { $assert($error->status === 503, 'Pinned source still verifies compiled delivery.'); }
        });
        echo "PASS snapshot-local asset validation and late output failure\n"; exit;
    case 'nested-snapshot':
        $file = $root . '/App/module-packages.json';
        $original = is_file($file) ? file_get_contents($file) : null;
        register_shutdown_function(static function () use ($file, $original): void { if ($original !== null) { file_put_contents($file, $original); } elseif (is_file($file)) { unlink($file); } });
        DeploymentIdentity::withDeploymentSnapshot(static function () use ($file, $assert): void {
            $before = CompiledAssets::components();
            file_put_contents($file, '{"format":1,"packages":[]}');
            $assert(DeploymentIdentity::withDeploymentSnapshot(static fn (): bool => CompiledAssets::components() === null), 'Nested admission sees the changed package contents.');
            try { DeploymentIdentity::withDeploymentSnapshot(static function (): void { throw new RuntimeException('snapshot fixture'); }); }
            catch (RuntimeException) { $assert(CompiledAssets::components() === $before, 'An exception restores the outer pinned generation.'); }
        });
        $assert(DeploymentIdentity::withDeploymentSnapshot(static fn (): bool => CompiledAssets::components() === null), 'A new request does not inherit the old pin.');
        echo "PASS nested request snapshot and exception restoration\n"; exit;
    case 'metadata-components-late-locale':
    case 'client-late-locale':
    case 'components-late-client':
    case 'catalog-late-components':
        $assert(CompiledTranslations::packages() !== null, 'Metadata precedes generation pinning.');
        if (in_array($mode, ['metadata-components-late-locale', 'components-late-client'], true)) { $assert(CompiledAssets::components() !== null, 'Component payload delivered first.'); }
        elseif ($mode === 'catalog-late-components') { $assert(CompiledTranslations::application('en') !== null, 'Catalog payload delivered first.'); }
        else { $assert(CompiledAssets::client('/', 'en') !== null, 'Client payload delivered first.'); }
        if ($mode === 'catalog-late-components') { $remove($root . '/App/Core/Support/compiled/' . $manifest['server_components']); }
        else { $remove($root . $client['catalog_variants']['cs']['min-min']); }
        try {
            if ($mode === 'catalog-late-components') { CompiledAssets::components(); }
            elseif ($mode === 'components-late-client') { CompiledAssets::client('/', 'cs'); }
            else { CompiledTranslations::application('cs'); }
            throw new RuntimeException('Late scope failure silently changed generation.');
        }
        catch (TinyCat\Http\HttpException $error) {
            $assert($error->status === 503 && $error->errorCode === 'asset_inventory_unavailable', 'Late failure is recoverable, never mixed source payload.');
            if ($mode === 'components-late-client') {
                ob_start(); TinyCat\Core\Runtime\Errors::exception($error); $body = ob_get_clean();
                $assert(http_response_code() === 503 && str_contains($body, '<html') && !str_contains($body, '/assets/build/') && !str_contains($body, '/cache/assets/'), 'Existing emergency document remains usable without browser chunks.');
            }
        }
        $pin = (new ReflectionProperty(DeploymentIdentity::class, 'inventory'))->getValue();
        $assert($pin['translations']['generation'] === $server['generation'], 'The original pinned generation remains intact.');
        try { CompiledTranslations::application('en'); throw new RuntimeException('A failed request re-entered a reader.'); }
        catch (TinyCat\Http\HttpException $error) { $assert($error->status === 503, 'All later reads fail fast without retrying admission.'); }
        echo 'PASS reader order ' . $mode . "\n"; exit;
    case 'error-document':
        $_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['REQUEST_URI'] = '/generation-failure'; $_SERVER['HTTP_HOST'] = 'fixture.invalid';
        TinyCat\Http\Request::reset();
        TinyCat\Core\Runtime\Startup::provideHttp('tinycat.core', new TinyCat\Core\Runtime\HttpPolicy(databaseExempt: static fn (): bool => true));
        $errors = 0;
        TinyCat\Core\Runtime\Startup::$exception = static function (Throwable $error) use (&$errors): void { $errors++; TinyCat\Core\Runtime\Errors::exception($error); };
        TinyCat\Http\Router::route('GET', '/generation-failure', static function () use ($root, $client, $remove): void {
            CompiledAssets::components();
            echo 'partial-before-asset-failure';
            $remove($root . $client['catalog_variants']['cs']['min-min']);
            TinyCat\Support\Localization::locale('cs');
            CompiledAssets::client('/', 'cs');
        });
        ob_start(); TinyCat\Core\Runtime\HttpKernel::respond(); $body = ob_get_clean();
        $assert($errors === 1 && http_response_code() === 503 && substr_count(strtolower($body), '<!doctype html>') === 1, 'Error rendering is bounded and produces one emergency document.');
        $assert(!str_contains($body, 'partial-before-asset-failure') && !str_contains($body, '/assets/build/') && !str_contains($body, '/cache/assets/'), 'The kernel discards partial HTML; emergency rendering loads no external chunks.');
        echo "PASS reentrant localization, asset-free 503 and discarded partial HTML\n"; exit;
    case 'missing-dependency':
    case 'missing-font':
        $suffix = $mode === 'missing-font' ? '.woff2' : '.svg';
        $dependencies = array_values(array_filter($client['dependencies'], static fn (string $url): bool => str_ends_with($url, $suffix)));
        $assert($dependencies !== [], 'CSS dependencies are declared for the actual page scope.');
        $remove($root . $dependencies[0]);
        break;
    case 'canonical-paths':
        $url = $client['runtime']['raw'];
        $assert(DeploymentIdentity::availableUrl($url), 'Canonical release URL is available.');
        foreach ([$url . '?v=1', $url . '#fragment', '/storage/cache/assets/file.js', '/assets/build/../secret.php', '//example.test/a.js', 'https://example.test/a.js', '/assets/build/%2e%2e/file.js'] as $invalid) {
            $assert(!DeploymentIdentity::availableUrl($invalid), 'Only canonical managed URLs are admitted.');
        }
        echo "PASS canonical managed paths without query/fragment\n"; exit;
    case 'invalid-client-url':
        $manifest['clients']['/']['runtime']['raw'] = 'https://outside.invalid/unowned.js';
        $rewrite(); break;
    case 'rebuild-cleanup-convergence':
        require __DIR__ . '/cleanup-double.php';
        $result = AssetCompiler::regenerate();
        $assert(TinyCat\Core\Updates\Cleanup::$calls === 2 && $result['cleanup'] === ['changed' => 1, 'has_more' => false], 'Manual regeneration confirms a complete stable pass after the old cursor finishes.');
        TinyCat\Core\Updates\Cleanup::$calls = 0;
        TinyCat\Core\Updates\Cleanup::$continuousChanges = true;
        $result = AssetCompiler::regenerate();
        $assert(TinyCat\Core\Updates\Cleanup::$calls === 20 && $result['cleanup'] === ['changed' => 20, 'has_more' => true], 'Manual regeneration retains its pass ceiling and reports unsettled work.');
        echo "PASS manual cleanup convergence and bounded pending work\n"; exit;
    case 'rebuild':
        $before = file_get_contents($root . '/assets/build/manifest.json');
        AssetCompiler::rebuild();
        $assert(file_get_contents($root . '/assets/build/manifest.json') === $before, 'Rebuilding unchanged sources keeps the canonical inventory and URLs.');
        $style = TinyCat\Support\ClientAssets::sourceStyles('/')[0];
        $restore[$root . '/' . $style] = file_get_contents($root . '/' . $style);
        file_put_contents($root . '/' . $style, "\n.changed-build { color: red; }", FILE_APPEND);
        AssetCompiler::rebuild();
        $next = json_decode(file_get_contents($root . '/assets/build/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        $assert($next['clients']['/']['styles']['raw'] !== $client['styles']['raw'] && is_file($root . $client['styles']['raw']), 'Changed builds publish new URLs and retain old output for open pages.');
        $current = file_get_contents($root . '/assets/build/manifest.json');
        file_put_contents($root . '/' . $style, "\n@import './missing.css';", FILE_APPEND);
        try {
            AssetCompiler::validate(['en' => ['app' => TinyCat\Support\TranslationSources::catalog('en')]]);
            throw new LogicException('Validation-only compilation accepted a broken stylesheet.');
        } catch (RuntimeException $error) {
            $assert(str_contains($error->getMessage(), 'Declare stylesheet dependencies'), 'Validation-only compilation still checks the stylesheet graph.');
        }
        try { AssetCompiler::rebuild(); throw new RuntimeException('Broken compilation unexpectedly published.'); }
        catch (RuntimeException $error) { $assert(str_contains($error->getMessage(), 'Asset build failed'), 'The fresh compiler reports its failure.'); }
        $assert(file_get_contents($root . '/assets/build/manifest.json') === $current, 'Failed compilation leaves the previous installed build intact.');
        try { AssetCompiler::regenerate(); throw new RuntimeException('Broken manual rebuild unexpectedly succeeded.'); }
        catch (RuntimeException $error) { $assert(str_contains($error->getMessage(), 'Asset build failed'), 'Manual rebuild reports the compiler failure.'); }
        $assert(!is_file($root . '/storage/maintenance.json') && file_get_contents($root . '/assets/build/manifest.json') === $current, 'Failed manual regeneration restores the previous build and clears its own maintenance.');
        $assert(!is_dir($root . '/storage/cache/assets') && !is_dir($root . '/storage/cache/prepared-assets'), 'Rebuild creates no second asset/cache tree.');
        file_put_contents($root . '/' . $style, $restore[$root . '/' . $style]);
        $orphan = $root . '/assets/build/orphan.' . str_repeat('0', 24) . '.js';
        $orphanPhp = $root . '/App/Core/Support/compiled/cs.' . str_repeat('0', 24) . '.php';
        file_put_contents($orphan, 'unused'); file_put_contents($orphanPhp, '<?php return [];');
        $rebuilt = AssetCompiler::regenerate();
        $assert($rebuilt['assets'] === 'built' && !$rebuilt['cleanup']['has_more'], 'A successful manual build completes the shared retirement after releasing its deployment lock.');
        $assert(!is_file($orphan) && !is_file($orphanPhp), 'Manual rebuilding immediately removes fresh unreferenced public and PHP outputs.');
        $assert(is_file($root . $next['clients']['/']['styles']['raw']), 'The preceding build remains available for the sole rollback snapshot.');
        $assert(count(glob($root . '/storage/updates/backups/*', GLOB_ONLYDIR)) === 1, 'Manual rebuilding also retires superseded deployment backups.');
        echo "PASS deterministic rebuild, fresh worker, failure preservation and old URLs\n"; exit;
    default: throw new RuntimeException('Unknown generation fixture mode.');
}
$app = CompiledTranslations::application('en');
$actual = CompiledAssets::client('/', 'en');
$components = CompiledAssets::components();
if ($expectedSource) {
    $assert($app === null && $actual === null && $components === null, 'All compiled readers must fall back together: ' . $mode);
    try { TinyCat\Support\CompiledAssets::scripts('/'); throw new RuntimeException('Missing build triggered HTTP-style source compilation.'); }
    catch (TinyCat\Http\HttpException $error) { $assert($error->status === 503, 'Client delivery reports an unavailable build instead of compiling.'); }
    $assert(!is_dir($root . '/storage/cache/assets'), 'No asset cache is generated by a failed read.');
} else {
    $assert($actual !== null && $app === TinyCat\Support\TranslationSources::catalog('en')
        && $components === TinyCat\Core\Ui\Components::withFreshTemplates(TinyCat\Core\Ui\Components::templates(...)), 'Complete release retains compiled fast paths.');
}
echo 'PASS inventory admission ' . $mode . "\n";
