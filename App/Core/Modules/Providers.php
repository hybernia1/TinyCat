<?php
declare(strict_types=1);

namespace TinyCat\Core\Modules;

use TinyCat\Core\Tasks\Schema;
use TinyCat\Core\Ui\Admin\Definitions;
use TinyCat\Database\Connection;
use TinyCat\Database\ModuleSchemas;
use TinyCat\Http\Api;
use TinyCat\Http\Router;

/** Runtime support is explicit; future provider kinds must not be silently ignored. */
final class Providers
{
    private static ?Catalog $startupCatalog = null;
    /** @var \WeakMap<Definition, true>|null */
    private static ?\WeakMap $validated = null;
    /** @var \WeakMap<Catalog, array{schemas: array<string, ModuleSchema>, owners: array<string, string>}>|null */
    private static ?\WeakMap $schemas = null;
    private static int $revision = -1;

    /** Successful checks are reusable only during one startup and selection revision.
     * @template T
     * @param callable(): T $action
     * @return T */
    public static function duringStartup(Catalog $catalog, callable $action): mixed
    {
        if (self::$startupCatalog === $catalog) {
            return $action();
        }
        $previous = [self::$startupCatalog, self::$validated, self::$schemas, self::$revision];
        self::$startupCatalog = $catalog;
        self::$validated = new \WeakMap();
        self::$schemas = new \WeakMap();
        self::$revision = Resources::revision();
        try {
            return $action();
        } finally {
            [self::$startupCatalog, self::$validated, self::$schemas, self::$revision] = $previous;
        }
    }

    public static function assertDistributable(Catalog $catalog): void
    {
        foreach ($catalog->definitions() as $definition) {
            if ($definition->manifest !== null && !str_contains(str_replace('\\', '/', $definition->manifest), '/App/Modules/')) {
                throw new \RuntimeException('Distributed manifest modules must use a private App/Modules source root.');
            }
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
                    $navigation = Definitions::menu($definition);
                    $bundles[$definition->id] = new Contributions(...array_replace(get_object_vars($bundle), ['navigation' => [...$bundle->navigation, $navigation]]));
                }
            }
            return $bundles;
        });
    }

    /** @return array<string, ModuleSchema> */
    public static function schemas(Catalog $catalog): array
    {
        return self::schemaPlan($catalog)['schemas'];
    }

    /** @return array{schemas: array<string, ModuleSchema>, owners: array<string, string>} */
    public static function schemaPlan(Catalog $catalog): array
    {
        self::refreshValidation();
        if (self::$schemas !== null && isset(self::$schemas[$catalog])) {
            return self::$schemas[$catalog];
        }
        $schemas = ModuleAutoload::withCatalog($catalog, static function () use ($catalog): array {
            $schemas = [];
            $owners = [];
            $ids = [];
            foreach ($catalog->definitions() as $definition) {
                self::validate($definition);
                if (!isset($definition->providers['schema'])) {
                    continue;
                }
                $provider = self::provider($definition, 'schema', ProvidesSchemas::class);
                $streams = $provider::schemas();
                foreach ($streams as $stream => $schema) {
                    if (preg_match('/^[a-z][a-z0-9.-]+$/D', $stream) !== 1) {
                        throw new \InvalidArgumentException('Invalid schema stream ID.');
                    }
                    if (isset($schemas[$stream])) {
                        throw new \InvalidArgumentException('Duplicate schema stream: ' . $stream);
                    }
                    foreach ([...$schema->migrations, ...($schema->baseline !== null ? [$schema->baseline] : [])] as $migration) {
                        if ($migration->file !== null) {
                            $file = realpath($migration->file);
                            $root = $definition->resources['migrations'] ?? null;
                            if ($file === false || !is_file($file) || !is_readable($file) || $root === null || !ModuleAutoload::inside($file, $root) || pathinfo($file, PATHINFO_EXTENSION) !== 'php') {
                                throw new \InvalidArgumentException('Migration is outside its declared module resources.');
                            }
                        }
                        if (isset($ids[$migration->id])) {
                            throw new \InvalidArgumentException('Duplicate module migration ID: ' . $migration->id);
                        }
                        $ids[$migration->id] = true;
                    }
                    $schemas[$stream] = $schema;
                    $owners[$stream] = $definition->id;
                }
            }
            if (isset($schemas['tinycat.support']) && $catalog->has('tinycat.support') && $catalog->get($owners['tinycat.support'])->manifest !== null) {
                throw new \InvalidArgumentException('Duplicate schema stream: tinycat.support');
            }
            if (!isset($schemas['tinycat.support']) && $catalog->has('tinycat.support') && isset($catalog->get('tinycat.support')->resources['migrations'])) {
                $schemas = ['tinycat.support' => Schema::schema($catalog->get('tinycat.support')->root)] + $schemas;
                $owners = ['tinycat.support' => 'tinycat.support'] + $owners;
            }
            return ['schemas' => $schemas, 'owners' => $owners];
        });
        if (self::$schemas !== null) {
            self::$schemas[$catalog] = $schemas;
        }
        return $schemas;
    }

    public static function routes(Catalog $catalog, Api $api): void
    {
        $plan = self::schemaPlan($catalog);
        $schemas = [];
        foreach ($plan['schemas'] as $id => $schema) {
            if ($schema->gateRoutes) {
                $schemas[$plan['owners'][$id]][$id] = $schema;
            }
        }
        ModuleAutoload::withCatalog($catalog, static function () use ($catalog, $api, $schemas): void {
            foreach ($catalog->definitions() as $definition) {
                if (isset($definition->providers['routes'])) {
                    $owned = $schemas[$definition->id] ?? [];
                    $moduleApi = $owned !== []
                        ? $api->whenReady(static fn (): bool => ModuleSchemas::ready(Connection::get(), $owned))
                        : $api;
                    $class = self::provider($definition, 'routes', Module::class);
                    if ($definition->httpNamespace !== null) {
                        $moduleApi = $moduleApi->forModule($definition->httpNamespace, $definition->legacyReadRoutes);
                    }
                    Router::registerModule(static function () use ($class, $moduleApi, $definition): void {
                        $class::register($moduleApi);
                        Definitions::register($definition);
                    }, $definition->httpNamespace, $definition->legacyReadRoutes);
                }
            }
        });
    }

    /** @param class-string $class */
    public static function verifyOwnership(Definition $definition, string $class): void
    {
        $file = (new \ReflectionClass($class))->getFileName();
        $root = realpath($definition->root . ($definition->manifest === null ? '' : '/src'));
        if ($file === false || $root === false || !ModuleAutoload::inside($file, $root)) {
            throw new \InvalidArgumentException('Provider code does not belong to its module.');
        }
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
            foreach ($catalog->definitions() as $definition) {
                self::validate($definition);
            }
        });
    }

    /** @return array<string, string> Historical schema stream => current owner. */
    public static function schemaOwners(Catalog $catalog): array
    {
        return self::schemaPlan($catalog)['owners'];
    }

    private static function refreshValidation(): void
    {
        if (self::$startupCatalog !== null && self::$revision !== Resources::revision()) {
            self::$validated = new \WeakMap();
            self::$schemas = new \WeakMap();
            self::$revision = Resources::revision();
        }
    }

    private static function validate(Definition $definition): void
    {
        self::refreshValidation();
        if (self::$validated !== null && isset(self::$validated[$definition])) {
            return;
        }
        if (array_diff(array_keys($definition->providers), array_keys(Definition::PROVIDER_TYPES)) !== []) {
            throw new \InvalidArgumentException('Unsupported runtime provider kind: ' . $definition->id);
        }
        $namespace = strtolower($definition->namespace);
        foreach (['tinycat\\core\\', 'tinycat\\support\\', 'tinycat\\http\\', 'tinycat\\database\\'] as $reserved) {
            if ($definition->manifest !== null && str_starts_with($namespace, $reserved)) {
                throw new \InvalidArgumentException('Manifest module uses a reserved core namespace.');
            }
        }
        $sourcePath = $definition->root . ($definition->manifest === null ? '' : '/src');
        if (($definition->providers !== [] || $definition->exports !== []) && !is_dir($sourcePath)) {
            throw new \InvalidArgumentException('Module source directory is missing.');
        }
        $source = realpath($sourcePath);
        if ($definition->manifest !== null && $source !== false && !ModuleAutoload::inside($source, $definition->root)) {
            throw new \InvalidArgumentException('Module source directory escapes its root.');
        }
        $interfaces = Definition::PROVIDER_TYPES;
        foreach ($definition->providers as $kind => $class) {
            self::provider($definition, $kind, $interfaces[$kind]);
        }
        if (self::$validated !== null) {
            self::$validated[$definition] = true;
        }
    }

    /** @template T of object
     * @param class-string<T> $interface
     * @return class-string<T> */
    private static function provider(Definition $definition, string $kind, string $interface): string
    {
        $class = $definition->providers[$kind];
        if (!is_subclass_of($class, $interface)) {
            throw new \InvalidArgumentException('Invalid ' . $kind . ' provider: ' . $class);
        }
        self::refreshValidation();
        if (self::$validated !== null && isset(self::$validated[$definition])) {
            return $class;
        }
        self::verifyOwnership($definition, $class);
        return $class;
    }
}
