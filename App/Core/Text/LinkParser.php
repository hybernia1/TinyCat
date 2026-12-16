<?php
declare(strict_types=1);

namespace TinyCat\Core\Text;

if (!defined('TINYCAT')) {
    http_response_code(403);
    exit('Forbidden');
}

/** @deprecated Compatibility for previously released modules. */
class LinkParser
{
    /**
     * @return array<mixed>
     */
    public static function extract(string $text, int $limit = PHP_INT_MAX): array
    {
        $limit = max(1, $limit);

        $links = [];
        $seen = [];
        $parsed = [];

        foreach (TextLinks::matches($text) as [$raw]) {
            [$url] = self::splitTail($raw);
            if (!array_key_exists($url, $parsed)) {
                $parsed[$url] = static::fromRaw($url);
            }
            $link = $parsed[$url];

            if ($link === null || isset($seen[$link['url_hash']])) {
                continue;
            }

            $seen[$link['url_hash']] = true;
            $links[] = $link;

            if (count($links) >= $limit) {
                break;
            }
        }

        return $links;
    }

    /**
     * @return array<mixed>|null
     */
    public static function fromRaw(string $raw): ?array
    {
        $parsed = TextLinks::parseUrl($raw);
        if ($parsed === null) {
            return null;
        }
        $display = $parsed['host'] . ($parsed['path'] !== '/' ? $parsed['path'] : '');

        return [
            'normalized_url' => $parsed['url'],
            'url_hash' => hash('sha256', $parsed['url']),
            'link_type' => 'web',
            'title' => self::title($parsed['host'], $parsed['path']),
            'description' => $display,
            'display_url' => $display,
        ];
    }

    public static function pattern(): string
    {
        return TextLinks::pattern();
    }

    /** @return array{string, string} */
    public static function splitTail(string $url): array
    {
        return TextLinks::splitTail($url);
    }

    private static function title(string $host, string $path): string
    {
        $path = trim($path, '/');
        if ($path === '') {
            return $host;
        }

        $last = basename($path);
        $last = trim(str_replace(['-', '_', '+'], ' ', rawurldecode($last)));

        return $last !== '' ? $last : $host;
    }
}
