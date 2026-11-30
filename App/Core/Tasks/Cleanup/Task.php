<?php
declare(strict_types=1);

namespace TinyCat\Core\Tasks\Cleanup;

use TinyCat\Core\Tasks\Tasks;

use Throwable;

final class Task
{
    public static function scheduledTask(): \TinyCat\Core\Modules\ScheduledTask
    {
        return new \TinyCat\Core\Modules\ScheduledTask('cleanup', static function (array $context): array {
            $batch = self::batchSize($context['options']['cleanup_batch'] ?? 500);
            $result = self::run($batch, ($context['mode'] ?? '') === 'admin', runId: (int) $context['scheduler_run_id']);
            $results = (array) $result['results'];
            $errors = array_values(array_filter(array_column($results, 'error')));
            return Tasks::result(
                $errors !== [] ? 'failed' : (empty($result['due']) ? 'not_due' : (!empty($result['has_more']) ? 'has_more' : 'completed')),
                count($results), array_sum(array_column($results, 'changed')), !empty($result['has_more']),
                ['last_run' => $result['last_run'], 'next_run' => $result['next_run'], 'tasks' => $results],
                (string) ($errors[0] ?? ''), $results,
            );
        }, options: ['cleanup_batch' => 500], admin: ['icon' => 'database', 'title' => 'cron.tasks.cleanup', 'help' => 'cron.tasks.cleanup_help', 'schedule' => 'cron.tasks.cleanup_schedule', 'cadence' => 'cron.cadence.cleanup'],
            order: 20, normalize: static fn (array $options): array => ['cleanup_batch' => self::batchSize($options['cleanup_batch'])], healthAge: static fn (): int => 4 * 3600, detail: self::detail(...), batchOption: 'cleanup_batch', optionLabels: ['cleanup_batch' => 'cron.options.cleanup_batch'], adminOptions: ['cleanup_batch' => 5000]);
    }

    /** Historical IDs remain readable even after their owner is disabled or removed.
     * @param array<string, mixed> $run
     * @return array<string, mixed> */
    public static function detail(array $run): array
    {
        if (empty($run['summary']['tasks']) || !is_array($run['summary']['tasks'])) { return $run; }
        $run['details'] = [];
        foreach ($run['summary']['tasks'] ?? [] as $result) {
            if (!is_array($result)) { continue; }
            $error = (string) ($result['error'] ?? '');
            $status = $error !== '' ? 'failed' : (!empty($result['has_more']) ? 'has_more' : 'completed');
            $counts = \TinyCat\Support\Localization::t('cron.summary_changed', ['count' => (int) ($result['changed'] ?? 0)]);
            if (isset($result['inspected'])) { $counts = \TinyCat\Support\Localization::t('cron.summary_count', ['count' => (int) $result['inspected']]) . ', ' . $counts; }
            $rows = [
                ['name' => \TinyCat\Support\Localization::t('cron.result'), 'value' => $counts],
                ['name' => \TinyCat\Support\Localization::t('cron.duration') . ' (ms)', 'value' => (string) ($result['duration_ms'] ?? '-')],
                ['name' => \TinyCat\Support\Localization::t('cron.options.cleanup_batch'), 'value' => (string) ($result['batch_size'] ?? '-')],
            ];
            if ($error !== '') { $rows[] = ['name' => \TinyCat\Support\Localization::t('cron.error'), 'value' => $error]; }
            $tone = match ($status) { 'failed' => 'critical', 'has_more' => 'warning', default => 'ok' };
            $run['details'][] = ['title' => (string) ($result['task'] ?? ''), 'status' => ['code' => $tone, 'name' => \TinyCat\Support\Localization::t('cron.statuses.' . $status)], 'rows' => $rows];
        }
        return $run;
    }

    public static function batchSize(mixed $value): int
    {
        $size = (int) $value;
        $allowed = [500, 1000, 2500, 5000];

        return in_array($size, $allowed, true) ? $size : 1000;
    }

    /** Active tasks plus explicitly opted-in recovery for installed inactive data owners.
     * @return array<string, \TinyCat\Core\Modules\MaintenanceTask> */
    private static function maintenanceTasks(): array
    {
        $active = \TinyCat\Core\Modules\Registrations::current();
        $result = [];
        foreach ($active->entries->maintenance as $task) { $result[$task->id] = $task; }
        $owners = \TinyCat\Core\Files\References::owners();
        $state = \TinyCat\Core\Modules\Deployment::read(\TinyCat\Support\Paths::basePath());
        if ($state === null) { return $result; }
        $installed = $owners->registries();
        foreach ($installed->entries->maintenance as $task) {
            $owner = $installed->owner('maintenance', $task->id);
            if (!$task->whenInactive || isset($result[$task->id]) || in_array($owner, $state['active'], true)) { continue; }
            $catalog = $owners->catalog;
            $result[$task->id] = new \TinyCat\Core\Modules\MaintenanceTask($task->id, static fn (int $batch, array $checkpoint): array => \TinyCat\Core\Modules\ModuleAutoload::withCatalog($catalog, static fn (): array => ($task->run)($batch, $checkpoint)), $task->order, whenInactive: true);
        }
        uasort($result, static fn (\TinyCat\Core\Modules\MaintenanceTask $a, \TinyCat\Core\Modules\MaintenanceTask $b): int => $a->order <=> $b->order);
        return $result;
    }

    /**
     * @return array<mixed>
     */
    public static function taskIds(): array
    {
        return array_values(array_map(static fn (\TinyCat\Core\Modules\MaintenanceTask $task): string => $task->id, self::maintenanceTasks()));
    }

    /**
     * @param array<mixed> $tasks
     * @return array<mixed>
     */
    public static function run(int $batchSize = 500, bool $force = false, ?array $tasks = null, int $runId = 0): array
    {
        $batchSize = self::batchSize($batchSize);
        $fullRun = $tasks === null;
        $tasks = $tasks === null
            ? self::taskIds()
            : array_values(array_intersect(self::taskIds(), $tasks));
        $now = time();
        $interval = 3600;
        $history = \TinyCat\Core\Tasks\History::lastCheckpoint('cleanup');
        if ($history !== null && (!isset($history['checkpoint']['next_task'], $history['checkpoint']['last_completed_start'])
            || !is_string($history['checkpoint']['next_task']) || !is_int($history['checkpoint']['last_completed_start']) || $history['checkpoint']['last_completed_start'] < 0)) {
            throw new \UnexpectedValueException('Invalid cleanup checkpoint.');
        }
        $lastRun = $history !== null ? (int) ($history['checkpoint']['last_completed_start'] ?? 0)
            : 0;

        if (!$force && $lastRun > $now - $interval) {
            return [
                'due' => false,
                'last_run' => $lastRun,
                'next_run' => $lastRun + $interval,
                'has_more' => false,
                'results' => [],
            ];
        }

        $maintenance = (array) ($history['checkpoint']['maintenance'] ?? []);
        $results = [];
        if ($fullRun) {
            $nextTask = $history !== null ? (string) $history['checkpoint']['next_task'] : \TinyCat\Core\Modules\Registrations::current()->initialMaintenance();
            $offset = array_search($nextTask, $tasks, true);
            if (is_int($offset)) { $tasks = [...array_slice($tasks, $offset), ...array_slice($tasks, 0, $offset)]; }
        }

        foreach ($tasks as $index => $task) {
            // Advance before work so even a killed PHP worker gives the following task its turn.
            if ($fullRun && $runId > 0) {
                $nextTask = $tasks[($index + 1) % count($tasks)];
                \TinyCat\Core\Tasks\History::checkpoint($runId, ['checkpoint' => ['next_task' => $nextTask, 'last_completed_start' => $lastRun, 'maintenance' => $maintenance]]);
            }
            try {
                $results[$task] = self::runTask($task, $batchSize, (array) ($maintenance[$task] ?? []));
                if (isset($results[$task]['checkpoint'])) { $maintenance[$task] = $results[$task]['checkpoint']; }
                if ($runId > 0) { \TinyCat\Core\Tasks\History::checkpoint($runId, ['checkpoint' => ['next_task' => $nextTask ?? $task, 'last_completed_start' => $lastRun, 'maintenance' => $maintenance]]); }
            } catch (Throwable $exception) {
            \TinyCat\Core\Runtime\Failure::report($exception);
                $results[$task] = [
                    'task' => $task,
                    'changed' => 0,
                    'has_more' => false,
                    'batch_size' => $batchSize,
                    'error' => \TinyCat\Core\Runtime\Failure::message($exception, 'Operation failed.'),
                ];
            }
        }

        $hasMore = array_any($results, static fn (array $result): bool => !empty($result['has_more']));
        $hasErrors = array_any($results, static fn (array $result): bool => isset($result['error']));

        // Full traversal completion is durable before Runner finalization. File effects are
        // already done; a crash before this marker may repeat idempotent maintenance.
        if ($fullRun && $runId > 0 && !$hasMore && !$hasErrors) {
            \TinyCat\Core\Tasks\History::checkpoint($runId, ['checkpoint' => ['next_task' => $nextTask ?? \TinyCat\Core\Modules\Registrations::current()->initialMaintenance(), 'last_completed_start' => $now, 'maintenance' => $maintenance], 'tasks' => $results]);
        }

        return [
            'due' => true,
            'last_run' => $lastRun > 0 ? $lastRun : null,
            'next_run' => !$hasMore && !$hasErrors ? $now + $interval : null,
            'has_more' => $hasMore,
            'results' => $results,
        ];
    }

    /**
     * @param array<string, mixed> $checkpoint
     * @return array<mixed>
     */
    public static function runTask(string $task, int $batchSize, array $checkpoint = []): array
    {
        return \TinyCat\Core\Files\References::withOwners(static fn (): array => self::executeTask($task, $batchSize, $checkpoint));
    }

    /** @param array<string, mixed> $checkpoint
     * @return array<mixed> */
    private static function executeTask(string $task, int $batchSize, array $checkpoint): array
    {
        $batchSize = self::batchSize($batchSize);
        $startedAt = hrtime(true);
        $entries = self::maintenanceTasks();
        $definition = $entries[$task] ?? throw new \InvalidArgumentException('Unknown maintenance task: ' . $task);
        $result = ($definition->run)($batchSize, $checkpoint);
        $error = (string) ($result['error'] ?? '');
        $changed = $result['changed'];
        $hasMore = $result['has_more'];

        return [
            'task' => $task,
            'changed' => $changed,
            'has_more' => $hasMore,
            'batch_size' => $batchSize,
            'duration_ms' => max(0, (int) round((hrtime(true) - $startedAt) / 1_000_000)),
            'done' => !$hasMore && $error === '',
        ] + (isset($result['checkpoint']) ? ['checkpoint' => $result['checkpoint']] : []) + (isset($result['inspected']) ? ['inspected' => max(0, (int) $result['inspected'])] : []) + ($error !== '' ? ['error' => $error] : []);
    }

    public static function hasPending(string $task): bool
    {
        $definition = \TinyCat\Core\Modules\Registrations::current();
        foreach ($definition->entries->maintenance as $entry) {
            if ($entry->id === $task) { return $entry->pending !== null && ($entry->pending)(); }
        }
        return false;
    }

}
