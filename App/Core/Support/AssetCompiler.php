<?php
declare(strict_types=1);

namespace TinyCat\Support;

use RuntimeException;
use TinyCat\Core\Modules\{Resources, StartupIndex};
use TinyCat\Core\Ui\Admin\Definitions;
use TinyCat\Core\Ui\Components;
use TinyCat\Core\Updates\Cleanup;
use TinyCat\Core\Updates\Manager;

/** One compiler for signed releases and locally prepared module selections. */
final class AssetCompiler
{
    /** Explicit administrator/CLI rebuild; restore the previous build if compilation fails.
     * @return array<string, mixed> */
    public static function regenerate(): array
    {
        $result = Manager::runLifecycle(static function (): array {
            self::rebuild();
            return ['assets' => 'built'];
        }, false, static function (): void { self::php(); }, rollbackOnFailure: true);
        // The build committed and released deployment admission; use the same
        // bounded retirement as scheduled cleanup, never prune a failed build.
        $cleanup = ['changed' => 0, 'has_more' => true];
        // A saved numeric cursor may finish after files were inserted before it.
        // Confirm a full pass from the reset cursor, and settle any removals.
        $verifyFullPass = true;
        for ($pass = 0; $pass < 20 && $cleanup['has_more']; $pass++) {
            $batch = Cleanup::run(5000);
            $cleanup['changed'] += $batch['changed'];
            $cleanup['has_more'] = $batch['has_more'] || $batch['changed'] > 0 || $verifyFullPass;
            if (!$batch['has_more']) {
                $verifyFullPass = false;
            }
        }
        return $result + ['cleanup' => $cleanup];
    }

    /** Rebuild in a fresh worker, including when a running updater still holds old PHP classes.
     * The caller owns the existing deployment lock, maintenance and rollback journal.
     * @param array<string, string>|null $selection */
    public static function rebuild(?array $selection = null, ?string $version = null): void
    {
        $root = Paths::basePath();
        $php = self::php();
        $code = <<<'PHP'
        define('TINYCAT', true);
        require $argv[1] . '/App/Core/Runtime/autoload.php';
        $input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
        if ($input['version'] !== null && $input['version'] !== \TinyCat\Support\Version::CURRENT) { throw new \RuntimeException('Asset build version does not match installed sources.'); }
        if ($input['selection'] !== null) {
            $selection = \TinyCat\Core\Modules\Loader::availableSelection($argv[1], $input['selection']);
            $modules = \TinyCat\Core\Modules\Loader::fromSelection($argv[1], $selection);
            \TinyCat\Core\Modules\Resources::configure($modules->catalog);
        }
        try { \TinyCat\Support\AssetCompiler::publish(); }
        catch (\Throwable $error) { fwrite(STDERR, $error->getMessage() . "\n"); exit(1); }
        PHP;
        $process = proc_open([$php, '-d', 'opcache.enable_cli=0', '-r', $code, $root], [0 => ['pipe', 'r'], 1 => ['file', 'php://stderr', 'a'], 2 => ['pipe', 'w']], $pipes, $root);
        if (!is_resource($process)) {
            throw new RuntimeException('Cannot start the asset build worker.');
        }
        $input = json_encode(['selection' => $selection, 'version' => $version], JSON_THROW_ON_ERROR);
        $written = fwrite($pipes[0], $input);
        fclose($pipes[0]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0 || $written !== strlen($input)) {
            throw new RuntimeException('Asset build failed. ' . trim((string) $error));
        }
    }

    /** Publish hashed files first and the manifest last; never mutate an old output.
     * Deployments exclude cleanup through the common updater lock. */
    public static function publish(): void
    {
        $files = self::compile();
        $index = 'assets/build/manifest.json';
        $manifest = $files[$index];
        foreach (array_keys($files) as $relative) {
            $target = Paths::basePath($relative);
            for ($parent = $target; $parent !== dirname($parent); $parent = dirname($parent)) {
                if (is_link($parent)) {
                    throw new RuntimeException('Asset output contains a symbolic link.');
                }
            }
        }
        unset($files[$index]);
        Manager::recordPackageBuildOutputs(array_keys($files));
        foreach ($files as $relative => $content) {
            $target = Paths::basePath($relative);
            if (is_file($target) && file_get_contents($target) === $content) {
                continue;
            }
            if (!Storage::write($target, $content, 0644)) {
                throw new RuntimeException('Cannot publish asset build: ' . $relative);
            }
        }
        if (is_link(Paths::basePath($index)) || !Storage::write(Paths::basePath($index), $manifest, 0644)) {
            throw new RuntimeException('Cannot publish asset manifest.');
        }
    }

    /** Build diagnostics only. HTTP resolves a single locale via the same reader.
     * @param array<string, string> $files
     * @return array<string, array<mixed>> */
    public static function inspectClients(array $files): array
    {
        $manifest = json_decode($files['assets/build/manifest.json'], true, 512, JSON_THROW_ON_ERROR);
        $clients = $manifest['clients'];
        foreach ($clients as $path => $client) {
            foreach (array_keys($manifest['translations']['packages']) as $locale) {
                if (!is_string($locale)) { throw new RuntimeException('Invalid language key in build.'); }
                $selected = \TinyCat\Core\Modules\DeploymentIdentity::localizedClient($manifest, $path, $locale, $files)
                    ?? throw new RuntimeException("Invalid client index: $path ($locale)");
                foreach (['catalogs', 'catalog_variants', 'deferred'] as $key) {
                    if (isset($selected[$key][$locale])) {
                        $clients[$path][$key][$locale] = $selected[$key][$locale];
                    }
                }
            }
        }
        return $clients;
    }

    /** @param array<string, array<string, array<string, string>>>|null $catalogs
     * @return array<string, string> */
    public static function compile(?array $catalogs = null): array
    {
        return self::assemble($catalogs, true);
    }

    /** @param array<string, array<string, array<string, string>>> $catalogs */
    public static function validate(array $catalogs): void
    {
        self::assemble($catalogs, false);
    }

    /** @param array<string, array<string, array<string, string>>>|null $catalogs
     * @return array<string, string> */
    private static function assemble(?array $catalogs, bool $output): array
    {
        $installed = $output && !Resources::isScoped() && is_file(Paths::basePath('App/distribution.json'));
        $compile = static function () use ($catalogs, $output, $installed): array {
            $languages = TranslationSources::packages();
            if ($catalogs === null) {
                $catalogs = [];
                foreach (array_keys($languages) as $locale) {
                    $catalogs[$locale] = ['app' => TranslationSources::catalog($locale)];
                }
            }
            $files = [];
            $runtimeCatalogs = [];
            $packages = Paths::basePath('App/module-packages.json');
            $packageRevision = is_file($packages) ? hash_file('sha256', $packages) : null;
            $server = ['server_components_packages' => $packageRevision, 'selection' => Resources::fingerprint(), 'packages' => $languages, 'catalogs' => []];
            foreach ($catalogs as $locale => $catalog) {
                // Preserve template order as well as content; all sources were validated above.
                $emails = TranslationSources::channel('emails', $locale);
                if (!$output) { continue; }
                $source = "<?php\ndeclare(strict_types=1);\n\nreturn " . var_export(['app' => $catalog['app'], 'emails' => $emails], true) . ";\n";
                $runtimeCatalogs[$locale] = ['app' => $catalog['app'], 'emails' => $emails];
                $name = $locale . '.' . substr(hash('sha256', $source), 0, 24) . '.php';
                $files['App/Core/Support/compiled/' . $name] = $source;
                $server['catalogs'][$locale] = $name;
                foreach (['message' => 'public.language_available', 'action' => 'public.language_switch', 'close' => 'common.close'] as $field => $key) {
                    if (isset($catalog['app'][$key])) {
                        $server['suggestions'][$locale][$field] = $catalog['app'][$key];
                    }
                }
            }
            $manifest = ['selection' => Resources::fingerprint(), 'assets' => [], 'clients' => []];
            $templates = Components::templates();
            if ($output) {
                $components = "<?php\ndeclare(strict_types=1);\n\nreturn " . var_export($templates, true) . ";\n";
                $componentName = 'components.' . substr(hash('sha256', $components), 0, 24) . '.php';
                $files['App/Core/Support/compiled/' . $componentName] = $components;
                $manifest['server_components'] = $componentName;
            }
            $manifest['server_components_packages'] = $packageRevision;
            $emit = static function (string $prefix, string $source, string $type = 'js') use (&$files, $output): string {
                if (!$output) { return '/assets/build/' . $prefix . '.' . $type; }
                $relative = 'assets/build/' . $prefix . '.' . substr(hash('sha256', $source), 0, 24) . '.' . $type;
                $files[$relative] = $source;
                return '/' . $relative;
            };
            $minified = [];
            $variants = static function (string $prefix, string $source, string $type = 'js') use ($emit, &$minified, $output): array {
                if (!$output) {
                    $url = $emit($prefix, $source, $type);
                    return ['raw' => $url, 'min' => $url];
                }
                $key = $type . ':' . hash('sha256', $source);
                $minified[$key] ??= $type === 'js' ? Minifier::minifyJavaScript($source) : Minifier::minifyCss($source);
                return ['raw' => $emit($prefix, $source, $type), 'min' => $emit($prefix . '-min', $minified[$key], $type)];
            };
            $runtimeSources = AssetGraph::order(['App/Core/Ui/assets/runtime/component-renderer.js']);
            $runtime = $variants('runtime', AssetGraph::javascript($runtimeSources));
            $dependencies = [];
            $asset = static function (string $path) use (&$asset, &$manifest, $emit, $variants, &$dependencies): string {
                if (isset($manifest['assets'][$path])) {
                    $dependencies[$manifest['assets'][$path]['raw']] = true;
                    return $manifest['assets'][$path]['raw'];
                }
                $type = pathinfo($path, PATHINFO_EXTENSION);
                $source = match ($type) {
                    'css' => AssetGraph::stylesheet([$path], $asset),
                    'js' => AssetGraph::javascript(AssetGraph::order([$path])),
                    default => AssetGraph::read($path),
                };
                if (in_array($type, ['css', 'js'], true)) {
                    $output = $variants('standalone-' . pathinfo($path, PATHINFO_FILENAME), $source, $type);
                } else {
                    $url = $emit('asset-' . pathinfo($path, PATHINFO_FILENAME), $source, $type);
                    $output = ['raw' => $url, 'min' => $url];
                }
                $manifest['assets'][$path] = $output;
                $dependencies[$output['raw']] = true;
                return $output['raw'];
            };
            foreach (ClientAssets::standalone() as $path) {
                $asset($path);
            }
            $indexes = [];
            foreach (ClientAssets::scopes() as $path) {
                $dependencies = [];
                $client = [
                    'runtime' => $runtime,
                    'app' => $variants('app', AssetGraph::javascript(AssetGraph::order(ClientAssets::entries($path), $runtimeSources))),
                    'components' => $emit('components', self::componentScript($path), 'js'),
                    'styles' => $variants('styles', AssetGraph::stylesheet(ClientAssets::sourceStyles($path), $asset), 'css'),
                ];
                $editor = self::deferred($path);
                $editorStyle = null;
                $editorCode = null;
                if ($editor !== null) {
                    // Trigger metadata is identical across languages and minification variants.
                    $client['deferred_triggers'] = ['resources' => $editor['resources'], 'selectors' => $editor['selectors']];
                }
                foreach ($catalogs as $locale => $catalog) {
                    $baseLabels = ClientAssets::catalog($path, $locale, $catalog['app']);
                    $catalogScript = 'window.TinyCat.i18n.register(' . self::encode($locale) . ',' . self::encode((object) $baseLabels) . ');';
                    if ($editor === null) {
                        $indexes[$locale][$path]['catalog'] = $emit('i18n-' . $locale, $catalogScript, 'js');
                        continue;
                    }
                    $labels = array_diff_key(ClientAssets::catalog($path, $locale, $catalog['app'], true), $baseLabels);
                    // The prefix and translations are already compact JSON statements.
                    // Only the trailing editor code needs tokenizing, once per distinct source.
                    $header = $editor['prefix'] . 'window.TinyCat.i18n.register(' . self::encode($locale) . ',' . self::encode((object) $labels) . ');';
                    $editorCode ??= $output ? ($minified['js:' . hash('sha256', $editor['suffix'])] ??= Minifier::minifyJavaScript($editor['suffix'])) : '';
                    $scriptVariants = [
                        'raw' => $emit('editors-' . $locale, $header . $editor['suffix'], 'js'),
                        'min' => $emit('editors-' . $locale . '-min', $header . $editorCode, 'js'),
                    ];
                    if ($editor['styles'] !== []) {
                        $editorStyle ??= $variants('editor-styles', AssetGraph::stylesheet($editor['styles'], $asset), 'css');
                    }
                    $client['editor_styles'] = $editorStyle;
                    $indexes[$locale][$path]['scripts'] = $scriptVariants;
                    foreach (['raw', 'min'] as $js) {
                        foreach (['raw', 'min'] as $css) {
                            $key = $js . '-' . $css;
                            $urls = ['script' => $scriptVariants[$js], 'style' => $editorStyle[$css] ?? null];
                            $selected = $client['deferred_triggers'] + $urls;
                            $indexes[$locale][$path]['variants'][$key] = $emit('i18n-' . $locale, $catalogScript . 'window.TinyCat.deferredAssets=' . self::encode($selected) . ';', 'js');
                        }
                    }
                }
                $client['dependencies'] = array_keys($dependencies);
                $manifest['clients'][$path] = $client;
            }
            if (!$output) { return []; }
            // Publish immutable per-language indexes before the single generation pointer.
            foreach ($indexes as $locale => $scopes) {
                $manifest['locale_indexes'][$locale] = $emit('locale-' . $locale, self::encode($scopes), 'json');
            }
            if ($installed) {
                $startup = StartupIndex::build();
                if ($startup !== null) {
                    $bytes = self::encode($startup);
                    $name = 'startup.' . substr(hash('sha256', $bytes), 0, 24) . '.json';
                    $files['App/Core/Support/compiled/' . $name] = $bytes;
                    $manifest['startup_index'] = $name;
                }
            }
            // Hash one canonical build before its generation is added to either index.
            $generation = hash('sha256', serialize([$files, $manifest, $templates, $runtimeCatalogs, $languages, $server['selection'], $packageRevision]));
            $manifest['generation'] = $server['generation'] = $generation;
            $manifest['version'] = $server['version'] = Version::CURRENT;
            $manifest['translations'] = $server;
            $files['assets/build/manifest.json'] = self::encode($manifest);
            ksort($files);
            return $files;
        };
        $clients = static fn (): array => ClientAssets::withBuildCache($compile);
        $assets = static fn (): array => AssetGraph::withSnapshot($clients);
        return Resources::withCatalog(Resources::catalog(), static fn (): array => TranslationSources::withSnapshot($assets, reuse: $catalogs !== null));
    }

    public static function componentScript(string $path): string
    {
        $administration = Definitions::all($path);
        return 'window.TinyCat.components.register(' . self::encode((object) ClientAssets::definitions($path)) . ');'
            . ($administration !== [] ? 'window.TinyCat.adminDefinitions=' . self::encode((object) $administration) . ';' : '')
            . 'window.TinyCat.api.registerMessages(' . self::encode((object) ClientAssets::messages($path)) . ');';
    }

    private static function php(): string
    {
        if (!function_exists('proc_open')) {
            throw new RuntimeException('Asset building requires proc_open.');
        }
        if (PHP_SAPI === 'cli') {
            return PHP_BINARY;
        }
        $name = '/php' . (PHP_OS_FAMILY === 'Windows' ? '.exe' : '');
        foreach ([dirname((string) php_ini_loaded_file()), PHP_BINDIR, dirname((string) ini_get('extension_dir'))] as $directory) {
            if (is_file($directory . $name)) {
                return $directory . $name;
            }
        }
        throw new RuntimeException('Asset building requires PHP CLI alongside web PHP.');
    }

    /** Prepare the locale-independent part of the additive editor payload.
     * @return array{resources: list<string>, selectors: list<string>, prefix: string, suffix: string, styles: list<string>}|null
     */
    private static function deferred(string $path): ?array
    {
        $resources = [];
        $selectors = [];
        foreach (ClientAssets::features($path, true) as $feature) {
            if (!isset($feature['defer'])) {
                continue;
            }
            foreach (['resources', 'selectors'] as $kind) {
                $values = $feature['defer'][$kind] ?? [];
                if (!is_array($values) || !array_is_list($values)) {
                    throw new RuntimeException('Invalid deferred asset triggers.');
                }
                foreach ($values as $value) {
                    if (!is_string($value) || $value === '') {
                        throw new RuntimeException('Invalid deferred asset trigger.');
                    }
                    if ($kind === 'resources') {
                        if (!str_starts_with($value, '/api/') || str_contains($value, '?') || str_contains($value, '#')) {
                            throw new RuntimeException('Deferred resources require API path prefixes.');
                        }
                        $resources[] = $value;
                    } else {
                        $selectors[] = $value;
                    }
                }
            }
        }
        if ($resources === [] && $selectors === []) {
            return null;
        }
        $definitions = array_diff_key(ClientAssets::definitions($path, true), ClientAssets::definitions($path));
        $messages = array_diff_key(ClientAssets::messages($path, true), ClientAssets::messages($path));
        return [
            'resources' => array_values(array_unique($resources)),
            'selectors' => array_values(array_unique($selectors)),
            'prefix' => 'window.TinyCat.components.register(' . self::encode((object) $definitions) . ');',
            'suffix' => 'window.TinyCat.api.registerMessages(' . self::encode((object) $messages) . ');'
                . AssetGraph::javascript(AssetGraph::order(ClientAssets::entries($path, true), AssetGraph::order(ClientAssets::entries($path)))),
            'styles' => array_values(array_diff(ClientAssets::sourceStyles($path, true), ClientAssets::sourceStyles($path))),
        ];
    }

    private static function encode(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }
}
