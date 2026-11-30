<?php
declare(strict_types=1);
namespace TinyCat\Core\Security;
use TinyCat\Core\Modules\{ModuleSchema, SchemaMigration};

final class ServiceProvider implements \TinyCat\Core\Modules\Module, \TinyCat\Core\Modules\ProvidesContributions, \TinyCat\Core\Runtime\InitializesModule, \TinyCat\Core\Modules\ProvidesSchemas
{
    public static function schemas(): array
    {
        return ['tinycat.security' => new ModuleSchema(1, ['ip_action_limits'], [
            'tinycat.security.initial' => 'ee5604b9f92053870368f2792f8dbb1ff8759fc5082f19990b8dc8583468c5a8',
        ], new SchemaMigration(1, 'tinycat.security.fresh-v1', __DIR__ . '/migrations/fresh-v1.php'), gateRoutes: false)];
    }

    public static function initialize(): void
    {
        Captcha::configure(\TinyCat\Core\Runtime\Startup::option(...));
    }

    public static function contributions(): \TinyCat\Core\Modules\Contributions
    {
        return new \TinyCat\Core\Modules\Contributions(settings: Settings::sections(), maintenance: [
            \TinyCat\Database\Retention::task('old_action_limits', 'ip_action_limits', 'bucket_start < ?', static fn (): array => [\TinyCat\Support\Dates::dateDb(time() - RateLimitPolicy::retentionSeconds())], 90),
        ]);
    }

    public static function register(\TinyCat\Http\Api $api): void
    {
        // Security provides technical services; domain challenge routes belong to their consumers.
    }
}
