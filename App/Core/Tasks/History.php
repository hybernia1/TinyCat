<?php
declare(strict_types=1);

namespace TinyCat\Core\Tasks;

use TinyCat\Core\Modules\MaintenanceTask;
use TinyCat\Core\Text\Text;
use TinyCat\Database\Connection;
use TinyCat\Database\Retention;
use TinyCat\Support\Dates;

final class History
{
    private const MAX_SUMMARY_BYTES = 65535;
    // Historical summaries are TEXT. A malformed diagnostic must not block recovery or retention.
    private const HAS_CHECKPOINT = "JSON_EXTRACT(IF(JSON_VALID(summary_json), summary_json, NULL), '$.checkpoint') IS NOT NULL";

    /** @param array<string, mixed> $context */
    public static function start(string $task, array $context): int
    {
        // The caller owns the task lock; any older unfinished run lost its owner.
        Connection::exec("UPDATE scheduler_runs SET status = 'interrupted', finished_at = NULL WHERE task = ? AND status = 'running'", [$task]);
        $mode = (string) ($context['mode'] ?? 'cli');
        return (int) Connection::insert('scheduler_runs', [
            'task' => $task, 'mode' => in_array($mode, ['cli', 'http', 'admin'], true) ? $mode : 'cli',
            'actor_id' => (int) ($context['actor_id'] ?? 0) ?: null,
            'status' => 'running', 'started_at' => Dates::dateDb(),
            'options_json' => json_encode((array) ($context['options'] ?? []), JSON_THROW_ON_ERROR),
        ]);
    }

    /** @param array<mixed> $record
     * @return array<mixed> */
    public static function summary(array $record): array
    {
        $counters = [];
        foreach (['items_count' => 'count', 'changed_count' => 'changed', 'has_more' => 'has_more'] as $column => $key) {
            if (isset($record[$column])) {
                $counters[$key] = $key === 'has_more' ? (bool) $record[$column] : (int) $record[$column];
            }
        }
        $details = isset($record['summary_json']) ? json_decode((string) $record['summary_json'], true) : [];
        return $counters + (is_array($details) ? $details : []);
    }

    /** @param array<mixed> $summary
     * @return array{array<string, mixed>, bool} */
    private static function fields(array $summary): array
    {
        $fields = [
            'items_count' => $summary['count'] ?? null,
            'changed_count' => $summary['changed'] ?? null,
            'has_more' => isset($summary['has_more']) ? (int) $summary['has_more'] : null,
        ];
        unset($summary['count'], $summary['changed'], $summary['has_more']);
        $json = json_encode($summary, JSON_THROW_ON_ERROR);
        $truncated = strlen($json) > self::MAX_SUMMARY_BYTES;
        if ($truncated) {
            $summary = array_intersect_key($summary, ['checkpoint' => true]) + ['diagnostics_truncated' => true];
            $json = json_encode($summary, JSON_THROW_ON_ERROR);
            if (strlen($json) > self::MAX_SUMMARY_BYTES) {
                throw new \LengthException('Task checkpoint exceeds the storage budget.');
            }
        }
        return [$fields + ['summary_json' => $summary === [] ? null : $json], $truncated];
    }

    /** @param array<string, mixed> $result
     * @return array<string, mixed> Canonical result, without stored owner progress. */
    public static function finish(int $id, array $result, int $duration): array
    {
        $error = (string) $result['error'];
        $stored = Connection::value('SELECT summary_json FROM scheduler_runs WHERE id = ?', [$id]);
        $progress = json_decode((string) ($stored ?: '{}'), true, flags: JSON_THROW_ON_ERROR);
        foreach (['count', 'changed', 'has_more'] as $key) {
            $result['summary'][$key] = $result[$key];
        }
        $summary = array_replace($progress, $result['summary']);
        if (isset($progress['checkpoint'])) {
            $summary['checkpoint'] = $progress['checkpoint'];
        }
        [$fields, $truncated] = self::fields($summary);
        if ($truncated) {
            $result['summary'] = array_diff_key(self::summary($fields), ['checkpoint' => true]);
        }
        Connection::update('scheduler_runs', $fields + [
            'status' => (string) $result['status'],
            'finished_at' => Dates::dateDb(), 'duration_ms' => max(0, $duration),
            'error' => $error !== '' ? Text::plain_text_limit($error, 1000) : null,
        ], ['id' => $id]);
        return $result;
    }

    /** Owner-defined durable progress, written under the task lock. No interpretation in Tasks.
     * @param array<string, mixed> $summary */
    public static function checkpoint(int $id, array $summary): void
    {
        if ($id < 1 || !isset($summary['checkpoint']) || !is_array($summary['checkpoint'])) {
            throw new \LogicException('Task progress requires a scheduler run and owner checkpoint.');
        }
        [$fields] = self::fields($summary);
        $changed = Connection::update('scheduler_runs', $fields, ['id' => $id, 'status' => 'running']);
        // MySQL reports zero for an identical write and for a missing/non-running row.
        if ($changed === 0 && !Connection::value("SELECT 1 FROM scheduler_runs WHERE id = ? AND status = 'running'
            AND items_count <=> ? AND changed_count <=> ? AND has_more <=> ? AND BINARY summary_json = ?", [$id, ...array_values($fields)])) {
            throw new \LogicException('Task checkpoint requires an existing running record.');
        }
    }

    /** Last durable owner state, independent of later failures or skipped invocations.
     * @return array<string, mixed>|null */
    public static function lastCheckpoint(string $task): ?array
    {
        $row = Connection::one("SELECT items_count, changed_count, has_more, summary_json FROM scheduler_runs
            WHERE task = ? AND " . self::HAS_CHECKPOINT . ' ORDER BY id DESC LIMIT 1', [$task]);
        if ($row === null) {
            return null;
        }
        $summary = self::summary($row);
        if (!isset($summary['checkpoint']) || !is_array($summary['checkpoint'])) {
            throw new \UnexpectedValueException('Invalid task checkpoint.');
        }
        return $summary;
    }

    /** Bounded orphan recovery, used by maintenance, never by a live callback's readers. */
    public static function recover(int $limit, string $after = ''): ?string
    {
        $limit = max(1, min(5000, $limit));
        $rows = Connection::all("SELECT DISTINCT task, DATABASE() AS database_name FROM scheduler_runs WHERE status = 'running' AND task > ? ORDER BY task LIMIT " . ($limit + 1), [$after]);
        $next = null;
        if (count($rows) > $limit) {
            array_pop($rows);
            $next = (string) $rows[$limit - 1]['task'];
        }
        foreach ($rows as $row) {
            $task = (string) $row['task'];
            $lock = Runner::lockName($task, (string) $row['database_name']);
            // GET_LOCK is reentrant on our connection: never acquire an already-owned lock.
            if (Connection::value('SELECT IS_USED_LOCK(?)', [$lock]) !== null) {
                continue;
            }
            if ((int) Connection::value('SELECT GET_LOCK(?, 0)', [$lock]) !== 1) {
                continue;
            }
            try {
                Connection::exec("UPDATE scheduler_runs SET status = 'interrupted', finished_at = NULL WHERE task = ? AND status = 'running'", [$task]);
            } finally {
                Connection::value('SELECT RELEASE_LOCK(?)', [$lock]);
            }
        }
        return $next;
    }

    /** Retain only the newest checkpoint and successful states per task beyond 14 days.
     * Inactive owners have the same protection; running rows are never retention candidates. */
    public static function retention(): MaintenanceTask
    {
        $task = Retention::task('old_scheduler_runs', 'scheduler_runs', "(started_at < ? OR (status = 'not_due' AND started_at < ?)) AND status <> 'running' AND id NOT IN (
            SELECT id FROM (
                SELECT MAX(id) AS id FROM scheduler_runs WHERE status IN ('completed', 'has_more') GROUP BY task, status
                UNION SELECT MAX(id) AS id FROM scheduler_runs WHERE " . self::HAS_CHECKPOINT . " GROUP BY task
            ) retained_runs
        )", static fn (): array => [Dates::dateDb('-14 days'), Dates::dateDb('-1 day')], 120);
        return new MaintenanceTask($task->id, static function (int $batch, array $checkpoint = []) use ($task): array {
            $after = self::recover($batch, $checkpoint['after_task'] ?? '');
            $result = ($task->run)($batch, []);
            $result['has_more'] = $result['has_more'] || $after !== null;
            $result['checkpoint'] = $after !== null ? ['after_task' => $after] : [];
            return $result;
        }, $task->order, $task->delete, $task->pending);
    }

    /** @return array<mixed>|null */
    public static function latest(string $task): ?array
    {
        return Connection::one('SELECT * FROM scheduler_runs WHERE task = ? ORDER BY id DESC LIMIT 1', [$task]);
    }

    /** Recent canonical run resources, newest first, including inactive owners.
     * @param list<string> $excludedStatuses
     * @return list<array<string, mixed>> */
    public static function recent(string $task, int $limit = 20, array $excludedStatuses = []): array
    {
        if (array_diff($excludedStatuses, Resource::STATUSES) !== []) {
            throw new \InvalidArgumentException('Unknown run status.');
        }
        $limit = max(1, min(100, $limit));
        $excluded = $excludedStatuses === [] ? '' : ' AND status NOT IN (' . implode(', ', array_fill(0, count($excludedStatuses), '?')) . ')';
        return array_values(array_map(Resource::run(...), Connection::all('SELECT * FROM scheduler_runs WHERE task = ?' . $excluded . ' ORDER BY id DESC LIMIT ' . $limit, [$task, ...$excludedStatuses])));
    }

    /** @param list<string> $tasks
     * @return array<string, array<mixed>> */
    public static function latestFor(array $tasks, bool $workOnly = false): array
    {
        if ($tasks === []) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($tasks), '?'));
        $work = $workOnly ? " AND status NOT IN ('not_due', 'running')" : '';
        $rows = Connection::all('SELECT ' . ($workOnly ? 'sr.*' : Repository::LIST_COLUMNS) . ' FROM scheduler_runs sr INNER JOIN (SELECT task, MAX(id) AS id FROM scheduler_runs WHERE task IN (' . $marks . ')' . $work . ' GROUP BY task) latest ON latest.id = sr.id', $tasks);
        $result = [];
        foreach ($rows as $row) {
            $result[(string) $row['task']] = $row;
        }
        return $result;
    }

    /** @param list<string> $tasks
     * @return array<string, string> */
    public static function lastSuccessfulFor(array $tasks): array
    {
        if ($tasks === []) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($tasks), '?'));
        $rows = Connection::all("SELECT task, MAX(started_at) AS started_at FROM scheduler_runs WHERE task IN (" . $marks . ") AND status IN ('completed', 'has_more') GROUP BY task", $tasks);
        $result = [];
        foreach ($rows as $row) {
            $result[(string) $row['task']] = (string) $row['started_at'];
        }
        return $result;
    }
}
