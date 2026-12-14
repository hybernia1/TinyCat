<?php
declare(strict_types=1);

namespace TinyCat\Social\Posts;

use TinyCat\Core\Identity\Authentication;
use TinyCat\Core\Runtime\EntryPages;
use TinyCat\Core\Settings\Store;
use TinyCat\Core\Text\Text;
use TinyCat\Database\Query;
use TinyCat\Social\Discussion\Comments;
use TinyCat\Social\Profiles\Following;
use TinyCat\Social\Profiles\Profiles;
use TinyCat\Support\Dates;
use TinyCat\Support\Values;

final class Feed
{
    public static function homePath(): string
    {
        return EntryPages::publicPath('tinycat.status.home');
    }

    public static function public_status_select_sql(): string
    {
        return "SELECT c.id,
                    c.body,
                    c.author_id,
                    c.published_at,
                    c.status,
                    ci.path AS image_path,
                    ci.width AS image_width,
                    ci.height AS image_height,
                    ci.bytes AS image_bytes,
                    u.status AS author_status,
                    u.username AS author_username,
                    u.username AS author_name,
                    u.role AS author_role,
                    u.avatar_exists AS author_avatar_exists,  u.avatar_version AS author_avatar_version,
                    u.updated_at AS author_updated_at,
                    (
                        SELECT COUNT(*)
                        FROM social_post_likes cl
                        WHERE cl.content_id = c.id
                    ) AS likes_count,
                    (
                        SELECT COUNT(*)
                        FROM social_comments cc
                        WHERE cc.content_id = c.id AND " . Comments::visiblePredicate() . "
                    ) AS comments_count
                FROM social_posts c
                INNER JOIN users u ON u.id = c.author_id
                LEFT JOIN social_post_images ci ON ci.content_id = c.id";
    }

    public static function public_status_id_query(bool $ordered = true): Query
    {
        $feedIndex = $ordered
            ? ' FORCE INDEX (content_feed_index)'
            : '';

        return Archive::visible(Query::select(
            'SELECT c.id, c.published_at FROM social_posts c' . $feedIndex . ' INNER JOIN users u ON u.id = c.author_id'
        )->where('u.status = ?', 'active'));
    }

    public static function public_status_author_id_query(): Query
    {
        $authorIndex = ' FORCE INDEX (content_author_index)';

        return Archive::visible(Query::select(
            'SELECT c.id, c.published_at FROM social_posts c' . $authorIndex . ' INNER JOIN users u ON u.id = c.author_id'
        )->where('u.status = ?', 'active'));
    }

    public static function public_status_tag_id_query(int $termId): Query
    {
        // Let selective tags start with (term_id, content_id), without forcing a global feed scan.
        return Archive::visible(Query::select(
            'SELECT c.id, c.published_at FROM social_post_tags ct INNER JOIN social_posts c ON c.id = ct.content_id INNER JOIN users u ON u.id = c.author_id'
        )->where('ct.term_id = ?', $termId)->where('u.status = ?', 'active'));
    }

    public static function public_status_query(): Query
    {
        return Archive::visible(
            Query::select(self::public_status_select_sql())->where('u.status = ?', 'active')
        );
    }

    /** @param array<string, mixed>|null $selection
     * @param-out array{count: int, cursor: array<mixed>} $selection
     * @return list<int> */
    public static function public_status_ids_page(Query $query, int $limit = 24, ?array &$selection = null): array
    {
        $limit = max(1, min(100, $limit));

        $rows = $query->order('c.published_at DESC, c.id DESC')->limit($limit)->all();
        $selection = ['count' => count($rows), 'cursor' => self::status_feed_cursor_params($rows)];
        return array_values(array_filter(array_map(
            static fn (array $row): int => (int) ($row['id'] ?? 0),
            $rows
        ), static fn (int $id): bool => $id > 0));
    }

    /**
     * @param array<string, mixed>|null $selection
     * @param-out array{count: int, cursor: array<mixed>} $selection
     * @return list<array<string, mixed>>
     */
    public static function public_status_cursor_page(Query $query, int $limit = 24, string $cursorAt = '', int $cursorId = 0, ?array &$selection = null): array
    {
        return self::public_status_items_by_ids(self::public_status_ids_page(self::public_status_apply_cursor($query, $cursorAt, $cursorId), $limit, $selection));
    }

    public static function public_status_apply_cursor(Query $query, string $cursorAt = '', int $cursorId = 0): Query
    {
        [$condition, $params] = Query::seek(['c.published_at' => 'DESC', 'c.id' => 'DESC'], Query::dateCursor($cursorAt, $cursorId));
        if ($condition !== '') {
            $query->where($condition, ...$params);
        }
        return $query;
    }

    /**
     * @param array<string, mixed>|null $selection
     * @param-out array{count: int, cursor: array<mixed>} $selection
     * @return list<array<string, mixed>>
     */
    public static function public_status_items_cursor(int $limit = 24, string $cursorAt = '', int $cursorId = 0, string $type = '', ?array &$selection = null): array
    {
        $type = Archive::type($type);
        $limit = max(1, min(100, $limit));
        $media = in_array($type, ['images', 'links', 'video', 'audio'], true);
        if ($media) {
            $ids = self::recentIds($limit, $cursorAt, $cursorId, $type, null, $selection);
            if (count($ids) === $limit) {
                return self::public_status_items_by_ids($ids);
            }
        }
        return self::public_status_cursor_page(self::archiveQuery(self::public_status_id_query(!$media), $type), $limit, $cursorAt, $cursorId, $selection);
    }

    /**
     * @param array<string, mixed>|null $selection
     * @param-out array{count: int, cursor: array<mixed>} $selection
     * @return list<array<string, mixed>>
     */
    public static function public_status_items_for_user_cursor(int $userId, int $limit = 24, string $cursorAt = '', int $cursorId = 0, string $type = '', ?array &$selection = null): array
    {
        if ($userId < 1) {
            return Feed::public_status_items_cursor($limit, $cursorAt, $cursorId, $type, $selection);
        }

        $authorIds = Following::public_following_author_ids($userId);

        if (count($authorIds) <= 1000) {
            return Feed::public_status_cursor_page(
                self::archiveQuery(Feed::public_status_author_id_query()->whereIn('c.author_id', $authorIds), $type),
                $limit,
                $cursorAt,
                $cursorId,
                $selection
            );
        }

        return Feed::public_status_cursor_page(
            self::archiveQuery(Feed::public_status_id_query(), $type)->where(
                '(
                        c.author_id = ?
                        OR EXISTS (
                            SELECT 1
                            FROM user_followers uf
                            WHERE uf.follower_id = ?
                                AND uf.user_id = c.author_id
                        )
                    )',
                $userId,
                $userId
            ),
            $limit,
            $cursorAt,
            $cursorId,
            $selection
        );
    }

    /**
     * @param array<string, mixed>|null $selection
     * @param-out array{count: int, cursor: array<mixed>} $selection
     * @return list<array<string, mixed>>
     */
    public static function public_status_items_by_author_cursor(int $authorId, int $limit = 24, string $cursorAt = '', int $cursorId = 0, string $type = '', ?array &$selection = null): array
    {
        $selection = ['count' => 0, 'cursor' => []];
        if ($authorId < 1) {
            return [];
        }

        return Feed::public_status_cursor_page(
            self::archiveQuery(Feed::public_status_author_id_query()->where('c.author_id = ?', $authorId), $type),
            $limit,
            $cursorAt,
            $cursorId,
            $selection
        );
    }

    /**
     * @param array<string, mixed>|null $selection
     * @param-out array{count: int, cursor: array<mixed>} $selection
     * @return list<array<string, mixed>>
     */
    public static function public_status_items_by_tag(
        string $tag,
        int $limit = 24,
        string $cursorAt = '',
        int $cursorId = 0,
        string $type = '',
        ?array &$selection = null
    ): array {
        $selection = ['count' => 0, 'cursor' => []];
        $tag = Tags::normalizeTag($tag);

        if ($tag === '') {
            return [];
        }

        $termId = Tags::status_term_id_exact($tag);

        if ($termId < 1) {
            return [];
        }

        $limit = max(1, min(100, $limit));
        $type = Archive::type($type);
        if ($type === '' || $type === 'text') {
            $ids = self::recentIds($limit, $cursorAt, $cursorId, $type, $termId, $selection);
            if (count($ids) === $limit) {
                return self::public_status_items_by_ids($ids);
            }
        }
        $query = self::public_status_tag_id_query($termId);

        return Feed::public_status_cursor_page(self::archiveQuery($query, $type), $limit, $cursorAt, $cursorId, $selection);
    }

    /** @return array<string, mixed>|null */
    public static function public_status_item(int $id): ?array
    {
        if ($id < 1) {
            return null;
        }

        return Feed::public_status_query()
            ->where('c.id = ?', $id)
            ->limit(1)
            ->one();
    }

    /**
     * @param array<mixed> $ids
     * @return list<array<string, mixed>>
     */
    public static function public_status_items_by_ids(array $ids): array
    {
        $ids = Values::positive_int_ids($ids);

        if ($ids === []) {
            return [];
        }

        $ids = array_slice($ids, 0, 100);
        $rows = Feed::public_status_query()
            ->whereIn('c.id', $ids)
            ->all();
        $byId = [];

        foreach ($rows as $row) {
            $byId[(int) ($row['id'] ?? 0)] = $row;
        }

        $ordered = [];

        foreach ($ids as $id) {
            if (isset($byId[$id])) {
                $ordered[] = $byId[$id];
            }
        }

        return $ordered;
    }

    public static function public_status_page_limit(): int
    {
        return max(1, min(50, (int) Store::config('public.status_limit', 20)));
    }

    public static function public_status_initial_page_limit(): int
    {
        return min(5, Feed::public_status_page_limit());
    }

    /** @param array<string, mixed> $params
     * @param array<string, mixed>|null $user
     * @return array{items: list<array<string, mixed>>, selection: array{count: int, cursor: array<mixed>}, context: string, feed: string, action: string, feed_id: string, login_required: bool, next_url: string} */
    public static function collection(string $context, int $limit, array $params = [], ?array $user = null, ?int $nextLimit = null): array
    {
        $selection = ['count' => 0, 'cursor' => []];
        $limit = max(1, min(50, $limit));
        $context = in_array($context, ['home', 'author', 'tag'], true) ? $context : 'home';
        $user ??= Authentication::auth();
        $at = trim((string) ($params['cursor_at'] ?? ''));
        $id = max(0, (int) ($params['cursor_id'] ?? 0));
        $params['media'] = Archive::type((string) ($params['media'] ?? ''));
        $feed = (string) ($params['feed'] ?? 'all') === 'following' ? 'following' : 'all';
        $login = $context === 'home' && $feed === 'following' && $user === null;
        if ($context === 'author') {
            $author = max(0, (int) ($params['author_id'] ?? 0));
            $items = self::public_status_items_by_author_cursor($author, $limit, $at, $id, $params['media'], $selection);
            $action = Profiles::author_url($author);
            $feedId = 'status-feed-author-' . $author;
        } elseif ($context === 'tag') {
            $tag = Tags::normalizeTag((string) ($params['tag'] ?? ''));
            $items = self::public_status_items_by_tag($tag, $limit, $at, $id, $params['media'], $selection);
            $action = Tags::tag_url($tag);
            $feedId = 'status-feed-tag-' . Text::slug($tag);
        } else {
            $items = $login ? [] : ($feed === 'following'
                ? self::public_status_items_for_user_cursor((int) ($user['id'] ?? 0), $limit, $at, $id, $params['media'], $selection)
                : self::public_status_items_cursor($limit, $at, $id, $params['media'], $selection));
            $action = self::homePath() . ($feed === 'following' ? '?feed=following' : '');
            $feedId = 'status-feed-' . $feed;
        }
        unset($params['cursor_at'], $params['cursor_id']);
        $next = $selection['count'] >= $limit ? self::status_feed_next_url($context, $nextLimit ?? $limit, $params + $selection['cursor']) : '';
        return ['items' => $items, 'selection' => $selection, 'context' => $context, 'feed' => $feed, 'action' => $action, 'feed_id' => $feedId, 'login_required' => $login, 'next_url' => $next];
    }

    /**
     * @param array<mixed> $params
     */
    public static function status_feed_next_url(string $context, int $limit, array $params = []): string
    {
        unset($params['offset'], $params['view']);
        return '/api/social/statuses?' . http_build_query($params + ['context' => $context, 'limit' => max(1, min(50, $limit))]);
    }

    /**
     * @param array<mixed> $items
     * @return array{cursor_at: string, cursor_id: int}|array{}
     */
    public static function status_feed_cursor_params(array $items): array
    {
        $last = $items !== [] ? end($items) : [];
        return Query::dateCursor((string) ($last['published_at'] ?? ''), (int) ($last['id'] ?? 0));
    }

    private static function archiveQuery(Query $query, string $type): Query
    {
        [$condition, $params] = Archive::predicate($type);
        return $condition !== '' ? $query->where($condition, ...$params) : $query;
    }

    /** @param array<string, mixed>|null $selection
     * @param-out array{count: int, cursor: array<mixed>} $selection
     * @return list<int> */
    private static function recentIds(int $limit, string $cursorAt, int $cursorId, string $type, ?int $termId = null, ?array &$selection = null): array
    {
        // Bound chronological work before selective filtering. A full page is
        // the global answer; an incomplete page falls back to the selective
        // query. Empty/rare filters must not force a scan of the whole feed.
        $params = [Dates::dateDb()];
        $enough = '';
        if ($termId !== null) {
            $enough = ' AND EXISTS (SELECT 1 FROM social_post_tags enough WHERE enough.term_id = ? LIMIT 1 OFFSET ' . ($limit - 1) . ')';
            $params[] = $termId;
        }
        [$cursor, $cursorParams] = Query::seek(['c.published_at' => 'DESC', 'c.id' => 'DESC'], Query::dateCursor($cursorAt, $cursorId));
        array_push($params, ...$cursorParams);
        $window = max(256, $limit * ($termId === null ? 32 : 16));
        $query = (new Query(
            'SELECT c.id, c.published_at FROM (SELECT c.id, c.author_id, c.published_at FROM social_posts c FORCE INDEX (content_feed_index)'
            . ' WHERE c.published_at <= ? AND c.status = \'published\'' . $enough . ($cursor === '' ? '' : ' AND ' . $cursor)
            . ' ORDER BY c.published_at DESC, c.id DESC LIMIT ' . $window . ') c'
            . ($termId === null ? '' : ' STRAIGHT_JOIN social_post_tags ct ON ct.content_id = c.id')
            . ' STRAIGHT_JOIN users u ON u.id = c.author_id',
            $params
        ))->where('u.status = ?', 'active');
        if ($termId !== null) {
            $query->where('ct.term_id = ?', $termId);
        }

        return self::public_status_ids_page(self::archiveQuery($query, $type), $limit, $selection);
    }
}
