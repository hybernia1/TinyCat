<?php
declare(strict_types=1);

namespace TinyCat\Core\Security;

use TinyCat\Core\Modules\Contributions;
use TinyCat\Core\Modules\Module;
use TinyCat\Core\Modules\{ModuleSchema, SchemaMigration};
use TinyCat\Core\Modules\ProvidesContributions;
use TinyCat\Core\Modules\ProvidesSchemas;
use TinyCat\Core\Runtime\InitializesModule;
use TinyCat\Core\Runtime\Startup;
use TinyCat\Database\Retention;
use TinyCat\Http\Api;
use TinyCat\Support\Dates;

final class ServiceProvider implements Module, ProvidesContributions, InitializesModule, ProvidesSchemas
{
    public static function schemas(): array
    {
        return ['tinycat.security' => new ModuleSchema(1, ['ip_action_limits'], [
            'tinycat.security.initial' => 'ee5604b9f92053870368f2792f8dbb1ff8759fc5082f19990b8dc8583468c5a8',
        ], new SchemaMigration(1, 'tinycat.security.fresh-v1', __DIR__ . '/migrations/fresh-v1.php'), gateRoutes: false)];
    }

    public static function initialize(): void
    {
        Captcha::configure(Startup::option(...));
    }

    public static function contributions(): Contributions
    {
        return new Contributions(settings: Settings::sections(), maintenance: [
            Retention::task('old_action_limits', 'ip_action_limits', 'bucket_start < ?', static fn (): array => [Dates::dateDb(time() - RateLimitPolicy::retentionSeconds())], 90),
        ]);
    }

    public static function register(Api $api): void
    {
        // Security provides technical services; domain challenge routes belong to their consumers.
    }
}
