<?php
declare(strict_types=1);

namespace TinyCat\Core\Modules;

use TinyCat\Core\Modules\Catalog;
use TinyCat\Core\Modules\Definition;
use TinyCat\Core\Modules\Contributions;
use TinyCat\Core\Modules\ModuleSchema;
use TinyCat\Core\Modules\ProvidesContributions;
use TinyCat\Core\Modules\ProvidesSchemas;
use TinyCat\Http\Api;
use TinyCat\Core\Modules\Module;

/** Runtime support is explicit; future provider kinds must not be silently ignored. */
final class Providers
{
    private static ?Catalog $startupCatalog = null;
    /** @var \WeakMap<Definition, true>|null */
    private static ?\WeakMap $validated = null;
    /** @var \WeakMap<Definition, array<string, true>>|null */
    private static ?\WeakMap $ownership = null;
    /** @var \WeakMap<Definition, array<string, ModuleSchema>>|null */
    private static ?\WeakMap $streams = null;
    /** @var \WeakMap<Catalog, array<string, ModuleSchema>>|null */
    private static ?\WeakMap $schemas = null;
    private static int $revision = -1;

    /** Successful checks are reusable only during one startup and selection revision.
     * @template T
     * @param callable(): T $action
     * @return T */
    public static function duringStartup(Catalog $catalog, callable $action): mixed
    {
        if (self::$startupCatalog === $catalog) { return $action(); }
        $previous = [self::$startupCatalog, self::$validated, self::$ownership, self::$streams, self::$schemas, self::$revision];
        self::$startupCatalog = $catalog;
        self::$validated = new \WeakMap(); self::$ownership = new \WeakMap();
        self::$streams = new \WeakMap(); self::$schemas = new \WeakMap();
        self::$revision = Resources::revision();
        try { return $action(); }
        finally { [self::$startupCatalog, self::$validated, self::$ownership, self::$streams, self::$schemas, self::$revision] = $previous; }
    }

    private static function refreshValidation(): void
    {
        if (self::$startupCatalog !== null && self::$revision !== Resources::revision()) {
            self::$validated = new \WeakMap(); self::$ownership = new \WeakMap();
            self::$streams = new \WeakMap(); self::$schemas = new \WeakMap();
            self::$revision = Resources::revision();
        }
    }
    public static function assertDistributable(Catalog $catalog): void
    {
        foreach ($catalog->definitions() as $definition) {
            if ($definition->manifest !== null && !str_contains(str_replace('\\', '/', $definition->manifest), '/App/Modules/')) { throw new \RuntimeException('Distributed manifest modules must use a private App/Modules source root.'); }
        }
    }

    /** @return array<string, Contributions> */
    public static function contributions(Catalog $catalog): array
    {
        return ModuleAutoload::withCatalog($catalog, static function () use ($catalog): array {
            $bundles = [];
            foreach ($catalog->definitions() as $definition) {
                self::validate($definition);
                if (isset($definition->providers['contributions'])) {
                    $class = self::provider($definition, 'contributions', ProvidesContributions::class);
                    $bundles[$definition->id] = $class::contributions();
                }
                if ($definition->menu !== null) {
                    $bundle = $bundles[$definition->id] ?? new Contributions();
                    $navigation = new NavigationItem($definition->id . '.admin', static function () use ($definition): array {
                        $entries = array_filter($definition->admin, static fn (array $entry): bool => isset($entry['menu']));
                        uasort($entries, static fn (array $a, array $b): int => $a['menu'] <=> $b['menu']);
                        return ['icon' => $definition->menu['icon'], 'label' => \TinyCat\Support\Localization::t($definition->menu['title']),
                            'children' => array_map(\TinyCat\Core\Ui\Admin\Definitions::navigation(...), array_keys($entries))];
                    }, $definition->menu['order']);
                    $bundles[$definition->id] = new Contributions(...array_replace(get_object_vars($bundle), ['navigation' => [...$bundle->navigation, $navigation]]));
                }
                if (isset($definition->providers['routes'])) { self::provider($definition, 'routes', Module::class); }
            }
            return $bundles;
        });
    }

    /** @return array<string, ModuleSchema> */
    public static function schemas(Catalog $catalog): array
    {
        self::refreshValidation();
        if (self::$schemas !== null && isset(self::$schemas[$catalog])) { return self::$schemas[$catalog]; }
        $schemas = ModuleAutoload::withCatalog($catalog, static function () use ($catalog): array {
            $schemas = []; $ids = [];
            if ($catalog->has('tinycat.support') && isset($catalog->get('tinycat.support')->resources['migrations'])) { $schemas['tinycat.support'] = \TinyCat\Core\Tasks\Schema::schema($catalog->get('tinycat.support')->root); }
            foreach ($catalog->definitions() as $definition) {
                self::validate($definition);
                if (!isset($definition->providers['schema'])) { continue; }
                $streams = self::streams($definition);
                foreach ($streams as $stream => $schema) {
                if (preg_match('/^[a-z][a-z0-9.-]+$/D', $stream) !== 1) { throw new \InvalidArgumentException('Invalid schema stream ID.'); }
                if (isset($schemas[$stream])) { throw new \InvalidArgumentException('Duplicate schema stream: ' . $stream); }
                foreach ([...$schema->migrations, ...($schema->baseline !== null ? [$schema->baseline] : [])] as $migration) {
                    if ($migration->file !== null) {
                        $file = realpath($migration->file);
                        $root = $definition->resources['migrations'] ?? null;
                        if ($file === false || !is_file($file) || !is_readable($file) || $root === null || !ModuleAutoload::inside($file, $root) || pathinfo($file, PATHINFO_EXTENSION) !== 'php') { throw new \InvalidArgumentException('Migration is outside its declared module resources.'); }
                    }
                    if (isset($ids[$migration->id])) { throw new \InvalidArgumentException('Duplicate module migration ID: ' . $migration->id); }
                    $ids[$migration->id] = true;
                }
                $schemas[$stream] = $schema;
                }
            }
            return $schemas;
        });
        if (self::$schemas !== null) { self::$schemas[$catalog] = $schemas; }
        return $schemas;
    }

    public static function routes(Catalog $catalog, Api $api): void
    {
        $schemas = array_filter(self::schemas($catalog), static fn (ModuleSchema $schema): bool => $schema->gateRoutes);
        $owners = self::schemaOwners($catalog);
        ModuleAutoload::withCatalog($catalog, static function () use ($catalog, $api, $schemas, $owners): void {
            foreach ($catalog->definitions() as $definition) {
                if (isset($definition->providers['routes'])) {
                    $owned = array_filter($schemas, static fn (string $id): bool => ($owners[$id] ?? null) === $definition->id, ARRAY_FILTER_USE_KEY);
                    $moduleApi = $owned !== []
                        ? $api->whenReady(static fn (): bool => \TinyCat\Database\ModuleSchemas::ready(\TinyCat\Database\Connection::get(), $owned))
                        : $api;
                    $class = self::provider($definition, 'routes', Module::class);
                    if ($definition->httpNamespace !== null) { $moduleApi = $moduleApi->forModule($definition->httpNamespace, $definition->legacyReadRoutes); }
                    \TinyCat\Http\Router::registerModule(static function () use ($class, $moduleApi, $definition): void {
                        $class::register($moduleApi);
                        foreach ($definition->admin as $id => $entry) {
                            if (!isset($entry['path'])) { continue; }
                            \TinyCat\Http\Router::route('GET', $entry['path'], static function () use ($id, $entry, $definition): void {
                                \TinyCat\Core\Identity\Access::require_admin();
                                $handler = $entry['handler'] ?? $entry['load'];
                                [$handlerClass] = explode('::', $handler);
                                if (!class_exists($handlerClass) || !is_callable($handler)) { throw new \InvalidArgumentException('Invalid admin page handler.'); }
                                self::verifyOwnership($definition, $handlerClass);
                                if (isset($entry['load'])) { \TinyCat\Core\Ui\Admin\Definitions::page($id, $handler()); }
                                else { $handler(); }
                            });
                        }
                    }, $definition->httpNamespace, $definition->legacyReadRoutes);
                }
            }
        });
    }

    private static function validate(Definition $definition): void
    {
        self::refreshValidation();
        if (self::$validated !== null && isset(self::$validated[$definition])) { return; }
        if (array_diff(array_keys($definition->providers), array_keys(Definition::PROVIDER_TYPES)) !== []) { throw new \InvalidArgumentException('Unsupported runtime provider kind: ' . $definition->id); }
        $namespace = strtolower($definition->namespace);
        foreach (['tinycat\\core\\', 'tinycat\\support\\', 'tinycat\\http\\', 'tinycat\\database\\'] as $reserved) {
            if ($definition->manifest !== null && str_starts_with($namespace, $reserved)) { throw new \InvalidArgumentException('Manifest module uses a reserved core namespace.'); }
        }
        $sourcePath = $definition->root . ($definition->manifest === null ? '' : '/src');
        if (($definition->providers !== [] || $definition->exports !== []) && !is_dir($sourcePath)) { throw new \InvalidArgumentException('Module source directory is missing.'); }
        $source = realpath($sourcePath);
        if ($definition->manifest !== null && $source !== false && !ModuleAutoload::inside($source, $definition->root)) { throw new \InvalidArgumentException('Module source directory escapes its root.'); }
        $interfaces = Definition::PROVIDER_TYPES;
        foreach ($definition->providers as $kind => $class) { self::provider($definition, $kind, $interfaces[$kind]); }
        if (self::$validated !== null) { self::$validated[$definition] = true; }
    }

    /** @template T of object
     * @param class-string<T> $interface
     * @return class-string<T> */
    private static function provider(Definition $definition, string $kind, string $interface): string
    {
        $class = $definition->providers[$kind];
        if (!is_subclass_of($class, $interface)) { throw new \InvalidArgumentException('Invalid ' . $kind . ' provider: ' . $class); }
        self::refreshValidation();
        if (self::$ownership !== null && isset(self::$ownership[$definition][$kind])) { return $class; }
        self::verifyOwnership($definition, $class);
        if (self::$ownership !== null) { self::$ownership[$definition] = (self::$ownership[$definition] ?? []) + [$kind => true]; }
        return $class;
    }

    /** @param class-string $class */
    private static function verifyOwnership(Definition $definition, string $class): void
    {
        $file = (new \ReflectionClass($class))->getFileName();
        $root = realpath($definition->root . ($definition->manifest === null ? '' : '/src'));
        if ($file === false || $root === false || !ModuleAutoload::inside($file, $root)) { throw new \InvalidArgumentException('Provider code does not belong to its module.'); }
    }

    /** @template T of object
     * @param class-string<T> $interface
     * @return class-string<T> */
    public static function checked(Definition $definition, string $kind, string $interface): string
    {
        self::validate($definition);
        return self::provider($definition, $kind, $interface);
    }

    public static function validateAll(Catalog $catalog): void
    {
        ModuleAutoload::withCatalog($catalog, static function () use ($catalog): void {
            foreach ($catalog->definitions() as $definition) { self::validate($definition); }
        });
    }

    /** @return array<string, string> Historical schema stream => current owner. */
    public static function schemaOwners(Catalog $catalog): array
    {
        return ModuleAutoload::withCatalog($catalog, static function () use ($catalog): array {
            $owners = ['tinycat.support' => 'tinycat.support'];
            foreach ($catalog->definitions() as $definition) {
                if (!isset($definition->providers['schema'])) { continue; }
                $class = $definition->providers['schema'];
                self::validate($definition);
                $ids = array_keys(self::streams($definition));
                foreach ($ids as $id) {
                    if (isset($owners[$id])) { throw new \InvalidArgumentException('Duplicate schema stream owner.'); }
                    $owners[$id] = $definition->id;
                }
            }
            return $owners;
        });
    }

    /** @return array<string, ModuleSchema> */
    private static function streams(Definition $definition): array
    {
        $provider = self::provider($definition, 'schema', ProvidesSchemas::class);
        if (self::$streams !== null && isset(self::$streams[$definition])) { return self::$streams[$definition]; }
        $streams = $provider::schemas();
        if (self::$streams !== null) { self::$streams[$definition] = $streams; }
        return $streams;
    }
}
