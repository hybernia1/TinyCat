<?php
declare(strict_types=1);

namespace TinyCat\Core\Discovery;

use TinyCat\Core\Identity\Authentication;
use TinyCat\Core\Identity\Login;
use TinyCat\Core\Modules\{Resources, SearchSource};
use TinyCat\Core\Security\Captcha;
use TinyCat\Core\Security\RateLimiter;
use TinyCat\Core\Security\RateLimitPolicy;
use TinyCat\Core\Ui\Components;
use TinyCat\Core\Ui\Markup;
use TinyCat\Core\Ui\Page;
use TinyCat\Http\{Api, Request, Router};
use TinyCat\Http\HttpException;
use TinyCat\Http\LocalUrls;
use TinyCat\Http\Result;
use TinyCat\Http\Session;
use TinyCat\Support\Localization;

/** Bounded fan-out over active sources. Owners retain SQL, visibility and cursors. */
final class Search
{
    public const int MAX_QUERY_LENGTH = 80;
    public const int SUGGESTION_WINDOW = 60;
    public const int SUGGESTION_MAX = 120;
    public const int ACCOUNT_WINDOW = 3600;
    public const int ACCOUNT_MAX = 900;
    public const int GUEST_WINDOW = 300;
    public const int GUEST_MAX = 120;

    public static function valid(string $query, int $minimum = 2): bool
    {
        $length = mb_strlen($query, 'UTF-8');
        return $length >= $minimum && $length <= self::MAX_QUERY_LENGTH;
    }

    public static function normalize(string $query): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $query));
    }

    /** @return list<SearchSource> */
    public static function sources(): array
    {
        return Resources::registries()->entries->search;
    }

    /** @param list<string> $selected
     * @return array<string, mixed> */
    public static function suggestions(string $query, int $limit = 5, array $selected = [], int $minimum = 2): array
    {
        $limit = max(1, min(12, $limit));
        $query = self::normalize($query);
        $collections = [];
        $result = [];
        $guarded = false;
        foreach (self::sources() as $source) {
            if ($selected !== [] && !in_array($source->id, $selected, true)) {
                continue;
            }
            $collections[] = ['id' => $source->id, 'name' => Localization::t($source->label)];
            $result[$source->id] = [];
            if ($source->suggest !== null && self::valid($query, max(1, $minimum, $source->suggestMinimum ?? $source->minimum))) {
                if (!$guarded) {
                    self::guard(true);
                    $guarded = true;
                }
                if ($source->authorize !== null) {
                    ($source->authorize)('suggest', $query);
                }
                $result[$source->id] = array_slice(($source->suggest)($query, $limit), 0, $limit);
            }
        }
        return ['query' => $query, 'collections' => $collections] + $result;
    }

    /** @param array<string, mixed> $cursor
     * @return array{query: string, collections: list<array<string, mixed>>} */
    public static function query(string $query, string $selected = '', array $cursor = [], int $limit = 20): array
    {
        foreach ($cursor as $key => $value) {
            if (!is_scalar($value) || strlen((string) $value) > 120) {
                throw new HttpException('Invalid search cursor.', 400, 'bad_request');
            }
        }
        $limit = $selected === '' ? 5 : max(1, min(20, $limit));
        $query = self::normalize($query);
        $groups = [];
        $guarded = false;
        $found = $selected === '';
        foreach (self::sources() as $source) {
            if ($selected !== '' && $source->id !== $selected) {
                continue;
            }
            $found = true;
            $page = ['items' => [], 'cursor' => [], 'done' => true];
            if (self::valid($query, $source->minimum)) {
                if (!$guarded) {
                    self::guard();
                    $guarded = true;
                }
                if ($source->authorize !== null) {
                    ($source->authorize)('query', $query);
                }
                $page = ($source->search)($query, $cursor, $limit);
            }
            $next = $page['cursor'] === [] ? '' : '/search/all?' . http_build_query(['q' => $query, 'collection' => $source->id, 'cursor' => $page['cursor']]);
            $groups[] = ['id' => $source->id, 'name' => Localization::t($source->label), 'items' => $page['items'], 'next_url' => $next, 'done' => $page['done']];
        }
        if (!$found) {
            throw new HttpException('Search collection is not active.', 404, 'not_found');
        }
        return ['query' => $query, 'collections' => $groups];
    }

    /** Technical attempt budgets are shared by every collection, independently of domain data.
     * @return array<string, mixed>|null */
    public static function blocked(bool $suggest = false, bool $stateless = false): ?array
    {
        $user = $stateless ? null : Authentication::auth();
        if (RateLimitPolicy::isExempt($user)) {
            return null;
        }
        $subject = $user !== null ? 'user:' . (int) $user['id'] : RateLimiter::rate_limit_ip();
        $window = $suggest ? self::SUGGESTION_WINDOW : ($user !== null ? self::ACCOUNT_WINDOW : self::GUEST_WINDOW);
        $limit = $suggest ? self::SUGGESTION_MAX : ($user !== null ? self::ACCOUNT_MAX : self::GUEST_MAX);
        $action = $suggest ? 'search_suggestions' : ($user !== null ? 'search' : 'search_guest');
        if (!RateLimiter::consume($subject, $action, $window, $limit)) {
            return ['code' => 'action_limited', 'message' => Localization::t('errors.too_many_requests'), 'login_url' => $user !== null ? '' : '/login', 'retry_after' => RateLimiter::window_retry_after($window)];
        }
        if ($suggest || $stateless || $user !== null || !Captcha::isActive()) {
            return null;
        }
        Session::start();
        $now = time();
        $state = $_SESSION['_tinycat_search_guard'] ?? [];
        if (!is_array($state)) {
            $state = [];
        }
        if ((int) ($state['started_at'] ?? 0) <= $now - self::GUEST_WINDOW) {
            $state = ['started_at' => $now, 'count' => 0, 'unlocked_until' => (int) ($state['unlocked_until'] ?? 0)];
        }
        if ((int) ($state['unlocked_until'] ?? 0) >= $now) {
            return null;
        }
        $state['count'] = (int) ($state['count'] ?? 0) + 1;
        $_SESSION['_tinycat_search_guard'] = $state;
        if ($state['count'] <= 10) {
            return null;
        }
        return ['code' => 'captcha_required', 'message' => Localization::t('public.search_captcha_required'), 'captcha' => Captcha::configuration('search'), 'verify_url' => '/api/search/challenges', 'login_url' => '/login', 'retry_after' => max(1, (int) $state['started_at'] + self::GUEST_WINDOW - $now)];
    }

    public static function guard(bool $suggest = false, bool $stateless = false): void
    {
        $blocked = self::blocked($suggest, $stateless);
        if ($blocked !== null) {
            throw new HttpException((string) $blocked['message'], 429, (string) $blocked['code'], $blocked);
        }
    }

    public static function unlock(): void
    {
        Session::start();
        $_SESSION['_tinycat_search_guard'] = ['started_at' => time(), 'count' => 0, 'unlocked_until' => time() + 600];
    }

    public static function challenge(Request $request): Result
    {
        if (!Captcha::check('search')) {
            throw new HttpException(Localization::t('auth.invalid_captcha'), 422, 'captcha_invalid', ['captcha' => Captcha::configuration('search')]);
        }
        self::unlock();
        $next = Login::auth_safe_next_url((string) $request->input('next', ''));
        return new Result(['unlocked' => true] + ($next !== '' ? ['redirect' => $next] : []), Localization::t('public.search_captcha_unlocked'), [], 'search_search_captcha_unlocked');
    }

    public static function register(Api $api): void
    {
        $api = $api->forPublicWeb();
        $api->get('/search', static function (Request $r): array {
            $r->validated(['q' => 'string|max:80']);
            return self::suggestions((string) $r->input('q', ''));
        });
        $api->post('/search/challenges', self::challenge(...), 'public', 200);
        $api->get('/search/query', static fn (Request $r): array => self::requestQuery($r, true));
        Router::route(['GET', 'HEAD'], '/search/all', self::respond(...), publicWeb: true);
    }

    public static function respond(): void
    {
        $r = Request::current();
        $data = self::requestQuery($r);
        $selected = (string) $r->input('collection', '');
        $sources = [];
        $navigation = [['label' => Localization::t('common.all'), 'icon' => 'search', 'url' => LocalUrls::resolve('/search/all?' . http_build_query(['q' => $data['query']])), 'active' => $selected === '']];
        foreach (self::sources() as $source) {
            $navigation[] = ['label' => Localization::t($source->label), 'icon' => $source->icon, 'url' => LocalUrls::resolve('/search/all?' . http_build_query(['q' => $data['query'], 'collection' => $source->id])), 'active' => $selected === $source->id];
            $sources[$source->id] = $source;
        }
        foreach ($data['collections'] as &$group) {
            $source = $sources[$group['id']];
            if ($group['items'] !== [] && $source->render !== null) {
                $group['content'] = new Markup(($source->render)($group['items']));
            }
            $group['next_url'] = LocalUrls::resolve($group['next_url']);
        }
        unset($group);
        $title = Localization::t('common.search');
        $content = Components::render('ui/search-page', ['result' => $data]);
        Page::render(['title' => $title, 'navigation' => $navigation, 'current' => '/search/all', 'public' => true, 'search_query' => $data['query'], 'meta' => ['robots' => 'noindex,nofollow']], $content);
    }

    /** @return array{query: string, collections: list<array<string, mixed>>} */
    private static function requestQuery(Request $r, bool $withLimit = false): array
    {
        $rules = ['q' => 'string|max:80', 'collection' => 'string|max:80'];
        if ($withLimit) {
            $rules['limit'] = 'integer|min:1|max:20';
        }
        $r->validated($rules);
        $cursor = $r->input('cursor', []);
        if (!is_array($cursor)) {
            throw new HttpException('Invalid search cursor.', 400, 'bad_request');
        }
        return self::query((string) $r->input('q', ''), (string) $r->input('collection', ''), $cursor, $withLimit ? (int) $r->input('limit', 20) : 20);
    }
}
