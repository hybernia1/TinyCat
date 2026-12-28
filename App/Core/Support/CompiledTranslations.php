<?php
declare(strict_types=1);

namespace TinyCat\Support;

use TinyCat\Core\Modules\DeploymentIdentity;

/** PHP arrays in the signed inventory are cached by OPcache, without JSON parsing. */
final class CompiledTranslations
{
    /** @var array<string, array<mixed>> */
    private static array $catalogs = [];

    /** @return array<string, string>|null */
    public static function packages(): ?array
    {
        return self::manifest()['packages'] ?? null;
    }

    /** @return array<string, string> */
    public static function suggestion(string $locale): array
    {
        return self::manifest()['suggestions'][$locale] ?? [];
    }

    /** @return array<string, string>|null */
    public static function application(string $locale): ?array
    {
        return self::catalog($locale, 'app');
    }

    /** @return array<mixed>|null */
    public static function emails(string $locale): ?array
    {
        return self::catalog($locale, 'emails');
    }

    /** @return array<mixed> */
    private static function manifest(): array
    {
        $inventory = DeploymentIdentity::inventory();
        return $inventory['translations'] ?? [];
    }

    /** @return array<mixed>|null */
    private static function catalog(string $locale, string $channel): ?array
    {
        // Translations used by a JSON response or an email need no browser files.
        // A later client request still performs its own full admission.
        $path = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
        $serverOnly = $channel === 'emails' || $path === '/api' || str_starts_with($path, '/api/');
        $manifest = DeploymentIdentity::inventory($locale, $path, $serverOnly)['translations'] ?? [];
        if ($manifest === []) {
            return null;
        }
        $key = $manifest['generation'] . ':' . $locale;
        if (isset(self::$catalogs[$key])) {
            DeploymentIdentity::delivered();
            return self::$catalogs[$key][$channel] ?? null;
        }
        $name = $manifest['catalogs'][$locale] ?? null;
        if (!is_string($name)) {
            return null;
        }
        if (!preg_match('/^[a-z0-9-]+\.[a-f0-9]{24}\.php$/D', $name)) {
            throw new \RuntimeException('Invalid compiled translation path.');
        }
        $file = Paths::basePath('App/Core/Support/compiled/' . $name);
        if (!is_file($file)) {
            DeploymentIdentity::reject();
            return null;
        }
        $catalog = require $file;
        if (!is_array($catalog) || !is_array($catalog['app'] ?? null) || !is_array($catalog['emails'] ?? null)) {
            DeploymentIdentity::reject();
            return null;
        }
        self::$catalogs[$key] = $catalog;
        DeploymentIdentity::delivered();
        return $catalog[$channel] ?? null;
    }
}
