<?php
declare(strict_types=1);

namespace TinyCat\Core\Runtime;

use TinyCat\Core\Identity\Access;
use TinyCat\Core\Identity\Authentication;
use TinyCat\Core\Identity\Login;
use TinyCat\Core\Modules\EntryPage;
use TinyCat\Core\Modules\Resources;
use TinyCat\Core\Ui\Admin\Dashboard;
use TinyCat\Core\Ui\Components;
use TinyCat\Core\Ui\Page;
use TinyCat\Core\Ui\PublicWeb;
use TinyCat\Core\Ui\Site;
use TinyCat\Http\LocalUrls;
use TinyCat\Http\Router;
use TinyCat\Http\Web;
use TinyCat\Support\Localization;

/** Installed capabilities contribute pages; installation policy chooses the root. */
final class EntryPages
{
    public static function homepage(): ?EntryPage
    {
        $pages = Resources::registries()->entries->homepages;
        $selected = (string) Startup::option('site.homepage', '');
        foreach ($pages as $page) {
            if ($page->id === $selected) {
                return $page;
            }
        }
        return $selected === '' ? ($pages[0] ?? null) : null;
    }

    public static function publicPath(string $id): string
    {
        if (self::homepage()?->id === $id) {
            return '/';
        }
        foreach (Resources::registries()->entries->homepages as $page) {
            if ($page->id === $id) {
                return $page->path;
            }
        }
        return '/';
    }

    /** @return list<array{href: string, label: string, icon: string}> */
    public static function navigation(): array
    {
        if (!PublicWeb::enabled()) {
            return [];
        }
        return array_values(array_map(static fn (EntryPage $page): array => ['href' => $page->path, 'label' => ($page->label)(), 'icon' => $page->icon], array_filter(Resources::registries()->entries->homepages, static fn (EntryPage $page): bool => $page->navigation)));
    }

    public static function register(): void
    {
        Router::route(['GET', 'HEAD'], '/', static function (): void {
            if (!PublicWeb::enabled()) {
                $user = Authentication::auth();
                Web::redirect($user === null ? LocalUrls::resolve('/login') : Login::auth_landing_url($user));
            }
            $page = self::homepage();
            if ($page !== null) {
                ($page->render)();
                return;
            }
            Page::render(['title' => Site::site_name(), 'surface' => 'public', 'public' => true], Components::render('ui/notice', ['label' => Localization::t('public.no_homepage')]));
        });
        Router::route('GET', '/admin', static function (): void {
            Access::require_admin();
            $pages = Resources::registries()->entries->dashboards;
            $selected = (string) Startup::option('site.dashboard', '');
            foreach ($pages as $page) {
                if ($page->id === $selected) {
                    ($page->render)();
                    return;
                }
            }
            Dashboard::respond();
        });
    }
}
