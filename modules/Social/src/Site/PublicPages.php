<?php
declare(strict_types=1);

namespace TinyCat\Social\Site;

use TinyCat\Core\Identity\Authentication;
use TinyCat\Core\Identity\Login;
use TinyCat\Core\Identity\Views;
use TinyCat\Core\Links\Tracking;
use TinyCat\Core\Modules\LocalizedRoute;
use TinyCat\Core\Security\Csrf;
use TinyCat\Core\Ui\Components;
use TinyCat\Core\Ui\Metadata;
use TinyCat\Core\Ui\Page;
use TinyCat\Http\LocaleRouting;
use TinyCat\Http\{Request, Response, Router};
use TinyCat\Social\Posts\{Archive, Feed, ImageStorage, Pages, Resource};
use TinyCat\Social\Profiles\Profiles;
use TinyCat\Support\Localization;
use TinyCat\Support\Version;

/** One canonical page resource is shared by native rendering and client navigation. */
final class PublicPages
{
    /** @return list<LocalizedRoute> */
    public static function localizedRoutes(): array
    {
        return array_map(static fn (array $route): LocalizedRoute => new LocalizedRoute('social.' . $route[1], Router::pattern($route[0]), $route[3]), self::routes());
    }

    public static function register(): void
    {
        foreach (self::routes() as [$path, $kind, $load, $query]) {
            Router::page('tinycat.social', $path, $load, self::render(...), $query, self::canonical(...));
        }
        Router::route('GET', '/author', static fn () => self::respond('author'), publicWeb: true);
    }

    public static function respond(string $kind): void
    {
        $resource = match ($kind) {
            'home' => Pages::home(), 'author' => Pages::author(), 'status' => Pages::detail(), 'tag' => Pages::tag(), default => null
        };
        Router::respondPage($resource, self::render(...), self::canonical(...));
    }

    /** @param array<string, mixed> $resource */
    public static function canonical(array $resource): ?string
    {
        $kind = $resource['kind'];
        $target = (string) (parse_url((string) $resource['url'], PHP_URL_PATH) ?: '/');
        $wrongPath = Request::current()->path() !== $target;
        return (($kind === 'status' && $wrongPath) || ($kind === 'tag' && ($wrongPath || (int) Request::current()->query('page', 0) > 1)) || ($kind === 'author' && (int) Request::current()->query('page', 0) > 1)) ? $target : null;
    }

    /** @return array<string, mixed> */
    public static function find(string $path): array
    {
        if (LocaleRouting::split($path)['locale'] !== null) {
            $path = LocaleRouting::prepare($path);
            LocaleRouting::apply();
        }
        $resource = Router::pageResource('tinycat.social', $path);
        if ($resource === null) {
            Response::error(Localization::t('public.not_found_title'), 404, 'not_found');
        }
        header('Cache-Control: no-store, private');
        return $resource;
    }

    /** @param array<string, mixed> $resource */
    public static function render(array $resource): void
    {
        Page::render(['title' => $resource['page_title'], 'current' => (string) (parse_url($resource['url'], PHP_URL_PATH) ?: '/'), 'public' => true, 'surface' => 'public', 'privacyFooter' => false], Components::render('site/public-page', $resource + ['csrf' => Csrf::token()]), $resource['document']);
    }

    /** Shared presentation fields; owner loaders supply final field names, not a second context format.
     * @param array<string, mixed> $page
     * @param array<string, mixed> $data
     * @return array<string, mixed> */
    public static function resource(string $kind, array $page, array $data = []): array
    {
        $viewer = Authentication::auth();
        $compact = (bool) ($data['compact'] ?? (Request::current()->query('compact', '') === '1'));
        $archive = (string) ($data['archive_type'] ?? ($kind === 'status' ? '' : Archive::type((string) Request::current()->query('media', ''))));
        $base = (string) ($data['feed_action'] ?? $page['current']);
        $compactQuery = $compact ? ['compact' => '1'] : [];
        $append = static fn (string $url, array $params): string => LocaleRouting::url(Tracking::append($url, $params));
        $url = $append($base, $compactQuery + ($archive !== '' ? ['media' => $archive] : []));
        $options = [];
        if ($kind !== 'status') {
            foreach (['' => 'all', 'images' => 'images', 'video' => 'video', 'audio' => 'audio', 'links' => 'links', 'text' => 'text'] as $type => $label) {
                $options[] = ['url' => $append($base, $compactQuery + ($type !== '' ? ['media' => $type] : [])), 'type' => $label, 'active' => $type === $archive];
            }
        }
        $items = Resource::posts($data['items'] ?? [], $viewer);
        $item = isset($data['item']) ? Resource::posts([$data['item']], $viewer)[0] : null;
        $data['author'] = isset($data['author']) ? Profiles::resource($data['author']) : null;
        unset($data['feed_action']);
        return array_replace([
            'constraints' => Resource::constraints(), 'routes' => Router::pageDefinitions('tinycat.social'),
            'version' => Version::CURRENT, 'kind' => $kind, 'page_title' => $page['title'], 'url' => $url, 'locale' => Localization::locale(),
            'viewer' => $viewer !== null ? Profiles::resource($viewer) : null, 'document' => Metadata::document($page),
            'tag' => '', 'compact' => $compact, 'feed' => 'all', 'feed_id' => '', 'login_required' => false,
            'comments_next_url' => '', 'next_url' => '', 'sidebar_url' => '/api/social/sidebar' . (!empty($data['tag']) ? '?tag=' . rawurlencode($data['tag']) : ''),
            'sidebar' => in_array($kind, ['home', 'tag', 'status'], true) && !$compact,
            'bio' => '', 'member_since' => '', 'follow_counts' => [], 'activity' => [], 'can_edit' => false, 'can_follow' => false, 'following' => false,
            'muted_until' => '', 'composer' => false,
            'viewer_profile_id' => $viewer !== null ? Views::accountEditorId((int) $viewer['id']) : '',
            'viewer_profile_url' => $viewer !== null ? Views::accountEditorUrl((int) $viewer['id'], 'email') : '',
            'email_missing' => $viewer !== null && trim((string) ($viewer['email'] ?? '')) === '',
            'images_enabled' => !empty($data['composer']) && ImageStorage::current()->policy->enabled,
            'profile_edit_url' => '', 'profile_edit_id' => '', 'avatar_edit_url' => '', 'avatar_edit_id' => '', 'following_url' => '', 'following_id' => '',
            'all_feed_url' => $append(Feed::homePath(), $compactQuery + ($archive !== '' ? ['media' => $archive] : [])),
            'following_feed_url' => $append(Feed::homePath(), ['feed' => 'following'] + $compactQuery + ($archive !== '' ? ['media' => $archive] : [])),
            'clear_filter_url' => $append($base, $compactQuery), 'archive_options' => $options, 'archive_type' => $archive, 'rss_url' => '',
            'login_url' => Login::auth_url_with_next('/login', $url), 'login_modal_url' => Login::auth_modal_url('login', $url),
        ], $data, ['items' => $items, 'item' => $item, 'comments' => Resource::comments($data['comments'] ?? [], $viewer)]);
    }

    /** @return list<array{string, string, callable, list<string>}> */
    private static function routes(): array
    {
        return [
            ['/social', 'home', static fn (): array => Pages::home(), ['feed', 'compact', 'media']],
            ['/status/{status_id:[0-9]+}', 'status', static fn (string $status_id): ?array => Pages::detail((int) $status_id), ['compact']],
            ['/author/{author_id:[0-9]+}', 'author', static fn (string $author_id): ?array => Pages::author((int) $author_id), ['feed', 'compact', 'media']],
            ['/tag/{tag}', 'tag', static fn (string $tag): ?array => Pages::tag($tag), ['feed', 'compact', 'media']],
        ];
    }
}
