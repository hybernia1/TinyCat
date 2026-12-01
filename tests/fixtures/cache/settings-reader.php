<?php
declare(strict_types=1);
define('TINYCAT', true);
require dirname(__DIR__, 3) . '/App/Core/Runtime/autoload.php';
\TinyCat\Support\Config::configure(new \TinyCat\Core\Runtime\Configuration(['install' => ['complete' => true], 'database' => ['driver' => 'mysql']]));
[$script, $directory, $mode] = $argv;
touch($directory . '/' . $mode . '.ready');
if ($mode === 'read') {
    $result = \TinyCat\Core\Settings\Store::setting('site.public_enabled') === true && \TinyCat\Core\Settings\Store::setting('missing.key', 'fallback') === 'fallback';
} else {
    $result = \TinyCat\Support\Cache::synchronized('core_autoload_settings_v2', static fn (): bool => true);
}
file_put_contents($directory . '/' . $mode . '.done', $result ? 'ok' : 'failed');
