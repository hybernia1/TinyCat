<?php
declare(strict_types=1);

require_once __DIR__ . '/../../support/cache-isolation.php';

define('TINYCAT', true);
require_once __DIR__ . '/../../../App/Core/Runtime/autoload.php'; \TinyCat\Core\Runtime\Application::start();

$config = (array) \TinyCat\Core\Settings\Store::config('database', []);

if (($config['driver'] ?? 'mysql') !== 'mysql') {
    echo "SKIP cron tasks: a local MySQL database is required.\n";
    exit(0);
}

$host = (string) ($config['host'] ?? 'localhost');
$port = isset($config['port']) ? ';port=' . (int) $config['port'] : '';
$charset = (string) ($config['charset'] ?? 'utf8mb4');
$databaseName = 'tinycat_cron_test_' . strtolower(bin2hex(random_bytes(5)));
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

if (preg_match('/^tinycat_cron_test_[a-f0-9]{10}$/', $databaseName) !== 1) {
    throw new RuntimeException('Unsafe temporary database name.');
}

$server = new PDO(
    sprintf('mysql:host=%s%s;charset=%s', $host, $port, $charset),
    (string) ($config['user'] ?? ''),
    (string) ($config['password'] ?? ''),
    $options
);
$created = false;

try {
    try {
        $server->exec('CREATE DATABASE `' . $databaseName . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $created = true;
    } catch (PDOException $exception) {
        echo 'SKIP cron tasks: unable to create an isolated database (' . $exception->getMessage() . ").\n";
        exit(0);
    }

    $database = new PDO(
        sprintf('mysql:host=%s%s;dbname=%s;charset=%s', $host, $port, $databaseName, $charset),
        (string) ($config['user'] ?? ''),
        (string) ($config['password'] ?? ''),
        $options
    );
    \TinyCat\Core\Settings\Store::reset(); \TinyCat\Support\Localization::reset(); \TinyCat\Core\Identity\Authentication::reset(); \TinyCat\Database\Connection::set($database);

    foreach ([
        'CREATE TABLE settings (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            setting_key VARCHAR(120) NOT NULL,
            setting_group VARCHAR(60) NOT NULL DEFAULT \'general\',
            setting_value LONGTEXT NULL,
            setting_type VARCHAR(20) NOT NULL DEFAULT \'string\',
            autoload TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id), UNIQUE KEY settings_key_unique (setting_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
        'CREATE TABLE social_posts (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            body VARCHAR(20) NOT NULL,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
        'CREATE TABLE social_terms (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(120) NOT NULL,
            PRIMARY KEY (id), UNIQUE KEY terms_name_unique (name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
        'CREATE TABLE social_post_tags (
            content_id BIGINT UNSIGNED NOT NULL,
            term_id BIGINT UNSIGNED NOT NULL,
            PRIMARY KEY (content_id, term_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
        'CREATE TABLE social_links (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            normalized_url VARCHAR(255) NOT NULL,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
        'CREATE TABLE social_post_links (
            content_id BIGINT UNSIGNED NOT NULL,
            link_id BIGINT UNSIGNED NOT NULL,
            PRIMARY KEY (content_id, link_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
        'CREATE TABLE social_post_images (
            content_id BIGINT UNSIGNED NOT NULL,
            path VARCHAR(190) NOT NULL,
            width INT UNSIGNED NOT NULL,
            height INT UNSIGNED NOT NULL,
            bytes INT UNSIGNED NOT NULL,
            PRIMARY KEY (content_id),
            UNIQUE KEY content_images_path_unique (path)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
        'CREATE TABLE ip_action_limits (
            ip_address VARCHAR(45) NOT NULL,
            action_name VARCHAR(40) NOT NULL,
            bucket_start DATETIME NOT NULL,
            action_count INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (ip_address, action_name, bucket_start)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
        'CREATE TABLE password_reset_tokens (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
        'CREATE TABLE notifications (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            read_at DATETIME NULL,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
    ] as $statement) {
        $database->exec($statement);
    }

    \TinyCat\Database\Connection::insert('social_posts', ['body' => 'test']);
    $contentId = (int) \TinyCat\Database\Connection::get()->lastInsertId();
    $imageDirectory = \TinyCat\Support\Paths::basePath('uploads/status-images/2099/01');
    $orphanImagePath = '2099/01/' . bin2hex(random_bytes(16)) . '.webp';
    $storedImagePath = '2099/01/' . bin2hex(random_bytes(16)) . '.webp';
    $orphanImageFile = \TinyCat\Support\Paths::basePath('uploads/status-images/' . $orphanImagePath);
    $storedImageFile = \TinyCat\Support\Paths::basePath('uploads/status-images/' . $storedImagePath);

    if (!is_dir($imageDirectory) && !mkdir($imageDirectory, 0775, true) && !is_dir($imageDirectory)) {
        throw new RuntimeException('Could not create the temporary status image directory.');
    }

    file_put_contents($orphanImageFile, 'orphan');
    file_put_contents($storedImageFile, 'stored');
    touch($orphanImageFile, time() - 7200);
    touch($storedImageFile, time() - 7200);
    \TinyCat\Database\Connection::insert('social_post_images', [
        'content_id' => $contentId,
        'path' => $storedImagePath,
        'width' => 1,
        'height' => 1,
        'bytes' => 6,
    ]);
    \TinyCat\Database\Connection::insert('social_terms', ['name' => 'used']);
    $usedTermId = (int) \TinyCat\Database\Connection::get()->lastInsertId();
    \TinyCat\Database\Connection::insert('social_terms', ['name' => 'orphan']);
    \TinyCat\Database\Connection::insert('social_post_tags', ['content_id' => $contentId, 'term_id' => $usedTermId]);
    \TinyCat\Database\Connection::insert('social_links', ['normalized_url' => 'https://used.test/']);
    $usedLinkId = (int) \TinyCat\Database\Connection::get()->lastInsertId();
    \TinyCat\Database\Connection::insert('social_links', ['normalized_url' => 'https://orphan.test/']);
    \TinyCat\Database\Connection::insert('social_post_links', ['content_id' => $contentId, 'link_id' => $usedLinkId]);

    \TinyCat\Database\Connection::insert('ip_action_limits', [
        'ip_address' => '192.0.2.1',
        'action_name' => 'old',
        'bucket_start' => \TinyCat\Support\Dates::dateDb('-2 days'),
        'action_count' => 1,
    ]);
    \TinyCat\Database\Connection::insert('ip_action_limits', [
        'ip_address' => '192.0.2.1',
        'action_name' => 'current',
        'bucket_start' => \TinyCat\Support\Dates::dateDb('-1 hour'),
        'action_count' => 1,
    ]);
    \TinyCat\Database\Connection::insert('password_reset_tokens', ['expires_at' => \TinyCat\Support\Dates::dateDb('-1 hour'), 'used_at' => null]);
    \TinyCat\Database\Connection::insert('password_reset_tokens', ['expires_at' => \TinyCat\Support\Dates::dateDb('+1 day'), 'used_at' => \TinyCat\Support\Dates::dateDb('-1 hour')]);
    \TinyCat\Database\Connection::insert('password_reset_tokens', ['expires_at' => \TinyCat\Support\Dates::dateDb('+1 day'), 'used_at' => null]);
    \TinyCat\Database\Connection::insert('notifications', ['read_at' => \TinyCat\Support\Dates::dateDb('-31 days')]);
    \TinyCat\Database\Connection::insert('notifications', ['read_at' => \TinyCat\Support\Dates::dateDb('-1 day')]);
    \TinyCat\Database\Connection::insert('notifications', ['read_at' => null]);

    $schedulerMigration = require __DIR__ . '/../../../App/Core/Tasks/migrations/fresh-v7.php';
    $schedulerMigration($database);
    foreach (['-15 days', '-1 day'] as $age) {
        \TinyCat\Database\Connection::insert('scheduler_runs', ['task' => 'cleanup', 'mode' => 'cli', 'status' => 'completed', 'started_at' => \TinyCat\Support\Dates::dateDb($age), 'options_json' => '{}']);
    }
    foreach (['-2 days', '-1 hour'] as $age) {
        \TinyCat\Database\Connection::insert('scheduler_runs', ['task' => 'cleanup', 'mode' => 'cli', 'status' => 'not_due', 'started_at' => \TinyCat\Support\Dates::dateDb($age), 'options_json' => '{}']);
    }
    $historyCleanup = \TinyCat\Core\Tasks\Cleanup\Task::runTask('old_scheduler_runs', 500);
    if ($historyCleanup['changed'] !== 2 || (int) \TinyCat\Database\Connection::value('SELECT COUNT(*) FROM scheduler_runs') !== 2) {
        throw new RuntimeException('Scheduler history retention must preserve recent runs.');
    }


    $database->exec('CREATE TABLE bot_sources (id BIGINT PRIMARY KEY, bot_user_id BIGINT, feed_hash VARCHAR(64))');
    $database->exec('CREATE TABLE bot_source_runs (id BIGINT AUTO_INCREMENT PRIMARY KEY, source_id BIGINT, scheduler_run_id BIGINT NULL, status VARCHAR(24), started_at DATETIME, INDEX bot_source_runs_scheduler_index (scheduler_run_id, id))');
    $database->exec('CREATE TABLE bot_feed_history (bot_user_id BIGINT, feed_hash VARCHAR(64), created_at DATETIME)');
    $database->exec("INSERT INTO bot_sources VALUES (1, 1, 'active')");
    for ($index = 0; $index < 55; $index++) {
        \TinyCat\Database\Connection::insert('bot_source_runs', ['source_id' => 1, 'status' => 'current', 'started_at' => \TinyCat\Support\Dates::dateDb()]);
    }
    foreach (['running', 'error', 'interrupted'] as $status) {
        \TinyCat\Database\Connection::insert('bot_source_runs', ['source_id' => 1, 'status' => $status, 'started_at' => \TinyCat\Support\Dates::dateDb('-15 days')]);
    }
    foreach (['active', 'orphan'] as $hash) {
        \TinyCat\Database\Connection::insert('bot_feed_history', ['bot_user_id' => 1, 'feed_hash' => $hash, 'created_at' => \TinyCat\Support\Dates::dateDb('-15 days')]);
    }
    $botCleanup = \TinyCat\Core\Tasks\Cleanup\Task::runTask('bot_history', 500);
    if ($botCleanup['changed'] !== 38 || (int) \TinyCat\Database\Connection::value("SELECT COUNT(*) FROM bot_source_runs WHERE status = 'current'") !== 20
        || (int) \TinyCat\Database\Connection::value("SELECT COUNT(*) FROM bot_source_runs WHERE status = 'running'") !== 1
        || (int) \TinyCat\Database\Connection::value('SELECT COUNT(*) FROM bot_feed_history') !== 1) {
        throw new RuntimeException('Common cleanup must bound bot diagnostics and preserve active imports and duplicate protection.');
    }

    \TinyCat\Database\Connection::insert('bot_source_runs', ['source_id' => 1, 'status' => 'error', 'started_at' => \TinyCat\Support\Dates::dateDb('-15 days')]);
    \TinyCat\Database\Connection::insert('bot_feed_history', ['bot_user_id' => 1, 'feed_hash' => 'forced-orphan', 'created_at' => \TinyCat\Support\Dates::dateDb('-15 days')]);
    $database->exec("CREATE TRIGGER fail_bot_history_cleanup BEFORE DELETE ON bot_feed_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'forced cleanup failure'");
    $partialCleanup = \TinyCat\Core\Tasks\Cleanup\Task::runTask('bot_history', 500);
    $database->exec('DROP TRIGGER fail_bot_history_cleanup');
    if (($partialCleanup['changed'] ?? 0) !== 1 || empty($partialCleanup['error']) || $partialCleanup['done']) {
        throw new RuntimeException('Partial cleanup failures must retain completed changes and report unfinished work.');
    }

    $databaseCleanupTasks = array_values(array_filter(
        \TinyCat\Core\Tasks\Cleanup\Task::taskIds(),
        static fn (string $task): bool => in_array($task, ['orphan_terms', 'orphan_links', 'old_action_limits', 'old_password_reset_tokens', 'old_read_notifications'], true)
    ));
    $result = \TinyCat\Core\Tasks\Cleanup\Task::run(500, true, $databaseCleanupTasks);
    $imageCleanup = \TinyCat\Social\Posts\ImageStorage::files()->cleanupOrphans(500, '2099/01');
    $changed = array_map(
        static fn (array $task): int => (int) ($task['changed'] ?? 0),
        (array) ($result['results'] ?? [])
    );

    if ($changed !== [
        'orphan_terms' => 1,
        'orphan_links' => 1,
        'old_action_limits' => 1,
        'old_password_reset_tokens' => 2,
        'old_read_notifications' => 1,
    ]) {
        throw new RuntimeException('Scheduled database cleanup changed an unexpected number of rows.');
    }

    if ((int) ($imageCleanup['changed'] ?? 0) !== 1 || !empty($imageCleanup['has_more'])) {
        throw new RuntimeException('Scheduled status image cleanup changed an unexpected number of files.');
    }

    if ((int) \TinyCat\Database\Connection::value('SELECT COUNT(*) FROM social_terms') !== 1
        || (int) \TinyCat\Database\Connection::value('SELECT COUNT(*) FROM social_links') !== 1
        || (int) \TinyCat\Database\Connection::value('SELECT COUNT(*) FROM social_post_tags') !== 1
        || (int) \TinyCat\Database\Connection::value('SELECT COUNT(*) FROM social_post_links') !== 1
        || (int) \TinyCat\Database\Connection::value('SELECT COUNT(*) FROM ip_action_limits') !== 1
        || (int) \TinyCat\Database\Connection::value('SELECT COUNT(*) FROM password_reset_tokens') !== 1
        || (int) \TinyCat\Database\Connection::value('SELECT COUNT(*) FROM notifications') !== 2
        || !is_file($storedImageFile)
        || is_file($orphanImageFile)) {
        throw new RuntimeException('Scheduled cleanup did not preserve current rows.');
    }

    $deferred = \TinyCat\Core\Tasks\Cleanup\Task::run(500, false, $databaseCleanupTasks);

    if (empty($deferred['due'])) {
        throw new RuntimeException('Targeted cleanup must not advance the full traversal interval.');
    }

    $second = new PDO(sprintf('mysql:host=%s%s;dbname=%s;charset=%s', $host, $port, $databaseName, $charset), (string) ($config['user'] ?? ''), (string) ($config['password'] ?? ''), $options);
    $expectedLock = 'tinycat_scheduled_' . substr(hash('sha256', 'mysql:' . $databaseName . ':cleanup'), 0, 46);
    $locked = \TinyCat\Core\Tasks\Runner::run('cleanup', static function () use ($second, $database, $expectedLock): array {
        $query = $second->prepare('SELECT IS_USED_LOCK(?)'); $query->execute([$expectedLock]);
        if ($query->fetchColumn() === null) { throw new RuntimeException('Task lock must identify the selected database, not the checkout path.'); }
        \TinyCat\Database\Connection::set($second);
        try {
            $nested = \TinyCat\Core\Tasks\Runner::run('cleanup', static fn (): array => \TinyCat\Core\Tasks\Tasks::result('completed'), []);
            if ($nested['status'] !== 'already_running') { throw new RuntimeException('Independent connections to the same database must share a task lock.'); }
        } finally { \TinyCat\Database\Connection::set($database); }
        return \TinyCat\Core\Tasks\Tasks::result('completed');
    }, [], true);
    if (!$locked['ok']) { throw new RuntimeException($locked['error']); }

    echo "PASS unified scheduled tasks: orphan data cleaned and current rows retained.\n";
} finally {
    foreach ([$orphanImageFile ?? '', $storedImageFile ?? ''] as $file) {
        if ($file !== '' && is_file($file)) {
            unlink($file);
        }
    }

    if (isset($imageDirectory) && is_dir($imageDirectory) && !(new FilesystemIterator($imageDirectory))->valid()) {
        rmdir($imageDirectory);
        $yearDirectory = dirname($imageDirectory);
        if (is_dir($yearDirectory) && !(new FilesystemIterator($yearDirectory))->valid()) {
            rmdir($yearDirectory);
        }
    }

    if ($created && preg_match('/^tinycat_cron_test_[a-f0-9]{10}$/', $databaseName) === 1) {
        $server->exec('DROP DATABASE IF EXISTS `' . $databaseName . '`');
    }
}
