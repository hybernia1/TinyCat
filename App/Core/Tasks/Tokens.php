<?php
declare(strict_types=1);

namespace TinyCat\Core\Tasks;

use TinyCat\Core\Settings\Store;
use TinyCat\Http\Request;
use TinyCat\Http\Response;

final class Tokens
{
    public const string BASIC_USERNAME = 'scheduler';

    /** Compatibility transport for URL-only hosting schedulers. */
    public static function requireBasic(): void
    {
        $request = self::requireSecureTransport();
        $expected = self::cron_token();
        if ($expected === '') {
            Response::error('Scheduler token is not configured.', 503, 'scheduler_not_configured');
        }
        $server = $request->server();
        $authorization = $request->header('Authorization') ?? (string) ($server['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        $username = '';
        $password = '';
        if ($authorization !== '') {
            if (strlen($authorization) <= 4096 && preg_match('/^Basic\s+([A-Za-z0-9+\/=]+)$/i', trim($authorization), $matches)) {
                $decoded = base64_decode($matches[1], true);
                if ($decoded !== false && str_contains($decoded, ':')) {
                    [$username, $password] = explode(':', $decoded, 2);
                }
            }
        } elseif (is_string($server['PHP_AUTH_USER'] ?? null) && is_string($server['PHP_AUTH_PW'] ?? null)) {
            $username = $server['PHP_AUTH_USER'];
            $password = $server['PHP_AUTH_PW'];
        }
        if ($username !== self::BASIC_USERNAME || $password === '' || !hash_equals($expected, $password)) {
            header('WWW-Authenticate: Basic realm="TinyCat scheduler", charset="UTF-8"');
            Response::error('Unauthenticated.', 401, 'unauthenticated');
        }
    }

    public static function requireBearer(): void
    {
        self::requireSecureTransport();
        $expected = self::cron_token();
        if ($expected === '') {
            Response::error('Scheduler token is not configured.', 503, 'scheduler_not_configured');
        }
        $token = self::cron_request_token();
        if ($token === '' || !hash_equals($expected, $token)) {
            header('WWW-Authenticate: Bearer realm="TinyCat scheduler"');
            Response::error('Unauthenticated.', 401, 'unauthenticated');
        }
    }

    public static function cron_token(bool $create = false): string
    {
        $token = trim((string) Store::setting('cron.token', Store::config('cron.token', '')));

        if ($token === '' && $create) {
            $token = bin2hex(random_bytes(32));
            Store::setSetting('cron.token', $token, 'string', 'cron', sensitive: true);
        }

        return $token;
    }

    public static function cron_token_rotate(): string
    {
        $token = bin2hex(random_bytes(32));
        Store::setSetting('cron.token', $token, 'string', 'cron', sensitive: true);
        return $token;
    }

    public static function cron_request_token(): string
    {
        return Request::current()->bearerToken() ?? '';
    }

    private static function requireSecureTransport(): Request
    {
        $request = Request::current();
        header('Cache-Control: no-store, private');
        header('Vary: Authorization', false);
        if ($request->requestScheme() !== 'https') {
            Response::error('Scheduler credentials require HTTPS.', 426, 'scheduler_https_required');
        }
        if ($request->header('Sec-Fetch-Site') === 'cross-site') {
            Response::error('Forbidden.', 403, 'forbidden');
        }
        return $request;
    }
}
