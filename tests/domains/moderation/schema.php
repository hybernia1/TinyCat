<?php
declare(strict_types=1);

require_once __DIR__ . '/../../support/mysql.php';
require_once __DIR__ . '/../../support/cache-isolation.php';
define('TINYCAT', true);
require __DIR__ . '/../../../App/Core/Runtime/autoload.php';

$checks = 0;
$assert = static function (bool $condition, string $message) use (&$checks): void {
    $checks++;
    if (!$condition) { throw new RuntimeException($message); }
};
$database = \tinycat_test_database();
$database->exec('CREATE TABLE users (id INT UNSIGNED PRIMARY KEY)');
$database->exec('INSERT INTO users VALUES (1), (2)');
\TinyCat\Database\ModuleSchemas::synchronize($database, ['tinycat.publishing' => \TinyCat\Social\Module::schemas()['tinycat.publishing']]);
\TinyCat\Database\ModuleSchemas::synchronize($database, ['tinycat.moderation' => \TinyCat\Social\Module::schemas()['tinycat.moderation']]);
$database->exec("INSERT INTO social_posts (id, body, author_id, published_at) VALUES (7, 'Preserved post', 1, '2026-01-01')");
$database->exec("INSERT INTO social_reports (id, content_id, reporter_id, reason, note, status, reviewed_by, action_note) VALUES (9, 7, 2, 'spam', 'Evidence', 'resolved', 1, 'Decision'), (10, 7, 2, 'abuse', 'New evidence', 'open', NULL, NULL)");
$reports = $database->query('SELECT * FROM social_reports ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
\TinyCat\Database\ModuleSchemas::synchronize($database, ['tinycat.publishing' => \TinyCat\Social\Module::schemas()['tinycat.publishing']]);
\TinyCat\Database\ModuleSchemas::synchronize($database, ['tinycat.moderation' => \TinyCat\Social\Module::schemas()['tinycat.moderation']]);
$assert($database->query('SELECT * FROM social_reports ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) === $reports, 'Repeated schema installation preserves every report and decision.');
$assert(!in_array('kind', $database->query('SHOW COLUMNS FROM social_posts')->fetchAll(PDO::FETCH_COLUMN), true), 'Current post storage has no content discriminator.');
$assert($database->query('SELECT status FROM social_posts WHERE id = 7')->fetchColumn() === 'published', 'New posts default to published independently of reports.');
$database->exec('DELETE FROM users WHERE id = 2');
$assert($database->query('SELECT reporter_id FROM social_reports WHERE id = 9')->fetchColumn() === null, 'Removed reporters are detached without losing evidence.');
$assert($database->query('SELECT body FROM social_posts WHERE id = 7')->fetchColumn() === 'Preserved post', "Account removal preserves another author's post.");
$database->exec('DELETE FROM social_posts WHERE id = 7');
$assert((int) $database->query('SELECT COUNT(*) FROM social_reports')->fetchColumn() === 0, 'Deleting a post cascades to its reports.');
echo "PASS current post status and report storage ({$checks} checks)\n";
