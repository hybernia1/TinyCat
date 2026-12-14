<?php
declare(strict_types=1);

require_once __DIR__ . '/../../support/mysql.php';
require_once __DIR__ . '/../../support/cache-isolation.php';
define('TINYCAT', true);
$root = dirname(__DIR__, 3);
require $root . '/App/Core/Runtime/autoload.php';

use TinyCat\Core\Mail\{ServiceProvider, Templates};
use TinyCat\Core\Modules\{Contributions, Loader, Registries, Resources};
use TinyCat\Core\Runtime\Startup;
use TinyCat\Core\Settings\Store;
use TinyCat\Database\{Connection, ModuleSchemas};
use TinyCat\Social\Posts\{NotificationEvents, NotificationHistory, NotificationPresentation};
use TinyCat\Support\Localization;

// Capture the final message at the transport boundary; never connect to SMTP.
final class CapturedMail
{
    public static array $messages = [];
    public static function email_smtp_send(string $to, string $subject, string $body): bool
    {
        if (Localization::parameters($subject) !== [] || Localization::parameters($body) !== []) {
            throw new RuntimeException('An email contains an unresolved template parameter.');
        }
        self::$messages[] = [$subject, $body];
        return true;
    }
}
class_alias(CapturedMail::class, TinyCat\Core\Mail\Smtp::class);
Resources::configure(Loader::fromSelection($root, ['tinycat.social' => 'App/Modules/Social/module.json'])->catalog);
Resources::configureRegistries(new Registries(['fixture' => new Contributions(mailDelivery: true, notificationInbox: true, notificationTypes: NotificationPresentation::types())]));
$db = tinycat_test_database();
Connection::set($db);
ModuleSchemas::synchronize($db, TinyCat\Core\Identity\ServiceProvider::schemas() + TinyCat\Core\Notifications\ServiceProvider::schemas());
$db->exec('CREATE TABLE social_reports (reporter_id INT, content_id INT, status VARCHAR(16))');
$settings = new ReflectionProperty(Store::class, 'settings');
$settings->setValue(null, []);
$approve = false;
Startup::$options = static function (string $key, mixed $default) use (&$approve): mixed {
    return match ($key) { 'app.url' => 'https://example.test', 'site.name' => 'Example', 'auth.registration.auto_approve' => $approve, default => $default };
};
Localization::locale('en');
$assert = static function (bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$one = static function () use ($assert): array {
    $assert(count(CapturedMail::$messages) === 1, 'Expected exactly one message.');
    return array_pop(CapturedMail::$messages);
};
$register = static fn (string $name): array => ServiceProvider::registerAccount(['username' => $name, 'email' => $name . '@example.test', 'password' => 'Valid-Fixture-Password-42']);
$waiting = $register('Waiting');
[$subject, $body] = $one();
$assert(!$waiting['approved'] && str_contains($subject, 'awaiting approval') && str_contains($body, 'Waiting') && !str_contains($body, '/login'), 'Waiting registration must explain approval instead of offering sign-in.');
$approve = true;
$active = $register('Active');
[$subject, $body] = $one();
$assert($active['approved'] && str_contains($subject, 'Example') && str_contains($body, 'https://example.test/login'), 'Approved registration offers the sign-in link.');
$settings->setValue(null, ['email.templates' => ['welcome' => false]]);
foreach ([false, true] as $approve) { $register($approve ? 'DisabledActive' : 'DisabledWaiting'); }
$assert(CapturedMail::$messages === [] && !in_array('waiting', Templates::email_template_keys(), true), 'One welcome switch controls both variants.');
$settings->setValue(null, []);
ServiceProvider::recovery('active@example.test');
[$subject, $body] = $one();
$assert(str_contains($subject, 'password') && preg_match('~https://example\.test/recovery\?token=[a-f0-9]{64}\b~', $body) === 1, 'Password recovery includes the actual token URL regardless of notification preferences.');
$id = $active['user_id']; $actor = ['id' => $waiting['user_id']];
Connection::update('users', ['email_notifications' => 0], ['id' => $id]);
$called = false;
Templates::email_template_send('notification_follow', $id, static function () use (&$called): array { $called = true; return []; });
$assert(!$called && CapturedMail::$messages === [], 'Registered notification templates require consent before preparing mail data.');
Connection::update('users', ['email_notifications' => 1], ['id' => $id]);
NotificationEvents::notifyFollowedUser($id, $actor);
[$subject, $body] = $one();
$assert(str_contains($subject, 'Waiting') && str_contains($body, 'https://example.test/author/' . $actor['id']), 'Follow mail links to the actor.');
$db->exec('INSERT INTO social_reports VALUES (' . (int) $id . ", 42, 'open')");
foreach (['report_resolved' => false, 'report_dismissed' => true] as $type => $keep) {
    NotificationHistory::notifyReporters(42, $type, $actor, 'open', $keep);
    [$subject, $body] = $one();
    $assert($subject !== '' && !str_contains($body, '/status/0') && str_contains($body, 'https://example.test/status/42') === $keep, 'Moderation mail only links to retained content.');
}
foreach (array_keys(\TinyCat\Support\Languages::language_packages()) as $locale) {
    Connection::update('users', ['locale' => $locale], ['id' => $id]);
    Templates::email_template_send('welcome', $id, variant: 'waiting');
    [$subject, $body] = $one();
    $assert(str_contains($subject, 'Example') && str_contains($body, 'Active') && !str_contains($body, '/login'), 'Invalid waiting message for ' . $locale);
    Templates::email_template_send('notification_report_resolved', $id);
    [, $body] = $one();
    $assert(!str_contains($body, '/status/'), 'Removed content must not have a target in ' . $locale);
}
echo "PASS localized account and notification messages, links and delivery preferences without SMTP\n";
