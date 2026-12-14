<?php
declare(strict_types=1);

namespace TinyCat\Database;

use PDO;
use RuntimeException;
use TinyCat\Core\Database\Statements;
use TinyCat\Core\Modules\ModuleSchema;
use TinyCat\Core\Modules\SchemaMigration;

/** Explicit install/upgrade operations. Discovery and HTTP boot never call these. */
final class ModuleSchemas
{
    /** Verify the installed prefix before any deployment mutation.
     * @param array<string, ModuleSchema> $schemas */
    public static function pending(PDO $pdo, array $schemas): bool
    {
        self::requireCurrentStorage($pdo);
        self::validate($schemas);
        $pending = false;
        foreach ($schemas as $id => $schema) {
            $version = self::verifyHistory(Migrations::history($pdo, 'schema', $id), $id, $schema);
            if ($version === null) {
                $existing = Schema::existing($pdo, $schema->tables);
                if ($existing !== []) {
                    throw new RuntimeException('Refusing to adopt an unmanaged table: ' . $existing[0]);
                }
                $pending = true;
                continue;
            }
            if ($version < $schema->version) {
                $pending = true;
            } elseif (array_diff($schema->tables, Schema::existing($pdo, $schema->tables)) !== []) {
                throw new RuntimeException('Installed module tables are missing: ' . $id);
            }
        }
        return $pending;
    }

    /** Install or upgrade a signed migration plan without loading updated provider classes.
     * @param array<string, ModuleSchema> $schemas */
    public static function synchronize(PDO $pdo, array $schemas): void
    {
        self::apply($pdo, $schemas, null);
    }

    /** @param array<string, ModuleSchema> $schemas */
    public static function ready(PDO $pdo, array $schemas): bool
    {
        if ($schemas === []) {
            return true;
        }
        $tables = ['migrations'];
        foreach ($schemas as $schema) {
            array_push($tables, ...$schema->tables);
        }
        $existing = array_fill_keys(Schema::existing($pdo, $tables), true);
        foreach ($tables as $table) {
            if (!isset($existing[$table])) {
                return false;
            }
        }
        $versions = [];
        foreach (array_chunk(array_keys($schemas), 500) as $ids) {
            $query = Statements::query($pdo,
                "SELECT stream, COUNT(*) AS steps, COUNT(DISTINCT sequence) AS positions, MIN(sequence) AS first_step, MAX(sequence) AS version FROM migrations WHERE kind = 'schema' AND stream IN (" . implode(', ', array_fill(0, count($ids), '?')) . ') GROUP BY stream', $ids);
            foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if ((int) $row['first_step'] !== 1 || (int) $row['steps'] !== (int) $row['version'] || (int) $row['positions'] !== (int) $row['version']) {
                    return false;
                }
                $versions[(string) $row['stream']] = (int) $row['version'];
            }
        }
        foreach ($schemas as $id => $schema) {
            if (($versions[$id] ?? null) !== $schema->version) {
                return false;
            }
        }
        return true;
    }

    /** @param array<string, ModuleSchema> $schemas */
    public static function install(PDO $pdo, array $schemas): void
    {
        self::apply($pdo, $schemas, true);
    }

    /** @param array<string, ModuleSchema> $schemas */
    public static function upgrade(PDO $pdo, array $schemas): void
    {
        self::apply($pdo, $schemas, false);
    }

    public static function checksum(string $file): string
    {
        return Migrations::checksum($file);
    }

    public static function migrationChecksum(SchemaMigration $migration): string
    {
        if ($migration->file === null) {
            return $migration->checksum ?? throw new RuntimeException('Missing archived migration checksum.');
        }
        $checksum = self::checksum($migration->file);
        if ($migration->checksum !== null && !hash_equals($migration->checksum, $checksum)) {
            throw new RuntimeException('Migration source does not match its declared checksum.');
        }
        return $checksum;
    }

    /** @return array{version: int}|null */
    public static function state(PDO $pdo, string $id): ?array
    {
        $version = self::verifyHistory(Migrations::history($pdo, 'schema', $id), $id);
        return $version === null ? null : ['version' => $version];
    }

    private static function applyFile(PDO $pdo, SchemaMigration $migration): void
    {
        if ($migration->file === null) {
            throw new RuntimeException('Archived migrations cannot be executed.');
        }
        $checksum = self::migrationChecksum($migration);
        $apply = require $migration->file;
        if (!$apply instanceof \Closure) {
            throw new RuntimeException('Module migration must return a closure.');
        }
        $apply($pdo);
        if (!hash_equals($checksum, self::checksum($migration->file))) {
            throw new RuntimeException('Module migration changed during execution.');
        }
    }

    /** One explicit lifecycle; history is read and verified under the owner lock.
     * @param array<string, ModuleSchema> $schemas */
    private static function apply(PDO $pdo, array $schemas, ?bool $install): void
    {
        self::requireCurrentStorage($pdo);
        if ($schemas === []) {
            return;
        }
        self::connection($pdo);
        self::validate($schemas);
        Migrations::prepare($pdo);
        foreach ($schemas as $id => $schema) {
            self::locked($pdo, $id, static function () use ($pdo, $id, $schema, $install): void {
                $version = self::verifyHistory(Migrations::history($pdo, 'schema', $id), $id, $schema);
                if ($version === null) {
                    if ($install === false) {
                        throw new RuntimeException('Module is not installed: ' . $id);
                    }
                    $existing = Schema::existing($pdo, $schema->tables);
                    if ($existing !== []) {
                        throw new RuntimeException('Refusing to adopt an unmanaged table: ' . $existing[0]);
                    }
                    foreach ($schema->baseline !== null ? [$schema->baseline] : $schema->migrations as $migration) {
                        self::applyFile($pdo, $migration);
                    }
                } else {
                    if ($install === true && $version !== $schema->version) {
                        throw new RuntimeException('Module is already installed; use upgrade or recover its backup: ' . $id);
                    }
                    foreach ($schema->migrations as $migration) {
                        if ($migration->version <= $version) {
                            continue;
                        }
                        self::applyFile($pdo, $migration);
                        self::record($pdo, $id, $migration);
                    }
                }
                if (array_diff($schema->tables, Schema::existing($pdo, $schema->tables)) !== []) {
                    throw new RuntimeException('Module schema operation lost a declared table: ' . $id);
                }
                if ($version === null) {
                    foreach ($schema->migrations as $migration) {
                        self::record($pdo, $id, $migration);
                    }
                }
            });
        }
    }

    private static function supported(string $id, ModuleSchema $schema, int $version): void
    {
        if ($version < $schema->minimumVersion) {
            throw new RuntimeException('Module ' . $id . ' requires completed schema version ' . $schema->minimumVersion . '; apply the checkpoint release first.');
        }
    }

    /** Fail before mutation if the required 9.0.5 retirement has not completed. */
    private static function requireCurrentStorage(PDO $pdo): void
    {
        if (Schema::exists($pdo, 'module_installations')) {
            throw new RuntimeException('Incomplete 9.0.5 schema retirement: module_installations still exists. Restore interrupted deployments, then complete the explicit schema lifecycle using original 9.0.5 sources and its database snapshot before updating.');
        }
    }

    /** @param array<string, ModuleSchema> $schemas */
    private static function validate(array $schemas): void
    {
        $tables = [];
        $ids = [];
        foreach ($schemas as $id => $schema) {
            if (preg_match('/^[a-z][a-z0-9.-]+$/D', $id) !== 1) {
                throw new RuntimeException('Invalid schema owner.');
            }
            foreach ($schema->tables as $table) {
                if (isset($tables[$table])) {
                    throw new RuntimeException('Duplicate module table owner: ' . $table);
                }
                $tables[$table] = $id;
            }
            foreach ($schema->migrations as $migration) {
                if (isset($ids[$migration->id])) {
                    throw new RuntimeException('Duplicate migration ID: ' . $migration->id);
                }
                $ids[$migration->id] = true;
                self::migrationChecksum($migration);
            }
            foreach ([$schema->baseline] as $operation) {
                if ($operation !== null) {
                    self::migrationChecksum($operation);
                }
            }
        }
    }

    private static function connection(PDO $pdo): void
    {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql' || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('Module schemas require MySQL/MariaDB with PDO exceptions enabled.');
        }
    }

    private static function record(PDO $pdo, string $id, SchemaMigration $migration): void
    {
        Migrations::record($pdo, 'schema', $id, $migration->id, $migration->version, null, self::migrationChecksum($migration));
    }

    /** @param list<array<string, mixed>> $rows */
    private static function verifyHistory(array $rows, string $id, ?ModuleSchema $schema = null): ?int
    {
        if ($rows === []) {
            return null;
        }
        usort($rows, static fn (array $left, array $right): int => (int) $left['sequence'] <=> (int) $right['sequence']);
        $version = count($rows);
        foreach ($rows as $index => $row) {
            if ((int) $row['sequence'] !== $index + 1) {
                throw new RuntimeException('Schema migration history is incomplete: ' . $id);
            }
        }
        if ($schema !== null) {
            if ($version > $schema->version) {
                throw new RuntimeException('Module schema downgrade is not supported.');
            }
            self::supported($id, $schema, $version);
            foreach ($rows as $index => $row) {
                $migration = $schema->migrations[$index];
                if ($row['migration'] !== $migration->id || !hash_equals((string) $row['checksum'], self::migrationChecksum($migration))) {
                    throw new RuntimeException('Applied module migration checksum or ID mismatch.');
                }
            }
        }
        return $version;
    }

    private static function locked(PDO $pdo, string $id, callable $action): void
    {
        if ($pdo->inTransaction()) {
            throw new RuntimeException('Module schema changes require a dedicated connection outside a transaction.');
        }
        $query = $pdo->prepare('SELECT DATABASE()');
        $query->execute();
        $database = (string) $query->fetchColumn();
        $name = 'tc-module-' . substr(hash('sha256', $database . ':' . $id), 0, 40);
        $lock = $pdo->prepare('SELECT GET_LOCK(?, 0)');
        $lock->execute([$name]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw new RuntimeException('Module schema operation is already running.');
        }
        try {
            $action();
        } finally {
            $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$name]);
        }
    }
}
