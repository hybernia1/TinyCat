<?php
declare(strict_types=1);

namespace TinyCat\Core\Modules;

use TinyCat\Core\Runtime\Framework;
use TinyCat\Database\ModuleSchemas;
use TinyCat\Support\Paths;

/** Signed product identity and module plan; parsing never loads staged PHP. */
final class Distribution
{
    /** An immutable snapshot of the last successful data-only validation. */
    private static ?string $validated = null;

    /** @param array<string, string> $selection
     * @param list<string>|null $active
     * @return array<string, mixed> */
    public static function describe(string $root, string $product, array $selection, ?array $active = null): array
    {
        $available = Loader::fromSelection($root, $selection);
        $active ??= array_keys($selection);
        $profiles = self::profiles($available);
        $required = $profiles[$product]['required'] ?? [];
        if (($profiles[$product]['legacy'] ?? false) !== false) {
            throw new \RuntimeException('Distribution profiles require current owner schemas.');
        }
        $schemaPlan = Providers::schemaPlan($available->catalog);
        $schemas = $schemaPlan['schemas'];
        $schemaOwners = $schemaPlan['owners'];
        $records = [];
        $owners = [];
        $format = 3;
        foreach ($schemas as $id => $schema) {
            $migrations = [];
            $owner = $schemaOwners[$id] ?? $id;
            foreach ($schema->tables as $table) {
                if (isset($owners[$table])) {
                    throw new \RuntimeException('Duplicate module table owner: ' . $table);
                }
                $owners[$table] = $owner;
            }
            foreach ($schema->migrations as $migration) {
                if ($migration->file === null) {
                    $format = 4;
                    $migrations[] = ['version' => $migration->version, 'id' => $migration->id, 'file' => null, 'checksum' => ModuleSchemas::migrationChecksum($migration)];
                    continue;
                }
                $file = realpath($migration->file);
                $base = realpath($root);
                if ($file === false || $base === false || !ModuleAutoload::inside($file, $base)) {
                    throw new \RuntimeException('Migration must belong to the distribution.');
                }
                $path = str_replace('\\', '/', substr($file, strlen($base) + 1));
                $migrations[] = ['version' => $migration->version, 'id' => $migration->id, 'file' => $path, 'checksum' => ModuleSchemas::checksum($file)];
            }
            $records[$id] = ['version' => $schema->version, 'tables' => $schema->tables, 'migrations' => $migrations];
            if (($source = $schema->baseline) !== null) {
                if ($source->file === null) {
                    throw new \RuntimeException('A fresh operation requires executable source.');
                }
                $file = realpath($source->file);
                $base = realpath($root);
                if ($file === false || $base === false || !ModuleAutoload::inside($file, $base)) {
                    throw new \RuntimeException('Fresh schema must belong to the distribution.');
                }
                $records[$id]['fresh'] = ['version' => $source->version, 'id' => $source->id, 'file' => str_replace('\\', '/', substr($file, strlen($base) + 1)), 'checksum' => ModuleSchemas::checksum($file)];
            }
        }
        // Every mandatory schema is ready before an optional owner's data conversion.
        $frameworkRecords = array_filter($records, static function (string $id) use ($schemaOwners, $available): bool {
            $owner = $schemaOwners[$id] ?? $id;
            return $available->catalog->has($owner) && $available->catalog->get($owner)->manifest === null;
        }, ARRAY_FILTER_USE_KEY);
        $records = $frameworkRecords + array_diff_key($records, $frameworkRecords);
        $requires = [];
        foreach ($selection as $id => $binding) {
            $requires[$id] = $available->catalog->get($id)->requires;
            if (str_ends_with($binding, '.json') && !str_starts_with(str_replace('\\', '/', $binding), 'App/Modules/')) {
                throw new \RuntimeException('Distributed manifest modules belong under App/Modules/.');
            }
        }
        $plan = ['format' => $format, 'product' => $product, 'selection' => $selection, 'active' => $active, 'required' => $required, 'requires' => $requires, 'schemas' => $records, 'legacy' => false, 'artifact' => $profiles[$product]['artifact'] ?? $product, 'schemaOwners' => array_intersect_key($schemaOwners, $records), 'framework' => Framework::CAPABILITIES];
        return self::validate($plan);
    }

    /** @param array<mixed> $data
     * @return array<string, mixed> */
    public static function validate(array $data): array
    {
        array_walk_recursive($data, static function (mixed $value): void {
            if (is_object($value) || is_resource($value)) {
                throw new \RuntimeException('Distribution descriptors contain data only.');
            }
        });
        $snapshot = serialize($data);
        if (self::$validated === $snapshot) {
            return $data;
        }
        if (array_diff(array_keys($data), ['format', 'product', 'selection', 'active', 'required', 'requires', 'schemas', 'legacy', 'artifact', 'framework', 'schemaOwners']) !== []) {
            throw new \RuntimeException('Unknown distribution field.');
        }
        if (isset($data['artifact']) && (!is_string($data['artifact']) || preg_match('/^[a-z][a-z0-9.-]*$/D', $data['artifact']) !== 1)) {
            throw new \RuntimeException('Invalid artifact name.');
        }
        $technical = Framework::CAPABILITIES;
        if (!in_array($data['format'] ?? null, [3, 4], true) || !is_string($data['product'] ?? null) || preg_match('/^[a-z][a-z0-9-]*(?:\.[a-z][a-z0-9-]*)+$/D', $data['product']) !== 1 || ($data['legacy'] ?? null) !== false) {
            throw new \RuntimeException('Invalid distribution identity; use a completed current framework installation.');
        }
        if (($data['framework'] ?? null) !== $technical || !is_array($data['schemaOwners'] ?? null)) {
            throw new \RuntimeException('Invalid mandatory framework declaration.');
        }
        if (($data['required'] ?? null) !== []) {
            throw new \RuntimeException('Functional modules must remain optional.');
        }
        foreach (['selection', 'active', 'required', 'requires', 'schemas'] as $key) {
            if (!is_array($data[$key] ?? null)) {
                throw new \RuntimeException('Invalid distribution field: ' . $key);
            }
        }
        $selection = $data['selection'];
        foreach ($selection as $id => $binding) {
            if (!is_string($id) || in_array($id, $technical, true) || preg_match('/^[a-z][a-z0-9.-]+$/D', $id) !== 1 || !is_string($binding) || $binding === '') {
                throw new \RuntimeException('Invalid distribution module binding.');
            }
            if (preg_match('~^App/Modules/(?:[A-Za-z0-9_-]+/)+[A-Za-z0-9_.-]+\.json$~D', $binding) !== 1) {
                throw new \RuntimeException('Invalid packaged module location.');
            }
            if (!is_array($data['requires'][$id] ?? null)) {
                throw new \RuntimeException('Missing module dependencies.');
            }
            foreach ($data['requires'][$id] as $dependency) {
                if (!is_string($dependency) || (!isset($selection[$dependency]) && !in_array($dependency, $technical, true))) {
                    throw new \RuntimeException('Unknown module dependency.');
                }
            }
        }
        if (array_diff(array_keys($data['requires']), array_keys($selection)) !== []) {
            throw new \RuntimeException('Dependencies declare an unavailable module.');
        }
        foreach (['active', 'required'] as $key) {
            if (!array_is_list($data[$key])) {
                throw new \RuntimeException('Module IDs must be lists.');
            }
            $seen = [];
            foreach ($data[$key] as $id) {
                if (!is_string($id) || !isset($selection[$id]) || isset($seen[$id])) {
                    throw new \RuntimeException('Unknown or duplicate module ID.');
                } $seen[$id] = true;
            }
        }
        if (array_diff($data['required'], $data['active']) !== []) {
            throw new \RuntimeException('Required product modules cannot be deactivated.');
        }
        foreach ($data['active'] as $id) {
            if (array_diff($data['requires'][$id], [...$data['active'], ...$technical]) !== []) {
                throw new \RuntimeException('Active module dependencies are incomplete: ' . $id);
            }
        }
        $remaining = $data['requires'];
        $resolved = $technical;
        while ($remaining !== []) {
            $ready = null;
            foreach ($remaining as $id => $dependencies) {
                if (array_diff($dependencies, $resolved) === []) {
                    $ready = $id;
                    break;
                }
            }
            if ($ready === null) {
                throw new \RuntimeException('Cyclic distribution dependencies.');
            }
            $resolved[] = $ready;
            unset($remaining[$ready]);
        }
        foreach ($data['schemas'] as $id => $schema) {
            $owner = $data['schemaOwners'][$id] ?? null;
            if (!is_string($id) || preg_match('/^[a-z][a-z0-9.-]+$/D', $id) !== 1 || !is_string($owner) || (!isset($selection[$owner]) && !in_array($owner, $technical, true)) || !is_array($schema) || !is_int($schema['version'] ?? null) || !is_array($schema['tables'] ?? null) || !is_array($schema['migrations'] ?? null)) {
                throw new \RuntimeException('Invalid module schema plan.');
            }
            $migrations = [];
            foreach ($schema['migrations'] as $migration) {
                if (!is_array($migration) || !is_int($migration['version'] ?? null) || !is_string($migration['id'] ?? null) || !array_key_exists('file', $migration) || !is_string($migration['checksum'] ?? null) || preg_match('/^[a-f0-9]{64}$/D', $migration['checksum']) !== 1) {
                    throw new \RuntimeException('Invalid module migration plan.');
                }
                if ($migration['file'] === null) {
                    if ($data['format'] !== 4) {
                        throw new \RuntimeException('Archived migration history requires distribution format 4.');
                    }
                } else {
                    if (!is_string($migration['file']) || preg_match('~^App/[A-Za-z0-9_./-]+\.php$~D', $migration['file']) !== 1 || array_intersect(explode('/', $migration['file']), ['.', '..']) !== []) {
                        throw new \RuntimeException('Invalid module migration source.');
                    }
                    $binding = $selection[$owner] ?? '';
                    $prefix = in_array($owner, $technical, true) ? 'App/Core/' : dirname($binding) . '/';
                    if (!str_starts_with($migration['file'], $prefix)) {
                        throw new \RuntimeException('Migration belongs to another module.');
                    }
                }
                $migrations[] = new SchemaMigration($migration['version'], $migration['id'], $migration['file'], $migration['checksum']);
            }
            if (array_key_exists('legacy', $schema)) {
                throw new \RuntimeException('Historical schema adoption is no longer supported.');
            }
            $tables = self::strings($schema['tables']);
            $baseline = null;
            if (isset($schema['fresh'])) {
                $fresh = $schema['fresh'];
                if (!is_array($fresh) || !is_int($fresh['version'] ?? null) || !is_string($fresh['id'] ?? null) || !is_string($fresh['file'] ?? null) || !is_string($fresh['checksum'] ?? null)
                    || preg_match('~^App/[A-Za-z0-9_./-]+\.php$~D', $fresh['file']) !== 1 || array_intersect(explode('/', $fresh['file']), ['.', '..']) !== [] || preg_match('/^[a-f0-9]{64}$/D', $fresh['checksum']) !== 1 || preg_match('/^[a-z][a-z0-9_.-]+$/D', $fresh['id']) !== 1) {
                    throw new \RuntimeException('Invalid fresh schema plan.');
                }
                $binding = $selection[$owner] ?? '';
                $prefix = in_array($owner, $technical, true) ? 'App/Core/' : dirname($binding) . '/';
                if (!str_starts_with($fresh['file'], $prefix)) {
                    throw new \RuntimeException('Fresh schema belongs to another owner.');
                }
                $baseline = new SchemaMigration($fresh['version'], $fresh['id'], $fresh['file']);
            }
            new ModuleSchema($schema['version'], $tables, $migrations, $baseline);
        }
        if (array_diff(array_keys($data['schemaOwners']), array_keys($data['schemas'])) !== []) {
            throw new \RuntimeException('Unknown schema ownership entry.');
        }
        self::$validated = $snapshot;
        return $data;
    }

    /** @return list<string> */
    public static function strings(mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new \RuntimeException('Expected a list of strings.');
        }
        $strings = [];
        foreach ($value as $item) {
            if (!is_string($item) || $item === '') {
                throw new \RuntimeException('Expected a nonempty string.');
            } $strings[] = $item;
        }
        return $strings;
    }

    /** @param array<string, array<string, mixed>>|null $packages
     * @return array<string, mixed>|null */
    public static function read(string $root, ?array $packages = null): ?array
    {
        $file = $root . '/App/distribution.json';
        if (!is_file($file)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data)) {
            throw new \RuntimeException('Invalid distribution descriptor.');
        }
        return PackageRegistry::extend($root, self::validate($data), $packages);
    }

    /** Add metadata for present modules without loading their PHP or installing schemas.
     * @param array<string, mixed> $plan
     * @param list<string> $ids
     * @return array<string, mixed> */
    public static function withDiscovered(string $root, array $plan, array $ids): array
    {
        $inventory = SourceModules::inventory($root);
        $selected = [];
        foreach ($ids as $id) {
            if (!isset($plan['selection'][$id]) && isset($inventory['selection'][$id])) {
                $selected += SourceModules::selection($root, $id, $inventory);
            }
        }
        foreach ($selected as $id => $binding) {
            if (isset($plan['selection'][$id])) {
                if ($plan['selection'][$id] !== $binding) {
                    throw new \RuntimeException('Module location differs from its recorded owner: ' . $id);
                }
                continue;
            }
            $plan['selection'][$id] = $binding;
            $plan['requires'][$id] = $inventory['definitions'][$id]->requires;
        }
        return self::validate($plan);
    }

    /** Validate verified staged metadata without loading any staged provider PHP.
     * @param array<string, mixed> $plan */
    public static function verifyArtifact(string $root, array $plan): void
    {
        $plan = self::validate($plan);
        if (self::read($root) !== $plan) {
            throw new \RuntimeException('Signed distribution and packaged descriptor differ.');
        }
        $modules = Loader::fromSelection($root, $plan['selection']);
        $framework = array_map(static fn (Definition $definition): string => $definition->id, array_values(array_filter($modules->catalog->definitions(), static fn (Definition $definition): bool => $definition->manifest === null)));
        if (array_diff($framework, $plan['framework']) !== [] || array_diff($plan['framework'], $framework) !== []) {
            throw new \RuntimeException('Packaged framework metadata is incomplete.');
        }
        foreach ($plan['schemas'] as $id => $schema) {
            $definition = $modules->catalog->get($plan['schemaOwners'][$id]);
            foreach ([...$schema['migrations'], ...(isset($schema['fresh']) ? [$schema['fresh']] : [])] as $migration) {
                if ($migration['file'] === null) {
                    continue;
                }
                $file = realpath($root . '/' . $migration['file']);
                $directory = $definition->resources['migrations'] ?? null;
                if ($file === false || $directory === null || !ModuleAutoload::inside($file, $directory)) {
                    throw new \RuntimeException('Packaged schema escapes its declared owner.');
                }
            }
        }
        foreach ($plan['selection'] as $id => $binding) {
            if ($modules->catalog->get($id)->requires !== $plan['requires'][$id]) {
                throw new \RuntimeException('Packaged dependency metadata differs from its module.');
            }
        }
    }

    /** @param array<string, mixed> $plan
     * @param list<string> $ids
     * @return array<string, string> */
    public static function selection(array $plan, array $ids): array
    {
        $plan['active'] = $ids;
        self::validate($plan);
        return array_filter($plan['selection'], static fn (string $id): bool => in_array($id, $ids, true), ARRAY_FILTER_USE_KEY);
    }

    /** @param array<string, mixed> $plan
     * @param list<string> $ids
     * @return list<string> */
    public static function activationIds(array $plan, array $ids, bool $activating): array
    {
        foreach ($ids as $id) {
            if (!isset($plan['selection'][$id])) {
                throw new \InvalidArgumentException('Unknown module: ' . $id);
            }
        }
        $result = array_values(array_unique($ids));
        if ($activating) {
            for ($index = 0; $index < count($result); $index++) {
                foreach ($plan['requires'][$result[$index]] as $dependency) {
                    if (isset($plan['selection'][$dependency]) && !in_array($dependency, $result, true)) {
                        $result[] = $dependency;
                    }
                }
            }
        }
        return $result;
    }

    /** Reconstruct only immutable migration files, never a cached provider class.
     * @param array<string, mixed> $plan
     * @param list<string> $ids
     * @return array<string, ModuleSchema> */
    public static function schemas(array $plan, string $root, array $ids, ?string $packageRoot = null): array
    {
        self::validate($plan);
        $schemas = [];
        $packages = null;
        foreach ($plan['schemas'] as $id => $record) {
            $owner = $plan['schemaOwners'][$id];
            if (!in_array($owner, $plan['framework'], true) && !in_array($owner, $ids, true)) {
                continue;
            }
            $sources = $record['migrations'];
            if (isset($record['fresh'])) {
                $sources[] = $record['fresh'];
            }
            $migrations = [];
            foreach ($sources as $item) {
                $file = $item['file'];
                if ($file !== null) {
                    $file = $root . '/' . $file;
                    if (!is_file($file) && $packageRoot !== null) {
                        $packages ??= PackageRegistry::read($packageRoot);
                        if (isset($packages[$owner])) {
                            $file = $packageRoot . '/' . $item['file'];
                        }
                    }
                    if (!is_file($file) || !hash_equals($item['checksum'], ModuleSchemas::checksum($file))) {
                        throw new \RuntimeException('Module schema integrity mismatch: ' . $id);
                    }
                }
                $migrations[] = new SchemaMigration($item['version'], $item['id'], $file, $item['checksum']);
            }
            $baseline = isset($record['fresh']) ? array_pop($migrations) : null;
            $schemas[$id] = new ModuleSchema($record['version'], $record['tables'], $migrations, $baseline);
        }
        return $schemas;
    }

    /** Without a source inventory this checks ownership, including retired deletion paths.
     * @param array<string, mixed> $plan
     * @param array{directories: list<string>, files: array<string, true>}|null $migrationSources */
    public static function includes(string $relative, array $plan, ?array $migrationSources = null): bool
    {
        if ($relative === PackageRegistry::FILE || str_starts_with($relative, 'App/Themes/')) {
            return false;
        }
        foreach ($migrationSources['directories'] ?? [] as $directory) {
            if (str_starts_with($relative, $directory)) {
                return isset($migrationSources['files'][$relative]);
            }
        }
        $roots = [];
        foreach ($plan['selection'] as $binding) {
            $roots[] = dirname($binding) . '/';
        }
        if (str_starts_with($relative, 'App/Modules/')) {
            return array_any($roots, static fn (string $root): bool => str_starts_with($relative, $root));
        }
        if (!str_contains($relative, '/') && str_ends_with($relative, '.php') && $relative !== 'index.php') {
            $catalog = Loader::fromSelection(Paths::basePath(), $plan['selection'])->catalog;
            return array_any($catalog->resources('entrypoints'), static fn (string $directory): bool => is_file($directory . '/' . $relative));
        }
        if (str_starts_with($relative, 'migrations/')) {
            return false;
        }
        return true;
    }

    /** The owner inventory bounds resources; the signed schema selects executable files.
     * @param array<string, mixed> $plan
     * @return array{directories: list<string>, files: array<string, true>} */
    public static function migrationSources(array $plan, string $root): array
    {
        $catalog = Loader::fromSelection($root, $plan['selection'])->catalog;
        $base = str_replace('\\', '/', realpath($root) ?: throw new \RuntimeException('Missing distribution root.')) . '/';
        $directories = [];
        $files = [];
        foreach ($catalog->resources('migrations') as $directory) {
            $directory = str_replace('\\', '/', $directory) . '/';
            if (!str_starts_with($directory, $base)) {
                throw new \RuntimeException('Migration resource escapes its distribution.');
            }
            $directories[] = substr($directory, strlen($base));
        }
        foreach ($plan['schemas'] as $schema) {
            foreach ([...$schema['migrations'], ...(isset($schema['fresh']) ? [$schema['fresh']] : [])] as $source) {
                if ($source['file'] !== null) {
                    $files[$source['file']] = true;
                }
            }
        }
        return ['directories' => array_values(array_unique($directories)), 'files' => $files];
    }

    /** @param array<string, mixed>|null $plan */
    public static function stem(string $product, ?array $plan = null): string
    {
        return $plan['artifact'] ?? self::profiles(Loader::load(Paths::basePath()))[$product]['artifact'] ?? $product;
    }

    /** @return array<string, array{product: string, legacy: bool, required: list<string>, artifact: string}> */
    public static function profiles(Loader $modules): array
    {
        $profiles = [];
        foreach ($modules->catalog->definitions() as $definition) {
            if ($definition->distribution === null) {
                continue;
            }
            $id = $definition->distribution['product'];
            if (isset($profiles[$id])) {
                throw new \InvalidArgumentException('Duplicate distribution profile.');
            }
            $profiles[$id] = $definition->distribution;
        }
        return $profiles;
    }
}
