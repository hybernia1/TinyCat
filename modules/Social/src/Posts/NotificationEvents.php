<?php
declare(strict_types=1);

namespace TinyCat\Social\Posts;

use TinyCat\Core\Mail\Templates;
use TinyCat\Core\Notifications\Delivery;
use TinyCat\Core\Notifications\Types;
use TinyCat\Core\Text\InlineText;
use TinyCat\Core\Text\Text;
use TinyCat\Database\Connection;
use TinyCat\Database\Transactions;
use TinyCat\Http\LocalUrls;
use TinyCat\Social\Discussion\Comments;
use TinyCat\Social\Profiles\Roles;
use TinyCat\Support\Localization;

/** Records social notifications and requests email only after a new inbox entry commits. */
final class NotificationEvents
{
    /** @var array<int, string> */
    private static array $recipientRoles = [];

    public static function create(
        int $userId,
        string $type,
        int $actorId,
        int $contentId = 0,
        int $commentId = 0,
        string $key = ''
    ): void {
        if (!Delivery::available()) {
            return;
        }
        if (
            $userId < 1
            || $actorId < 1
            || $userId === $actorId
            || !Roles::receivesNotifications(self::recipientRole($userId))
        ) {
            return;
        }

        $type = Text::plain_text_limit($type, 40);

        if ($type === '') {
            return;
        }

        $key = Text::plain_text_limit(
            $key !== '' ? $key : $type . ':' . $contentId . ':' . $commentId . ':' . $actorId,
            190
        );
        $subjectId = match ($type) {
            'follow' => null,
            'content_comment', 'comment_like', 'comment_mention' => $commentId > 0 ? $commentId : null,
            default => $contentId > 0 ? $contentId : null,
        };
        $record = Delivery::record($userId, $type, $key, $actorId, subjectId: $subjectId);

        if ($record['created']) {
            Transactions::afterCommit(static function () use ($type, $userId, $actorId, $contentId): void {
                self::sendEmail($type, $userId, $actorId, $contentId);
            });
        }
    }

    /** @return list<int> */
    public static function mentionedUserIds(string $text): array
    {
        if (!Delivery::available()) {
            return [];
        }
        if ($text === '' || !preg_match_all(Mentions::mention_id_pattern(), InlineText::withoutLinks($text), $matches)) {
            return [];
        }

        $candidateIds = array_values(array_unique(array_filter(
            array_map('intval', (array) ($matches[1] ?? [])),
            static fn (int $id): bool => $id > 0
        )));
        $users = Mentions::author_mention_users_by_ids($candidateIds);
        $ids = [];

        foreach ($candidateIds as $id) {
            if (isset($users[$id])) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<mixed> $skipUserIds
     */
    public static function notifyMentions(
        string $body,
        array $actor,
        int $contentId,
        int $commentId = 0,
        array $skipUserIds = []
    ): void {
        if (!Delivery::available()) {
            return;
        }
        if ($body === '' || $contentId < 1) {
            return;
        }

        $actorId = (int) ($actor['id'] ?? 0);

        if ($actorId < 1 || !Roles::receivesNotifications((string) ($actor['role'] ?? ''))) {
            return;
        }

        $mentionedIds = self::mentionedUserIds($body);

        if ($mentionedIds === []) {
            return;
        }

        $skip = [$actorId => true];

        foreach ($skipUserIds as $skipUserId) {
            $skipUserId = (int) $skipUserId;

            if ($skipUserId > 0) {
                $skip[$skipUserId] = true;
            }
        }

        $type = $commentId > 0 ? 'comment_mention' : 'content_mention';
        $key = $type . ':' . $contentId . ':' . max(0, $commentId) . ':' . $actorId;

        foreach ($mentionedIds as $mentionedId) {
            if (!isset($skip[$mentionedId])) {
                self::create($mentionedId, $type, $actorId, $contentId, $commentId, $key);
            }
        }
    }

    /** @param array<string, mixed> $actor */
    public static function notifyContentOwner(
        string $type,
        int $contentId,
        array $actor,
        int $commentId = 0
    ): void {
        if (!Delivery::available()) {
            return;
        }
        if ($contentId < 1) {
            return;
        }

        $status = Repository::find($contentId);
        $ownerId = (int) ($status['author_id'] ?? 0);
        $actorId = (int) ($actor['id'] ?? 0);

        if ($ownerId < 1 || $actorId < 1 || $ownerId === $actorId) {
            return;
        }

        $key = match ($type) {
            'content_like' => 'content_like:' . $contentId . ':' . $actorId,
            'content_comment' => 'content_comment:' . $contentId . ':' . $commentId,
            default => $type . ':' . $contentId . ':' . $commentId . ':' . $actorId,
        };

        self::create($ownerId, $type, $actorId, $contentId, $commentId, $key);
    }

    /** @param array<string, mixed> $actor */
    public static function notifyFollowedUser(int $userId, array $actor): void
    {
        if (!Delivery::available()) {
            return;
        }
        $actorId = (int) ($actor['id'] ?? 0);

        if ($userId < 1 || $actorId < 1 || $userId === $actorId) {
            return;
        }

        self::create($userId, 'follow', $actorId, 0, 0, 'follow:' . $userId . ':' . $actorId);
    }

    /** @param array<string, mixed> $actor */
    public static function notifyCommentOwner(int $commentId, array $actor): void
    {
        if (!Delivery::available()) {
            return;
        }
        if ($commentId < 1) {
            return;
        }

        $comment = Comments::status_comment_find($commentId);
        $ownerId = (int) ($comment['user_id'] ?? 0);
        $actorId = (int) ($actor['id'] ?? 0);
        $contentId = (int) ($comment['content_id'] ?? 0);

        if ($ownerId < 1 || $actorId < 1 || $ownerId === $actorId || $contentId < 1) {
            return;
        }

        self::create(
            $ownerId,
            'comment_like',
            $actorId,
            $contentId,
            $commentId,
            'comment_like:' . $commentId . ':' . $actorId
        );
    }

    private static function recipientRole(int $userId): string
    {
        if (!array_key_exists($userId, self::$recipientRoles)) {
            self::$recipientRoles[$userId] = (string) Connection::value(
                'SELECT role FROM users WHERE id = ? LIMIT 1',
                [$userId]
            );
        }

        return self::$recipientRoles[$userId];
    }

    private static function sendEmail(string $type, int $userId, int $actorId, int $contentId): void
    {
        if (!class_exists(Templates::class)) {
            return;
        }
        $template = Types::find($type)?->emailTemplate;

        if ($template === null) {
            return;
        }

        Templates::email_template_send($template, $userId, static function () use ($actorId, $contentId): array {
            $actor = Templates::email_user($actorId);
            return [
                'actor' => (string) ($actor['username'] ?? Localization::t('notifications.someone')),
                'actor_url' => LocalUrls::absolute('/author/' . $actorId),
                'content_url' => $contentId > 0 ? LocalUrls::absolute('/status/' . $contentId) : '',
            ];
        });
    }
}
