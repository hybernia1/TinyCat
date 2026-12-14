<?php
declare(strict_types=1);

namespace TinyCat\Core\Notifications;

use TinyCat\Core\Modules\Resources;
use TinyCat\Database\Connection;
use TinyCat\Database\Transactions;
use TinyCat\Support\Dates;

/** Durable inbox writes; subject meaning and mail delivery belong to the producer. */
final class Delivery
{
    public static function available(): bool
    {
        return Resources::registries()->entries->notificationInbox;
    }

    /** @param array<string, mixed>|null $payload
     * @return array{id: int, created: bool} */
    public static function record(int $userId, string $type, string $key, ?int $actorId = null, ?array $payload = null, bool $refresh = true, ?int $subjectId = null): array
    {
        if ($userId < 1 || ($actorId !== null && $actorId < 1) || preg_match('/^[a-z][a-z0-9_.-]{0,39}$/D', $type) !== 1 || $key === '' || mb_strlen($key) > 190) {
            throw new \InvalidArgumentException('Invalid notification identity.');
        }
        $definition = Types::find($type) ?? throw new \InvalidArgumentException('Unregistered notification type: ' . $type);
        $definition->validateSubject($subjectId);
        $now = Dates::dateDb();
        $data = ['user_id' => $userId, 'actor_id' => $actorId, 'type' => $type, 'subject_id' => $subjectId, 'notification_key' => $key, 'payload_json' => $payload === null ? null : json_encode($payload, JSON_THROW_ON_ERROR), 'read_at' => null, 'created_at' => $now, 'updated_at' => $now];
        try {
            return ['id' => (int) Connection::insert('notifications', $data), 'created' => true];
        } catch (\Throwable $error) {
            if (!Connection::uniqueViolation($error)) {
                throw $error;
            }
            if ($refresh) {
                unset($data['user_id'], $data['notification_key'], $data['created_at']);
                Connection::update('notifications', $data, ['user_id' => $userId, 'notification_key' => $key]);
            }
            return ['id' => (int) Connection::value('SELECT id FROM notifications WHERE user_id = ? AND notification_key = ?', [$userId, $key]), 'created' => false];
        }
    }

    /** @param non-empty-list<string> $types */
    public static function remove(int $subjectId, array $types): void
    {
        if ($subjectId < 1 || !self::available()) {
            return;
        }
        foreach ($types as $type) {
            Connection::exec('DELETE FROM notifications WHERE type = ? AND subject_id = ?', [$type, $subjectId]);
        }
    }

    /** SQL fragments are fixed owner definitions, never request input.
     * MySQL DELETE subqueries can become dependent scans; a join uses the same subject indexes directly.
     * @param list<mixed> $params
     * @param non-empty-list<string> $types */
    public static function removeSubjects(string $from, string $subject, string $where, array $params, array $types): void
    {
        if (!self::available()) {
            return;
        }
        // Equality on the first index column permits a ref lookup on (type, subject_id).
        // An IN list here can turn the delete target into a repeated full scan.
        $sql = 'DELETE n FROM ' . $from . ' INNER JOIN notifications n ON n.subject_id = ' . $subject . ' AND n.type = ? WHERE ' . $where;
        foreach ($types as $type) {
            Connection::exec($sql, [$type, ...$params]);
        }
    }

    /** Owner supplies fixed SQL selection and opaque identity mapping.
     * @param list<mixed> $params
     * @param callable(array<string, mixed>): array{subject_id: int, notification_key: string} $identity */
    public static function remap(string $where, array $params, callable $identity): void
    {
        if (!self::available()) {
            return;
        }
        Transactions::run(static function () use ($where, $params, $identity): void {
            foreach (Connection::all('SELECT * FROM notifications WHERE ' . $where . ' ORDER BY id FOR UPDATE', $params) as $row) {
                $mapped = $identity($row);
                $existing = Connection::one('SELECT * FROM notifications WHERE user_id=? AND notification_key=? AND id<>? FOR UPDATE', [$row['user_id'], $mapped['notification_key'], $row['id']]);
                if ($existing !== null) {
                    Connection::update('notifications', [
                        'subject_id' => $mapped['subject_id'],
                        'read_at' => $row['read_at'] === null || $existing['read_at'] === null ? null : max($row['read_at'], $existing['read_at']),
                        'created_at' => min($row['created_at'], $existing['created_at']),
                        'updated_at' => max($row['updated_at'], $existing['updated_at']),
                    ], ['id' => $existing['id']]);
                    Connection::delete('notifications', ['id' => $row['id']]);
                } else {
                    Connection::update('notifications', ['subject_id' => $mapped['subject_id'], 'notification_key' => $mapped['notification_key']], ['id' => $row['id']]);
                }
            }
        });
    }
}
