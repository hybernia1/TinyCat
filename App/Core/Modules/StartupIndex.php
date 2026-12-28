<?php
declare(strict_types=1);

namespace TinyCat\Core\Modules;

use TinyCat\Core\Ui\Admin\Definitions;
use TinyCat\Support\{Paths, Version};

/** Optional data-only projection for installed requests. Never used for deployment decisions. */
final class StartupIndex
{
    /** Called only by the installed asset publisher under deployment admission.
     * @return array<string, mixed>|null */
    public static function build(): ?array
    {
        $root = Paths::basePath();
        $plan = Distribution::read($root);
        if ($plan === null) {
            return null;
        }
        $catalog = Resources::catalog();
        $active = [];
        foreach ($catalog->definitions() as $owner) {
            if ($owner->manifest !== null) {
                $active[] = $owner->id;
            }
        }
        $selection = Distribution::selection($plan, $active);
        $inventory = SourceModules::inventory($root);
        $manifests = [];
        if ($inventory['errors'] === [] && count($inventory['selection']) > count($selection)) {
            foreach ($inventory['selection'] as $binding) {
                $digest = hash_file('sha256', $root . '/' . $binding);
                if ($digest === false) { return null; }
                $manifests[$binding] = $digest;
            }
        }
        return [
            'format' => 1,
            'manifests' => $manifests,
            'php' => PHP_VERSION,
            'packages' => is_file($root . '/' . PackageRegistry::FILE) ? hash_file('sha256', $root . '/' . PackageRegistry::FILE) : null,
            'product' => $plan['product'],
            'distribution' => hash_file('sha256', $root . '/App/distribution.json'),
            'framework' => hash_file('sha256', $root . '/App/Core/services.json'),
            'available' => array_keys($plan['selection']),
            'selection' => $selection,
            'admin_sources' => self::adminSources($catalog),
            'admin' => Definitions::all(),
        ];
    }

    /** @return array{selection: array<string, string>, manifests: array<string, string>, admin_sources: string, admin: array<string, array<string, mixed>>}|null */
    public static function read(string $root): ?array
    {
        if ($root !== Paths::basePath() || !is_file($root . '/App/distribution.json')) {
            return null;
        }
        $manifest = DeploymentIdentity::release()['assets'];
        $name = $manifest['startup_index'] ?? null;
        if (!is_string($name) || !preg_match('/^startup\.([a-f0-9]{24})\.json$/D', $name, $match)
            || ($manifest['version'] ?? null) !== Version::CURRENT) {
            return null;
        }
        $file = $root . '/App/Core/Support/compiled/' . $name;
        $packages = $root . '/' . PackageRegistry::FILE;
        if (!is_file($file) || is_link($file) || is_link($packages)
            || (is_file($packages) && filesize($packages) > PackageRegistry::MAX_BYTES)) {
            return null;
        }
        $bytes = file_get_contents($file);
        if ($bytes === false || substr(hash('sha256', $bytes), 0, 24) !== $match[1]) {
            return null;
        }
        $index = json_decode($bytes, true);
        $state = Deployment::read($root);
        if ($state === null || ($index['format'] ?? null) !== 1 || ($index['php'] ?? null) !== PHP_VERSION
            || ($index['packages'] ?? null) !== ($manifest['server_components_packages'] ?? null)
            || !is_array($index['manifests'] ?? null) || !is_array($index['available'] ?? null) || !is_array($index['admin'] ?? null)
            || !is_string($index['admin_sources'] ?? null) || $state['product'] !== ($index['product'] ?? null)
            || $state['version'] !== Version::CURRENT || !is_array($index['selection'] ?? null)
            || array_diff($state['installed'], $index['available']) !== []
            || count($state['active']) !== count($index['selection'])
            || array_diff($state['active'], array_keys($index['selection'])) !== []
            || Resources::fingerprint($index['selection']) !== ($manifest['selection'] ?? null)
            || !self::matches($root . '/App/distribution.json', $index['distribution'] ?? false)
            || !self::matches($root . '/App/Core/services.json', $index['framework'] ?? false)
            || !self::matches($packages, $manifest['server_components_packages'] ?? null)) {
            return null;
        }
        return $index;
    }

    private static function matches(string $file, mixed $expected): bool
    {
        if ($expected === null) { return !is_file($file); }
        return is_string($expected) && is_file($file) && hash_file('sha256', $file) === $expected;
    }

    /** Admin lists combine framework assets and the active owners' live manifests. */
    public static function adminSources(Catalog $catalog): string
    {
        $sources = [];
        foreach ($catalog->definitions() as $owner) {
            $file = $owner->resources['assets'] ?? null;
            $sources[$owner->id] = [$owner->admin, $file !== null ? hash_file('sha256', $file) : null];
        }
        return hash('sha256', serialize($sources));
    }
}
