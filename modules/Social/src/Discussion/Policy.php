<?php
declare(strict_types=1);
namespace TinyCat\Social\Discussion;

use TinyCat\Social\Posts\Actions;
use TinyCat\Social\Posts\NotificationEvents;
use TinyCat\Social\Posts\NotificationHistory;

/** Social authorization, quotas and notification semantics remain owned by Social. */
final class Policy
{
    /**
     * @param array<string, mixed>|null $actor
     * @return array{id: int, read: bool, interact: bool, manage: bool}|null */
    public static function resolve(int $id, ?array $actor): ?array
    {
        $post = \TinyCat\Social\Posts\Repository::find($id);
        if ($post === null || $post['author_status'] !== 'active') { return null; }
        return ['id' => $id, 'read' => \TinyCat\Social\Posts\Repository::visible($post), 'interact' => $actor !== null, 'manage' => \TinyCat\Social\Posts\Repository::canManage($post, $actor)];
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $data */
    public static function before(string $action, array $actor, array $data): void
    {
        if (($data['explicit'] ?? false) && in_array($action, ['react', 'comment_like'], true)) { Actions::status_json_require_session_interval($action); }
        if ($action === 'comment' || (in_array($action, ['react', 'comment_like'], true) && $data['liked'])) {
            Actions::status_json_require_not_muted($actor);
        } elseif ($action === 'comment_update' && !\TinyCat\Core\Identity\Roles::isAdmin($actor)) { Actions::status_json_require_not_muted($actor); }
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $data
     * @param array{id: int, read: bool, interact: bool, manage: bool} $target */
    public static function event(string $action, array $target, array $actor, array $data): void
    {
        $commentId = (int) ($data['comment_id'] ?? 0);
        if (($data['explicit'] ?? false) && in_array($action, ['react', 'comment_like'], true)) {
            [$key, $interval] = \TinyCat\Social\Moderation\ActionPolicy::cooldown($action);
            \TinyCat\Database\Transactions::afterCommit(static function () use ($key, $interval): void { \TinyCat\Core\Security\RateLimiter::session_action_retry_after('status_' . $key, $interval); });
        }
        if ($action === 'comment_removed') { NotificationHistory::removeForComment($commentId); return; }
        if ($action === 'comment') {
            \TinyCat\Social\Moderation\Restrictions::moderation_record_action($actor, 'comment');
            NotificationEvents::notifyContentOwner('content_comment', $target['id'], $actor, $commentId);
            $post = \TinyCat\Social\Posts\Repository::find($target['id']);
            NotificationEvents::notifyMentions((string) $data['body'], $actor, $target['id'], $commentId, [(int) ($post['author_id'] ?? 0)]);
        } elseif (in_array($action, ['react', 'comment_like'], true) && $data['liked']) {
            \TinyCat\Social\Moderation\Restrictions::moderation_record_action($actor, 'like');
            if ($action === 'react') { NotificationEvents::notifyContentOwner('content_like', $target['id'], $actor); }
            else { NotificationEvents::notifyCommentOwner($commentId, $actor); }
        } elseif ($action === 'comment_update') {
            $post = \TinyCat\Social\Posts\Repository::find($target['id']);
            $skip = array_merge(NotificationEvents::mentionedUserIds((string) ($data['before']['body'] ?? '')), [(int) ($post['author_id'] ?? 0)]);
            NotificationEvents::notifyMentions((string) $data['body'], $actor, $target['id'], $commentId, $skip);
        }
    }
}
