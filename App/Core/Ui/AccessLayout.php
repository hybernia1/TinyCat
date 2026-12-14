<?php
declare(strict_types=1);

namespace TinyCat\Core\Ui;

use TinyCat\Http\LocaleRouting;
use TinyCat\Support\Localization;

/** Login, recovery and account pages prepare no public navigation or inbox. */
final class AccessLayout
{
    /** @param array<string, mixed> $page */
    public static function render(array $page, string $content): void
    {
        $base = DocumentData::base($page, Surface::Access);
        $title = $base['frame']['title'];
        $appName = $base['appName'];
        $privacyUrl = LocaleRouting::url('/privacy', Localization::locale());
        $homeUrl = LocaleRouting::url('/');
        $logoUrl = Site::site_logo_url();
        $shell = View::render('access-shell', compact('title', 'appName', 'privacyUrl', 'homeUrl', 'logoUrl', 'content'), __DIR__ . '/templates');
        Document::respond($base['frame'], new Markup($shell));
    }
}
