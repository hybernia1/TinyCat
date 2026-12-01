<?php
declare(strict_types=1);
namespace TinyCat\Core\Ui\Admin;

use TinyCat\Core\Identity\Integration;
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
        $base = \TinyCat\Core\Ui\DocumentData::base($page + ['bodyClass' => 'admin-shell-page'], \TinyCat\Core\Ui\Surface::Administration);
        $authUser = $base['authUser']; $appName = $base['appName'];
        $siteLogoUrl = \TinyCat\Core\Ui\Site::site_logo_url() ?: \TinyCat\Core\Ui\Site::site_favicon_url();
        $profileUrl = $authUser !== null ? (Integration::profileUrl((int) $authUser['id']) ?? '') : '';
        $profileNeedsEmail = $authUser !== null && trim((string) ($authUser['email'] ?? '')) === '';
        $theme = $base['theme'];
        $nav = \TinyCat\Core\Ui\Navigation::prepare(\TinyCat\Core\Identity\Roles::isAdmin($authUser) ? Navigation::administration() : [], $current, true);
        $titleIcon = (string) ($page['title_icon'] ?? Navigation::activeIcon($nav));
        $userMenu = $authUser !== null ? \TinyCat\Core\Identity\Views::userMenu([
            'authUser' => $authUser, 'profileUrl' => $profileUrl, 'profileNeedsEmail' => $profileNeedsEmail,
            'theme' => $theme,
        ]) : '';
        $notificationMenu = $authUser !== null ? \TinyCat\Core\Notifications\Views::menu([
            'current' => $current,
            'state' => \TinyCat\Core\Notifications\Inbox::state((int) $authUser['id']),
            'notifications' => \TinyCat\Core\Notifications\Inbox::items((int) $authUser['id'], \TinyCat\Core\Notifications\Inbox::PREVIEW_LIMIT),
        ]) : '';
        $shell = View::render('shell', compact('title', 'actions', 'content', 'authUser', 'appName', 'siteLogoUrl', 'profileUrl', 'profileNeedsEmail', 'nav', 'titleIcon', 'userMenu', 'notificationMenu'), __DIR__ . '/templates');
        \TinyCat\Core\Ui\Document::respond($base['frame'], new \TinyCat\Core\Ui\Markup($shell));
    }
}
