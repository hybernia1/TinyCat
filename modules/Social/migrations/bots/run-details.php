<?php
declare(strict_types=1);

use TinyCat\Database\Schema;

return static function (\PDO $pdo): void {
    if (!in_array('consecutive_errors', Schema::columns($pdo, 'bot_sources'), true)) {
        $pdo->exec('ALTER TABLE bot_sources ADD consecutive_errors TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER last_error');
    }
    // Only the three most recent failures affect the next retry.
    $pdo->exec("UPDATE bot_sources s SET consecutive_errors = (
        SELECT LEAST(3, COUNT(*)) FROM bot_source_runs r WHERE r.source_id = s.id AND r.status = 'error'
        AND r.id > COALESCE((SELECT MAX(p.id) FROM bot_source_runs p WHERE p.source_id = s.id AND p.status <> 'error'), 0)
    ) WHERE s.last_error IS NOT NULL AND s.last_error <> ''");
    if (!in_array('source_name', Schema::columns($pdo, 'bot_source_runs'), true)) {
        $pdo->exec('UPDATE bot_source_runs r LEFT JOIN scheduler_runs p ON p.id = r.scheduler_run_id
            SET r.scheduler_run_id = NULL WHERE r.scheduler_run_id IS NOT NULL AND p.id IS NULL');
        $pdo->exec('ALTER TABLE bot_source_runs
            DROP FOREIGN KEY fk_bot_source_runs_source,
            MODIFY source_id BIGINT UNSIGNED NULL,
            MODIFY scheduler_run_id BIGINT UNSIGNED NULL,
            ADD source_name VARCHAR(120) NULL,
            ADD imported_count INT UNSIGNED NULL,
            ADD skipped_count INT UNSIGNED NULL,
            ADD duration_ms BIGINT UNSIGNED NULL,
            ADD error_stage VARCHAR(24) NULL,
            ADD CONSTRAINT fk_bot_source_runs_owner FOREIGN KEY (source_id) REFERENCES bot_sources (id) ON DELETE SET NULL,
            ADD CONSTRAINT fk_bot_runs_parent FOREIGN KEY (scheduler_run_id) REFERENCES scheduler_runs (id) ON DELETE SET NULL');
    }
    $pdo->exec('UPDATE bot_source_runs r JOIN bot_sources s ON s.id = r.source_id SET r.source_name = s.name WHERE r.source_name IS NULL');
};
