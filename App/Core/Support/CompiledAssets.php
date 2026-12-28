<?php
declare(strict_types=1);

namespace TinyCat\Support;

use TinyCat\Core\Modules\DeploymentIdentity;
use TinyCat\Http\HttpException;

/** Read the single installed build; HTTP never compiles or publishes assets. */
final class CompiledAssets
{
    private static ?\Closure $option = null;

    /** @param \Closure(string): bool $option */
    public static function configure(\Closure $option): void
    {
        self::$option = $option;
    }

    public static function option(string $key): bool
    {
        return self::$option !== null ? (self::$option)($key) : (bool) Config::get($key, false);
    }

    /** @param list<string> $extraScripts
     * @return list<string>
     */
    public static function scripts(string $path, array $extraScripts = []): array
    {
        $locale = Localization::locale();
        $minify = self::option('performance.minify_js');
        $compiled = self::client($path, $locale, $minify, self::option('performance.minify_css'));
        $urls = ($compiled ?? throw new HttpException('Asset build is unavailable. Run php App/Console.php assets.', 503, 'asset_inventory_unavailable'))['scripts'];
        foreach ($extraScripts as $script) {
            $urls[] = Assets::asset($script);
        }
        return $urls;
    }

    /** @return list<string> */
    public static function styles(string $path): array
    {
        $minify = self::option('performance.minify_css');
        $compiled = self::client($path, Localization::locale(), false, $minify);
        return [($compiled ?? throw new HttpException('Asset build is unavailable. Run php App/Console.php assets.', 503, 'asset_inventory_unavailable'))['style']];
    }

    public static function asset(string $path, bool $minify): ?string
    {
        $manifest = self::manifest();
        $url = $manifest['assets'][$path][$minify ? 'min' : 'raw'] ?? null;
        if (!is_string($url)) {
            if ($manifest !== []) {
                DeploymentIdentity::reject();
            } return null;
        }
        if (!DeploymentIdentity::availableUrl($url)) {
            DeploymentIdentity::reject();
            return null;
        }
        DeploymentIdentity::delivered();
        return $url;
    }

    /** @return array<string, mixed>|null */
    public static function components(): ?array
    {
        $manifest = self::manifest();
        $name = $manifest['server_components'] ?? null;
        if ($name === null) {
            return null;
        }
        if (!is_string($name) || preg_match('/^components\.[a-f0-9]{24}\.php$/D', $name) !== 1) {
            throw new \RuntimeException('Invalid compiled component path.');
        }
        $file = Paths::basePath('App/Core/Support/compiled/' . $name);
        if (!is_file($file)) {
            DeploymentIdentity::reject();
            return null;
        }
        $components = require $file;
        if (!is_array($components)) {
            DeploymentIdentity::reject();
            return null;
        }
        DeploymentIdentity::delivered();
        return $components;
    }

    /** @return array{scripts: list<string>, style: string, deferred: array<string, mixed>}|null */
    public static function client(string $path, string $locale, bool $minifyJs = false, bool $minifyCss = false): ?array
    {
        $client = DeploymentIdentity::localizedClient(self::manifest($locale, $path), $path, $locale);
        if ($client !== null) {
            if (!isset($client['catalogs'][$locale])) {
                return null;
            }
            $js = $minifyJs ? 'min' : 'raw';
            $key = $js . '-' . ($minifyCss ? 'min' : 'raw');
            $catalog = $client['catalog_variants'][$locale][$key] ?? $client['catalogs'][$locale];
            // Older inventories store the triggers directly on each variant.
            $deferred = $client['deferred'][$locale][$key] ?? [];
            if ($deferred !== []) {
                $deferred = ($client['deferred_triggers'] ?? []) + $deferred;
            }
            DeploymentIdentity::delivered();
            return ['scripts' => [$client['runtime'][$js], $client['components'], $catalog, $client['app'][$js]], 'style' => $client['styles'][$minifyCss ? 'min' : 'raw'], 'deferred' => $deferred];
        }
        return null;
    }

    /** @return array<mixed> */
    private static function manifest(?string $locale = null, ?string $path = null): array
    {
        return DeploymentIdentity::inventory($locale ?? (class_exists(Config::class) ? Localization::locale() : 'en'), $path)['assets'] ?? [];
    }
}
