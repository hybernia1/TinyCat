<?php
declare(strict_types=1);

namespace TinyCat\Core\Runtime;

use Throwable;
use TinyCat\Core\Discovery\Search;
use TinyCat\Core\Identity\Authentication;
use TinyCat\Core\Identity\Roles;
use TinyCat\Core\Ui\Page;
use TinyCat\Core\Ui\PublicWeb;
use TinyCat\Core\Ui\Surface;
use TinyCat\Core\Ui\View;
use TinyCat\Http\Document;
use TinyCat\Http\LocaleRouting;
use TinyCat\Http\LocalUrls;
use TinyCat\Http\Request;
use TinyCat\Http\Response;
use TinyCat\Http\Router;
use TinyCat\Support\Config;
use TinyCat\Support\Localization;

/** Error responses remain usable when database-backed page composition fails. */
final class Errors
{
    public static function isAsset(string $path): bool
    {
        return preg_match('~\.(?:png|jpe?g|gif|webp|avif|svg|ico|css|js|mjs|woff2?|ttf|otf|eot)$~iD', $path) === 1
            || in_array(Request::current()->header('Sec-Fetch-Dest'), ['image', 'style', 'script', 'font'], true);
    }

    public static function exception(Throwable $exception): void
    {
        $status = Failure::status($exception);
        if (Router::isApiPath(Request::current()->path()) || Request::current()->wantsJson()) {
            Response::exception($exception);
        }
        Failure::report($exception);
        if (Debug::enabled() && $status >= 500) {
            Document::error(Debug::describe($exception), $status, 'text/plain');
            return;
        }
        self::respond($status, Failure::databaseUnavailable($exception));
    }

    public static function respond(int $status, bool $offline = false): void
    {
        $status = $status >= 400 && $status <= 599 ? $status : 500;
        Document::errorHeaders($status);
        $request = Request::current();
        $path = $request->path();
        $code = match ($status) {
            400 => 'bad_request', 401 => 'unauthenticated', 403 => 'forbidden', 404 => 'not_found', 405 => 'method_not_allowed', 429 => 'too_many_requests', 503 => 'maintenance', default => $status >= 500 ? 'server_error' : 'request_failed'
        };
        $fallback = match ($status) {
            404 => 'Page not found', 403 => 'Access denied', 405 => 'Method not allowed', 503 => 'Service temporarily unavailable', default => $status >= 500 ? 'Server error' : 'Request failed'
        };
        $title = $fallback;
        $errorPath = $path;
        if (!$offline) {
            try {
                $translated = Localization::t('errors.' . $code);
                if ($translated !== 'errors.' . $code) { $title = $translated; }
            } catch (Throwable $error) {
                $offline = Failure::databaseUnavailable($error);
            }
        }
        if (Router::isApiPath($path) || (!self::isAsset($path) && $request->wantsJson())) {
            Response::error($title, $status, $code);
        }
        if (self::isAsset($path) || str_starts_with($path, '/avatar/')) {
            $image = str_starts_with($path, '/avatar/') || $request->header('Sec-Fetch-Dest') === 'image'
                || preg_match('~\.(?:png|jpe?g|gif|webp|avif|svg|ico)$~iD', $path) === 1;
            $body = $image ? (string) file_get_contents(dirname(__DIR__) . '/Ui/assets/fallback/' . (str_starts_with($path, '/avatar/') ? 'avatar' : 'image') . '.svg') : $title;
            Document::error($body, $status, $image ? 'image/svg+xml' : 'text/plain');
            return;
        }
        // Localized home resolution reads settings. Never repeat a failed DB lookup.
        if (!$offline) {
            try {
                $errorPath = LocaleRouting::split($path)['path'];
            } catch (Throwable $error) {
                Failure::report($error);
                $offline = true;
            }
        }
        if (Router::responseType($errorPath) !== 'text/html' || preg_match('~[.](?:txt|xml|json)$~D', $path) === 1) {
            Document::error($title, $status);
            return;
        }
        header('Content-Type: text/html; charset=UTF-8');
        if ($request->method() === 'HEAD') {
            return;
        }
        $data = self::presentation($status, $title, $offline);
        if (!$offline && $status !== 503) {
            $level = ob_get_level();
            ob_start();
            try {
                $surface = Surface::forPath($errorPath) ?? Surface::Access;
                if ($surface === Surface::Administration && !Roles::isAdmin(Authentication::auth())) {
                    $surface = Surface::Access;
                }
                if ($surface === Surface::PublicWeb && !PublicWeb::enabled()) {
                    $surface = Surface::Access;
                }
                $data['searchUrl'] = $surface === Surface::PublicWeb && Search::sources() !== [] ? LocalUrls::absolute(LocaleRouting::url('/search/all')) : '';
                Page::render(['title' => $title, 'current' => $errorPath, 'public' => true, 'asset_path' => $surface->defaultAssetPath(), 'surface' => $surface->value, 'meta' => ['robots' => 'noindex,follow']], View::render('error', $data, dirname(__DIR__) . '/Ui/templates'));
                $body = (string) ob_get_clean();
                Document::error($body, $status, 'text/html');
                return;
            } catch (Throwable $exception) {
                while (ob_get_level() > $level) {
                    ob_end_clean();
                } Failure::report($exception);
            }
        }
        // This template needs no database, external assets or layout service.
        Document::error(View::render('errorFallback', $data, dirname(__DIR__) . '/Ui/templates'), $status, 'text/html');
    }

    /** Best-effort metadata only; the emergency document must not depend on DB reads.
     * @return array<string, int|string> */
    private static function presentation(int $status, string $title, bool $offline): array
    {
        $data = ['status' => $status, 'title' => $title, 'intro' => 'Please try again later.', 'locale' => 'en', 'homeUrl' => '/', 'homeLabel' => 'Home', 'searchUrl' => '', 'searchLabel' => 'Search'];
        if ($offline) { return $data; }
        try {
            $data['homeUrl'] = rtrim((string) Config::get('app.url', ''), '/') . '/';
        } catch (Throwable) {
        }
        try {
            $data['locale'] = Localization::locale();
            $data['intro'] = Localization::t('errors.intro');
            $data['homeLabel'] = Localization::t('public.not_found_home');
            $data['searchLabel'] = Localization::t('public.not_found_search');
            $data['homeUrl'] = rtrim((string) Config::get('app.url', ''), '/') . LocaleRouting::url('/');
        } catch (Throwable) {
        }
        return $data;
    }
}
