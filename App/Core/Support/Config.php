<?php
declare(strict_types=1);

namespace TinyCat\Support;

use RuntimeException;
use TinyCat\Core\Runtime\Configuration;
use TinyCat\Core\Runtime\Debug;

if (!defined('TINYCAT')) {
    http_response_code(403);
    exit('Forbidden');
}

final class Config
{
    private static Configuration $config;

    public static function configure(Configuration $configuration): void
    {
        self::$config = $configuration;
        Debug::configure(self::$config->values()['app']['debug'] ?? 'off');
    }

    public static function load(): void
    {
        if (isset(self::$config)) {
            return;
        }

        $path = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'config.php';

        if (!is_file($path)) {
            $loaded = [
                'install' => [
                    'locale' => 'en',
                    'complete' => false,
                ],
            ];
        } else {
            $loaded = require $path;

            if (!is_array($loaded)) {
                throw new RuntimeException('Config file must return an array.');
            }
        }

        self::$config = new Configuration($loaded);
        Debug::configure(self::$config->values()['app']['debug'] ?? 'off');
    }

    public static function get(?string $key = null, mixed $default = null): mixed
    {
        return self::snapshot()->get($key, $default);
    }

    public static function snapshot(): Configuration
    {
        self::load();
        return self::$config;
    }
}
