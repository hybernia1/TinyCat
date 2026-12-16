<?php
declare(strict_types=1);

namespace TinyCat\Social\Site;

use TinyCat\Core\Ui\Components;
use TinyCat\Core\Ui\Site;

/** HTTP authorization, actions and prepared page composition. */
final class Pages
{
    public static function privacySection(): string
    {
        return Components::render('site/privacy-section', ['siteName' => Site::site_name()]);
    }
}
