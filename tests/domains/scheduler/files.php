<?php
declare(strict_types=1);

require_once __DIR__ . '/../../support/mysql.php';

require_once __DIR__ . '/../../support/cache-isolation.php';
define('TINYCAT', true);
require_once __DIR__ . '/../../../App/Core/Runtime/autoload.php';

use TinyCat\Support\Cache;
use TinyCat\Support\Config;
use TinyCat\Support\Paths;
use TinyCat\Social\Posts\LinkImages;

Config::configure(new \TinyCat\Core\Runtime\Configuration(['cache' => ['driver' => 'filesystem'], 'database' => ['driver' => 'mysql']]));
$checks = 0;
$assert = static function (bool $value, string $message) use (&$checks): void {
    $checks++;
    if (!$value) { throw new RuntimeException($message); }
};
Cache::put('expired', ['old' => true], 300, 0);
Cache::put('fresh', ['new' => true], 3600, 0);
Cache::put('stale', ['previous' => true], 300, 3600);
foreach (['expired', 'stale'] as $key) {
    $file = Cache::file(hash('sha256', $key) . '.json');
    $entry = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    $entry['written_at'] = time() - 301;
    file_put_contents($file, json_encode($entry, JSON_THROW_ON_ERROR));
}
Cache::writeFile(hash('sha256', 'invalid') . '.json', '{"legacy":true}');
Cache::writeFile('app.js', 'legacy-generated', 'assets');
Cache::writeFile('active.lock', 'lock', 'locks');
$removed = 0;
for ($attempt = 0; $attempt < 20; $attempt++) {
    $result = Cache::cleanupExpired(1);
    $assert($result['changed'] <= 1, 'Cache scanning and deletion remain bounded even when entries are fresh.');
    $removed += $result['changed'];
    if (!$result['has_more']) { break; }
}
$assert($removed === 2 && !$result['has_more'], 'Resumable cache cleanup completes and removes only expired entries.');
foreach (['expired', 'invalid'] as $key) {
    $assert(!is_file(Cache::file(hash('sha256', $key) . '.json')), 'Cleanup removes the specific expired or invalid file: ' . $key);
}
$assert(Cache::get('fresh', 3600) === ['new' => true], 'Fresh data survives cleanup.');
$assert(Cache::get('stale', 300) === null && Cache::read('stale') === ['previous' => true], 'Only stale reads see the retained fallback.');
$assert(is_file(Cache::file('app.js', 'assets')) && is_file(Cache::file('active.lock', 'locks')), 'Cache cleanup preserves generated assets and active lock files.');
$result = \TinyCat\Core\Tasks\Cleanup\Task::runTask('expired_cache_files', 500);
$assert($result['done'] && $result['changed'] === 0, 'The scheduler dispatches file cache cleanup.');

$testDatabaseConfig = tinycat_test_database_config();
$database = new class ($testDatabaseConfig['dsn'], $testDatabaseConfig['user'], $testDatabaseConfig['password'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]) extends TinyCatTestLockPDO {
    public int $prepared = 0;
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->prepared++;
        return parent::prepare($query, $options);
    }
};
$database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
\TinyCat\Database\Connection::set($database);
$database->exec('CREATE TABLE social_links (image_url TEXT)');
$database->exec('CREATE TABLE users (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, username VARCHAR(254), role VARCHAR(40), status VARCHAR(24))');
$database->exec('CREATE TABLE bot_sources (consecutive_errors INT NOT NULL DEFAULT 0, id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, bot_user_id INT UNSIGNED, enabled INTEGER, next_run_at DATETIME, created_at DATETIME, last_checked_at DATETIME, last_error TEXT, feed_url TEXT, interval_minutes INTEGER)');
$database->exec('CREATE TABLE bot_source_posts (content_id INT UNSIGNED PRIMARY KEY, source_id INT UNSIGNED NOT NULL)');
$database->exec('CREATE TABLE social_posts (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, published_at DATETIME, INDEX content_feed_index (published_at,id))');
$database->exec('CREATE TABLE bot_source_runs (source_name VARCHAR(120), imported_count INT, skipped_count INT, duration_ms BIGINT, error_stage VARCHAR(24), id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, source_id INT UNSIGNED, scheduler_run_id INT UNSIGNED, status VARCHAR(24), started_at DATETIME, items_seen INTEGER, error TEXT)');
$database->exec("INSERT INTO users VALUES (1, 'fixture-bot', 'bot', 'active')");
$database->exec("INSERT INTO bot_sources (id, bot_user_id, enabled, feed_url, interval_minutes) VALUES (1, 1, 1, 'http://127.0.0.1/blocked-feed', 60)");
(new ReflectionProperty(\TinyCat\Core\Settings\Store::class, 'settings'))->setValue(null, ['bots.cleanup_last_run' => time()]);
$feedTask = \TinyCat\Social\Bots\Importer::scheduledTask()->runner;
$feedLogs = \TinyCat\Tools\Workspace::directory('tests/feed-log-' . bin2hex(random_bytes(6)));
\TinyCat\Core\Runtime\Debug::configure('log', $feedLogs);
$result = $feedTask(['options' => ['bot_limit' => 1]]);
$assert(!$result['ok'] && $result['status'] === 'failed' && $result['summary']['summary']['error'] === 1, 'A failed feed import makes the cron result fail instead of claiming success.');
$result = $feedTask(['options' => ['bot_limit' => 1]]);
$assert($result['ok'] && $result['count'] === 0 && $result['status'] === 'not_due', 'A feed whose retry is scheduled in the future is not imported again.');

$log = file_get_contents($feedLogs . '/debug.log');
$assert(str_contains($log, 'Feed source=1 run=1 stage=fetch') && !str_contains($log, 'blocked-feed'), 'Technical feed diagnostics identify the source without its URL.');
\TinyCat\Core\Runtime\Debug::configure('off');
foreach ([120, 240, 480, 480] as $minutes) {
    $database->exec('DELETE FROM bot_source_runs');
    $database->exec('UPDATE bot_sources SET next_run_at = NULL WHERE id = 1');
    $result = $feedTask(['options' => ['bot_limit' => 1]]);
    $next = $database->query('SELECT next_run_at FROM bot_sources WHERE id = 1')->fetchColumn();
    $assert(!$result['ok'] && abs(strtotime($next) - time() - $minutes * 60) < 10, 'Consecutive failures back off to a bounded retry interval.');
}
$completed = $database->query('SELECT * FROM bot_sources WHERE id=1')->fetch(PDO::FETCH_ASSOC);
$completed['claimed_until'] = $completed['next_run_at'];
(new \TinyCat\Social\Bots\FeedStore())->finish($completed, 0, 'current', 0, '');
$assert((int) $database->query('SELECT consecutive_errors FROM bot_sources WHERE id=1')->fetchColumn() === 0, 'Success resets retry state independently of history.');
$database->exec("UPDATE bot_sources SET next_run_at = NULL, last_error = NULL");
$feedTask(['options' => ['bot_limit' => 1]]);
$assert(abs(strtotime($database->query('SELECT next_run_at FROM bot_sources WHERE id = 1')->fetchColumn()) - time() - 3600) < 10, 'A successful check resets backoff.');
$store = new \TinyCat\Social\Bots\FeedStore();
$stale = $database->query('SELECT * FROM bot_sources WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
$stale['claimed_until'] = $stale['next_run_at'];
$database->exec('UPDATE bot_sources SET next_run_at = NULL, last_error = NULL WHERE id = 1');
$store->finish($stale, 0, 'error', 0, 'obsolete');
$assert($database->query('SELECT COUNT(*) FROM bot_sources WHERE next_run_at IS NULL AND last_error IS NULL')->fetchColumn() === 1, 'An edited source keeps its new schedule and error state.');
$database->exec("INSERT INTO bot_sources (id, bot_user_id, enabled, feed_url, interval_minutes) VALUES (2, 1, 1, 'http://127.0.0.1/blocked-feed', 60)");
$database->exec('UPDATE bot_sources SET next_run_at = NULL');
$database->exec('CREATE TRIGGER lose_feed_claim BEFORE UPDATE ON bot_sources FOR EACH ROW SET NEW.next_run_at=OLD.next_run_at, NEW.last_checked_at=OLD.last_checked_at, NEW.last_error=OLD.last_error');
$backlog = $feedTask(['options' => ['bot_limit' => 1]]);
$assert($backlog['status'] === 'has_more' && $backlog['has_more'] && $backlog['count'] === 1, 'A limited batch reports remaining eligible sources even when a claim is lost.');
$database->exec('DROP TRIGGER lose_feed_claim');
$database->exec('DELETE FROM bot_sources WHERE id = 2');

$migration = require __DIR__ . '/../../../App/Core/Tasks/migrations/fresh-v7.php';
$migration($database);
$lockResult = 1;
$releases = 0;
$ran = 0;
$database->advisoryLock = static function () use (&$lockResult): ?int { return $lockResult; };
$database->advisoryRelease = static function () use (&$releases): int { $releases++; return 1; };
$runner = static function (array $context) use (&$ran): array { $ran++; return \TinyCat\Core\Tasks\Tasks::result('completed'); };
$result = \TinyCat\Core\Tasks\Runner::run('cleanup', $runner, ['mode' => 'fixture']);
$assert($result['ok'] && $ran === 1 && $releases === 1, 'Successful cron tasks run under a lock and release it.');
$lockResult = 0;
$result = \TinyCat\Core\Tasks\Runner::run('cleanup', $runner, []);
$assert($result['status'] === 'already_running' && $ran === 1 && $releases === 1, 'A concurrent cron invocation skips work without releasing another owner\'s lock.');
$lockResult = null;
$result = \TinyCat\Core\Tasks\Runner::run('cleanup', $runner, []);
$assert(!$result['ok'] && $ran === 1, 'A lock infrastructure failure is reported as failure, not a running task.');
$lockResult = 1;
$result = \TinyCat\Core\Tasks\Runner::run('cleanup', static function (): array { throw new RuntimeException('sensitive detail'); }, []);
$assert(!$result['ok'] && $releases === 2 && !str_contains($result['error'], 'sensitive detail'), 'Task exceptions release the lock and hide details outside debug mode.');

$assert((int) $database->query('SELECT COUNT(*) FROM scheduler_runs')->fetchColumn() === 2, 'Only lock-owning executions create run records.');
$assert($database->query('SELECT status FROM scheduler_runs ORDER BY id DESC LIMIT 1')->fetchColumn() === 'failed', 'Thrown task failures are recorded in history.');
$staleRun = \TinyCat\Core\Tasks\History::start('cleanup', ['mode' => 'cli', 'options' => ['cleanup_batch' => 500]]);
\TinyCat\Core\Tasks\Runner::run('cleanup', $runner, ['mode' => 'admin', 'actor_id' => 1, 'options' => ['cleanup_batch' => 500]]);
$assert($database->query('SELECT status FROM scheduler_runs WHERE id = ' . $staleRun)->fetchColumn() === 'interrupted', 'A new lock owner marks abandoned runs interrupted.');
$_GET = [];
\TinyCat\Http\Request::reset();
$queriesBefore = $database->prepared;
$model = \TinyCat\Core\Tasks\Administration::payload();
$assert($database->prepared - $queriesBefore === 3, 'Task listing uses count, page and one bulk latest-history query.');
$assert(count($model['items']) === 3 && $model['pagination']['total'] === 4, 'The normalized list includes registered tasks and durable run history.');
$html = \TinyCat\Core\Ui\Components::render('scheduler/list', $model);
$assert(str_contains($html, 'data-ajax-target="#scheduler-list"') && str_contains($html, '/api/scheduler/tasks/cleanup/runs'), 'The shared server component exposes run actions and the standard AJAX target.');
$extended = $model;
$extended['items'][] = ['name' => 'article_feeds', 'options' => ['source_limit' => 20], 'latest' => null, 'run_url' => '/api/scheduler/tasks/article_feeds/runs'];
$extended['runs'][0]['task'] = 'future.task';
$extendedHtml = \TinyCat\Core\Ui\Components::render('scheduler/list', $extended);
$assert(str_contains($extendedHtml, 'article_feeds') && str_contains($extendedHtml, 'future.task'), 'Task cards and historical runs render identifiers for additional module tasks without requiring a core icon or label mapping.');
$_GET = ['task' => 'cleanup', 'status' => 'failed'];
\TinyCat\Http\Request::reset();
$filtered = \TinyCat\Core\Tasks\Administration::payload();
$assert(count($filtered['runs']) === 1 && $filtered['runs'][0]['status'] === 'failed', 'Task and status filters constrain the history.');
$_GET = ['q' => 'task failed'];
\TinyCat\Http\Request::reset();
$searched = \TinyCat\Core\Tasks\Administration::payload();
$assert(count($searched['runs']) === 1 && $searched['runs'][0]['status'] === 'failed', 'The shared AJAX search toolbar searches run errors.');
$_GET = [];
\TinyCat\Http\Request::reset();

for ($index = 0; $index < 26; $index++) {
    $id = \TinyCat\Core\Tasks\History::start('feeds', ['mode' => 'http', 'options' => ['bot_limit' => 3]]);
    \TinyCat\Core\Tasks\History::finish($id, \TinyCat\Core\Tasks\Tasks::result('completed'), 1);
}
$_GET = ['per_page' => 10, 'page' => 2];
\TinyCat\Http\Request::reset();
$paged = \TinyCat\Core\Tasks\Administration::payload();
$assert(count($paged['runs']) === 10 && $paged['pagination']['page'] === 2 && $paged['navigation']['visible'], 'Cron history pagination returns a bounded page with navigation.');
$_GET = [];
\TinyCat\Http\Request::reset();

do {
    $month = (string) random_int(8000, 8999) . '/11';
    $directory = Paths::basePath('uploads/links/' . $month);
} while (file_exists(dirname($directory)));
mkdir($directory, 0700, true);
$files = [];
try {
    foreach (['orphan-a', 'orphan-b', 'stored', 'fresh'] as $name) {
        $url = '/uploads/links/' . $month . '/' . hash('sha1', $name) . '.webp';
        $files[$name] = Paths::basePath(ltrim($url, '/'));
        file_put_contents($files[$name], $name);
        if ($name !== 'fresh') { touch($files[$name], time() - 7200); }
        if ($name === 'stored') { $database->prepare('INSERT INTO social_links (image_url) VALUES (?)')->execute([$url]); }
    }
    $files['other'] = $directory . '/unrelated.txt';
    file_put_contents($files['other'], 'preserve');
    touch($files['other'], time() - 7200);
    $result = LinkImages::files()->cleanupOrphans(1, $month);
    $assert($result['changed'] <= 1 && $result['has_more'], 'A bounded directory visit may encounter a preserved file first, independent of filesystem order.');
    $result = LinkImages::files()->cleanupOrphans(1, $month);
    $assert($result['changed'] <= 1, 'Link image cleanup bounds inspection and deletion independently of references.');
    for ($attempt = 0; $attempt < 10 && $result['has_more']; $attempt++) { $result = LinkImages::files()->cleanupOrphans(1, $month); }
    $assert(!$result['has_more'], 'Link image cleanup resumes through preserved files and completes its bounded scan.');
    $assert(is_file($files['stored']) && is_file($files['fresh']) && is_file($files['other']), 'Referenced previews, new files and unrelated files survive cleanup.');
    $assert(!is_file($files['orphan-a']) && !is_file($files['orphan-b']), 'Old unreferenced previews are removed.');
    $assert(LinkImages::files()->cleanupOrphans(500, $month)['changed'] === 0, 'Repeated cleanup is idempotent.');
    try {
        LinkImages::files()->cleanupOrphans(500, '../');
        $assert(false, 'Path traversal must be rejected.');
    } catch (InvalidArgumentException) {
        $assert(true, 'Path traversal is rejected.');
    }
} finally {
    foreach ($files as $file) { if (is_file($file)) { unlink($file); } }
    rmdir($directory);
    rmdir(dirname($directory));
}
$id = \TinyCat\Core\Tasks\History::start('feeds', ['mode' => 'cli']);
\TinyCat\Core\Tasks\History::finish($id, \TinyCat\Core\Tasks\Tasks::result('failed', error: 'Feed history cleanup failed.'), 1);
$assert($database->query('SELECT error FROM scheduler_runs WHERE id = ' . $id)->fetchColumn() === 'Feed history cleanup failed.', 'Feed cleanup errors remain available in the scheduled run detail.');


$database->exec('ALTER TABLE bot_sources ADD COLUMN name TEXT');
$database->exec("UPDATE bot_sources SET name = 'Fixture feed', next_run_at = NULL WHERE id = 1");
$database->exec("INSERT INTO bot_source_runs (source_id, status, started_at) VALUES (1, 'running', '2026-01-01 00:00:00')");
$source = $database->query('SELECT * FROM bot_sources WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
$result = \TinyCat\Core\Tasks\Runner::run('feeds', $feedTask, ['mode' => 'admin', 'options' => ['source_id' => 1]]);
$parentId = (int) $database->query('SELECT MAX(id) FROM scheduler_runs')->fetchColumn();
$run = $database->query('SELECT * FROM bot_source_runs ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
$assert(!$result['ok'] && (int) $run['scheduler_run_id'] === $parentId && $run['status'] === 'error', 'A failed manual import is linked to the common scheduler run.');
$assert($database->query("SELECT status FROM bot_source_runs WHERE started_at = '2026-01-01 00:00:00'")->fetchColumn() === 'interrupted', 'A new feeds lock owner marks abandoned source imports interrupted.');
$detail = \TinyCat\Core\Tasks\Administration::runDetail($parentId);
$assert(!isset($detail['summary']['sources']) && $run['source_name'] === 'Fixture feed' && $run['error_stage'] === 'fetch' && $run['duration_ms'] !== null && $detail['details'] !== [] && !array_key_exists('sources', $detail), 'Scheduler details expose execution sources through canonical history and shared presentation sections.');
$listRow = \TinyCat\Core\Tasks\Repository::listing(['task' => 'feeds'], 1, 1)['runs'][0];
$listRun = \TinyCat\Core\Tasks\Resource::run($listRow);
$assert(!array_key_exists('summary_json', $listRow) && !array_key_exists('options_json', $listRow)
    && !str_contains(\TinyCat\Core\Tasks\Repository::LIST_COLUMNS, 'summary_json')
    && $listRun['summary'] === ['count' => $detail['summary']['count'], 'changed' => $detail['summary']['changed']], 'History lists load only the counters shown on each row.');
$html = \TinyCat\Core\Ui\Components::render('scheduler/run-detail', ['item' => $detail]);
$assert(str_contains($html, 'Fixture feed') && str_contains($html, 'Feed import failed.') && !str_contains($html, 'Feed could not be downloaded.'), 'The common run modal renders safe source diagnostics without raw exception details when debug is off.');
$lockResult = 0;
$before = (int) $database->query('SELECT COUNT(*) FROM bot_source_runs')->fetchColumn();
\TinyCat\Core\Tasks\Runner::run('feeds', $feedTask, ['mode' => 'admin', 'options' => ['source_id' => 1]]);
$assert((int) $database->query('SELECT COUNT(*) FROM bot_source_runs')->fetchColumn() === $before, 'A busy feeds lock prevents a second forced source import.');
$lockResult = 1;
$database->exec("CREATE TRIGGER reject_source_log BEFORE INSERT ON bot_source_runs FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'diagnostic write failed'; END");
$result = \TinyCat\Core\Tasks\Runner::run('feeds', $feedTask, ['mode' => 'admin', 'options' => ['source_id' => 1]]);
$assert(!$result['ok'], 'Diagnostic storage failures propagate to the common scheduler result.');
$database->exec('DROP TRIGGER reject_source_log');

$captured = null;
$canonical = \TinyCat\Core\Tasks\Runner::run('feeds', static function (array $context) use (&$captured): array {
    $captured = $context;
    return \TinyCat\Core\Tasks\Tasks::result('failed', 2, 1, details: ['diagnostic' => 'fixture'], error: 'Canonical failure', results: [['changed' => 99, 'error' => 'Nested detail']]);
}, ['mode' => 'http', 'options' => ['bot_limit' => '999']]);
$record = $database->query('SELECT * FROM scheduler_runs ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
$assert($captured['options'] === ['bot_limit' => 100] && json_decode($record['options_json'], true) === $captured['options'], 'The runner normalizes options before both execution and history.');
$assert(\TinyCat\Core\Tasks\History::summary($record) === $canonical['summary']
    && json_decode($record['summary_json'], true) === ['diagnostic' => 'fixture'] && $record['error'] === 'Canonical failure', 'History stores the prepared summary and canonical error without interpreting nested results.');
$assert($canonical['changed'] === 1 && $canonical['summary']['changed'] === 1, 'Nested task details cannot replace the canonical change count.');
$assert($captured['scheduler_run_id'] === (int) $record['id'], 'The normalized context links task diagnostics to their parent run.');
$cli = \TinyCat\Core\Tasks\Tasks::context('feeds', ['mode' => 'cli', 'options' => ['bot_limit' => 999]]);
$assert($cli['options'] === $captured['options'], 'CLI and HTTP use identical effective limits.');
$targeted = \TinyCat\Core\Tasks\Tasks::context('feeds', ['mode' => 'admin', 'options' => ['source_id' => '1', 'bot_limit' => 99]]);
$assert($targeted['options'] === ['bot_limit' => 1, 'source_id' => 1], 'Manual source imports record an effective one-source limit.');
$cleanup = \TinyCat\Core\Tasks\Tasks::context('cleanup', ['options' => ['cleanup_batch' => 7]]);
$assert($cleanup['options'] === ['cleanup_batch' => 1000], 'Cleanup records the supported batch actually used for an unsupported request.');
$before = (int) $database->query('SELECT COUNT(*) FROM scheduler_runs')->fetchColumn();
$invalid = \TinyCat\Core\Tasks\Runner::run('feeds', $runner, ['options' => ['source_id' => 1]]);
$assert(!$invalid['ok'] && (int) $database->query('SELECT COUNT(*) FROM scheduler_runs')->fetchColumn() === $before, 'A source selector outside administrator mode is rejected before execution or history.');
$invalid = \TinyCat\Core\Tasks\Runner::run('cleanup', $runner, ['options' => ['cleanup_batch' => []]]);
$assert(!$invalid['ok'], 'Malformed option values cannot be silently converted into a batch size.');
$invalid = \TinyCat\Core\Tasks\Runner::run('cleanup', static fn (): array => ['ok' => true], []);
$assert(!$invalid['ok'] && $database->query('SELECT status FROM scheduler_runs ORDER BY id DESC LIMIT 1')->fetchColumn() === 'failed', 'A malformed callback result is recorded as a failed execution.');
$notDue = \TinyCat\Core\Tasks\Runner::run('cleanup', static fn (): array => \TinyCat\Core\Tasks\Tasks::result('not_due'), []);
$lockResult = 0;
$busy = \TinyCat\Core\Tasks\Runner::run('cleanup', $runner, []);
$lockResult = 1;
$assert(array_keys($canonical) === array_keys($notDue) && array_keys($busy) === array_keys($notDue), 'Failure, not-due and busy results use the same execution envelope.');
$assert($notDue['count'] === 0 && $notDue['changed'] === 0 && $busy['skipped'], 'Non-executed work reports zero processed and changed items.');
$checkpointId = \TinyCat\Core\Tasks\History::start('cleanup', []);
\TinyCat\Core\Tasks\History::checkpoint($checkpointId, ['checkpoint' => ['next_task' => 'fixture_part', 'last_completed_start' => time()]]);
$deferred = \TinyCat\Core\Tasks\Runner::run('cleanup', \TinyCat\Core\Tasks\Tasks::definitions()['cleanup']['runner'], ['mode' => 'http', 'options' => ['cleanup_batch' => 7]]);
$deferredRecord = $database->query('SELECT * FROM scheduler_runs ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
$assert($deferred['status'] === 'not_due' && $deferred['count'] === 0 && $deferred['changed'] === 0 && $deferred['summary']['tasks'] === [], 'The real cleanup adapter normalizes a not-due run without executing maintenance.');
$assert(json_decode($deferredRecord['options_json'], true) === ['cleanup_batch' => 1000], 'The real cleanup run records its effective supported batch.');

$latest = \TinyCat\Core\Tasks\History::latestFor(['cleanup', 'feeds', 'missing']);
$assert($latest['cleanup']['id'] === $deferredRecord['id'] && !isset($latest['missing']), 'Bulk latest history keeps the greatest ID for each task and omits missing tasks.');
$successful = \TinyCat\Core\Tasks\History::lastSuccessfulFor(['cleanup', 'feeds']);
$assert(isset($successful['cleanup']), 'Bulk health history includes meaningful successful work.');
$assert(\TinyCat\Core\Tasks\History::latestFor([]) === [] && \TinyCat\Core\Tasks\History::lastSuccessfulFor([]) === [], 'Empty task selections require no history query.');

$registered = \TinyCat\Core\Modules\Resources::registries();
$normalizations = 0; $observed = null; $lockName = '';
$database->advisoryLock = static function (string $name) use (&$lockName): int { $lockName = $name; return 1; };
$taskId = 'fixture.task_with_long_identifier_12345';
$fixture = new \TinyCat\Core\Modules\ScheduledTask($taskId, static function (array $context) use (&$observed): array {
    $observed = $context['options']['batch'];
    return \TinyCat\Core\Tasks\Tasks::result('completed');
}, options: ['batch' => 1], normalize: static function (array $options) use (&$normalizations): array {
    $normalizations++; $options['batch']++; return $options;
}, healthAge: static fn (): int => 3600, batchOption: 'batch');
try {
    \TinyCat\Core\Modules\Resources::configureRegistries(new \TinyCat\Core\Modules\Registries(['fixture' => new \TinyCat\Core\Modules\Contributions(tasks: [$fixture])]));
    $execution = \TinyCat\Core\Tasks\Execution::run($taskId);
    $assert($execution['ok'] && $normalizations === 1 && $observed === 2, 'Execution normalizes exactly once even for a non-idempotent owner callback.');
    $assert(strlen($lockName) <= 64, 'Long valid task IDs fit the MySQL advisory lock name limit.');
    $queriesBefore = $database->prepared;
    $health = \TinyCat\Core\Tasks\Health\Checks::scheduler();
    $assert($health['metrics'][$taskId] === 'ok', 'Bulk health checks recognize a completed contributed task.');
    $assert($database->prepared - $queriesBefore === 2, 'Scheduler health uses two bulk queries independently of task-specific probes.');
    $match = new ReflectionMethod(\TinyCat\Http\Router::class, 'routeMatch');
    $route = '/api/scheduler/tasks/{task:' . \TinyCat\Core\Modules\ScheduledTask::ID_PATTERN . '}/runs';
    $assert($match->invoke(null, $route, '/api/scheduler/tasks/' . $taskId . '/runs')['task'] === $taskId, 'The real router accepts dotted, underscored and numeric task IDs.');
    $beforeRelease = $releases;
    $database->exec("CREATE TRIGGER reject_history_finish BEFORE UPDATE ON scheduler_runs FOR EACH ROW BEGIN IF NEW.task = '" . $taskId . "' AND NEW.status = 'completed' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fixture history failure'; END IF; END");
    $failed = \TinyCat\Core\Tasks\Execution::run($taskId);
    $assert(!$failed['ok'] && $releases === $beforeRelease + 1, 'A final history write failure reports failure and releases the lock.');
    $database->exec('DROP TRIGGER reject_history_finish');
    $assert(\TinyCat\Core\Tasks\History::latest($taskId)['status'] === 'failed', 'History records failure when the completion write fails.');
} finally { \TinyCat\Core\Modules\Resources::configureRegistries($registered); }

foreach (['invalid', 1.5, true, null] as $invalidDefault) {
    $rejected = false;
    try { new \TinyCat\Core\Modules\ScheduledTask('invalid-default', $runner, options: ['batch' => $invalidDefault]); }
    catch (InvalidArgumentException) { $rejected = true; }
    $assert($rejected, 'Noninteger defaults fail at registration, before invoking a task.');
}

foreach (['all', str_repeat('a', 41)] as $invalidTask) {
    $rejected = false;
    try { new \TinyCat\Core\Modules\ScheduledTask($invalidTask, $runner); }
    catch (InvalidArgumentException) { $rejected = true; }
    $assert($rejected, 'Registration rejects reserved and oversized task IDs.');
}

$originalRegistrations = \TinyCat\Core\Modules\Resources::registries();
$callbackCalls = 0;
$never = static function () use (&$callbackCalls): array { $callbackCalls++; throw new RuntimeException('Runtime callback evaluated while building presentation.'); };
$neverHealth = static function () use (&$callbackCalls): ?int { $callbackCalls++; throw new RuntimeException('Health callback evaluated while building presentation.'); };
$custom = new \TinyCat\Core\Modules\ScheduledTask('fixture.import', $never, ['batch' => 7], ['icon' => 'rss', 'title' => 'cron.task', 'schedule' => 'health.schedule_short'], normalize: $never, healthAge: $neverHealth, details: $never, optionLabels: ['batch' => 'cron.options.bot_limit']);
$lookups = \TinyCat\Core\Tasks\ServiceProvider::contributions()->componentLookups;
try {
    $bundle = new \TinyCat\Core\Modules\Contributions(tasks: [$custom], componentLookups: $lookups);
    $registrations = new \TinyCat\Core\Modules\Registries(['fixture.owner' => $bundle]);
    $assert($callbackCalls === 0 && $registrations->owner('component-lookup', 'scheduler.tasks') === 'fixture.owner', 'Task presentation catalogs register lazily with explicit ownership.');
    \TinyCat\Core\Modules\Resources::configureRegistries($registrations);
    $presentationQueries = $database->prepared;
    $presentation = \TinyCat\Core\Tasks\Presentation::tasks();
    $assert(array_keys($presentation) === ['fixture.import'] && $presentation['fixture.import']['icon'] === 'rss' && $presentation['fixture.import']['title'] === ['t' => 'cron.task'], 'Presentation follows an arbitrary registered task instead of a fixed task list.');
    $assert(\TinyCat\Core\Tasks\Presentation::options()['fixture.import:batch']['label'] === ['t' => 'cron.options.bot_limit'], 'Parameter labels are scoped to the task that registered them.');
    $customHtml = \TinyCat\Core\Ui\Components::withFreshTemplates(static fn (): string => \TinyCat\Core\Ui\Components::render('scheduler/task-row', ['task' => ['name' => 'fixture.import', 'options' => ['batch' => 7], 'latest' => null, 'run_url' => '/api/scheduler/tasks/fixture.import/runs']]));
    $assert(str_contains($customHtml, '#rss') && str_contains($customHtml, \TinyCat\Support\Localization::t('cron.task')), 'Initial HTML uses the registered icon and translated title.');
    $clientDefinitions = \TinyCat\Support\ClientAssets::withBuildCache(static fn (): array => \TinyCat\Support\ClientAssets::definitions('/admin/cron'));
    $encoded = json_encode($clientDefinitions, JSON_THROW_ON_ERROR);
    $assert(str_contains($encoded, 'fixture.import') && !str_contains($encoded, '"catalog":"scheduler.tasks"'), 'Client components receive the resolved registration data rather than a second lookup mechanism.');
    $assert($callbackCalls === 0 && $database->prepared === $presentationQueries, 'Building task presentation performs no SQL and invokes no runner, normalizer or detail callback.');
    \TinyCat\Core\Modules\Resources::configureRegistries(new \TinyCat\Core\Modules\Registries(['fixture.owner' => new \TinyCat\Core\Modules\Contributions(componentLookups: $lookups)]));
    $assert(\TinyCat\Core\Tasks\Presentation::tasks() === [], 'Removing a task registration removes its presentation metadata.');
    $historical = \TinyCat\Core\Ui\Components::withFreshTemplates(static fn (): string => \TinyCat\Core\Ui\Components::render('scheduler/task-row', ['task' => ['name' => 'fixture.import', 'options' => [], 'latest' => null, 'run_url' => '/api/scheduler/tasks/fixture.import/runs']]));
    $assert(str_contains($historical, '#clock') && str_contains($historical, 'fixture.import'), 'Unknown historical tasks retain a safe generic icon and literal identifier.');
} finally { \TinyCat\Core\Modules\Resources::configureRegistries($originalRegistrations); }

// Zero affected rows may mean an idempotent checkpoint, but never silent loss.
$checkpointId = \TinyCat\Core\Tasks\History::start('fixture.checkpoint', []);
$progress = ['checkpoint' => ['cursor' => 'next']];
\TinyCat\Core\Tasks\History::checkpoint($checkpointId, $progress);
\TinyCat\Core\Tasks\History::checkpoint($checkpointId, $progress);
$assert(\TinyCat\Core\Tasks\History::lastCheckpoint('fixture.checkpoint') === $progress, 'An identical checkpoint succeeds even when MySQL reports zero changed rows.');
\TinyCat\Core\Tasks\History::finish($checkpointId, \TinyCat\Core\Tasks\Tasks::result('completed'), 1);
foreach ([$checkpointId, 2147483647] as $invalidId) {
    $rejected = false;
    try { \TinyCat\Core\Tasks\History::checkpoint($invalidId, $progress); } catch (LogicException) { $rejected = true; }
    $assert($rejected, 'Checkpoint writes reject completed and absent run IDs instead of silently succeeding.');
}

// Source details are read lazily from the linked rows, not copied into scheduler history.
$historicalBefore = \TinyCat\Core\Tasks\Administration::runDetail($parentId);
$database->exec("UPDATE bot_sources SET name='Renamed' WHERE id=1");
$database->exec("UPDATE bot_source_runs SET started_at='2000-01-01' WHERE scheduler_run_id=" . $parentId);
$database->exec('CREATE TABLE IF NOT EXISTS bot_feed_history (bot_user_id INT, feed_hash VARCHAR(64), created_at DATETIME)');
$database->exec('ALTER TABLE bot_sources ADD feed_hash VARCHAR(64)');
$pruned = (\TinyCat\Social\Bots\FeedStore::retention()->run)(500);
$assert(empty($pruned['error']) && $pruned['changed'] > 0, 'Retention prunes old unlinked diagnostics.');
$historicalAfter = \TinyCat\Core\Tasks\Administration::runDetail($parentId);
$assert($historicalBefore['details'] === $historicalAfter['details'] && !isset($historicalAfter['summary']['sources']), 'Linked source diagnostics survive source renames and retention.');
$largeId = \TinyCat\Core\Tasks\History::start('fixture.large', []);
\TinyCat\Core\Tasks\History::checkpoint($largeId, ['checkpoint' => ['cursor' => 42]]);
$large = \TinyCat\Core\Tasks\History::finish($largeId, \TinyCat\Core\Tasks\Tasks::result('completed', 3, 2, details: ['data' => str_repeat('x', 70000)]), 5);
$assert($large['ok'] && $large['summary']['diagnostics_truncated'] && $large['summary']['changed'] === 2
    && \TinyCat\Core\Tasks\History::lastCheckpoint('fixture.large')['checkpoint']['cursor'] === 42, 'Oversized optional diagnostics cannot lose counters, state or committed success.');
$contradictory = \TinyCat\Core\Tasks\Runner::run('cleanup', static function (): array {
    $value = \TinyCat\Core\Tasks\Tasks::result('has_more', 3, 2, true);
    $value['summary'] = ['count' => 999, 'changed' => 998, 'has_more' => false, 'owner' => 'retained'];
    return $value;
}, []);
$persisted = \TinyCat\Core\Tasks\History::summary(\TinyCat\Core\Tasks\History::latest('cleanup'));
$assert($contradictory['summary'] === $persisted && $persisted === ['count' => 3, 'changed' => 2, 'has_more' => true, 'owner' => 'retained'], 'Conflicting summary counters normalize to the validated top-level result in both API and history.');

// Isolated maintenance owners exercise full traversal without production files or tables.
$original = \TinyCat\Core\Modules\Resources::registries();
$fullCalls = 0; $more = false; $throw = false; $seenNext = null; $seenCursors = [];
$maintenance = new \TinyCat\Core\Modules\MaintenanceTask('fixture_part', static function (int $batch, array $checkpoint) use (&$fullCalls, &$more, &$throw, &$seenNext, &$seenCursors): array {
    $fullCalls++;
    $seenCursors[] = $checkpoint['cursor'] ?? 0;
    $seenNext = \TinyCat\Core\Tasks\History::lastCheckpoint('cleanup')['checkpoint']['next_task'];
    if ($throw) { throw new RuntimeException('fixture part failure'); }
    return ['changed' => 0, 'has_more' => $more, 'checkpoint' => ['cursor' => ($checkpoint['cursor'] ?? 0) + 1]];
});
try {
    \TinyCat\Core\Modules\Resources::configureRegistries(new \TinyCat\Core\Modules\Registries(['fixture' => new \TinyCat\Core\Modules\Contributions(tasks: [\TinyCat\Core\Tasks\Cleanup\Task::scheduledTask()], maintenance: [$maintenance])]));
    // Seed old legacy settings: the first full run must retire their authority.
    (new ReflectionProperty(\TinyCat\Core\Settings\Store::class, 'settings'))->setValue(null, ['cron.cleanup_last_run' => time() + 86400, 'cron.cleanup_next_task' => 'obsolete']);
    $database->exec("DELETE FROM scheduler_runs WHERE task = 'cleanup'");
    $database->exec("CREATE TRIGGER reject_cleanup_finish BEFORE UPDATE ON scheduler_runs FOR EACH ROW BEGIN IF NEW.task = 'cleanup' AND NEW.status = 'completed' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fixture finish failure'; END IF; END");
    $completionFailure = \TinyCat\Core\Tasks\Execution::run('cleanup');
    $database->exec('DROP TRIGGER reject_cleanup_finish');
    $checkpoint = \TinyCat\Core\Tasks\History::lastCheckpoint('cleanup');
    $assert(!$completionFailure['ok'] && $checkpoint['checkpoint']['last_completed_start'] >= time() - 5 && $seenNext === 'fixture_part', 'Full cleanup persists successor before work and completion before finalization.');
    $assert(\TinyCat\Core\Tasks\Execution::run('cleanup')['tasks']['cleanup']['status'] === 'not_due' && $fullCalls === 1, 'A crash after durable completion cannot repeat full cleanup during its hourly interval.');
    $database->exec("UPDATE scheduler_runs SET summary_json = JSON_SET(summary_json, '$.checkpoint.last_completed_start', 0) WHERE task = 'cleanup' AND JSON_EXTRACT(summary_json, '$.checkpoint') IS NOT NULL");
    // New authoritative state must defeat a future-valued stale setting.
    (new ReflectionProperty(\TinyCat\Core\Settings\Store::class, 'settings'))->setValue(null, ['cron.cleanup_last_run' => time() + 86400, 'cron.cleanup_next_task' => 'obsolete']);
    $more = true;
    $assert(\TinyCat\Core\Tasks\Execution::run('cleanup')['tasks']['cleanup']['status'] === 'has_more', 'Authoritative progress ignores legacy settings; has_more remains immediately runnable.');
    $assert(\TinyCat\Core\Tasks\Execution::run('cleanup')['tasks']['cleanup']['status'] === 'has_more' && $fullCalls === 3, 'Partial traversal activity does not advance the complete traversal interval.');
    $assert($seenCursors === [0, 1, 2] && \TinyCat\Core\Tasks\History::lastCheckpoint('cleanup')['checkpoint']['maintenance']['fixture_part']['cursor'] === 3, 'New cleanup runs resume owner progress from durable history, including failed finalization.');
    $throw = true;
    $assert(!\TinyCat\Core\Tasks\Execution::run('cleanup')['ok'] && \TinyCat\Core\Tasks\History::lastCheckpoint('cleanup')['checkpoint']['last_completed_start'] === 0, 'Failed maintenance retains the successor without a false completion marker.');
    $assert(\TinyCat\Core\Tasks\History::lastCheckpoint('cleanup')['checkpoint']['maintenance']['fixture_part']['cursor'] === 3, 'A failed owner batch preserves its last successful checkpoint for retry.');
    $database->exec("UPDATE scheduler_runs SET summary_json = JSON_SET(summary_json, '$.checkpoint.last_completed_start', 'invalid') WHERE task = 'cleanup' AND JSON_EXTRACT(summary_json, '$.checkpoint') IS NOT NULL");
    $assert(!\TinyCat\Core\Tasks\Execution::run('cleanup')['ok'], 'Invalid cleanup checkpoint cannot silently reactivate legacy settings.');
} finally { \TinyCat\Core\Modules\Resources::configureRegistries($original); }

// Real MySQL locks, including our own connection, exclude recovery regardless of age.
$database->advisoryLock = null; $database->advisoryRelease = null;
$ownLock = \TinyCat\Core\Tasks\Runner::lockName('fixture.live');
\TinyCat\Database\Connection::value('SELECT GET_LOCK(?, 0)', [$ownLock]);
$liveId = \TinyCat\Core\Tasks\History::start('fixture.live', []);
$database->exec("UPDATE scheduler_runs SET started_at = '2000-01-01 00:00:00' WHERE id = " . $liveId);
\TinyCat\Core\Tasks\History::recover(500);
$assert(\TinyCat\Core\Tasks\History::latest('fixture.live')['status'] === 'running', 'Recovery never interrupts or reentrantly acquires its own live lock.');
\TinyCat\Core\Tasks\History::start('fixture.orphan', []);
$recoverPage = \TinyCat\Core\Tasks\History::retention()->run;
$page = $recoverPage(1, []);
$assert($page['has_more'] && $page['checkpoint'] === ['after_task' => 'fixture.live'], 'A live first task leaves a resumable recovery cursor.');
$page = $recoverPage(1, $page['checkpoint']);
$assert($page['checkpoint'] === [] && \TinyCat\Core\Tasks\History::latest('fixture.orphan')['status'] === 'interrupted'
    && \TinyCat\Core\Tasks\History::latest('fixture.live')['status'] === 'running', 'A batch of one reaches the orphan without disturbing the live owner and resets at the end.');
\TinyCat\Database\Connection::value('SELECT RELEASE_LOCK(?)', [$ownLock]);
$assert(\TinyCat\Database\Connection::value('SELECT IS_USED_LOCK(?)', [$ownLock]) === null, 'Recovery did not increment the reentrant lock reference count.');
$database->advisoryLock = static fn (): int => 0;
\TinyCat\Core\Tasks\History::recover(500);
$assert(\TinyCat\Core\Tasks\History::latest('fixture.live')['status'] === 'running', 'Losing the race to acquire a free task lock prevents recovery writes.');
$database->advisoryLock = null;
\TinyCat\Core\Tasks\History::recover(500);
$orphan = \TinyCat\Core\Tasks\History::latest('fixture.live');
$assert($orphan['status'] === 'interrupted' && $orphan['finished_at'] === null, 'Orphan recovery without another execution preserves unknown termination time.');

// At most three protected state rows per task, even when its module is absent.
$database->exec("DELETE FROM scheduler_runs");
foreach (['completed', 'completed', 'has_more', 'has_more', 'failed', 'not_due', 'failed', 'failed'] as $i => $status) {
    \TinyCat\Database\Connection::insert('scheduler_runs', ['task' => 'removed.owner', 'mode' => 'cli', 'status' => $status, 'started_at' => '2000-01-01 00:00:00', 'options_json' => '{}', 'summary_json' => json_encode(in_array($i, [4, 6], true) ? ['checkpoint' => ['cursor' => $i]] : [])]);
}
$database->exec("UPDATE scheduler_runs SET summary_json = '{broken' WHERE task = 'removed.owner' ORDER BY id DESC LIMIT 1");
$assert(\TinyCat\Core\Tasks\History::lastCheckpoint('removed.owner')['checkpoint']['cursor'] === 6, 'A malformed historical diagnostic does not hide the latest checkpoint.');
$cleanupRetention = \TinyCat\Core\Tasks\History::retention();
$secondConnection = new PDO($testDatabaseConfig['dsn'], $testDatabaseConfig['user'], $testDatabaseConfig['password'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$secondLock = \TinyCat\Core\Tasks\Runner::lockName('fixture.other_live');
$acquire = $secondConnection->prepare('SELECT GET_LOCK(?, 0)'); $acquire->execute([$secondLock]);
$otherId = \TinyCat\Core\Tasks\History::start('fixture.other_live', []);
$database->exec("UPDATE scheduler_runs SET started_at = '2000-01-01 00:00:00' WHERE id = " . $otherId);
$retained = ($cleanupRetention->run)(500);
$assert(\TinyCat\Core\Tasks\History::latest('fixture.other_live')['status'] === 'running', 'Retention and recovery preserve even very old running work owned by another connection.');
$release = $secondConnection->prepare('SELECT RELEASE_LOCK(?)'); $release->execute([$secondLock]);
$database->exec('DELETE FROM scheduler_runs WHERE id = ' . $otherId);
$assert($retained['changed'] === 5 && (int) $database->query('SELECT COUNT(*) FROM scheduler_runs')->fetchColumn() === 3, 'Retention protects only newest completed, has_more and checkpoint states for an inactive owner.');
$assert(\TinyCat\Core\Tasks\History::lastCheckpoint('removed.owner')['checkpoint']['cursor'] === 6, 'Newer failed and not_due records cannot displace the protected checkpoint.');

echo "PASS scheduled cache and preview file cleanup ({$checks} checks)\n";
