<?php
declare(strict_types=1);

namespace TinyCat\Social\Profiles;

use TinyCat\Database\Connection;
use TinyCat\Database\Query;
use TinyCat\Social\Posts\NotificationEvents;

final class Following
{
    public static function author_unfollow(int $followerId, int $authorId): void
    {
        if ($followerId < 1 || $authorId < 1 || $followerId === $authorId) {
            return;
        }

        Connection::delete('user_followers', [
            'user_id' => $authorId,
            'follower_id' => $followerId,
        ]);
    }

    public static function author_is_followed(int $followerId, int $authorId): bool
    {
        if ($followerId < 1 || $authorId < 1 || $followerId === $authorId) {
            return false;
        }

        return (int) Connection::value(
            'SELECT COUNT(*)
                FROM user_followers
                WHERE user_id = ?
                    AND follower_id = ?',
            [$authorId, $followerId]
        ) > 0;
    }

    public static function author_follow(int $followerId, int $authorId): void
    {
        if ($followerId < 1 || $authorId < 1 || $followerId === $authorId) {
            return;
        }

        if (Following::author_is_followed($followerId, $authorId)) {
            return;
        }

        try {
            Connection::insert('user_followers', ['user_id' => $authorId, 'follower_id' => $followerId]);
        } catch (\PDOException $exception) {
            if (!Connection::uniqueViolation($exception)) {
                throw $exception;
            }
            return;
        }
        NotificationEvents::notifyFollowedUser($authorId, ['id' => $followerId]);
    }

    /**
     * @return array<mixed>
     */
    public static function author_follow_counts(int $authorId): array
    {
        if ($authorId < 1) {
            return ['followers' => 0, 'following' => 0];
        }

        $counts = Connection::one(
            'SELECT
                    (
                        SELECT COUNT(*)
                        FROM user_followers
                        WHERE user_id = ?
                    ) AS followers,
                    (
                        SELECT COUNT(*)
                        FROM user_followers
                        WHERE follower_id = ?
                    ) AS following',
            [$authorId, $authorId]
        ) ?? [];

        return [
            'followers' => (int) ($counts['followers'] ?? 0),
            'following' => (int) ($counts['following'] ?? 0),
        ];
    }

    /**
     * @return array<mixed>
     */
    public static function author_following_profiles(int $authorId, int $limit = 12, string $cursorAt = '', int $cursorId = 0): array
    {
        if ($authorId < 1) {
            return [];
        }

        $limit = max(1, min(100, $limit));
        $params = [$authorId, 'active'];
        [$cursorSql, $cursorParams] = Query::seek(['uf.created_at' => 'DESC', 'uf.user_id' => 'ASC'], Query::dateCursor($cursorAt, $cursorId));
        array_push($params, ...$cursorParams);

        return Connection::all(
            'SELECT u.id,
                    u.username,
                    u.username AS name,
                    u.avatar_exists,  u.avatar_version,
                    u.updated_at,
                    uf.created_at AS followed_at
                FROM user_followers uf
                INNER JOIN users u ON u.id = uf.user_id
                WHERE uf.follower_id = ?
                    AND u.status = ?' . ($cursorSql !== '' ? ' AND ' . $cursorSql : '') . '
                ORDER BY uf.created_at DESC, uf.user_id ASC
                LIMIT ' . $limit,
            $params
        );
    }

    /**
     * @param array<mixed> $profiles
     * @return array<mixed>
     */
    public static function author_following_cursor_params(array $profiles): array
    {
        $last = $profiles !== [] ? end($profiles) : [];
        return Query::dateCursor((string) ($last['followed_at'] ?? ''), (int) ($last['id'] ?? 0));
    }

    /**
     * @return array<mixed>
     */
    public static function public_following_author_ids(int $userId): array
    {
        static $cache = [];

        if ($userId < 1) {
            return [];
        }

        if (array_key_exists($userId, $cache)) {
            return $cache[$userId];
        }

        $ids = array_map(
            static fn (array $row): int => (int) ($row['user_id'] ?? 0),
            Connection::all('SELECT user_id FROM user_followers WHERE follower_id = ? LIMIT 1001', [$userId])
        );
        $ids[] = $userId;
        $ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));

        return $cache[$userId] = $ids;
    }

    public static function author_following_modal_id(int $authorId): string
    {
        return 'following-modal-' . max(0, $authorId);
    }

    public static function author_following_api_url(int $authorId, string $cursorAt = '', int $cursorId = 0): string
    {
        return '/api/social/profiles/' . $authorId . '/following?' . http_build_query(['cursor_at' => $cursorAt, 'cursor_id' => $cursorId]);
    }
}
