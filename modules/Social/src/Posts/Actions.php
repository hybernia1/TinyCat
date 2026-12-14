<?php
declare(strict_types=1);

namespace TinyCat\Social\Posts;

use LengthException;
use Throwable;
use TinyCat\Core\Files\InvalidFile;
use TinyCat\Core\Identity\Roles;
use TinyCat\Core\Runtime\Failure;
use TinyCat\Core\Security\RateLimiter;
use TinyCat\Core\Security\RequestLimits;
use TinyCat\Core\Text\Text;
use TinyCat\Database\AfterCommitFailed;
use TinyCat\Database\Connection;
use TinyCat\Database\Transactions;
use TinyCat\Http\Request;
use TinyCat\Http\Response;
use TinyCat\Social\Discussion\Comments;
use TinyCat\Social\Discussion\Interactions;
use TinyCat\Social\Moderation\ActionPolicy;
use TinyCat\Social\Moderation\Reports;
use TinyCat\Social\Moderation\Restrictions;
use TinyCat\Support\Dates;
use TinyCat\Support\Localization;

/** HTTP actions orchestrate input, policies and domain operations. */
final class Actions
{
    public static function status_json_require_session_interval(string $action): void
    {
        [$key, $intervalMs] = ActionPolicy::cooldown($action);
        $retryAfter = RateLimiter::session_action_retry_after('status_' . $key, $intervalMs, false);

        if ($retryAfter > 0) {
            if (!headers_sent()) {
                header('Retry-After: ' . max(1, (int) ceil($retryAfter / 1000)));
            }

            Response::error(
                Localization::t('moderation.messages.action_too_fast'),
                429,
                'action_too_fast',
                [
                    'retry_after' => max(1, (int) ceil($retryAfter / 1000)),
                    'retry_after_ms' => $retryAfter,
                    'interval_ms' => $intervalMs,
                ]
            );
        }
    }

    /**
     * @param array<mixed> $user
     */
    public static function status_json_require_not_muted(array $user): void
    {
        $mutedUntil = Restrictions::user_muted_until($user);

        if ($mutedUntil !== '') {
            Response::error(Localization::t('moderation.messages.account_muted', ['until' => Dates::displayDateTime($mutedUntil)]), 403, 'muted', [], ['until' => Dates::displayDateTime($mutedUntil)]);
        }
    }

    /**
     * @param array<mixed> $user
     */
    public static function status_json_require_unique_body(array $user, string $body, int $ignoreId = 0): void
    {
        $userId = (int) ($user['id'] ?? 0);
        $fingerprint = Restrictions::moderation_body_fingerprint($body);

        if ($userId < 1 || strlen(trim($body)) < 12 || $fingerprint === '') {
            return;
        }

        $rows = Connection::all(
            'SELECT id, body FROM social_posts WHERE author_id = ? AND published_at >= ? ORDER BY id DESC LIMIT 30',
            [$userId, Dates::dateDb('-1 day')]
        );

        foreach ($rows as $row) {
            if ((int) ($row['id'] ?? 0) === $ignoreId) {
                continue;
            }

            if (Restrictions::moderation_body_fingerprint((string) ($row['body'] ?? '')) === $fingerprint) {
                Response::error(Localization::t('moderation.messages.duplicate_body'), 422, 'duplicate_body');
            }
        }
    }

    /**
     * @param array<mixed> $user
     * @return array<mixed>
     */
    public static function status_json_create(array $user): array
    {
        $draft = self::prepareDraft();
        $userId = (int) ($user['id'] ?? 0);
        $body = $draft->body;
        $imageFile = Request::current()->files()['image'] ?? null;
        $hasImage = is_array($imageFile) && (int) ($imageFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

        if (trim($body) === '' && !$hasImage) {
            Response::error(Localization::t('account.messages.status_required'), 422, 'status_required', [
                'errors' => ['body' => [Localization::t('account.messages.status_required')]],
            ]);
        }

        if ($hasImage && !ImageStorage::current()->policy->enabled) {
            Response::error(Localization::t('account.messages.status_image_disabled'), 403, 'status_image_disabled');
        }

        Actions::status_json_require_not_muted($user);
        Actions::status_json_require_unique_body($user, $body);

        $image = null;

        if ($hasImage) {
            RequestLimits::requireAllowed('upload', $userId);
        }
        $preparedLinks = Links::prepareLinks($draft->links);
        try {
            $image = $hasImage ? ImageStorage::current()->upload((array) $imageFile) : null;
        } catch (LengthException) {
            Response::error(Localization::t('account.messages.status_image_compression'), 422, 'status_image_compression');
        } catch (InvalidFile $error) {
            Response::error(Localization::t('account.messages.status_image_invalid', ['size' => (ImageStorage::current()->policy->maxBytes / 1024)]), 422, 'status_image_invalid', [], ['size' => (ImageStorage::current()->policy->maxBytes / 1024)]);
        }

        try {
            $contentId = 0;
            Transactions::run(static function () use ($userId, $user, $draft, $preparedLinks, $image, $body, &$contentId): void {
                Restrictions::moderation_record_action($user, 'post');
                $contentId = PostCreation::create($userId, $draft, $preparedLinks, $image);
                // Inbox records are part of publication; email waits for the outer commit.
                NotificationEvents::notifyMentions($body, $user, $contentId);
            });
        } catch (AfterCommitFailed $exception) {
            Failure::report($exception);
        } catch (Throwable $exception) {
            if ($image !== null) {
                self::discardImage((string) ($image['path'] ?? ''));
            }

            throw $exception;
        }

        $data = ['action' => 'create', 'status_id' => $contentId, 'status' => null, 'item' => null, 'message' => Localization::t('account.messages.status_created'), 'code' => 'status_created'];
        try {
            $data['status'] = \TinyCat\Social\Posts\Resource::summary($contentId, $user);
            $resource = Feed::public_status_item($contentId);
            $data['item'] = $resource !== null ? Resource::posts([$resource], $user)[0] : null;
        } catch (Throwable $exception) {
            Failure::report($exception);
        }

        return $data;
    }

    /**
     * @param array<mixed> $user
     * @return array<mixed>
     */
    public static function status_json_react(int $contentId, array $user, ?bool $desired = null): array
    {
        $result = Interactions::write($contentId, $user, 'react', desired: $desired);
        return ['action' => 'react', 'status' => \TinyCat\Social\Posts\Resource::summary($contentId, $user)];
    }

    /**
     * @param array<mixed> $user
     * @return array<mixed>
     */
    public static function status_json_report(int $contentId, array $user): array
    {
        $userId = (int) ($user['id'] ?? 0);
        $item = Repository::find($contentId);

        if ($contentId < 1 || $userId < 1 || !Repository::visible($item)) {
            Response::error(Localization::t('account.messages.status_not_found'), 404, 'status_not_found');
        }

        if ((int) ($item['author_id'] ?? 0) === $userId) {
            Response::error(Localization::t('moderation.messages.report_own_content'), 403, 'report_own_content');
        }

        $reasons = Reports::REASON_IDS;
        $reason = (string) Request::current()->input('reason', 'other');
        $reason = in_array($reason, $reasons, true) ? $reason : 'other';
        $note = Text::plain_text_limit((string) Request::current()->input('note', ''), Reports::REPORT_NOTE_MAX_LENGTH);
        $now = Dates::dateDb();
        Transactions::run(static function () use ($contentId, $userId, $user, $reason, $note, $now): void {
            // Use the same parent lock as review/publication so a late report cannot
            // reopen a post while a moderator is hiding it.
            $content = Connection::one(
                'SELECT * FROM social_posts WHERE id = ? FOR UPDATE', [$contentId]
            );
            if (!Repository::visible($content)) {
                Response::error(Localization::t('account.messages.status_not_found'), 404, 'status_not_found');
            }
            Restrictions::moderation_record_action($user, 'report');
            $existing = Connection::one(
                'SELECT id FROM social_reports WHERE content_id = ? AND reporter_id = ? AND status = ? ORDER BY id DESC LIMIT 1',
                [$contentId, $userId, 'open']
            );
            if ($existing !== null) {
                Connection::update('social_reports', ['reason' => $reason, 'note' => $note], ['id' => (int) $existing['id']]);
            } else {
                Connection::insert('social_reports', [
                    'content_id' => $contentId, 'reporter_id' => $userId,
                    'reason' => $reason, 'note' => $note, 'status' => 'open', 'created_at' => $now,
                ]);
            }
        });

        return [
            'action' => 'report',
            'status_id' => $contentId,

            'message' => Localization::t('moderation.messages.report_created'), 'code' => 'report_created',
        ];
    }

    /**
     * @param array<mixed> $user
     * @return array<mixed>
     */
    public static function status_json_update(int $contentId, array $user): array
    {
        $item = Repository::find($contentId);

        if (!Repository::canManage($item, $user)) {
            Response::error(Localization::t('account.messages.status_forbidden'), 403, 'status_forbidden');
        }

        if (!Roles::isAdmin($user)) {
            Actions::status_json_require_not_muted($user);
        }

        $draft = self::prepareDraft();
        $payload = $draft->payload();
        $body = $payload['body'];
        $imageFile = Request::current()->files()['image'] ?? null;
        $hasNewImage = is_array($imageFile) && (int) ($imageFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        $removeImage = in_array(Request::current()->input('remove_image', null), [true, 1, '1', 'true', 'on'], true);

        if ($hasNewImage && !ImageStorage::current()->policy->enabled) {
            Response::error(Localization::t('account.messages.status_image_disabled'), 403, 'status_image_disabled');
        }

        $newImage = null;
        $oldPath = '';

        if ($hasNewImage) {
            RequestLimits::requireAllowed('upload', (int) $user['id']);
        }
        $preparedLinks = Links::prepareLinks($payload['links']);
        try {
            $newImage = $hasNewImage ? ImageStorage::current()->upload((array) $imageFile) : null;
        } catch (LengthException) {
            Response::error(Localization::t('account.messages.status_image_compression'), 422, 'status_image_compression');
        } catch (InvalidFile $error) {
            Response::error(Localization::t('account.messages.status_image_invalid', ['size' => (ImageStorage::current()->policy->maxBytes / 1024)]), 422, 'status_image_invalid', [], ['size' => (ImageStorage::current()->policy->maxBytes / 1024)]);
        }

        try {
            Transactions::run(static function () use ($contentId, $user, $draft, $preparedLinks, $newImage, $removeImage, $body, &$oldPath): void {
                $current = Connection::one('SELECT * FROM social_posts WHERE id = ? FOR UPDATE', [$contentId]);
                // Repository rechecks existence, ownership and the current image under this lock.
                $oldPath = Repository::update($contentId, $draft, $preparedLinks, $newImage, $removeImage, $user);
                if (!Roles::isAdmin($user)) {
                    self::status_json_require_not_muted($user);
                }
                $author = Connection::find('users', ['id' => (int) ($current['author_id'] ?? 0)]);
                self::status_json_require_unique_body($author ?: $user, $body, $contentId);
                if (Repository::visible($current) && \TinyCat\Social\Profiles\Roles::receivesNotifications((string) ($author['role'] ?? ''))) {
                    NotificationEvents::notifyMentions($body, $user, $contentId, 0, NotificationEvents::mentionedUserIds((string) ($current['body'] ?? '')));
                }
            });
        } catch (AfterCommitFailed $exception) {
            Failure::report($exception);
        } catch (Throwable $exception) {
            if ($newImage !== null) {
                self::discardImage((string) ($newImage['path'] ?? ''));
            }

            throw $exception;
        }

        if ($oldPath !== '') {
            self::discardImage($oldPath);
        }
        $data = ['action' => 'update', 'status_id' => $contentId, 'status' => null, 'item' => null, 'message' => Localization::t('account.messages.status_saved'), 'code' => 'status_saved'];
        try {
            $data['status'] = \TinyCat\Social\Posts\Resource::summary($contentId, $user);
            $resource = Connection::one(Feed::public_status_select_sql() . ' WHERE c.id = ?', [$contentId]);
            $data['item'] = $resource !== null ? Resource::posts([$resource], $user)[0] : null;
        } catch (Throwable $exception) {
            Failure::report($exception);
        }

        return $data;
    }

    /**
     * @param array<mixed> $user
     * @return array<mixed>
     */
    public static function status_json_delete(int $contentId, array $user): array
    {
        $item = Repository::find($contentId);

        if (!Repository::canManage($item, $user)) {
            Response::error(Localization::t('account.messages.status_forbidden'), 403, 'status_forbidden');
        }

        Repository::delete($contentId, deleteReports: true, deleteNotifications: true, deleteImageFile: true);

        return [
            'action' => 'delete',
            'status_id' => $contentId,
            'deleted_status_id' => $contentId,

            'message' => Localization::t('account.messages.status_deleted'), 'code' => 'status_deleted',
        ];
    }

    /**
     * @param array<mixed> $user
     * @return array<mixed>
     */
    public static function status_json_comment(int $contentId, int $parentId, array $user): array
    {
        $result = Interactions::write($contentId, $user, 'comment', body: self::commentInput(), parentId: $parentId);
        $id = (int) $result['comment_id'];
        return ['action' => 'comment', 'status' => \TinyCat\Social\Posts\Resource::summary($contentId, $user), 'comment_id' => $id,
            'comment' => self::commentResource($id, $user),
            'message' => Localization::t('account.messages.comment_created'), 'code' => 'comment_created'];
    }

    /**
     * @param array<mixed> $user
     * @return array<mixed>
     */
    public static function status_json_comment_like(int $commentId, array $user, ?bool $desired = null): array
    {
        $comment = Comments::status_comment_find($commentId);
        $id = (int) ($comment['content_id'] ?? 0);
        $result = Interactions::write($id, $user, 'comment_like', $commentId, desired: $desired);
        return ['action' => 'comment_like', 'status' => \TinyCat\Social\Posts\Resource::summary($id, $user),
            'comment_like' => ['comment_id' => $commentId, 'likes_count' => Comments::status_comment_like_count($commentId), 'liked' => $result['liked']]];
    }

    /**
     * @param array<mixed> $user
     * @return array<mixed>
     */
    public static function status_json_comment_update(int $commentId, array $user): array
    {
        $comment = Comments::status_comment_find($commentId);
        $id = (int) ($comment['content_id'] ?? 0);
        Interactions::write($id, $user, 'comment_update', $commentId, self::commentInput());
        return ['action' => 'comment_update', 'status' => \TinyCat\Social\Posts\Resource::summary($id, $user),
            'updated_comment' => Resource::comment(Comments::status_comment_item_find($commentId) ?? [], $user),
            'message' => Localization::t('account.messages.comment_saved'), 'code' => 'comment_saved'];
    }

    /**
     * @param array<mixed> $user
     * @return array<mixed>
     */
    public static function status_json_comment_delete(int $commentId, array $user): array
    {
        $comment = Comments::status_comment_find($commentId);
        $id = (int) ($comment['content_id'] ?? 0);
        Interactions::write($id, $user, 'comment_delete', $commentId);
        return ['action' => 'comment_delete', 'status' => \TinyCat\Social\Posts\Resource::summary($id, $user), 'deleted_comment_id' => $commentId,
            'message' => Localization::t('account.messages.comment_deleted'), 'code' => 'comment_deleted'];
    }

    /** @param array{code: string, message_key: string, params: array<string, int|string>} $rejection */
    private static function rejectContent(array $rejection): never
    {
        Response::error(
            Localization::t($rejection['message_key'], $rejection['params']),
            422,
            $rejection['code'],
            $rejection['code'] === 'blocked_url' ? $rejection['params'] : [],
            $rejection['params']
        );
    }

    /** Cleanup failure cannot turn a committed write into a reported failure. */
    private static function discardImage(string $path): void
    {
        try {
            ImageStorage::files()->delete($path);
        } catch (Throwable $exception) {
            Failure::report($exception);
        }
    }

    private static function prepareDraft(): PostCreation
    {
        $input = Request::current()->validated(PostCreation::rules());
        $draft = PostCreation::fromText((string) ($input['body'] ?? ''));
        if ($draft->rejection !== null) {
            self::rejectContent($draft->rejection);
        }
        return $draft;
    }

    private static function commentInput(): string
    {
        $input = Request::current()->validated(Interactions::rules());
        return (string) ($input['comment'] ?? '');
    }

    /**
     * @param array<mixed> $user
     * @return array<mixed>
     */
    private static function commentResource(int $commentId, array $user): array
    {
        $comment = Comments::status_comment_item_find($commentId);
        if ($comment === null) {
            Response::error(Localization::t('account.messages.comment_not_found'), 404, 'comment_not_found');
        }
        return Resource::comment($comment, $user);
    }
}
