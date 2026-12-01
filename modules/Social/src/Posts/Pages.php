<?php
declare(strict_types=1);
namespace TinyCat\Social\Posts;


use TinyCat\Social\Site\PublicPages;
use TinyCat\Social\Profiles\{Following, Roles};
use TinyCat\Core\Identity\Avatars;
use TinyCat\Social\Moderation\Restrictions;
use TinyCat\Core\Ui\Site as Presentation;
use TinyCat\Support\Dates;
use TinyCat\Support\Localization;

use TinyCat\Core\Identity\Authentication;
use TinyCat\Social\Profiles\Profiles;

/** HTTP page actions and prepared presentation composition. */
final class Pages
{
    /** @return array<string, mixed> */
    public static function home(): array
    {
        $authUser = Authentication::auth();
        $feed = (string) \TinyCat\Http\Request::current()->query('feed', 'all') === 'following' ? 'following' : 'all';

        $userIsMuted = $authUser !== null && Restrictions::user_is_muted($authUser);
        $userMutedUntil = $authUser !== null ? Restrictions::user_muted_until($authUser) : '';
        $archiveType = Archive::type((string) \TinyCat\Http\Request::current()->query('media', ''));
        $collection = Feed::collection('home', Feed::public_status_initial_page_limit(), ['feed' => $feed, 'media' => $archiveType], $authUser, Feed::public_status_page_limit());
        return PublicPages::resource('home', [
            'title' => Presentation::site_home_title(),
            'current' => Feed::homePath(),
            'meta' => [
                'description' => Presentation::site_meta_description(),
                'url' => Feed::homePath(),
                'image' => Presentation::site_meta_image_url(),
                'type' => 'website',
                'jsonld' => [
                    '@context' => 'https://schema.org', '@type' => 'WebSite',
                    '@id' => \TinyCat\Http\LocalUrls::absolute(Feed::homePath()), 'url' => \TinyCat\Http\LocalUrls::absolute(Feed::homePath()),
                    'name' => Presentation::site_name(), 'description' => Presentation::site_meta_description(),
                ],
            ],
        ], ['items' => $collection['items'], 'next_url' => $collection['next_url'], 'feed_id' => $collection['feed_id'], 'feed_action' => $collection['action'], 'feed' => $feed, 'login_required' => $collection['login_required'], 'composer' => $authUser !== null && !$userIsMuted, 'muted_until' => $userIsMuted ? $userMutedUntil : '']);
    }

    /** @return array<string, mixed>|null */
    public static function detail(?int $statusId = null): ?array
    {
        $statusId = max(0, $statusId ?? (int) \TinyCat\Http\Request::current()->query('id', 0));
        $current = \TinyCat\Social\Posts\Repository::url($statusId);

        if ($statusId < 1) {
            return null;
        }

        $authUser = Authentication::auth();
        $item = Feed::public_status_item($statusId);
        if ($item === null && ($canonicalId = Repository::redirectTarget($statusId)) !== null) {
            $statusId = $canonicalId;
            $current = \TinyCat\Social\Posts\Repository::url($statusId);
            $item = Feed::public_status_item($statusId);
        }

        if ($item === null) {
            return null;
        }

        $discussion = \TinyCat\Social\Discussion\Comments::page($statusId);
        $comments = $discussion['items'];

        $statusTitle = ViewData::status_meta_title($item);
        $statusImageUrl = \TinyCat\Social\Posts\ImageStorage::url($item);

        return PublicPages::resource('status', [
            'title' => $statusTitle,
            'current' => $current,
            'meta' => [
                'title' => $statusTitle,
                'oembed' => Embed::discoveryUrl($statusId),
                'oembed_xml' => Embed::discoveryUrl($statusId, 'xml'),
                'description' => ViewData::status_meta_description($item),
                'url' => $current,
                'image' => ViewData::status_meta_image($item),
                'image_type' => $statusImageUrl !== '' ? 'image/webp' : '',
                'image_width' => (int) ($item['image_width'] ?? 0),
                'image_height' => (int) ($item['image_height'] ?? 0),
                'image_alt' => $statusImageUrl !== '' ? \TinyCat\Social\Posts\ViewData::imageAlt($item) : '',
                'type' => 'article',
                'published_time' => (string) ($item['published_at'] ?? ''),
                'author' => \TinyCat\Http\LocalUrls::absolute(Profiles::author_url((int) ($item['author_id'] ?? 0))),
                'tags' => Tags::extractTags((string) ($item['body'] ?? '')),
                'rss' => Profiles::author_feed_url((int) ($item['author_id'] ?? 0)),
                'jsonld' => array_filter([
                    '@context' => 'https://schema.org',
                    ...StructuredData::post($item),
                    'comment' => $comments !== [] ? self::commentSchema($comments, $current) : null,
                    'interactionStatistic' => [
                        [
                            '@type' => 'InteractionCounter',
                            'interactionType' => 'https://schema.org/LikeAction',
                            'userInteractionCount' => (int) ($item['likes_count'] ?? 0),
                        ],
                        [
                            '@type' => 'InteractionCounter',
                            'interactionType' => 'https://schema.org/CommentAction',
                            'userInteractionCount' => (int) ($item['comments_count'] ?? 0),
                        ],
                    ],
                ], static fn (mixed $value): bool => $value !== null),
            ],
        ], ['item' => $item, 'comments' => $comments, 'comments_next_url' => $discussion['next_url']]);
    }
    /** @param array<int, array<string, mixed>> $comments
     * @return list<array<string, mixed>> */
    private static function commentSchema(array $comments, string $postUrl): array
    {
        return array_values(array_map(static function (array $comment) use ($postUrl): array {
            return array_filter([
                '@type' => 'Comment',
                'identifier' => (string) $comment['id'],
                'url' => \TinyCat\Http\LocalUrls::absolute($postUrl),
                'text' => (string) $comment['body'],
                'datePublished' => !empty($comment['created_at']) ? Dates::dateTime((string) $comment['created_at'], DATE_ATOM) : null,
                'author' => StructuredData::author($comment),
                'comment' => !empty($comment['replies']) ? self::commentSchema($comment['replies'], $postUrl) : null,
            ], static fn (mixed $value): bool => $value !== null);
        }, $comments));
    }

    /** @return array<string, mixed>|null */
    public static function tag(?string $tag = null): ?array
    {
        $tag = Tags::normalizeTag(($tag ?? (string) \TinyCat\Http\Request::current()->query('tag', '')));

        if ($tag === '') {
            return null;
        }

        $current = Tags::tag_url($tag);
        $archiveType = Archive::type((string) \TinyCat\Http\Request::current()->query('media', ''));

        $statusLimit = Feed::public_status_initial_page_limit();
        $collection = Feed::collection('tag', $statusLimit, ['tag' => $tag, 'media' => $archiveType], Authentication::auth(), Feed::public_status_page_limit());
        $statusItems = $collection['items'];
        $indexableItems = $statusLimit >= 2 ? $statusItems : Feed::public_status_items_by_tag($tag, 2);
        $pageUrl = $current;
        $tagStructuredData = [
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            '@id' => \TinyCat\Http\LocalUrls::absolute($pageUrl),
            'url' => \TinyCat\Http\LocalUrls::absolute($pageUrl),
            'name' => Localization::t('public.tag_feed_title', ['tag' => '#' . $tag]),
            'isPartOf' => ['@id' => \TinyCat\Http\LocalUrls::absolute('/')],
            'mainEntity' => StructuredData::itemList($statusItems),
        ];

        $tagFeedUrl = Tags::tag_feed_url($tag, $archiveType);
        return PublicPages::resource('tag', [
            'title' => Localization::t('public.tag_feed_title', ['tag' => '#' . $tag]),
            'current' => $current,
            'meta' => [
                'description' => Localization::t('public.tag_meta', ['tag' => '#' . $tag]),
                'url' => $pageUrl,
                'image' => Presentation::site_meta_image_url(),
                'rss' => Tags::tag_feed_url($tag, $archiveType),
                'robots' => count($indexableItems) >= 2 ? '' : 'noindex,follow',
                'jsonld' => $tagStructuredData,
            ],
        ], ['tag' => $tag, 'items' => $statusItems, 'next_url' => $collection['next_url'], 'feed_id' => $collection['feed_id'], 'rss_url' => $tagFeedUrl]);
    }
    /** @return array<string, mixed>|null */
    public static function author(?int $requestedId = null): ?array
    {
        $author = \TinyCat\Social\Profiles\Repository::public_author_find(($requestedId ?? (int) \TinyCat\Http\Request::current()->query('id', 0)));

        if ($author === null) {
            return null;
        }

        $authorId = (int) $author['id'];
        $authorName = trim((string) ($author['username'] ?? ''));
        $bio = trim((string) ($author['bio'] ?? ''));
        $avatarUrl = \TinyCat\Social\Profiles\Profiles::avatarUrl($author);
        $memberSince = (string) ($author['created_at'] ?? '');
        $current = Profiles::author_url($authorId);
        $archiveType = Archive::type((string) \TinyCat\Http\Request::current()->query('media', ''));

        $statusLimit = Feed::public_status_initial_page_limit();
        $pageUrl = $current;
        $authUser = Authentication::auth();
        $collection = Feed::collection('author', $statusLimit, ['author_id' => $authorId, 'media' => $archiveType], $authUser, Feed::public_status_page_limit());
        $statusItems = $collection['items'];
        $canPost = $authUser !== null && (int) ($authUser['id'] ?? 0) === $authorId;
        $canEditProfile = \TinyCat\Core\Identity\Profile::canEdit($author, $authUser);
        $canSeeMute = $authUser !== null && ($canPost || \TinyCat\Core\Identity\Roles::isAdmin($authUser));
        $mutedUntil = Restrictions::user_muted_until($author);
        $canFollow = $authUser !== null && (int) ($authUser['id'] ?? 0) !== $authorId;
        $isFollowing = $canFollow && Following::author_is_followed((int) ($authUser['id'] ?? 0), $authorId);
        $followCounts = Following::author_follow_counts($authorId);
        $activityStats = AuthorStatistics::author_activity_stats($authorId);
        $publicPostCount = (int) ($activityStats['posts'] ?? 0);
        $authorEntityId = \TinyCat\Http\LocalUrls::absolute($current) . '#author';
        $authorStructuredData = [
            '@context' => 'https://schema.org',
            '@type' => 'ProfilePage',
            '@id' => \TinyCat\Http\LocalUrls::absolute($pageUrl),
            'url' => \TinyCat\Http\LocalUrls::absolute($pageUrl),
            'dateCreated' => $memberSince !== '' ? Dates::dateTime($memberSince, DATE_ATOM) : null,
            'dateModified' => (string) ($author['updated_at'] ?? '') !== '' ? Dates::dateTime((string) $author['updated_at'], DATE_ATOM) : null,
            'mainEntity' => [
                '@type' => Roles::profileSchemaType((string) ($author['role'] ?? '')),
                '@id' => $authorEntityId,
                'url' => \TinyCat\Http\LocalUrls::absolute($current),
                'name' => $authorName,
                'alternateName' => (string) ($author['username'] ?? ''),
                'identifier' => (string) $authorId,
                'description' => $bio !== '' ? $bio : null,
                'image' => $avatarUrl !== '' ? \TinyCat\Http\LocalUrls::absolute($avatarUrl) : null,
            ],
            'hasPart' => array_map(\TinyCat\Social\Posts\StructuredData::post(...), $statusItems),
        ];
        $authorStructuredData = array_filter($authorStructuredData, static fn (mixed $value): bool => $value !== null && $value !== []);
        $authorStructuredData['mainEntity'] = array_filter($authorStructuredData['mainEntity']);

        $authorFeedUrl = Profiles::author_feed_url($authorId, $archiveType);
        return PublicPages::resource('author', [
            'title' => Localization::t('public.author_archive_title', ['author' => $authorName]),
            'current' => $current,
            'meta' => [
                'description' => $bio !== ''
                    ? $bio
                    : Localization::t('public.author_meta', ['author' => $authorName]),
                'url' => $pageUrl,
                'image' => $avatarUrl ?: Presentation::site_meta_image_url(),
                'type' => 'profile',
                'rss' => $authorFeedUrl,
                'robots' => $publicPostCount > 0 ? '' : 'noindex,follow',
                'jsonld' => $authorStructuredData,
            ],
        ], ['author' => $author, 'items' => $statusItems, 'next_url' => $collection['next_url'], 'feed_id' => $collection['feed_id'],
            'bio' => $bio, 'member_since' => $memberSince !== '' ? Dates::dateIso($memberSince) : '', 'follow_counts' => $followCounts, 'activity' => $activityStats,
            'can_edit' => $canEditProfile, 'can_follow' => $canFollow, 'following' => $isFollowing, 'composer' => $canPost && $mutedUntil === '', 'muted_until' => $canSeeMute ? $mutedUntil : '',
            'profile_edit_id' => \TinyCat\Core\Identity\Views::accountEditorId($authorId), 'profile_edit_url' => \TinyCat\Core\Identity\Views::accountEditorUrl($authorId, 'bio'),
            'avatar_edit_id' => Avatars::avatarEditModalId($authorId), 'avatar_edit_url' => Avatars::avatarEditModalUrl($authorId),
            'following_id' => Following::author_following_modal_id($authorId), 'following_url' => Following::author_following_api_url($authorId), 'rss_url' => $authorFeedUrl]);
    }
}
