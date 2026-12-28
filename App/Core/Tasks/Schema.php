<?php
declare(strict_types=1);

namespace TinyCat\Core\Tasks;

use TinyCat\Core\Modules\{ModuleSchema, SchemaMigration};
use TinyCat\Core\Modules\ProvidesSchemas;
use TinyCat\Support\Paths;

/** Current execution storage and immutable signed migration history. */
final class Schema implements ProvidesSchemas
{
    public const OWNER = 'tinycat.support';

    /** Provider entry prepared by the bridge; registration switches in its successor. */
    public static function schemas(): array
    {
        return [self::OWNER => self::schema()];
    }

    public static function schema(?string $root = null): ModuleSchema
    {
        $directory = ($root ?? Paths::basePath()) . '/App/Core/Tasks/migrations';
        $fresh = $directory . '/fresh-v7.php';
        return new ModuleSchema(7, ['scheduler_runs'], [
            'tinycat.core.tasks.history' => '87d1d10675413587d26c514e05772b16e376135ead8f92ddfb5a0f73b0527515',
            'tinycat.core.migrations.unified' => '61b3fb71f28932e1b2b0f57ed1fb344cfa470ac5a28eac7953645a509bc96eb5',
            'tinycat.core.migrations.writer' => 'e4db653a2dff095fa582eb9dda272cff69ebc1471b05e88d68b529b834b945ac',
            'tinycat.core.migrations.release-labels' => '8df162c548d0e987cdef30599f1955f540e06a6c8efa8877af791cad8a19fb34',
            'tinycat.core.migrations.current' => 'ac800007cafe715be43a284739fd6f70c94d7a5020c3fb5c662361e07943e715',
            'tinycat.core.assets.build' => '1111ce3ac91f13262c572bbbb1cea259695cb29cc7667955036a380c54710fef',
            new SchemaMigration(7, 'tinycat.core.tasks.run-counters', $directory . '/run-counters.php'),
        ], new SchemaMigration(7, 'tinycat.core.tasks.fresh-v7', $fresh));
    }
}
