<?php
declare(strict_types=1);

use TinyCat\Database\Schema;

return static function (PDO $pdo): void {
    $existing = Schema::columns($pdo, 'scheduler_runs');
    $add = [];
    foreach (['items_count' => 'BIGINT', 'changed_count' => 'BIGINT', 'has_more' => 'TINYINT'] as $name => $type) {
        if (!in_array($name, $existing, true)) {
            $add[] = "ADD COLUMN $name $type UNSIGNED NULL";
        }
    }
    if ($add !== []) {
        $pdo->exec('ALTER TABLE scheduler_runs ' . implode(', ', $add));
    }

    // Preserve historical JSON byte-for-byte. Missing counters are not measured zeroes.
    $read = $pdo->prepare('SELECT id, summary_json FROM scheduler_runs WHERE id > ? AND summary_json IS NOT NULL ORDER BY id LIMIT 200');
    $write = $pdo->prepare('UPDATE scheduler_runs SET items_count = COALESCE(items_count, ?),
        changed_count = COALESCE(changed_count, ?), has_more = COALESCE(has_more, ?) WHERE id = ?');
    $cursor = 0;
    do {
        $read->execute([$cursor]);
        $rows = $read->fetchAll(PDO::FETCH_ASSOC);
        $read->closeCursor();
        if ($rows === []) { break; }
        $pdo->beginTransaction();
        try {
            foreach ($rows as $row) {
                $cursor = $row['id'];
                $summary = json_decode($row['summary_json'], true);
                $count = $summary['count'] ?? null;
                $changed = $summary['changed'] ?? null;
                $more = $summary['has_more'] ?? null;
                $write->execute([
                    is_int($count) && $count >= 0 ? $count : null,
                    is_int($changed) && $changed >= 0 ? $changed : null,
                    is_bool($more) ? (int) $more : null,
                    $cursor,
                ]);
            }
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $error;
        }
    } while (count($rows) === 200);
};
