<?php
declare(strict_types=1);

use TinyCat\Core\Modules\{Distribution, ModuleSchema, SchemaMigration, SourceModules};
use TinyCat\Database\{Migrations, ModuleSchemas};

// Completed 9.0.5, including installed inactive Social, requires no journal rewrite.
return static function (PDO $pdo, callable $assert) use ($root): void {
    $plan = Distribution::describe($root, 'tinycat.social', SourceModules::selection($root), []);
    $schemas = Distribution::schemas($plan, $root, array_keys($plan['selection']));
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
        $checkpoint = $id === 'tinycat.settings' ? 1 : $schema->version;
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
