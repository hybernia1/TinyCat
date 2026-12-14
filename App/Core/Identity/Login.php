<?php
declare(strict_types=1);

namespace TinyCat\Core\Identity;

use TinyCat\Core\Security\Captcha;
use TinyCat\Core\Security\RequestLimits;
use TinyCat\Core\Ui\PublicWeb;
use TinyCat\Http\LocaleRouting;
use TinyCat\Http\LocalUrls;
use TinyCat\Http\Request;
use TinyCat\Http\Response;
use TinyCat\Http\Router;
use TinyCat\Support\Localization;

final class Login
{
    /**
     * @param array<mixed> $user
     */
    public static function auth_landing_url(?array $user = null): string
    {
        $user ??= Authentication::auth();
        $target = self::auth_safe_next_url(Integration::landing($user));
        $path = LocaleRouting::split(self::auth_next_path($target))['path'];
        if (($path === '/admin' || str_starts_with($path, '/admin/')) && !Roles::isAdmin($user)) {
            $target = '';
        }
        return $target !== '' ? $target : LocalUrls::resolve(PublicWeb::enabled() ? '/' : (Roles::isAdmin($user) ? '/admin' : '/account'));
    }

    public static function auth_next_path(string $next): string
    {
        return Request::current()->path((string) (parse_url($next, PHP_URL_PATH) ?: '/'));
    }

    public static function auth_safe_next_url(string $next): string
    {
        $next = Integration::normalizeNext(trim($next));

        if ($next === '' || !str_starts_with($next, '/') || str_starts_with($next, '//')) {
            return '';
        }

        $destinationPath = rawurldecode(explode('?', explode('#', $next, 2)[0], 2)[0]);
        if (preg_match('/[\x00-\x1f\x7f]/', $next . $destinationPath) === 1
            || str_contains($destinationPath, '\\') || str_starts_with($destinationPath, '//')) {
            return '';
        }

        $path = LocaleRouting::split(self::auth_next_path($next))['path'];
        if (!PublicWeb::enabled() && ($path === '/' || Router::isPublicWebPath($path))) {
            return '';
        }

        if (
            in_array($path, ['/login', '/register', '/install'], true)
            || $path === '/api'
            || str_starts_with($path, '/api/')
            || str_starts_with($path, '/install/')
        ) {
            return '';
        }

        return $next;
    }

    public static function auth_referer_next_url(): string
    {
        $referer = trim((string) ($_SERVER['HTTP_REFERER'] ?? ''));

        if ($referer === '') {
            return '';
        }

        $refererHost = strtolower((string) (parse_url($referer, PHP_URL_HOST) ?: ''));
        $currentHost = strtolower((string) (parse_url('http://' . (string) ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST) ?: ''));

        if ($refererHost === '' || $currentHost === '' || $refererHost !== $currentHost) {
            return '';
        }

        $path = (string) (parse_url($referer, PHP_URL_PATH) ?: '/');
        $query = (string) (parse_url($referer, PHP_URL_QUERY) ?: '');

        return Login::auth_safe_next_url($path . ($query !== '' ? '?' . $query : ''));
    }

    public static function auth_request_next_url(): string
    {
        $next = Login::auth_safe_next_url((string) Request::current()->input('next', ''));

        if ($next !== '') {
            return $next;
        }

        return Login::auth_referer_next_url();
    }

    public static function auth_url_with_next(string $path, string $next = ''): string
    {
        $next = Login::auth_safe_next_url($next);

        return LocalUrls::resolve($path) . ($next !== '' ? '?next=' . rawurlencode($next) : '');
    }

    /**
     * @param array<mixed> $user
     */
    public static function auth_redirect_after_login(?array $user, string $next = ''): string
    {
        $fallback = Login::auth_landing_url($user);
        $next = Login::auth_safe_next_url($next);

        if ($next === '') {
            return $fallback;
        }

        if (str_starts_with(Request::current()->path($next), '/admin') && !Roles::isAdmin($user)) {
            return $fallback;
        }

        return $next;
    }

    /**
     * @return array<mixed>
     */
    public static function auth_login_credentials(): array
    {
        return [
            'username' => trim((string) Request::current()->input('username', '')),
            'password' => (string) Request::current()->input('password', ''),
            'remember' => Request::current()->input('remember', ''),
        ];
    }

    /**
     * @return array<mixed>
     */
    public static function auth_login_request(): array
    {
        RequestLimits::requireAllowed('login');
        if (Captcha::loginRequired() && !Captcha::check('login')) {
            Response::error(Localization::t('auth.invalid_captcha'), 422, 'captcha_invalid', [
                'errors' => ['captcha' => [Localization::t('auth.invalid_captcha')]],
                'captcha' => Captcha::configuration('login'),
            ]);
        }

        if (!Login::auth_attempt(Login::auth_login_credentials())) {
            Captcha::recordLoginFailure();
            Response::error(Localization::t('auth.invalid_login'), 422, 'invalid_login', [
                'errors' => ['username' => [Localization::t('auth.invalid_login')]],
                'captcha' => Captcha::configuration('login', Captcha::loginRequired()),
            ]);
        }

        Captcha::clearLoginFailures();

        $user = Authentication::auth();
        $next = Login::auth_request_next_url();

        return [
            'user' => \TinyCat\Core\Identity\Resource::identity($user),
            'redirect' => Login::auth_redirect_after_login($user, $next),
        ];
    }

    public static function auth_modal_id(): string
    {
        return 'auth-modal';
    }

    public static function auth_modal_mode(string $mode): string
    {
        return in_array($mode, ['login', 'register', 'recovery', 'reset'], true) ? $mode : 'login';
    }

    public static function auth_modal_url(string $mode = 'login', string $next = ''): string
    {
        return '/api/users/authentication?' . http_build_query(['mode' => self::auth_modal_mode($mode), 'next' => Login::auth_safe_next_url($next)]);
    }

    /**
     * @param array<mixed> $credentials
     */
    public static function auth_attempt(array $credentials): bool
    {
        $password = $credentials['password'] ?? null;

        if (is_string($password) && Passwords::tooLong($password)) {
            return false;
        }

        return Authentication::authAttempt($credentials);
    }
}
