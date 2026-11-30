<?php
declare(strict_types=1);
namespace TinyCat\Social\Posts;

use TinyCat\Social\Discussion\Comments;
use TinyCat\Social\Discussion\Reactions;

use TinyCat\Social\Posts\Links;

final class Resource
{
    /** @return array<string, array<string, mixed>> */
    public static function constraints(): array
    {
        return \TinyCat\Http\Validator::constraints(PostCreation::rules() + \TinyCat\Social\Discussion\Interactions::rules());
    }

    /**
     * @param array<mixed> $item
     * @param array<mixed>|null $user
     * @return array<string, mixed>
     */
    public static function post(array $item, ?array $user): array
    {
        $id = (int) ($item['id'] ?? 0);
        $body = (string) ($item['body'] ?? '');
        $presentation = \TinyCat\Social\Posts\TextResource::content($id, $body, Links::status_links_for_content($id));
        $segments = $presentation['segments'];
        $at = (string) ($item['published_at'] ?? '');
        return [
            'id' => $id, 'url' => \TinyCat\Social\Posts\Repository::url($id), 'constraints' => self::constraints(),
            'author' => self::author($item),
            'body' => $body,
            'editable_body' => Mentions::mentions_for_editing((string) ($item['body'] ?? '')),
            'segments' => $segments,
            'text_segments' => $presentation['text_segments'], 'tag_segments' => $presentation['tag_segments'],
            'published_at' => $at !== '' ? \TinyCat\Support\Dates::dateIso($at) : '',
            'status' => (string) ($item['status'] ?? 'published'),
            'context' => self::context($item),
            'login_url' => \TinyCat\Core\Identity\Login::auth_url_with_next('/login', \TinyCat\Social\Posts\Repository::url($id)),
            'login_modal_url' => \TinyCat\Core\Identity\Login::auth_modal_url('login', \TinyCat\Social\Posts\Repository::url($id)),
            'image' => ['url' => \TinyCat\Social\Posts\ImageStorage::url($item), 'description' => \TinyCat\Core\Text\Text::excerpt(Links::status_strip_external_urls((string) ($item['body'] ?? '')), 120), 'author' => trim((string) ($item['author_name'] ?? '')) ?: \TinyCat\Core\Ui\Site::site_name()],
            'links' => $presentation['links'],
            'likes_count' => (int) ($item['likes_count'] ?? 0),
            'comments_count' => (int) ($item['comments_count'] ?? 0),
            'liked' => $user !== null && Reactions::status_user_liked($id, (int) $user['id']),
            'capabilities' => ['edit' => \TinyCat\Social\Posts\Repository::canManage($item, $user), 'delete' => \TinyCat\Social\Posts\Repository::canManage($item, $user),
                'report' => \TinyCat\Social\Posts\Repository::visible($item) && $user !== null && (int) $user['id'] !== (int) ($item['author_id'] ?? 0), 'interact' => $user !== null && \TinyCat\Social\Posts\Repository::visible($item)],
        ];
    }

    /** @param array<mixed> $item
     * @return array<string, string|int>
     */
    public static function context(array $item): array
    {
        return ['author' => trim((string) ($item['author_name'] ?? $item['author_username'] ?? $item['username'] ?? '')),
            'excerpt' => \TinyCat\Core\Text\Text::excerpt(Links::status_strip_external_urls((string) ($item['body'] ?? '')), 80),
            'id' => max(0, (int) ($item['id'] ?? $item['content_id'] ?? 0))];
    }

    /**
     * @param array<mixed> $item
     * @return array<string, mixed>
     */
    private static function author(array $item): array
    {
        $id = (int) ($item['author_id'] ?? $item['user_id'] ?? 0);
        return ['id' => $id, 'username' => (string) ($item['author_name'] ?? ''), 'url' => \TinyCat\Social\Profiles\Profiles::author_url($id), 'avatar_url' => \TinyCat\Social\Profiles\Profiles::avatarUrl($item)];
    }

    /**
     * @param array<mixed> $comment
     * @param array<mixed>|null $user
     * @return array<string, mixed>
     */
    public static function comment(array $comment, ?array $user): array
    {
        $id = (int) ($comment['id'] ?? 0);
        $at = (string) ($comment['created_at'] ?? '');
        return ['constraints' => self::constraints(), 'id' => $id, 'content_id' => (int) ($comment['content_id'] ?? 0), 'parent_id' => (int) ($comment['parent_id'] ?? 0),
            'author' => self::author($comment), 'body' => (string) ($comment['body'] ?? ''),
            'editable_body' => Mentions::mentions_for_editing((string) ($comment['body'] ?? '')),
            'segments' => \TinyCat\Social\Posts\TextResource::compactTags(\TinyCat\Social\Posts\TextResource::text((string) ($comment['body'] ?? ''), [], (int) ($comment['content_id'] ?? 0), $id)),
            'created_at' => $at !== '' ? \TinyCat\Support\Dates::dateIso($at) : '',
            'likes_count' => (int) ($comment['likes_count'] ?? 0),
            'has_replies' => (bool) ($comment['has_replies'] ?? false),
            'liked' => $user !== null && Comments::status_comment_user_liked($id, (int) $user['id']),
            'capabilities' => ['edit' => Comments::status_comment_can_edit($comment, $user), 'delete' => Comments::status_comment_can_delete($comment, $user), 'interact' => $user !== null],
            'replies' => array_map(static fn (array $reply): array => self::comment($reply, $user), (array) ($comment['replies'] ?? []))];
    }

    /**
     * @param list<array<string, mixed>> $items
     * @param array<mixed>|null $user
     * @return list<array<string, mixed>>
     */
    public static function posts(array $items, ?array $user): array
    {
        self::preloadPosts($items, $user);
        return array_map(static fn (array $item): array => self::post($item, $user), $items);
    }

    /**
     * @param array<int, array<string, mixed>> $comments
     * @param array<string, mixed>|null $user
     * @return list<array<string, mixed>>
     */
    public static function comments(array $comments, ?array $user): array
    {
        self::preloadComments($comments, $user);
        return array_map(static fn (array $comment): array => self::comment($comment, $user), array_values($comments));
    }
    /**
     * @param array<int, array<string, mixed>> $comments
     * @param array<string, mixed>|null $user
     */
    public static function preloadComments(array $comments, ?array $user): void
    {
        preg_match_all(Mentions::mention_id_pattern(), \TinyCat\Core\Text\InlineText::withoutLinks(implode("\n", array_column(\TinyCat\Social\Discussion\ThreadTree::flatten($comments), 'body'))), $matches);
        Mentions::author_mention_users_by_ids($matches[1]);
        if ($user !== null) { Comments::status_preload_comment_tree_user_likes($comments, (int) $user['id']); }
    }

    /**
     * @param array<mixed> $user
     * @return array<mixed>
     */
    public static function summary(int $contentId, array $user): array
    {
        $userId = (int) ($user['id'] ?? 0);
        $liked = $userId > 0 && \TinyCat\Social\Discussion\Reactions::status_user_liked($contentId, $userId);
        $commentsCount = \TinyCat\Social\Discussion\Comments::status_comment_count($contentId);

        return [
            'id' => $contentId,
            'likes_count' => \TinyCat\Social\Discussion\Reactions::status_like_count($contentId),
            'comments_count' => $commentsCount,
            'liked' => $liked,
        ];
    }

    /** @param list<array<string, mixed>> $items
     * @param array<string, mixed>|null $user */
    public static function preloadPosts(array $items, ?array $user): void
    {
        $ids = \TinyCat\Support\Values::positive_int_ids(array_column($items, 'id'));

        if ($ids === []) {
            return;
        }

        preg_match_all(Mentions::mention_id_pattern(), \TinyCat\Core\Text\InlineText::withoutLinks(implode("\n", array_column($items, 'body'))), $matches);
        Mentions::author_mention_users_by_ids($matches[1]);

        $userId = (int) ($user['id'] ?? 0);

        if ($userId > 0) {
            \TinyCat\Social\Discussion\Reactions::status_preload_user_likes($ids, $userId);
        }

        \TinyCat\Social\Posts\Links::status_links_cache($ids);
    }

}
