<?php
declare(strict_types=1);
namespace TinyCat\Core\Tasks;

use TinyCat\Core\Ui\Admin\Views as AdminViews;

/** Validated HTTP list state, shared by the initial page and API requests. */
final class Administration
{
    /** @return array<string, mixed> */
    public static function payload(): array
    {
        $definitions = Tasks::definitions();
        $task = (string) \TinyCat\Http\Request::current()->query('task', '');
        $status = (string) \TinyCat\Http\Request::current()->query('status', '');
        $filters = [
            'q' => AdminViews::admin_filter_text((string) \TinyCat\Http\Request::current()->query('q', '')),
            'task' => isset($definitions[$task]) ? $task : '',
            'status' => in_array($status, Resource::STATUSES, true) ? $status : '',
            'per_page' => AdminViews::admin_per_page(),
        ] + \TinyCat\Core\Ui\Admin\Views::sortState(\TinyCat\Core\Tasks\Repository::SORT);
        $aliases = [];
        if ($filters['q'] !== '') {
            foreach ($definitions as $name => $definition) {
                $title = \TinyCat\Support\Localization::t($definition['admin']['title']);
                $matches = function_exists('mb_stripos') ? mb_stripos($title, $filters['q'], 0, 'UTF-8') !== false : stripos($title, $filters['q']) !== false;
                if ($matches) { $aliases[] = $name; }
            }
        }
        $records = Repository::listing($filters, AdminViews::admin_page(), $filters['per_page'], $aliases);
        $records['latest'] = History::latestFor(array_keys($definitions));
        return Resource::listing($records, $definitions, $filters);
    }

    /** Read-only connection resource. Task labels remain in owner component lookups.
     * @return array<string, mixed> */
    public static function configuration(): array
    {
        $token = Tokens::cron_token();
        $executionUrl = \TinyCat\Http\LocalUrls::absolute('/api/scheduler/executions');
        $runnerPath = \TinyCat\Support\Paths::basePath('scheduled-tasks.php');
        $tasks = [];
        foreach (Tasks::definitions() as $task => $definition) {
            $arguments = [];
            foreach ($definition['options'] as $name => $default) {
                $arguments[] = '--' . str_replace('_', '-', (string) $name) . '=' . (int) $default;
            }
            $taskUrl = $executionUrl . '?task=' . rawurlencode($task);
            $tasks[] = ['id' => $task,
                'query_url' => \TinyCat\Http\LocalUrls::absolute('/api/scheduler/triggers/' . rawurlencode($task)),
                'http_command' => 'curl -fsS -X POST -H "Authorization: Bearer ' . $token . '" "' . $taskUrl . '"',
                'cli_command' => 'php "' . $runnerPath . '" --task=' . $task . ' ' . implode(' ', $arguments)];
        }
        return ['token' => $token, 'execution_url' => $executionUrl, 'tasks' => $tasks];
    }

    /** @return array<string, mixed>|null */
    public static function runDetail(int $id): ?array
    {
        $record = Repository::find($id);
        if ($record === null) { return null; }
        $item = Resource::detail($record);
        foreach (\TinyCat\Core\Modules\Resources::registries()->entries->tasks as $task) {
            if ($task->id === $item['task'] && $task->details !== null) { return $item + ['details' => ($task->details)($item)]; }
        }
        return $item + ['details' => []];
    }
}
