<?php
declare(strict_types=1);

require_once __DIR__ . '/../../support/mysql.php';

require_once __DIR__ . '/../../support/cache-isolation.php';
define('TINYCAT', true);
require_once __DIR__ . '/../../../App/Core/Runtime/autoload.php';

use TinyCat\Database\Connection;
use TinyCat\Social\Search\Queries;

final class SearchCountingPdo extends PDO
{
    public array $statements = [];

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->statements[] = $query;
        return parent::prepare($query, $options);
    }
}


$server = null;
$created = false;
$databaseName = 'tinycat_search_test_' . bin2hex(random_bytes(6));
$checks = 0;
$assert = static function (bool $value, string $message) use (&$checks): void {
    $checks++;
    if (!$value) { throw new RuntimeException($message); }
};
try {

        $config = require (getenv('TINYCAT_TEST_MYSQL_CONFIG') ?: __DIR__ . '/../../../config.php');
        $db = $config['database'];
        $dsn = 'mysql:host=' . $db['host'] . ';port=' . ($db['port'] ?? 3306) . ';charset=utf8mb4';
        $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
        $server = new PDO($dsn, $db['user'], $db['password'], $options);
        $server->exec('CREATE DATABASE ' . $databaseName . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $created = true;
        $pdo = new SearchCountingPdo($dsn . ';dbname=' . $databaseName, $db['user'], $db['password'], $options);

    Connection::set($pdo);
    $pdo->exec('CREATE TABLE ip_action_limits (ip_address VARCHAR(45), action_name VARCHAR(40), bucket_start DATETIME, action_count INTEGER, updated_at DATETIME, PRIMARY KEY(ip_address, action_name, bucket_start))');
    $pdo->exec('CREATE TABLE users (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, username VARCHAR(80), role VARCHAR(20), bio TEXT, status VARCHAR(16), avatar_exists INTEGER DEFAULT 0, avatar_version VARCHAR(32), updated_at DATETIME)');
    $pdo->exec('CREATE TABLE social_terms (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(80))');
    $pdo->exec('CREATE TABLE social_posts (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, author_id INT UNSIGNED, body TEXT, status VARCHAR(20) NOT NULL DEFAULT \'published\', published_at DATETIME' . (', FULLTEXT KEY content_body_fulltext (body)') . ', INDEX content_feed_index (published_at,id), INDEX content_sidebar_index (published_at,author_id,id), INDEX content_author_index (author_id,published_at,id))');
    $pdo->exec('CREATE TABLE social_links (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, normalized_url TEXT, title TEXT, description TEXT, link_type VARCHAR(16)' . (', FULLTEXT KEY links_search_fulltext (normalized_url, title, description)') . ')');
    $pdo->exec('CREATE TABLE social_post_images (content_id INT UNSIGNED)');
    $pdo->exec('CREATE TABLE social_post_tags (content_id INT UNSIGNED, term_id INT UNSIGNED)');
    $pdo->exec('CREATE TABLE social_post_links (content_id INT UNSIGNED, link_id INT UNSIGNED)');
    $pdo->exec("INSERT INTO users (id, username, status, bio) VALUES (1, 'nebula', 'active', 'secret biography'), (2, 'xnebula', 'active', ''), (3, 'nebula-more', 'active', ''), (4, 'nebula-hidden', 'blocked', ''), (5, 'name_under', 'active', ''), (6, 'nameXunder', 'active', ''), (7, '100%real', 'active', '')");
    $pdo->exec("INSERT INTO social_terms (id, name) VALUES (1, 'nebula'), (2, 'xnebula'), (3, 'nebula-more')");
    $insert = $pdo->prepare('INSERT INTO social_posts (id, author_id, body, published_at) VALUES (?, ?, ?, ?)');
    $pdo->beginTransaction();
    for ($i = 1; $i <= 3100; $i++) { $insert->execute([$i, 1, 'ordinary unrelated text', '2020-01-01 00:00:00']); }
    for ($i = 1; $i <= 25; $i++) { $insert->execute([10000 + $i, 1, 'quartz bright nebula', '2021-01-01 00:00:00']); }
    $insert->execute([20000, 1, 'nebula ancient quartz', '2000-01-01 00:00:00']);
    $insert->execute([20001, 4, 'quartz nebula', '2022-01-01 00:00:00']);
    $insert->execute([20002, 1, 'quartz nebula', '2099-01-01 00:00:00']);
    $insert->execute([20003, 1, 'unrelated link carrier', '2023-01-01 00:00:00']);
    $insert->execute([20005, 1, 'Symbols "<>" and comparison < >', '2023-01-01 00:00:00']);
    $insert->execute([20004, 1, 'literal 100% underscore_value marker', '2023-01-01 00:00:00']);
    $pdo->exec("INSERT INTO social_links (id, normalized_url, title, description) VALUES (1, 'https://example.test/one', 'quartz', 'bright nebula'), (2, 'https://example.test/two', 'quartz nebula', '')");
    $pdo->exec('INSERT INTO social_post_links (content_id, link_id) VALUES (20003, 1), (20003, 2), (10025, 1)');
    $pdo->exec('INSERT INTO social_post_tags (content_id, term_id) VALUES (10001, 1), (20001, 1), (20002, 1)');
    $pdo->commit();
    \TinyCat\Core\Identity\Authentication::reset(null, true);

    $first = Queries::collection('  nebula   quartz  ');
    $cursor = $first['cursor'];
    $insert->execute([30000, 1, 'quartz nebula inserted between requests', '2025-01-01 00:00:00']);
    $second = Queries::collection('nebula quartz', 'content', $cursor);
    $ids = array_column([...$first['items'], ...$second['items']], 'id');
    $assert(str_contains($first['items'][0]['excerpt'], 'nebula'), 'Link-only matches include a matching link excerpt.');
    $assert($first['query'] === 'nebula quartz', 'Query whitespace is normalized.');
    $assert(count($first['items']) === 20 && !$first['done'] && count($second['items']) === 7 && $second['done'], 'Pagination includes all 27 matches without duplicates.');
    $assert(!in_array(30000, $ids, true), 'New posts before the cursor cannot shift or duplicate the continuation.');
    $assert($ids[0] === 20003 && $ids[1] === 10025 && end($ids) === 20000, 'Body and link matches share newest-first ordering, including the oldest history.');
    $assert(count(array_unique($ids)) === count($ids), 'Matching body and multiple links produce one post.');
    $assert(!in_array(20001, $ids, true) && !in_array(20002, $ids, true), 'Inactive authors and future-dated records stay hidden.');
    foreach (['quartz"', '"quartz"', '<quartz>', '"<quartz>"'] as $decorated) {
        $assert(array_column(Queries::collection($decorated)['items'], 'id') === array_column(Queries::collection('quartz')['items'], 'id'), 'Quotes and angle brackets do not block word matches.');
    }
    $assert(array_column(Queries::collection('"<>"')['items'], 'id') === [20005], 'Punctuation-only queries are searched literally.');
    $assert(Queries::collection('nebula missingword')['items'] === [], 'All words must match.');
    $assert(Queries::collection('ne')['valid_query'] === false, 'Posts require three characters.');
    $assert(Queries::collection(str_repeat('a', 81))['items'] === [], 'Overlong queries never run search SQL.');
    $assert(Queries::collection('biography', 'users')['items'] === [], 'Profiles do not search bios.');
    $assert(array_column(Queries::collection('nebula', 'users')['items'], 'title') === ['nebula', 'nebula-more', 'xnebula'], 'Profiles rank exact, prefix and contains; inactive profiles are hidden.');
    $assert(array_column(Queries::collection('nebula', 'tags')['items'], 'title') === ['#nebula', '#nebula-more', '#xnebula'], 'Tag ranking matches profile ranking.');
    foreach (['users', 'tags'] as $type) {
        $batch = Queries::collection('nebula', $type, [], 2);
        $cursor = $batch['cursor'];
        $rest = Queries::collection('nebula', $type, $cursor, 2);
        $assert(count($batch['items']) === 2 && count($rest['items']) === 1 && $rest['done'] && $batch['items'][1]['id'] !== $rest['items'][0]['id'], 'Rank/name/ID cursors preserve entity ranking without offsets.');
    }
    $assert(count(Queries::collection('name_', 'users')['items']) === 1, 'Underscores cannot broaden a profile search.');
    $assert(count(Queries::public_search_suggestion_users('100%', 5)) === 1, 'Percent signs are literal in autocomplete.');
    $assert(Queries::public_search_suggestion_users('name%', 5) === [], 'Wildcard input cannot list unrelated suggestions.');
    $assert(count(Queries::collection('100%')['items']) === 1, 'Post punctuation is literal.');
    $pdo->exec("UPDATE social_links SET link_type = 'video' WHERE id = 1");
    $pdo->exec('INSERT INTO social_post_images VALUES (10025), (10024)');
    $assert(array_column(Queries::collection('nebula quartz', 'content', [], 20, 'video')['items'], 'id') === [20003, 10025], 'Search media filters apply to both body and link matches without duplicates.');
    $imagePage = Queries::collection('nebula quartz', 'content', [], 1, 'images');
    $imageCursor = $imagePage['cursor'];
    $assert(array_column($imagePage['items'], 'id') === [10025] && array_column(Queries::collection('nebula quartz', 'content', $imageCursor, 1, 'images')['items'], 'id') === [10024], 'Filtered search continuation retains the filter and advances without omissions.');
    $assert(Queries::collection('nebula quartz', 'content', [], 20, 'audio')['items'] === [], 'Nonmatching media produces an empty result.');
    $assert(!in_array(20003, array_column(Queries::collection('nebula quartz', 'content', [], 50, 'text')['items'], 'id'), true), 'Text-only search excludes link attachments.');
    $assert(Queries::collection('%nebula', 'tags')['items'] === [], 'Percent signs do not turn into a valid tag query.');
    $assert(\TinyCat\Core\Discovery\Search::suggestions('nebula')['content'] === [], 'Autocomplete does not return post suggestions.');
    $results = [];
    foreach (['all', 'tag', 'user'] as $type) {
        $pdo->statements = [];
        $results[$type] = \TinyCat\Social\Search\Api::editorSuggestions('nebula', $type, 2);
        $sql = $pdo->statements;
        $tagQueries = count(array_filter($sql, static fn (string $q): bool => str_contains($q, 'FROM social_terms')));
        $userQueries = count(array_filter($sql, static fn (string $q): bool => str_contains($q, 'FROM users')));
        $guardQueries = count(array_filter($sql, static fn (string $q): bool => str_contains($q, 'INSERT INTO ip_action_limits')));
        $assert($tagQueries === ($type === 'user' ? 0 : 1) && $userQueries === ($type === 'tag' ? 0 : 1), 'Editor queries only selected suggestion sources.');
        $assert($guardQueries === 1, 'Each editor suggestion request consumes exactly one guard budget.');
    }
    $assert($results['tag']['tags'] === $results['all']['tags'] && $results['user']['users'] === $results['all']['users'], 'Selected editor results match the combined response.');
    $assert($results['tag']['users'] === [] && $results['user']['tags'] === [] && count($results['all']['tags']) <= 2 && count($results['all']['users']) <= 2, 'Editor keeps both response branches and the requested limit.');
    foreach (['', str_repeat('a', 81)] as $query) {
        $pdo->statements = [];
        $empty = \TinyCat\Social\Search\Api::editorSuggestions($query, 'user');
        $assert($empty['tags'] === [] && $empty['users'] === [] && $pdo->statements === [], 'Empty and overlong editor queries do not query or consume budget.');
    }
    $assert(Queries::public_search_suggestion_tags('nebula', 5)[0]['posts_count'] === 1, 'Guests count only published posts from active authors.');
    \TinyCat\Core\Identity\Authentication::reset(['id' => 1, 'role' => 'admin'], true);
    $assert(Queries::public_search_suggestion_tags('nebula', 5)[0]['posts_count'] === 1, 'Admins use the same published tag counts as public readers.');
    $assert(Queries::collection('nebula', 'tags')['items'][0]['posts_count'] === 1, 'Tag results share autocomplete counts.');
    \TinyCat\Core\Identity\Authentication::reset(['id' => 1, 'role' => 'user'], true);
    $assert(Queries::public_search_suggestion_tags('nebula', 5)[0]['posts_count'] === 1, 'Authors use the same published tag counts as public readers.');
    \TinyCat\Core\Identity\Authentication::reset(['id' => 2, 'role' => 'user'], true);
    $assert(Queries::public_search_suggestion_tags('nebula', 5)[0]['posts_count'] === 1, "All viewers use the same published tag counts.");
    \TinyCat\Core\Identity\Authentication::reset(null, true);
    $pdo->exec("INSERT INTO social_terms (id, name) VALUES (10, 'ranking-a'), (11, 'ranking-b'), (12, 'ranking-c'), (13, 'ranking-d'), (14, 'ranking-e'), (15, 'ranking-f'), (16, 'ranking-z')");
    $pdo->exec('INSERT INTO social_post_tags (content_id, term_id) VALUES (10001, 10), (20001, 10), (20002, 10), (10001, 11), (10001, 16), (10002, 16), (10003, 16)');
    $rankedTags = Queries::public_search_suggestion_tags('ranking', 2);
    $assert(array_column($rankedTags, 'id') === [16, 10], 'Popularity is applied before the suggestion limit, with alphabetical ties.');
    $assert(array_column($rankedTags, 'posts_count') === [3, 1], 'Popularity excludes future posts and inactive authors.');
    $pdo->exec("INSERT INTO social_links (id, normalized_url, title, description) VALUES (3, 'https://example.test/a', 'unionboundary alpha', ''), (4, 'https://example.test/z', 'unionboundary zeta', '')");
    for ($i = 1; $i <= 80; $i++) {
        $id = 40000 + $i;
        $insert->execute([$id, 1, $i % 3 === 1 ? 'unrelated carrier' : 'unionboundary body', '2024-01-01 00:00:00']);
        if ($i % 3 !== 0) { $pdo->exec('INSERT INTO social_post_links (content_id, link_id) VALUES (' . $id . ', 3), (' . $id . ', 4)'); }
    }
    $seen = []; $at = ''; $lastId = 0;
    do {
        $batch = Queries::public_search_content_rows('unionboundary', 7, $at, $lastId);
        foreach ($batch as $row) {
            $seen[] = (int) $row['id'];
            if (((int) $row['id'] - 40000) % 3 !== 0) { $assert(str_contains((string) $row['link_excerpt'], 'zeta'), 'Limited sources preserve MAX matching-link excerpt, including body/link overlap.'); }
        }
        if ($batch !== []) { $last = $batch[array_key_last($batch)]; $at = $last['published_at']; $lastId = (int) $last['id']; }
    } while ($batch !== [] && count($seen) <= 80);
    $assert($seen === range(40080, 40001), 'Per-source limits preserve every tied-time result across pages without duplicates or omissions.');
    $assert(array_column(Queries::public_search_content_rows('unionboundary', 7, 'invalid', 2), 'id') === range(40080, 40074), 'Invalid content cursor uses the first page.');
    $assert(count(Queries::public_search_content_rows('unionboundary', 0)) === 1 && count(Queries::public_search_content_rows('unionboundary', 100)) === 51, 'Bounded source limits retain public limit normalization.');
    \TinyCat\Http\Session::start();
    $_SESSION['_tinycat_search_guard'] = ['count' => 7];
    $suggestionCount = \TinyCat\Core\Security\RateLimiter::rate_limit_ip_action_count('search_suggestions', 60);
    \TinyCat\Core\Discovery\Search::guard(suggest: true);
    $assert($_SESSION['_tinycat_search_guard'] === ['count' => 7] && \TinyCat\Core\Security\RateLimiter::rate_limit_ip_action_count('search_suggestions', 60) === $suggestionCount + 1, 'Autocomplete uses a separate search budget.');

    $before = \TinyCat\Core\Security\RateLimiter::rate_limit_ip_action_count('search_guest', 300);
    $global = \TinyCat\Core\Discovery\Search::query('nebula');
    $assert(count($global['collections']) === 3 && \TinyCat\Core\Security\RateLimiter::rate_limit_ip_action_count('search_guest', 300) === $before + 1, 'Three collections consume one shared request budget.');
    $pdo->statements = [];
    \TinyCat\Core\Discovery\Search::query('x');
    $assert($pdo->statements === [], 'Short queries skip both domain SQL and request budgets.');
    $before = \TinyCat\Core\Security\RateLimiter::rate_limit_ip_action_count('search_guest', 300);
    \TinyCat\Core\Discovery\Search::guard(stateless: true);
    $assert(\TinyCat\Core\Security\RateLimiter::rate_limit_ip_action_count('search_guest', 300) === $before + 1 && $_SESSION['_tinycat_search_guard'] === ['count' => 7], 'Stateless representations share the IP ceiling without modifying challenge state.');
    echo 'PASS search semantics (' . ('MySQL/MariaDB') . ", {$checks} checks)\n";
} finally {
    if ($server instanceof PDO) { Connection::set($server); }
    $pdo = null;
    if ($server instanceof PDO && $created) { $server->exec('DROP DATABASE IF EXISTS ' . $databaseName); }
}
