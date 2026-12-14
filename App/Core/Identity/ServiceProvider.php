<?php
declare(strict_types=1);

namespace TinyCat\Core\Identity;

use TinyCat\Core\Database\Statements;
use TinyCat\Core\Modules\Contributions;
use TinyCat\Core\Modules\DashboardStats;
use TinyCat\Core\Modules\EntryPage;
use TinyCat\Core\Modules\Loader;
use TinyCat\Core\Modules\MaintenanceTask;
use TinyCat\Core\Modules\Module;
use TinyCat\Core\Modules\{ModuleSchema, SchemaMigration};
use TinyCat\Core\Modules\NavigationItem;
use TinyCat\Core\Modules\ProvidesContributions;
use TinyCat\Core\Modules\ProvidesSchemas;
use TinyCat\Core\Modules\ProvidesSetup;
use TinyCat\Core\Modules\Resources;
use TinyCat\Core\Modules\TemporaryDirectory;
use TinyCat\Core\Runtime\Errors;
use TinyCat\Core\Runtime\Failure;
use TinyCat\Core\Runtime\InitializesModule;
use TinyCat\Core\Runtime\Startup;
use TinyCat\Core\Ui\Admin\Definitions;
use TinyCat\Database\Connection;
use TinyCat\Database\Retention;
use TinyCat\Http\Router;
use TinyCat\Support\Dates;
use TinyCat\Support\Localization;
use TinyCat\Support\Paths;

final class ServiceProvider implements Module, ProvidesContributions, ProvidesLifecycle, InitializesModule, ProvidesSchemas, ProvidesSetup
{
    /** @param array<string, mixed> $input
     * @return array<string, mixed> */
    public static function validateSetup(array $input): array
    {
        return Setup::input($input);
    }

    /** @param array<string, mixed> $input */
    public static function completeSetup(array $input): void
    {
        $data = Setup::input($input + ['password_confirm' => $input['password'] ?? '']);
        Setup::administrator($data['username'], $data['password'], $data['locale']);
    }

    public static function schemas(): array
    {
        return ['tinycat.accounts' => new ModuleSchema(4, ['users', 'password_reset_tokens'], [
            'tinycat.accounts.initial' => '5cb72aa5ac46c2fa23649f3778c6db11f4b84ce54821bfef1c9a4b4ca1358911',
            'tinycat.accounts.avatar-version' => 'bbb394d76860429a8974fefd2b30243e5ae87fbe4796fce0d2fcd5342f004e92',
            'tinycat.accounts.read-indexes' => 'e9e54321aa32defd7268e213e1603e6f7925b8b462e386a0ff5772738660f907',
            'tinycat.accounts.initials-avatar' => '8b0332a345270f7b1578dead18337927f09dc0de1552723729c5dabe5ca0ff12',
        ], new SchemaMigration(4, 'tinycat.accounts.fresh-current', __DIR__ . '/migrations/fresh-current.php'), gateRoutes: false)];
    }

    public static function initialize(): void
    {
        Integration::configure([]);
        Participants::configure(Loader::fromCatalog(Resources::catalog()));
        Startup::$identity = static fn (): ?array => Authentication::auth();
        Startup::$readiness[] = static fn (): bool => self::ready();
    }

    public static function accountLifecycle(): Participant
    {
        return new Participant(prepareDelete: static fn (array $user): Deletion => new Deletion(
            afterCommit: static function () use ($user): void { Avatar::delete((int) $user['id'], $user['avatar_version'] ?? null); },
        ));
    }

    public static function contributions(): Contributions
    {
        return new Contributions(statistics: [new DashboardStats('identity.accounts', static fn (): string => Localization::t('admin.stats.users'), Administration::dashboardWidget(...), fields: Administration::statisticsFields(...))], homepages: [new EntryPage('tinycat.accounts.login', '/login', static function (): void { Pages::homepage(); }, PHP_INT_MAX, static fn (): string => Localization::t('auth.login_title'), 'login', navigation: false)], settings: Settings::sections(), temporaryDirectories: [
            new TemporaryDirectory('avatars', static fn (): string => Paths::basePath('uploads/avatars'), 10),
        ], navigation: [new NavigationItem('tinycat.users.admin', static fn (): array => Definitions::navigation('core.users'), 20)], maintenance: [
            new MaintenanceTask('orphan_avatar_files', static fn (int $batch): array => Avatar::cleanupOrphans($batch), 50),
            Retention::task('old_password_reset_tokens', 'password_reset_tokens', 'used_at IS NOT NULL OR expires_at < ?', static fn (): array => [Dates::dateDb()], 100),
        ]);
    }

    public static function register(\TinyCat\Http\Api $api): void
    {
        Api::register($api);
        Router::route(['GET', 'HEAD'], '/avatar/initials/v3/{initials:.+[.]svg}', static function (string $initials): void { AvatarHttp::initialsText(substr($initials, 0, -4)); });

        Router::route('GET', '/avatar/{username:' . Usernames::pattern() . '}', static function (string $username): void {
            AvatarHttp::respond($username, static function (): void { Errors::respond(404); });
        });

        Router::route('GET', Definitions::route('core.users'), static function (): void { Pages::administration(); });
        foreach ([
            ['GET', '/account', static function (): void { Pages::account(); }],
            ['GET', '/login', static function (): void { Pages::login(); }],
            ['GET', '/logout', static function (): void { Pages::logout(); }],
            ['GET', '/register', static function (): void { Pages::register(); }],
            ['GET', '/recovery', static function (): void { Pages::recovery(); }],
        ] as [$methods, $path, $handler]) {
            Router::route($methods, $path, $handler);
        }
    }

    public static function ready(): bool
    {
        try {
            return (int) Connection::value(
                sprintf(
                    'SELECT 1 FROM %s WHERE %s IS NOT NULL AND %s <> ? LIMIT 1',
                    Statements::quote('users'),
                    Statements::quote('password'),
                    Statements::quote('password')
                ),
                ['']
            ) > 0;
        } catch (\Throwable $failure) {
            Failure::report($failure);
            return false;
        }
    }
}
