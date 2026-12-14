<?php
declare(strict_types=1);

/** Development entry for the canonical module skeleton and existing core validators. */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
define('TINYCAT', true);
require_once __DIR__ . '/../../App/Core/Runtime/autoload.php';

use TinyCat\Core\Modules\Definition;
use TinyCat\Core\Modules\Loader;
use TinyCat\Core\Modules\ModuleAutoload;
use TinyCat\Core\Modules\Providers;
use TinyCat\Core\Modules\Resources;

try {
    [$script, $command, $name] = array_pad($argv, 3, '');
    if (count($argv) !== 3 || !in_array($command, ['create', 'check'], true) || preg_match('/^[A-Z][A-Za-z0-9]*$/D', $name) !== 1) { throw new InvalidArgumentException('Use php tools/modules/module.php create|check Name'); }
    $root = dirname(__DIR__, 2); $relative = 'modules/' . $name; $directory = $root . '/' . $relative;
    if ($command === 'create') {
        if (is_link($root . '/modules') || (is_dir($root . '/modules') && !ModuleAutoload::inside(realpath($root . '/modules') ?: '', $root))) { throw new RuntimeException('Canonical module sources must stay inside the checkout.'); }
        if (file_exists($directory)) { throw new RuntimeException('Module directory already exists.'); }
        $segment = strtolower(preg_replace('/(?<!^)[A-Z]/', '-$0', $name) ?? $name);
        $manifest = ['format' => 2, 'coreApi' => 3, 'id' => 'example.' . strtolower($name), 'namespace' => 'TinyCat\\' . $name . '\\', 'httpNamespace' => $segment, 'providers' => ['routes']];
        Definition::httpNamespace($segment);
        $source = <<<'PHP'
<?php
declare(strict_types=1);

namespace TinyCat\EXAMPLE;

use TinyCat\Core\Modules\Module as ModuleContract;
use TinyCat\Core\Ui\Page;
use TinyCat\Http\Api;
use TinyCat\Http\Router;

final class Module implements ModuleContract
{
    public static function register(Api $api): void
    {
        Router::route('GET', '/SEGMENT', static function (): void {
            Page::render(['title' => 'EXAMPLE', 'current' => '/SEGMENT', 'public' => true, 'surface' => 'public'], '<p>EXAMPLE</p>');
        }, publicWeb: true);
    }
}
PHP;
        if (!mkdir($directory . '/src', 0775, true)
            || file_put_contents($directory . '/module.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n") === false
            || file_put_contents($directory . '/src/Module.php', str_replace(['EXAMPLE', 'SEGMENT'], [$name, $segment], $source) . "\n") === false) { throw new RuntimeException('Cannot create module skeleton.'); }
        echo 'Created ' . $relative . "; the module remains inactive. Run check, then prepare before explicit installation/activation.\n";
    } else {
        require_once __DIR__ . '/../support/module-sources.php';
        \TinyCat\Tools\ModuleSources::prepare($root);
        $definition = Definition::fromManifest($directory . '/module.json');
        $selection = \TinyCat\Core\Modules\SourceModules::selection($root, $definition->id);
        $loader = Loader::fromSelection($root, $selection);
        Resources::withCatalog($loader->catalog, static function () use ($loader): void {
            Providers::validateAll($loader->catalog);
            $loader->registries();
            $loader->register(new \TinyCat\Http\Api());
            \TinyCat\Core\Ui\Admin\Definitions::all();
            \TinyCat\Support\ClientAssets::withBuildCache(static function (): void {
                foreach (\TinyCat\Support\ClientAssets::scopes() as $path) {
                    \TinyCat\Support\AssetGraph::order(\TinyCat\Support\ClientAssets::entries($path));
                    \TinyCat\Support\AssetGraph::stylesheet(\TinyCat\Support\ClientAssets::sourceStyles($path));
                    \TinyCat\Support\ClientAssets::definitions($path);
                }
            });
            ModuleAutoload::withCatalog($loader->catalog, static function () use ($loader): void {
                foreach ($loader->catalog->definitions() as $owner) {
                    foreach ($owner->admin as $entry) {
                        $callback = $entry['handler'] ?? $entry['load'];
                        $handler = new ReflectionMethod($callback);
                        $source = $handler->getFileName(); $base = realpath($owner->root . '/src');
                        if (!$handler->isPublic() || !$handler->isStatic() || $handler->getNumberOfRequiredParameters() !== 0 || $source === false || $base === false || !ModuleAutoload::inside($source, $base)) { throw new RuntimeException('Invalid module page handler: ' . $callback); }
                    }
                }
            });
        });
        echo 'PASS ' . $definition->id . ": metadata, providers, registrations, admin handlers and asset references; no installation or operational callbacks.\n";
    }
} catch (Throwable $error) { fwrite(STDERR, $error->getMessage() . "\n"); exit(1); }
