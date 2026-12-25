<?php
declare(strict_types=1);

namespace TinyCat\Core\Installation;

use TinyCat\Core\Modules\Module;
use TinyCat\Http\Request;
use TinyCat\Http\Result;
use TinyCat\Http\Router;

final class ServiceProvider implements Module
{
    public static function register(\TinyCat\Http\Api $api): void
    {
        $api->get('/installation', static fn (): array => Actions::status());
        $api->post('/installation/recover', static fn (): Result => Actions::recover(), 'public', 200);
        $api->post('/installation/steps/{step:[a-z]+}', static fn (Request $request, array $params): Result => Actions::run($params['step']), 'public', 200);
        Router::route('GET', '/install', static function (): void { Pages::page(); });
        Router::route('GET', '/install/recovery', static function (): void { Pages::recovery(); });
    }
}
