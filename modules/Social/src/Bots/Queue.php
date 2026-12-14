<?php
declare(strict_types=1);

namespace TinyCat\Social\Bots;

use TinyCat\Core\Text\Text;
use TinyCat\Core\Ui\Admin\Definitions;
use TinyCat\Core\Ui\Admin\Views as AdminViews;
use TinyCat\Database\Connection;
use TinyCat\Database\Query;
use TinyCat\Database\Transactions;
use TinyCat\Http\Request;
use TinyCat\Http\Response;
use TinyCat\Http\Result;
use TinyCat\Support\Dates;
use TinyCat\Support\Localization;

/** Administrator's publication queue for all bot accounts. */
final class Queue
{
    public const SORT = ['columns' => ['bot' => 'u.username', 'source' => 'bs.name', 'body' => 'c.body', 'published_at' => 'c.published_at'], 'default' => 'c.published_at ASC, c.id ASC', 'tie' => 'c.id'];

    /** @return array<string, mixed> */
    public static function payload(): array
    {
        $bot = max(0, (int) Request::current()->query('bot', 0));
        $bots = ['' => Localization::t('common.all')];
        foreach (Connection::all('SELECT id, username FROM users WHERE role = ? ORDER BY username, id', ['bot']) as $row) {
            $bots[(string) $row['id']] = (string) $row['username'];
        }
        if ($bot > 0 && !array_key_exists((string) $bot, $bots)) {
            $bot = 0;
        }
        $sources = Administration::sourceChoices($bot > 0 ? $bot : null);
        $status = (string) Request::current()->query('status', '');
        $source = Administration::sourceFilter(Request::current()->query('source', ''));
        if (!array_key_exists($source, $sources)) {
            $source = '';
        }
        $filters = ['q' => AdminViews::admin_filter_text((string) Request::current()->query('q', '')), 'bot' => $bot > 0 ? (string) $bot : '',
            'status' => in_array($status, \TinyCat\Core\Identity\Administration::statuses(), true) ? $status : '', 'source' => $source] + AdminViews::sortState(self::SORT);
        $query = new Query('SELECT c.id, c.body, c.published_at, u.id AS bot_id, u.username, u.status, bs.id AS source_id, bs.name AS source_name
            FROM social_posts c INNER JOIN users u ON u.id = c.author_id
            LEFT JOIN bot_source_posts bsp ON bsp.content_id = c.id LEFT JOIN bot_sources bs ON bs.id = bsp.source_id');
        $query->where('u.role = ?', 'bot')->where('c.published_at > ?', Dates::dateDb());
        if ($filters['q'] !== '') {
            $query->where("c.body LIKE ? ESCAPE '!'", '%' . Connection::escapeLike($filters['q']) . '%');
        }
        if ($bot > 0) {
            $query->where('u.id = ?', $bot);
        }
        if ($filters['status'] !== '') {
            $query->where('u.status = ?', $filters['status']);
        }
        Administration::filterSource($query, $source);
        $pagination = AdminViews::paginationMeta($query->count(), AdminViews::admin_page(), AdminViews::admin_per_page());
        $params = $filters + ['per_page' => $pagination['per_page']];
        $items = [];
        foreach ($query->order(Query::sortOrder(self::SORT, $filters))->limit((int) $pagination['per_page'], (int) $pagination['offset'])->all() as $row) {
            $id = (int) $row['id'];
            $items[] = ['id' => $id, 'bot_id' => (int) $row['bot_id'], 'username' => (string) $row['username'], 'status' => (string) $row['status'],
                'bot_url' => Resource::accountUrl((int) $row['bot_id']), 'excerpt' => Text::plain_text_limit((string) $row['body'], 180),
                'published_at' => Dates::dateIso((string) $row['published_at']), 'can_publish' => $row['status'] === 'active',
                'source' => Resource::postSource($row, (int) $row['bot_id']),
                'edit_url' => '/api/social/bots/accounts/' . (int) $row['bot_id'] . '/posts/' . $id . '/management?panel=edit',
                'publish_url' => AdminViews::admin_list_url('/api/social/bots/queue/' . $id . '/publication', $params + ['page' => $pagination['page']])];
        }
        $list = Definitions::get('social.bot-queue');
        $navigation = AdminViews::admin_pagination_view_data($pagination, $list['endpoint'], $list['target'], $params, historyPath: $list['path']);
        unset($navigation['target']);
        return ['items' => $items, 'filters' => $filters, 'pagination' => $pagination, 'bots' => $bots, 'sources' => $sources, 'statuses' => \TinyCat\Core\Identity\Administration::statuses(),
            'sorting' => AdminViews::sortHeadings(self::SORT, $params, $list), 'navigation' => $navigation];
    }

    public static function listing(?string $message = null): Result
    {
        $data = self::payload();
        $pagination = $data['pagination'];
        unset($data['pagination']);
        return new Result($data, $message, ['pagination' => $pagination], $message !== null ? 'bot_queue_published' : null);
    }

    public static function publish(int $id): Result
    {
        $error = Transactions::run(static function () use ($id): ?string {
            $row = Connection::one('SELECT c.published_at, u.status FROM social_posts c INNER JOIN users u ON u.id = c.author_id WHERE c.id = ? AND u.role = ?' . (' FOR UPDATE'), [$id, 'bot']);
            if ($row === null) {
                return 'missing';
            }
            if ($row['status'] !== 'active') {
                return 'inactive';
            }
            $now = Dates::dateDb();
            if ((string) $row['published_at'] > $now) {
                Connection::update('social_posts', ['published_at' => $now], ['id' => $id]);
            }
            return null;
        });
        if ($error === 'missing') {
            Response::error(Localization::t('account.messages.status_not_found'), 404, 'status_not_found');
        }
        if ($error === 'inactive') {
            Response::error(Localization::t('bots.detail_bot_inactive'), 409, 'bot_inactive');
        }
        return self::listing(Localization::t('bots.queue_published'));
    }
}
