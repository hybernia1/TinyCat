<?php
declare(strict_types=1);

namespace TinyCat\Social\Search;

use TinyCat\Core\Identity\Authentication;
use TinyCat\Core\Modules\SearchSource;
use TinyCat\Core\Security\Csrf;
use TinyCat\Core\Ui\Components;
use TinyCat\Social\Posts\Feed;

/** Social owns its sources and presentation within the shared discovery host. */
final class Sources
{
    /** @return list<SearchSource> */
    public static function all(): array
    {
        return [
            new SearchSource('tags', 'public.search_tags', static fn (string $query, array $cursor, int $limit): array => Queries::collection($query, 'tags', $cursor, $limit), Queries::public_search_suggestion_tags(...), suggestMinimum: 1, order: 0, icon: 'hash'),
            new SearchSource('users', 'public.search_users', static fn (string $query, array $cursor, int $limit): array => Queries::collection($query, 'users', $cursor, $limit), Queries::public_search_suggestion_users(...), suggestMinimum: 1, order: 10, icon: 'users'),
            new SearchSource('content', 'public.search_content', static fn (string $query, array $cursor, int $limit): array => Queries::collection($query, 'content', $cursor, $limit), minimum: 3, order: 20, icon: 'message-circle', render: self::posts(...)),
        ];
    }

    /** @param list<array<string, mixed>> $items */
    public static function posts(array $items): string
    {
        $rows = Feed::public_status_items_by_ids(array_column($items, 'id'));
        $posts = \TinyCat\Social\Posts\Resource::posts($rows, Authentication::auth());
        return Components::render('search/posts', ['items' => $posts, 'csrf' => Csrf::token()]);
    }
}
