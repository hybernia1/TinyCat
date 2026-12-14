<?php
declare(strict_types=1);

namespace TinyCat\Core\Modules;

use TinyCat\Support\Version;

/** Explicit local package ownership, independent of the signed core distribution. */
final class PackageRegistry
{
    public const FILE = 'App/module-packages.json';

    public const MAX_BYTES = 4194304;

    /** @param array<mixed> $packages */
    public static function encode(array $packages): string
    {
        return json_encode(['format' => 1, 'packages' => $packages], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    }

    /** @return array<string, array<string, mixed>> */
    public static function read(string $root): array
    {
        $file = $root . '/' . self::FILE;
        if (!is_file($file)) {
            return [];
        }
        if (is_link($file) || filesize($file) > self::MAX_BYTES) {
            throw new \RuntimeException('Invalid local module catalog.');
        }
        $data = json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($data) || ($data['format'] ?? null) !== 1 || !is_array($data['packages'] ?? null)) {
            throw new \RuntimeException('Invalid local module catalog.');
        }
        foreach ($data['packages'] as $id => $package) {
            if (!is_array($package) || ModulePackage::validate($package)['id'] !== $id) {
                throw new \RuntimeException('Invalid installed module package.');
            }
        }
        return $data['packages'];
    }

    /** Parsing never loads package PHP.
     * @param array<string, mixed> $plan
     * @param array<string, array<string, mixed>>|null $packages
     * @return array<string, mixed> */
    public static function extend(string $root, array $plan, ?array $packages = null): array
    {
        $packages ??= self::read($root);
        if ($packages === []) {
            return Distribution::validate($plan);
        }
        $tables = [];
        $frameworkSchemas = Loader::fromSelection($root, [])->schemas();
        foreach ($frameworkSchemas as $schema) {
            foreach ($schema->tables as $table) {
                $tables[$table] = true;
            }
        }
        foreach ($plan['schemas'] as $schema) {
            foreach ($schema['tables'] as $table) {
                $tables[$table] = true;
            }
        }
        foreach ($packages as $id => $package) {
            if ($package['format'] === 2) {
                $plan['format'] = 4;
            }
            if (isset($plan['selection'][$id])) {
                throw new \RuntimeException('An independently installed module conflicts with the distribution: ' . $id);
            }
            $binding = 'App/Modules/' . $package['directory'] . '/module.json';
            if (in_array($binding, $plan['selection'], true)) {
                throw new \RuntimeException('Module directory is already owned.');
            }
            $plan['selection'][$id] = $binding;
            $plan['requires'][$id] = $package['manifest']['requires'] ?? [];
            foreach ($package['schemas'] as $stream => $schema) {
                if (isset($plan['schemas'][$stream]) || isset($frameworkSchemas[$stream])) {
                    throw new \RuntimeException('Module migration stream is already owned: ' . $stream);
                }
                $plan['schemas'][$stream] = $schema;
                $plan['schemaOwners'][$stream] = $id;
                foreach ($schema['tables'] as $table) {
                    if (isset($tables[$table])) {
                        throw new \RuntimeException('Module table is already owned: ' . $table);
                    } $tables[$table] = true;
                }
            }
        }
        return Distribution::validate($plan);
    }

    /** Snapshot a manually copied module only during explicit activation.
     * @param array<string, string> $selection
     * @return array<string, mixed> */
    public static function capture(string $root, string $id, array $selection, string $version = '0.0.0', ?string $minimumCore = null, string $minimumPhp = '8.4.0'): array
    {
        $definition = Definition::fromManifest($root . '/' . $selection[$id]);
        $plan = Distribution::describe($root, 'tinycat.package', $selection, []);
        $schemas = array_filter($plan['schemas'], static fn (string $stream): bool => $plan['schemaOwners'][$stream] === $id, ARRAY_FILTER_USE_KEY);
        $migrationSources = Distribution::migrationSources($plan, $root);
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($definition->root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isLink()) {
                throw new \RuntimeException('Local modules cannot contain symbolic links.');
            }
            if (!$file->isFile()) {
                continue;
            }
            $path = str_replace('\\', '/', substr($file->getPathname(), strlen($definition->root) + 1));
            if ($path === 'package.json') {
                continue;
            }
            if (!Distribution::includes('App/Modules/' . basename($definition->root) . '/' . $path, $plan, $migrationSources)) {
                continue;
            }
            ModulePackage::path($path);
            $files[$path] = hash_file('sha256', $file->getPathname());
        }
        ksort($files);
        return ModulePackage::validate([
            'format' => array_any($schemas, static fn (array $schema): bool => array_any($schema['migrations'], static fn (array $migration): bool => $migration['file'] === null)) ? 2 : 1, 'kind' => 'tinycat-module', 'id' => $id,
            'directory' => basename($definition->root), 'version' => $version,
            'minimum_core' => $minimumCore ?? Version::CURRENT, 'minimum_php' => $minimumPhp,
            'manifest' => json_decode((string) file_get_contents($root . '/' . $selection[$id]), true, 64, JSON_THROW_ON_ERROR),
            'schemas' => $schemas, 'files' => $files,
        ]);
    }

    /** Core updates cannot replace independently owned module files.
     * @param list<string> $paths */
    public static function protect(string $root, array $paths): void
    {
        foreach (self::read($root) as $package) {
            $prefix = 'App/Modules/' . $package['directory'] . '/';
            foreach ($paths as $path) {
                if (str_starts_with($path, $prefix) || $path === self::FILE) {
                    throw new \RuntimeException('Core update overlaps an independently installed module.');
                }
            }
        }
    }
}
