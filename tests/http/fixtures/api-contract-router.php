<?php
declare(strict_types=1);

require_once __DIR__ . '/../../support/mysql.php';

require_once __DIR__ . '/../../support/cache-isolation.php';

// Only legacy or immutable avatar fixture WebP assets bypass the front controller.
$assetPath = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('~^/uploads/avatars/[0-9]+(?:-[a-f0-9]{32})?[.]webp$~', $assetPath) === 1
    && is_file(dirname(__DIR__, 3) . $assetPath)) {
    return false;
}


// This router is used only by the isolated HTTP contract test, never by production.
define('TINYCAT', true);
ini_set('error_log', 'php://stderr');
require_once __DIR__ . '/../../../App/Core/Runtime/autoload.php';


if (preg_match('~^/assets/build/[A-Za-z0-9_-]+[.][a-f0-9]{24}[.]svg$~D', $assetPath) === 1 && is_file(dirname(__DIR__, 3) . $assetPath)) {
    header('Content-Type: image/svg+xml'); readfile(dirname(__DIR__, 3) . $assetPath); return;
}

final class SettingsContractPDO extends TinyCatTestLockPDO
{
    public function commit(): bool
    {
        if (($_SERVER['HTTP_X_TEST_SETTINGS_COMMIT_FAILURE'] ?? '') === '1') {
            \TinyCat\Database\Transactions::afterCommit(static function (): void { throw new RuntimeException('PRIVATE_SETTINGS_EFFECT_FAILURE'); });
        }
        return parent::commit();
    }
}

$database = \tinycat_test_database_as(SettingsContractPDO::class, (string) getenv('TINYCAT_API_TEST_DATABASE'));
$database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$database->advisoryLock = static fn (): int => (int) ($_SERVER['HTTP_X_TEST_SCHEDULER_LOCK'] ?? 1);
$database->advisoryRelease = static fn (): int => 1;
$database->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
\TinyCat\Core\Settings\Store::reset(); \TinyCat\Support\Localization::reset(); \TinyCat\Core\Identity\Authentication::reset(); \TinyCat\Database\Connection::set($database);
\TinyCat\Support\Config::configure(new \TinyCat\Core\Runtime\Configuration([
    'app' => ['debug' => false, 'url' => 'http://localhost'],
    'http' => ['trusted_proxies' => ['127.0.0.1', '::1']],
    'health' => ['http' => ['enabled' => false]],
    'i18n' => ['locale' => 'en'],
    'database' => ['driver' => 'mysql'],
    'install' => ['complete' => true],
    'performance' => ['cache' => ['enabled' => false]],
    'auth' => ['registration' => ['enabled' => true, 'auto_approve' => true]],
    'datetime' => ['timezone' => 'UTC'],
]));
// Fixture SQL writes bypass the runtime setter; each request reads their current state.
\TinyCat\Support\Cache::forget('core_autoload_settings_v2');
if (($_SERVER['HTTP_X_TEST_CAPTCHA'] ?? '') === '1') {
    $configuration = \TinyCat\Support\Config::get();
    $configuration['security']['captcha'] = ['enabled' => true, 'provider' => 'turnstile', 'site_key' => 'test_public_key', 'secret_key' => 'test_private_key'];
    \TinyCat\Support\Config::configure(new \TinyCat\Core\Runtime\Configuration($configuration));
}

// Session isolation is fixture policy, not a production module API.
$embedDocument = $assetPath === '/oembed' || preg_match('~^/status/[0-9]+/(?:embed|embed-code)$~D', $assetPath) === 1;
$discoveryDocument = in_array($assetPath, ['/robots.txt', '/robots', '/llms.txt', '/llms-full.txt', '/llms', '/sitemap.xml', '/sitemap'], true)
    || preg_match('~^/sitemap-[a-z][a-z0-9_-]{0,63}-[1-9][0-9]*[.]xml$~D', $assetPath) === 1
    || preg_match('~^/(?:search|author/[0-9]+|tag/[^/]+)/feed$~D', $assetPath) === 1;
if (!$discoveryDocument && !$embedDocument) {
    session_start();
    $_SESSION['_csrf'] = str_repeat('a', 64);
}
$role = (string) ($_SERVER['HTTP_X_TEST_ROLE'] ?? '');
$user = match ($role) {
    'admin' => ['id' => 1, 'username' => 'admin', 'role' => 'admin', 'status' => 'active'],
    'user' => ['id' => 2, 'username' => 'member', 'role' => 'user', 'status' => 'active'],
    default => null,
};
if ($user !== null) {
    $user = \TinyCat\Database\Connection::find('users', ['id' => $user['id']]);
}
\TinyCat\Core\Identity\Authentication::reset($user, true);

if (getenv('TINYCAT_API_FOUNDATION_TEST') === '1') {
    require __DIR__ . '/api-fixture.php';
}


\TinyCat\Http\Router::route('GET', '/fixture-failure', static function (): void {
    echo 'PRIVATE_PARTIAL_OUTPUT';
    \TinyCat\Database\Connection::set(\tinycat_test_database());
    throw new RuntimeException('PRIVATE_FAILURE_DETAIL');
});
\TinyCat\Http\Router::route(['GET', 'HEAD'], '/fixture-maintenance', static function (): void {
    header('Retry-After: 300'); \TinyCat\Core\Runtime\Errors::respond(503);
});
foreach ([400, 401, 403, 404, 405, 422, 429, 500, 502, 503] as $errorStatus) {
    foreach (['/fixture-error/', '/admin/fixture-error/'] as $prefix) {
        \TinyCat\Http\Router::route(['GET', 'HEAD'], $prefix . $errorStatus, static function () use ($errorStatus): void {
            \TinyCat\Core\Runtime\Errors::respond($errorStatus);
        });
    }
}
if (($_SERVER['HTTP_X_TEST_EMBED_FAILURE'] ?? '') === '1' && $embedDocument) {
    \TinyCat\Database\Connection::set(\tinycat_test_database());
}
if (($_SERVER['HTTP_X_TEST_WITHOUT_SOCIAL'] ?? '') === '1') {
    // This JSON-only probe selects a fixture catalog, without deploying over the
    // other requests' installed build. Real activation/rebuild has its own HTTP fixture.
    $modules = \TinyCat\Core\Modules\Loader::fromSelection(dirname(__DIR__, 3), []);
    \TinyCat\Core\Modules\Resources::withCatalog($modules->catalog, static function () use ($modules): void {
        \TinyCat\Core\Runtime\Application::start(null, $modules);
        \TinyCat\Core\Runtime\HttpKernel::respond();
    });
    return;
}
require __DIR__ . '/../../../index.php';
