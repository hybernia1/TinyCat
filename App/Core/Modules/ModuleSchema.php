<?php
declare(strict_types=1);

namespace TinyCat\Core\Modules;

final readonly class ModuleSchema
{
    /** @var list<SchemaMigration> */
    public array $migrations;
    /** Oldest installed schema accepted after executable history has been retired. */
    public int $minimumVersion;

    /** @param list<string> $tables
     * @param array<int|string, SchemaMigration|string> $migrations Executable steps or archived IDs and checksums.
     * @param bool $gateRoutes Require this stream to be ready before module JSON handlers run. */
    public function __construct(public int $version, public array $tables, array $migrations = [], public ?SchemaMigration $baseline = null, public bool $gateRoutes = true)
    {
        if ($version < 1 || $tables === [] || count($tables) !== count(array_unique($tables))) {
            throw new \InvalidArgumentException('Invalid module schema version or tables.');
        }
        foreach ($tables as $table) {
            if (preg_match('/^[a-z][a-z0-9_]*$/D', $table) !== 1 || in_array($table, ['migrations', 'schema_migrations', 'module_installations', 'module_migrations'], true)) {
                throw new \InvalidArgumentException('Invalid or reserved module table: ' . $table);
            }
        }
        $history = [];
        foreach ($migrations as $id => $migration) {
            $history[] = is_string($migration) ? new SchemaMigration(count($history) + 1, (string) $id, null, $migration) : $migration;
        }
        $migrations = $this->migrations = $history;
        $minimum = 0;
        $executable = false;
        $ids = [];
        foreach ($migrations as $index => $migration) {
            if ($migration->version !== $index + 1 || preg_match('/^[a-z][a-z0-9_.-]+$/D', $migration->id) !== 1) {
                throw new \InvalidArgumentException('Module migrations must have stable IDs and contiguous versions.');
            }
            if (isset($ids[$migration->id])) {
                throw new \InvalidArgumentException('Module migration IDs must be unique.');
            }
            $ids[$migration->id] = true;
            if ($migration->file === null) {
                if ($executable) {
                    throw new \InvalidArgumentException('Archived migrations must form a contiguous historical prefix.');
                }
                $minimum = $migration->version;
            } else {
                $executable = true;
            }
        }
        if (count($migrations) !== $version) {
            throw new \InvalidArgumentException('Module migration history must reach the current schema version.');
        }
        if ($baseline !== null && $baseline->version !== $version) {
            throw new \InvalidArgumentException('Fresh schema must match the current schema version.');
        }
        if (($baseline !== null && $baseline->file === null) || ($minimum > 0 && $baseline === null)) {
            throw new \InvalidArgumentException('Archived history requires an executable fresh baseline.');
        }
        $this->minimumVersion = $minimum;
    }
}
