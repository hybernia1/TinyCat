<?php
declare(strict_types=1);

require_once __DIR__ . '/../../support/mysql.php';
require_once __DIR__ . '/../../support/cache-isolation.php';
define('TINYCAT', true);
require __DIR__ . '/../../../App/Core/Runtime/autoload.php'; \TinyCat\Core\Runtime\Application::start();

use TinyCat\Core\Settings\Store;
use TinyCat\Social\Posts\ContentLinks;
use TinyCat\Social\Posts\LinkParser;

\TinyCat\Support\Config::configure(new \TinyCat\Core\Runtime\Configuration([]));

$checks = 0;
$assert = static function (bool $ok, string $message) use (&$checks): void { $checks++; if (!$ok) { throw new RuntimeException($message); } };
(new ReflectionProperty(Store::class, 'settings'))->setValue(null, ['app.url' => 'https://source.example', 'content_links.utm.campaign' => 'News & events']);
$url = 'https://target.example/path?x=1&x=2&signed=a%2Bb#section';
$tagged = \TinyCat\Social\Posts\ContentLinks::tagged($url);
$assert($tagged === 'https://target.example/path?x=1&x=2&signed=a%2Bb&utm_source=source.example&utm_medium=referral&utm_campaign=News%20%26%20events#section', 'Append encoded campaign fields without rebuilding destination query bytes or fragments.');
$assert(\TinyCat\Social\Posts\ContentLinks::tagged($tagged) === $tagged, 'UTM tagging is idempotent.');
$assert(str_contains(\TinyCat\Social\Posts\ContentLinks::tagged('https://target.example?utm_source=original&utm_medium=email'), 'utm_source=original&utm_medium=email&utm_campaign='), 'Existing UTM values are preserved.');
$assert(!str_contains(\TinyCat\Social\Posts\ContentLinks::tagged('https://target.example?utm%5Fsource=original'), 'utm_source='), 'Encoded existing parameter names are detected.');
$assert(str_contains(\TinyCat\Social\Posts\ContentLinks::tagged('https://target.example?'), '?utm_source='), 'An empty query does not produce a second question mark.');
(new ReflectionProperty(Store::class, 'settings'))->setValue(null, ['content_links.utm.enabled' => false]);
$assert(\TinyCat\Social\Posts\ContentLinks::tagged($url) === $url, 'UTM tagging can be disabled.');
(new ReflectionProperty(Store::class, 'settings'))->setValue(null, ['app.url' => '', 'content_links.utm.source' => '']);
$assert(\TinyCat\Social\Posts\ContentLinks::tagged($url) === $url, 'No source domain is invented from request headers.');
$assert(ContentLinks::url(2, '/status/3') === '/status/3', 'Internal and unsupported destinations do not become external navigation endpoints.');
$db = \tinycat_test_database();
$db->exec('CREATE TABLE users (id INTEGER, status VARCHAR(24)); CREATE TABLE social_posts (id BIGINT UNSIGNED PRIMARY KEY, author_id INT UNSIGNED, body TEXT, published_at DATETIME, INDEX content_feed_index (published_at,id), INDEX content_sidebar_index (published_at,author_id,id), INDEX content_author_index (author_id,published_at,id)); CREATE TABLE social_comments (id INTEGER, content_id INT UNSIGNED, parent_id INT UNSIGNED, user_id INT UNSIGNED, body TEXT); CREATE TABLE social_post_links (content_id INT UNSIGNED, link_id INT UNSIGNED); CREATE TABLE social_links (id INTEGER, normalized_url TEXT, url_hash CHAR(64))');
$db->exec("INSERT INTO users VALUES (1, 'active'), (2, 'inactive')");
$raw = 'https://target.example/path?utm_source=original&x=1#fragment';
$insert = $db->prepare('INSERT INTO social_posts (id, author_id, body, published_at) VALUES (?, ?, ?, ?)');
$insert->execute([1, 1, $raw, '2000-01-01']); $insert->execute([2, 1, $raw, '2999-01-01']); $insert->execute([3, 2, $raw, '2000-01-01']);
$db->prepare('INSERT INTO social_comments (id, content_id, parent_id, user_id, body) VALUES (10, 1, NULL, 1, ?), (11, 1, NULL, 2, ?), (12, 1, 11, 1, ?)')->execute([$raw, $raw, $raw]);
$db->exec('ALTER TABLE social_posts ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT \'published\'');
\TinyCat\Database\Connection::set($db);
$db->exec('CREATE TABLE social_post_redirects (old_id BIGINT UNSIGNED NOT NULL PRIMARY KEY, content_id BIGINT UNSIGNED NOT NULL, INDEX content_redirects_target_index (content_id), FOREIGN KEY (content_id) REFERENCES social_posts(id) ON DELETE CASCADE)');
$hash = LinkParser::fromRaw($raw)['url_hash'];
$assert(ContentLinks::resolve(1, $hash)['original_url'] === $raw, 'Resolution preserves original UTM stripped by metadata normalization.');
$assert(ContentLinks::resolve(2, $hash) === null && ContentLinks::resolve(3, $hash) === null, 'Future content and inactive authors are not exposed.');
$assert(ContentLinks::resolve(1, str_repeat('0', 64)) === null, 'An unrelated destination hash cannot be resolved.');
$assert(ContentLinks::resolve(1, $hash, 10) !== null && ContentLinks::resolve(2, $hash, 10) === null, 'Comment links are bound to their own visible parent.');
$assert(ContentLinks::resolve(1, $hash, 12) === null, 'An active reply beneath an inactive root cannot expose its link.');
$db->exec("UPDATE social_posts SET status = 'hidden' WHERE id = 1");
$assert(ContentLinks::resolve(1, $hash) === null && ContentLinks::resolve(1, $hash, 10) === null, 'Hidden post and comment links cannot be resolved.');
$db->exec('UPDATE social_posts SET status = \'published\' WHERE id = 1');
$legacyUrl = 'https://legacy.example/article';
$legacyHash = hash('sha256', 'legacy-stored-identity');
$db->prepare('INSERT INTO social_links (id, normalized_url, url_hash) VALUES (1, ?, ?)')->execute([$legacyUrl, $legacyHash]);
$db->exec('INSERT INTO social_post_links VALUES (1, 1)');
$assert(ContentLinks::resolve(1, $legacyHash)['original_url'] === $legacyUrl, 'Reusing stored preview identities remains compatible with legacy normalized hashes.');
$assert(ContentLinks::resolve(3, $legacyHash) === null, 'Stored preview identities remain bound to visible content.');
$db->exec("UPDATE social_posts SET body = '' WHERE id = 1");
$assert(ContentLinks::resolve(1, $hash) === null, 'Editing a body invalidates removed links.');
$db->exec('DELETE FROM social_comments');
$assert(ContentLinks::resolve(1, $hash, 10) === null, 'Deleting a comment invalidates its outbound links.');
echo "PASS content-link resolution and UTM policy ({$checks} checks)\n";
