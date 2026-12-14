<?php
declare(strict_types=1);

namespace TinyCat\Database;

use TinyCat\Core\Database\Statements;
use TinyCat\Core\Modules\MaintenanceTask;
use TinyCat\Core\Runtime\Failure;

/** SQL belongs to its module; this adapter only executes bounded retention. */
final class Retention
{
    /** @param callable(): array<mixed> $parameters */
    public static function task(string $id, string $table, string $where, callable $parameters, int $order): MaintenanceTask
    {
        $table = Statements::quote($table);
        $delete = static function (int $batch) use ($table, $where, $parameters): int {
            if ($batch < 1) {
                throw new \InvalidArgumentException('Retention batch must be positive.');
            }
            return Connection::exec('DELETE FROM ' . $table . ' WHERE ' . $where . ' LIMIT ' . $batch, $parameters());
        };
        $pending = static function () use ($table, $where, $parameters): bool {
            $value = Connection::value('SELECT 1 FROM ' . $table . ' WHERE ' . $where . ' LIMIT 1', $parameters());
            return $value !== null && $value !== false;
        };
        return new MaintenanceTask($id, static function (int $batch) use ($delete, $pending): array {
            $changed = $delete($batch);
            return ['changed' => $changed, 'has_more' => $changed >= $batch && $pending()];
        }, $order, $delete, $pending);
    }

    /** Sequential owner policies share bounded execution and retain partial counts on failure.
     * @param list<MaintenanceTask> $tasks */
    public static function group(string $id, array $tasks, int $order): MaintenanceTask
    {
        return new MaintenanceTask($id, static function (int $batch) use ($tasks): array {
            $results = [];
            $hasMore = false;
            try {
                foreach ($tasks as $task) {
                    $result = ($task->run)($batch, []);
                    $results[$task->id] = $result['changed'];
                    $hasMore = $hasMore || $result['has_more'];
                    if (!empty($result['error'])) {
                        return ['changed' => array_sum($results), 'has_more' => false, 'error' => $result['error']];
                    }
                }
            } catch (\Throwable $exception) {
                Failure::report($exception);
                return ['changed' => array_sum($results), 'has_more' => false, 'error' => Failure::message($exception, 'Operation failed.')];
            }
            return ['changed' => array_sum($results), 'has_more' => $hasMore, 'results' => $results];
        }, $order);
    }
}
