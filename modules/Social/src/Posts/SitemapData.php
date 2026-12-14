<?php
declare(strict_types=1);

namespace TinyCat\Social\Posts;

use InvalidArgumentException;
use TinyCat\Database\Connection;
use TinyCat\Support\Dates;

if (!defined('TINYCAT')) {
    http_response_code(403);
    exit('Forbidden');
}

/**
 * Owns TinyCat sitemap sections.
 */
final class SitemapData
{
    public static function count(string $section): int
    {
        $section = strtolower(trim($section));

        return match ($section) {
            'tags' => (int) Connection::value('SELECT COUNT(*) FROM social_terms t WHERE ' . self::publicTagPredicate(), [Dates::dateDb()]),
            'status' => (int) Connection::value(
                'SELECT COUNT(*)
                    FROM social_posts c
                    INNER JOIN users u ON u.id = c.author_id
                    WHERE u.status = ?
                        AND c.published_at <= ? AND c.status = \'published\'',
                ['active', Dates::dateDb()]
            ),
            default => throw new InvalidArgumentException('Sitemap section is not registered: ' . $section),
        };
    }

    /** @return list<array{url: string, last_modified: ?string, image_url?: string}> */
    public static function entries(string $section, int $limit, int $offset): array
    {
        $section = strtolower(trim($section));
        $limit = max(1, min(1000, $limit));
        $offset = max(0, $offset);

        // The public sitemap contract uses offsets. Skip narrow IDs before fetching display data.
        $rows = match ($section) {
            'tags' => Connection::all(
                'SELECT t.id, t.name FROM (
                    SELECT t.id FROM social_terms t WHERE ' . self::publicTagPredicate() . '
                    ORDER BY t.id ASC LIMIT ' . $limit . ' OFFSET ' . $offset . '
                ) selected INNER JOIN social_terms t ON t.id = selected.id ORDER BY t.id ASC',
                [Dates::dateDb()]
            ),
            'status' => Connection::all(
                'SELECT selected.id, ci.path AS image_path FROM (
                    SELECT c.id FROM social_posts c INNER JOIN users u ON u.id = c.author_id
                    WHERE u.status = ? AND c.published_at <= ? AND c.status = \'published\'
                    ORDER BY c.id ASC LIMIT ' . $limit . ' OFFSET ' . $offset . '
                ) selected LEFT JOIN social_post_images ci ON ci.content_id = selected.id ORDER BY selected.id ASC',
                ['active', Dates::dateDb()]
            ),
            default => throw new InvalidArgumentException('Sitemap section is not registered: ' . $section),
        };

        $entries = [];
        foreach ($rows as $row) {
            $url = match ($section) {
                'tags' => ($tag = Tags::normalizeTag((string) ($row['name'] ?? ''))) !== '' ? Tags::tag_url($tag) : '',
                default => Repository::url((int) ($row['id'] ?? 0)),
            };

            if ($url !== '') {
                $entry = [
                    'url' => $url,
                    'last_modified' => isset($row['last_modified']) ? (string) $row['last_modified'] : null,
                ];
                $imageUrl = ImageStorage::files()->url((string) ($row['image_path'] ?? ''));
                if ($imageUrl !== '') {
                    $entry['image_url'] = $imageUrl;
                }
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    private static function publicTagPredicate(): string
    {
        // Avoid indexing orphan tags and tags used only by hidden or future posts.
        return "EXISTS (SELECT 1 FROM social_post_tags ct INNER JOIN social_posts c ON c.id = ct.content_id
            INNER JOIN users u ON u.id = c.author_id WHERE ct.term_id = t.id AND u.status = 'active'
            AND c.published_at <= ? AND c.status = 'published')";
    }
}
