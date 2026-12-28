<?php
declare(strict_types=1);

use TinyCat\Core\Modules\{Distribution, ModuleSchema, SchemaMigration, SourceModules};
use TinyCat\Database\{Migrations, ModuleSchemas};

// Completed 9.0.5, including installed inactive Social, requires no journal rewrite.
return static function (PDO $pdo, callable $assert) use ($root): void {
    $plan = Distribution::describe($root, 'tinycat.social', SourceModules::selection($root), []);
    $schemas = Distribution::schemas($plan, $root, array_keys($plan['selection']));
    $stream = 'tinycat.publishing';
    $v5 = $schemas;
    $v5[$stream] = new ModuleSchema(5, [...$schemas[$stream]->tables, 'social_post_redirects'],
        array_slice($schemas[$stream]->migrations, 0, 5),
        new SchemaMigration(5, 'tinycat.publishing.fresh-v5', $root . '/modules/Social/migrations/publishing/fresh-v5.php'));
    $bots = $schemas['tinycat.bots'];
    $v5['tinycat.bots'] = new ModuleSchema(1, $bots->tables, [$bots->migrations[0]],
        new SchemaMigration(1, 'tinycat.bots.fresh-v1', $root . '/modules/Social/migrations/bots/fresh-v1.php'));
    $support = $schemas['tinycat.support'];
    $v5['tinycat.support'] = new ModuleSchema(6, $support->tables, array_slice($support->migrations, 0, 6),
        new SchemaMigration(6, 'tinycat.core.tasks.fresh-v6', $root . '/App/Core/Tasks/migrations/fresh-v6.php'));
    $upgrade = tinycat_test_database();
    ModuleSchemas::synchronize($upgrade, $v5);
    $upgrade->exec("INSERT INTO users(id, username) VALUES (1, 'redirect-fixture')");
    $upgrade->exec("INSERT INTO social_posts(id, body, author_id, published_at) VALUES (1, 'keeper', 1, NOW())");
    $upgrade->exec('INSERT INTO social_post_redirects VALUES (2, 1)');
    $upgrade->exec("INSERT INTO bot_sources (id, bot_user_id, name, feed_url, feed_hash, post_template, last_error) VALUES (1, 1, 'Fixture', 'https://example.test', 'abc', '', 'failure')");
    $upgrade->exec("INSERT INTO scheduler_runs (id, task, mode, status, started_at, options_json) VALUES (1, 'feeds', 'cli', 'failed', NOW(), '{}')");
    $upgrade->exec("INSERT INTO bot_source_runs (source_id, scheduler_run_id, status, started_at) VALUES (1, 99, 'error', NOW()), (1, 1, 'posted', NOW()), (1, 1, 'error', NOW()), (1, 1, 'error', NOW())");
    $legacy = '{"count":0,"changed":7,"has_more":true,"checkpoint":{"cursor":9}}';
    $insert = $upgrade->prepare("INSERT INTO scheduler_runs (task, mode, status, started_at, options_json, summary_json)
        VALUES ('cleanup', 'cli', 'completed', NOW(), '{}', ?)");
    $insert->execute([$legacy]);
    $insert->execute(['{"has_more":false}']);
    $insert->execute(['not valid json']);
    ModuleSchemas::synchronize($upgrade, $schemas);
    $historyRows = $upgrade->query('SELECT items_count, changed_count, has_more, summary_json FROM scheduler_runs ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $assert($historyRows[1] === ['items_count' => 0, 'changed_count' => 7, 'has_more' => 1, 'summary_json' => $legacy]
        && $historyRows[2]['items_count'] === null && $historyRows[2]['has_more'] === 0
        && $historyRows[3]['changed_count'] === null && $historyRows[3]['summary_json'] === 'not valid json',
        'Task counters preserve measured zeroes, missing metrics and the original historical JSON.');
    $assert((int) $upgrade->query('SELECT consecutive_errors FROM bot_sources')->fetchColumn() === 2
        && (int) $upgrade->query('SELECT COUNT(*) FROM bot_source_runs WHERE scheduler_run_id IS NULL')->fetchColumn() === 1, 'Upgrade initializes only the current failure streak and detaches expired runs.');
    $upgrade->exec('DELETE FROM bot_sources WHERE id=1');
    $assert((int) $upgrade->query("SELECT COUNT(*) FROM bot_source_runs WHERE source_id IS NULL AND source_name='Fixture' AND scheduler_run_id=1")->fetchColumn() === 3, 'Source deletion preserves linked run diagnostics.');
    $upgrade->exec('DELETE FROM scheduler_runs WHERE id=1');
    $assert((int) $upgrade->query('SELECT COUNT(*) FROM bot_source_runs WHERE scheduler_run_id IS NOT NULL')->fetchColumn() === 0, 'Parent expiration releases the retention protection.');
    $assert($upgrade->query("SHOW TABLES LIKE 'social_post_redirects'")->fetchColumn() === false
        && $upgrade->query('SELECT body FROM social_posts WHERE id=1')->fetchColumn() === 'keeper'
        && !ModuleSchemas::pending($upgrade, $schemas), 'Publishing v6 removes only the redirect table on upgrade.');

    $archive = $root . '/tests/fixtures/migrations/';
    $checksums = json_decode((string) file_get_contents($archive . 'checksums.json'), true, 512, JSON_THROW_ON_ERROR);
    foreach ($checksums as $path => $checksum) {
        $assert(hash_equals($checksum, ModuleSchemas::checksum($archive . $path)), 'Historical source retains its published LF checksum: ' . $path);
    }
    require_once $root . '/tests/support/historical-schemas.php';
    $published = array_map(static fn (ModuleSchema $schema): ModuleSchema => tinycat_test_historical_schema($schema, rtrim($archive, '/')), $schemas);
    foreach (['tinycat.accounts' => 'App/Core/Identity/migrations/fresh-v4.php', 'tinycat.notifications' => 'App/Core/Notifications/migrations/fresh-v3.php'] as $id => $path) {
        $schema = $published[$id]; $file = $archive . $path;
        $published[$id] = new ModuleSchema($schema->version, $schema->tables, $schema->migrations, new SchemaMigration($schema->version, $id . '.published-fresh', $file));
    }
    $old = tinycat_test_database();
    ModuleSchemas::synchronize($old, $published);
    ModuleSchemas::synchronize($pdo, $schemas);
    $assert($pdo->query("SHOW TABLES LIKE 'social_post_redirects'")->fetchColumn() === false, 'Fresh publishing has no redirect table.');
    foreach ($schemas as $id => $schema) {
        foreach ($schema->tables as $table) {
            $assert($old->query('SHOW CREATE TABLE ' . $table)->fetch(PDO::FETCH_NUM)[1] === $pdo->query('SHOW CREATE TABLE ' . $table)->fetch(PDO::FETCH_NUM)[1], 'Current fresh schema matches completed 9.0.5: ' . $table);
        }
        $query = "SELECT migration, sequence, checksum FROM migrations WHERE kind='schema' AND stream=" . $pdo->quote($id) . ' ORDER BY sequence';
        $assert($old->query($query)->fetchAll(PDO::FETCH_ASSOC) === $pdo->query($query)->fetchAll(PDO::FETCH_ASSOC), 'Fresh coverage preserves original journal identities: ' . $id);
    }
    $oldHistory = $old->query('SELECT * FROM migrations ORDER BY kind, stream, sequence')->fetchAll(PDO::FETCH_ASSOC);
    ModuleSchemas::synchronize($old, $schemas);
    $assert($oldHistory === $old->query('SELECT * FROM migrations ORDER BY kind, stream, sequence')->fetchAll(PDO::FETCH_ASSOC), 'Upgrade from completed published baseline does not rewrite history');
    $pdo->exec("INSERT INTO users(username) VALUES ('checkpoint-retained')");
    Migrations::record($pdo, 'global', 'tinycat', 'fixture.opaque', null, '20260801_profile_links_and_legacy_cleanup', str_repeat('e', 64));
    $history = static fn (): array => $pdo->query('SELECT * FROM migrations ORDER BY kind, stream, sequence, migration')->fetchAll(PDO::FETCH_ASSOC);
    $before = $history();
    $assert(!ModuleSchemas::pending($pdo, $schemas), 'Completed built-in checkpoint is ready with Social inactive');
    ModuleSchemas::synchronize($pdo, $schemas);
    $assert($before === $history() && $pdo->query("SELECT username FROM users WHERE username='checkpoint-retained'")->fetchColumn() === 'checkpoint-retained', 'Checkpoint synchronization preserves complete journal bytes, timestamps and data');
    foreach ($schemas as $id => $schema) {
        $checkpoint = ['tinycat.support' => 6, 'tinycat.settings' => 1, 'tinycat.publishing' => 5, 'tinycat.bots' => 1][$id] ?? $schema->version;
        $assert($schema->minimumVersion === $checkpoint, 'Built-in owner retains its completed 9.0.5 checkpoint: ' . $id);
        $reject = static function (string $message) use ($pdo, $schema, $id, $assert, $history): void {
            $state = $history();
            try { ModuleSchemas::pending($pdo, [$id => $schema]); throw new LogicException('Invalid checkpoint accepted'); }
            catch (RuntimeException) { $assert($history() === $state, $message); }
        };
        $last = $schema->migrations[array_key_last($schema->migrations)];
        $query = $pdo->prepare("UPDATE migrations SET checksum=? WHERE kind='schema' AND stream=? AND sequence=?");
        $query->execute([str_repeat('0', 64), $id, $last->version]);
        $reject('Corrupt archived checksum is refused before mutation: ' . $id);
        $query->execute([ModuleSchemas::migrationChecksum($last), $id, $last->version]);
        if ($schema->version < 2) { continue; }
        $rows = Migrations::history($pdo, 'schema', $id);
        $pdo->prepare("DELETE FROM migrations WHERE kind='schema' AND stream=? AND sequence=?")->execute([$id, $last->version]);
        if ($last->version <= $checkpoint) {
            $reject('Existing current tables do not admit a pre-checkpoint owner: ' . $id);
        } else {
            $state = $history();
            $assert(ModuleSchemas::pending($pdo, [$id => $schema]) && $history() === $state, 'A post-checkpoint delta is pending without mutating the journal: ' . $id);
        }
        $row = array_values(array_filter($rows, static fn (array $row): bool => (int) $row['sequence'] === $last->version))[0];
        $pdo->prepare('INSERT INTO migrations(kind,stream,migration,sequence,release_version,checksum,applied_at) VALUES (?,?,?,?,?,?,?)')->execute(array_values($row));
        $pdo->prepare("UPDATE migrations SET sequence=99 WHERE kind='schema' AND stream=? AND sequence=1")->execute([$id]);
        $reject('Incomplete archived sequence is refused: ' . $id);
        $pdo->prepare("UPDATE migrations SET sequence=1 WHERE kind='schema' AND stream=? AND sequence=99")->execute([$id]);
    }
    $assert($before === $history(), 'All rejection fixtures restore the exact original journal');
};
