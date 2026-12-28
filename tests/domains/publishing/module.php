<?php
declare(strict_types=1);

require_once __DIR__ . '/../../support/mysql.php';

$sourceRoot = dirname(__DIR__, 3);
if (($argv[1] ?? '') !== '--isolated') {
    $workspace = \TinyCat\Tools\Workspace::directory('tests/tmp') . '/tinycat-publishing-' . bin2hex(random_bytes(10));
    $excluded = ['App/Core/Support/compiled', 'assets/build'];
    $copy = static function (string $relative) use (&$copy, $sourceRoot, $workspace, $excluded): void {
        if (in_array($relative, $excluded, true)) { return; }
        $source = $sourceRoot . '/' . $relative; $target = $workspace . '/' . $relative;
        if (is_file($source)) { if (!is_dir(dirname($target))) { mkdir(dirname($target), 0700, true); } copy($source, $target); return; }
        if (!is_dir($target)) { mkdir($target, 0700, true); }
        foreach (scandir($source) ?: [] as $entry) { if ($entry !== '.' && $entry !== '..') { $copy($relative . '/' . $entry); } }
    };
    try {
        foreach (['App', 'assets'] as $directory) { $copy($directory); }
        // Copy the compiler and its validators, not unrelated release/data tools.
        foreach (['tools/assets/compile-assets.php', 'tools/quality/modal-contracts.php', 'tools/quality/ui-contracts.php', 'tools/quality/component-syntax.php', 'tools/support/component-templates.php', 'tools/support/component-expression.php', 'tools/quality/translation-catalogs.php', 'tools/quality/client-translations.php'] as $file) { $copy($file); }
        file_put_contents($workspace . '/App/modules.php', "<?php\nreturn ['tinycat.social' => 'App/Modules/Social/module.json'];\n");
        passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --isolated ' . escapeshellarg($workspace), $exitCode);
    } finally {
        $resolved = realpath($workspace); $temporary = realpath(\TinyCat\Tools\Workspace::directory('tests/tmp'));
        if ($resolved !== false && $temporary !== false && str_starts_with($resolved, $temporary . DIRECTORY_SEPARATOR . 'tinycat-publishing-')) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($resolved, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
                if ($entry->isLink() || $entry->isFile()) { unlink($entry->getPathname()); } else { rmdir($entry->getPathname()); }
            }
            rmdir($resolved);
        }
    }
    exit($exitCode);
}

use TinyCat\Database\Connection;
use TinyCat\Social\Posts\Archive;
use TinyCat\Social\Posts\PostCreation;
use TinyCat\Social\Posts\Repository;
use TinyCat\Social\Posts\Feed;

define('TINYCAT', true);
$workspace = $argv[2];
require $workspace . '/App/Core/Runtime/autoload.php';
$checks = 0;
$assert = static function (bool $value, string $message) use (&$checks): void { $checks++; if (!$value) { throw new RuntimeException($message); } };
$core = TinyCat\Core\Modules\Loader::fromSelection($workspace, []);
TinyCat\Core\Modules\Resources::configure($core->catalog);
$coreDb = \tinycat_test_database();
TinyCat\Database\ModuleSchemas::install($coreDb, $core->schemas());
$coreTables = $coreDb->query("SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
$assert($coreTables === ['ip_action_limits', 'migrations', 'notifications', 'password_reset_tokens', 'scheduler_runs', 'settings', 'users'], 'Core creates exactly seven framework tables without a domain module');
$assert(!$core->catalog->has('tinycat.publishing') && !$core->catalog->has('tinycat.social'), 'Core has no implicit publication capability or domain owner');
$modules = TinyCat\Core\Modules\Loader::load($workspace);
$modules->initialize();
$api = TinyCat\Core\Runtime\Application::boot(new TinyCat\Core\Runtime\Context(new TinyCat\Core\Runtime\Configuration(['datetime' => ['timezone' => 'UTC'], 'publishing' => ['base_url' => 'https://publication.example']]), locale: static fn (): string => 'en'), $modules);
$assert(array_keys(TinyCat\Core\Identity\Participants::current()) === ['tinycat.accounts', 'tinycat.social'], 'Only selected owners contribute account lifecycle');
$assert(TinyCat\Core\Modules\Resources::registries()->owner('maintenance', 'orphan_terms') === 'tinycat.social', 'Existing maintenance ID has the publishing owner');
$routes = (new ReflectionProperty(TinyCat\Http\Router::class, 'routes'))->getValue();
$assert(str_contains(json_encode(array_column($routes, 'path')), '/statuses'), 'Services do not silently activate social routes');
$pdo = \tinycat_test_database();
 Connection::set($pdo);
\TinyCat\Database\ModuleSchemas::synchronize($pdo, ['tinycat.accounts' => \TinyCat\Core\Identity\ServiceProvider::schemas()['tinycat.accounts']]); \TinyCat\Database\ModuleSchemas::synchronize($pdo, ['tinycat.security' => \TinyCat\Core\Security\ServiceProvider::schemas()['tinycat.security']]); \TinyCat\Database\ModuleSchemas::synchronize($pdo, ['tinycat.publishing' => \TinyCat\Social\Module::schemas()['tinycat.publishing']]); \TinyCat\Database\ModuleSchemas::synchronize($pdo, ['tinycat.status' => \TinyCat\Social\Module::schemas()['tinycat.status']]); \TinyCat\Database\ModuleSchemas::synchronize($pdo, ['tinycat.publishing' => \TinyCat\Social\Module::schemas()['tinycat.publishing']]); \TinyCat\Database\ModuleSchemas::synchronize($pdo, ['tinycat.status' => \TinyCat\Social\Module::schemas()['tinycat.status']]);
$tables = $pdo->query("SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
$assert($tables === [
    'ip_action_limits', 'migrations', 'password_reset_tokens', 'social_comment_likes', 'social_comments',
    'social_links', 'social_post_images', 'social_post_likes', 'social_post_links', 'social_post_tags',
    'social_posts', 'social_terms', 'users',
], 'Journaled Social post and discussion schemas exclude redirects, following and bot tables');
$pdo->exec("INSERT INTO users(id, username, role, status) VALUES (1, 'Writer', 'user', 'active'), (2, 'Disabled', 'user', 'ban'), (3, 'Admin', 'admin', 'active')");
$writer = Connection::find('users', ['id' => 1]); $admin = Connection::find('users', ['id' => 3]);
$draft = PostCreation::fromText(" <b>Hello</b> @reader #Mixed_CASE\r\nhttps://example.test/article?utm_source=x ");
$assert($draft->rejection === null && $draft->tags === ['mixed-case'] && str_contains($draft->body, '@reader'), 'Generic preparation normalizes text and tags without social mention lookup');
$assert(count($draft->links) === 1 && !str_contains($draft->links[0]['normalized_url'], 'utm_'), 'Canonical links use shared parsing');
$id = PostCreation::create(1, $draft, $draft->links, publishedAt: '2000-01-01 12:00:00');
$assert(Feed::public_status_item($id)['body'] === $draft->body && \TinyCat\Social\Posts\Repository::canManage(Repository::find($id), $writer) && \TinyCat\Social\Posts\Repository::canManage(Repository::find($id), $admin), 'Public projection and owner/admin policy work without social tables');
$assert(!\TinyCat\Social\Posts\Repository::canManage(Repository::find($id), ['id' => 9, 'role' => 'user']) && !\TinyCat\Social\Posts\Repository::canManage(null, $admin), 'Unrelated actors and missing posts are not editable');
$second = PostCreation::create(1, PostCreation::fromText('Second #mixed_case'), [], publishedAt: '2000-01-01 12:00:00');
$future = PostCreation::create(1, PostCreation::fromText('Future'), [], publishedAt: '2999-01-01 12:00:00');
$hidden = PostCreation::create(1, PostCreation::fromText('Hidden'), [], publishedAt: '2000-01-01 12:00:00');
Connection::update('social_posts', ['status' => 'hidden'], ['id' => $hidden]);
$disabled = PostCreation::create(2, PostCreation::fromText('Disabled author'), [], publishedAt: '2000-01-01 12:00:00');
$assert(Feed::public_status_item($future) === null && Feed::public_status_item($hidden) === null && Feed::public_status_item($disabled) === null, 'Visibility excludes future, hidden and disabled-author content');
$assert(!Repository::visible(Repository::find($disabled)) && !Repository::visible(Repository::find($future)) && !Repository::visible(Repository::find($hidden)), 'Author state and publication visibility apply to raw objects too');
$page = Feed::collection('home', 1)['items']; $next = Feed::collection('home', 1, Feed::status_feed_cursor_params($page))['items'];
$assert((int) $page[0]['id'] === $second && (int) $next[0]['id'] === $id, 'Equal timestamps use a stable descending ID cursor');
$assert(count(Feed::collection('tag', 50, ['tag' => 'mixed_case'])['items']) === 2 && count(Feed::collection('home', 50, ['media' => 'links'])['items']) === 1 && count(Feed::collection('home', 50, ['media' => 'text'])['items']) === 1, 'Tag and media selection do not depend on social projections');
$assert(\TinyCat\Database\Query::seek(['c.published_at' => 'DESC', 'c.id' => 'DESC'], \TinyCat\Database\Query::dateCursor('invalid', $id)) === ['', []] && Archive::type('unknown') === '', 'Malformed cursors and unknown media filters keep existing semantics');
$before = (int) Connection::value('SELECT COUNT(*) FROM social_posts');
$pdo->exec("CREATE TRIGGER reject_link BEFORE INSERT ON social_post_links FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'injected relation failure'; END");
try { $bad = PostCreation::fromText('Rollback #unique https://rollback.test'); PostCreation::create(1, $bad, $bad->links); $assert(false, 'Creation must fail'); }
catch (PDOException) { $assert((int) Connection::value('SELECT COUNT(*) FROM social_posts') === $before && !Connection::value("SELECT id FROM social_terms WHERE name = 'unique'"), 'Failure rolls back content and taxonomy together'); }
$pdo->exec('DROP TRIGGER reject_link');
$pdo->beginTransaction(); $outer = PostCreation::create(1, PostCreation::fromText('Outer transaction'), []); $assert($pdo->inTransaction(), 'Creation preserves the caller transaction'); $pdo->rollBack();
$assert(Repository::find($outer) === null, 'Caller rollback removes publication');
$update = PostCreation::fromText('Updated #replacement'); Repository::update($id, $update, [], null, false, $writer);
$assert(Repository::find($id)['body'] === $update->body && count(Feed::collection('tag', 50, ['tag' => 'replacement'])['items']) === 1, 'Updates share the accepted preparation and relation writer');
$pdo->exec("CREATE TRIGGER reject_update BEFORE UPDATE ON social_posts FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'injected write failure'; END");
try { Repository::update($id, PostCreation::fromText('Rejected #change'), [], null, false, $writer); $assert(false, 'Update must fail'); }
catch (PDOException) { $assert(Repository::find($id)['body'] === $update->body, 'Failed update preserves original social_posts'); }
$pdo->exec('DROP TRIGGER reject_update');
$originalOptions = TinyCat\Core\Runtime\Startup::$options;
TinyCat\Core\Runtime\Startup::$options = static fn (string $key, mixed $default): mixed => $key === 'moderation.blocked_urls' ? 'blocked.test' : ($originalOptions !== null ? $originalOptions($key, $default) : TinyCat\Support\Config::get($key, $default));
$blocked = PostCreation::fromText('https://blocked.test');
$assert($blocked->rejection['code'] === 'blocked_url', 'Social URL policy rejects blocked hosts');
$assert(TinyCat\Support\Localization::t($blocked->rejection['message_key'], ['host' => 'blocked.test']) !== $blocked->rejection['message_key'], 'Policy rejection text does not require Moderation sources');
try { PostCreation::create(1, $blocked, []); $assert(false, 'Rejected draft cannot be persisted'); } catch (InvalidArgumentException) { $assert(true, 'Shared writer rejects policy failures'); }
TinyCat\Core\Runtime\Startup::$options = $originalOptions;
$assert(PostCreation::fromText('#' . str_repeat('x', 33))->rejection['code'] === 'status_tag_too_long', 'Tag bounds use the same publishing validation');
$assert(TinyCat\Support\Localization::t('account.messages.status_tag_too_long', ['max' => '32']) !== 'account.messages.status_tag_too_long', 'Publishing owns its validation catalog');
mkdir($workspace . '/uploads/status-images/2000/01', 0700, true); $imagePath = '2000/01/' . str_repeat('a', 32) . '.webp';
$file = $workspace . '/uploads/status-images/' . $imagePath; file_put_contents($file, 'prepared-image');
$imageId = PostCreation::create(1, PostCreation::fromText('Image'), [], ['path' => $imagePath, 'width' => 1, 'height' => 1, 'bytes' => 14], '2000-01-01 12:00:00');
$pdo->exec("CREATE TRIGGER reject_delete BEFORE DELETE ON social_posts FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'injected deletion failure'; END");
try { Repository::delete($imageId); $assert(false, 'Deletion must fail'); }
catch (PDOException) { $assert(Repository::find($imageId) !== null && is_file($file) && Connection::value('SELECT content_id FROM social_post_images WHERE content_id = ' . $imageId), 'Failed deletion preserves relations and the physical image'); }
$pdo->exec('DROP TRIGGER reject_delete');
$pdo->beginTransaction();
try { Repository::delete($imageId); $assert(false, 'Outer transaction must defer files'); } catch (LogicException) { $assert(is_file($file), 'Outer transaction cannot prematurely remove media'); }
$pdo->rollBack(); Repository::delete($imageId); clearstatcache(true, $file);
$assert(Repository::find($imageId) === null && !is_file($file), 'Successful deletion removes the file after commit');
try { Repository::delete($id, static function () use ($pdo): void { $pdo->exec("UPDATE social_posts SET body = 'side effect'"); throw new RuntimeException('domain callback failed'); }); $assert(false, 'Callback must fail'); }
catch (RuntimeException) { $assert(Repository::find($id)['body'] === $update->body, 'Related owner failure rolls back its effects and the publication'); }
$deletion = TinyCat\Social\Posts\AccountLifecycle::prepareDelete(...);

$pdo->beginTransaction(); $cleanup = $deletion($writer); $pdo->exec('DELETE FROM users WHERE id = 1'); ($cleanup->afterDelete)(); $pdo->commit(); ($cleanup->afterCommit)();
$assert((int) Connection::value('SELECT COUNT(*) FROM social_posts WHERE author_id = 1') === 0 && (int) Connection::value('SELECT COUNT(*) FROM social_post_tags') === 0, 'Account deletion uses only publishing-owned cleanup');
$compile = require $workspace . '/tools/assets/compile-assets.php'; $built = $compile();
$assert(isset($built['assets/build/manifest.json']) && count(TinyCat\Support\TranslationSources::packages()) === 12, 'Core and Social build all locale assets in the isolated copy');
$feed = TinyCat\Core\Feeds\FeedParser::parse('<rss version="2.0"><channel><item><title>Standalone</title><link>https://example.com/post</link><description>Feed body</description><category>News</category></item></channel></rss>');
$assert(count($feed) === 1 && $feed[0]['title'] === 'Standalone', 'Core feed parser works without bot tables');
$rendered = TinyCat\Social\Bots\FeedPublication::renderPost(['name' => 'Feed'], $feed[0]);
$assert(str_contains($rendered, 'Standalone') && str_contains($rendered, '#news'), 'Shared import prepares feed text and category tags');
$assert(TinyCat\Social\Bots\FeedPublication::prepareImage([], $feed[0]) === null, 'Text-only feed items need no image attachment');
$target = new TinyCat\Social\Bots\FeedPublication();
$beforePreparation = (int) Connection::value('SELECT COUNT(*) FROM social_posts');
$entry = $target->prepare(['post_template' => '{{title}}'], ['title' => 'Standalone preparation']);
$attachments = $target->attachments([], [], $entry);
$assert($entry->body === 'Standalone preparation' && $attachments === ['links' => [], 'image' => null], 'Text and attachment preparation are independently callable without bot tables');
$assert((int) Connection::value('SELECT COUNT(*) FROM social_posts') === $beforePreparation, 'Preparation does not publish; absent bot tables also prevent scheduling or GUID side effects');
echo "PASS Social-owned content schema, preparation, reads, writes, rollback and build ({$checks} checks)\n";
