<?php
declare(strict_types=1);

namespace TinyCat\Core\Identity;

use TinyCat\Http\Request;
use TinyCat\Http\Response;
use TinyCat\Http\Router;
use TinyCat\Http\Session;
use TinyCat\Http\Web;
use TinyCat\Support\Localization;

final class Access
{
    /**
     * @return array<mixed>
     */
    public static function requireAuth(?string $redirect = null): array
    {
        $user = Authentication::auth();

        if ($user !== null) {
            return $user;
        }

        if (Router::isApiPath(Request::current()->path()) || Request::current()->wantsJson()) {
            Response::error(Localization::t('auth.login_required'), 401, 'unauthenticated', ['redirect' => '/login']);
        }

        Web::redirect(self::authRedirectUrl($redirect ?? '/login'));
    }

    /**
     * @param array<mixed> $roles
     * @return array<mixed>
     */
    public static function require_role(array|string $roles, ?string $redirect = null): array
    {
        $user = Access::requireAuth($redirect);

        if (Authentication::authIs($roles)) {
            return $user;
        }

        if (str_starts_with(Request::current()->path(), '/api') || Request::current()->wantsJson()) {
            Response::error(Localization::t('auth.forbidden'), 403, 'forbidden');
        }

        Session::flash('error', Localization::t('auth.forbidden'));
        Web::redirect($redirect ?? '/login');
    }

    /**
     * @return array<mixed>
     */
    public static function require_admin(?string $redirect = null): array
    {
        return Access::require_role('admin', $redirect);
    }

    private static function authRedirectUrl(string $target): string
    {
        $current = (string) ($_SERVER['REQUEST_URI'] ?? Request::current()->path());
        $currentPath = Request::current()->path((string) (parse_url($current, PHP_URL_PATH) ?: $current));

        if (
            $current !== ''
            && str_starts_with($current, '/')
            && !str_starts_with($current, '//')
            && !Router::isApiPath($currentPath)
            && !str_contains($target, 'next=')
            && $currentPath !== Request::current()->path((string) (parse_url($target, PHP_URL_PATH) ?: $target))
        ) {
            $target .= (str_contains($target, '?') ? '&' : '?') . 'next=' . rawurlencode($current);
        }

        return $target;
    }
}
