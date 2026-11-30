<?php
declare(strict_types=1);

require_once __DIR__ . '/../../support/mysql.php';
require_once __DIR__ . '/../../support/cache-isolation.php'; define('TINYCAT', true); require dirname(__DIR__, 3) . '/App/Core/Runtime/autoload.php';
use TinyCat\Database\Connection;
use TinyCat\Social\Profiles\Repository;
use TinyCat\Support\Cache;
TinyCat\Support\Config::configure(new \TinyCat\Core\Runtime\Configuration(['datetime' => ['timezone' => 'UTC']]));
$db = \tinycat_test_database(); Connection::set($db);
\TinyCat\Database\ModuleSchemas::synchronize($db, ['tinycat.accounts' => \TinyCat\Core\Identity\ServiceProvider::schemas()['tinycat.accounts']]); \TinyCat\Database\ModuleSchemas::synchronize($db, ['tinycat.publishing' => \TinyCat\Social\Module::schemas()['tinycat.publishing']]);
$db->exec("INSERT INTO users (id, username, role, status, bio) VALUES (1, 'Ranked', 'user', 'active', 'Old personal data')");
TinyCat\Social\Posts\PostCreation::create(1, TinyCat\Social\Posts\PostCreation::fromText('Public ranking'), []);
$checks = 0; $assert = static function (bool $ok, string $message) use (&$checks): void { $checks++; if (!$ok) { throw new RuntimeException($message); } };
$rows = Repository::public_top_authors(); $assert(count($rows) === 1 && $rows[0]['bio'] === 'Old personal data', 'Ranking hydrates a currently public profile');
$key = 'public_top_authors_ranked_ids_v2_5_7'; $cached = Cache::read($key);
$assert(!isset($cached[0]['bio'], $cached[0]['username'], $cached[0]['avatar_version']), 'Persistent ranking cache contains no personal projection');
Connection::update('users', ['bio' => 'Current bio', 'username' => 'Renamed', 'avatar_exists' => 1, 'avatar_version' => str_repeat('a', 32)], ['id' => 1]);
$rows = Repository::public_top_authors(compute: false);
$assert($rows[0]['bio'] === 'Current bio' && $rows[0]['username'] === 'Renamed' && $rows[0]['avatar_version'] === str_repeat('a', 32), 'A warm ranking rehydrates current identity and immutable avatar');
Connection::update('users', ['status' => 'ban'], ['id' => 1]);
$assert(Repository::public_top_authors() === [], 'A warm ranking never exposes an inactive account');
Connection::update('users', ['status' => 'active', 'role' => 'bot'], ['id' => 1]);
$assert(Repository::public_top_authors() === [], 'A warm ranking respects current ranking role policy');
Connection::delete('users', ['id' => 1]);
$assert(Repository::public_top_authors(compute: false) === [], 'A stale ranking never resurrects a deleted personal profile');

\TinyCat\Database\ModuleSchemas::synchronize($db, ['tinycat.users' => \TinyCat\Social\Module::schemas()['tinycat.users']]);
$db->exec("INSERT INTO users(id, username, status) VALUES (1,'Viewer','active'),(2,'Second','active'),(3,'Third','active'),(4,'Hidden','ban'),(5,'Fifth','active'),(6,'Sixth','active')");
$db->exec("INSERT INTO user_followers(user_id,follower_id,created_at) VALUES (2,1,'2020-01-02'),(3,1,'2020-01-02'),(4,1,'2020-01-03'),(5,1,'2020-01-01'),(6,1,'2020-01-01')");
$first = \TinyCat\Social\Profiles\Following::author_following_profiles(1, 2);
$assert(array_column($first, 'id') === [2, 3], 'Following retains descending dates, ascending ID ties and active-account visibility');
$boundary = \TinyCat\Social\Profiles\Following::author_following_cursor_params([$first[0]]);
$db->exec("INSERT INTO users(id,username) VALUES (7,'Newer')");
$db->exec("INSERT INTO user_followers(user_id,follower_id,created_at) VALUES (7,1,'2020-01-04')");
$next = \TinyCat\Social\Profiles\Following::author_following_profiles(1, 3, $boundary['cursor_at'], $boundary['cursor_id']);
$assert(array_column($next, 'id') === [3, 5, 6], 'Following advances through timestamp ties without shifted pages after a newer insertion');
$assert(array_column(\TinyCat\Social\Profiles\Following::author_following_profiles(1, 2, 'invalid', 2), 'id') === [7, 2], 'Malformed following cursors use the same first-page policy');
echo "PASS current public profile hydration from cached ranking ($checks checks)\n";
