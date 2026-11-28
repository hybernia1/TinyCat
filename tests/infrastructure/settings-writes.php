<?php
declare(strict_types=1);

require_once __DIR__ . '/../support/mysql.php';
require_once __DIR__ . '/../support/cache-isolation.php';
define('TINYCAT', true);
require_once __DIR__ . '/../../App/Core/Runtime/autoload.php';

$database = \tinycat_test_database();
\TinyCat\Database\Connection::set($database);
(new ReflectionProperty(\TinyCat\Core\Settings\Store::class, 'settings'))->setValue(null, []);
$database->exec(
    'CREATE TABLE settings (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        setting_key VARCHAR(120) NOT NULL,
        setting_group VARCHAR(60) NOT NULL,
        setting_value LONGTEXT NULL,
        setting_type VARCHAR(20) NOT NULL,
        autoload TINYINT(1) NOT NULL DEFAULT 1,
        PRIMARY KEY (id),
        UNIQUE KEY settings_key_unique (setting_key)
    ) ENGINE=InnoDB'
);
\TinyCat\Core\Settings\Store::setSetting('fixture.atomic', 'first');
$atomicId = \TinyCat\Database\Connection::find('settings', ['setting_key' => 'fixture.atomic'])['id'];
\TinyCat\Core\Settings\Store::setSetting('fixture.atomic', 'updated');
$atomic = \TinyCat\Database\Connection::find('settings', ['setting_key' => 'fixture.atomic']);
if ($atomic['id'] !== $atomicId || $atomic['setting_value'] !== 'updated'
    || \TinyCat\Database\Connection::count('settings', ['setting_key' => 'fixture.atomic']) !== 1
    || \TinyCat\Core\Settings\Store::setting('fixture.atomic') !== 'updated') {
    throw new RuntimeException('Atomic settings writes must preserve row identity and invalidate cached values.');
}
try {
    \TinyCat\Database\Connection::upsert('settings', ['setting_key' => 'fixture.atomic'], ['setting_group' => null]);
    throw new RuntimeException('Atomic upsert swallowed a non-unique constraint failure.');
} catch (PDOException $exception) {
    if (\TinyCat\Database\Connection::uniqueViolation($exception)) { throw $exception; }
}
echo "PASS atomic MySQL settings writes, cache invalidation and constraint failures\n";
