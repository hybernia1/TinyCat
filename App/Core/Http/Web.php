<?php
declare(strict_types=1);

namespace TinyCat\Http;

final class Web
{
    public static function redirect(string $url, int $status = 302): never
    {
        http_response_code($status);
        header('Location: ' . LocalUrls::resolve($url));
        exit;
    }

    /** @param array<string, string> $directives Owner-supplied CSP overrides. */
    public static function securityHeaders(array $directives = []): void
    {
        if (headers_sent()) {
            return;
        }

        $directives = array_replace([
            'default-src' => "'self'", 'base-uri' => "'self'", 'form-action' => "'self'",
            'frame-ancestors' => "'self'", 'object-src' => "'none'", 'script-src' => "'self'",
            'script-src-attr' => "'none'", 'style-src' => "'self' 'unsafe-inline'",
            'img-src' => "'self' data: https:", 'font-src' => "'self' data:",
            'connect-src' => "'self'", 'frame-src' => "'self'", 'media-src' => "'self' https:",
            'worker-src' => "'self'", 'manifest-src' => "'self'",
        ], $directives);
        $csp = [];
        foreach ($directives as $name => $value) {
            if (preg_match('/^[a-z-]+$/D', $name) !== 1 || preg_match('/[\r\n;]/', $value)) {
                throw new \InvalidArgumentException('Invalid CSP directive.');
            }
            $csp[] = $name . ' ' . $value;
        }
        header('Content-Security-Policy: ' . implode('; ', $csp));
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: no-referrer');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()');
    }
}
