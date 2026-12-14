<?php
declare(strict_types=1);

namespace TinyCat\Core\Ui;

use TinyCat\Core\Runtime\Startup;
use TinyCat\Core\Settings\Store;

/** Runtime availability is independent of module activation and public themes. */
final class PublicWeb
{
    public static function seed(): void
    {
        if (Store::setting('site.public_enabled', null) === null) {
            Store::setSetting('site.public_enabled', false, 'bool', 'site');
        }
    }

    public static function enabled(): bool
    {
        return (bool) Startup::option('site.public_enabled', true);
    }
}
