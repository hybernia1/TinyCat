<?php
declare(strict_types=1);

require_once __DIR__ . '/../../support/mysql.php';

$systemDb = \tinycat_test_database($databasePath);
[$status, $installation] = $request('GET', '/api/installation');
$assert($status === 404 && $installation['code'] === 'not_found' && $installation['data'] === null, 'Installed sites do not expose setup status.');
[$status] = $request('POST', '/api/installation/steps/language', ['locale' => 'en']);
$assert($status === 404, 'Installed setup endpoints are hidden even without a CSRF token.');
[$status, $locked] = $request('POST', '/api/installation/steps/language', ['locale' => 'en'], '', $csrf);
$assert($status === 404 && $locked['code'] === 'not_found', 'Installed sites hide setup writes even with a valid CSRF token.');
$systemDb->exec("DELETE FROM settings WHERE setting_key = 'cron.token'");
[$status, $unconfigured] = $request('GET', '/api/scheduler/health', null, '', ['X-Forwarded-Proto' => 'https']);
$assert($status === 503 && $unconfigured['code'] === 'scheduler_not_configured', 'Scheduler authorization requires an explicitly configured token.');
[$status, $schedulerPage] = $exportRequest('/admin/cron', 'GET', ['X-Test-Role' => 'admin']);
$assert($status === 200 && (int) $systemDb->query("SELECT COUNT(*) FROM settings WHERE setting_key = 'cron.token'")->fetchColumn() === 0, 'Viewing scheduler settings does not create a token over GET.');
$assert(str_contains($schedulerPage, 'data-scheduler-view') && !str_contains($schedulerPage, 'data-scheduler-token') && str_contains($schedulerPage, 'data-modal-url="/api/scheduler/configuration"'), 'The task page keeps connection details out of initial HTML and exposes an on-demand resource action.');
foreach (['' => 401, 'user' => 403] as $role => $expectedStatus) {
    [$status] = $request('GET', '/api/scheduler/configuration', null, $role);
    $assert($status === $expectedStatus, 'Only administrators may read scheduler connection credentials.');
}
foreach (['', 'user'] as $role) {
    [$catalogStatus] = $request('GET', '/api/modules/catalog', null, $role);
    $assert(in_array($catalogStatus, [401, 403], true), 'Remote module catalog is administrator-only.');
    [$installStatus] = $request('POST', '/api/modules/catalog/install', ['id' => 'fixture.notes', 'version' => '1.0.0', 'revision' => str_repeat('a', 64)], $role, $csrf);
    $assert(in_array($installStatus, [401, 403], true), 'Remote module installation is administrator-only.');
}
[$catalogCsrf] = $request('POST', '/api/modules/catalog/install', ['id' => 'fixture.notes', 'version' => '1.0.0', 'revision' => str_repeat('a', 64)], 'admin');
$assert($catalogCsrf === 403, 'Remote module installation requires CSRF before any download.');
[$status, $configuration] = $request('GET', '/api/scheduler/configuration', null, 'admin');
$assert($status === 200 && $configuration['data']['token'] === '' && (int) $systemDb->query("SELECT COUNT(*) FROM settings WHERE setting_key = 'cron.token'")->fetchColumn() === 0, 'Opening connection details is read-only and never creates credentials.');
$assert(array_column($configuration['data']['tasks'], 'id') === ['feeds', 'cleanup', 'site-health'] && !isset($configuration['data']['tasks'][0]['title_label']), 'Connection resources expose canonical task IDs and commands while captions stay in owner catalogs.');
[$status, $createdToken] = $request('POST', '/api/scheduler/tokens', [], 'admin', $csrf);
$token = $createdToken['data']['token'];
$assert($status === 201 && strlen($token) === 64, 'Scheduler credentials are created explicitly through the admin API.');
foreach ([[], ['Authorization' => 'Bearer invalid'], ['X-TinyCat-Cron' => $token]] as $headers) {
    [$status] = $request('GET', '/api/scheduler/health', null, 'admin', $headers + ['X-Forwarded-Proto' => 'https']);
    $assert($status === 401, 'A session or a nonstandard token header cannot replace Bearer authorization.');
}
[$status] = $request('GET', '/api/scheduler/health?bearer=' . $token, null, '', ['X-Forwarded-Proto' => 'https']);
$assert($status === 401, 'Query-string credentials are not accepted.');
$plainBearer = ['Authorization' => 'Bearer ' . $token];
foreach (['GET' => '/api/scheduler/health', 'POST' => '/api/scheduler/executions'] as $method => $endpoint) {
    [$status, $insecure] = $request($method, $endpoint, null, '', $plainBearer);
    $assert($status === 426 && $insecure['code'] === 'scheduler_https_required', 'Both Bearer transports require HTTPS before execution.');
}
$bearer = $plainBearer + ['X-Forwarded-Proto' => 'https'];
$before = (int) $systemDb->query('SELECT COUNT(*) FROM scheduler_runs')->fetchColumn();
[$status, $health] = $request('GET', '/api/scheduler/health', null, '', $bearer);
$assert($status === 200 && $health['code'] === 'scheduler_healthy' && $health['data']['available_tasks'] === ['feeds', 'cleanup', 'site-health'], 'Authenticated scheduler health uses the standard resource envelope.');
$assert((int) $systemDb->query('SELECT COUNT(*) FROM scheduler_runs')->fetchColumn() === $before, 'Health checks never execute tasks.');
[$status, $invalid] = $request('POST', '/api/scheduler/executions', ['task' => 'unknown'], '', $bearer);
$assert($status === 400, 'Unknown scheduler tasks fail before execution.');
[$status] = $request('POST', '/api/scheduler/executions', ['task' => 'all', 'options' => ['unknown' => 1]], '', $bearer);
$assert($status === 400 && (int) $systemDb->query('SELECT COUNT(*) FROM scheduler_runs')->fetchColumn() === $before, 'All task options are validated before starting any selected task.');
[$status] = $request('POST', '/api/scheduler/executions', ['options' => 'invalid'], '', $bearer);
$assert($status === 422, 'Malformed task options use standard validation errors.');
[$status, $execution] = $request('POST', '/api/scheduler/executions', ['task' => 'all'], '', $bearer + ['X-Test-Scheduler-Lock' => '0']);
$assert($status === 200 && $execution['code'] === 'scheduler_run_finished' && $execution['data']['tasks']['feeds']['status'] === 'already_running' && $execution['data']['tasks']['cleanup']['status'] === 'already_running', 'Bearer execution shares task locks and requires no browser CSRF token.');
$beforeLegacyRequest = (int) $systemDb->query('SELECT COUNT(*) FROM scheduler_runs')->fetchColumn();
$legacyContext = stream_context_create(['http' => [
    'method' => 'POST', 'header' => "Accept: text/html\r\nAuthorization: Bearer {$token}\r\n",
    'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 10,
]]);
file_get_contents('http://' . $address . '/scheduled-tasks.php', false, $legacyContext);
$legacyHeaders = http_get_last_response_headers() ?? [];
$assert(preg_match('/\s404\s/', $legacyHeaders[0] ?? '') === 1
    && (int) $systemDb->query('SELECT COUNT(*) FROM scheduler_runs')->fetchColumn() === $beforeLegacyRequest, 'The CLI script is not an HTTP task endpoint.');
[$status] = $request('GET', '/api/scheduler/executions', null, '', $bearer);
$assert($status === 405, 'Scheduler runs cannot mutate state over GET.');
$basic = ['Authorization' => 'Basic ' . base64_encode('scheduler:' . $token), 'X-Forwarded-Proto' => 'https'];
[$status] = $request('GET', '/api/scheduler/triggers/cleanup', null, '', ['Authorization' => $basic['Authorization']]);
$assert($status === 426, 'Web-cron credentials require HTTPS.');
foreach ([[], ['Authorization' => 'Basic invalid'], ['Authorization' => 'Basic ' . base64_encode('scheduler:wrong')], $bearer] as $headers) {
    [$status] = $request('GET', '/api/scheduler/triggers/cleanup?bearer=' . $token, null, '', $headers + ['X-Forwarded-Proto' => 'https']);
    $assert($status === 401, 'Web-cron requires valid Basic credentials, independently of query tokens and Bearer credentials.');
}
$before = (int) $systemDb->query('SELECT COUNT(*) FROM scheduler_runs')->fetchColumn();
[$status, $body, $headers] = $exportRequest('/api/scheduler/triggers/cleanup', 'HEAD', $basic);
$assert($status === 200 && $body === '' && str_contains($headers['cache-control'], 'no-store'), 'Hosting HEAD probes authenticate without a response body or cacheable result.');
$assert((int) $systemDb->query('SELECT COUNT(*) FROM scheduler_runs')->fetchColumn() === $before, 'Hosting HEAD probes never execute tasks.');
foreach (['all', 'unknown'] as $task) {
    [$status] = $request('GET', '/api/scheduler/triggers/' . $task, null, '', $basic);
    $assert($status === 404, 'Web-cron URLs select exactly one registered task.');
}
[$status, $execution] = $request('GET', '/api/scheduler/triggers/cleanup?task=feeds&options[cleanup_batch]=1', null, '', $basic + ['X-Test-Scheduler-Lock' => '0']);
$assert($status === 200 && $execution['data']['selected_task'] === 'cleanup' && $execution['data']['tasks']['cleanup']['status'] === 'already_running', 'Web-cron uses shared execution locks and selects the task from its fixed URL.');
$checkpoint = json_encode(['checkpoint' => ['next_task' => 'temporary_files', 'last_completed_start' => time()]], JSON_THROW_ON_ERROR);
$systemDb->prepare("INSERT INTO scheduler_runs (task, mode, status, started_at, options_json, summary_json) VALUES ('cleanup', 'cli', 'completed', NOW(), '{}', ?)")->execute([$checkpoint]);
foreach (['' => 500, '?cleanup_batch=500' => 500, '?cleanup_batch=1000' => 1000, '?cleanup_batch=2500' => 2500, '?cleanup_batch=5000' => 5000, '?cleanup_batch=99999' => 1000, '?batch=5000' => 5000, '?batch=2500' => 2500] as $query => $expectedBatch) {
    [$status, $execution] = $request('GET', '/api/scheduler/triggers/cleanup' . $query, null, '', $basic);
    $storedOptions = json_decode((string) $systemDb->query("SELECT options_json FROM scheduler_runs WHERE task='cleanup' ORDER BY id DESC LIMIT 1")->fetchColumn(), true);
    $assert($status === 200 && $execution['data']['tasks']['cleanup']['status'] === 'not_due' && $storedOptions['cleanup_batch'] === $expectedBatch, 'Web-cron forwards and normalizes the requested batch while respecting the cleanup interval.');
}
foreach (['' => 20, '?batch=50' => 50, '?bot_limit=30' => 30, '?batch=1000' => 100, '?batch=0' => 1] as $query => $expectedBatch) {
    [$status] = $request('GET', '/api/scheduler/triggers/feeds' . $query, null, '', $basic);
    $storedOptions = json_decode((string) $systemDb->query("SELECT options_json FROM scheduler_runs WHERE task='feeds' ORDER BY id DESC LIMIT 1")->fetchColumn(), true);
    $assert($status === 200 && $storedOptions['bot_limit'] === $expectedBatch, 'Feed web-cron shares batch defaults, aliases and limits with normal execution.');
}
$beforeInvalid = (int) $systemDb->query('SELECT COUNT(*) FROM scheduler_runs')->fetchColumn();
foreach (['abc', '', '1.5', '5000%26force=1', '%5B5000%5D'] as $invalidBatch) {
    [$status] = $request('GET', '/api/scheduler/triggers/cleanup?cleanup_batch=' . $invalidBatch, null, '', $basic);
    $assert($status === 400, 'Malformed web-cron batch values are rejected before execution.');
}
[$status] = $request('GET', '/api/scheduler/triggers/cleanup?cleanup_batch[]=5000', null, '', $basic);
$assert($status === 400 && (int) $systemDb->query('SELECT COUNT(*) FROM scheduler_runs')->fetchColumn() === $beforeInvalid, 'Array batch values cannot execute a task or create a history row.');
foreach (['cleanup?batch=abc', 'feeds?batch[]=50', 'feeds?batch=1.5', 'cleanup?batch=5000&cleanup_batch=500', 'feeds?batch=50&bot_limit=20', 'site-health?batch=1'] as $invalidQuery) {
    [$status] = $request('GET', '/api/scheduler/triggers/' . $invalidQuery, null, '', $basic);
    $assert($status === 400 && (int) $systemDb->query('SELECT COUNT(*) FROM scheduler_runs')->fetchColumn() === $beforeInvalid, 'Invalid, ambiguous or unsupported batch parameters fail before execution.');
}
[$status, $body] = $exportRequest('/api/scheduler/triggers/cleanup?batch=5000', 'HEAD', $basic);
$assert($status === 200 && $body === '' && (int) $systemDb->query('SELECT COUNT(*) FROM scheduler_runs')->fetchColumn() === $beforeInvalid, 'Batch parameters do not make HEAD probes execute tasks.');
[$status, $execution] = $request('GET', '/api/scheduler/triggers/feeds?cleanup_batch=invalid', null, '', $basic + ['X-Test-Scheduler-Lock' => '0']);
$assert($status === 200 && $execution['data']['tasks']['feeds']['status'] === 'already_running', 'Cleanup batch does not change other trigger options.');

[$status] = $request('GET', '/api/scheduler/triggers/cleanup', null, '', $basic + ['Sec-Fetch-Site' => 'cross-site']);
$assert($status === 403, 'Cross-site browser requests cannot trigger a web-cron.');
[$status] = $request('POST', '/api/scheduler/triggers/cleanup', [], '', $basic);
$assert($status === 405, 'Web-cron accepts only the documented GET and HEAD methods.');
[$status] = $request('GET', '/api/scheduler/health', null, '', $basic);
$assert($status === 401, 'Basic compatibility does not weaken Bearer-only scheduler endpoints.');
[$status] = $request('POST', '/api/scheduler/tokens', [], 'admin', $csrf);
[$status] = $request('GET', '/api/scheduler/triggers/cleanup', null, '', $basic);
$assert($status === 401, 'Token rotation revokes existing web-cron credentials.');
[$status] = $request('GET', '/api/site-health');
$assert($status === 401, 'Anonymous visitors cannot inspect site diagnostics.');
[$status] = $request('GET', '/api/site-health', null, 'user');
$assert($status === 403, 'Ordinary users cannot inspect site diagnostics.');
[$status] = $request('POST', '/api/scheduler/tasks/site-health/runs', [], 'admin');
$assert($status === 403, 'Manual health checks require the shared CSRF guard.');
[$status] = $request('POST', '/api/site-health/checks', [], 'admin', $csrf);
$assert($status === 404, 'The removed diagnostics adapter has no duplicate write route.');
$noticeCount = (int) $systemDb->query('SELECT COUNT(*) FROM notifications')->fetchColumn();
[$status, $healthSnapshot] = $request('GET', '/api/site-health', null, 'admin');
$assert($status === 200 && $healthSnapshot['data']['report'] === null && $healthSnapshot['data']['status'] === 'unknown', 'The initial health resource is an explicit unknown state.');
[$status, $healthPage, $healthHeaders] = $exportRequest('/admin/site-health', 'GET', ['X-Test-Role' => 'admin']);
$assert($status === 404 && !isset($healthHeaders['location']) && (int) $systemDb->query('SELECT COUNT(*) FROM notifications')->fetchColumn() === $noticeCount, 'The removed health page has no compatibility route or diagnostic side effects.');
[$status] = $exportRequest('/admin/cron/list', 'GET', ['X-Test-Role' => 'admin']);
$assert($status === 404, 'The scheduler has one canonical page without a separate list route.');
[$status, $busyHealth] = $request('POST', '/api/scheduler/tasks/site-health/runs', [], 'admin', $csrf + ['X-Test-Scheduler-Lock' => '0']);
$assert($status === 201 && $busyHealth['code'] === 'scheduler_already_running' && $busyHealth['data']['execution']['status'] === 'already_running', 'Concurrent manual diagnostics return the shared task result without running probes.');
[$status, $manualHealth] = $request('POST', '/api/scheduler/tasks/site-health/runs', [], 'admin', $csrf);
$assert($status === 201 && $manualHealth['code'] === 'scheduler_run_finished' && $manualHealth['data']['execution']['status'] === 'completed', 'Manual diagnostics use the shared task result contract.');
[$status, $healthSnapshot] = $request('GET', '/api/site-health', null, 'admin');
$assert($status === 200 && count($healthSnapshot['data']['report']['checks']) === 9 && !$healthSnapshot['data']['stale'], 'The health resource exposes persisted check outcomes without executing new work.');
[$status, $healthPage] = $exportRequest('/admin/cron?task=site-health', 'GET', ['X-Test-Role' => 'admin']);
$assert($status === 200 && !str_contains($healthPage, 'Undefined array key') && !str_contains($healthPage, 'Warning') && str_contains($healthPage, '/api/scheduler/tasks/site-health/runs'), 'Health uses the shared task page, including the normal run action and history filters.');
$adminCount = (int) $systemDb->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active'")->fetchColumn();
$assert((int) $systemDb->query('SELECT COUNT(*) FROM notifications')->fetchColumn() === $noticeCount + $adminCount, 'Exactly the active administrators receive the completed HTTP inspection notification.');
[$status, $canonicalHealth] = $request('POST', '/api/scheduler/tasks/site-health/runs', [], 'admin', $csrf);
$assert($status === 201 && $canonicalHealth['code'] === 'scheduler_run_finished' && $canonicalHealth['data']['execution']['status'] === 'completed', 'Diagnostics run through the shared administrator task endpoint even after a completed inspection on the same day.');
$canonicalRun = $systemDb->query("SELECT * FROM scheduler_runs WHERE task = 'site-health' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$assert($canonicalRun['mode'] === 'admin' && (int) $canonicalRun['actor_id'] === 1 && (int) $systemDb->query('SELECT COUNT(*) FROM notifications')->fetchColumn() === $noticeCount + 2 * $adminCount, 'Shared diagnostic execution preserves actor attribution, history and one notification per administrator.');
[$status, $healthDetail] = $request('GET', '/api/scheduler/runs/' . $canonicalRun['id'], null, 'admin');
$assert($status === 200 && count($healthDetail['data']['item']['details']) === 9 && count($healthDetail['data']['item']['summary']['health']['checks']) === 9, 'The common run resource hydrates the Health detail callback from persisted history.');
$systemDb = null;
