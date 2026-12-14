<?php
declare(strict_types=1);

namespace TinyCat\Core\Ui;

use TinyCat\Core\Discovery\Search;
use TinyCat\Core\Identity\Authentication;
use TinyCat\Core\Identity\Integration;
use TinyCat\Core\Identity\Login;
use TinyCat\Core\Identity\Profile;
use TinyCat\Core\Identity\Roles;
use TinyCat\Core\Notifications\Inbox;
use TinyCat\Core\Notifications\Views;
use TinyCat\Core\Runtime\EntryPages;
use TinyCat\Core\Runtime\Startup;
use TinyCat\Core\Security\Captcha;
use TinyCat\Core\Security\Csrf;
use TinyCat\Http\LocaleRouting;
use TinyCat\Http\LocalUrls;
use TinyCat\Http\Request;
use TinyCat\Http\Session;
use TinyCat\Support\Assets;
use TinyCat\Support\CompiledAssets;
use TinyCat\Support\Languages;
use TinyCat\Support\Localization;
use TinyCat\Support\Version;

final class DocumentData
{
    /** Read document session data together, releasing the lock before assets, SQL or rendering.
     * @return array{csrfToken: string, messages: array<string, mixed>} */
    public static function sessionData(?string $csrfToken = null): array
    {
        return Session::scoped(static fn (): array => [
            'csrfToken' => $csrfToken ?? Csrf::token(),
            'messages' => Session::pullFlashes(['success', 'error', 'warning', 'info']),
        ]);
    }

    /** Common surface data; access pages never load public navigation or inbox.
     * @param array<string, mixed> $page
     * @return array<string, mixed> */
    public static function base(array $page, Surface $surface): array
    {
        $authUser = Authentication::auth();
        $theme = Profile::theme((string) ($authUser['theme'] ?? 'system'));
        $appName = Site::site_name();
        $session = self::sessionData(isset($page['csrfToken']) ? (string) $page['csrfToken'] : null);
        $flashToasts = [];
        foreach (['success' => 'success', 'error' => 'danger', 'warning' => 'warning', 'info' => 'info'] as $key => $type) {
            $message = $session['messages'][$key];
            if (is_string($message) && $message !== '') {
                $flashToasts[] = ['message' => $message, 'type' => $type];
            }
        }
        $scripts = [];
        foreach ((array) ($page['scripts'] ?? []) as $script) {
            if (!is_string($script)) {
                throw new \InvalidArgumentException('Page scripts must be paths.');
            }
            $scripts[] = $script;
        }
        $path = $surface->assetPath($page);
        $frame = [
            'minifyHtml' => (bool) Startup::option('performance.minify_html', false),
            'title' => (string) ($page['title'] ?? $appName), 'csrfToken' => $session['csrfToken'],
            'htmlAttributes' => ['lang' => Localization::locale(), 'data-theme' => $theme !== 'system' ? $theme : null,
                'data-interface-prefix' => $surface === Surface::Administration ? Localization::locale() : (LocaleRouting::active() ?? ''),
                'data-interface-routes' => json_encode(LocaleRouting::patterns(), JSON_THROW_ON_ERROR),
                'data-interface-locales' => implode(',', array_keys(Languages::language_packages())),
                'data-ui-density' => $surface === Surface::Administration ? 'compact' : null,
                'data-date-format' => (string) Startup::option('datetime.datetime', 'Y-m-d H:i:s'),
                'data-date-relative' => Startup::option('datetime.relative', false) ? 'true' : 'false'],
            'bodyAttributes' => ['class' => $page['bodyClass'] ?? null, 'data-application-version' => Version::CURRENT,
                'data-current-user-id' => (int) ($authUser['id'] ?? 0), 'data-icon-sprite' => Assets::asset('App/Core/Ui/assets/icons.svg'),
                'data-fallback-avatar' => Assets::asset('App/Core/Ui/assets/fallback/avatar.svg'),
                'data-fallback-image' => Assets::asset('App/Core/Ui/assets/fallback/image.svg')],
            'styles' => array_values(array_unique([...CompiledAssets::styles($path), ...array_map(Assets::asset(...), (array) ($page['styles'] ?? []))])),
            'scripts' => CompiledAssets::scripts($path, $scripts), 'flashToasts' => $flashToasts,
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
        $data['userMenu'] = new Markup((string) ($data['userMenu'] ?? ''));
        $data['notificationMenu'] = new Markup($authenticated
            ? Views::menu([
                'current' => $data['current'] ?? '',
                'state' => $data['notificationState'] ?? [],
                'notifications' => $data['notificationItems'] ?? [],
            ]) : '');
        return Components::render('ui/public-header', $data);
    }

    /** @param array<mixed> $data
     * @param array<string, mixed>|null $document
     * @return array<mixed>
     */
    public static function prepare(array $data, ?array $document = null): array
    {
        $base = self::base($data, Surface::PublicWeb);
        $authUser = $base['authUser'];
        $theme = $base['theme'];
        $appName = $base['appName'];
        $title = $base['frame']['title'];
        $current = Request::normalizePath((string) ($data['current'] ?? Request::current()->path()));
        $actions = (string) ($data['actions'] ?? '');
        $siteLogoUrl = Site::site_logo_url();
        $siteFaviconUrl = Site::site_favicon_url();
        $siteIdentity = Branding::metadata();
        $searchQuery = trim((string) ($data['search_query'] ?? Request::current()->query('q', '')));
        $document ??= Metadata::document(['title' => $title, 'current' => (string) ($_SERVER['REQUEST_URI'] ?? $current), 'meta' => $data['meta'] ?? []]);
        $hasGlobalSearch = Search::sources() !== [];
        $nav = Navigation::prepare((array) ($data['frontendNav'] ?? EntryPages::navigation()), $current, false);
        $languageLinks = LocaleRouting::selector($current, Request::current()->query());
        $currentLanguageName = (string) (Languages::language_packages()[Localization::locale()] ?? Localization::locale());
        $languageFlagSprite = Assets::asset('App/Core/Ui/assets/icons.svg');
        $languageFlagId = 'flag-' . Localization::locale();
        $languageSuggestion = $authUser === null && http_response_code() < 400
            ? LocaleRouting::suggestion($languageLinks, (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')) : null;
        $pageUrls = [];
        foreach (['/', '/search', '/search/all', '/login', '/logout', '/privacy'] as $pagePath) {
            $pageUrls[$pagePath] = LocaleRouting::url($pagePath);
        }
        if ($current !== '/privacy' || LocaleRouting::active() !== null) {
            $pageUrls['/privacy'] = LocaleRouting::url('/privacy', Localization::locale());
        }
        $privacyUrl = LocalUrls::absolute($pageUrls['/privacy']);
        $googleMeasurementId = Site::analyticsId();
        $analyticsConsent = (string) ($_COOKIE['tinycat_analytics_consent'] ?? '');
        $analyticsConfigured = $googleMeasurementId !== '';
        $captchaEnabled = Captcha::isActive();
        $profileUrl = $authUser !== null ? (Integration::profileUrl((int) $authUser['id']) ?? '') : '';
        $profileNeedsEmail = $authUser !== null && trim((string) ($authUser['email'] ?? '')) === '';
        $userMenu = $authUser !== null ? \TinyCat\Core\Identity\Views::userMenu([
            'authUser' => $authUser, 'profileUrl' => $profileUrl, 'profileNeedsEmail' => $profileNeedsEmail, 'theme' => $theme,
        ]) : '';
        $viewerIsAdmin = Roles::isAdmin($authUser);
        $loginModalId = Login::auth_modal_id();
        $loginModalUrl = Login::auth_modal_url();
        $notificationState = [];
        $notificationItems = [];
        if ($authUser !== null) {
            $notificationUserId = (int) $authUser['id'];
            $notificationState = $data['notificationState'] ?? Inbox::state($notificationUserId);
            $notificationItems = $data['notificationItems'] ?? Inbox::items($notificationUserId, Inbox::PREVIEW_LIMIT);
        }
        $publicHeader = self::publicHeader(compact('pageUrls', 'appName', 'authUser', 'current', 'loginModalId', 'loginModalUrl', 'nav', 'notificationItems', 'notificationState', 'searchQuery', 'siteLogoUrl', 'viewerIsAdmin', 'currentLanguageName', 'languageFlagSprite', 'languageFlagId', 'languageLinks', 'languageSuggestion', 'userMenu', 'hasGlobalSearch'));
        $consent = Components::render('ui/consent', [
            'show' => $analyticsConfigured && !in_array($analyticsConsent, ['granted', 'denied'], true),
            'googleMeasurementId' => $googleMeasurementId, 'privacyUrl' => $pageUrls['/privacy'],
            'captchaEnabled' => $captchaEnabled,
        ]);
        $publicFooter = ($data['privacyFooter'] ?? true) ? View::render('public-footer', ['privacyUrl' => $privacyUrl], __DIR__ . '/templates') : '';
        return compact('document', 'title', 'actions', 'current', 'siteFaviconUrl', 'siteIdentity', 'privacyUrl',
            'publicFooter', 'publicHeader', 'consent', 'hasGlobalSearch', 'userMenu', 'currentLanguageName', 'languageFlagSprite', 'languageFlagId',
            'languageSuggestion', 'pageUrls', 'languageLinks', 'analyticsConfigured', 'analyticsConsent', 'googleMeasurementId', 'nav',
            'notificationItems', 'notificationState', 'profileNeedsEmail', 'profileUrl', 'searchQuery', 'siteLogoUrl', 'viewerIsAdmin') + $base;
    }
}
