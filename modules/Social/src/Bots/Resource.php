<?php
declare(strict_types=1);

namespace TinyCat\Social\Bots;

use TinyCat\Core\Identity\Usernames;
use TinyCat\Core\Text\Text;
use TinyCat\Core\Ui\Admin\Definitions;
use TinyCat\Core\Ui\Admin\Views;
use TinyCat\Core\Ui\Admin\Views as AdminViews;
use TinyCat\Database\Connection;
use TinyCat\Support\{Dates, Localization};

final class Resource
{
    /** @param array<string, int|string> $params */
    public static function accountUrl(int $id, array $params = []): string
    {
        return Definitions::route('social.bot-creation') . '#modal=social/bots/accounts/' . $id . '&' . http_build_query(['panel' => 'detail'] + $params);
    }

    /** @return array{options: array{username_pattern: string}} */
    public static function creation(): array
    {
        return ['options' => ['username_pattern' => Usernames::pattern()]];
    }

    /** @param array<string, mixed> $row
     * @return array{id: int, name: string, url: string, resource_url: string}|null
     */
    public static function postSource(array $row, int $botId): ?array
    {
        $id = (int) ($row['source_id'] ?? 0);
        return $id > 0 ? ['id' => $id, 'name' => (string) $row['source_name'], 'url' => self::accountUrl($botId, ['tab' => 'posts', 'source' => $id]),
            'resource_url' => '/api/social/bots/accounts/' . $botId . '?panel=detail&tab=posts&source=' . $id] : null;
    }

    /**
     * @param array<mixed> $runs
     * @return array<mixed>
     */
    public static function runs(array $runs): array
    {
        return array_map(static function (array $run): array {
            $at = (string) ($run['started_at'] ?? '');
            return array_replace($run, ['started_at' => $at !== '' ? Dates::dateIso($at) : '']);
        }, $runs);
    }

    /**
     * @param array<mixed> $data
     * @return array<string, mixed>
     */
    public static function accounts(array $data): array
    {
        $items = (array) ($data['items'] ?? []);
        $statuses = (array) ($data['statuses'] ?? []);
        foreach ($items as &$item) {
            $item['updated_at'] = !empty($item['updated_at']) ? Dates::dateIso((string) $item['updated_at']) : '';
        }
        unset($item);
        $pagination = (array) ($data['pagination'] ?? []);
        $filters = (array) ($data['filters'] ?? []);
        $definition = Definitions::get('social.bot-creation');
        $navigation = AdminViews::admin_pagination_view_data($pagination, $definition['endpoint'], $definition['target'], $filters + ['per_page' => (int) ($pagination['per_page'] ?? 10)], 'page', 2, $definition['path']);
        unset($navigation['target']);
        return array_replace($data, ['items' => $items, 'statuses' => array_keys($statuses),
            'sorting' => Views::sortHeadings(Administration::SORTS['accounts'], $filters + ['per_page' => (int) ($pagination['per_page'] ?? 25)], Definitions::get('social.bot-creation')),
            'navigation' => $navigation]);
    }

    /** Bounded historical presentation data, independent of per-source retention.
     * @return list<array<string, mixed>> */
    public static function sourceSnapshot(int $runId): array
    {
        if ($runId < 1) {
            return [];
        }
        $rows = Connection::all('SELECT br.id, br.source_id, br.started_at, br.items_seen, br.status, br.error, bs.name AS source_name FROM bot_source_runs br LEFT JOIN bot_sources bs ON bs.id = br.source_id WHERE br.scheduler_run_id = ? ORDER BY br.id ASC LIMIT 100', [$runId]);
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'], 'source_id' => (int) $row['source_id'],
            'started_at' => Dates::dateIso((string) $row['started_at']), 'items_seen' => (int) $row['items_seen'],
            'source_name' => Text::plain_text_limit((string) ($row['source_name'] ?? $row['source_id']), 200),
            'status' => (string) $row['status'],
            'error' => Text::plain_text_limit((string) ($row['error'] ?? ''), 1000),
        ], array_values($rows));
    }

    /** @param array<string, mixed> $item
     * @return list<array<string, mixed>> */
    public static function details(array $item): array
    {
        $sources = $item['summary']['sources'] ?? self::sourceSnapshot((int) $item['id']);
        $sourceNames = array_column($sources, 'source_name', 'source_id');
        $labels = [];
        foreach (['posted', 'current', 'error', 'skipped', 'running', 'completed', 'interrupted'] as $status) {
            $labels[$status] = Localization::t('bots.run_statuses.' . $status);
        }
        $labels['success'] = $labels['posted'];
        $details = [];
        $rows = [];
        foreach ($item['summary']['summary'] ?? [] as $status => $count) {
            $rows[] = ['name' => $labels[$status] ?? $status, 'value' => (string) $count];
        }
        if ($rows !== []) {
            $details[] = ['title' => Localization::t('cron.result'), 'rows' => $rows];
        }
        $rows = [];
        foreach ($item['summary']['skipped_items'] ?? [] as $skipped) {
            $code = (string) ($skipped['code'] ?? '');
            $message = match ($code) {
                'blocked_url' => Localization::t('moderation.messages.blocked_url', (array) ($skipped['params'] ?? [])),
                'status_tag_too_long', 'status_required' => Localization::t('account.messages.' . $code, (array) ($skipped['params'] ?? [])),
                default => $code,
            };
            $rows[] = ['name' => (string) ($sourceNames[$skipped['source_id']] ?? $skipped['source_id']), 'value' => $message . ' [' . (string) ($skipped['item_hash'] ?? '') . ']'];
        }
        if ($rows !== []) {
            $details[] = ['title' => Localization::t('bots.run_statuses.skipped'), 'rows' => $rows];
        }
        $rows = [];
        foreach ($sources as $source) {
            $status = $labels[$source['status']] ?? (string) $source['status'];
            $tone = match ($source['status']) {
                'success', 'posted', 'current', 'completed' => 'ok', 'error', 'interrupted' => 'critical', 'running' => 'primary', default => 'unknown'
            };
            $rows[] = ['name' => (string) $source['source_name'], 'value' => $status, 'badge' => true, 'tone' => $tone];
            if (!empty($source['error'])) {
                $rows[] = ['name' => Localization::t('cron.error'), 'value' => (string) $source['error']];
            }
        }
        if ($rows !== []) {
            $details[] = ['title' => Localization::t('bots.sources_title'), 'rows' => $rows];
        }
        return $details;
    }
}
