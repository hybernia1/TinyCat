<?php
declare(strict_types=1);
namespace TinyCat\Core\Ui;

final class DocumentData
{
    /** Read document session data together, releasing the lock before assets, SQL or rendering.
     * @return array{csrfToken: string, messages: array<string, mixed>} */
    public static function sessionData(?string $csrfToken = null): array
    {
        return \TinyCat\Http\Session::scoped(static fn (): array => [
            'csrfToken' => $csrfToken ?? \TinyCat\Core\Security\Csrf::token(),
            'messages' => \TinyCat\Http\Session::pullFlashes(['success', 'error', 'warning', 'info']),
        ]);
    }

    /** Common surface data; access pages never load public navigation or inbox.
     * @param array<string, mixed> $page
     * @return array<string, mixed> */
    public static function base(array $page, Surface $surface): array
    {
        $authUser = \TinyCat\Core\Identity\Authentication::auth();
        $theme = \TinyCat\Core\Identity\Profile::theme((string) ($authUser['theme'] ?? 'system'));
        $appName = Site::site_name();
        $session = self::sessionData(isset($page['csrfToken']) ? (string) $page['csrfToken'] : null);
        $flashToasts = [];
        foreach (['success' => 'success', 'error' => 'danger', 'warning' => 'warning', 'info' => 'info'] as $key => $type) {
            $message = $session['messages'][$key];
            if (is_string($message) && $message !== '') { $flashToasts[] = ['message' => $message, 'type' => $type]; }
        }
        $scripts = [];
        foreach ((array) ($page['scripts'] ?? []) as $script) {
            if (!is_string($script)) { throw new \InvalidArgumentException('Page scripts must be paths.'); }
            $scripts[] = $script;
        }
        $path = $surface->assetPath($page);
        $frame = [
            'minifyHtml' => (bool) \TinyCat\Core\Runtime\Startup::option('performance.minify_html', false),
            'title' => (string) ($page['title'] ?? $appName), 'csrfToken' => $session['csrfToken'],
            'htmlAttributes' => ['lang' => \TinyCat\Support\Localization::locale(), 'data-theme' => $theme !== 'system' ? $theme : null,
                'data-interface-prefix' => $surface === Surface::Administration ? \TinyCat\Support\Localization::locale() : (\TinyCat\Http\LocaleRouting::active() ?? ''),
                'data-interface-routes' => json_encode(\TinyCat\Http\LocaleRouting::patterns(), JSON_THROW_ON_ERROR),
                'data-interface-locales' => implode(',', array_keys(\TinyCat\Support\Languages::language_packages())),
                'data-ui-density' => $surface === Surface::Administration ? 'compact' : null,
                'data-date-format' => (string) \TinyCat\Core\Runtime\Startup::option('datetime.datetime', 'Y-m-d H:i:s'),
                'data-date-relative' => \TinyCat\Core\Runtime\Startup::option('datetime.relative', false) ? 'true' : 'false'],
            'bodyAttributes' => ['class' => $page['bodyClass'] ?? null, 'data-application-version' => \TinyCat\Support\Version::CURRENT,
                'data-current-user-id' => (int) ($authUser['id'] ?? 0), 'data-icon-sprite' => \TinyCat\Support\Assets::asset('App/Core/Ui/assets/icons.svg'),
                'data-fallback-avatar' => \TinyCat\Support\Assets::asset('App/Core/Ui/assets/fallback/avatar.svg'),
                'data-fallback-image' => \TinyCat\Support\Assets::asset('App/Core/Ui/assets/fallback/image.svg')],
            'styles' => array_values(array_unique([...\TinyCat\Support\CompiledAssets::styles($path), ...array_map(\TinyCat\Support\Assets::asset(...), (array) ($page['styles'] ?? []))])),
            'scripts' => \TinyCat\Support\CompiledAssets::scripts($path, $scripts), 'flashToasts' => $flashToasts,
            'robots' => $surface === Surface::PublicWeb ? '' : 'noindex,nofollow',
        ];
        return compact('authUser', 'theme', 'appName', 'frame');
    }

    /** @param array<mixed> $data */
    public static function publicHeader(array $data): string
    {
        $authenticated = ($data['authUser'] ?? null) !== null;
        $data['authenticated'] = $authenticated;
        $data['urls'] = [
            'home' => $data['pageUrls']['/'] ?? '/',
            'search' => $data['pageUrls']['/search/all'] ?? '/search/all',
            'login' => $data['pageUrls']['/login'] ?? '/login',
        ];
        $data['userMenu'] = new \TinyCat\Core\Ui\Markup((string) ($data['userMenu'] ?? ''));
        $data['notificationMenu'] = new \TinyCat\Core\Ui\Markup($authenticated
            ? \TinyCat\Core\Notifications\Views::menu([
                'current' => $data['current'] ?? '',
                'state' => $data['notificationState'] ?? [],
                'notifications' => $data['notificationItems'] ?? [],
            ]) : '');
        return \TinyCat\Core\Ui\Components::render('ui/public-header', $data);
    }

    /** @param array<mixed> $data
     * @param array<string, mixed>|null $document
     * @return array<mixed>
     */
    public static function prepare(array $data, ?array $document = null): array
    {
        $base = self::base($data, Surface::PublicWeb);
        $authUser = $base['authUser']; $theme = $base['theme']; $appName = $base['appName'];
        $title = $base['frame']['title'];
        $current = \TinyCat\Http\Request::normalizePath((string) ($data['current'] ?? \TinyCat\Http\Request::current()->path()));
        $actions = (string) ($data['actions'] ?? '');
        $siteLogoUrl = Site::site_logo_url(); $siteFaviconUrl = Site::site_favicon_url(); $siteIdentity = Branding::metadata();
        $searchQuery = trim((string) ($data['search_query'] ?? \TinyCat\Http\Request::current()->query('q', '')));
        $document ??= Metadata::document(['title' => $title, 'current' => (string) ($_SERVER['REQUEST_URI'] ?? $current), 'meta' => $data['meta'] ?? []]);
        $hasGlobalSearch = \TinyCat\Core\Discovery\Search::sources() !== [];
        $nav = Navigation::prepare((array) ($data['frontendNav'] ?? \TinyCat\Core\Runtime\EntryPages::navigation()), $current, false);
        $languageLinks = \TinyCat\Http\LocaleRouting::selector($current, \TinyCat\Http\Request::current()->query());
        $currentLanguageName = (string) (\TinyCat\Support\Languages::language_packages()[\TinyCat\Support\Localization::locale()] ?? \TinyCat\Support\Localization::locale());
        $languageFlagSprite = \TinyCat\Support\Assets::asset('App/Core/Ui/assets/icons.svg');
        $languageFlagId = 'flag-' . \TinyCat\Support\Localization::locale();
        $languageSuggestion = $authUser === null && http_response_code() < 400
            ? \TinyCat\Http\LocaleRouting::suggestion($languageLinks, (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')) : null;
        $pageUrls = [];
        foreach (['/', '/search', '/search/all', '/login', '/logout', '/privacy'] as $pagePath) { $pageUrls[$pagePath] = \TinyCat\Http\LocaleRouting::url($pagePath); }
        if ($current !== '/privacy' || \TinyCat\Http\LocaleRouting::active() !== null) { $pageUrls['/privacy'] = \TinyCat\Http\LocaleRouting::url('/privacy', \TinyCat\Support\Localization::locale()); }
        $privacyUrl = \TinyCat\Http\LocalUrls::absolute($pageUrls['/privacy']);
        $googleMeasurementId = Site::analyticsId();
        $analyticsConsent = (string) ($_COOKIE['tinycat_analytics_consent'] ?? '');
        $analyticsConfigured = $googleMeasurementId !== '';
        $captchaEnabled = \TinyCat\Core\Security\Captcha::isActive();
        $profileUrl = $authUser !== null ? (\TinyCat\Core\Identity\Integration::profileUrl((int) $authUser['id']) ?? '') : '';
        $profileNeedsEmail = $authUser !== null && trim((string) ($authUser['email'] ?? '')) === '';
        $userMenu = $authUser !== null ? \TinyCat\Core\Identity\Views::userMenu([
            'authUser' => $authUser, 'profileUrl' => $profileUrl, 'profileNeedsEmail' => $profileNeedsEmail, 'theme' => $theme,
        ]) : '';
        $viewerIsAdmin = \TinyCat\Core\Identity\Roles::isAdmin($authUser);
        $loginModalId = \TinyCat\Core\Identity\Login::auth_modal_id();
        $loginModalUrl = \TinyCat\Core\Identity\Login::auth_modal_url();
        $notificationState = [];
        $notificationItems = [];
        if ($authUser !== null) {
            $notificationUserId = (int) $authUser['id'];
            $notificationState = $data['notificationState'] ?? \TinyCat\Core\Notifications\Inbox::state($notificationUserId);
            $notificationItems = $data['notificationItems'] ?? \TinyCat\Core\Notifications\Inbox::items($notificationUserId, \TinyCat\Core\Notifications\Inbox::PREVIEW_LIMIT);
        }
        $publicHeader = self::publicHeader(compact('pageUrls', 'appName', 'authUser', 'current', 'loginModalId', 'loginModalUrl', 'nav', 'notificationItems', 'notificationState', 'searchQuery', 'siteLogoUrl', 'viewerIsAdmin', 'currentLanguageName', 'languageFlagSprite', 'languageFlagId', 'languageLinks', 'languageSuggestion', 'userMenu', 'hasGlobalSearch'));
        $consent = \TinyCat\Core\Ui\Components::render('ui/consent', [
            'show' => $analyticsConfigured && !in_array($analyticsConsent, ['granted', 'denied'], true),
            'googleMeasurementId' => $googleMeasurementId, 'privacyUrl' => $pageUrls['/privacy'],
            'captchaEnabled' => $captchaEnabled,
        ]);
        $publicFooter = ($data['privacyFooter'] ?? true) ? \TinyCat\Core\Ui\View::render('public-footer', ['privacyUrl' => $privacyUrl], __DIR__ . '/templates') : '';
        return compact('document', 'title', 'actions', 'current', 'siteFaviconUrl', 'siteIdentity', 'privacyUrl',
            'publicFooter', 'publicHeader', 'consent', 'hasGlobalSearch', 'userMenu', 'currentLanguageName', 'languageFlagSprite', 'languageFlagId',
            'languageSuggestion', 'pageUrls', 'languageLinks', 'analyticsConfigured', 'analyticsConsent', 'googleMeasurementId', 'nav',
            'notificationItems', 'notificationState', 'profileNeedsEmail', 'profileUrl', 'searchQuery', 'siteLogoUrl', 'viewerIsAdmin') + $base;
    }
}
