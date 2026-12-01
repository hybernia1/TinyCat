<?php
declare(strict_types=1);

require_once __DIR__ . '/../../support/mysql.php';

// Run against an isolated application tree: no fixture ever sweeps real uploads or backups.
if (($argv[1] ?? '') !== '--isolated') {
    $root = sys_get_temp_dir() . '/tinycat-retention-' . bin2hex(random_bytes(10));
    mkdir($root, 0700, true);
    mkdir($root . '/App', 0700);
    $source = __DIR__ . '/../../../App';
    try {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $entry) {
            $target = $root . '/App/' . substr($entry->getPathname(), strlen($source) + 1);
            if ($entry->isDir()) { mkdir($target, 0700, true); } else { copy($entry->getPathname(), $target); }
        }
        passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --isolated ' . escapeshellarg($root), $exitCode);
    } finally {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
            if ($entry->isLink() || $entry->isFile()) { unlink($entry->getPathname()); } else { rmdir($entry->getPathname()); }
        }
        rmdir($root);
    }
    exit($exitCode);
}

define('TINYCAT', true);
$root = $argv[2];
require $root . '/App/Core/Runtime/autoload.php';
use TinyCat\Support\Paths;
use TinyCat\Support\Config;
use TinyCat\Support\FileSweep;
use TinyCat\Core\Updates\Cleanup;

Config::configure(new \TinyCat\Core\Runtime\Configuration(['cache' => ['directory' => $root . '/storage/cache']]));
$database = \tinycat_test_database_as(TinyCatTestLockPDO::class);
\TinyCat\Database\Connection::set($database);
$database->exec('CREATE TABLE users (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, avatar_exists INTEGER NOT NULL DEFAULT 1, avatar_version VARCHAR(32))');
$database->exec('INSERT INTO users (id) VALUES (1)');
$database->exec('CREATE TABLE ip_action_limits (bucket_start DATETIME)');
$checks = 0;
$assert = static function (bool $value, string $message) use (&$checks): void { $checks++; if (!$value) { throw new RuntimeException($message); } };
$file = static function (string $relative, int $age = 259200, string $content = 'fixture') use ($root): string {
    $path = $root . '/' . $relative;
    if (!is_dir(dirname($path))) { mkdir(dirname($path), 0700, true); }
    file_put_contents($path, $content);
    touch($path, time() - $age);
    return $path;
};
$file('uploads/avatars/1.webp');
$file('uploads/avatars/2.webp');
$file('uploads/avatars/3.webp', 60);
$file('uploads/avatars/unrelated.txt');
$file('uploads/avatars/.avatar-backup-recover');
$file('uploads/avatars/.avatar-abandoned');
$file('uploads/avatars/.image-fresh', 60);
$file('uploads/status-images/2026/10/.image-abandoned');
$file('uploads/links/2026/10/.image-abandoned');
for ($attempt = 0; $attempt < 20; $attempt++) {
    $result = \TinyCat\Core\Identity\Avatar::cleanupOrphans(2);
    $assert($result['changed'] <= 2, 'Avatar removal stays within its scan budget.');
    if (!$result['has_more']) { break; }
}
$assert(!is_file(Paths::basePath('uploads/avatars/2.webp')), 'An old avatar without an owner is removed.');
foreach (['1.webp', '3.webp', 'unrelated.txt', '.avatar-backup-recover'] as $name) { $assert(is_file(Paths::basePath('uploads/avatars/' . $name)), 'Live, new and recovery files survive avatar cleanup.'); }
for ($attempt = 0; $attempt < 30; $attempt++) {
    $result = \TinyCat\Core\Tasks\Cleanup\Files::temporary(10);
    if (!$result['has_more']) { break; }
}
$assert(!is_file(Paths::basePath('uploads/avatars/.avatar-abandoned')) && !is_file(Paths::basePath('uploads/status-images/2026/10/.image-abandoned')), 'Old disposable upload files are removed.');
$assert(is_file(Paths::basePath('uploads/avatars/.image-fresh')) && is_file(Paths::basePath('uploads/avatars/.avatar-backup-recover')), 'Fresh writes and recovery backups survive temporary cleanup.');

// Empty participants must donate their inspection budget to a busy directory.
$registered = \TinyCat\Core\Modules\Resources::registries();
$temporaryDirectories = [];
for ($i = 0; $i < 8; $i++) {
    $directory = $root . '/temporary-budget/' . $i;
    mkdir($directory, 0700, true);
    $temporaryDirectories[] = new \TinyCat\Core\Modules\TemporaryDirectory('budget-' . $i, static fn (): string => $directory, $i);
}
for ($i = 0; $i < 617; $i++) { $file('temporary-budget/7/retained-' . $i); }
$file('temporary-budget/7/.image-abandoned');
$file('temporary-budget/7/.image-fresh', 60);
$file('temporary-budget/7/.avatar-backup-recovery');
try {
    \TinyCat\Core\Modules\Resources::configureRegistries(new \TinyCat\Core\Modules\Registries(['fixture' => new \TinyCat\Core\Modules\Contributions(temporaryDirectories: $temporaryDirectories)]));
    $removed = 0; $inspected = 0;
    for ($attempt = 0; $attempt < 2; $attempt++) {
        $result = \TinyCat\Core\Tasks\Cleanup\Files::temporary(500);
        $assert($result['inspected'] <= 500, 'Redistribution never exceeds the shared inspection budget.');
        $inspected += $result['inspected'];
        $removed += $result['changed'];
        if (!$result['has_more']) { break; }
    }
    $assert(!$result['has_more'] && $removed === 1, 'Two batches inspect 620 entries despite seven empty participants, preserving the cursor across runs.');
    $assert($inspected === 620, 'Inspection counts include preserved files without restarting completed participants.');
    $assert(count(glob($root . '/temporary-budget/7/retained-*') ?: []) === 617 && is_file($root . '/temporary-budget/7/.image-fresh') && is_file($root . '/temporary-budget/7/.avatar-backup-recovery'), 'Reusing inspection capacity preserves unrelated, fresh and recovery files.');
    // A busy first participant must also receive capacity left by later empty ones.
    \TinyCat\Core\Modules\Resources::configureRegistries(new \TinyCat\Core\Modules\Registries(['fixture' => new \TinyCat\Core\Modules\Contributions(temporaryDirectories: array_reverse($temporaryDirectories))]));
    $first = \TinyCat\Core\Tasks\Cleanup\Files::temporary(500);
    $second = \TinyCat\Core\Tasks\Cleanup\Files::temporary(500);
    $assert($first['inspected'] === 500 && $second['inspected'] === 119 && !$second['has_more'], 'Unused capacity returns to an earlier busy participant in the same invocation.');
    $cursorLock = fopen(\TinyCat\Support\Cache::file(hash('sha256', realpath($root . '/temporary-budget/7') . ':temporary') . '.json', 'cleanup-cursors') . '.lock', 'c+');
    flock($cursorLock, LOCK_EX);
    try {
        $busy = \TinyCat\Core\Tasks\Cleanup\Files::temporary(500);
        $assert($busy['has_more'] && $busy['inspected'] === 0 && $busy['changed'] === 0, 'A locked participant reports pending work without retrying inside the invocation.');
    } finally { flock($cursorLock, LOCK_UN); fclose($cursorLock); }
    $tinyDirectories = [];
    for ($i = 0; $i < 8; $i++) {
        $directory = $root . '/temporary-tiny/' . $i;
        $file('temporary-tiny/' . $i . '/.image-abandoned');
        $tinyDirectories[] = new \TinyCat\Core\Modules\TemporaryDirectory('tiny-' . $i, static fn (): string => $directory, $i);
    }
    \TinyCat\Core\Modules\Resources::configureRegistries(new \TinyCat\Core\Modules\Registries(['fixture' => new \TinyCat\Core\Modules\Contributions(temporaryDirectories: $tinyDirectories)]));
    $removed = 0;
    for ($attempt = 0; $attempt < 8; $attempt++) {
        $tiny = \TinyCat\Core\Tasks\Cleanup\Files::temporary(1);
        $assert($tiny['inspected'] <= 1 && $tiny['changed'] <= 1, 'Single-entry batches keep one shared budget across every participant.');
        $removed += $tiny['changed'];
    }
    $assert($removed === 8, 'Single-entry invocations eventually visit every participant.');
    \TinyCat\Core\Modules\Resources::configureRegistries(new \TinyCat\Core\Modules\Registries());
    $assert(\TinyCat\Core\Tasks\Cleanup\Files::temporary(500) === ['changed' => 0, 'has_more' => false, 'inspected' => 0], 'An empty contribution registry completes without inspection.');
} finally { \TinyCat\Core\Modules\Resources::configureRegistries($registered); }

for ($i = 0; $i < 20; $i++) { $file('scan/nested/f' . $i); }
$seen = [];
for ($attempt = 0; $attempt < 30; $attempt++) {
    $result = FileSweep::run($root . '/scan', 3, static function (array $files) use (&$seen, $assert): array {
        $assert(count($files) <= 3, 'Inspection is bounded even when nothing can be deleted.');
        foreach ($files as $entry) { $seen[$entry->getFilename()] = true; }
        return ['changed' => 0, 'has_more' => false];
    });
    if (!$result['has_more']) { break; }
}
$assert(count($seen) === 20 && !$result['has_more'], 'The cursor reaches the end of a tree containing only preserved files.');
foreach ([1, 500] as $budget) {
    $directory = 'prune-' . $budget;
    foreach (['nested/deeper/a', 'nested/b', 'sibling/c'] as $relative) { $file($directory . '/' . $relative); }
    $removed = 0;
    for ($attempt = 0; $attempt < 30; $attempt++) {
        $result = FileSweep::run($root . '/' . $directory, $budget, static function (array $files) use (&$removed): array {
            $changed = 0;
            foreach ($files as $entry) { if (FileSweep::remove($entry->getPathname())) { $changed++; $removed++; } }
            return ['changed' => $changed, 'has_more' => false];
        }, 'prune-after-consume', true, null, true);
        $assert($result['inspected'] <= $budget && $result['changed'] <= $budget, 'Post-consume pruning preserves inspection and deletion budgets.');
        if (!$result['has_more']) { break; }
    }
    $assert($removed === 3 && !$result['has_more'] && (scandir($root . '/' . $directory) ?: []) === ['.', '..'], 'The completed final batch prunes nested and sibling directories after deleting their contents.');
}
$file('retry/a');
try { FileSweep::run($root . '/retry', 1, static function (): array { throw new RuntimeException('injected failure'); }); }
catch (RuntimeException $exception) { $assert($exception->getMessage() === 'injected failure', 'A failed batch reports its original failure.'); }
$retried = [];
FileSweep::run($root . '/retry', 1, static function (array $files) use (&$retried): array { foreach ($files as $entry) { $retried[] = $entry->getFilename(); } return ['changed' => 0, 'has_more' => false]; });
$assert($retried === ['a'], 'A failed callback does not advance the saved cursor.');
$file('outside/keep');
if (@symlink($root . '/outside', $root . '/scan/linked')) {
    $outsideSeen = false;
    for ($attempt = 0; $attempt < 30; $attempt++) {
        $result = FileSweep::run($root . '/scan', 3, static function (array $files) use (&$outsideSeen): array { foreach ($files as $entry) { $outsideSeen = $outsideSeen || $entry->getFilename() === 'keep'; } return ['changed' => 0, 'has_more' => false]; }, 'symlink-check');
        if (!$result['has_more']) { break; }
    }
    $assert(!$outsideSeen, 'The resumable walker never follows directory symlinks.');
}
$assert(\TinyCat\Core\Security\RateLimitPolicy::retentionSeconds() === 86400, 'Current rate-limit windows require only a day of retained buckets.');
$insert = $database->prepare('INSERT INTO ip_action_limits VALUES (?)');
foreach ([-90000, -7200, -60] as $age) { $insert->execute([date('Y-m-d H:i:s', time() + $age)]); }
$assert(\TinyCat\Core\Tasks\Cleanup\Task::hasPending('old_action_limits'), 'Rate-limit cleanup selects buckets older than its policy retention.');
$database->exec('DELETE FROM ip_action_limits ORDER BY bucket_start LIMIT 1');
$assert(!\TinyCat\Core\Tasks\Cleanup\Task::hasPending('old_action_limits'), 'Rate-limit cleanup preserves recent and active windows.');

$backup = static function (string $name, int $days, bool $completed = true, bool $db = false) use ($file): void {
    $base = 'storage/updates/backups/' . $name;
    $file($base . '/files/App/example.php');
    $file($base . '/backup.json', $days * 86400, json_encode(['format' => 2, 'from_version' => '5.0.0', 'to_version' => '5.0.1', 'files' => ['App/example.php' => hash('sha256', 'fixture')], 'database_backup_required' => $db, 'database' => $db ? ['database.sql' => hash('sha256', 'fixture')] : []], JSON_THROW_ON_ERROR));
    if ($completed) { $file($base . '/completed.json', $days * 86400, json_encode(['version' => '5.0.1', 'completed_at' => date(DATE_ATOM, time() - $days * 86400)], JSON_THROW_ON_ERROR)); }
    if ($db) { $file($base . '/database.sql'); }
};
foreach ([1, 2, 3, 4, 5] as $i) { $backup('backup-' . $i, 50 - $i, true, in_array($i, [1, 5], true)); }
$backup('recent-superseded', 0, true, true);
$file('storage/updates/backups/recent-superseded/files/App/example.php', 0);
$file('storage/updates/backups/recent-superseded/database.sql', 0);
$file('storage/updates/operation.json', 0, json_encode(['phase' => 'complete', 'backup' => 'backup-5', 'kind' => 'package'], JSON_THROW_ON_ERROR));
$backup('legacy-protected', 100, false);
$backup('empty-retired', 120);
unlink($root . '/storage/updates/backups/empty-retired/files/App/example.php');
$file('storage/updates/backups/empty-retired/backup.json', 120 * 86400, json_encode(['format' => 2, 'from_version' => '5.0.0', 'to_version' => '5.0.1', 'files' => [], 'database_backup_required' => false], JSON_THROW_ON_ERROR));
$file('storage/updates/backups/unrelated/notes.txt');
$file('storage/updates/backups/unknown-format/backup.json', 0, '{}');
$backup('incomplete-protected', 100);
unlink($root . '/storage/updates/backups/incomplete-protected/files/App/example.php');
$file('storage/updates/staging/old/package/App/old.php');
touch($root . '/storage/updates/staging/old', time() - 259200);
$file('storage/updates/staging/fresh/package/App/old.php');
$file('storage/updates/downloads/.tinycat-download-abandoned');
$file('storage/updates/downloads/unrelated.txt');
foreach (['storage/.tinycat-write-old', 'storage/updates/.tinycat-write-old', 'storage/updates/.install-config-old', 'storage/updates/installation-private/.install-config-old.php'] as $temporary) { $file($temporary); }
$file('storage/updates/installation-private/.install-config-fresh.php', 60);
$file('storage/updates/installation-private/unknown.php');
$file('storage/updates/backups/backup-5/.tinycat-write-recovery');
$file('storage/maintenance.json', 60, '{}');
$assert(Cleanup::run(20)['changed'] === 0, 'Maintenance mode protects recovery files and backups.');
unlink($root . '/storage/maintenance.json');
$lock = fopen($root . '/storage/updates/update.lock', 'c+');
flock($lock, LOCK_EX);
$assert(Cleanup::run(20)['changed'] === 0, 'An active updater excludes cleanup.');
flock($lock, LOCK_UN); fclose($lock);
$file('storage/updates/operation.json', 0, json_encode(['phase' => 'failed', 'backup' => 'recent-superseded', 'kind' => 'package'], JSON_THROW_ON_ERROR));
$assert(Cleanup::run(20)['changed'] === 0 && is_file($root . '/storage/updates/backups/backup-5/files/App/example.php'), 'A failed replacement preserves the previous successful snapshot.');
$file('storage/updates/operation.json', 0, json_encode(['phase' => 'complete', 'backup' => 'backup-5', 'kind' => 'package'], JSON_THROW_ON_ERROR));
unlink($root . '/storage/updates/backups/backup-5/files/App/example.php');
for ($attempt = 0; $attempt < 5; $attempt++) { Cleanup::run(20); }
$assert(is_file($root . '/storage/updates/backups/backup-4/files/App/example.php'), 'An incomplete latest snapshot cannot retire the previous recovery copy.');
$file('storage/updates/backups/backup-5/files/App/example.php', 0, 'corrupt');
for ($attempt = 0; $attempt < 5; $attempt++) { Cleanup::run(20); }
$assert(is_file($root . '/storage/updates/backups/backup-4/files/App/example.php'), 'A corrupt latest snapshot cannot retire earlier recovery copies.');
$file('storage/updates/backups/backup-5/files/App/example.php');
$file('storage/updates/backups/backup-5/database.sql', 0, 'corrupt');
for ($attempt = 0; $attempt < 5; $attempt++) { Cleanup::run(20); }
$assert(is_file($root . '/storage/updates/backups/backup-4/files/App/example.php'), 'A corrupt database snapshot prevents retirement of earlier backups.');
$file('storage/updates/backups/backup-5/database.sql');
for ($attempt = 0; $attempt < 40; $attempt++) {
    $result = Cleanup::run(20);
    $assert($result['changed'] <= 20, 'Update cleanup bounds payload and metadata removal.');
}
$assert(is_file($root . '/storage/updates/backups/backup-5/files/App/example.php'), 'The latest operation retains its complete snapshot regardless of timestamp ordering.');
foreach ([1, 2, 3, 4] as $i) { $assert(!is_dir($root . '/storage/updates/backups/backup-' . $i), 'Superseded completed backups are removed completely across batches.'); }
$assert(!is_dir($root . '/storage/updates/backups/recent-superseded'), 'Superseded backups expire immediately, including fresh payload and database files.');
$assert(!is_dir($root . '/storage/updates/backups/empty-retired'), 'An empty completed snapshot is retired without leaving empty payload directories.');
$assert(!is_dir($root . '/storage/updates/backups/legacy-protected'), 'Superseded managed backups without a completion marker are retired.');
$assert(!is_dir($root . '/storage/updates/backups/incomplete-protected'), 'Superseded incomplete backups are retired after verifying their replacement.');
$assert(is_file($root . '/storage/updates/backups/unrelated/notes.txt') && is_file($root . '/storage/updates/backups/unknown-format/backup.json'), 'Unknown directories and unrecognized metadata are never treated as managed backups.');
$assert(!is_file($root . '/storage/updates/staging/old/package/App/old.php') && is_file($root . '/storage/updates/staging/fresh/package/App/old.php'), 'Old staging is swept while a fresh operation is preserved.');
$assert(!is_file($root . '/storage/updates/downloads/.tinycat-download-abandoned') && is_file($root . '/storage/updates/downloads/unrelated.txt'), 'Only known abandoned download files are removed.');
foreach (['storage/.tinycat-write-old', 'storage/updates/.tinycat-write-old', 'storage/updates/.install-config-old', 'storage/updates/installation-private/.install-config-old.php'] as $temporary) { $assert(!is_file($root . '/' . $temporary), 'Old state preparations retire through deployment cleanup.'); }
$assert(is_file($root . '/storage/updates/installation-private/.install-config-fresh.php') && is_file($root . '/storage/updates/installation-private/unknown.php')
    && is_file($root . '/storage/updates/backups/backup-5/.tinycat-write-recovery'), 'State temporary cleanup preserves fresh files, unknown files and all nested current-backup payloads.');
$backup('disabled-retention', 150);
Config::configure(new \TinyCat\Core\Runtime\Configuration(['cache' => ['directory' => $root . '/storage/cache'], 'updates' => ['backups' => ['cleanup' => false]]]));
for ($attempt = 0; $attempt < 5; $attempt++) { Cleanup::run(100); }
$assert(is_file($root . '/storage/updates/backups/disabled-retention/files/App/example.php'), 'Backup retention can be disabled without changing scheduler transport.');
// A persisted old cursor deep in staging must not hold backup retention behind it.
Config::configure(new \TinyCat\Core\Runtime\Configuration(['cache' => ['directory' => $root . '/storage/cache']]));
$backup('starvation-old', 200);
for ($i = 0; $i < 500; $i++) { $file('storage/updates/staging/backlog/file-' . $i, 3 * 86400); }
touch($root . '/storage/updates/staging/backlog', time() - 3 * 86400);
$oldCursor = \TinyCat\Support\Cache::file(hash('sha256', realpath($root . '/storage/updates') . ':update-retention') . '.json', 'cleanup-cursors');
\TinyCat\Support\Storage::write($oldCursor, json_encode([['path' => '', 'offset' => 0], ['path' => 'staging', 'offset' => 0], ['path' => 'staging/backlog', 'offset' => 0]], JSON_THROW_ON_ERROR));
$backupVisits = iterator_count(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/storage/updates/backups', FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST));
for ($attempt = 0; $attempt < 2 * $backupVisits && is_dir($root . '/storage/updates/backups/starvation-old'); $attempt++) {
    for ($i = 0; $i < 5; $i++) { $file('storage/updates/staging/backlog/growth-' . $attempt . '-' . $i, 3 * 86400); }
    touch($root . '/storage/updates/staging/backlog', time() - 3 * 86400);
    $result = Cleanup::run(20);
    $assert($result['changed'] <= 20, 'Independent areas share a bounded total deletion budget.');
}
$assert(!is_dir($root . '/storage/updates/backups/starvation-old'), 'Eligible backups finish retirement while staging remains continuously backlogged, including after upgrading an old shared cursor.');
$assert(count(glob($root . '/storage/updates/staging/backlog/*') ?: []) > 300, 'The backup regression scenario never empties its staging backlog.');
$assert(is_file($root . '/storage/updates/backups/backup-5/files/App/example.php'), 'Fair processing still preserves the latest rollback snapshot.');
$file('storage/updates/downloads/.tinycat-download-single', 3 * 86400);
$downloadVisits = iterator_count(new FilesystemIterator($root . '/storage/updates/downloads', FilesystemIterator::SKIP_DOTS));
for ($attempt = 0; $attempt < 20 * ($downloadVisits + 1) && is_file($root . '/storage/updates/downloads/.tinycat-download-single'); $attempt++) { $assert(Cleanup::run(1)['changed'] <= 1, 'Tiny direct-call budgets rotate areas without exceeding one deletion.'); }
$assert(!is_file($root . '/storage/updates/downloads/.tinycat-download-single'), 'Even a single-entry budget eventually gives downloads a turn.');

// The scheduler records the successor before a task starts, not after it completes.
$database->exec('CREATE TABLE settings (setting_key VARCHAR(190) PRIMARY KEY, setting_value TEXT, setting_type TEXT, setting_group TEXT, autoload INTEGER)');
\TinyCat\Core\Settings\Store::reset();
$migration = require __DIR__ . '/../../../App/Core/Tasks/migrations/fresh-v6.php'; $migration($database);
$progressId = \TinyCat\Core\Tasks\History::start('cleanup', []);
\TinyCat\Core\Tasks\History::checkpoint($progressId, ['checkpoint' => ['next_task' => 'orphan_avatar_files', 'last_completed_start' => 0]]);
$insert->execute([date('Y-m-d H:i:s', time() - 90000)]);
$seenCursor = null;
$database->beforePrepare = static function (string $query) use (&$seenCursor): void {
    if ($seenCursor === null && str_contains($query, 'FROM users')) { $seenCursor = \TinyCat\Core\Tasks\History::lastCheckpoint('cleanup')['checkpoint']['next_task']; }
};
$progressLock = \TinyCat\Core\Tasks\Runner::lockName('cleanup');
\TinyCat\Database\Connection::value('SELECT GET_LOCK(?, 0)', [$progressLock]);
$full = \TinyCat\Core\Tasks\Cleanup\Task::run(500, true, runId: $progressId);
\TinyCat\Database\Connection::value('SELECT RELEASE_LOCK(?)', [$progressLock]);
$assert(isset($full['results']['temporary_files']['inspected']) && $full['results']['temporary_files']['inspected'] <= 500, 'The task resource retains the actual temporary inspection count rather than only the configured batch.');
$presented = \TinyCat\Core\Tasks\Cleanup\Task::details(['summary' => ['tasks' => ['temporary_files' => $full['results']['temporary_files']]]]);
$assert(str_contains($presented[0]['rows'][0]['value'], \TinyCat\Support\Localization::t('cron.summary_count', ['count' => $full['results']['temporary_files']['inspected']])), 'The shared run detail distinguishes inspected entries from changes for recorded cleanup results.');
$legacy = $full['results']['temporary_files']; unset($legacy['inspected']);
$presented = \TinyCat\Core\Tasks\Cleanup\Task::details(['summary' => ['tasks' => ['temporary_files' => $legacy]]]);
$assert($presented[0]['rows'][0]['value'] === \TinyCat\Support\Localization::t('cron.summary_changed', ['count' => $legacy['changed']]), 'Historical results without inspection counts retain their original presentation.');
$assert(array_key_first($full['results']) === 'orphan_avatar_files', 'A full cleanup resumes from its persisted successor instead of restarting the first task.');
$maintenanceOrder = \TinyCat\Core\Tasks\Cleanup\Task::taskIds();
$successor = $maintenanceOrder[((int) array_search('orphan_avatar_files', $maintenanceOrder, true) + 1) % count($maintenanceOrder)];
$assert($seenCursor === $successor, 'The following task is persisted before database cleanup begins, so an interrupted worker cannot starve later tasks.');
$assert(isset($full['results']['update_files']), 'Other task failures and pending staging cannot prevent the backup task from getting a turn.');
$cursorBeforePartial = \TinyCat\Core\Tasks\History::lastCheckpoint('cleanup');
\TinyCat\Core\Tasks\Cleanup\Task::run(500, true, ['old_action_limits']);
$assert(\TinyCat\Core\Tasks\History::lastCheckpoint('cleanup') === $cursorBeforePartial, 'A targeted cleanup does not disturb the full scheduler cursor.');

// Release outputs have a separate inventory from disposable runtime cache.
$asset = 'app.' . str_repeat('a', 24) . '.js';
$dependency = 'image.' . str_repeat('b', 24) . '.svg';
$old = 'app.' . str_repeat('c', 24) . '.js';
$rollback = 'app.' . str_repeat('d', 24) . '.js';
$component = 'components.' . str_repeat('e', 24) . '.php';
$catalog = 'cs.' . str_repeat('f', 24) . '.php';
$retiredCatalog = 'cs.' . str_repeat('1', 24) . '.php';
$manifest = ['assets' => [], 'clients' => ['/' => ['app' => '/assets/build/' . $asset]], 'server_components' => $component, 'translations' => ['catalogs' => ['cs' => $catalog]]];
$file('assets/build/' . $asset, 259200, 'const image="/assets/build/' . $dependency . '";');
$file('assets/build/' . $dependency);
$file('assets/build/' . $old);
$file('assets/build/' . $rollback);
$file('assets/build/unrelated.txt');
$file('App/Core/Support/compiled/' . $component, 259200, '<?php return [];');
$file('App/Core/Support/compiled/' . $catalog, 259200, '<?php return [];');
$file('App/Core/Support/compiled/' . $retiredCatalog, 259200, '<?php return [];');
$file('assets/build/manifest.json', 60, json_encode($manifest, JSON_THROW_ON_ERROR));
$backupManifest = $manifest;
$backupManifest['clients']['/']['app'] = '/assets/build/' . $rollback;
$file('storage/updates/backups/build-rollback/files/assets/build/manifest.json', 259200, json_encode($backupManifest, JSON_THROW_ON_ERROR));
$file('storage/updates/backups/build-rollback/backup.json', 259200, json_encode(['format' => 2, 'from_version' => '5.0.0', 'to_version' => '5.0.1', 'files' => ['assets/build/manifest.json' => hash('sha256', json_encode($backupManifest, JSON_THROW_ON_ERROR))]], JSON_THROW_ON_ERROR));
$file('storage/updates/backups/build-rollback/completed.json', 0, json_encode(['version' => '5.0.1', 'completed_at' => date(DATE_ATOM)], JSON_THROW_ON_ERROR));
$file('storage/updates/operation.json', 60, json_encode(['phase' => 'complete', 'kind' => 'modules', 'backup' => 'build-rollback'], JSON_THROW_ON_ERROR));
$staleManifest = $manifest; $staleManifest['clients']['/']['app'] = '/assets/build/' . $old;
$file('storage/updates/backups/retired-build/files/assets/build/manifest.json', 259200, json_encode($staleManifest, JSON_THROW_ON_ERROR));
$file('storage/updates/backups/retired-build/backup.json', 259200, json_encode(['created_at' => date(DATE_ATOM, time() - 259200)], JSON_THROW_ON_ERROR));
$recent = 'app.' . str_repeat('2', 24) . '.js';
$file('assets/build/' . $recent, 40 * 86400);
$recentManifest = $manifest; $recentManifest['clients']['/']['app'] = '/assets/build/' . $recent;
$file('storage/updates/backups/recent-build/files/assets/build/manifest.json', 60, json_encode($recentManifest, JSON_THROW_ON_ERROR));
$file('storage/updates/backups/recent-build/backup.json', 60, json_encode(['created_at' => date(DATE_ATOM, time() - 60)], JSON_THROW_ON_ERROR));
$file('storage/updates/backups/build-rollback/files/assets/build/manifest.json', 0, 'corrupt');
$assert(Cleanup::run(500)['has_more'] && is_file($root . '/assets/build/' . $old), 'Asset and backup retirement both stop when the sole rollback snapshot fails verification.');
$file('storage/updates/backups/build-rollback/files/assets/build/manifest.json', 0, json_encode($backupManifest, JSON_THROW_ON_ERROR));
$cleanupLock = fopen($root . '/storage/updates/cleanup.lock', 'c+'); flock($cleanupLock, LOCK_EX);
$assert(Cleanup::run(500)['changed'] === 0, 'Backup and asset retirement share the same cleanup lock.');
flock($cleanupLock, LOCK_UN); fclose($cleanupLock);
$build = Cleanup::run(500);
$assert($build['changed'] >= 3 && !is_file($root . '/assets/build/' . $old) && !is_file($root . '/App/Core/Support/compiled/' . $retiredCatalog), 'Retired build and PHP catalogs are removed together.');
foreach ([$asset, $dependency, $rollback, 'unrelated.txt', 'manifest.json'] as $name) { $assert(is_file($root . '/assets/build/' . $name), 'Current, transitive, latest rollback and unrelated files survive cleanup.'); }
$file('assets/build/' . $old);
touch($root . '/assets/build/manifest.json'); clearstatcache();
$assert(Cleanup::run(500)['changed'] >= 1 && !is_file($root . '/assets/build/' . $old), 'Frequent updates cannot postpone cleanup of older unused generations, even while obsolete backups remain.');
$assert(!is_file($root . '/assets/build/' . $recent), 'Even a recent superseded snapshot cannot retain another asset generation.');
touch($root . '/assets/build/manifest.json', time() - 259200); clearstatcache();
$file('assets/build/' . $old, 60);
$assert(Cleanup::run(500)['changed'] >= 1 && !is_file($root . '/assets/build/' . $old), 'Fresh unreferenced files retire immediately under the same one-step rollback policy.');
$file('assets/build/' . $old);
$file('assets/build/manifest.json', 259200, '{invalid');
$rejected = false;
try { Cleanup::run(500); } catch (Throwable) { $rejected = true; }
$assert($rejected && is_file($root . '/assets/build/' . $old), 'Invalid inventory fails before any deletion.');
$file('assets/build/manifest.json', 259200, json_encode($manifest, JSON_THROW_ON_ERROR));
unlink($root . '/App/Core/Support/compiled/' . $catalog);
$rejected = false;
try { Cleanup::run(500); } catch (Throwable) { $rejected = true; }
$assert($rejected && is_file($root . '/assets/build/' . $old), 'Incomplete current catalog inventory fails before any deletion.');
$file('App/Core/Support/compiled/' . $catalog, 259200, '<?php return [];');
$lock = fopen($root . '/storage/updates/update.lock', 'c+'); flock($lock, LOCK_EX);
$assert(Cleanup::run(500)['changed'] === 0, 'Deployment lock excludes build cleanup.');
flock($lock, LOCK_UN); fclose($lock);
$file('storage/maintenance.json', 60, '{}');
$assert(Cleanup::run(500)['changed'] === 0, 'Recovery maintenance excludes build cleanup.');
unlink($root . '/storage/maintenance.json');
for ($i = 0; $i < 12; $i++) { $file('assets/build/stale.' . str_pad((string) $i, 24, '0', STR_PAD_LEFT) . '.css'); }
// One-entry directory shares must cover the whole inventory, independently of
// filesystem ordering, which may place protected entries before retired files.
$scanPasses = 4 * (iterator_count(new FilesystemIterator($root . '/assets/build', FilesystemIterator::SKIP_DOTS))
    + iterator_count(new FilesystemIterator($root . '/App/Core/Support/compiled', FilesystemIterator::SKIP_DOTS)));
for ($i = 0; $i < $scanPasses; $i++) {
    touch($root . '/assets/build/manifest.json');
    $build = Cleanup::run(4);
    $assert($build['changed'] <= 4, 'Resumable build scans obey their shared batch budget.');
    if ((glob($root . '/assets/build/stale.*.css') ?: []) === []) { break; }
}
$assert((glob($root . '/assets/build/stale.*.css') ?: []) === [], 'Small batches eventually visit every retired output regardless of directory ordering.');
$assert(\TinyCat\Core\Tasks\Tasks::context('cleanup', ['mode' => 'admin'])['options']['cleanup_batch'] === 5000, 'Manual cleanup defaults to 5000.');
$assert(\TinyCat\Core\Tasks\Tasks::context('cleanup', ['mode' => 'http'])['options']['cleanup_batch'] === 500, 'Scheduled cleanup retains its default batch.');
$assert(\TinyCat\Core\Tasks\Tasks::context('cleanup', ['mode' => 'admin', 'options' => ['cleanup_batch' => 500]])['options']['cleanup_batch'] === 500, 'Explicit manual options take precedence.');
$detail = \TinyCat\Core\Tasks\Cleanup\Task::details(['summary' => ['tasks' => [['task' => 'retired_build_files', 'changed' => 2, 'has_more' => true, 'duration_ms' => 4, 'batch_size' => 5000], ['task' => 'old_owner', 'error' => '<unsafe>', 'changed' => 0]]]]);
$assert(count($detail) === 2 && $detail[0]['status']['code'] === 'warning' && $detail[1]['status']['code'] === 'critical', 'Cleanup details retain per-part pending and failure information using shared status tones, including historical owners.');
$assert(\TinyCat\Core\Tasks\Cleanup\Task::details(['summary' => []]) === [], 'Historical runs without maintenance data do not gain unrelated detail sections.');

// Legacy asset caches retire in the same pass, without a separate grace period.
$runtimeRoot = getenv('TINYCAT_RUNTIME_ASSET_DIRECTORY') . '/assets';
if (!is_dir($runtimeRoot)) { mkdir($runtimeRoot, 0700, true); }
$old = $runtimeRoot . '/old.' . str_repeat('a', 20) . '.js';
$fresh = $runtimeRoot . '/fresh.' . str_repeat('b', 20) . '.js';
foreach ([$old, $fresh, $runtimeRoot . '/unknown.js'] as $path) { file_put_contents($path, 'fixture'); }
touch($old, time() - 40 * 86400);
file_put_contents($runtimeRoot . '/.retired-at', (string) time());
$preparedRoot = dirname($runtimeRoot) . '/prepared-assets';
mkdir($preparedRoot, 0700, true);
file_put_contents($preparedRoot . '/' . str_repeat('a', 64) . '.json', '{}');
file_put_contents($preparedRoot . '/.retired-at', (string) time());
Cleanup::run(500);
$assert(!is_file($old) && !is_file($fresh) && is_file($runtimeRoot . '/unknown.js'), 'The shared cleanup retires both old and fresh recognized legacy outputs, preserving unknown files.');
$assert(!is_file($runtimeRoot . '/.retired-at') && !is_dir($preparedRoot), 'Obsolete retirement markers and empty legacy cache directories disappear in the shared pass.');

// Abandoned package preparation has a different format from generic temporary writes.
$packageMetadata = ['format' => 2, 'coreApi' => 3, 'id' => 'fixture.retention', 'namespace' => 'Fixture\\Retention\\', 'requires' => [], 'providers' => [], 'resources' => new stdClass()];
$packageFiles = ['module.json' => json_encode($packageMetadata, JSON_THROW_ON_ERROR), 'src/Probe.php' => '<?php throw new RuntimeException("Preparation must not execute package PHP");'];
$package = ['format' => 1, 'kind' => 'tinycat-module', 'id' => 'fixture.retention', 'directory' => 'Retention', 'version' => '1.0.0', 'minimum_core' => '6.0.10', 'minimum_php' => '8.4.0', 'manifest' => $packageMetadata, 'schemas' => [], 'files' => array_map(static fn (string $text): string => hash('sha256', $text), $packageFiles)];
$archive = new PharData($root . '/retention-package.zip');
foreach ($packageFiles + ['package.json' => json_encode($package, JSON_THROW_ON_ERROR)] as $name => $text) { $archive->addFromString($name, $text); }
unset($archive);
$prepared = \TinyCat\Core\Modules\ModulePackage::prepare($root . '/retention-package.zip');
$assert(is_file($prepared['stage'] . '/src/Probe.php') && $prepared['package']['id'] === 'fixture.retention', 'Coordinated preparation extracts a verified package without executing its PHP.');
$assert((glob($root . '/storage/modules/uploads/*.zip') ?: []) === [], 'Successful preparation releases its private uploaded archive.');
$rejected = false;
try { \TinyCat\Core\Modules\ModulePackage::prepare($root . '/absent.zip'); } catch (RuntimeException) { $rejected = true; }
$assert($rejected, 'Failed preparation releases its package-operation lock.');
$oldStage = 'storage/modules/staging/' . str_repeat('a', 32);
$freshStage = 'storage/modules/staging/' . str_repeat('b', 32);
$oldUpload = 'storage/modules/uploads/' . str_repeat('c', 32) . '.zip';
$file($oldStage . '/nested/provider.php'); $file($freshStage . '/provider.php');
$file($oldUpload); $file('storage/modules/uploads/custom.zip');
$oldActivation = 'storage/modules/staging/activation-' . str_repeat('d', 24);
$oldSeparation = 'storage/modules/staging/separation-' . str_repeat('e', 24);
foreach ([$oldActivation, $oldSeparation] as $abandoned) {
    $file($abandoned . '/App/record.json');
    touch($root . '/' . $abandoned, time() - 259200);
}
$file('storage/modules/staging/activation-unrelated/keep.json');
touch($root . '/' . $oldStage, time() - 259200); touch($root . '/' . $freshStage);
$packageLock = fopen($root . '/storage/modules/workspace.lock', 'c+'); flock($packageLock, LOCK_EX);
$assert(\TinyCat\Core\Modules\ModulePackage::cleanupAbandoned(500)['has_more'] && is_file($root . '/' . $oldUpload), 'Active package preparation prevents cleanup without waiting under deployment admission.');
flock($packageLock, LOCK_UN); fclose($packageLock);
$file('storage/maintenance.json', 60, '{}');
$assert(\TinyCat\Core\Modules\ModulePackage::cleanupAbandoned(500)['changed'] === 0, 'Package recovery state excludes abandonment cleanup.');
unlink($root . '/storage/maintenance.json');
for ($i = 0; $i < 12; $i++) {
    $result = \TinyCat\Core\Modules\ModulePackage::cleanupAbandoned(3);
    $assert($result['changed'] <= 3, 'Package cleanup is bounded across both upload and staging areas.');
    if (!$result['has_more']) { break; }
}
$assert(!is_file($root . '/' . $oldUpload) && !is_dir($root . '/' . $oldStage), 'Abandoned ZIPs and extracted trees are retired, including empty directories.');
$assert(!is_dir($root . '/' . $oldActivation) && !is_dir($root . '/' . $oldSeparation), 'Interrupted activation and core-separation stages follow the same bounded retirement as package extraction.');
$assert(is_file($root . '/storage/modules/staging/activation-unrelated/keep.json'), 'Stage cleanup preserves names outside the recognized private formats.');
$assert(is_file($root . '/' . $freshStage . '/provider.php') && is_file($root . '/storage/modules/uploads/custom.zip'), 'Recent preparations and unknown uploads are preserved.');

// Logging owns rotation; the cleanup participant only expires rotated files.
$logDirectory = $root . '/diagnostics'; mkdir($logDirectory);
(new ReflectionProperty(\TinyCat\Core\Runtime\Debug::class, 'directory'))->setValue(null, $logDirectory);
(new ReflectionProperty(\TinyCat\Core\Runtime\Debug::class, 'mode'))->setValue(null, 'log');
$largeLog = fopen($logDirectory . '/debug.log', 'w'); ftruncate($largeLog, 5242880); fclose($largeLog);
\TinyCat\Core\Runtime\Debug::report(new RuntimeException('rotation regression'));
$rotated = glob($logDirectory . '/debug.*.log') ?: [];
$assert(count($rotated) === 1 && filesize($logDirectory . '/debug.log') < 5242880, 'The writer rotates a five MiB log before appending a new record.');
touch($rotated[0], time() - 31 * 86400);
file_put_contents($logDirectory . '/debug.unrelated.log', 'preserve');
\TinyCat\Core\Runtime\Debug::cleanupLogs(500);
$assert(!is_file($rotated[0]) && is_file($logDirectory . '/debug.log') && is_file($logDirectory . '/debug.unrelated.log') && is_file($logDirectory . '/debug.lock'), 'Retention expires only recognized old rotated logs and preserves the active log and lock.');
(new ReflectionProperty(\TinyCat\Core\Runtime\Debug::class, 'mode'))->setValue(null, 'off');

echo "PASS isolated cleanup retention ({$checks} checks)\n";
