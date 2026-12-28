<?php
declare(strict_types=1);

require_once __DIR__ . '/../support/mysql.php';

require_once __DIR__ . '/../../tools/support/workspace.php';

require_once __DIR__ . '/../support/cache-isolation.php';

if (!in_array('mysql', PDO::getAvailableDrivers(), true)) {
    echo "SKIP API HTTP contract: pdo_mysql is unavailable.\n";
    exit(0);
}

$root = dirname(__DIR__, 2);
$temporary = \TinyCat\Tools\Workspace::directory('tests/tmp') . '/api-contract-' . bin2hex(random_bytes(6));
mkdir($temporary, 0775, true);
$databasePath = $temporary . '/database.database.json';
$database = \tinycat_test_database($databasePath);
$database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
foreach ([
    'CREATE TABLE users (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, username VARCHAR(254) UNIQUE NOT NULL, email TEXT, password TEXT, role VARCHAR(40) NOT NULL, status VARCHAR(24) NOT NULL, locale TEXT, theme VARCHAR(12) DEFAULT ("system"), avatar_exists INTEGER DEFAULT 0, avatar_version VARCHAR(32), bio TEXT DEFAULT (""), email_notifications INTEGER DEFAULT 0, muted_until TEXT, muted_by INTEGER, muted_reason TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME DEFAULT CURRENT_TIMESTAMP)',
    'CREATE TABLE social_posts (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, author_id INT UNSIGNED, body TEXT, published_at DATETIME, status VARCHAR(24) NOT NULL DEFAULT (\'published\'), INDEX content_feed_index (published_at,id), INDEX content_sidebar_index (published_at,author_id,id), INDEX content_author_index (author_id,published_at,id))',
    'CREATE TABLE social_post_likes (content_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL, UNIQUE(content_id, user_id))',
    'CREATE TABLE social_comments (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, content_id INT UNSIGNED NOT NULL, parent_id INT UNSIGNED, user_id INT UNSIGNED NOT NULL, body TEXT, created_at DATETIME, comments_diff TEXT, INDEX content_comments_content_index (content_id,parent_id,created_at))',
    'CREATE TABLE social_comment_likes (comment_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL, UNIQUE(comment_id, user_id))',
    'CREATE TABLE social_terms (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(254) NOT NULL UNIQUE)',
    'CREATE TABLE social_post_tags (content_id INT UNSIGNED NOT NULL, term_id INT UNSIGNED NOT NULL, UNIQUE(content_id, term_id))',
    'CREATE TABLE social_links (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, normalized_url TEXT NOT NULL, url_hash VARCHAR(254) NOT NULL UNIQUE, provider VARCHAR(200), link_type VARCHAR(200), title TEXT, description TEXT, image_url TEXT, video_id VARCHAR(200), audio_url TEXT, created_at DATETIME, updated_at DATETIME)',
    'CREATE TABLE social_post_links (content_id INT UNSIGNED NOT NULL, link_id INT UNSIGNED NOT NULL, created_at DATETIME, UNIQUE(content_id, link_id))',
    'CREATE TABLE social_post_images (content_id INT UNSIGNED PRIMARY KEY, path TEXT NOT NULL, width INTEGER, height INTEGER, bytes INTEGER)',
    'CREATE TABLE social_reports (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, content_id INT UNSIGNED NOT NULL, reporter_id INT UNSIGNED, reason TEXT, note TEXT, status VARCHAR(24), created_at DATETIME, updated_at DATETIME, reviewed_at TEXT, reviewed_by INTEGER, action_note TEXT)',
    'CREATE TABLE notifications (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, actor_id INT UNSIGNED, subject_id INT UNSIGNED, payload_json TEXT, type TEXT NOT NULL, notification_key VARCHAR(190) NOT NULL, read_at TEXT, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE(user_id, notification_key))',
    'CREATE TABLE user_followers (user_id INT UNSIGNED NOT NULL, follower_id INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE(user_id, follower_id))',
    'CREATE TABLE password_reset_tokens (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED, token_hash TEXT, expires_at DATETIME, used_at TEXT)',
    'CREATE TABLE moderation_actions (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED, action TEXT, created_at DATETIME)',
    'CREATE TABLE ip_action_limits (ip_address VARCHAR(45), action_name VARCHAR(40), bucket_start DATETIME, action_count INTEGER, updated_at DATETIME, UNIQUE(ip_address, action_name, bucket_start))',
    'CREATE TABLE bot_sources (consecutive_errors INT NOT NULL DEFAULT 0, id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, bot_user_id INT UNSIGNED NOT NULL, name TEXT NOT NULL, feed_url TEXT NOT NULL, feed_hash VARCHAR(254) UNIQUE NOT NULL, interval_minutes INTEGER DEFAULT 60, publication_interval_minutes INTEGER DEFAULT 30, post_template TEXT NOT NULL, enabled INTEGER DEFAULT 1, last_checked_at DATETIME, last_imported_at TEXT, next_run_at DATETIME, last_error TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)',
    'CREATE TABLE bot_source_posts (content_id INT UNSIGNED PRIMARY KEY, source_id INT UNSIGNED NOT NULL)',
    'CREATE TABLE bot_feed_history (bot_user_id INT UNSIGNED, feed_hash CHAR(64), item_hash CHAR(64), created_at DATETIME, PRIMARY KEY (bot_user_id, feed_hash, item_hash))',
    'CREATE TABLE bot_source_runs (source_name VARCHAR(120), imported_count INT, skipped_count INT, duration_ms BIGINT, error_stage VARCHAR(24), id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, source_id INT UNSIGNED, scheduler_run_id BIGINT NULL, status VARCHAR(24), started_at DATETIME, items_seen INTEGER, error TEXT, INDEX bot_source_runs_scheduler_index (scheduler_run_id, id))',
    'CREATE TABLE settings (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, setting_key VARCHAR(254) UNIQUE NOT NULL, setting_value TEXT, setting_type TEXT, setting_group TEXT, autoload INTEGER DEFAULT 1)',
    "INSERT INTO users (id, username, role, status) VALUES (1, 'admin', 'admin', 'active'), (2, 'member', 'user', 'active'), (3, 'feedbot', 'bot', 'active')",
] as $sql) {
    $database->exec($sql);
}
define('TINYCAT', true);
require_once $root . '/App/Core/Runtime/autoload.php';
$database->exec('CREATE FULLTEXT INDEX content_body_fulltext ON social_posts(body)');
$database->exec('CREATE FULLTEXT INDEX links_search_fulltext ON social_links(normalized_url,title,description)');
$schedulerMigration = require $root . '/App/Core/Tasks/migrations/fresh-v7.php';
$schedulerMigration($database);
$password = password_hash('Example-password-42', PASSWORD_DEFAULT);
$database->prepare('UPDATE users SET password = ?, locale = ?, email = ? WHERE id = 2')->execute([$password, 'en', 'member@example.test']);
$database->exec("INSERT INTO social_posts (id, author_id, body, published_at) VALUES (10, 1, 'Hello @2 #test <img onerror=alert(1)>', '2026-01-01 12:00:00'), (11, 2, 'Member post', '2026-01-02 12:00:00')");
$database->exec("INSERT INTO social_comments (id, content_id, user_id, body, created_at) VALUES (10, 10, 2, 'A comment @1', '2026-01-01 12:01:00')");
$linkFixtureUrl = 'https://facebook.com/ExamplePage';
$database->prepare('INSERT INTO social_links (normalized_url, url_hash, provider, link_type, title, description, image_url, video_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
    ->execute([$linkFixtureUrl, hash('sha256', $linkFixtureUrl), 'facebook', 'web', 'Example page', 'Cached preview', '', '', gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s')]);
$database->exec('INSERT INTO social_post_links (content_id, link_id) VALUES (10, 1)');
$database->prepare('INSERT INTO social_links (normalized_url, url_hash, provider, link_type, title, description, image_url, video_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
    ->execute(['https://legacy.example/article/', hash('sha256', 'https://legacy.example/article/'), '', 'web', 'Original RSS headline', 'Original RSS summary', '', '', gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s')]);
$legacyLinkId = (int) $database->lastInsertId();
$database->exec("INSERT INTO social_posts (id, author_id, body, published_at) VALUES (12, 1, 'Legacy feed https://www.legacy.example/article/ https://other.example/plain', '2026-01-01 11:00:00')");
$database->prepare('INSERT INTO social_post_links (content_id, link_id) VALUES (12, ?)')->execute([$legacyLinkId]);
$database->prepare('INSERT INTO social_links (normalized_url, url_hash, provider, link_type, title, description, image_url, video_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
    ->execute(['https://google.com/search?q=TinyCat', hash('sha256', 'https://google.com/search?q=TinyCat'), 'google', 'web', 'Search results', 'Cached search preview', '', '', gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s')]);
$database->exec("INSERT INTO notifications (id, user_id, actor_id, subject_id, type, notification_key, created_at, updated_at) VALUES (1, 2, 1, 10, 'content_like', 'fixture-own', '2026-01-01 12:02:00', '2026-01-01 12:02:00'), (2, 1, 2, 11, 'content_like', 'fixture-foreign', '2026-01-01 12:03:00', '2026-01-01 12:03:00')");
$database->exec("INSERT INTO settings (setting_key, setting_value, setting_type, setting_group) VALUES ('auth.registration.enabled', '1', 'bool', 'auth'), ('auth.registration.auto_approve', '1', 'bool', 'auth'), ('i18n.locale', 'en', 'string', 'i18n')");
$database = null;
$listener = stream_socket_server('tcp://127.0.0.1:0', $errorNumber, $errorMessage);
if (!is_resource($listener)) {
    throw new RuntimeException('Cannot select a local HTTP test port: ' . $errorMessage);
}
$address = stream_socket_get_name($listener, false);
fclose($listener);
$environment = getenv();
$environment = is_array($environment) ? $environment : [];
$pipes = [];
$server = proc_open(
    [PHP_BINARY, '-S', $address, $root . '/tests/http/fixtures/api-contract-router.php'],
    [0 => ['pipe', 'r'], 1 => ['file', $temporary . '/server.log', 'a'], 2 => ['file', $temporary . '/server.log', 'a']],
    $pipes,
    $root,
    [...$environment, 'TINYCAT_API_TEST_DATABASE' => $databasePath, 'TINYCAT_API_FOUNDATION_TEST' => '1']
);
$checks = 0;
$assert = static function (bool $condition, string $message) use (&$checks): void {
    $checks++;
    if (!$condition) {
        throw new RuntimeException($message . ' Last response: ' . json_encode($GLOBALS['api_contract_last_response'] ?? null) . ' ' . ($GLOBALS['api_contract_server_error'] ?? ''));
    }
};
$request = static function (string $method, string $path, array|string|null $data = null, string $role = '', array $extra = []) use ($address, $assert, $temporary): array {
    $headers = ['Accept' => 'text/html', 'Content-Type' => 'application/json'];
    if ($role !== '') {
        $headers['X-Test-Role'] = $role;
    }
    foreach ($extra as $name => $value) {
        $headers[$name] = $value;
    }
    $context = stream_context_create(['http' => [
        'method' => $method,
        'header' => implode("\r\n", array_map(static fn (string $name, string $value): string => $name . ': ' . $value, array_keys($headers), array_values($headers))),
        'content' => is_string($data) ? $data : ($data === null ? '' : json_encode($data, JSON_THROW_ON_ERROR)),
        'ignore_errors' => true,
        'follow_location' => 0,
        'timeout' => 10,
    ]]);
    $body = file_get_contents('http://' . $address . $path, false, $context);
    $headers = http_get_last_response_headers() ?? [];
    $payload = json_decode((string) $body, true);
    $GLOBALS['api_contract_last_response'] = $payload;
    $assert(is_array($payload), "{$method} {$path} must return JSON even with an HTML Accept header: " . substr((string) $body, 0, 300));
    preg_match('/\s(\d{3})\s/', (string) ($headers[0] ?? ''), $status);
    $httpStatus = (int) ($status[1] ?? 0);
    $GLOBALS['api_contract_server_error'] = $httpStatus >= 500 ? substr((string) file_get_contents($temporary . '/server.log'), -1500) : '';
    $assert(($payload['status'] ?? null) === $httpStatus, "{$method} {$path} envelope status must equal HTTP status.");
    $assert(isset($payload['ok']) && array_key_exists('data', $payload) && array_key_exists('message', $payload) && array_key_exists('meta', $payload), 'Every response must use the shared envelope.');
    $assert(is_string($payload['code'] ?? null) && preg_match('/^[a-z][a-z0-9_]*$/D', $payload['code']) === 1 && is_array($payload['params'] ?? null), 'Every outcome exposes a stable domain code and parameter object.');
    foreach ($payload['error']['details']['errors'] ?? [] as $field => $issues) {
        foreach ($issues as $issue) {
            $assert(is_string($issue['code'] ?? null) && is_array($issue['params'] ?? null) && is_string($issue['message'] ?? null) && $issue['params']['field'] === $field, 'Field errors use code, params and readable fallback.');
        }
    }
    $assert(count(array_filter($headers, static fn (string $header): bool => str_starts_with(strtolower($header), 'content-type: application/json'))) === 1, 'API responses must declare JSON.');
    return [$httpStatus, $payload, $headers];
};

try {
    if (!is_resource($server)) {
        throw new RuntimeException('Cannot start the isolated HTTP API test server.');
    }
    for ($attempt = 0; $attempt < 100; $attempt++) {
        $connection = @stream_socket_client('tcp://' . $address, $errorNumber, $errorMessage, 0.1);
        if (is_resource($connection)) {
            fclose($connection);
            break;
        }
        usleep(50_000);
    }

    foreach (['/api', '/api/missing', '/api/admin/missing', '/api/status/unsupported', '/api/social/bots/sources/accounts-api'] as $path) {
        [$status, $payload] = $request('POST', $path);
        $assert($status === 404 && $payload['code'] === 'not_found', 'Unknown API endpoints must return the same 404.');
    }
    foreach (['/api/users', '/api/social/bots/accounts', '/api/social/bots/sources'] as $path) {
        [$status, $payload, $headers] = $request('PUT', $path);
        $assert($status === 405 && $payload['code'] === 'method_not_allowed', 'Unsupported methods must be rejected before handlers.');
        $assert(count(array_filter($headers, static fn (string $header): bool => str_starts_with($header, 'Allow: GET, HEAD, POST'))) === 1, '405 responses must include explicit allowed methods.');
    }
    foreach (['/api/users', '/api/social/bots/sources', '/api/notifications', '/api/social/statuses'] as $path) {
        [$status, $payload] = $request($path === '/api/social/statuses' ? 'POST' : 'GET', $path);
        $assert($status === 401 && $payload['code'] === 'unauthenticated', 'Protected API routes must share the authentication error.');
    }
    [$status] = $request('GET', '/api/social/bots/sources', null, 'user');
    $assert($status === 403, 'A regular user cannot access bot administration.');
    foreach (['/api/users', '/api/social/bots/sources', '/api/social/bots/accounts', '/api/scheduler/tokens', '/api/scheduler/tasks/feeds/runs', '/api/site/asset-builds'] as $path) {
        [$status, $payload] = $request('POST', $path, [], 'admin');
        $assert($status === 403 && $payload['code'] === 'csrf_token_mismatch', 'All API mutations must use the shared CSRF guard.');
    }

    $csrf = ['X-CSRF-Token' => str_repeat('a', 64)];
    [$status] = $request('POST', '/api/site/asset-builds');
    $assert($status === 401, 'Anonymous requests cannot rebuild assets.');
    [$status] = $request('POST', '/api/site/asset-builds', [], 'user', $csrf);
    $assert($status === 403, 'Only administrators can rebuild assets.');
    [$status] = $request('GET', '/api/scheduler/tasks', null, 'user');
    $assert($status === 403, 'Only administrators may inspect cron history.');
    [$status] = $request('GET', '/api/scheduler/tasks');
    $assert($status === 401, 'Anonymous users cannot inspect cron history.');
    [$status, $payload] = $request('GET', '/api/scheduler/tasks', null, 'admin');
    $assert($status === 200 && count($payload['data']['items']) === 3 && $payload['data']['runs'] === [], 'Cron list exposes the registered task definitions and an empty initial history.');
    $assert(isset($payload['meta']['pagination']) && !array_key_exists('pagination', $payload['data']) && !array_key_exists('per_page', $payload['data']['filters']), 'Cron GET pagination follows the shared metadata contract.');
    $schedulerDatabase = \tinycat_test_database($databasePath);
    $schedulerDatabase->prepare('INSERT INTO settings (setting_key, setting_value, setting_type, setting_group) VALUES (?, ?, ?, ?)')->execute(['bots.cleanup_last_run', (string) time(), 'int', 'bots']);
    $schedulerDatabase = null;
    [$status, $payload] = $request('POST', '/api/scheduler/tasks/feeds/runs?per_page=50', [], 'admin', $csrf);
    $assert($status === 201 && $payload['data']['execution']['ok'] && $payload['data']['runs'][0]['status'] === 'not_due', 'An authorized run-now request executes and returns its durable history.');
    $assert($payload['code'] === 'scheduler_run_finished' && $payload['meta']['pagination']['per_page'] === 50 && !array_key_exists('pagination', $payload['data']), 'Cron POST uses the same pagination metadata and a stable action code.');
    $assert($payload['data']['runs'][0]['mode'] === 'admin' && !str_contains(json_encode($payload), 'Bearer '), 'Manual runs identify their origin without exposing cron credentials.');
    $schedulerRunId = $payload['data']['runs'][0]['id'];
    [$status, $detail] = $request('GET', '/api/scheduler/runs/' . $schedulerRunId, null, 'admin');
    $assert($status === 200 && $detail['data']['item']['id'] === $schedulerRunId && $detail['data']['item']['actor']['username'] === 'admin', 'Run detail exposes persisted times, parameters and initiator to administrators.');
    [$status] = $request('GET', '/api/scheduler/runs/' . $schedulerRunId, null, 'user');
    $assert($status === 403, 'Run details require administrator access.');
    [$status] = $request('GET', '/api/scheduler/runs/999999', null, 'admin');
    $assert($status === 404, 'A missing run returns a standard not-found response.');
    $schedulerDatabase = \tinycat_test_database($databasePath);
    $schedulerDatabase->exec("DELETE FROM settings WHERE setting_key = 'bots.cleanup_last_run'");
    $schedulerDatabase = null;
    [$status, $busy] = $request('POST', '/api/scheduler/tasks/feeds/runs?per_page=50', [], 'admin', $csrf + ['X-Test-Scheduler-Lock' => '0']);
    $assert($status === 201 && $busy['code'] === 'scheduler_already_running' && $busy['data']['execution']['skipped'] && $busy['meta']['pagination']['per_page'] === 50, 'Concurrent cron requests use the stable busy code and shared pagination contract.');
    $schedulerDatabase = \tinycat_test_database($databasePath);
    $schedulerDatabase->exec("CREATE TRIGGER scheduler_fixture_failure BEFORE INSERT ON scheduler_runs FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fixture history unavailable'; END");
    $schedulerDatabase = null;
    [$status, $failed] = $request('POST', '/api/scheduler/tasks/feeds/runs?per_page=50', [], 'admin', $csrf);
    $assert($failed['code'] === 'scheduler_run_failed' && !$failed['data']['execution']['ok'] && $failed['meta']['type'] === 'danger' && $failed['meta']['pagination']['per_page'] === 50, 'Failed cron executions have a stable failure code while returning the refreshed list.');
    $schedulerDatabase = \tinycat_test_database($databasePath);
    $schedulerDatabase->exec('DROP TRIGGER scheduler_fixture_failure');
    $schedulerDatabase = null;
    [$status] = $request('POST', '/api/scheduler/tasks/unknown/runs', [], 'admin', $csrf);
    $assert($status === 404, 'Unknown cron tasks cannot execute arbitrary jobs.');

    $settingsDatabase = \tinycat_test_database($databasePath);
    [$status] = $request('GET', '/api/settings/editor');
    $assert($status === 401, 'Settings resources require authentication.');
    [$status] = $request('PATCH', '/api/settings', ['settings' => ['site.name' => 'Forbidden']], 'user', $csrf);
    $assert($status === 403, 'Settings writes require administrator authorization.');
    [$status] = $request('PATCH', '/api/settings', ['settings' => ['site.name' => 'Forbidden']], 'admin');
    $assert($status === 403, 'Settings writes require CSRF.');
    [$status, $payload] = $request('PATCH', '/api/settings', ['settings' => ['site.name' => 'Original fixture', 'site.home_title' => 'Original title']], 'admin', $csrf);
    $assert($status === 200 && isset($payload['data']['sections']), 'Settings return their canonical editor resource after save.');
    [$status, $payload] = $request('PATCH', '/api/settings', ['settings' => ['site.name' => 'Partial write', 'app.url' => 'invalid url']], 'admin', $csrf);
    $assert($status === 422 && isset($payload['error']['details']['errors']['settings[app.url]']), 'Settings validation identifies the failed control.');
    $assert($settingsDatabase->query("SELECT setting_value FROM settings WHERE setting_key = 'site.name'")->fetchColumn() === 'Original fixture', 'A late validation failure cannot persist earlier settings.');
    [$status, $payload] = $request('PATCH', '/api/settings', ['settings' => ['site.name' => '  Canonical name  ']], 'admin', $csrf);
    $assert($status === 200 && $settingsDatabase->query("SELECT setting_value FROM settings WHERE setting_key = 'site.name'")->fetchColumn() === 'Canonical name', 'A partial settings write normalizes its submitted value.');
    $assert($settingsDatabase->query("SELECT setting_value FROM settings WHERE setting_key = 'site.home_title'")->fetchColumn() === 'Original title', 'Unsubmitted settings remain unchanged.');
    $settingsDatabase->exec("CREATE TRIGGER reject_settings BEFORE UPDATE ON settings FOR EACH ROW BEGIN IF NEW.setting_key = 'site.home_title' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Fixture settings failure'; END IF; END");
    [$status] = $request('PATCH', '/api/settings', ['settings' => ['site.name' => 'Rolled back', 'site.home_title' => 'Reject']], 'admin', $csrf);
    $assert($status === 500 && $settingsDatabase->query("SELECT setting_value FROM settings WHERE setting_key = 'site.name'")->fetchColumn() === 'Canonical name', 'Database failure rolls back the complete settings batch.');
    $settingsDatabase->exec('DROP TRIGGER reject_settings');

    [$status] = $request('PATCH', '/api/settings', ['settings' => ['email.smtp' => ['host' => 'smtp.fixture.test', 'password' => 'fixture-only-credential', 'port' => 587]]], 'admin', $csrf);
    $assert($status === 200, 'SMTP uses generic nested-field validation.');
    [$status, $payload] = $request('PATCH', '/api/settings', ['settings' => ['email.smtp' => ['host' => 'next.fixture.test', 'password' => '']]], 'admin', $csrf);
    $smtp = json_decode($settingsDatabase->query("SELECT setting_value FROM settings WHERE setting_key = 'email.smtp'")->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
    $assert($status === 200 && $smtp['host'] === 'next.fixture.test' && $smtp['password'] === 'fixture-only-credential' && $smtp['port'] === 587, 'Partial nested saves retain omitted values and a blank password.');
    $assert(!str_contains(json_encode($payload), 'fixture-only-credential') && (int) $settingsDatabase->query("SELECT autoload FROM settings WHERE setting_key = 'email.smtp'")->fetchColumn() === 0, 'Private groups stay out of editor responses and shared autoload storage.');
    [$status] = $request('PATCH', '/api/settings', ['settings' => ['email.smtp' => ['unknown' => 'x']]], 'admin', $csrf);
    $assert($status === 422, 'Nested settings reject unknown children.');
    [$status] = $request('PATCH', '/api/settings', ['settings' => ['site.logo_url' => ['invalid']]], 'admin', $csrf);
    $assert($status === 422, 'Image values reject malformed input before file preparation.');
    [$status, $payload] = $request('PATCH', '/api/settings', ['settings' => ['site.name' => 'Committed despite effect failure']], 'admin', $csrf + ['X-Test-Settings-Commit-Failure' => '1']);
    $assert($status === 503 && $payload['code'] === 'settings_post_commit_failed' && $payload['error']['details']['committed'] === true, 'A failed deferred effect reports the committed state instead of claiming full success.');
    $assert($settingsDatabase->query("SELECT setting_value FROM settings WHERE setting_key = 'site.name'")->fetchColumn() === 'Committed despite effect failure' && !str_contains(json_encode($payload), 'PRIVATE_SETTINGS_EFFECT_FAILURE'), 'Post-commit failure preserves committed values without exposing internal diagnostics.');

    $settingsDatabase->exec("DELETE FROM settings WHERE setting_key = 'email.smtp'");
    $settingsDatabase = null;

    [$status, $payload] = $request('GET', '/api/foundation/items/7');
    $assert($status === 200 && $payload['data']['id'] === 7 && $payload['data']['value'] === '<b>literal user text</b>' && $payload['message'] === 'Loaded.' && $payload['meta']['source'] === 'module', 'Module APIs receive named parameters and return pure data, messages and metadata.');
    [$status, $payload] = $request('POST', '/api/foundation/items', ['value' => 'new'], 'admin', $csrf);
    $assert($status === 201 && $payload['data']['value'] === 'new', 'Module API writes share authentication, CSRF and request parsing.');
    foreach (['/api/foundation/bad-resource', '/api/foundation/bad-error', '/api/foundation/bad-ui'] as $path) {
        [$status, $payload] = $request('GET', $path);
        $assert($status === 500 && !str_contains(json_encode($payload), 'fragment'), 'Module APIs reject HTML resources and HTML error details.');
    }
    [$status] = $request('GET', '/api/foundation/private');
    $assert($status === 401, 'Module API enforces session access.');
    [$status] = $request('GET', '/api/foundation/private', null, 'user');
    $assert($status === 403, 'Module API enforces administrator access.');
    [$status, $payload] = $request('POST', '/api/foundation/validation', [], '', $csrf);
    $assert($status === 422 && isset($payload['error']['details']['errors']['name']) && array_is_list($payload['error']['details']['errors']['name']) && !array_key_exists('errors', $payload), 'Module API has one validation-error representation with canonical issue lists and without legacy aliases.');
    foreach ([['status' => ['published'], 'count' => 1], ['status' => 'published', 'count' => true], ['status' => 'published', 'count' => 1.5]] as $invalidInput) {
        [$status, $payload] = $request('POST', '/api/foundation/validated-input', $invalidInput, '', $csrf);
        $field = is_array($invalidInput['status']) ? 'status' : 'count';
        $assert($status === 422 && $payload['code'] === 'validation_error' && isset($payload['error']['details']['errors'][$field]), 'Malformed field types stay inside the common 422 envelope without PHP warnings.');
    }
    [$status, $payload] = $request('POST', '/api/foundation/validated-input', ['status' => 'published', 'count' => '0'], '', $csrf);
    $assert($status === 201 && $payload['data']['count'] === '0', 'Valid form-style numbers remain unchanged in validated resources.');
    [$status, $payload] = $request('POST', '/api/foundation/invalid-validation-definition', [], '', $csrf);
    $assert($status === 500 && $payload['code'] === 'server_error' && $payload['message'] === 'Server error.', 'A broken module validation definition is a server contract violation, including for an absent optional field.');
    [$status, $payload] = $request('POST', '/api/social/bots/sources', ['_method' => []], 'admin', $csrf);
    $assert($status === 400, 'Malformed method overrides must not produce PHP diagnostics.');
    [$status, $payload] = $request('POST', '/api/social/bots/sources', ['_csrf' => []], 'admin');
    $assert($status === 403, 'Malformed CSRF tokens must not produce PHP diagnostics.');
    foreach (['0', '-1', 'invalid'] as $invalidId) {
        [$status] = $request('DELETE', '/api/social/bots/accounts/' . $invalidId, ['id' => 1], 'admin', $csrf);
        $assert($status === 404, 'Invalid path IDs cannot fall back to a body ID.');
    }
    [$status, $payload] = $request('POST', '/api/social/profiles/1/followers/me', [], 'user', $csrf);
    $assert($status === 405, 'Follow state must use PUT or DELETE, never an action toggle.');
    [$status, $payload] = $request('POST', '/api/social/bots/sources', '{invalid', 'admin', $csrf);
    $assert($status === 400 && $payload['code'] === 'bad_request', 'Malformed JSON must use the same error envelope.');
    [$status, $payload] = $request('GET', '/api/foundation/database-error', null, 'admin');
    $assert($status === 500 && $payload['message'] === 'Server error.' && !str_contains(json_encode($payload), 'SQL'), 'Unexpected database failures must remain JSON without leaking internals.');
    [$status, $payload] = $request('POST', '/api/social/bots/accounts', ['username' => 'Žaneta.Novák', 'status' => 'active'], 'admin', $csrf);
    $assert($status === 201 && $payload['data']['item']['username'] === 'Žaneta.Novák', 'Bot account creation must preserve Unicode and case and return 201.');
    $assert(is_string($payload['message']) && !isset($payload['data']['message']), 'Success messages must be exposed consistently.');

    $editableBotId = $payload['data']['item']['id'];
    [$status, $botManagement] = $request('GET', '/api/social/bots/accounts/' . $editableBotId, null, 'admin');
    $assert($status === 200 && $botManagement['data']['item']['id'] === $editableBotId && isset($botManagement['data']['item']['active_source_count'], $botManagement['data']['item']['run_count']) && !isset($botManagement['data']['runs'], $botManagement['data']['sources'], $botManagement['data']['profile_url']), 'Bot management loads counts without legacy history, source snapshots or a public profile link.');
    [$status] = $request('GET', '/api/social/bots/accounts/' . $editableBotId, null, 'user');
    $assert($status === 403, 'Bot edit resources remain restricted to administrators.');
    [$status] = $request('GET', '/api/social/bots/accounts/2', null, 'admin');
    $assert($status === 404, 'Bot management cannot load a regular user account.');
    [$status] = $request('GET', '/api/social/bots/accounts/' . $editableBotId . '/management', null, 'admin');
    $assert($status === 404, 'The duplicate bot editor resource is retired.');
    [$status] = $request('PATCH', '/api/social/bots/accounts/' . $editableBotId, ['status' => 'active', 'bio' => 'Updated in list'], 'admin');
    $assert($status === 403, 'Bot modal writes retain shared CSRF protection.');
    [$status, $botSaved] = $request('PATCH', '/api/social/bots/accounts/' . $editableBotId . '?per_page=50', ['status' => 'active', 'bio' => 'Updated in list'], 'admin', $csrf);
    $assert($status === 200 && $botSaved['code'] === 'bot_saved' && $botSaved['data']['item']['bio'] === 'Updated in list' && $botSaved['meta']['pagination']['per_page'] === 50, 'Saving the bot modal returns updated list data and preserves the page-size contract.');

    [$status] = $request('PUT', '/api/users/2/activation', ['enabled' => false], 'user', $csrf);
    $assert($status === 403, 'Account activation requires an administrator.');
    [$status] = $request('PUT', '/api/users/2/activation', ['enabled' => false], 'admin');
    $assert($status === 403, 'Account activation retains CSRF protection.');
    [$status] = $request('PUT', '/api/users/1/activation', ['enabled' => false], 'admin', $csrf);
    $assert($status === 409, 'The protected administrator cannot be deactivated.');
    [$status] = $request('PUT', '/api/users/2/activation', ['enabled' => 'invalid'], 'admin', $csrf);
    $assert($status === 422, 'Activation rejects non-boolean state.');
    [$status, $deactivated] = $request('PUT', '/api/users/2/activation', ['enabled' => false], 'admin', $csrf);
    $assert($status === 200 && $deactivated['data']['item']['status'] === 'ban', 'The explicit row action deactivates an ordinary account.');
    $assert($deactivated['code'] === 'record_deactivated' && $deactivated['message'] !== '' && !isset($deactivated['data']['message']), 'Deactivation returns a success notice in the shared flash envelope.');
    [$status, $editedInactive] = $request('PATCH', '/api/users/2', ['scope' => 'administration', 'role' => 'user'], 'admin', $csrf);
    $assert($status === 200 && $editedInactive['data']['item']['status'] === 'ban', 'User editing preserves activation when the status field is omitted.');
    [$status, $activated] = $request('PUT', '/api/users/2/activation', ['enabled' => true], 'admin', $csrf);
    $assert($status === 200 && $activated['data']['item']['status'] === 'active', 'The same action reactivates an account.');
    $assert($activated['code'] === 'record_activated' && $activated['message'] !== '', 'Activation returns its own success notice.');
    [$status] = $request('PUT', '/api/social/bots/accounts/' . $editableBotId . '/activation', ['enabled' => false], 'admin', $csrf);
    $assert($status === 200, 'Bot accounts use the same explicit activation contract.');
    [$status, $inactiveSaved] = $request('PATCH', '/api/social/bots/accounts/' . $editableBotId, ['bio' => 'Still inactive'], 'admin', $csrf);
    $assert($status === 200 && $inactiveSaved['data']['item']['status'] === 'ban', 'Editing a biography does not change activation.');
    [$status, $activatedBot] = $request('PUT', '/api/social/bots/accounts/' . $editableBotId . '/activation', ['enabled' => true], 'admin', $csrf);
    $assert($status === 200 && $activatedBot['data']['item']['bio'] === 'Still inactive', 'Activation preserves the bot biography.');
    $assert($activatedBot['code'] === 'record_activated' && $activatedBot['params']['entity'] === '@' . $activatedBot['data']['item']['username'] && str_contains($activatedBot['message'], $activatedBot['params']['entity']), 'Bot activation names the concrete account through the shared entity parameter.');
    foreach (['/api/users/2/activation', '/api/social/bots/accounts/' . $editableBotId . '/activation'] as $activationEndpoint) {
        foreach ([['true', 'active'], ['on', 'active'], ['yes', 'active'], ['false', 'ban'], ['off', 'ban'], ['no', 'ban'], [true, 'active']] as [$enabled, $expectedState]) {
            [$status, $activation] = $request('PUT', $activationEndpoint, ['enabled' => $enabled], 'admin', $csrf);
            $assert($status === 200 && $activation['data']['item']['status'] === $expectedState, 'Account activation honors every accepted boolean spelling for ' . $activationEndpoint);
        }
    }

    [$status, $sourceDefaults] = $request('GET', '/api/social/bots/sources/management?bot=3', null, 'admin');
    $assert($status === 200 && $sourceDefaults['data']['item']['bot_user_id'] === 3 && $sourceDefaults['data']['item']['enabled'] && $sourceDefaults['data']['item']['post_template'] !== '', 'Source creation loads defaults for the same sectioned editor as existing sources.');
    [$status] = $request('GET', '/api/social/bots/sources/management', null, 'user');
    $assert($status === 403, 'Source creation options remain administrator-only.');
    $source = ['bot_user_id' => 3, 'name' => 'Contract feed', 'feed_url' => 'https://93.184.216.34/feed', 'interval_minutes' => 60, 'post_template' => '{{title}}', 'enabled' => '1'];
    $assert($sourceDefaults['data']['constraints']['name']['max_bytes'] === 120 && $sourceDefaults['data']['constraints']['post_template']['max_bytes'] === 2000, 'Social source editors publish their actual byte limits.');
    foreach (['name' => str_repeat("\u{11B}", 61), 'post_template' => str_repeat("\u{11B}", 1001)] as $field => $value) {
        [$status, $overflow] = $request('POST', '/api/social/bots/sources', array_replace($source, [$field => $value]), 'admin', $csrf);
        $assert($status === 422 && $overflow['error']['details']['errors'][$field][0]['code'] === 'validation_max_bytes', 'Direct Social source input cannot bypass the byte limits advertised to the editor.');
    }
    [$status, $payload] = $request('POST', '/api/social/bots/sources', $source, 'admin', $csrf);
    $assert($status === 201 && $payload['data']['item']['name'] === 'Contract feed', 'Bot source creation must return the same 201 contract.');
    $sourceId = $payload['data']['id'];
    $assert(!isset($payload['data']['item']['source_type']) && !isset($payload['data']['source_types']), 'Sources expose one unified resource without a type selector.');
    $assert($payload['data']['item']['publication_interval_minutes'] === 30, 'Older API clients receive the default 30-minute publication interval.');
    [$status, $publicationSaved] = $request('PATCH', '/api/social/bots/sources/' . $sourceId, $source + ['publication_interval_minutes' => 45], 'admin', $csrf);
    $assert($status === 200 && $publicationSaved['data']['item']['publication_interval_minutes'] === 45 && $publicationSaved['data']['item']['interval_minutes'] === 60, 'Publication spacing is independent of the RSS check interval.');
    [$status, $publicationPreserved] = $request('PATCH', '/api/social/bots/sources/' . $sourceId, $source, 'admin', $csrf);
    $assert($status === 200 && $publicationPreserved['data']['item']['publication_interval_minutes'] === 45, 'Legacy updates do not reset a configured publication interval.');
    [$status, $invalidInterval] = $request('PATCH', '/api/social/bots/sources/' . $sourceId, $source + ['publication_interval_minutes' => 0], 'admin', $csrf);
    $assert($status === 422 && isset($invalidInterval['error']['details']['errors']['publication_interval_minutes']), 'Invalid publication intervals return field validation errors.');

    $sourceDatabase = \tinycat_test_database($databasePath);
    $previewDocument = json_encode(['version' => 'https://jsonfeed.org/version/1.1', 'title' => 'Preview feed', 'items' => [['id' => 'preview-only', 'title' => 'Preview post', 'content_text' => 'Preview text', 'url' => '/entry', 'image' => 'https://93.184.216.34/preview-image.png']]]);
    $previewInput = ['document' => $previewDocument, 'feed_url' => 'https://93.184.216.34/feed', 'post_template' => '{{title}} {{image}}'];
    [$status] = $request('POST', '/api/social/bots/sources/previews', $previewInput, 'user', $csrf);
    $assert($status === 403, 'Source previews require administrator privileges.');
    [$status] = $request('POST', '/api/social/bots/sources/previews', $previewInput, 'admin');
    $assert($status === 403, 'Source previews retain CSRF protection.');
    $beforePreview = $sourceDatabase->query('SELECT COUNT(*) FROM social_posts')->fetchColumn();
    [$status, $previewResource] = $request('POST', '/api/social/bots/sources/previews', $previewInput, 'admin', $csrf);
    $assert($status === 201 && $previewResource['data']['format'] === 'json_feed_1_1' && $previewResource['data']['items'][0]['body'] === 'Preview post', 'Preview uses the selected template and returns plain JSON resources.');
    $assert($previewResource['data']['items'][0]['url'] === 'https://93.184.216.34/entry', 'Provided feed documents use the same base URL resolution as downloaded feeds.');
    $assert($previewResource['data']['items'][0]['image_url'] === 'https://93.184.216.34/preview-image.png', 'Image previews return the remote source rather than downloading a persistent link image.');
    $assert($sourceDatabase->query('SELECT COUNT(*) FROM social_posts')->fetchColumn() === $beforePreview && (int) $sourceDatabase->query("SELECT COUNT(*) FROM bot_feed_history WHERE item_hash = '" . hash('sha256', 'preview-only') . "'")->fetchColumn() === 0, 'Preview never creates posts or claims import history.');
    [$status, $privatePreview] = $request('POST', '/api/social/bots/sources/previews', ['feed_url' => 'http://127.0.0.1/private'], 'admin', $csrf);
    $assert($status === 422 && isset($privatePreview['error']['details']['errors']['feed_url']), 'Unsafe preview URLs use the standard validation envelope.');
    [$status] = $request('POST', '/api/social/bots/sources/previews', ['document' => '<opml><body><outline xmlUrl="https://93.184.216.34/feed"/></body></opml>'], 'admin', $csrf);
    $assert($status === 422, 'Subscription lists are not supported feed documents.');
    [$status] = $request('POST', '/api/social/bots/sources/imports', [], 'admin', $csrf);
    $assert($status === 404, 'No bulk subscription import endpoint is exposed.');
    [$status] = $request('POST', '/api/social/bots/sources/' . $sourceId . '/runs', [], 'user', $csrf);
    $assert($status === 403, 'Manual source imports require administrator privileges.');
    [$status] = $request('POST', '/api/social/bots/sources/' . $sourceId . '/runs', [], 'admin');
    $assert($status === 403, 'Manual source imports require CSRF protection.');
    [$status, $busy] = $request('POST', '/api/social/bots/sources/' . $sourceId . '/runs', [], 'admin', $csrf + ['X-Test-Scheduler-Lock' => '0']);
    $assert($status === 409 && $busy['code'] === 'scheduler_already_running', 'Manual source imports share the feeds scheduler lock.');
    $sourceDatabase->prepare('UPDATE bot_sources SET feed_url = ? WHERE id = ?')->execute(['http://127.0.0.1/blocked-feed', $sourceId]);
    [$status, $manual] = $request('POST', '/api/social/bots/sources/' . $sourceId . '/runs', [], 'admin', $csrf);
    $assert($status === 201 && $manual['code'] === 'bot_run_failed' && $manual['meta']['type'] === 'danger', 'Failed manual imports refresh the list with a stable failure code and danger notice.');
    $manualParent = $sourceDatabase->query("SELECT * FROM scheduler_runs WHERE task = 'feeds' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $assert($manualParent['mode'] === 'admin' && (int) $manualParent['actor_id'] === 1 && json_decode($manualParent['options_json'], true)['source_id'] === $sourceId, 'Manual imports persist their initiator and selected source.');
    $assert(json_decode($manualParent['options_json'], true)['bot_limit'] === 1, 'Manual imports persist the effective one-source limit.');
    $assert(array_keys($manual['data']['execution']) === array_keys($failed['data']['execution']) && $manual['data']['execution']['count'] === 1 && $manual['data']['execution']['changed'] === 0, 'Manual imports and scheduler failures expose the same normalized execution shape.');
    [$status, $manualDetail] = $request('GET', '/api/scheduler/runs/' . $manualParent['id'], null, 'admin');
    $assert($manualDetail['data']['item']['summary'] === $manual['data']['execution']['summary']
        && !isset(json_decode($manualParent['summary_json'], true)['count']), 'Stored counters and owner details reconstruct the execution without duplicate JSON counters.');
    $assert($status === 200 && count($manualDetail['data']['item']['details']) >= 1 && !array_key_exists('sources', $manualDetail['data']['item']) && !isset($manualDetail['data']['item']['summary']['sources']) && count($manualDetail['data']['item']['details']) >= 2, 'Manual source diagnostics are available through the standard scheduler detail endpoint.');
    $sourceDatabase->prepare('UPDATE bot_sources SET feed_url = ? WHERE id = ?')->execute([$source['feed_url'], $sourceId]);

    $sourceDatabase = null;
    [$status, $payload] = $request('PATCH', '/api/social/bots/sources/' . $sourceId, ['enabled' => false], 'admin', $csrf);
    $assert($status === 200 && !$payload['data']['item']['enabled'], 'Named action parameters must dispatch through the same API middleware.');
    $assert($payload['code'] === 'record_deactivated' && $payload['params']['entity'] === $payload['data']['item']['name'] && str_contains($payload['message'], $payload['params']['entity']), 'Source deactivation identifies the source in the flash notice.');
    $sourceEditWithoutActivation = $source;
    unset($sourceEditWithoutActivation['enabled']);
    [$status, $pausedSourceEdited] = $request('PATCH', '/api/social/bots/sources/' . $sourceId, $sourceEditWithoutActivation, 'admin', $csrf);
    $assert($status === 200 && !$pausedSourceEdited['data']['item']['enabled'], 'Editing a source without an activation field preserves its paused state.');
    [$status, $payload] = $request('POST', '/api/social/bots/sources', $source, 'admin', $csrf);
    $assert($status === 422 && isset($payload['error']['details']['errors']['feed_url']), 'Duplicate source validation must use the shared validation envelope.');

    [$status, $payload] = $request('GET', '/api/social/bots/sources?view=html', null, 'admin');
    $assert($status === 200 && isset($payload['data']['items']) && !isset($payload['data']['html']), 'Legacy presentation requests still receive only JSON data.');
    [$status, $payload] = $request('GET', '/api/users?view=html', null, 'admin');
    $assert($status === 200 && isset($payload['data']['items'], $payload['meta']['pagination']) && !isset($payload['data']['html']), 'User administration must return only resources and canonical pagination even when HTML is requested.');
    [$status, $payload] = $request('POST', '/api/social/bots/sources/' . $sourceId, $source + ['_method' => 'PATCH', 'id' => 1], 'admin', $csrf);
    $assert($status === 200 && $payload['data']['id'] === $sourceId, 'POST method overrides must use the same registered PATCH route.');
    [$status] = $request('DELETE', '/api/social/bots/sources/' . $sourceId, ['id' => 1], 'admin', $csrf);
    $assert($status === 200, 'Source deletion must use the shared response contract.');
    [$plainStatus, $plainResource] = $request('GET', '/api/foundation/plain-resource');
    $assert($plainStatus === 200 && $plainResource['code'] === 'ok' && $plainResource['data']['message'] === 'Domain message' && $plainResource['data']['code'] === 'Domain code' && $plainResource['data']['pagination']['page'] === 1, 'Plain API resources preserve domain fields instead of inferring transport metadata.');

    require __DIR__ . '/cases/bot-post-cases.php';
    require __DIR__ . '/cases/bot-run-cases.php';
    require __DIR__ . '/cases/email-check-cases.php';
    require __DIR__ . '/cases/export-contract-cases.php';
    require __DIR__ . '/cases/embed-contract-cases.php';
    require __DIR__ . '/cases/locale-contract-cases.php';
    require __DIR__ . '/cases/public-page-cases.php';
    require __DIR__ . '/cases/domain-contract-cases.php';
    require __DIR__ . '/cases/module-contract-cases.php';
    require __DIR__ . '/cases/avatar-contract-cases.php';
    require __DIR__ . '/cases/branding-contract-cases.php';
    require __DIR__ . '/cases/public-surface-cases.php';
    require __DIR__ . '/cases/rate-limit-cases.php';
    require __DIR__ . '/cases/request-limit-cases.php';
    require __DIR__ . '/cases/system-api-cases.php';
    require __DIR__ . '/cases/content-link-cases.php';
    require __DIR__ . '/cases/bot-queue-cases.php';
    echo "PASS API HTTP contract ({$checks} checks)\n";
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
    foreach ($pipes as $pipe) {
        if (is_resource($pipe)) {
            fclose($pipe);
        }
    }
    foreach (glob($temporary . '/*') ?: [] as $file) {
        unlink($file);
    }
    rmdir($temporary);
}
