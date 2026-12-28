<?php
declare(strict_types=1);

namespace TinyCat\Core\Tasks\Cleanup;

use Throwable;

use TinyCat\Core\Files\References;
use TinyCat\Core\Modules\Deployment;
use TinyCat\Core\Modules\MaintenanceTask;
use TinyCat\Core\Modules\ModuleAutoload;
use TinyCat\Core\Modules\Resources;
use TinyCat\Core\Modules\ScheduledTask;
use TinyCat\Core\Runtime\Failure;
use TinyCat\Core\Tasks\History;
use TinyCat\Core\Tasks\Tasks;
use TinyCat\Support\Localization;
use TinyCat\Support\Paths;

final class Task
{
    public static function scheduledTask(): ScheduledTask
    {
        return new ScheduledTask('cleanup', static function (array $context): array {
            $batch = self::batchSize($context['options']['cleanup_batch'] ?? 500);
            $result = self::run($batch, ($context['mode'] ?? '') === 'admin', runId: (int) $context['scheduler_run_id']);
            $results = (array) $result['results'];
            $errors = array_values(array_filter(array_column($results, 'error')));
            return Tasks::result(
                $errors !== [] ? 'failed' : (empty($result['due']) ? 'not_due' : (!empty($result['has_more']) ? 'has_more' : 'completed')),
                count($results), array_sum(array_column($results, 'changed')), !empty($result['has_more']),
                ['last_run' => $result['last_run'], 'next_run' => $result['next_run'], 'tasks' => self::diagnostics($results)],
                (string) ($errors[0] ?? ''), $results,
            );
        }, options: ['cleanup_batch' => 500], admin: ['icon' => 'database', 'title' => 'cron.tasks.cleanup', 'help' => 'cron.tasks.cleanup_help', 'schedule' => 'cron.tasks.cleanup_schedule', 'cadence' => 'cron.cadence.cleanup'],
            order: 20, normalize: static fn (array $options): array => ['cleanup_batch' => self::batchSize($options['cleanup_batch'])], healthAge: static fn (): int => 4 * 3600, details: self::details(...), batchOption: 'cleanup_batch', optionLabels: ['cleanup_batch' => 'cron.options.cleanup_batch'], adminOptions: ['cleanup_batch' => 5000]);
    }

    /** Historical IDs remain readable even after their owner is disabled or removed.
     * @param array<string, mixed> $run
     * @return list<array<string, mixed>> */
    public static function details(array $run): array
    {
        $details = [];
        if (empty($run['summary']['tasks']) || !is_array($run['summary']['tasks'])) {
            return $details;
        }
        foreach ($run['summary']['tasks'] ?? [] as $id => $result) {
            if (!is_array($result)) {
                continue;
            }
            $error = (string) ($result['error'] ?? '');
            $status = $error !== '' ? 'failed' : (!empty($result['has_more']) ? 'has_more' : 'completed');
            $counts = Localization::t('cron.summary_changed', ['count' => (int) ($result['changed'] ?? 0)]);
            if (isset($result['inspected'])) {
                $counts = Localization::t('cron.summary_count', ['count' => (int) $result['inspected']]) . ', ' . $counts;
            }
            $rows = [
                ['name' => Localization::t('cron.result'), 'value' => $counts],
                ['name' => Localization::t('cron.duration') . ' (ms)', 'value' => (string) ($result['duration_ms'] ?? '-')],
                ['name' => Localization::t('cron.options.cleanup_batch'), 'value' => (string) ($result['batch_size'] ?? $run['options']['cleanup_batch'] ?? '-')],
            ];
            if ($error !== '') {
                $rows[] = ['name' => Localization::t('cron.error'), 'value' => $error];
            }
            $tone = match ($status) {
                'failed' => 'critical', 'has_more' => 'warning', default => 'ok'
            };
            $details[] = ['title' => (string) ($result['task'] ?? $id), 'status' => ['code' => $tone, 'name' => Localization::t('cron.statuses.' . $status)], 'rows' => $rows];
        }
        return $details;
    }

    public static function batchSize(mixed $value): int
    {
        $size = (int) $value;
        $allowed = [500, 1000, 2500, 5000];

        return in_array($size, $allowed, true) ? $size : 1000;
    }

    /**
     * @return array<mixed>
     */
    public static function taskIds(): array
    {
        return array_values(array_map(static fn (MaintenanceTask $task): string => $task->id, self::maintenanceTasks()));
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
        $history = History::lastCheckpoint('cleanup');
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
            $nextTask = $history !== null ? (string) $history['checkpoint']['next_task'] : Resources::registries()->initialMaintenance();
            $offset = array_search($nextTask, $tasks, true);
            if (is_int($offset)) {
                $tasks = [...array_slice($tasks, $offset), ...array_slice($tasks, 0, $offset)];
            }
        }

        foreach ($tasks as $index => $task) {
            // Advance before work so even a killed PHP worker gives the following task its turn.
            if ($fullRun && $runId > 0) {
                $nextTask = $tasks[($index + 1) % count($tasks)];
                History::checkpoint($runId, ['checkpoint' => ['next_task' => $nextTask, 'last_completed_start' => $lastRun, 'maintenance' => $maintenance]]);
            }
            try {
                $results[$task] = self::runTask($task, $batchSize, (array) ($maintenance[$task] ?? []));
                if (isset($results[$task]['checkpoint'])) {
                    $maintenance[$task] = $results[$task]['checkpoint'];
                }
                if ($runId > 0) {
                    History::checkpoint($runId, ['checkpoint' => ['next_task' => $nextTask ?? $task, 'last_completed_start' => $lastRun, 'maintenance' => $maintenance]]);
                }
            } catch (Throwable $exception) {
                Failure::report($exception);
                $results[$task] = [
                    'task' => $task,
                    'changed' => 0,
                    'has_more' => false,
                    'batch_size' => $batchSize,
                    'error' => Failure::message($exception, 'Operation failed.'),
                ];
            }
        }

        $hasMore = array_any($results, static fn (array $result): bool => !empty($result['has_more']));
        $hasErrors = array_any($results, static fn (array $result): bool => isset($result['error']));

        // Full traversal completion is durable before Runner finalization. File effects are
        // already done; a crash before this marker may repeat idempotent maintenance.
        if ($fullRun && $runId > 0 && !$hasMore && !$hasErrors) {
            History::checkpoint($runId, ['checkpoint' => ['next_task' => $nextTask ?? Resources::registries()->initialMaintenance(), 'last_completed_start' => $now, 'maintenance' => $maintenance], 'tasks' => self::diagnostics($results)]);
        }

        return [
            'due' => true,
            'last_run' => $lastRun > 0 ? $lastRun : null,
            'next_run' => !$hasMore && !$hasErrors ? $now + $interval : null,
            'has_more' => $hasMore,
            'results' => $results,
        ];
    }

    /** Keep progress in the owner checkpoint and the batch size in the run options.
     * @param array<mixed> $results
     * @return array<mixed> */
    private static function diagnostics(array $results): array
    {
        foreach ($results as $id => $result) {
            unset($result['checkpoint'], $result['batch_size'], $result['done'], $result['task']);
            $results[$id] = $result;
        }
        return $results;
    }

    /**
     * @param array<string, mixed> $checkpoint
     * @return array<mixed>
     */
    public static function runTask(string $task, int $batchSize, array $checkpoint = []): array
    {
        return References::withOwners(static fn (): array => self::executeTask($task, $batchSize, $checkpoint));
    }

    public static function hasPending(string $task): bool
    {
        $definition = Resources::registries();
        foreach ($definition->entries->maintenance as $entry) {
            if ($entry->id === $task) {
                return $entry->pending !== null && ($entry->pending)();
            }
        }
        return false;
    }

    /** Active tasks plus explicitly opted-in recovery for installed inactive data owners.
     * @return array<string, MaintenanceTask> */
    private static function maintenanceTasks(): array
    {
        $active = Resources::registries();
        $result = [];
        foreach ($active->entries->maintenance as $task) {
            $result[$task->id] = $task;
        }
        $owners = References::owners();
        $state = Deployment::read(Paths::basePath());
        if ($state === null) {
            return $result;
        }
        $installed = $owners->registries();
        foreach ($installed->entries->maintenance as $task) {
            $owner = $installed->owner('maintenance', $task->id);
            if (!$task->whenInactive || isset($result[$task->id]) || in_array($owner, $state['active'], true)) {
                continue;
            }
            $catalog = $owners->catalog;
            $result[$task->id] = new MaintenanceTask($task->id, static fn (int $batch, array $checkpoint): array => ModuleAutoload::withCatalog($catalog, static fn (): array => ($task->run)($batch, $checkpoint)), $task->order, whenInactive: true);
        }
        uasort($result, static fn (MaintenanceTask $a, MaintenanceTask $b): int => $a->order <=> $b->order);
        return $result;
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
}
