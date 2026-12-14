<?php
declare(strict_types=1);

namespace TinyCat\Social\Moderation;

use TinyCat\Core\Identity\Authentication;
use TinyCat\Core\Ui\Admin\Definitions;
use TinyCat\Core\Ui\Admin\Views;
use TinyCat\Database\Connection;
use TinyCat\Database\Query;
use TinyCat\Database\Transactions;
use TinyCat\Http\HttpException;
use TinyCat\Http\Request;
use TinyCat\Http\Response;
use TinyCat\Social\Posts\Feed;
use TinyCat\Social\Posts\NotificationHistory;
use TinyCat\Support\Dates;
use TinyCat\Support\Localization;

final class Reports
{
    public const SORT = ['columns' => ['content' => 'c.body', 'reason' => 'cr.reason', 'status' => 'CASE WHEN rc.open_count > 0 THEN 0 ELSE 1 END'], 'default' => 'CASE WHEN rc.open_count > 0 THEN 0 ELSE 1 END, rc.latest_reported_at DESC, cr.id DESC', 'tie' => 'cr.id'];

    public const REPORT_NOTE_MAX_LENGTH = 1000;
    public const REASON_IDS = ['spam', 'illegal', 'malware', 'abuse', 'other'];

    public static function publish(int $contentId): void
    {
        Transactions::run(static function () use ($contentId): void {
            $content = Connection::one(
                'SELECT id FROM social_posts WHERE id = ? FOR UPDATE', [$contentId]
            );
            if ($content === null) {
                Response::error(Localization::t('account.messages.status_not_found'), 404, 'status_not_found');
            }
            Connection::update('social_posts', ['status' => 'published'], ['id' => $contentId]);
        });
    }

    /**
     * @return array<mixed>
     */
    public static function tc_admin_moderation_review_report(int $reportId, string $decision): array
    {
        if (!in_array($decision, ['remove', 'dismiss'], true)) {
            Response::validation(['decision' => [Response::issue('common_request_failed', Localization::t('common.request_failed'))]]);
        }

        $contentId = (int) Connection::value('SELECT content_id FROM social_reports WHERE id = ?', [$reportId]);
        return Transactions::run(static function () use ($reportId, $decision, $contentId): array {
            // Serialize reviews for the same post even when moderators choose different reports.
            $content = Connection::one(
                'SELECT * FROM social_posts WHERE id = ? FOR UPDATE', [$contentId]
            );
            $report = Connection::one(
                'SELECT * FROM social_reports WHERE id = ? AND status = ? LIMIT 1 FOR UPDATE',
                [$reportId, 'open']
            );

            if ($report === null) {
                throw new HttpException(Localization::t('moderation.messages.report_not_found'), 409, 'report_not_open');
            }

            if ($content === null) {
                throw new HttpException(Localization::t('moderation.messages.report_not_found'), 404, 'reported_content_not_found');
            }

            $actor = Authentication::auth() ?? [];
            $status = $decision === 'remove' ? 'resolved' : 'dismissed';
            $note = $decision === 'remove' ? 'hidden' : 'kept';

            if ($decision === 'remove') {
                Restrictions::user_mute((int) ($content['author_id'] ?? 0), $actor, '+24 hours', 'moderation_remove');
            }

            NotificationHistory::notifyReporters(
                $contentId,
                $decision === 'remove' ? 'report_resolved' : 'report_dismissed',
                $actor,
                'open',
                $decision !== 'remove'
            );

            Connection::exec(
                'UPDATE social_reports
                SET status = ?, reviewed_at = ?, reviewed_by = ?, action_note = ?
                WHERE content_id = ? AND status = ?',
                [$status, Dates::dateDb(), (int) ($actor['id'] ?? 0), $note, $contentId, 'open']
            );

            if ($decision === 'remove') {
                Connection::update('social_posts', ['status' => 'hidden'], ['id' => $contentId]);
            }

            return [
                'report_id' => $reportId,
                'content_id' => $contentId,
                'decision' => $decision,
                'status' => $status,
            ];
        });
    }

    /**
     * @return array<mixed>
     */
    public static function tc_admin_moderation_reports_payload(): array
    {
        $definition = Definitions::get('social.moderation-reports');
        $query = self::reportsQuery();
        $pagination = Views::paginationMeta($query->count(), Views::admin_page(), Views::admin_per_page());
        $filters = self::filters() + ['per_page' => $pagination['per_page']] + Views::sortState(self::SORT);
        return [
            'items' => array_map(static fn (array $report): array => Resource::report($report) + ['action_url' => Views::admin_list_url($definition['endpoint'] . '/' . (int) $report['id'], $filters + ['page' => $pagination['page']])], $query->order(Query::sortOrder(self::SORT, Views::sortState(self::SORT)))->limit((int) $pagination['per_page'], (int) $pagination['offset'])->all()),
            'filters' => $filters, 'pagination' => $pagination,
            'sorting' => Views::sortHeadings(self::SORT, $filters, $definition),
            'navigation' => Views::admin_pagination_view_data($pagination, $definition['endpoint'], $definition['target'], $filters, historyPath: $definition['path']),
        ];
    }

    /** @return array<string, mixed> */
    public static function detail(int $reportId): array
    {
        $report = Connection::one('SELECT * FROM social_reports WHERE id = ?', [$reportId]);
        if ($report === null) {
            Response::error(Localization::t('moderation.messages.report_not_found'), 404, 'report_not_found');
        }
        $contentId = (int) $report['content_id'];
        $content = Connection::one(
            Feed::public_status_select_sql() . ' WHERE c.id = ?', [$contentId]
        );
        $items = Connection::all(
            'SELECT cr.*, ru.username AS reporter_name, au.username AS reviewer_name FROM social_reports cr LEFT JOIN users ru ON ru.id = cr.reporter_id LEFT JOIN users au ON au.id = cr.reviewed_by WHERE cr.content_id = ? ORDER BY cr.created_at DESC, cr.id DESC', [$contentId]
        );
        return Resource::detail($reportId, $content, $items);
    }

    /** @return array<string, string> */
    private static function filters(): array
    {
        $status = Request::current()->query('status', '');
        $reason = Request::current()->query('reason', '');
        return [
            'q' => Views::admin_filter_text((string) Request::current()->query('q', '')),
            'status' => in_array($status, ['open', 'reviewed', 'resolved', 'dismissed'], true) ? $status : '',
            'reason' => in_array($reason, self::REASON_IDS, true) ? $reason : '',
        ];
    }

    private static function reportsQuery(): Query
    {
        $query = new Query(
            'SELECT cr.*,
                rc.report_count,
                rc.open_count,
                rc.latest_reported_at,
                c.id AS existing_content_id,
                c.body,
                au.username AS author_name,
                ru.username AS reporter_name
            FROM (
                SELECT content_id,
                    COUNT(*) AS report_count,
                    SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS open_count,
                    MAX(CASE WHEN status = ? THEN id ELSE 0 END) AS open_report_id,
                    MAX(id) AS latest_report_id,
                    MAX(created_at) AS latest_reported_at
                FROM social_reports
                GROUP BY content_id
            ) rc
            INNER JOIN social_reports cr ON cr.id = CASE WHEN rc.open_report_id > 0 THEN rc.open_report_id ELSE rc.latest_report_id END
            LEFT JOIN social_posts c ON c.id = cr.content_id
            LEFT JOIN users au ON au.id = c.author_id
            LEFT JOIN users ru ON ru.id = cr.reporter_id',
            ['open', 'open']
        );
        $filters = self::filters();
        if ($filters['q'] !== '') {
            $search = '%' . Connection::escapeLike($filters['q']) . '%';
            $query->where("(c.body LIKE ? ESCAPE '!' OR au.username LIKE ? ESCAPE '!' OR ru.username LIKE ? ESCAPE '!')", $search, $search, $search);
        }
        if ($filters['status'] === 'open') {
            $query->where('rc.open_count > 0');
        } elseif ($filters['status'] !== '') {
            $query->where('rc.open_count = 0 AND cr.status = ?', $filters['status']);
        }
        if ($filters['reason'] !== '') {
            $query->where('EXISTS (SELECT 1 FROM social_reports matching WHERE matching.content_id = cr.content_id AND matching.reason = ?)', $filters['reason']);
        }
        return $query;
    }
}
