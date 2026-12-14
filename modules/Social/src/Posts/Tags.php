<?php
declare(strict_types=1);

namespace TinyCat\Social\Posts;

use Throwable;
use TinyCat\Core\Text\InlineText;
use TinyCat\Core\Text\Text;
use TinyCat\Database\Connection;
use TinyCat\Database\Query;
use TinyCat\Database\Transactions;
use TinyCat\Http\LocalUrls;
use TinyCat\Support\Cache;
use TinyCat\Support\Dates;
use TinyCat\Support\Values;

final class Tags
{
    public const MAX_BYTES = 32;

    private const TAG_PATTERN = '/(?<![\p{L}\p{N}\p{M}_.@#-])#([\p{L}\p{N}][\p{L}\p{N}\p{M}_-]*)/u';

    public static function status_term_id(string $tag): int
    {
        $tag = Tags::normalizeTag($tag);

        if ($tag === '') {
            return 0;
        }

        $term = Query::select('SELECT id, name FROM social_terms')
            ->where('name = ?', $tag)
            ->limit(1)
            ->one();
        $id = (int) ($term['id'] ?? 0);

        if ($id > 0) {
            if ((string) ($term['name'] ?? '') !== $tag) {
                Connection::update('social_terms', ['name' => $tag], ['id' => $id]);
            }

            return $id;
        }

        try {
            return (int) Connection::insert('social_terms', ['name' => $tag]);
        } catch (Throwable $exception) {
            if (!Connection::uniqueViolation($exception)) {
                throw $exception;
            }

            $term = Query::select('SELECT id, name FROM social_terms')
                ->where('name = ?', $tag)
                ->limit(1)
                ->one();
            $id = (int) ($term['id'] ?? 0);

            if ($id > 0 && (string) ($term['name'] ?? '') !== $tag) {
                Connection::update('social_terms', ['name' => $tag], ['id' => $id]);
            }

            return $id;
        }
    }

    public static function status_term_id_exact(string $tag): int
    {
        $tag = Tags::normalizeTag($tag);

        if ($tag === '') {
            return 0;
        }

        foreach (Query::select('SELECT id, name FROM social_terms')->where('name = ?', $tag)->all() as $term) {
            if ((string) ($term['name'] ?? '') === $tag) {
                return (int) ($term['id'] ?? 0);
            }
        }

        return 0;
    }

    /**
     * @param array<mixed> $tags
     */
    public static function status_sync_tags(int $contentId, array $tags): void
    {
        if ($contentId < 1) {
            return;
        }

        Transactions::run(static function () use ($contentId, $tags): void {
            $previousTermIds = Tags::status_term_ids_for_content($contentId);
            Connection::delete('social_post_tags', ['content_id' => $contentId]);

            foreach ($tags as $tag) {
                $termId = Tags::status_term_id((string) $tag);

                if ($termId < 1) {
                    continue;
                }

                try {
                    Connection::insert('social_post_tags', [
                        'content_id' => $contentId,
                        'term_id' => $termId,
                    ]);
                } catch (Throwable $exception) {
                    if (!Connection::uniqueViolation($exception)) {
                        throw $exception;
                    }
                    // A duplicate pair can happen under a concurrent attach.
                }
            }

            Tags::status_cleanup_unused_term_ids($previousTermIds);
        });
    }

    /**
     * @return array<mixed>
     */
    public static function status_term_ids_for_content(int $contentId): array
    {
        if ($contentId < 1) {
            return [];
        }

        return Values::positive_int_ids(array_column(
            Connection::all('SELECT term_id FROM social_post_tags WHERE content_id = ?', [$contentId]),
            'term_id'
        ));
    }

    /**
     * @param array<mixed> $termIds
     */
    public static function status_cleanup_unused_term_ids(array $termIds): void
    {
        $termIds = Values::positive_int_ids($termIds);

        if ($termIds === []) {
            return;
        }

        foreach (array_chunk($termIds, 100) as $chunk) {
            $placeholders = implode(', ', array_fill(0, count($chunk), '?'));
            Connection::exec(
                'DELETE FROM social_terms
                    WHERE id IN (' . $placeholders . ')
                        AND NOT EXISTS (
                            SELECT 1
                            FROM social_post_tags ct
                            WHERE ct.term_id = social_terms.id
                        )',
                $chunk
            );
        }
    }

    public static function tag_url(string $tag): string
    {
        $tag = Tags::normalizeTag($tag);

        return LocalUrls::resolve($tag !== '' ? '/tag/' . rawurlencode($tag) : '/');
    }

    public static function tag_feed_url(string $tag, string $media = ''): string
    {
        $tag = Tags::normalizeTag($tag);

        $media = Archive::type($media);
        return $tag !== '' ? '/tag/' . rawurlencode($tag) . '/feed' . ($media !== '' ? '?media=' . $media : '') : '/';
    }

    /**
     * @return array<mixed>
     */
    public static function public_trending_tags(int $limit = 8, int $days = 7, bool $compute = true): array
    {
        $limit = max(1, min(30, $limit));
        $days = max(1, min(365, $days));
        $since = Dates::dateDb('-' . $days . ' days');
        $cacheKey = 'public_trending_tags_v3_' . $limit . '_' . $days;

        return Cache::rememberArray($cacheKey, 3600, static function () use ($limit, $since): array {
            $feedIndex = ' FORCE INDEX (content_sidebar_index)';
            $rows = Query::select(
                'SELECT t.id,
                        t.name,
                        COUNT(*) AS posts_count,
                        MAX(c.published_at) AS latest_at
                    FROM social_posts c' . $feedIndex . '
                    INNER JOIN users u ON u.id = c.author_id
                    INNER JOIN social_post_tags ct ON ct.content_id = c.id
                    INNER JOIN social_terms t ON t.id = ct.term_id'
            )

                ->where('c.published_at >= ?', $since)
                ->where('c.published_at <= ? AND c.status = \'published\'', Dates::dateDb())
                ->where('u.status = ?', 'active')
                ->group('t.id, t.name')
                ->order('posts_count DESC, latest_at DESC, t.name ASC')
                ->limit($limit)
                ->all();

            $tags = [];

            foreach ($rows as $row) {
                $name = Tags::normalizeTag((string) ($row['name'] ?? ''));

                if ($name === '') {
                    continue;
                }

                $tags[] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'name' => $name,
                    'url' => '/tag/' . rawurlencode($name),
                    'posts_count' => (int) ($row['posts_count'] ?? 0),
                ];
            }

            return $tags;
        }, refresh: $compute);
    }

    public static function normalizeTag(string $tag): string
    {
        $tag = Text::slug(ltrim(trim($tag), "# \t\n\r\0\x0B"));
        return !ctype_digit($tag) && strlen($tag) <= self::MAX_BYTES ? $tag : '';
    }

    /** @return list<string> */
    public static function tagTokens(string $text): array
    {
        if (!preg_match_all(self::TAG_PATTERN, InlineText::withoutLinks($text), $matches)) {
            return [];
        }
        return array_values(array_filter($matches[1], static fn (string $tag): bool => preg_match('/^\p{N}+$/u', $tag) !== 1));
    }

    /** @return list<string> */
    public static function extractTags(string $text): array
    {
        $tags = [];
        foreach (self::tagTokens($text) as $token) {
            $tag = self::normalizeTag($token);
            if ($tag !== '') {
                $tags[$tag] = $tag;
            }
        }
        return array_values($tags);
    }

    public static function normalizeTagText(string $text): string
    {
        return InlineText::map($text, static fn (string $part): string => (string) preg_replace_callback(self::TAG_PATTERN, static function (array $match): string {
            $tag = self::normalizeTag($match[1]);
            return $tag !== '' ? '#' . $tag : $match[0];
        }, $part));
    }
}
