<?php
declare(strict_types=1);

namespace TinyCat\Core\Ui;

use TinyCat\Core\Identity\Authentication;
use TinyCat\Core\Installation\Installer;
use TinyCat\Core\Modules\ComponentLookup;
use TinyCat\Core\Modules\{Contributions, DashboardWidget, LocalizedRoute, NavigationItem};
use TinyCat\Core\Modules\CrawlerHint;
use TinyCat\Core\Modules\PlayerOrigins;
use TinyCat\Core\Modules\ProvidesContributions;
use TinyCat\Core\Modules\SitemapSection;
use TinyCat\Core\Runtime\Debug;
use TinyCat\Core\Runtime\{Errors, HttpPolicy, Startup};
use TinyCat\Core\Security\Captcha;
use TinyCat\Core\Updates\Manager;
use TinyCat\Http\Api;
use TinyCat\Http\{LocaleRouting, Request, Response, Router};
use TinyCat\Http\LocalUrls;
use TinyCat\Http\Web;
use TinyCat\Support\AssetCompiler;
use TinyCat\Support\Localization;

/** Mandatory web surface. Functional modules contribute content, never the HTTP pipeline. */
final class Platform implements ProvidesContributions
{
    public static function initialize(): void
    {
        Router::configurePublicWeb(PublicWeb::enabled(...));
        Startup::$exception = static function (\Throwable $error): void { Errors::exception($error); };
        Startup::provideHttp('tinycat.core', new HttpPolicy(
            headers: self::securityPolicy(...),
            prepare: static function (string $path): ?string {
                $path = LocaleRouting::prepare($path);
                if (LocaleRouting::active() !== null && $path === '/' && parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) === '/' . LocaleRouting::active()
                    && in_array(Request::current()->method(), ['GET', 'HEAD'], true)) {
                    Web::redirect(LocaleRouting::url('/') . (!empty($_SERVER['QUERY_STRING']) ? '?' . (string) $_SERVER['QUERY_STRING'] : ''), 301);
                }
                if (self::installation($path) && !Manager::installationPending() && Installer::isComplete()) {
                    Errors::respond(404);
                    return null;
                }
                return $path;
            }, maintenanceExempt: static fn (string $path): bool => Branding::handles($path),
            databaseExempt: static fn (string $path): bool => self::installation($path) || Branding::handles($path) || (bool) Startup::option('install.complete', false),
            databaseUnavailable: static function (string $path): void {
                if (Router::isApiPath($path) || Request::current()->wantsJson()) {
                    Response::error(Localization::t('install.messages.db_not_ready'), 503, 'database_not_ready', ['redirect' => '/install']);
                }
                Web::redirect('/install');
            }, beforeDispatch: static function (string $path): void {
                if (LocaleRouting::supports($path) || Router::isApiPath($path)) {
                    Authentication::applyLocale();
                    LocaleRouting::apply();
                    header('Vary: Accept-Language, X-TinyCat-Locale', false);
                }
            }, notFound: static function (): void { Errors::respond(404); },
        ));
        Manager::configure(Startup::option(...), static function (int $status): void { Errors::respond($status); });
    }

    public static function contributions(): Contributions
    {
        return new Contributions(
            sitemaps: [new SitemapSection('pages', static fn (): int => count(Information::pages()), static fn (int $limit, int $offset): array => array_slice(Information::pages(), $offset, $limit), 10)], crawlerHints: [new CrawlerHint('tinycat.core.llms', static fn (): string => 'AI and LLM context: ' . LocalUrls::absolute('/llms.txt'))], componentLookups: [new ComponentLookup('dashboard.statistics', Admin\Statistics::fieldLookup(...))], localizedRoutes: [
            new LocalizedRoute('core.home', '^/$'),
            new LocalizedRoute('core.identity', '^/(?:login|register|logout)$', ['next']),
            new LocalizedRoute('core.recovery', '^/recovery$', ['token', 'next']),
            new LocalizedRoute('core.account', '^/account$'),
            new LocalizedRoute('core.notifications', '^/notifications$'),
            new LocalizedRoute('core.privacy', '^/privacy$', translatedDocument: true),
            new LocalizedRoute('core.search', '^/search/all$', ['q', 'collection']),
        ], widgets: [new DashboardWidget('core.statistics', Admin\Statistics::widget(...), -10, type: 'metrics', title: static fn (): string => Localization::t('admin.widgets.stats'), icon: 'chart', visible: static fn (): bool => Admin\Statistics::groups() !== [])], navigation: [new NavigationItem('tinycat.core.modules', static fn (): array => ['href' => '/admin/modules', 'icon' => 'settings', 'label' => Localization::t('modules.title')], 65), new NavigationItem('tinycat.core.dashboard', static fn (): array => ['href' => '/admin', 'icon' => 'dashboard', 'label' => Localization::t('common.dashboard')], 0),
            new NavigationItem('tinycat.core.cache', static fn (): array => ['href' => '/admin/cache', 'icon' => 'database', 'label' => Localization::t('admin.cache.title')], 65)]);
    }

    public static function register(Api $api): void
    {
        Information::register();
        $api->get('/site/dashboard-stats', static function (Request $request): array {
            $request->validated(['stats' => 'required|string|max:80']);
            return Admin\Statistics::resource((string) $request->input('stats'));
        }, 'admin');
        Router::route('GET', '/admin/cache', Admin\CachePage::respond(...));
        $api->post('/site/asset-builds', static function (): array {
            $result = AssetCompiler::regenerate();
            return $result + ['redirect' => '/admin/cache'];
        }, 'admin', 200);
        $api->post('/site/cache-resets', static fn (): array => ['reset' => Debug::resetOpcache(), 'redirect' => '/admin/cache'], 'admin', 200);
    }

    /** @return array<string, string> */
    private static function securityPolicy(): array
    {
        $analyticsConfigured = Site::analyticsId() !== '';
        $analyticsInlineAllowed = $analyticsConfigured && ($_COOKIE['tinycat_analytics_consent'] ?? '') === 'granted';
        $captchaProvider = Captcha::provider();
        $captchaEnabled = Captcha::isActive();
        $captchaCsp = $captchaEnabled ? match ($captchaProvider) {
            'recaptcha' => ['script' => ' https://www.google.com https://www.gstatic.com', 'connect' => ' https://www.google.com https://www.gstatic.com', 'frame' => ' https://www.google.com https://www.recaptcha.net'],
            'turnstile' => ['script' => ' https://challenges.cloudflare.com', 'connect' => ' https://challenges.cloudflare.com', 'frame' => ' https://challenges.cloudflare.com'],
            'hcaptcha' => ['script' => ' https://js.hcaptcha.com https://hcaptcha.com https://*.hcaptcha.com', 'connect' => ' https://hcaptcha.com https://*.hcaptcha.com', 'frame' => ' https://hcaptcha.com https://*.hcaptcha.com'],
            default => ['script' => '', 'connect' => '', 'frame' => ''],
        } : ['script' => '', 'connect' => '', 'frame' => ''];
        return [
            'script-src' => "'self'" . ($analyticsConfigured ? ' https://www.googletagmanager.com' : '') . ($analyticsInlineAllowed ? " 'unsafe-inline'" : '') . $captchaCsp['script'],
            'connect-src' => "'self'" . ($analyticsConfigured ? ' https://www.google-analytics.com https://region1.google-analytics.com' : '') . $captchaCsp['connect'],
            'frame-src' => "'self' " . implode(' ', PlayerOrigins::current()) . $captchaCsp['frame'],
        ];
    }

    private static function installation(string $path): bool
    {
        return $path === '/install' || str_starts_with($path, '/install/') || $path === '/api/installation' || str_starts_with($path, '/api/installation/');
    }
}
