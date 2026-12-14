<?php
declare(strict_types=1);

namespace TinyCat\Core\Installation;

use TinyCat\Http\Request;
use TinyCat\Http\Result;

final class Api
{
    public static function register(\TinyCat\Http\Api $api): void
    {
        $api->get('/installation', static fn (): array => Actions::status());
        $api->post('/installation/recover', static fn (): Result => Actions::recover(), 'public', 200);
        $api->post('/installation/steps/{step:[a-z]+}', static fn (Request $request, array $params): Result => Actions::run($params['step']), 'public', 200);
    }
}
