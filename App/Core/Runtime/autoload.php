<?php
declare(strict_types=1);
if (!defined('TINYCAT')) { http_response_code(403); exit('Forbidden'); }
if (version_compare(PHP_VERSION, '8.4.0', '<')) { http_response_code(500); exit('TinyCat requires PHP 8.4 or newer.'); }
// Keep this loader path stable for running updaters and private rescue launchers.
$appRoot = dirname(__DIR__, 2);
$canCheckOpcache = function_exists('opcache_is_script_cached') && !ini_get('opcache.restrict_api')
    && (PHP_SAPI !== 'cli' || ini_get('opcache.enable_cli'));
spl_autoload_register(static function (string $class) use ($appRoot, $canCheckOpcache): void {
    if (!str_starts_with($class, 'TinyCat\\')) { return; }
    $relative = substr($class, strlen('TinyCat\\'));
    if (preg_match('/^[A-Za-z][A-Za-z0-9]*(?:\\\\[A-Za-z][A-Za-z0-9]*)*$/D', $relative) !== 1) { return; }
    $parts = explode('\\', $relative);
    if ($parts[0] === 'Core') { $path = $appRoot . '/' . str_replace('\\', '/', $relative) . '.php'; }
    elseif (in_array($parts[0], ['Http', 'Database', 'Support'], true)) { $path = $appRoot . '/Core/' . str_replace('\\', '/', $relative) . '.php'; }
    else { \TinyCat\Core\Modules\ModuleAutoload::load($class); return; }
    // Resolve the current path even on a hit. Uncached or restricted hosts keep
    // the regular file check; PHP still handles opcode revalidation on require.
    if (($canCheckOpcache && realpath($path) !== false && opcache_is_script_cached($path)) || is_file($path)) {
        require_once $path;
    }
});
