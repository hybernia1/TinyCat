<?php
declare(strict_types=1);
namespace TinyCat\Core\Runtime;

/** Default technical product wiring; domains provide their own routes and views. */
final class HttpKernel
{
    public static function respond(): void
    {
        if (in_array(\TinyCat\Http\Request::current()->method(), ['GET', 'HEAD'], true)) {
            \TinyCat\Core\Modules\DeploymentIdentity::withDeploymentSnapshot(self::respondCurrent(...));
        } else { self::respondCurrent(); }
    }

    private static function respondCurrent(): void
    {
        $bufferLevel = ob_get_level();
        ob_start();
        try {
            $policy = Startup::http();
            \TinyCat\Http\Web::securityHeaders($policy->headers !== null ? ($policy->headers)() : []);
            $path = \TinyCat\Http\Request::current()->path();
            if (\TinyCat\Core\Updates\Manager::installationPending()) {
                $method = \TinyCat\Http\Request::current()->method();
                $allowed = ($method === 'GET' && $path === '/install/recovery') || ($method === 'POST' && $path === '/api/installation/recover');
                if (!$allowed || !\TinyCat\Core\Updates\Manager::installationRecoveryAllowed()) { throw new \TinyCat\Http\HttpException('Installation recovery is required.', 503, 'installation_recovery_required'); }
            }
            if ($policy->prepare !== null) { $path = ($policy->prepare)($path); }
            if ($path === null) { return; }
            if ($policy->maintenanceExempt === null || !($policy->maintenanceExempt)($path)) { \TinyCat\Core\Updates\Manager::enforceMaintenance($path); }
            if (($policy->databaseExempt === null || !($policy->databaseExempt)($path)) && \TinyCat\Database\Schema::requiredTables() !== [] && !\TinyCat\Database\Schema::ready()) {
                if ($policy->databaseUnavailable !== null) { ($policy->databaseUnavailable)($path); }
                else { self::unavailable('database_not_ready', 'Database is not ready.'); }
                return;
            }
            if ($policy->beforeDispatch !== null) { ($policy->beforeDispatch)($path); }
            if (!\TinyCat\Http\Router::dispatch($path)) {
                if ($policy->notFound !== null) { ($policy->notFound)(); }
                else { \TinyCat\Http\Document::notFound('Not found.'); }
            }
        } catch (\Throwable $error) {
            while (ob_get_level() > $bufferLevel) { ob_end_clean(); }
            self::exception($error);
        } finally {
            if (ob_get_level() > $bufferLevel) { ob_end_flush(); }
        }
    }

    private static function unavailable(string $code, string $message): void
    {
        if (\TinyCat\Http\Router::isApiPath(\TinyCat\Http\Request::current()->path()) || \TinyCat\Http\Request::current()->wantsJson()) { \TinyCat\Http\Response::error($message, 503, $code); }
        \TinyCat\Http\Document::error($message, 503);
    }

    public static function exception(\Throwable $error): void
    {
        if (Startup::$exception !== null) { (Startup::$exception)($error); return; }
        if (\TinyCat\Http\Router::isApiPath(\TinyCat\Http\Request::current()->path()) || \TinyCat\Http\Request::current()->wantsJson()) { \TinyCat\Http\Response::exception($error); }
        Failure::report($error);
        \TinyCat\Http\Document::error(Failure::message($error, 'Request failed.'), Failure::status($error));
    }
}
