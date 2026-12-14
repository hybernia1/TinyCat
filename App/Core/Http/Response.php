<?php
declare(strict_types=1);

namespace TinyCat\Http;

use InvalidArgumentException;
use Throwable;
use TinyCat\Core\Runtime\Debug;
use TinyCat\Core\Runtime\Failure;
use TinyCat\Support\Localization;

if (!defined('TINYCAT')) {
    http_response_code(403);
    exit('Forbidden');
}

final class Response
{
    /** @var array<string, true> */
    private static array $validatedKeys = [];

    /** Stream a trusted owner-authorized file; HEAD still executes the completion callback.
     * @param (callable(): void)|null $onFinish */
    public static function downloadFile(string $path, string $filename, string $mime, ?callable $onFinish = null): never
    {
        if ($filename === '' || preg_match('~[\x00-\x1F\x7F/\\\\]~', $filename) === 1 || !mb_check_encoding($filename, 'UTF-8')
            || preg_match('~^[a-z0-9.+-]+/[a-z0-9.+-]+(?:; charset=utf-8)?$~D', $mime) !== 1) {
            throw new InvalidArgumentException('Invalid download metadata.');
        }
        try {
            $stream = @fopen($path, 'rb');
            if ($stream === false) {
                throw new \RuntimeException('Could not open download.');
            }
            try {
                $stat = fstat($stream);
                if ($stat === false) {
                    throw new \RuntimeException('Could not inspect download.');
                }
                $fallback = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename);
                header('Content-Type: ' . $mime);
                header('Content-Disposition: attachment; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
                header('Content-Length: ' . $stat['size']);
                header('X-Content-Type-Options: nosniff');
                header('Cache-Control: private, no-store, max-age=0');
                if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'HEAD') {
                    if (fpassthru($stream) !== $stat['size']) {
                        throw new \RuntimeException('Could not stream complete download.');
                    }
                }
            } finally {
                fclose($stream);
            }
        } finally {
            if ($onFinish !== null) {
                $onFinish();
            }
        }
        exit;
    }

    /** CLI uses the same resource envelope and explicit process exit codes. */
    public static function cli(mixed $data, string $code = 'ok', int $status = 200, int $exitCode = 0): never
    {
        if (PHP_SAPI !== 'cli') {
            throw new \LogicException('CLI response requires the command line.');
        }
        self::assertData($data);
        $ok = $status < 400;
        echo json_encode(self::envelope($ok, $status, null, $ok ? $data : null, [], $ok ? null : ['details' => $data], $code), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
        exit($exitCode);
    }

    /**
     * @param array<mixed> $meta
     * @param array<mixed> $params
     */
    public static function success(mixed $data = null, ?string $message = null, int $status = 200, array $meta = [], ?string $code = null, array $params = []): never
    {
        self::assertData($data);
        self::assertData($meta);
        self::assertData($params);
        self::json(self::envelope(true, $status, $message, $data, $meta, null, $code ?? ($message !== null ? 'request_completed' : 'ok'), $params), $status);
    }

    /**
     * @param array<mixed> $details
     * @param array<mixed> $params
     */
    public static function error(string $message = 'Request failed.', int $status = 400, string $code = 'error', array $details = [], array $params = []): never
    {
        header('Cache-Control: no-store, max-age=0');
        if ($status === 429 && isset($details['retry_after'])) {
            header('Retry-After: ' . max(1, (int) $details['retry_after']));
        }
        if (isset($details['errors']) && is_array($details['errors'])) {
            $details['errors'] = self::issues($details['errors']);
        }
        self::assertData($details);
        self::assertData($params);
        $payload = self::envelope(false, $status, $message, null, [], [
            'details' => $details,
        ], $code, $params);

        self::json($payload, $status);
    }

    /**
     * @param array<mixed> $errors
     */
    public static function validation(array $errors, string $message = 'Validation failed.'): never
    {
        self::error($message, 422, 'validation_error', ['errors' => $errors]);
    }

    /** @param array<mixed> $params
     * @return array<string, mixed>
     */
    public static function issue(string $code, string $message, array $params = []): array
    {
        self::assertCode($code);
        return ['code' => $code, 'params' => $params, 'message' => $message];
    }

    public static function exception(Throwable $exception): never
    {
        Failure::report($exception);
        $debug = Debug::enabled();
        $status = Failure::status($exception);
        $message = Failure::message($exception);
        $code = Failure::code($exception);
        $details = $exception instanceof HttpException ? $exception->details : [];
        if ($debug && !$exception instanceof HttpException) {
            $details = ['exception' => $exception::class, 'file' => $exception->getFile(), 'line' => $exception->getLine()];
        }

        self::error($message, $status, $code, $details);
    }

    /**
     * @param array<mixed> $headers
     */
    private static function json(mixed $data, int $status = 200, array $headers = []): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');

        foreach ($headers as $name => $value) {
            if (!preg_match('/^[A-Za-z0-9-]+$/', (string) $name)) {
                throw new InvalidArgumentException('Invalid response header: ' . $name);
            }

            header((string) $name . ': ' . (string) $value);
        }

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'HEAD') {
            exit;
        }
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        exit;
    }

    /** @param array<mixed> $errors
     * @return array<mixed>
     */
    private static function issues(array $errors): array
    {
        foreach ($errors as $field => &$issues) {
            if (!is_array($issues) && !is_string($issues)) {
                throw new \LogicException('Validation fields must contain issue lists.');
            }
            $issues = array_values(array_map(static function (mixed $issue) use ($field): array {
                if (is_array($issue) && isset($issue['code'], $issue['message'])) {
                    if (!is_string($issue['code']) || !is_string($issue['message']) || (isset($issue['params']) && !is_array($issue['params']))) {
                        throw new \LogicException('Validation issues must contain a code, message and parameter map.');
                    }
                    $params = array_replace($issue['params'] ?? [], ['field' => (string) $field]);
                    $message = str_starts_with($issue['code'], 'validation_') && isset($params['rule'])
                        ? Localization::t($params['rule'] === 'required' ? 'common.validation_required' : 'common.validation_invalid', $params)
                        : $issue['message'];
                    return self::issue($issue['code'], $message, $params);
                }
                if (!is_string($issue)) {
                    throw new \LogicException('Invalid validation issue.');
                }
                return ['code' => 'invalid_value', 'params' => ['field' => (string) $field], 'message' => (string) $issue];
            }, (array) $issues));
        }
        unset($issues);
        return $errors;
    }

    /**
     * @param array<mixed> $meta
     * @param array<mixed>|null $error
     * @param array<mixed> $params
     * @return array<mixed>
     */
    private static function envelope(
        bool $ok,
        int $status,
        ?string $message,
        mixed $data,
        array $meta,
        ?array $error = null,
        string $code = 'ok',
        array $params = []
    ): array {
        self::assertCode($code);
        $payload = [
            'ok' => $ok,
            'status' => $status,
            'code' => $code,
            'params' => $params === [] ? (object) [] : $params,
            'message' => $message,
            'data' => $data,
            'meta' => $meta === [] ? (object) [] : $meta,
        ];

        if ($error !== null) {
            if (($error['details'] ?? null) === []) {
                $error['details'] = (object) [];
            }

            $payload['error'] = $error;
        }

        return $payload;
    }

    private static function assertCode(string $code): void
    {
        if (preg_match('/^[a-z][a-z0-9_]*$/D', $code) !== 1) {
            throw new \LogicException('API outcome codes must be stable identifiers.');
        }
    }

    private static function assertData(mixed $data): void
    {
        if (is_object($data) || is_resource($data)) {
            throw new \LogicException('API resources must contain JSON data values.');
        }
        if (!is_array($data)) {
            return;
        }
        foreach ($data as $key => $value) {
            if (is_string($key) && !isset(self::$validatedKeys[$key])) {
                if (preg_match('/(?:^|_)html(?:$|_)/i', $key) === 1) {
                    throw new \LogicException('HTML presentation fields are not allowed in module API resources.');
                }
                if (preg_match('/(?:^|_)(?:label|formatted)$|^(?:ui|components|translations|role_options|status_options|username_hint)$/i', $key) === 1) {
                    throw new \LogicException('UI presentation fields are not allowed in module API resources: ' . $key);
                }
                if (count(self::$validatedKeys) < 256) {
                    self::$validatedKeys[$key] = true;
                }
            }
            if (is_array($value)) {
                self::assertData($value);
            } elseif (is_object($value) || is_resource($value)) {
                throw new \LogicException('API resources must contain JSON data values.');
            }
        }
    }
}
