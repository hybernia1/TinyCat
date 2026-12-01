<?php
declare(strict_types=1);
namespace TinyCat\Social;

use TinyCat\Core\Modules as Core;
use TinyCat\Core\Identity;
use TinyCat\Core\Runtime\InitializesModule;
use TinyCat\Database;
use TinyCat\Http\Router;
use TinyCat\Http\Web;
use TinyCat\Support;
use TinyCat\Core\Ui\Admin\Definitions;
use TinyCat\Http\Api;

/** The complete social application: one activation, one resource owner, one initialization. */
final class Module implements
    Core\Module,
    Core\ProvidesSchemas,
    Core\ProvidesContributions,
    InitializesModule,
    Identity\ProvidesLifecycle,
    Core\ProvidesFileReferences
{
    public static function initialize(): void
    {
        Discussion\Interactions::invalidate();
        Moderation\ActionPolicy::register();
        Identity\Integration::provide('tinycat.social', [
            'landing' => static fn (?array $user): string => Identity\Roles::isAdmin($user) ? '/admin' : Profiles\Profiles::author_url((int) ($user['id'] ?? 0)),
            'profile' => Profiles\Profiles::author_url(...),
            'next' => static function (string $url): string {
                $fragment = (string) (parse_url($url, PHP_URL_FRAGMENT) ?: '');
                return preg_match('/^status-(?:comments-thread-)?([1-9][0-9]*)$/', $fragment, $match) === 1 ? '/status/' . $match[1] : $url;
            },
        ]);
    }

    public static function contributions(): Core\Contributions
    {
        return new Core\Contributions(
            filePurposes: [new Core\FilePurpose('social.post-images', static fn () => Posts\ImageStorage::create())],
            sitemaps: [
                new Core\SitemapSection(
                    'authors',
                    static fn (): int => Profiles\Repository::sitemapCount(),
                    static fn (int $limit, int $offset): array => Profiles\Repository::sitemapEntries($limit, $offset),
                    20,
                ),
                new Core\SitemapSection(
                    'status',
                    static fn (): int => Posts\SitemapData::count('status'),
                    static fn (int $limit, int $offset): array => Posts\SitemapData::entries('status', $limit, $offset),
                    30,
                ),
                new Core\SitemapSection(
                    'tags',
                    static fn (): int => Posts\SitemapData::count('tags'),
                    static fn (int $limit, int $offset): array => Posts\SitemapData::entries('tags', $limit, $offset),
                    40,
                ),
            ],
            playerOrigins: [
                new Core\PlayerOrigins(
                    'social.players',
                    Posts\Providers::playerOrigins(...),
                ),
            ],
            settings: Posts\Settings::sections(),
            configOverrides: [
                'moderation.blocked_urls',
                'content_links.utm.enabled',
                'content_links.utm.source',
                'content_links.utm.medium',
                'content_links.utm.campaign',
            ],
            temporaryDirectories: [
                new Core\TemporaryDirectory(
                    'publication-images',
                    static fn (): string => Support\Paths::basePath('uploads/status-images'),
                    20,
                ),
                new Core\TemporaryDirectory(
                    'link-images',
                    static fn (): string => Support\Paths::basePath('uploads/links'),
                    30,
                ),
            ],
            maintenance: [
                Database\Retention::task('orphan_terms', 'social_terms', 'NOT EXISTS (SELECT 1 FROM social_post_tags ct WHERE ct.term_id = social_terms.id)', static fn (): array => [], 10),
                Database\Retention::task('orphan_links', 'social_links', 'NOT EXISTS (SELECT 1 FROM social_post_links cl WHERE cl.link_id = social_links.id)', static fn (): array => [], 20),
                new Core\MaintenanceTask(
                    'orphan_status_image_files',
                    static fn (int $batch): array => Posts\ImageStorage::files()->cleanupOrphans($batch),
                    30,
                    whenInactive: true,
                ),
                new Core\MaintenanceTask(
                    'orphan_link_image_files',
                    static fn (int $batch): array => Posts\LinkImages::files()->cleanupOrphans($batch),
                    40,
                    whenInactive: true,
                ),
                Bots\FeedStore::retention(),
                new Core\MaintenanceTask(
                    'duplicate_bot_posts',
                    static fn (int $batch, array $checkpoint): array => Bots\DuplicateCleanup::run($batch, $checkpoint),
                    140,
                ),
            ],
            embeds: [
                new Core\EmbedSource(
                    'social.posts',
                    static fn (string $path, int $width, int $height): ?array => Posts\Embed::data($path, $width, $height),
                ),
            ],
            homepages: [
                new Core\EntryPage(
                    'tinycat.status.home',
                    '/social',
                    static function (): void { Site\PublicPages::respond('home'); },
                    10,
                    static fn (): string => Support\Localization::t('public.feed_title'),
                    'message-circle',
                ),
            ],
            notificationTypes: Posts\NotificationPresentation::types(),
            tasks: [
                Bots\Importer::scheduledTask(),
            ],
            search: Search\Sources::all(),
            statistics: [
                new Core\DashboardStats(
                    'social.content',
                    static fn (): string => Support\Localization::t('admin.stats.content_group'),
                    Site\Dashboard::statistics(...),
                    order: 20,
                    fields: Site\Dashboard::statisticsFields(...),
                ),
            ],
            crawlerHints: [
                new Core\CrawlerHint(
                    'tinycat.site.sample',
                    static fn (): string => 'Recent public-post sample for LLMs: ' . \TinyCat\Http\LocalUrls::absolute('/llms-full.txt'),
                ),
            ],
            localizedRoutes: Site\PublicPages::localizedRoutes(),
            information: [
                new Core\InformationSection(
                    'social.privacy',
                    'privacy',
                    static fn (): string => Site\Pages::privacySection(),
                ),
                new Core\InformationSection(
                    'social.llms',
                    'llms',
                    static fn (): string => Site\Discovery::llms(),
                ),
                new Core\InformationSection(
                    'social.sample',
                    'llms-full',
                    static fn (): string => Site\Discovery::sample(),
                ),
            ],
            widgets: [
                new Core\DashboardWidget(
                    'social.comments',
                    Site\Dashboard::commentsWidget(...),
                    20,
                    type: 'list',
                    title: static fn (): string => Support\Localization::t('admin.recent_comments'),
                    icon: 'message-circle',
                ),
            ],
        );
    }

    /** @return array<string, Core\ModuleSchema> */
    public static function schemas(): array
    {
        return [
            'tinycat.publishing' => new Core\ModuleSchema(5, ['social_posts', 'social_post_redirects', 'social_post_images', 'social_terms', 'social_post_tags', 'social_links', 'social_post_links'], [
                'tinycat.publishing.initial' => '49b77a46cc768f5e5d9cae3db8bb7bd249c1eaeeda824abf7d92d03a28d0f43c',
                'tinycat.publishing.kinds' => 'dae1d419a620d0979bcf560e2351895a839c86fbfcba7c1602e7e56af2966c0d',
                'tinycat.publishing.interaction-ownership' => 'f8fb56260fda59a2a551ec708474635700c23a1936d9a91efa29fd7f12343e3a',
                'tinycat.publishing.owned-storage' => '4d758c21e734f197136a0d02b41db6de93dd97239fdfd2c45b5b19be9a18c4ae',
                'tinycat.publishing.posts-only' => '94630af49ff39b937ed2018c7ab19b3c57632c704a9275182cd96ce884978bc6',
            ], new Core\SchemaMigration(5, 'tinycat.publishing.fresh-v5', dirname(__DIR__) . '/migrations/publishing/fresh-v5.php'), gateRoutes: false),
            'tinycat.status' => new Core\ModuleSchema(3, ['social_comments', 'social_post_likes', 'social_comment_likes'], [
                'tinycat.status.initial' => 'e94c1eba1a0c100ba9b8518a52d86c6a647d6ba5cefb92c18b79e77b2172d54b',
                'tinycat.status.owned-storage' => 'ce7f29e138ebb726138646e90b9be45f325206ea3403896bea3a74d243cb36f3',
                'tinycat.status.notification-subjects' => '7323c8bd227a9401f4f973b4992d49a85bde0bd07aab3712f6fae3f48ea7b281',
            ], new Core\SchemaMigration(3, 'tinycat.status.fresh-current', dirname(__DIR__) . '/migrations/publishing/interactions/fresh-v2.php'), gateRoutes: false),
            'tinycat.users' => new Core\ModuleSchema(1, ['user_followers'], ['tinycat.users.initial' => '459a4a3f59643b7048acb129f40128a3f773eff556791900c673d5d574452bd3'], new Core\SchemaMigration(1, 'tinycat.users.fresh-v1', dirname(__DIR__) . '/migrations/users/fresh-v1.php'), gateRoutes: false),
            'tinycat.moderation' => new Core\ModuleSchema(2, ['social_reports'], [
                'tinycat.moderation.initial' => 'bf120152d2498441543a70f777024762d9dc313ba3e3339c9100d421887cf8f1',
                'tinycat.moderation.social-reports' => '3ca45da5df81e72c074ee6b51287ed5c963b920b19a70c20b918496f8f2e8622',
            ], new Core\SchemaMigration(2, 'tinycat.moderation.fresh-v2', dirname(__DIR__) . '/migrations/moderation/fresh-v2.php'), gateRoutes: false),
            'tinycat.bots' => new Core\ModuleSchema(1, ['bot_sources', 'bot_feed_history', 'bot_source_posts', 'bot_source_runs'], ['tinycat.bots.initial' => 'd0075f47e63e30c14a3ff4b040d146347a050b6392bd96377b40ee51b83c043a'], new Core\SchemaMigration(1, 'tinycat.bots.fresh-v1', dirname(__DIR__) . '/migrations/bots/fresh-v1.php'), gateRoutes: false),
        ];
    }

    public static function accountLifecycle(): Identity\Participant
    {
        return new Identity\Participant(prepareDelete: static function (array $user): Identity\Deletion {
            Posts\NotificationHistory::prepareAccountDelete($user);
            return Posts\AccountLifecycle::prepareDelete($user);
        }, statusChanged: self::accountStatusChanged(...));
    }

    public static function register(Api $api): void
    {
        // JSON API; each owner keeps its handlers and access rules.
        Profiles\Api::register($api);
        Posts\Api::register($api);
        Moderation\Api::register($api);
        Bots\Api::register($api);
        Site\Api::register($api);
        Search\Api::register($api);

        // HTML pages, feeds and compatibility redirects.
        Router::route(['GET', 'HEAD'], '/author/{author_id:[0-9]+}/feed', static fn (string $author_id) => Posts\Syndication::respond('author', '', (int) $author_id), contentType: 'text/plain', publicWeb: true);

        // Public embed snippets keep a stable entry URL; its source belongs to Social.
        Router::route(['GET', 'HEAD'], '/assets/embed.js', static function (): never {
            Web::redirect(Support\Assets::asset('App/Modules/Social/assets/embed/embed.js'));
        }, publicWeb: true);
        Router::route(['GET', 'HEAD'], '/status/{id:[0-9]+}/embed', static fn (string $id) => Posts\Embed::page((int) $id), contentType: 'text/plain', publicWeb: true);
        Router::route(['GET', 'HEAD'], '/status/{id:[0-9]+}/embed-code', static fn (string $id) => Posts\Embed::page((int) $id, true), contentType: 'text/plain', publicWeb: true);

        Router::route(['GET', 'HEAD'], '/tag/{tag}/feed', static fn (string $tag) => Posts\Syndication::respond('tag', $tag), contentType: 'text/plain', publicWeb: true);

        Router::route('GET', '/status', static function (): void { Site\PublicPages::respond('status'); }, publicWeb: true);
        Router::route('GET', '/tag', static function (): void { Site\PublicPages::respond('tag'); }, publicWeb: true);

        Router::route('GET', '/admin/social/moderation', static function (): void {
            Web::redirect(Definitions::route('social.moderation-reports'));
        });

        Router::route('GET', '/admin/social', static function (): never {
            \TinyCat\Core\Identity\Access::require_admin();
            Web::redirect(Definitions::route('social.bot-creation'));
        });
        Router::route('GET', '/admin/social/bots', static function (): void {
            $botId = max(0, (int) \TinyCat\Http\Request::current()->query('bot', 0));
            Web::redirect($botId > 0
                ? '/admin/social/bots/sources?' . http_build_query(['bot' => $botId])
                : '/admin/social/bots/accounts');
        });

        Site\PublicPages::register();

        Router::route(['GET', 'HEAD'], '/search/feed', static fn () => Posts\Syndication::respond('search'), contentType: 'text/plain', publicWeb: true);
    }

    /** @param list<string> $candidates
     * @return list<string> */
    public static function fileReferences(string $group, array $candidates): array
    {
        $source = match ($group) { 'raster-images:uploads/status-images' => ['social_post_images', 'path'], 'link-images' => ['social_links', 'image_url'], default => null };
        if ($source === null || $candidates === [] || !Database\Schema::exists(Database\Connection::get(), $source[0])) { return []; }
        $rows = Database\Connection::all('SELECT ' . $source[1] . ' AS path FROM ' . $source[0] . ' WHERE ' . $source[1] . ' IN (' . implode(', ', array_fill(0, count($candidates), '?')) . ')', $candidates);
        return array_values(array_map(static fn (array $row): string => (string) $row['path'], $rows));
    }

    /** @param array<string, mixed> $user */
    private static function accountStatusChanged(array $user, bool $active): void
    {
        if (!$active && ($user['role'] ?? '') === 'bot') {
            Database\Connection::update('bot_sources', ['enabled' => 0], ['bot_user_id' => (int) $user['id']]);
        }
    }
}
