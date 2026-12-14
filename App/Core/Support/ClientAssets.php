<?php
declare(strict_types=1);

namespace TinyCat\Support;

use RuntimeException;

use TinyCat\Core\Modules\Resources;
use TinyCat\Core\Ui\Admin\Definitions;
use TinyCat\Core\Ui\Components;
use TinyCat\Core\Ui\Surface;

/** Module-owned manifests select public client code, definitions and messages. */
final class ClientAssets
{
    private static int $selection = -1;
    /** @var array<string, list<array<mixed>>> */
    private static array $features = [];
    /** @var array<string, list<array<mixed>>> */
    private static array $manifests = [];
    /** @var array<string, array<string, mixed>>|null */
    private static ?array $buildDefinitions = null;
    /** @var array<string, array<string, bool>>|null */
    private static ?array $buildKeys = null;

    /**
     * @template T
     * @param callable(): T $build
     * @return T
     */
    public static function withBuildCache(callable $build): mixed
    {
        $features = self::$features;
        $manifests = self::$manifests;
        $definitions = self::$buildDefinitions;
        $keys = self::$buildKeys;
        $selection = self::$selection;
        self::$features = [];
        self::$manifests = [];
        self::$buildDefinitions = [];
        self::$buildKeys = [];
        try {
            return Components::withFreshTemplates($build);
        } finally {
            self::$features = $features;
            self::$manifests = $manifests;
            self::$buildDefinitions = $definitions;
            self::$buildKeys = $keys;
            self::$selection = $selection;
        }
    }

    /**
     * @return list<array<mixed>>
     */
    public static function features(?string $path, bool $complete = false): array
    {
        self::synchronize();
        if ($path === null) {
            return self::$features['@all'] ??= array_merge(...array_map(self::manifest(...), self::manifests()));
        }
        $cacheKey = $path . ($complete ? '@complete' : '');
        if (isset(self::$features[$cacheKey])) {
            return self::$features[$cacheKey];
        }
        $selected = [];
        $definitions = [];
        foreach (self::manifests() as $file) {
            foreach (self::manifest($file) as $feature) {
                if (isset($feature['id'])) {
                    $id = $feature['id'];
                    if (!is_string($id) || preg_match('/^[a-z][a-z0-9_.-]*$/D', $id) !== 1 || isset($definitions[$id])) {
                        throw new RuntimeException('Invalid or duplicate client feature: ' . $file);
                    }
                    $definitions[$id] = $feature;
                }
                foreach ($feature['routes'] ?? [] as $route) {
                    $matches = match ($route) {
                        '*' => true,
                        'access' => Surface::forPath($path) === Surface::Access,
                        'public' => Surface::forPath($path) === Surface::PublicWeb,
                        'admin' => Surface::forPath($path) === Surface::Administration,
                        default => $path === $route || str_starts_with($path, $route . '/'),
                    };
                    if ($matches) {
                        if ($complete || !isset($feature['defer'])) {
                            $selected[] = $feature;
                        } break;
                    }
                }
            }
        }
        $features = [];
        $loaded = [];
        $visiting = [];
        $visit = static function (array $feature) use (&$visit, &$features, &$loaded, &$visiting, $definitions): void {
            $id = $feature['id'] ?? null;
            if ($id !== null && isset($loaded[$id])) {
                return;
            }
            if ($id !== null && isset($visiting[$id])) {
                throw new RuntimeException('Cyclic client feature: ' . $id);
            }
            if ($id !== null) {
                $visiting[$id] = true;
            }
            foreach ($feature['uses'] ?? [] as $dependency) {
                if (!is_string($dependency) || !isset($definitions[$dependency])) {
                    throw new RuntimeException('Unknown client feature dependency.');
                }
                $visit($definitions[$dependency]);
            }
            $features[] = $feature;
            if ($id !== null) {
                unset($visiting[$id]);
                $loaded[$id] = true;
            }
        };
        foreach ($selected as $feature) {
            $visit($feature);
        }
        return self::$features[$cacheKey] = $features;
    }

    /** @return array<string, mixed> */
    public static function definitions(string $path, bool $complete = false): array
    {
        self::synchronize();
        if (self::$buildDefinitions !== null && isset(self::$buildDefinitions[$path . ($complete ? '@complete' : '')])) {
            return self::$buildDefinitions[$path . ($complete ? '@complete' : '')];
        }
        $roots = [];
        foreach (self::features($path, $complete) as $feature) {
            foreach ($feature['components'] ?? [] as $root) {
                $roots[] = (string) $root;
            }
            foreach ($feature['admin'] ?? [] as $definition) {
                foreach ([$definition['component'] ?? null, $definition['filter'] ?? null, $definition['editor']['fields'] ?? null, $definition['actions'] ?? null, $definition['frame'] ?? null] as $component) {
                    if (is_string($component) && $component !== '') {
                        $roots[] = $component;
                    }
                }
            }
        }
        $definitions = Components::select(array_values(array_unique($roots)));
        if (self::$buildDefinitions !== null) {
            self::$buildDefinitions[$path . ($complete ? '@complete' : '')] = $definitions;
        }
        return $definitions;
    }

    /**
     * @param array<string, string>|null $dictionary Validated source data during a build.
     * @return array<string, string>
     */
    public static function catalog(string $path, string $locale, ?array $dictionary = null, bool $complete = false): array
    {
        self::synchronize();
        $dictionary ??= Localization::catalog($locale);
        $keys = self::$buildKeys[$path . ($complete ? '@complete' : '')] ?? null;
        if ($keys === null) {
            $keys = array_fill_keys(Components::labels(self::definitions($path, $complete)), true);
            foreach (Definitions::all($path) as $definition) {
                foreach ([$definition['title'] ?? null, $definition['pageTitle'] ?? null, $definition['editor']['title'] ?? null, isset($definition['editor']) ? ($definition['editor']['submit'] ?? 'common.save') : null, isset($definition['editor']['management']) ? 'common.edit' : null] as $key) {
                    if (is_string($key)) {
                        $keys[$key] = true;
                    }
                }
            }
            foreach (self::features($path, $complete) as $feature) {
                foreach ($feature['translations'] ?? [] as $key) {
                    $keys[(string) $key] = true;
                }
                foreach ($feature['messages'] ?? [] as $key) {
                    $keys[(string) $key] = true;
                }
            }
            if (self::$buildKeys !== null) {
                self::$buildKeys[$path . ($complete ? '@complete' : '')] = $keys;
            }
        }
        $catalog = [];
        foreach ($keys as $key => $_) {
            if (!array_key_exists($key, $dictionary)) {
                throw new RuntimeException('Missing client translation: ' . $key);
            }
            $catalog[$key] = $dictionary[$key];
        }
        ksort($catalog);
        return $catalog;
    }

    /** @return array<string, string> Stable API code => module-owned translation identifier. */
    public static function messages(string $path, bool $complete = false): array
    {
        $messages = [];
        foreach (self::features($path, $complete) as $feature) {
            foreach ($feature['messages'] ?? [] as $code => $key) {
                if (isset($messages[$code]) && $messages[$code] !== $key) {
                    throw new RuntimeException('Conflicting API message code: ' . $code);
                }
                $messages[$code] = $key;
            }
        }
        ksort($messages);
        return $messages;
    }

    /** @return list<string> */
    public static function manifests(): array
    {
        return Resources::files('assets');
    }

    /** @return list<string> */
    public static function scopes(): array
    {
        $paths = ['/', '/admin', '/install', ...Surface::ACCESS_PATHS];
        foreach (self::manifests() as $file) {
            foreach (self::manifest($file) as $feature) {
                foreach ($feature['routes'] ?? [] as $route) {
                    if (str_starts_with($route, '/')) {
                        $paths[] = $route;
                    }
                }
            }
        }
        $paths = array_values(array_unique($paths));
        usort($paths, static fn (string $a, string $b): int => strlen($b) <=> strlen($a) ?: strcmp($a, $b));
        return $paths;
    }

    /** @return list<string> */
    public static function entries(string $path, bool $complete = false): array
    {
        $entries = [];
        foreach (self::features($path, $complete) as $feature) {
            foreach ($feature['entries'] ?? [] as $entry) {
                $entries[] = $entry;
            }
        }
        foreach (self::features($path, true) as $feature) {
            if (isset($feature['defer'])) {
                $entries[] = 'App/Core/Ui/assets/runtime/deferred.js';
                break;
            }
        }
        return array_values(array_unique([...$entries, 'App/Core/Ui/assets/bootstrap.js']));
    }

    /** @return list<string> */
    public static function sourceStyles(string $path, bool $complete = false): array
    {
        $styles = [];
        foreach (self::features($path, $complete) as $feature) {
            foreach ($feature['styles'] ?? [] as $style) {
                $styles[] = $style;
            }
        }
        return array_values(array_unique($styles));
    }

    /** @return list<string> */
    public static function standalone(): array
    {
        $sources = [];
        foreach (self::manifests() as $file) {
            foreach (self::manifest($file) as $feature) {
                foreach ($feature['standalone'] ?? [] as $source) {
                    AssetGraph::read($source);
                    if (!in_array(pathinfo($source, PATHINFO_EXTENSION), AssetGraph::TYPES, true)) {
                        throw new RuntimeException('Invalid standalone asset: ' . $source);
                    }
                    $sources[] = $source;
                }
            }
        }
        return array_values(array_unique($sources));
    }

    private static function synchronize(): void
    {
        $revision = Resources::revision();
        if (self::$selection === $revision) {
            return;
        }
        self::$features = [];
        self::$manifests = [];
        if (self::$buildDefinitions !== null) {
            self::$buildDefinitions = [];
        }
        if (self::$buildKeys !== null) {
            self::$buildKeys = [];
        }
        self::$selection = $revision;
    }

    /** One source snapshot per selection; explicit builds always read fresh manifests.
     * @return list<array<mixed>> */
    private static function manifest(string $file): array
    {
        self::synchronize();
        if (isset(self::$manifests[$file])) {
            return self::$manifests[$file];
        }
        $features = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        foreach (Resources::catalog()->definitions() as $owner) {
            if (($owner->resources['assets'] ?? null) !== $file || $owner->manifest === null) {
                continue;
            }
            foreach ($features as $feature) {
                if (isset($feature['admin'])) {
                    throw new RuntimeException('Declare module administration in module.json, not its asset manifest.');
                }
            }
            $automaticScopes = array_fill_keys(array_keys(array_filter($features, static fn (array $feature): bool => ($feature['routes'] ?? []) === [])), true);
            foreach ($owner->admin as $id => $definition) {
                $matches = array_keys(array_filter($features, static fn (array $feature): bool => ($feature['id'] ?? null) === $definition['assets']));
                if (count($matches) !== 1) {
                    throw new RuntimeException('Unknown or duplicate admin asset: ' . $definition['assets']);
                }
                $index = $matches[0];
                unset($definition['handler'], $definition['load'], $definition['assets'], $definition['menu']);
                $features[$index]['admin'][$id] = $definition;
                if (isset($definition['path'], $automaticScopes[$index])) {
                    $features[$index]['routes'][] = $definition['path'];
                }
            }
        }
        return self::$manifests[$file] = $features;
    }
}
