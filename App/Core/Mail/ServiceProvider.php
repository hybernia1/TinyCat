<?php
declare(strict_types=1);

namespace TinyCat\Core\Mail;

use TinyCat\Core\Identity\Integration;
use TinyCat\Core\Identity\Recovery;
use TinyCat\Core\Identity\Registration;
use TinyCat\Core\Modules\Contributions;
use TinyCat\Core\Modules\Module;
use TinyCat\Core\Modules\ProvidesContributions;
use TinyCat\Core\Runtime\InitializesModule;
use TinyCat\Core\Runtime\Startup;
use TinyCat\Http\Api;
use TinyCat\Support\Localization;

/** Account delivery is contributed by its owner; Accounts can run without Mail. */
final class ServiceProvider implements Module, ProvidesContributions, InitializesModule
{
    public static function contributions(): Contributions
    {
        return new Contributions(mailDelivery: true, settings: Settings::sections());
    }

    public static function initialize(): void
    {
        Integration::provide('tinycat.mail', ['register' => self::registerAccount(...), 'recovery' => self::recovery(...)]);
    }

    public static function register(Api $api): void
    {
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function registerAccount(array $input): array
    {
        $result = Registration::create($input, (bool) Startup::option('auth.registration.auto_approve', false), Localization::locale());
        Templates::email_template_send('welcome', (int) $result['user_id'], ['login_url' => self::absoluteUrl('/login')], variant: $result['approved'] ? null : 'waiting');
        return $result;
    }

    public static function recovery(string $email): void
    {
        Recovery::request($email, static function (int $id, string $token): void {
            Templates::email_template_send('password_reset', $id, ['reset_url' => self::absoluteUrl('/recovery?token=' . rawurlencode($token))]);
        });
    }

    private static function absoluteUrl(string $path): string
    {
        return rtrim((string) Startup::option('app.url', ''), '/') . $path;
    }
}
