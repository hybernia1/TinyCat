<?php
declare(strict_types=1);

namespace TinyCat\Core\Modules;

use TinyCat\Core\Runtime\Failure;
use TinyCat\Http\HttpException;
use TinyCat\Support\{AssetGraph, Paths, Storage, Version};

/** One installed build identity for assets, components and translations. */
final class DeploymentIdentity
{
    /** @var array{revision: int, packages: string|false|null}|null */
    private static ?array $deployment = null;
    private static bool $snapshot = false;
    /** @var array<mixed>|null */
    private static ?array $inventory = null;
    private static int $inventoryRevision = -1;
    /** @var array{assets: array<mixed>, translations: array<mixed>}|null */
    private static ?array $release = null;
    /** @var array<string, true> */
    private static array $checked = [];
    /** @var array<string, int> Validated source path => resource revision. */
    private static array $validatedSources = [];
    /** @var array<string, array<mixed>> Verified content-addressed indexes for this request. */
    private static array $localeIndexes = [];
    private static bool $delivered = false;
    private static bool $failed = false;

    /** Read-only HTTP requests share one deployment identity; builds and writes stay fresh.
     * @template T
     * @param callable(): T $read
     * @return T */
    public static function withDeploymentSnapshot(callable $read): mixed
    {
        $previous = self::$deployment;
        $snapshot = self::$snapshot;
        $inventory = self::$inventory;
        $revision = self::$inventoryRevision;
        $checked = self::$checked;
        $sources = self::$validatedSources;
        $indexes = self::$localeIndexes;
        $delivered = self::$delivered;
        $failed = self::$failed;
        self::$deployment = null;
        self::$snapshot = true;
        self::$validatedSources = [];
        self::$localeIndexes = [];
        self::$inventory = null;
        self::$checked = [];
        self::$delivered = false;
        self::$failed = false;
        try {
            return $read();
        } finally {
            self::$deployment = $previous;
            self::$snapshot = $snapshot;
            self::$inventory = $inventory;
            self::$inventoryRevision = $revision;
            self::$checked = $checked;
            self::$validatedSources = $sources;
            self::$localeIndexes = $indexes;
            self::$delivered = $delivered;
            self::$failed = $failed;
        }
    }

    /** Shared deployment identity check; readers reject scoped builds before loading.
     * @internal
     * @param array<mixed> $manifest */
    public static function matchesSelection(array $manifest): bool
    {
        if (($manifest['version'] ?? null) !== Version::CURRENT
            || !is_string($manifest['generation'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $manifest['generation']) !== 1
            || !is_string($manifest['selection'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $manifest['selection']) !== 1) {
            return false;
        }
        $deployment = self::current();
        if ($deployment['packages'] === false || ($manifest['server_components_packages'] ?? null) !== $deployment['packages']) {
            return false;
        }
        if (class_exists(Resources::class)) {
            if ($manifest['selection'] === Resources::fingerprint()) {
                return true;
            }
            if (Resources::isScoped()) {
                return false;
            }
            // Missing sources suspend PHP providers, but do not change saved activation.
            // Keep the installed build usable for core administration and recovery.
            $root = Paths::basePath();
            $selected = Deployment::selection($root, static fn (): array => require $root . '/App/modules.php');
            $available = Loader::availableSelection($root, $selected);
            if ($available === $selected) {
                return false;
            }
            return $manifest['selection'] === Resources::fingerprint($selected) && Resources::fingerprint() === Resources::fingerprint($available);
        }
        return !is_file(Storage::path('deployment.json'));
    }

    /** One installed manifest commits public assets, server components and translations together.
     * @return array{assets: array<mixed>, translations: array<mixed>} */
    public static function release(bool $fresh = false): array
    {
        if (!$fresh && self::$release !== null) {
            return self::$release;
        }
        $file = Paths::basePath('assets/build/manifest.json');
        $assets = [];
        try {
            if (is_file($file) && !is_link($file)) {
                $assets = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            }
        } catch (\JsonException $error) {
            Failure::report($error);
        }
        $assets = is_array($assets) ? $assets : [];
        return self::$release = ['assets' => $assets, 'translations' => is_array($assets['translations'] ?? null) ? $assets['translations'] : []];
    }

    /** Pin one generation for both readers, including each used page's deferred variants.
     * Missing builds are reported by client delivery; readers never publish a fallback.
     * @return array<mixed> */
    public static function inventory(?string $locale = null, ?string $path = null, bool $serverOnly = false): array
    {
        $resources = class_exists(Resources::class);
        if ($resources && Resources::isScoped()) {
            return [];
        }
        $revision = $resources ? Resources::revision() : 0;
        if (self::$inventoryRevision !== $revision) {
            self::$inventory = null;
            self::$checked = [];
            self::$delivered = false;
            self::$failed = false;
            self::$inventoryRevision = $revision;
            self::$localeIndexes = [];
        }
        if (self::$failed) {
            self::reject();
        }
        $path ??= (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
        $context = ($serverOnly ? 'server:' : 'client:' . $path . ':') . ($locale ?? '');
        if (self::$inventory !== null) {
            if ($locale !== null && self::$inventory !== [] && !isset(self::$checked[$context])) {
                if (!self::available(self::$inventory, $locale, $path, $serverOnly)) {
                    if (self::$delivered) {
                        self::reject();
                    }
                    self::$inventory = null;
                } else {
                    self::$checked[$context] = true;
                }
            }
            if (self::$inventory !== null) {
                return self::$inventory;
            }
        }
        $release = self::release();
        $a = $release['assets'];
        $t = $release['translations'];
        $candidate = [];
        // A single atomic manifest carries both identities. Compare every field
        // before reusing the package digest and availability decision.
        if (self::matchesSelection($a) && ($t['version'] ?? null) === $a['version']
            && ($t['selection'] ?? null) === $a['selection'] && ($t['generation'] ?? null) === $a['generation']
            && ($t['server_components_packages'] ?? null) === ($a['server_components_packages'] ?? null)
            && is_array($a['assets'] ?? null) && is_array($a['clients'] ?? null)
            && is_array($t['packages'] ?? null) && is_array($t['catalogs'] ?? null)) {
            $candidate = ['assets' => $a, 'translations' => $t];
        }
        // Package metadata may be needed to resolve locale before a payload is requested.
        if ($candidate === [] && PHP_SAPI !== 'cli') {
            self::reject();
            throw new HttpException('Asset build is unavailable. Run php App/Console.php assets.', 503, 'asset_inventory_unavailable');
        }
        if ($locale === null) {
            return self::$inventory = $candidate;
        }
        if ($candidate !== [] && !self::available($candidate, $locale, $path, $serverOnly)) {
            if (PHP_SAPI !== 'cli') {
                throw new HttpException('Asset build is incomplete. Run php App/Console.php assets.', 503, 'asset_inventory_unavailable');
            }
            $candidate = [];
        }
        self::$checked[$context] = true;
        return self::$inventory = $candidate;
    }

    /** Reuse positive source checks only inside the current read snapshot.
     * CompiledAssets still checks the delivered URL on every lookup. */
    public static function validateAssetSource(string $path): void
    {
        if (self::$snapshot && (self::$validatedSources[$path] ?? null) === Resources::revision()) {
            return;
        }
        AssetGraph::validate($path);
        if (self::$snapshot) {
            self::$validatedSources[$path] = Resources::revision();
        }
    }

    public static function delivered(): void
    {
        self::$delivered = true;
    }

    /** An existing payload cannot change generation; missing builds never trigger compilation. */
    public static function reject(): void
    {
        if (self::$delivered || self::$failed) {
            self::$failed = true;
            throw new HttpException('Asset inventory is incomplete. Reload the page or repair the installation.', 503, 'asset_inventory_unavailable');
        }
        self::$inventory = [];
    }

    /** @param array<mixed> $clients
     * @return array<string, mixed>|null */
    public static function client(array $clients, string $path, ?string &$scope = null): ?array
    {
        foreach ($clients as $prefix => $client) {
            if (!is_string($prefix) || !is_array($client)) {
                return null;
            }
            if ($prefix === '/' || $path === $prefix || str_starts_with($path, $prefix . '/')) {
                $scope = $prefix;
                return $client;
            }
        }
        return null;
    }

    /** Resolve just one path and language. Builders may supply unpublished files.
     * @param array<mixed> $manifest
     * @param array<string, string>|null $files
     * @return array<string, mixed>|null */
    public static function localizedClient(array $manifest, string $path, string $locale, ?array $files = null): ?array
    {
        $client = self::client($manifest['clients'] ?? [], $path, $prefix);
        if ($client === null) { return null; }
        // Installed releases before locale indexes stored every variant inline.
        if (!array_key_exists('locale_indexes', $manifest)) {
            return $client;
        }
        $url = $manifest['locale_indexes'][$locale] ?? null;
        if (!is_string($url) || !preg_match('~^/assets/build/locale-([a-z0-9-]+)\.([a-f0-9]{24})\.json$~D', $url, $parts)
            || $parts[1] !== $locale) {
            return null;
        }
        $index = $files === null ? (self::$localeIndexes[$url] ?? null) : null;
        if ($index === null) {
            $relative = substr($url, 1);
            if ($files !== null) {
                $bytes = $files[$relative] ?? null;
            } else {
                $file = Paths::basePath($relative);
                $bytes = is_file($file) && !is_link($file) ? file_get_contents($file) : null;
            }
            if (!is_string($bytes) || substr(hash('sha256', $bytes), 0, 24) !== $parts[2]) {
                return null;
            }
            $index = json_decode($bytes, true);
            if (!is_array($index)) { return null; }
            if ($files === null) { self::$localeIndexes[$url] = $index; }
        }
        $scope = $index[$prefix] ?? null;
        if (!is_array($scope)) { return null; }
        if (!isset($client['deferred_triggers'])) {
            if (!is_string($scope['catalog'] ?? null)) { return null; }
            $client['catalogs'][$locale] = $scope['catalog'];
            return $client;
        }
        foreach (['raw', 'min'] as $js) {
            foreach (['raw', 'min'] as $css) {
                $key = $js . '-' . $css;
                $script = $scope['scripts'][$js] ?? null;
                $style = $client['editor_styles'][$css] ?? null;
                $catalog = $scope['variants'][$key] ?? null;
                if (!is_string($script) || !is_string($catalog) || (isset($client['editor_styles']) && !is_string($style))) {
                    return null;
                }
                $client['catalog_variants'][$locale][$key] = $catalog;
                $client['deferred'][$locale][$key] = ['script' => $script, 'style' => $style];
            }
        }
        $client['catalogs'][$locale] = $scope['variants']['min-min'];
        return $client;
    }

    public static function availableUrl(string $url): bool
    {
        if (preg_match('~^/assets/build/([A-Za-z0-9_-][A-Za-z0-9._-]*\.[a-f0-9]{24}\.(?:js|css|svg|png|jpe?g|gif|webp|avif|ico|woff2?|ttf|otf))$~D', $url, $match) === 1) {
            $file = Paths::basePath('assets/build/' . $match[1]);
        } else {
            return false;
        }
        return is_file($file) && !is_link($file);
    }

    public static function key(?string $version = null): string
    {
        return hash('sha256', json_encode([$version ?? Version::CURRENT, Resources::fingerprint(), self::current()['packages']], JSON_THROW_ON_ERROR));
    }

    /** @param array<mixed> $inventory */
    private static function available(array $inventory, string $locale, ?string $path, bool $serverOnly): bool
    {
        // Unknown/regional locales retain Localization's existing parent/en fallback.
        if (!array_key_exists($locale, $inventory['translations']['packages'])) {
            $locale = 'en';
        }
        foreach ([$inventory['assets']['server_components'] ?? null, $inventory['translations']['catalogs'][$locale] ?? null] as $name) {
            if (!is_string($name) || preg_match('/^(?:components|[a-z0-9-]+)\.[a-f0-9]{24}\.php$/D', $name) !== 1) {
                return false;
            }
            $file = Paths::basePath('App/Core/Support/compiled/' . $name);
            if (!is_file($file) || is_link($file)) {
                return false;
            }
        }
        if ($serverOnly) {
            return true;
        }
        $path ??= (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
        $client = self::localizedClient($inventory['assets'], $path, $locale);
        if ($client === null) {
            return false;
        }
        if (!isset($client['catalogs'][$locale])) {
            return false;
        }
        foreach (['runtime', 'app', 'styles'] as $field) {
            if (!is_string($client[$field]['raw'] ?? null) || !is_string($client[$field]['min'] ?? null)) {
                return false;
            }
        }
        if (!is_string($client['components'] ?? null)) {
            return false;
        }
        $deferred = [];
        foreach ($client['deferred'][$locale] ?? [] as $variant) {
            if (!is_array($variant)) {
                return false;
            }
            $deferred[] = array_intersect_key($variant, ['script' => true, 'style' => true]);
        }
        // Only this delivery scope and locale; includes raw/min catalog and deferred variants.
        $parts = [$client['runtime'], $client['components'], $client['app'], $client['styles'], $client['catalogs'][$locale], $client['catalog_variants'][$locale] ?? [], $deferred, $client['dependencies'] ?? []];
        $urls = [];
        $valid = true;
        array_walk_recursive($parts, static function (mixed $url) use (&$urls, &$valid): void {
            if (is_string($url) && str_starts_with($url, '/')) {
                $urls[$url] = true;
            } elseif ($url !== null) {
                $valid = false;
            }
        });
        foreach (array_keys($urls) as $url) {
            if (!self::availableUrl($url)) {
                return false;
            }
        }
        return $valid;
    }

    /** @return array{revision: int, packages: string|false|null} */
    private static function current(): array
    {
        $selectionRevision = class_exists(Resources::class) ? Resources::revision() : 0;
        $deployment = self::$snapshot ? self::$deployment : null;
        if ($deployment === null || $deployment['revision'] !== $selectionRevision) {
            $packages = Paths::basePath('App/module-packages.json');
            $deployment = ['revision' => $selectionRevision, 'packages' => is_file($packages) ? hash_file('sha256', $packages) : null];
            if (self::$snapshot) {
                self::$deployment = $deployment;
            }
        }
        return $deployment;
    }
}
