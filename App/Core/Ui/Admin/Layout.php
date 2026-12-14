<?php
declare(strict_types=1);

namespace TinyCat\Core\Ui\Admin;

use TinyCat\Core\Identity\Integration;
use TinyCat\Core\Identity\Roles;
use TinyCat\Core\Identity\Views;
use TinyCat\Core\Notifications\Inbox;
use TinyCat\Core\Ui\Document;
use TinyCat\Core\Ui\DocumentData;
use TinyCat\Core\Ui\Markup;
use TinyCat\Core\Ui\Site;
use TinyCat\Core\Ui\Surface;
use TinyCat\Core\Ui\View;

/** Shared administration exists independently of the selected public application. */
final class Layout
{
    /** @param array<string, mixed> $page */
    public static function render(array $page, string $content): void
    {
        $current = (string) ($page['current'] ?? '/admin');
        $title = (string) ($page['title'] ?? 'TinyCat');
        $actions = (string) ($page['actions'] ?? '');
        $base = DocumentData::base($page + ['bodyClass' => 'admin-shell-page'], Surface::Administration);
        $authUser = $base['authUser'];
        $appName = $base['appName'];
        $siteLogoUrl = Site::site_logo_url() ?: Site::site_favicon_url();
        $profileUrl = $authUser !== null ? (Integration::profileUrl((int) $authUser['id']) ?? '') : '';
        $profileNeedsEmail = $authUser !== null && trim((string) ($authUser['email'] ?? '')) === '';
        $theme = $base['theme'];
        $nav = \TinyCat\Core\Ui\Navigation::prepare(Roles::isAdmin($authUser) ? Navigation::administration() : [], $current, true);
        $titleIcon = (string) ($page['title_icon'] ?? Navigation::activeIcon($nav));
        $userMenu = $authUser !== null ? Views::userMenu([
            'authUser' => $authUser, 'profileUrl' => $profileUrl, 'profileNeedsEmail' => $profileNeedsEmail,
            'theme' => $theme,
        ]) : '';
        $notificationMenu = $authUser !== null ? \TinyCat\Core\Notifications\Views::menu([
            'current' => $current,
            'state' => Inbox::state((int) $authUser['id']),
            'notifications' => Inbox::items((int) $authUser['id'], Inbox::PREVIEW_LIMIT),
        ]) : '';
        $shell = View::render('shell', compact('title', 'actions', 'content', 'authUser', 'appName', 'siteLogoUrl', 'profileUrl', 'profileNeedsEmail', 'nav', 'titleIcon', 'userMenu', 'notificationMenu'), __DIR__ . '/templates');
        Document::respond($base['frame'], new Markup($shell));
    }
}
