<?php
declare(strict_types=1);

namespace TinyCat\Core\Tasks;

use TinyCat\Core\Modules\Resources;
use TinyCat\Http\HttpException;

/** One execution contract for API, command line and manual administration. */
final class Execution
{
    /** @param array<string, mixed> $options
     * @return array<string, mixed> */
    public static function health(string $task = 'all', string $mode = 'http', array $options = []): array
    {
        self::contexts($task, $options, $mode);
        return ['service' => 'tinycat_scheduled_tasks', 'mode' => $mode, 'selected_task' => $task,
            'available_tasks' => array_keys(Tasks::definitions()), 'checked_at' => date(DATE_ATOM)];
    }

    /** Validate every selected task before starting any work.
     * @param array<string, mixed> $options
     * @return array<string, array<string, mixed>> */
    public static function contexts(string $task, array $options, string $mode, int $actorId = 0): array
    {
        $definitions = Tasks::definitions();
        if ($task !== 'all' && !isset($definitions[$task])) {
            throw new HttpException('Unknown scheduled task.', 400, 'bad_request');
        }
        $selected = $task === 'all' ? array_keys($definitions) : [$task];
        $allowed = [];
        foreach ($selected as $name) {
            $allowed = [...$allowed, ...array_keys($definitions[$name]['options'])];
        }
        if ($task !== 'all') {
            $allowed = [...$allowed, ...Resources::registries()->task($task)->optionKeys($mode)];
        }
        if (array_diff(array_keys($options), $allowed) !== []) {
            throw new HttpException('Unknown scheduled task option.', 400, 'bad_request');
        }
        $contexts = [];
        foreach ($selected as $name) {
            $keys = Resources::registries()->task($name)->optionKeys($mode);
            $contexts[$name] = Tasks::context($name, ['mode' => $mode, 'actor_id' => $actorId, 'options' => array_intersect_key($options, array_flip($keys))]);
        }
        return $contexts;
    }

    /** @param array<string, mixed> $options
     * @return array<string, mixed> */
    public static function run(string $task, array $options = [], string $mode = 'http', int $actorId = 0): array
    {
        $contexts = self::contexts($task, $options, $mode, $actorId);
        $definitions = Tasks::definitions();
        $results = [];
        foreach ($contexts as $name => $context) {
            $results[$name] = Runner::runPrepared($name, $definitions[$name]['runner'], $context);
        }
        return ['ok' => !array_any($results, static fn (array $result): bool => empty($result['ok'])),
            'service' => 'tinycat_scheduled_tasks', 'mode' => $mode, 'selected_task' => $task,
            'checked_at' => date(DATE_ATOM), 'tasks' => $results];
    }
}
