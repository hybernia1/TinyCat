<?php
declare(strict_types=1);

namespace TinyCat\Core\Settings;

use TinyCat\Http\Result;
use TinyCat\Support\Localization;

final class Api
{
    public static function register(\TinyCat\Http\Api $api): void
    {
        $api->get('/settings', static fn (): array => ['items' => Resource::items()], 'admin');
        $api->get('/settings/editor', static fn (): array => Resource::editor(), 'admin');
        $api->patch('/settings', static function (): Result {
            Administration::save();
            return new Result(Resource::editor(), Localization::t('settings.messages.saved'), [], 'settings_saved');
        }, 'admin');
    }
}
