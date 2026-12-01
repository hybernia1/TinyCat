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
// Upgrade an actual v1 history and retain the original row identities and values.
$schema = \TinyCat\Core\Settings\ServiceProvider::schemas()['tinycat.settings'];
\TinyCat\Database\Migrations::prepare($database);
$initial = $schema->migrations[0];
\TinyCat\Database\Migrations::record($database, 'schema', 'tinycat.settings', $initial->id, 1, null, $initial->checksum);
foreach (['cron.token' => 'fixture-cron', 'security.captcha.secret_key' => 'fixture-captcha', 'email.smtp' => '{"password":"fixture-smtp"}'] as $key => $value) {
    \TinyCat\Database\Connection::insert('settings', ['setting_key' => $key, 'setting_value' => $value, 'setting_group' => 'fixture', 'setting_type' => 'string', 'autoload' => 1]);
}
$before = $database->query('SELECT id, setting_key, setting_value, setting_group, setting_type FROM settings ORDER BY id')->fetchAll();
$backup = \TinyCat\Tools\Workspace::directory('tests/tmp') . '/settings-snapshot-' . bin2hex(random_bytes(6));
mkdir($backup, 0700, true);
\TinyCat\Database\Snapshots::write($database, $backup);
\TinyCat\Database\ModuleSchemas::upgrade($database, ['tinycat.settings' => $schema]);
$after = $database->query('SELECT id, setting_key, setting_value, setting_group, setting_type FROM settings ORDER BY id')->fetchAll();
if ($before !== $after || (int) $database->query('SELECT COUNT(*) FROM settings WHERE autoload = 0')->fetchColumn() !== 3) { throw new RuntimeException('Settings upgrade must change only private autoload flags.'); }
\TinyCat\Database\Snapshots::restore($database, $backup);
if ((int) $database->query('SELECT COUNT(*) FROM settings WHERE autoload = 0')->fetchColumn() !== 0 || \TinyCat\Database\ModuleSchemas::state($database, 'tinycat.settings')['version'] !== 1) { throw new RuntimeException('Snapshot rollback must restore private flags and original migration history together.'); }
\TinyCat\Database\ModuleSchemas::upgrade($database, ['tinycat.settings' => $schema]);
\TinyCat\Support\Cache::put('core_autoload_settings', ['cron.token' => 'old-cache-secret'], 3600);
\TinyCat\Core\Settings\Store::reset();
if (array_intersect(['cron.token', 'security.captcha.secret_key', 'email.smtp'], array_keys(\TinyCat\Core\Settings\Store::setting())) !== []) { throw new RuntimeException('Settings v2 must not read the previous cache format or private database values into shared cache.'); }
$registries = \TinyCat\Core\Modules\Resources::registries();
$fields = [
    ['key' => 'fixture', 'type' => 'bool', 'label' => 'Public flag', 'default' => true],
    ['key' => 'fixture.credential', 'type' => 'password', 'label' => 'Credential', 'default' => 'fixture-private'],
    ['key' => 'fixture.options', 'type' => 'group', 'label' => 'Options', 'default' => ['name' => 'First', 'credential' => 'nested-private'], 'fields' => [
        ['key' => 'name', 'type' => 'text', 'label' => 'Name'], ['key' => 'credential', 'type' => 'password', 'label' => 'Credential'],
    ]],
    ['key' => 'fixture.flags', 'type' => 'flags', 'label' => 'Flags', 'default' => ['one' => true, 'two' => false], 'options' => ['one' => 'One', 'two' => 'Two']],
    ['key' => 'fixture.title', 'type' => 'text', 'label' => 'Title', 'default' => '  normalized  ', 'normalize' => static fn (string $value): array => [strtoupper($value), 'string']],
];
$evaluations = 0;
$section = new \TinyCat\Core\Modules\SettingsSection('fixture.settings', 'fixture', static function () use ($fields, &$evaluations): array { $evaluations++; return ['label' => 'Fixture', 'icon' => 'settings', 'fields' => $fields]; });
\TinyCat\Core\Modules\Resources::configureRegistries(new \TinyCat\Core\Modules\Registries(['fixture.settings' => new \TinyCat\Core\Modules\Contributions(settings: [$section], configOverrides: array_column($fields, 'key'))]));
try {
    \TinyCat\Database\Transactions::run(static function (): void { \TinyCat\Core\Settings\Sections::seed('en'); });
    $values = \TinyCat\Core\Settings\Store::setting();
    if (isset($values['fixture.credential']) || isset($values['fixture.options']) || ($values['fixture.title'] ?? null) !== 'NORMALIZED') { throw new RuntimeException('Seeding must share owner normalization and private storage rules.'); }
    if (\TinyCat\Core\Settings\Store::setting('fixture.credential') !== 'fixture-private') { throw new RuntimeException('An arbitrary private key remains individually readable.'); }
    foreach (\TinyCat\Core\Settings\Resource::items() as $item) {
        if (in_array($item['key'], ['fixture.credential', 'fixture.options'], true) && (!$item['sensitive'] || $item['value'] !== null)) { throw new RuntimeException('Sensitivity is structural, not inferred from a key name.'); }
    }
    $editor = json_encode(\TinyCat\Core\Settings\Resource::editor(), JSON_THROW_ON_ERROR);
    if (str_contains($editor, 'fixture-private') || str_contains($editor, 'nested-private')) { throw new RuntimeException('Editor values must recursively remove credentials.'); }
    $normalized = \TinyCat\Core\Settings\Sections::normalize($fields[2], ['name' => '  Next  ', 'credential' => ''], ['name' => 'First', 'credential' => 'retain']);
    if ($normalized !== [['name' => 'Next', 'credential' => 'retain'], 'json']) { throw new RuntimeException('Generic nested values must retain blank credentials.'); }
    $evaluations = 0; $lookup = \TinyCat\Core\Settings\Sections::lookup();
    if (!isset($lookup['fixture']['label'], $lookup['fixture']['views'])) { throw new RuntimeException('Section and field names may coincide without losing either presentation.'); }
    if ($evaluations !== 1) { throw new RuntimeException('Component presentation evaluates field owners once.'); }
} finally { \TinyCat\Core\Modules\Resources::configureRegistries($registries); }
$fresh = \tinycat_test_database();
\TinyCat\Database\ModuleSchemas::install($fresh, ['tinycat.settings' => $schema]);
if (!\TinyCat\Database\ModuleSchemas::ready($fresh, ['tinycat.settings' => $schema])) { throw new RuntimeException('Fresh v2 baseline must match upgraded schema readiness.'); }
echo "PASS atomic settings, private values, normalized defaults and v1 upgrade/fresh v2 schemas\n";
