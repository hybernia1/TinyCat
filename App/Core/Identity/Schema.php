<?php
declare(strict_types=1);
namespace TinyCat\Core\Identity;

/** Current fresh-install schema. Published upgrade migrations remain immutable. */
final class Schema
{
    public static function install(\PDO $pdo): void
    {
        $install = require __DIR__ . '/migrations/fresh-current.php';
        $install($pdo);
    }

    public static function schema(): \TinyCat\Core\Modules\ModuleSchema
    {
        return new \TinyCat\Core\Modules\ModuleSchema(4, ['users', 'password_reset_tokens'], self::install(...), [
            new \TinyCat\Core\Modules\SchemaMigration(1, 'tinycat.accounts.initial', null, '5cb72aa5ac46c2fa23649f3778c6db11f4b84ce54821bfef1c9a4b4ca1358911'),
            new \TinyCat\Core\Modules\SchemaMigration(2, 'tinycat.accounts.avatar-version', null, 'bbb394d76860429a8974fefd2b30243e5ae87fbe4796fce0d2fcd5342f004e92'),
            new \TinyCat\Core\Modules\SchemaMigration(3, 'tinycat.accounts.read-indexes', null, 'e9e54321aa32defd7268e213e1603e6f7925b8b462e386a0ff5772738660f907'),
            new \TinyCat\Core\Modules\SchemaMigration(4, 'tinycat.accounts.initials-avatar', null, '8b0332a345270f7b1578dead18337927f09dc0de1552723729c5dabe5ca0ff12'),
        ], new \TinyCat\Core\Modules\SchemaMigration(4, 'tinycat.accounts.fresh-current', __DIR__ . '/migrations/fresh-current.php'), repairOnInstall: true, gateRoutes: false);
    }
}
