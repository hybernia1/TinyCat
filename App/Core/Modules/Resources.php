<?php
declare(strict_types=1);

namespace TinyCat\Core\Modules;

use TinyCat\Core\Runtime\Framework;
use TinyCat\Support\Paths;

/** The same explicit selection serves bootstrap, source readers and builds. */
final class Resources
{
    private static ?Catalog $default = null;
    private static ?Catalog $selected = null;
    private static ?string $selectedRoot = null;
    private static int $revision = 0;
    private static int $fingerprintRevision = -1;
    private static string $fingerprint = '';
    private static ?Registries $registries = null;
    private static int $registriesRevision = -1;

    public static function catalog(?string $root = null): Catalog
    {
        $root = realpath($root ?? Paths::basePath()) ?: throw new \InvalidArgumentException('Missing application root.');
        if (self::$selected !== null && $root === self::$selectedRoot) {
            return self::$selected;
        }
        if ($root === realpath(Paths::basePath())) {
            return self::$default ??= Loader::load($root)->catalog;
        }
        return Loader::load($root)->catalog;
    }

    public static function configure(Catalog $catalog): void
    {
        self::$default = $catalog;
        self::$revision++;
    }

    public static function revision(): int
    {
        return self::$revision;
    }

    public static function isScoped(): bool
    {
        return self::$selected !== null;
    }

    /** @param array<string, string>|null $selection Saved activation, or the current scoped catalog. */
    public static function fingerprint(?array $selection = null): string
    {
        if ($selection === null && self::$fingerprintRevision === self::$revision) {
            return self::$fingerprint;
        }
        $ids = $selection !== null ? [...Framework::CAPABILITIES, ...array_keys($selection)]
            : array_map(static fn (Definition $definition): string => $definition->id, self::catalog()->definitions());
        sort($ids, SORT_STRING);
        $fingerprint = hash('sha256', json_encode($ids, JSON_THROW_ON_ERROR));
        if ($selection === null) {
            self::$fingerprint = $fingerprint;
            self::$fingerprintRevision = self::$revision;
        }
        return $fingerprint;
    }

    public static function configureRegistries(Registries $registries): void
    {
        self::$registries = $registries;
        self::$registriesRevision = self::$revision;
    }

    public static function registries(): Registries
    {
        if (self::$registries === null || self::$registriesRevision !== self::$revision) {
            self::configureRegistries(new Registries(Providers::contributions(self::catalog())));
        }
        return self::$registries ?? throw new \LogicException('Registries were not configured.');
    }

    /** Build/test selection scope; no route or installation lifecycle is activated.
     * @template T
     * @param callable(): T $action
     * @return T */
    public static function withCatalog(Catalog $catalog, callable $action, ?string $root = null): mixed
    {
        $resolvedRoot = realpath($root ?? Paths::basePath()) ?: throw new \InvalidArgumentException('Missing application root.');
        $previous = self::$selected;
        $previousRoot = self::$selectedRoot;
        self::$selected = $catalog;
        self::$selectedRoot = $resolvedRoot;
        self::$revision++;
        try {
            return $action();
        } finally {
            self::$selected = $previous;
            self::$selectedRoot = $previousRoot;
            self::$revision++;
        }
    }

    /** Preserve 5.x source order: shared UI first, then lexical module paths.
     * @return list<string> */
    public static function files(string $kind, ?string $root = null): array
    {
        $paths = self::catalog($root)->resources($kind);
        $ui = $paths['tinycat.ui'] ?? null;
        unset($paths['tinycat.ui']);
        ksort($paths, SORT_STRING);
        return $ui === null ? array_values($paths) : [$ui, ...array_values($paths)];
    }

    /** @return array<string, string> Stable module ID/resource kind => selected source directory. */
    public static function translations(?string $root = null): array
    {
        $catalog = self::catalog($root);
        $directories = [];
        foreach (['translations', 'emails'] as $kind) {
            foreach ($catalog->resources($kind) as $id => $path) {
                $owner = $id . '/' . $kind;
                $directories[$owner] = str_replace('\\', '/', $path);
            }
        }
        ksort($directories);
        return $directories;
    }

    public static function ownsModuleAsset(string $absolute): bool
    {
        foreach (['assets', 'components'] as $kind) {
            foreach (self::files($kind) as $file) {
                $prefix = dirname($file) . DIRECTORY_SEPARATOR;
                if (PHP_OS_FAMILY === 'Windows' ? str_starts_with(strtolower($absolute), strtolower($prefix)) : str_starts_with($absolute, $prefix)) {
                    return true;
                }
            }
        }
        return false;
    }

    public static function translationDomain(string $owner, ?string $root = null): string
    {
        [$id, $kind] = array_pad(explode('/', $owner, 2), 2, '');
        $catalog = self::catalog($root);
        if (!in_array($kind, ['translations', 'emails'], true) || !$catalog->has($id)) {
            throw new \InvalidArgumentException('Unknown translation owner.');
        }
        $definition = $catalog->get($id);
        if (!isset($definition->resources[$kind])) {
            throw new \InvalidArgumentException('Unknown translation owner.');
        }
        return $kind === 'emails' ? 'emails' : $definition->translationDomain;
    }

    public static function templateDirectory(string $owner): string
    {
        $matches = [];
        foreach (self::catalog()->definitions() as $definition) {
            $segments = explode('\\', trim($definition->namespace, '\\'));
            if (($definition->id === $owner || end($segments) === $owner) && isset($definition->resources['templates'])) {
                $matches[] = $definition->resources['templates'];
            }
        }
        if (count($matches) !== 1) {
            throw new \InvalidArgumentException('Partial must name exactly one selected template owner: ' . $owner);
        }
        return $matches[0];
    }
}
