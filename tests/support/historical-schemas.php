<?php
declare(strict_types=1);

use TinyCat\Core\Modules\{ModuleSchema, SchemaMigration};
use TinyCat\Database\ModuleSchemas;

/** Reconstruct published deltas only for historical regression fixtures.
 * Current runtime must reject these old schemas until their checkpoint completes. */
function tinycat_test_historical_schema(ModuleSchema $schema, string $archive): ModuleSchema
{
    $sources = [
        'tinycat.accounts.avatar-version' => 'App/Core/Identity/migrations/avatar-version.php',
        'tinycat.accounts.read-indexes' => 'App/Core/Identity/migrations/read-indexes.php',
        'tinycat.accounts.initials-avatar' => 'App/Core/Identity/migrations/initials-avatar.php',
        'tinycat.notifications.read-indexes' => 'App/Core/Notifications/migrations/read-indexes.php',
        'tinycat.moderation.social-reports' => 'App/Modules/Social/migrations/moderation/002_social_reports.php',
        'tinycat.publishing.posts-only' => 'App/Modules/Social/migrations/publishing/005_posts_only.php',
        'tinycat.core.assets.build' => 'App/Core/Tasks/migrations/asset-build.php',
    ];
    $migrations = [];
    foreach ($schema->migrations as $migration) {
        $file = isset($sources[$migration->id]) ? $archive . '/' . $sources[$migration->id] : null;
        if ($file !== null && !hash_equals(ModuleSchemas::migrationChecksum($migration), ModuleSchemas::checksum($file))) { throw new RuntimeException('Historical fixture checksum mismatch.'); }
        $migrations[] = $file === null ? $migration : new SchemaMigration($migration->version, $migration->id, $file, ModuleSchemas::migrationChecksum($migration));
    }
    return new ModuleSchema($schema->version, $schema->tables, $schema->install, $migrations, $schema->baseline, $schema->repairOnInstall, $schema->gateRoutes);
}
