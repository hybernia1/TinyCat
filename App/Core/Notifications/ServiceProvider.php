<?php
declare(strict_types=1);
namespace TinyCat\Core\Notifications;
use TinyCat\Core\Modules\{ModuleSchema, SchemaMigration};
use TinyCat\Core\Notifications\Inbox;

final class ServiceProvider implements \TinyCat\Core\Modules\Module, \TinyCat\Core\Modules\ProvidesContributions, \TinyCat\Core\Modules\ProvidesSchemas
{


    public static function schemas(): array
    {
        return ['tinycat.notifications' => new ModuleSchema(3, ['notifications'], [
            'tinycat.notifications.initial' => '1a92e0f9e7975171e752591a612d03711c6eabfd32ea564ea4e3a3ba2f870ae6',
            'tinycat.notifications.subjects' => 'df237a2248be1df9b3a5ec812ac924a583eec20354f23a49406600405066c741',
            'tinycat.notifications.read-indexes' => 'e000f179916c8e19348717d45ac509d57cf89723c4201a7a876ea75b35fdb388',
        ], new SchemaMigration(3, 'tinycat.notifications.fresh-current', __DIR__ . '/migrations/fresh-current.php'), gateRoutes: false)];
    }

    public static function contributions(): \TinyCat\Core\Modules\Contributions
    {
        return new \TinyCat\Core\Modules\Contributions(notificationInbox: true, maintenance: [
            \TinyCat\Database\Retention::task('old_read_notifications', 'notifications', 'read_at IS NOT NULL AND read_at < ?', static fn (): array => [\TinyCat\Support\Dates::dateDb('-30 days')], 110),
        ]);
    }

    public static function register(\TinyCat\Http\Api $api): void
    {
        Api::register($api);
        \TinyCat\Http\Router::route('GET', '/notifications/open', static function (): void {
            $user = \TinyCat\Core\Identity\Access::requireAuth('/login');
            $item = \TinyCat\Database\Connection::find('notifications', ['id' => (int) \TinyCat\Http\Request::current()->query('id', 0), 'user_id' => (int) $user['id']]);
            \TinyCat\Http\Web::redirect($item === null ? '/notifications' : Inbox::targetUrl($item));
        });

        \TinyCat\Http\Router::route('GET', '/notifications', static function (): void {
            Pages::page();
        });
    }
}
