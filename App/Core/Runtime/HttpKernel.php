<?php
declare(strict_types=1);

namespace TinyCat\Core\Runtime;

use TinyCat\Core\Modules\DeploymentIdentity;
use TinyCat\Core\Updates\Manager;
use TinyCat\Database\Schema;
use TinyCat\Http\Document;
use TinyCat\Http\HttpException;
use TinyCat\Http\Request;
use TinyCat\Http\Response;
use TinyCat\Http\Router;
use TinyCat\Http\Web;

/** Default technical product wiring; domains provide their own routes and views. */
final class HttpKernel
{
    public static function respond(): void
    {
        if (in_array(Request::current()->method(), ['GET', 'HEAD'], true)) {
            DeploymentIdentity::withDeploymentSnapshot(self::respondCurrent(...));
        } else {
            self::respondCurrent();
        }
    }

    public static function exception(\Throwable $error): void
    {
        if (Startup::$exception !== null) {
            (Startup::$exception)($error);
            return;
        }
        if (Router::isApiPath(Request::current()->path()) || Request::current()->wantsJson()) {
            Response::exception($error);
        }
        Failure::report($error);
        Document::error(Failure::message($error, 'Request failed.'), Failure::status($error));
    }

    private static function respondCurrent(): void
    {
        $bufferLevel = ob_get_level();
        ob_start();
        try {
            $policy = Startup::http();
            Web::securityHeaders($policy->headers !== null ? ($policy->headers)() : []);
            $path = Request::current()->path();
            if (Manager::installationPending()) {
                $method = Request::current()->method();
                $allowed = ($method === 'GET' && $path === '/install/recovery') || ($method === 'POST' && $path === '/api/installation/recover');
                if (!$allowed || !Manager::installationRecoveryAllowed()) {
                    throw new HttpException('Installation recovery is required.', 503, 'installation_recovery_required');
                }
            }
            if ($policy->prepare !== null) {
                $path = ($policy->prepare)($path);
            }
            if ($path === null) {
                return;
            }
            if ($policy->maintenanceExempt === null || !($policy->maintenanceExempt)($path)) {
                Manager::enforceMaintenance($path);
            }
            if (($policy->databaseExempt === null || !($policy->databaseExempt)($path)) && Schema::requiredTables() !== [] && !Schema::ready()) {
                if ($policy->databaseUnavailable !== null) {
                    ($policy->databaseUnavailable)($path);
                } else {
                    self::unavailable('database_not_ready', 'Database is not ready.');
                }
                return;
            }
            if ($policy->beforeDispatch !== null) {
                ($policy->beforeDispatch)($path);
            }
            if (!Router::dispatch($path)) {
                if ($policy->notFound !== null) {
                    ($policy->notFound)();
                } else {
                    Document::notFound('Not found.');
                }
            }
        } catch (\Throwable $error) {
            while (ob_get_level() > $bufferLevel) {
                ob_end_clean();
            }
            self::exception($error);
        } finally {
            if (ob_get_level() > $bufferLevel) {
                ob_end_flush();
            }
        }
    }

    private static function unavailable(string $code, string $message): void
    {
        if (Router::isApiPath(Request::current()->path()) || Request::current()->wantsJson()) {
            Response::error($message, 503, $code);
        }
        Document::error($message, 503);
    }
}
