<?php
declare(strict_types=1);

require_once __DIR__ . '/../../support/cache-isolation.php';
define('TINYCAT', true);
require_once __DIR__ . '/../../../App/Core/Runtime/autoload.php';

use TinyCat\Core\Mail\Smtp;
use TinyCat\Core\Runtime\{Configuration, Debug};
use TinyCat\Core\Settings\Store;
use TinyCat\Support\Config;

$logs = getenv('TINYCAT_CACHE_DIRECTORY') . '/smtp';
foreach (['invalid-mode', 'tls-refused', 'accepted', 'incomplete', 'rejected'] as $scenario) {
    $peer = proc_open([PHP_BINARY, __DIR__ . '/../../fixtures/mail/smtp-peer.php', $scenario], [1 => ['pipe', 'w'], 2 => STDERR], $pipes);
    if (!is_resource($peer)) { throw new RuntimeException('Cannot start test peer.'); }
    try {
        $port = (int) fgets($pipes[1]);
        if ($port < 1) { throw new RuntimeException('Test peer did not publish its port.'); }
        Config::configure(new Configuration([]));
        Debug::configure('log', $logs);
        (new ReflectionProperty(Store::class, 'settings'))->setValue(null, ['email.smtp' => [
            'host' => '127.0.0.1', 'port' => $port, 'from_address' => 'sender@example.test',
            'username' => 'fixture-user', 'password' => 'fixture-password',
            'encryption' => match ($scenario) { 'invalid-mode' => 'tlss', 'tls-refused' => 'tls', default => 'none' },
        ]]);
        $_SERVER['SERVER_NAME'] = 'localhost';
        $sent = Smtp::email_smtp_send('recipient@example.test', 'Fixture', implode("\n", array_fill(0, 1000, '.fixture body line')));
    } finally { fclose($pipes[1]); $exit = proc_close($peer); }
    if ($exit !== 0 || $sent !== ($scenario === 'accepted')) { throw new RuntimeException('Unexpected SMTP outcome: ' . $scenario); }
}
$log = (string) file_get_contents($logs . '/debug.log');
foreach (['unknown encryption mode', 'STARTTLS (454)', 'incomplete or invalid reply at message', 'message (550)'] as $expected) {
    if (!str_contains($log, $expected)) { throw new RuntimeException('Missing safe SMTP diagnostic: ' . $expected); }
}
foreach (['example.test', 'fixture-password', base64_encode('fixture-password'), 'fixture body line', 'private-server-text'] as $private) {
    if (str_contains($log, $private)) { throw new RuntimeException('SMTP diagnostic included private data.'); }
}
\TinyCat\Core\Modules\Resources::configureRegistries(new \TinyCat\Core\Modules\Registries([
    'fixture.mail' => new \TinyCat\Core\Modules\Contributions(mailDelivery: true),
]));
(new ReflectionProperty(Store::class, 'settings'))->setValue(null, ['email.templates' => ['welcome' => false]]);
// A disabled template must not even need a database connection.
Config::configure(new Configuration(['database' => ['driver' => 'unavailable']]));
Debug::configure('log', $logs);
$called = false;
$sent = \TinyCat\Core\Mail\Templates::email_template_send('welcome', 1, static function () use (&$called): array {
    $called = true;
    return [];
});
if ($sent || $called || file_get_contents($logs . '/debug.log') !== $log) { throw new RuntimeException('Disabled mail performed delivery work.'); }
echo "PASS SMTP dialogue, explicit encryption, delivery acceptance and redacted diagnostics\n";
