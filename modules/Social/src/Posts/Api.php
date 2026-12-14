<?php
declare(strict_types=1);

namespace TinyCat\Social\Posts;

use TinyCat\Core\Identity\Access;

use TinyCat\Core\Identity\Api as IdentityApi;
use TinyCat\Core\Identity\Authentication;
use TinyCat\Core\Security\RateLimiter;
use TinyCat\Database\Connection;

use TinyCat\Http\Api as Registrar;
use TinyCat\Http\Request;
use TinyCat\Http\Response;
use TinyCat\Http\Result;
use TinyCat\Social\Discussion\Comments;
use TinyCat\Social\Moderation\ActionPolicy;
use TinyCat\Social\Profiles\Profiles;
use TinyCat\Support\Localization;

final class Api
{
    public static function register(Registrar $api): void
    {
        $api = $api->forPublicWeb();
        $api->get('/social/statuses', self::listing(...));
        // Published HTML/feed links keep their resolver, never a second publication API.
        $api->get('/statuses/{id:[0-9]+}/links/{hash:[a-f0-9]{64}}', self::contentLink(...));
        $api->get('/statuses/{id:[0-9]+}/comments/{commentId:[0-9]+}/links/{hash:[a-f0-9]{64}}', self::contentLink(...));

        $api->get('/social/statuses/{id:[0-9]+}/links/{hash:[a-f0-9]{64}}', static fn (Request $r, array $p): array => self::contentLink($r, $p));
        $api->get('/social/statuses/{id:[0-9]+}/comments/{commentId:[0-9]+}/links/{hash:[a-f0-9]{64}}', static fn (Request $r, array $p): array => self::contentLink($r, $p));
        $api->get('/social/statuses/{id:[0-9]+}/embed', static function (Request $request, array $params): array {
            $data = Embed::sharing((int) $params['id']);
            if ($data === null) {
                Response::error(Localization::t('public.status_not_found'), 404, 'status_not_found');
            }
            return $data;
        });
        $api->post('/social/statuses', static fn (): Result => self::write(static fn (): array => Actions::status_json_create(IdentityApi::actor()), 'create'));
        $api->get('/social/statuses/{id:[0-9]+}', static fn (Request $r, array $p): array => self::detail((int) $p['id']));
        $api->patch('/social/statuses/{id:[0-9]+}', static fn (Request $r, array $p): Result => self::update((int) $p['id']));
        $api->delete('/social/statuses/{id:[0-9]+}', static fn (Request $r, array $p): Result => self::delete((int) $p['id']));
        $api->get('/social/statuses/{id:[0-9]+}/comments', self::comments(...));
        $api->post('/social/statuses/{id:[0-9]+}/comments', static function (Request $r, array $p): Result {
            $r->validated(['parent_id' => 'integer|min:0']);
            return self::write(static fn (): array => Actions::status_json_comment((int) $p['id'], max(0, (int) $r->input('parent_id', 0)), IdentityApi::actor()), 'comment');
        });
        $api->patch('/social/statuses/{id:[0-9]+}/comments/{commentId:[0-9]+}', static function (Request $r, array $p): Result {
            self::commentTarget($p);
            return self::write(static fn (): array => Actions::status_json_comment_update((int) $p['commentId'], IdentityApi::actor()), 'comment_update');
        });
        $api->delete('/social/statuses/{id:[0-9]+}/comments/{commentId:[0-9]+}', static function (Request $r, array $p): Result {
            self::commentTarget($p);
            return self::write(static fn (): array => Actions::status_json_comment_delete((int) $p['commentId'], IdentityApi::actor()), 'comment_delete');
        });
        $api->get('/social/statuses/{id:[0-9]+}/comments/{commentId:[0-9]+}/revisions', static function (Request $r, array $p): array {
            $comment = self::commentTarget($p);
            if (!Comments::status_comment_can_edit($comment, IdentityApi::actor())) {
                Response::error(Localization::t('auth.forbidden'), 403, 'forbidden');
            }
            return ['items' => Comments::readHistory((string) ($comment['comments_diff'] ?? ''))];
        }, 'user');
        foreach (['put', 'delete'] as $method) {
            $api->$method('/social/statuses/{id:[0-9]+}/likes/me', static fn (Request $r, array $p): Result => self::write(static fn (): array => Actions::status_json_react((int) $p['id'], IdentityApi::actor(), $r->method() === 'PUT'), 'react'));
            $api->$method('/social/statuses/{id:[0-9]+}/comments/{commentId:[0-9]+}/likes/me', static function (Request $r, array $p): Result {
                self::commentTarget($p);
                return self::write(static fn (): array => Actions::status_json_comment_like((int) $p['commentId'], IdentityApi::actor(), $r->method() === 'PUT'), 'comment_like');
            });
        }
    }

    /** Shared mutation contract; the registrar owns transport access and availability. */
    public static function update(int $id): Result
    {
        return self::write(static fn (): array => Actions::status_json_update($id, IdentityApi::actor()), 'update');
    }

    public static function delete(int $id): Result
    {
        return self::write(static fn (): array => Actions::status_json_delete($id, IdentityApi::actor()), 'delete');
    }

    /** JSON clients receive the standard envelope; native link navigation receives a temporary redirect.
     * @param array<string, string> $params
     * @return array{url: string, original_url: string} */
    private static function contentLink(Request $request, array $params): array
    {
        return ContentLinks::response($request, ContentLinks::resolve((int) $params['id'], $params['hash'], (int) ($params['commentId'] ?? 0)));
    }

    private static function listing(Request $request): Result
    {
        $context = (string) $request->input('context', 'home');
        $limit = max(1, min(50, (int) $request->input('limit', Feed::public_status_page_limit())));
        $params = [];
        foreach (['feed', 'author_id', 'tag', 'cursor_at', 'cursor_id', 'media'] as $key) {
            $params[$key] = $request->input($key, '');
        }
        $user = Authentication::auth();
        $feed = Feed::collection($context, $limit, $params, $user);
        return new Result(['items' => Resource::posts($feed['items'], $user), 'context' => $feed['context'], 'feed' => $feed['feed'],
            'login_required' => $feed['login_required']], null, ['pagination' => ['next_url' => $feed['next_url'], 'done' => $feed['next_url'] === '']]);
    }

    /** @param array<string, string> $params */
    private static function comments(Request $request, array $params): Result
    {
        $id = (int) $params['id'];
        if (Feed::public_status_item($id) === null) {
            Response::error(Localization::t('account.messages.status_not_found'), 404, 'status_not_found');
        }
        $page = Comments::page($id, max(0, (int) $request->input('parent_id', 0)), trim((string) $request->input('cursor_at', '')), max(0, (int) $request->input('cursor_id', 0)), (int) $request->input('limit', Feed::public_status_page_limit()));
        $user = Authentication::auth();
        return new Result(['items' => Resource::comments($page['items'], $user), 'viewer' => $user === null ? null : Profiles::resource($user)], null, ['pagination' => ['next_url' => $page['next_url'], 'done' => $page['next_url'] === '']]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function detail(int $id): array
    {
        $user = Authentication::auth();
        $editing = Request::current()->input('panel') === 'edit';
        if ($editing) {
            $user = Access::requireAuth();
        }
        $item = $editing
            ? Connection::one(Feed::public_status_select_sql() . ' WHERE c.id = ?', [$id])
            : Feed::public_status_item($id);
        if (!$editing && $item === null && ($canonicalId = Repository::redirectTarget($id)) !== null) {
            $id = $canonicalId;
            $item = Feed::public_status_item($id);
        }
        if ($item === null || (!$editing && !Repository::visible($item))) {
            Response::error(Localization::t('account.messages.status_not_found'), 404, 'status_not_found');
        }
        if ($editing && !Repository::canManage($item, $user)) {
            Response::error(Localization::t('account.messages.status_forbidden'), 403, 'status_forbidden');
        }
        $items = Resource::posts([$item], $user);
        $page = Comments::page($id);
        if (Request::current()->input('panel') === 'comment-edit') {
            $comment = Comments::status_comment_item_find((int) Request::current()->input('comment_id', 0));
            $page['items'] = $comment !== null && (int) $comment['content_id'] === $id ? [$comment] : [];
        }
        return ['constraints' => Resource::constraints(), 'item' => $items[0], 'comments' => Resource::comments($page['items'], $user), 'comments_next_url' => $page['next_url'],
            'viewer' => $user === null ? null : Profiles::resource($user),
            'options' => ['images_enabled' => ImageStorage::current()->policy->enabled, 'image_max_bytes' => ImageStorage::current()->policy->maxBytes]];
    }

    /**
     * @param array<string, string> $params
     * @return array<mixed>
     */
    private static function commentTarget(array $params): array
    {
        $comment = Comments::status_comment_find((int) $params['commentId']);
        if ($comment === null || (int) $comment['content_id'] !== (int) $params['id'] || Comments::status_comment_item_find((int) $params['commentId']) === null || Feed::public_status_item((int) $params['id']) === null) {
            Response::error(Localization::t('account.messages.comment_not_found'), 404, 'comment_not_found');
        }
        return $comment;
    }

    /**
     * @param callable(): array<mixed> $operation
     */
    private static function write(callable $operation, string $action): Result
    {
        if (!in_array($action, ['react', 'comment_like'], true)) {
            Actions::status_json_require_session_interval($action);
        }
        $data = $operation();
        if (!in_array($action, ['react', 'comment_like'], true)) {
            [$key, $intervalMs] = ActionPolicy::cooldown($action);
            RateLimiter::session_action_retry_after('status_' . $key, $intervalMs);
        }
        return Result::from($data);
    }
}
