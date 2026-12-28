<?php
declare(strict_types=1);

namespace TinyCat\Core\Tasks;

use TinyCat\Core\Modules\Resources;
use TinyCat\Core\Ui\Admin\Definitions;
use TinyCat\Core\Ui\Admin\Views;
use TinyCat\Core\Ui\Admin\Views as AdminViews;
use TinyCat\Support\Dates;

final class Resource
{
    public const STATUSES = ['running', 'completed', 'failed', 'not_due', 'has_more', 'interrupted'];

    /** @param array<mixed> $records
     * @param array<mixed> $definitions
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public static function listing(array $records, array $definitions, array $filters): array
    {
        $listDefinition = Definitions::get('core.scheduler-runs');
        $pagination = $records['pagination'];
        $page = (int) $pagination['page'];
        unset($filters['per_page']);
        $params = $filters + ['per_page' => (int) $pagination['per_page']];
        $items = [];
        foreach ($definitions as $name => $definition) {
            $latest = $records['latest'][$name] ?? null;
            $manual = Resources::registries()->task($name)->adminOptions;
            $items[] = ['name' => $name, 'options' => array_replace($definition['options'], $manual), 'latest' => $latest !== null ? self::run($latest) : null,
                'run_url' => AdminViews::admin_list_url($listDefinition['endpoint'] . '/' . $name . '/runs', $params + ['page' => $page])];
        }
        $navigation = AdminViews::admin_pagination_view_data($pagination, $listDefinition['endpoint'], $listDefinition['target'], $params, 'page', 2, $listDefinition['path']);
        unset($navigation['target']);
        return [
            'sorting' => Views::sortHeadings(Repository::SORT, $params, Definitions::get('core.scheduler-runs')),
            'items' => $items, 'runs' => array_map(self::run(...), $records['runs']),
            'filters' => $filters, 'pagination' => $pagination,
            'refresh_url' => AdminViews::admin_list_url($listDefinition['endpoint'], $params + ['page' => $page]),
            'task_choices' => array_keys($definitions), 'status_choices' => self::STATUSES,
            'navigation' => $navigation,
        ];
    }

    /** @param array<mixed> $record
     * @return array<string, mixed>
     */
    public static function detail(array $record): array
    {
        return self::run($record) + ['actor' => !empty($record['actor_id']) ? ['id' => (int) $record['actor_id'], 'username' => (string) ($record['actor_username'] ?? '')] : null];
    }

    /** @param array<mixed> $run
     * @return array<string, mixed>
     */
    public static function run(array $run): array
    {
        $task = (string) $run['task'];
        $options = json_decode((string) ($run['options_json'] ?? '{}'), true) ?: [];
        $summary = json_decode((string) ($run['summary_json'] ?? '{}'), true) ?: [];
        foreach (['count', 'changed'] as $metric) {
            if (isset($run['run_' . $metric])) {
                $summary[$metric] = (int) $run['run_' . $metric];
            }
        }
        return [
            'id' => (int) $run['id'], 'task' => $task,
            'detail_url' => '/api/scheduler/runs/' . (int) $run['id'],
            'started_at' => Dates::dateIso((string) $run['started_at']), 'finished_at' => !empty($run['finished_at']) ? Dates::dateIso((string) $run['finished_at']) : null,
            'duration_ms' => $run['duration_ms'] !== null ? (int) $run['duration_ms'] : null,
            'status' => (string) $run['status'],
            'mode' => (string) $run['mode'],
            'options' => $options,
            'summary' => $summary, 'error' => (string) ($run['error'] ?? ''),
        ];
    }
}
