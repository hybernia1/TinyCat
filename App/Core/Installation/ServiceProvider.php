<?php
declare(strict_types=1);

namespace TinyCat\Core\Installation;

use TinyCat\Core\Modules\Module;
use TinyCat\Http\Router;

final class ServiceProvider implements Module
{
    public static function register(\TinyCat\Http\Api $api): void
    {
        Api::register($api);
        Router::route('GET', '/install', static function (): void { Pages::page(); });
        Router::route('GET', '/install/recovery', static function (): void { Pages::recovery(); });
    }
}
