<?php
declare(strict_types=1);

namespace TinyCat\Social\Moderation;

use TinyCat\Core\Identity\Access;
use TinyCat\Core\Security\RateLimiter;
use TinyCat\Core\Ui\Admin\Definitions;
use TinyCat\Http\Request;
use TinyCat\Http\Response;
use TinyCat\Http\Result;
use TinyCat\Social\Posts\Actions;
use TinyCat\Social\Posts\Feed;
use TinyCat\Social\Posts\Repository;
use TinyCat\Support\Localization;

final class Api
{
    public static function register(\TinyCat\Http\Api $api): void
    {
        $api->get('/social/moderation/report-options', static function (Request $r): array {
            $r->validated(['id' => 'required|integer']);
            $item = Feed::public_status_item((int) $r->input('id'));
            if ($item === null || !Repository::visible($item)) {
                Response::error(Localization::t('account.messages.status_not_found'), 404, 'status_not_found');
            }
            return ['reasons' => Reports::REASON_IDS, 'note_max_length' => Reports::REPORT_NOTE_MAX_LENGTH];
        }, 'user');
        $api->post('/social/moderation/reports', static function (Request $r): Result {
            $r->validated(['id' => 'required|integer', 'reason' => 'string', 'note' => 'string|max:' . Reports::REPORT_NOTE_MAX_LENGTH]);
            Actions::status_json_require_session_interval('report');
            $data = Actions::status_json_report((int) $r->input('id'), Access::requireAuth());
            [$key, $intervalMs] = ActionPolicy::cooldown('report');
            RateLimiter::session_action_retry_after('status_' . $key, $intervalMs);
            return Result::from($data);
        });
        $api->get(Definitions::route('social.moderation-reports', 'endpoint'), static fn (): Result => Result::from(Reports::tc_admin_moderation_reports_payload()), 'admin');
        $api->get('/social/moderation/reports/{id:[0-9]+}', static fn (Request $r, array $p): Result => Result::from(Reports::detail((int) $p['id'])), 'admin');
        $api->patch('/social/moderation/reports/{id:[0-9]+}', static fn (Request $r, array $p): Result => Result::from(self::adminReportReview((int) $p['id'])), 'admin');
        $api->post('/social/moderation/posts/{id:[0-9]+}/publication', static fn (Request $r, array $p): Result => Result::from(self::adminPostPublish((int) $p['id'])), 'admin', 200);
    }

    /** @return array<mixed> */
    private static function adminPostPublish(int $contentId): array
    {
        Reports::publish($contentId);
        return Reports::tc_admin_moderation_reports_payload() + [
            'message' => Localization::t('moderation.messages.content_published'), 'code' => 'content_published',
        ];
    }

    /**
     * @return array<mixed>
     */
    private static function adminReportReview(int $reportId): array
    {
        Request::current()->validated(['decision' => 'required|string']);
        Reports::tc_admin_moderation_review_report(
            $reportId,
            (string) Request::current()->input('decision', '')
        );
        return Reports::tc_admin_moderation_reports_payload() + ['message' => Localization::t('moderation.messages.report_reviewed'), 'code' => 'report_reviewed'];
    }
}
