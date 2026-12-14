<?php
declare(strict_types=1);

namespace TinyCat\Core\Mail;

use RuntimeException;
use TinyCat\Core\Runtime\Failure;
use TinyCat\Core\Settings\Store;

/** Delivers plain-text messages over the configured SMTP transport. */
final class Smtp
{
    public const ENCRYPTION = ['tls' => 'SMTP + STARTTLS', 'ssl' => 'SMTP + TLS', 'none' => 'SMTP'];

    /**
     * @return array<mixed>
     */
    public static function email_smtp_default_config(): array
    {
        return [
            'host' => trim((string) Store::config('email.smtp.host', '')),
            'port' => max(1, min(65535, (int) Store::config('email.smtp.port', 587))),
            'username' => trim((string) Store::config('email.smtp.username', '')),
            'password' => (string) Store::config('email.smtp.password', ''),
            'encryption' => strtolower(trim((string) Store::config('email.smtp.encryption', 'tls'))),
            'from_address' => trim((string) Store::config('email.from_address', '')),
            'from_name' => trim((string) Store::config('email.from_name', 'TinyCat')),
        ];
    }

    /**
     * @return array<mixed>
     */
    public static function email_smtp_config(): array
    {
        $defaults = self::email_smtp_default_config();
        $stored = Store::setting('email.smtp', $defaults);

        if (!is_array($stored)) {
            return $defaults;
        }

        return [
            'host' => trim((string) ($stored['host'] ?? $defaults['host'])),
            'port' => max(1, min(65535, (int) ($stored['port'] ?? $defaults['port']))),
            'username' => trim((string) ($stored['username'] ?? $defaults['username'])),
            'password' => (string) ($stored['password'] ?? $defaults['password']),
            'encryption' => strtolower(trim((string) ($stored['encryption'] ?? $defaults['encryption']))),
            'from_address' => trim((string) ($stored['from_address'] ?? $defaults['from_address'])),
            'from_name' => trim((string) ($stored['from_name'] ?? $defaults['from_name'])),
        ];
    }

    public static function email_smtp_send(string $to, string $subject, string $body): bool
    {
        $smtp = self::email_smtp_config();
        $host = $smtp['host'];
        $from = strtolower(trim($smtp['from_address']));
        if ($host === '' || strlen($to) > 254 || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }
        if (strlen($from) > 254 || filter_var($from, FILTER_VALIDATE_EMAIL) === false) {
            Failure::report(new RuntimeException('SMTP configuration: invalid sender address.'));
            return false;
        }

        $port = $smtp['port'];
        $encryption = $smtp['encryption'];
        if (!isset(self::ENCRYPTION[$encryption])) {
            Failure::report(new RuntimeException('SMTP configuration: unknown encryption mode.'));
            return false;
        }
        $transport = $encryption === 'ssl' ? 'ssl://' : 'tcp://';
        $socket = @stream_socket_client($transport . $host . ':' . $port, $errno, $error, 10);
        if (!is_resource($socket)) {
            Failure::report(new RuntimeException('SMTP connection failed.'));
            return false;
        }

        try {
            stream_set_timeout($socket, 10);
            self::expectReply($socket, 'greeting', [220]);
            $serverName = preg_replace('/[^a-z0-9.-]/i', '', (string) ($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost';
            self::sendCommand($socket, 'EHLO', 'EHLO ' . $serverName, [250]);
            if ($encryption === 'tls') {
                self::sendCommand($socket, 'STARTTLS', 'STARTTLS', [220]);
                if (@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
                    throw new RuntimeException('SMTP TLS negotiation failed.');
                }
                self::sendCommand($socket, 'EHLO', 'EHLO ' . $serverName, [250]);
            }
            if ($smtp['username'] !== '') {
                self::sendCommand($socket, 'AUTH', 'AUTH LOGIN', [334]);
                self::sendCommand($socket, 'AUTH', base64_encode($smtp['username']), [334]);
                self::sendCommand($socket, 'AUTH', base64_encode($smtp['password']), [235]);
            }
            self::sendCommand($socket, 'sender', 'MAIL FROM:<' . $from . '>', [250]);
            self::sendCommand($socket, 'recipient', 'RCPT TO:<' . $to . '>', [250, 251]);
            self::sendCommand($socket, 'DATA', 'DATA', [354]);

            $fromName = str_replace(["\r", "\n"], '', $smtp['from_name']);
            $subject = str_replace(["\r", "\n"], '', $subject);
            $encodedSubject = function_exists('mb_encode_mimeheader') ? mb_encode_mimeheader($subject, 'UTF-8') : $subject;
            $body = preg_replace('/\r\n|\r|\n/', "\r\n", $body) ?? $body;
            $body = preg_replace('/^\./m', '..', $body) ?? $body;
            $headers = 'From: ' . $fromName . ' <' . $from . ">\r\n"
                . 'To: <' . $to . ">\r\n"
                . 'Subject: ' . $encodedSubject . "\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: 8bit\r\n\r\n";
            self::sendCommand($socket, 'message', $headers . $body . "\r\n.", [250]);
            // Acceptance is final even if the server closes before QUIT.
            @fwrite($socket, "QUIT\r\n");
            return true;
        } catch (RuntimeException $failure) {
            Failure::report($failure);
            return false;
        } finally {
            fclose($socket);
        }
    }

    /** @param resource $socket
     * @param list<int> $codes */
    private static function sendCommand($socket, string $stage, string $command, array $codes): void
    {
        $bytes = $command . "\r\n";
        $length = strlen($bytes);
        for ($offset = 0; $offset < $length; $offset += $written) {
            $written = @fwrite($socket, substr($bytes, $offset, 8192));
            if ($written === false || $written === 0) {
                throw new RuntimeException('SMTP write failed at ' . $stage . '.');
            }
        }
        self::expectReply($socket, $stage, $codes);
    }

    /** @param resource $socket
     * @param list<int> $codes */
    private static function expectReply($socket, string $stage, array $codes): void
    {
        $code = null;
        while (($line = @fgets($socket, 513)) !== false) {
            if (!preg_match('/^([0-9]{3})(?:([ -])[^\r\n]*)?\r\n$/D', $line, $match)
                || ($code !== null && $code !== (int) $match[1])) {
                break;
            }
            $code = (int) $match[1];
            if (($match[2] ?? '') === '-') {
                continue;
            }
            if (in_array($code, $codes, true)) {
                return;
            }
            throw new RuntimeException('SMTP rejected ' . $stage . ' (' . $code . ').');
        }
        throw new RuntimeException('SMTP incomplete or invalid reply at ' . $stage . '.');
    }
}
