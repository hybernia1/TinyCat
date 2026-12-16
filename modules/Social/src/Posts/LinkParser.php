<?php
declare(strict_types=1);

namespace TinyCat\Social\Posts;

use TinyCat\Core\Links\Audio;
use TinyCat\Core\Text\TextLinks;

final class LinkParser
{
    private const MAX_LINKS = 5;
    private const TRACKING_PARAMS = [
        '_hsenc',
        '_hsmi',
        '_openstat',
        'ab_channel',
        'ck_subscriber_id',
        'dclid',
        'fbclid',
        'fb_action_ids',
        'fb_action_types',
        'fb_ref',
        'fb_source',
        'gclid',
        'gbraid',
        'igshid',
        'mc_cid',
        'mc_eid',
        'mkt_tok',
        'msclkid',
        'oly_anon_id',
        'oly_enc_id',
        'ref_src',
        'sc_customer',
        'sc_eh',
        'sc_llid',
        'sc_src',
        'srsltid',
        'vero_id',
        'wbraid',
        'yclid',
    ];

    /** @return list<array<mixed>> */
    public static function extract(string $text, int $limit = self::MAX_LINKS): array
    {
        $limit = max(1, min(10, $limit));

        $links = [];
        $seen = [];
        $parsed = [];

        foreach (TextLinks::matches($text) as [$raw]) {
            [$url] = TextLinks::splitTail($raw);
            if (!array_key_exists($url, $parsed)) {
                $parsed[$url] = self::fromRaw($url);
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

    /** @return array<mixed>|null */
    public static function fromRaw(string $raw): ?array
    {
        $link = self::webLink($raw);
        if ($link === null) {
            return null;
        }
        $url = $link['normalized_url'];
        $parts = explode('#', $url, 2);
        $query = self::cleanQuery((string) parse_url($parts[0], PHP_URL_QUERY));
        $url = explode('?', $parts[0], 2)[0] . ($query !== '' ? '?' . $query : '') . (isset($parts[1]) ? '#' . $parts[1] : '');
        if ($url !== $link['normalized_url']) {
            $link = self::webLink($url);
            if ($link === null) {
                return null;
            }
        }
        $provider = Providers::classify($url);
        if ($provider !== null) {
            $url = $provider['normalized_url'];
            $parsed = self::webLink($url);
            return ['normalized_url' => $url, 'url_hash' => hash('sha256', $url),
                'provider' => $provider['provider'], 'link_type' => $provider['link_type'] ?? 'video',
                'title' => $provider['title'], 'description' => $provider['description'],
                'video_id' => $provider['video_id'], 'display_url' => $parsed['display_url'] ?? ''];
        }
        $link += ['provider' => '', 'video_id' => '', 'audio_url' => ''];
        if (Audio::isDirect($url)) {
            $link['link_type'] = 'audio';
            $link['audio_url'] = $url;
        }
        return $link;
    }

    /** @return array<mixed>|null */
    private static function webLink(string $raw): ?array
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

    private static function cleanQuery(string $query): string
    {
        if ($query === '') {
            return '';
        }
        foreach (explode('&', $query) as $parameter) {
            $name = strtolower(urldecode(explode('=', $parameter, 2)[0]));
            if (in_array($name, ['signature', 'sig', 'hmac', 'x-amz-signature', 'x-goog-signature'], true)) {
                return $query;
            }
        }

        // Decode only the name for tracking detection. Rebuilding query data
        // would alter repeated keys, dotted names, flags and signed values.
        $kept = [];
        foreach (explode('&', $query) as $parameter) {
            $name = strtolower(urldecode(explode('=', $parameter, 2)[0]));
            if (str_starts_with($name, 'utm_') || in_array($name, self::TRACKING_PARAMS, true)) {
                continue;
            }
            $kept[] = $parameter;
        }

        return implode('&', $kept);
    }
}
