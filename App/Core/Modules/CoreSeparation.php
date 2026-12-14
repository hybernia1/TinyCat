<?php
declare(strict_types=1);

namespace TinyCat\Core\Modules;

use TinyCat\Core\Updates\Manager;
use TinyCat\Database\{Connection, ModuleSchemas};
use TinyCat\Support\{Paths, Storage, Version};

/** Explicit local ownership handoff after installing the bridge in the original channel. */
final class CoreSeparation
{
    /** @return array<string, mixed> */
    public static function apply(string $expectedProduct): array
    {
        return ModulePackage::workspace(static function () use ($expectedProduct): array {
            $root = Paths::basePath();
            $descriptor = $root . '/App/distribution.json';
            $before = [];
            foreach (['App/distribution.json', PackageRegistry::FILE, 'storage/deployment.json'] as $path) {
                $before[$path] = is_file($root . '/' . $path) ? hash_file('sha256', $root . '/' . $path) : null;
            }
            $original = (string) file_get_contents($descriptor);
            $base = Distribution::validate(json_decode($original, true, 512, JSON_THROW_ON_ERROR));
            $state = Deployment::read($root);
            if ($base['product'] !== $expectedProduct || $expectedProduct === 'tinycat.core' || $state === null
                || $state['product'] !== $expectedProduct || $state['version'] !== Version::CURRENT) {
                throw new \RuntimeException('Select the installed original product after completing its bridge update.');
            }
            Deployment::selection($root, []);
            $packages = PackageRegistry::read($root);
            $effective = PackageRegistry::extend($root, $base, $packages);
            $schemas = Distribution::schemas($effective, $root, $state['installed']);
            if (!ModuleSchemas::ready(Connection::get(), $schemas)) {
                throw new \RuntimeException('Complete all installed schema upgrades before separating core.');
            }
            $core = Distribution::describe($root, 'tinycat.core', [], []);
            $next = $packages;
            foreach ($base['selection'] as $id => $binding) {
                $package = PackageRegistry::capture($root, $id, $effective['selection'], Version::CURRENT);
                $owned = array_filter($base['schemas'], static fn (string $stream): bool => $base['schemaOwners'][$stream] === $id, ARRAY_FILTER_USE_KEY);
                if ($package['schemas'] !== $owned) {
                    throw new \RuntimeException('Installed module schema differs from its distribution: ' . $id);
                }
                $next[$id] = $package;
            }
            $plan = PackageRegistry::extend($root, $core, $next);
            Distribution::selection($plan, $state['active']);
            if (array_diff($state['installed'], array_keys($plan['selection'])) !== []) {
                throw new \RuntimeException('Core separation cannot discard an installed owner.');
            }
            $stage = ModulePackage::stage();
            $files = [];
            try {
                $metadata = [
                    'App/distribution.json' => json_encode($core, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n",
                    PackageRegistry::FILE => PackageRegistry::encode($next),
                ];
                foreach ($metadata as $path => $bytes) {
                    if (strlen($bytes) > 4194304 || !Storage::write($stage . '/' . $path, $bytes)) {
                        throw new \RuntimeException('Cannot stage core separation metadata.');
                    }
                    $files[$path] = hash('sha256', $bytes);
                }
                return Manager::runLifecycle(static function () use ($root, $plan, $state): array {
                    // Maintenance and the recovery journal protect this intermediate state.
                    // The fresh compiler worker must see a matching product in all metadata.
                    $target = $state;
                    $target['product'] = 'tinycat.core';
                    if (!Storage::write($root . '/storage/deployment.json', json_encode($target, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n")) {
                        throw new \RuntimeException('Cannot stage the separated deployment.');
                    }
                    Deployment::write($root, $plan, $state['active'], $state['installed'], Version::CURRENT);
                    return ['product' => 'tinycat.core', 'installed' => $state['installed'], 'active' => $state['active']];
                }, true, static function () use ($root, $before, $base, $next): void {
                    foreach ($before as $path => $hash) {
                        $file = $root . '/' . $path;
                        if ((is_file($file) ? hash_file('sha256', $file) : null) !== $hash) {
                            throw new \RuntimeException('Deployment changed during core separation; retry.');
                        }
                    }
                    foreach (array_keys($base['selection']) as $id) {
                        $package = $next[$id];
                        foreach ($package['files'] as $path => $hash) {
                            $file = $root . '/App/Modules/' . $package['directory'] . '/' . $path;
                            if (!is_file($file) || is_link($file) || hash_file('sha256', $file) !== $hash) {
                                throw new \RuntimeException('Module sources changed during core separation; retry.');
                            }
                        }
                    }
                }, ['stage' => $stage, 'files' => $files, 'delete' => []]);
            } finally {
                ModulePackage::cleanup($stage);
            }
        });
    }
}
