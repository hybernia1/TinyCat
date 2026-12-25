<?php
declare(strict_types=1);

namespace TinyCat\Core\Runtime;

use PDOException;
use Throwable;
use TinyCat\Http\HttpException;

/** One classification for HTTP, command and background failure boundaries. */
final class Failure
{
    /** MySQL client transport failures only, never SQL syntax or integrity errors. */
    public static function databaseUnavailable(Throwable $error): bool
    {
        return $error instanceof PDOException
            && in_array((int) ($error->errorInfo[1] ?? $error->getCode()), [2002, 2003, 2006, 2013, 2055], true);
    }

    public static function status(Throwable $error): int
    {
        if (self::databaseUnavailable($error)) { return 503; }
        return $error instanceof HttpException ? $error->status : 500;
    }

    public static function code(Throwable $error): string
    {
        if (self::databaseUnavailable($error)) { return 'service_unavailable'; }
        return $error instanceof HttpException ? $error->errorCode : 'server_error';
    }

    public static function report(Throwable $error, string $context = ''): void
    {
        if (!$error instanceof HttpException) {
            Debug::report($error, $context);
        }
    }

    /** Public errors are safe by construction; technical messages require debug on. */
    public static function message(Throwable $error, string $fallback = 'Server error.'): string
    {
        if (self::databaseUnavailable($error) && !Debug::enabled()) { return 'Service temporarily unavailable'; }
        return $error instanceof HttpException ? $error->getMessage() : (Debug::enabled() ? $error->getMessage() : $fallback);
    }
}
