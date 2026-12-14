<?php
declare(strict_types=1);

namespace TinyCat\Social\Posts;

use TinyCat\Core\Text\InlineText;
use TinyCat\Social\Bots\FeedPublication;
use TinyCat\Social\Posts\Links as Links;
use TinyCat\Social\Profiles\Profiles;

/** Canonical media and text resources contain data only. */
final class TextResource
{
    /** @param list<array<mixed>> $attachments
     * @return array<string, mixed> */
    public static function content(int $id, string $body, array $attachments = []): array
    {
        $links = array_values(array_filter($attachments, static fn (array $link): bool => !Links::status_link_is_internal($link)));
        foreach ($links as &$storedLink) {
            $canonical = LinkParser::fromRaw((string) ($storedLink['normalized_url'] ?? ''));
            if ($canonical !== null) {
                $storedLink = array_replace($storedLink, ['normalized_url' => $canonical['normalized_url'], 'url_hash' => $canonical['url_hash']]);
            }
        }
        unset($storedLink);
        $cards = array_slice($links, 0, 1);
        $byHash = array_column($links, null, 'url_hash');
        foreach (LinkParser::extract($body) as $link) {
            if (isset($byHash[$link['url_hash']])) {
                $cards = [$byHash[$link['url_hash']]];
                break;
            }
            // Older records dropped www even though the original post kept it.
            $legacyUrl = (string) preg_replace('~^(https?://)www\.~i', '$1', $link['normalized_url']);
            if ($legacyUrl !== $link['normalized_url']) {
                $legacy = LinkParser::fromRaw($legacyUrl);
                if ($legacy !== null && isset($byHash[$legacy['url_hash']])) {
                    $cards = [array_replace($byHash[$legacy['url_hash']], ['normalized_url' => $link['normalized_url'], 'url_hash' => $link['url_hash']])];
                    break;
                }
            }
            // Older map relations stopped at the apostrophe in coordinates.
            if (Providers::googleMap($link['normalized_url']) !== null) {
                foreach ($links as $stored) {
                    if (str_contains($link['normalized_url'], "'") && ($stored['normalized_url'] ?? '') === explode("'", $link['normalized_url'], 2)[0]) {
                        $cards = [array_replace($stored, $link)];
                        break 2;
                    }
                }
            }
        }
        $segments = self::compactTags(self::text($body, array_column($cards, 'url_hash'), $id));
        return ['segments' => $segments, ...self::splitTags($segments), 'links' => array_map(static fn (array $link): array => self::link($link, $id), $cards)];
    }

    /** @param array<mixed> $link
     * @return array<string, mixed> */
    public static function link(array $link, int $contentId = 0): array
    {
        $map = Providers::googleMap((string) ($link['normalized_url'] ?? ''));
        if ($map !== null) {
            $link = array_replace($link, $map);
        }
        $rule = Providers::classify((string) ($link['normalized_url'] ?? ''));
        foreach (['provider', 'link_type', 'video_id'] as $key) {
            if (isset($rule[$key])) {
                $link[$key] = $rule[$key];
            }
        }
        $link = array_replace($link, Providers::taxonomy($link));
        $thumbnails = Links::status_video_thumbnail_sources($link);
        $displayUrl = $map['display_url'] ?? Links::status_link_display_url($link);
        $title = trim((string) ($link['title'] ?? ''));
        $embedUrl = Providers::embedUrl($link);
        $image = (string) ($link['image_url'] ?? '');
        $image = $thumbnails['mobile'] === '' && LinkImages::exists($image) ? $image : '';
        return ['outbound_url' => self::outbound($link, $contentId), 'url' => (string) ($link['normalized_url'] ?? ''), 'title' => ($title !== '' ? $title : ($displayUrl !== '' ? $displayUrl : (string) ($link['normalized_url'] ?? ''))),
            'display_url' => $displayUrl,
            'provider' => !empty($link['provider']) && $link['provider'] !== 'web' ? $link['provider'] : null,
            'link_type' => in_array($link['link_type'], ['video', 'audio'], true) ? $link['link_type'] : 'web',
            'description' => FeedPublication::cleanImportBoilerplate((string) ($link['description'] ?? '')), 'image_url' => $image,
            'audio_url' => (string) ($link['audio_url'] ?? ''),
            'embed_url' => $embedUrl, 'embed_allowed' => Providers::embedAllowed($embedUrl), 'embed_origin' => $embedUrl !== '' ? 'https://' . parse_url($embedUrl, PHP_URL_HOST) : '',
            'thumbnail_url' => (string) ($thumbnails['fallback'] ?? ''), 'thumbnail_webp_url' => (string) ($thumbnails['webp'] ?? ''),
            'thumbnail_mobile_url' => $thumbnails['mobile']] + Providers::presentation($link);
    }

    /**
         * @param list<array<string, mixed>> $segments
         * @return array{text_segments: list<array<string, mixed>>, tag_segments: list<array<string, mixed>>}
         */
    public static function splitTags(array $segments): array
    {
        $start = count($segments);
        $hasTags = false;
        while ($start > 0) {
            $segment = $segments[$start - 1];
            if (in_array($segment['type'], ['tag', 'tag-overflow'], true)) {
                $hasTags = true;
                $start--;
                continue;
            }
            if ($segment['type'] === 'text' && trim($segment['text']) === '') {
                $start--;
                continue;
            }
            break;
        }
        return [
            'text_segments' => $hasTags ? array_slice($segments, 0, $start) : $segments,
            'tag_segments' => $hasTags ? array_slice($segments, $start) : [],
        ];
    }

    /**
     * Collapse long runs of tags only; prose and stored bodies stay untouched.
     * @param list<array<string, string>> $segments
     * @return list<array<string, mixed>>
     */
    public static function compactTags(array $segments): array
    {
        $result = [];
        $length = count($segments);
        for ($i = 0; $i < $length; $i++) {
            if ($segments[$i]['type'] !== 'tag') {
                $result[] = $segments[$i];
                continue;
            }
            $positions = [$i];
            $end = $i + 1;
            while ($end < $length) {
                if ($segments[$end]['type'] === 'tag') {
                    $positions[] = $end;
                    $end++;
                    continue;
                }
                if ($segments[$end]['type'] === 'text' && trim($segments[$end]['text']) === '' && isset($segments[$end + 1]) && $segments[$end + 1]['type'] === 'tag') {
                    $end++;
                    continue;
                }
                break;
            }
            if (count($positions) > 4) {
                $split = $positions[2] + 1;
                array_push($result, ...array_slice($segments, $i, $split - $i));
                $result[] = ['type' => 'tag-overflow', 'count' => count($positions) - 3, 'segments' => array_slice($segments, $split, $end - $split)];
            } else {
                array_push($result, ...array_slice($segments, $i, $end - $i));
            }
            $i = $end - 1;
        }
        return $result;
    }

    public static function emoticons(string $text): string
    {
        return InlineText::map($text, self::emoticonSegment(...));
    }

    /**
     * @param list<string> $hiddenHashes
     * @return list<array<string, string>>
     */
    public static function text(string $text, array $hiddenHashes = [], int $contentId = 0, int $commentId = 0): array
    {
        $segments = [];
        foreach (InlineText::parts($text) as [$type, $raw]) {
            if ($type === 'text') {
                array_push($segments, ...self::segments($raw));
                continue;
            }
            [$url, $tail] = LinkParser::splitTail($raw);
            $link = LinkParser::fromRaw($url);
            $internal = Links::isInternal($url);
            if ($internal || $link === null || !in_array((string) ($link['url_hash'] ?? ''), $hiddenHashes, true)) {
                $href = $internal ? Links::internalPath($url) : (string) ($link['normalized_url'] ?? '');
                $segments[] = ['type' => $href !== '' ? 'link' : 'text', 'text' => $url, 'url' => $href, 'outbound_url' => !$internal && $link !== null && $contentId > 0 ? ContentLinks::navigation($contentId, (string) $link['url_hash'], $commentId) : $href];
            }
            if ($tail !== '') {
                $segments[] = ['type' => 'text', 'text' => $tail];
            }
        }
        return $segments;
    }

    /** @param array<mixed> $link */
    private static function outbound(array $link, int $id): string
    {
        $url = (string) ($link['normalized_url'] ?? '');
        $parsed = LinkParser::fromRaw($url);
        return $id > 0 && $parsed !== null && !Links::isInternal($url) ? ContentLinks::navigation($id, (string) $parsed['url_hash'], 0) : $url;
    }

    /** @return list<array<string, string>> */
    private static function segments(string $text): array
    {
        // Use the same boundaries as the server presentation and stored stable IDs.
        $pattern = '/(?<![\p{L}\p{N}\p{M}_.@#-])(?|(@)([\p{L}\p{N}](?:[\p{L}\p{N}\p{M}_-]|\.(?=[\p{L}\p{N}\p{M}_-]))*)|(#)([\p{L}\p{N}][\p{L}\p{N}\p{M}_-]*))/u';
        preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE);
        $ids = [];
        foreach ($matches[2] as $i => [$value]) {
            if ($matches[1][$i][0] === '@' && ctype_digit($value)) {
                $ids[] = (int) $value;
            }
        }
        $users = Mentions::author_mention_users_by_ids($ids);
        $segments = [];
        $offset = 0;
        foreach ($matches[0] as $i => [$token, $position]) {
            if ($position > $offset) {
                $segments[] = ['type' => 'text', 'text' => self::emoticonSegment(substr($text, $offset, $position - $offset))];
            }
            $value = $matches[2][$i][0];
            $symbol = $matches[1][$i][0];
            $user = ctype_digit($value) ? ($users[(int) $value] ?? null) : null;
            if ($symbol === '@' && $user !== null) {
                $segments[] = ['type' => 'mention', 'text' => '@' . $user['handle'], 'url' => Profiles::author_url((int) $value)];
            } elseif ($symbol === '#' && Tags::normalizeTag($value) !== '') {
                $tag = Tags::normalizeTag($value);
                $segments[] = ['type' => 'tag', 'text' => '#' . $tag, 'url' => Tags::tag_url($tag)];
            } else {
                $segments[] = ['type' => 'text', 'text' => $token];
            }
            $offset = $position + strlen($token);
        }
        if ($offset < strlen($text)) {
            $segments[] = ['type' => 'text', 'text' => self::emoticonSegment(substr($text, $offset))];
        }
        return $segments;
    }

    private static function emoticonSegment(string $text): string
    {
        $pattern = '/(?<![\\p{L}\\p{N}_])(<3|<2|:-?\\)|:-?\\(|:-?D|;-?\\)|;-?\\(|:-?P|;-?P|:-?\\/)(?![\\p{L}\\p{N}_])/iu';
        $map = [
            '<2' => '❤️',
            '<3' => '❤️',
            ':)' => '🙂',
            ':-)' => '🙂',
            ':(' => '🙁',
            ':-(' => '🙁',
            ':d' => '😄',
            ':-d' => '😄',
            ';)' => '😉',
            ';-)' => '😉',
            ';(' => '😢',
            ';-(' => '😢',
            ':p' => '😛',
            ':-p' => '😛',
            ';p' => '😜',
            ';-p' => '😜',
            ':-/' => '😕',
        ];

        return (string) preg_replace_callback($pattern, static function (array $match) use ($map): string {
            $token = strtolower((string) $match[1]);

            return $map[$token] ?? (string) $match[0];
        }, $text);
    }
}
