<?php
declare(strict_types=1);

namespace TinyCat\Social\Bots;

use Throwable;
use TinyCat\Core\Identity\Avatars;
use TinyCat\Core\Identity\Lifecycle;
use TinyCat\Core\Identity\Participants;
use TinyCat\Core\Text\Text;
use TinyCat\Database\Connection;
use TinyCat\Http\Request;
use TinyCat\Http\Response;
use TinyCat\Http\Result;
use TinyCat\Support\Dates;
use TinyCat\Support\Localization;

final class Actions
{
    /**
     * @return array<mixed>
     */
    public static function adminBotAccountCreate(): array
    {
        $id = (int) Connection::insert('users', Administration::accountCreatePayload());
        return Administration::accountsPayload($id) + ['message' => Localization::t('bots.messages.account_created'), 'code' => 'bot_account_created'];
    }

    /**
     * @return array<mixed>
     */
    public static function adminBotAccountUpdate(int $id): array
    {
        Request::current()->validated(['status' => 'string', 'bio' => 'string']);
        $account = Administration::accountById($id);

        if ($account === null) {
            Response::error(Localization::t('bots.messages.account_not_found'), 404, 'bot_account_not_found');
        }

        $status = (string) Request::current()->input('status', $account['status']);
        if (!in_array($status, \TinyCat\Core\Identity\Administration::statuses(), true)) {
            Response::validation(['status' => [Response::issue('user_status_invalid', Localization::t('users.validation.status_invalid'))]]);
        }

        $payload = [
            'bio' => Text::plain_text_limit((string) Request::current()->input('bio', ''), 500),
        ];
        $statusProvided = Request::current()->input('status', null) !== null;
        if ($statusProvided) {
            $payload['status'] = $status;
        }
        Avatars::admin_user_avatar_save($account, $payload, static function () use ($id, $status, $statusProvided): void {
            if ($statusProvided && $status !== 'active') {
                Connection::update('bot_sources', ['enabled' => 0], ['bot_user_id' => $id]);
            }
        });

        $response = Administration::accountsPayload($id);

        return $response + ['message' => Localization::t('bots.messages.saved'), 'code' => 'bot_saved'];
    }

    /**
     * @return array<mixed>
     */
    public static function adminBotAccountDelete(int $id): array
    {
        $account = Administration::accountById($id);

        if ($account === null) {
            Response::error(Localization::t('bots.messages.account_not_found'), 404, 'bot_account_not_found');
        }

        Lifecycle::delete($id, Participants::current(true));
        return Administration::accountsPayload() + ['message' => Localization::t('bots.messages.account_deleted'), 'code' => 'bot_account_deleted'];
    }

    /**
     * @return array<mixed>
     */
    public static function adminBotSourceCreate(): array
    {
        return self::saveBotSource(null);
    }

    /**
     * @return array<mixed>
     */
    public static function adminBotSourceUpdate(int $id): array
    {
        return self::saveBotSource($id);
    }

    /**
     * @return array<mixed>
     */
    public static function adminBotSourceDelete(int $id): array
    {
        if (Importer::findSource($id) === null) {
            Response::error(Localization::t('bots.messages.not_found'), 404, 'bot_source_not_found');
        }

        Importer::deleteSource($id);
        return Administration::payload() + ['message' => Localization::t('bots.messages.deleted'), 'code' => 'bot_deleted'];
    }

    public static function adminBotSourceAction(int $sourceId): Result
    {
        $source = Administration::sourceForAction($sourceId, max(0, (int) Request::current()->input('bot_id', 0)));

        $result = Administration::runSource($source);
        if (($result['status'] ?? '') === 'already_running') {
            Response::error(Localization::t('cron.already_running'), 409, 'scheduler_already_running');
        }
        $failed = empty($result['ok']);
        $message = Localization::t($failed ? 'bots.detail_run_failed' : 'bots.detail_run_finished');
        $code = $failed ? 'bot_run_failed' : 'bot_run_completed';

        $payload = Administration::payload($sourceId);

        return new Result($payload + ['execution' => $result], $message, ['type' => $failed ? 'danger' : 'success'], $code);
    }

    /**
     * @return array<mixed>
     */
    private static function saveBotSource(?int $id): array
    {
        if ($id !== null && Importer::findSource($id) === null) {
            Response::error(Localization::t('bots.messages.not_found'), 404, 'bot_source_not_found');
        }

        $payload = Administration::sourcePayload($id);

        try {
            if ($id === null) {
                $id = (int) Connection::insert('bot_sources', $payload + ['created_at' => Dates::dateDb()]);
                $message = Localization::t('bots.messages.created');
                $code = 'bot_created';
            } else {
                Connection::update('bot_sources', $payload, ['id' => $id]);
                $message = Localization::t('bots.messages.saved');
                $code = 'bot_saved';
            }
        } catch (Throwable $exception) {
            if (
                Importer::isDuplicateSourceException($exception)
                && Importer::sourceDuplicateExists((string) ($payload['feed_url'] ?? ''), (int) $id)
            ) {
                Response::validation(['feed_url' => [Response::issue('bot_feed_duplicate', Localization::t('bots.validation.feed_duplicate'))]]);
            }

            throw $exception;
        }

        return Administration::payload($id) + ['message' => $message, 'code' => $code];
    }
}
