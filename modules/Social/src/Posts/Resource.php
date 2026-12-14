<?php
declare(strict_types=1);

namespace TinyCat\Social\Posts;

use TinyCat\Core\Identity\Login;
use TinyCat\Core\Text\InlineText;

use TinyCat\Core\Text\Text;
use TinyCat\Core\Ui\Site;
use TinyCat\Http\Validator;
use TinyCat\Social\Discussion\Comments;
use TinyCat\Social\Discussion\Interactions;
use TinyCat\Social\Discussion\Reactions;
use TinyCat\Social\Discussion\ThreadTree;
use TinyCat\Social\Profiles\Profiles;
use TinyCat\Support\Dates;
use TinyCat\Support\Values;

final class Resource
{
    /** @return array<string, array<string, mixed>> */
    public static function constraints(): array
    {
        return Validator::constraints(PostCreation::rules() + Interactions::rules());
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
        $presentation = TextResource::content($id, $body, Links::status_links_for_content($id));
        $segments = $presentation['segments'];
        $at = (string) ($item['published_at'] ?? '');
        return [
            'id' => $id, 'url' => Repository::url($id), 'constraints' => self::constraints(),
            'author' => self::author($item),
            'body' => $body,
            'editable_body' => Mentions::mentions_for_editing((string) ($item['body'] ?? '')),
            'segments' => $segments,
            'text_segments' => $presentation['text_segments'], 'tag_segments' => $presentation['tag_segments'],
            'published_at' => $at !== '' ? Dates::dateIso($at) : '',
            'status' => (string) ($item['status'] ?? 'published'),
            'context' => self::context($item),
            'login_url' => Login::auth_url_with_next('/login', Repository::url($id)),
            'login_modal_url' => Login::auth_modal_url('login', Repository::url($id)),
            'image' => ['url' => ImageStorage::url($item), 'description' => Text::excerpt(Links::status_strip_external_urls((string) ($item['body'] ?? '')), 120), 'author' => trim((string) ($item['author_name'] ?? '')) ?: Site::site_name()],
            'links' => $presentation['links'],
            'likes_count' => (int) ($item['likes_count'] ?? 0),
            'comments_count' => (int) ($item['comments_count'] ?? 0),
            'liked' => $user !== null && Reactions::status_user_liked($id, (int) $user['id']),
            'capabilities' => ['edit' => Repository::canManage($item, $user), 'delete' => Repository::canManage($item, $user),
                'report' => Repository::visible($item) && $user !== null && (int) $user['id'] !== (int) ($item['author_id'] ?? 0), 'interact' => $user !== null && Repository::visible($item)],
        ];
    }

    /** @param array<mixed> $item
     * @return array<string, string|int>
     */
    public static function context(array $item): array
    {
        return ['author' => trim((string) ($item['author_name'] ?? $item['author_username'] ?? $item['username'] ?? '')),
            'excerpt' => Text::excerpt(Links::status_strip_external_urls((string) ($item['body'] ?? '')), 80),
            'id' => max(0, (int) ($item['id'] ?? $item['content_id'] ?? 0))];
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
            'segments' => TextResource::compactTags(TextResource::text((string) ($comment['body'] ?? ''), [], (int) ($comment['content_id'] ?? 0), $id)),
            'created_at' => $at !== '' ? Dates::dateIso($at) : '',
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
        preg_match_all(Mentions::mention_id_pattern(), InlineText::withoutLinks(implode("\n", array_column(ThreadTree::flatten($comments), 'body'))), $matches);
        Mentions::author_mention_users_by_ids($matches[1]);
        if ($user !== null) {
            Comments::status_preload_comment_tree_user_likes($comments, (int) $user['id']);
        }
    }

    /**
     * @param array<mixed> $user
     * @return array<mixed>
     */
    public static function summary(int $contentId, array $user): array
    {
        $userId = (int) ($user['id'] ?? 0);
        $liked = $userId > 0 && Reactions::status_user_liked($contentId, $userId);
        $commentsCount = Comments::status_comment_count($contentId);

        return [
            'id' => $contentId,
            'likes_count' => Reactions::status_like_count($contentId),
            'comments_count' => $commentsCount,
            'liked' => $liked,
        ];
    }

    /** @param list<array<string, mixed>> $items
     * @param array<string, mixed>|null $user */
    public static function preloadPosts(array $items, ?array $user): void
    {
        $ids = Values::positive_int_ids(array_column($items, 'id'));

        if ($ids === []) {
            return;
        }

        preg_match_all(Mentions::mention_id_pattern(), InlineText::withoutLinks(implode("\n", array_column($items, 'body'))), $matches);
        Mentions::author_mention_users_by_ids($matches[1]);

        $userId = (int) ($user['id'] ?? 0);

        if ($userId > 0) {
            Reactions::status_preload_user_likes($ids, $userId);
        }

        Links::status_links_cache($ids);
    }

    /**
     * @param array<mixed> $item
     * @return array<string, mixed>
     */
    private static function author(array $item): array
    {
        $id = (int) ($item['author_id'] ?? $item['user_id'] ?? 0);
        return ['id' => $id, 'username' => (string) ($item['author_name'] ?? ''), 'url' => Profiles::author_url($id), 'avatar_url' => Profiles::avatarUrl($item)];
    }
}
