<?php
declare(strict_types=1);

require_once __DIR__ . '/../support/workspace.php';
require_once __DIR__ . '/../../tests/support/release-rescue.php';

// Exercises a signed update from the published supported baseline and exact rollback.

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This tool is available only from the command line.\n");
    exit(1);
}

$root = dirname(__DIR__, 2);
require_once $root . '/App/Core/Support/Version.php';
$version = \TinyCat\Support\Version::CURRENT;
$baselineVersion = \TinyCat\Support\Version::MINIMUM_UPDATE;
$options = getopt('', ['artifact::', 'product:', 'key::', 'baseline-version::', 'baseline-ref::', 'direct-web', 'cached-autoload', 'snapshot::', 'platform-baseline', 'asset-worker-no-ctype', 'baseline-module:', 'module-update:', 'baseline-module-active', 'reject-artifact:']);
$product = (string) ($options['product'] ?? 'tinycat.social');
if (!in_array($product, ['tinycat.core', 'tinycat.social'], true)) { throw new InvalidArgumentException('Use --product=tinycat.core or tinycat.social.'); }
$coreOnly = $product === 'tinycat.core';
$baselineModule = isset($options['baseline-module']) ? realpath((string) $options['baseline-module']) : null;
$moduleUpdate = isset($options['module-update']) ? realpath((string) $options['module-update']) : null;
$baselineModuleActive = array_key_exists('baseline-module-active', $options);
if (($baselineModule !== null || $moduleUpdate !== null || $baselineModuleActive) && (!$coreOnly || !$baselineModule || !is_file($baselineModule) || ($moduleUpdate !== null && (!$moduleUpdate || !is_file($moduleUpdate))))) { throw new InvalidArgumentException('Use --baseline-module ZIP with tinycat.core; optionally add --module-update ZIP and --baseline-module-active.'); }

$cachedAutoload = array_key_exists('cached-autoload', $options);
$directWeb = array_key_exists('direct-web', $options);
$baselineVersion = (string) ($options['baseline-version'] ?? $baselineVersion);
$baselineRef = (string) ($options['baseline-ref'] ?? ('v' . $baselineVersion));
if (isset($options['baseline-ref']) && preg_match('/^[a-f0-9]{40}$/D', $baselineRef) !== 1) { throw new InvalidArgumentException('A candidate baseline ref must be a full commit hash.'); }
if (preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/D', $baselineVersion) !== 1) { throw new InvalidArgumentException('Use a completed supported release older than the candidate.'); }
$artifactRoot = trim((string) ($options['artifact'] ?? ($root . '/dist/release-' . $version)));
$configPath = $root . '/config.php';
$temporaryRoot = \TinyCat\Tools\Workspace::directory('tests/tmp') . '/release-update-' . bin2hex(random_bytes(6));
$installRoot = $temporaryRoot . '/install';
$baselineArchive = $temporaryRoot . '/tinycat-' . $baselineVersion . '.zip';
$databaseName = 'tinycat_release_update_' . bin2hex(random_bytes(6));
$server = null;
$database = null;
$created = false;
$failures = [];
$checks = 0;
$assert = static function (bool $condition, string $message) use (&$failures, &$checks): void {
    $checks++;

    if (!$condition) {
        $failures[] = $message;
    }
};
$removeTree = static function (string $path) use (&$removeTree, $temporaryRoot): void {
    $temporary = realpath($temporaryRoot);
    $resolved = realpath($path);

    if (!is_string($temporary) || !is_string($resolved) || ($resolved !== $temporary && !str_starts_with($resolved, $temporary . DIRECTORY_SEPARATOR))) {
        return;
    }

    foreach (scandir($resolved) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }

        $child = $resolved . DIRECTORY_SEPARATOR . $entry;
        is_dir($child) && !is_link($child) ? $removeTree($child) : unlink($child);
    }

    rmdir($resolved);
};
$extractZip = static function (string $archive, string $target): void {
    if (!is_dir($target) && !mkdir($target, 0775, true) && !is_dir($target)) {
        throw new RuntimeException('Unable to create release update extraction directory.');
    }

    $zip = new PharData($archive);
    $zip->extractTo($target, null, true);
    unset($zip);
};
$run = static function (string $script) use ($temporaryRoot, $cachedAutoload): array {
    $runner = $temporaryRoot . '/runner-' . bin2hex(random_bytes(4)) . '.php';
    file_put_contents($runner, "<?php\ndeclare(strict_types=1);\n" . $script, LOCK_EX);
    $output = [];

    try {
        $opcache = $cachedAutoload ? ' -d opcache.enable_cli=1 -d opcache.file_update_protection=0 -d opcache.validate_timestamps=0' : '';
        exec(escapeshellarg(PHP_BINARY) . $opcache . ' -d display_errors=1 -d error_reporting=-1 ' . escapeshellarg($runner) . ' 2>&1', $output, $exitCode);
        return [$exitCode, $output];
    } finally {
        if (is_file($runner)) {
            unlink($runner);
        }
    }
};
$inventory = static function (string $base): array {
    $roots = ['App', 'Extensions', 'Public', 'assets', 'docs', 'lang', 'migrations'];
    $rootFiles = ['index.php', 'scheduled-tasks.php', '.htaccess', 'LICENSE', 'README.md'];
    $files = [];

    foreach ($rootFiles as $relative) {
        $path = $base . '/' . $relative;

        if (is_file($path)) {
            $files[$relative] = hash_file('sha256', $path);
        }
    }

    foreach ($roots as $rootName) {
        $directory = $base . '/' . $rootName;

        if (!is_dir($directory)) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $entry) {
            if ($entry->isFile()) {
                $relative = str_replace('\\', '/', substr($entry->getPathname(), strlen($base) + 1));
                $files[$relative] = hash_file('sha256', $entry->getPathname());
            }
        }
    }

    ksort($files, SORT_STRING);
    return $files;
};
$databaseFingerprint = static function (PDO $pdo, bool $socialTransition = false): array {
    // Compare the common projection only across the two 12.3 Social deltas.
    // Rollback fingerprints below always include every row and column.
    $added = [
        'bot_sources' => ['consecutive_errors'],
        'bot_source_runs' => ['source_name', 'imported_count', 'skipped_count', 'duration_ms', 'error_stage'],
    ];
    $names = ['content' => 'social_posts', 'content_comments' => 'social_comments', 'content_likes' => 'social_post_likes', 'comment_likes' => 'social_comment_likes', 'terms' => 'social_terms', 'content_tags' => 'social_post_tags', 'content_links' => 'social_post_links'];
    $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
    sort($tables);
    $counts = [];
    $samples = [];
    foreach ($tables as $table) {
        $quoted = '`' . str_replace('`', '``', $table) . '`';
        if ($socialTransition && $table === 'social_post_redirects') { continue; }
        $rows = [];
        foreach ($pdo->query('SELECT * FROM ' . $quoted)->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ($socialTransition) {
                if ($table === 'migrations' && $row['kind'] === 'schema'
                    && in_array($row['migration'], ['tinycat.publishing.remove-redirects', 'tinycat.bots.run-details'], true)) {
                    continue;
                }
                $row = array_diff_key($row, array_flip($added[$table] ?? []));
            }
            $rows[] = json_encode($row, JSON_THROW_ON_ERROR);
        }
        $counts[array_search($table, $names, true) ?: $table] = count($rows);
        sort($rows);
        $samples[$table] = $rows;
    }

    $schema = $pdo->query(
        'SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
         ORDER BY TABLE_NAME, ORDINAL_POSITION'
    )->fetchAll(PDO::FETCH_ASSOC);

    if ($socialTransition) {
        $schema = array_values(array_filter($schema, static function (array $column) use ($added): bool {
            $table = $column['TABLE_NAME'];
            $name = $column['COLUMN_NAME'];
            return $table !== 'social_post_redirects' && !in_array($name, $added[$table] ?? [], true)
                && !($table === 'bot_source_runs' && in_array($name, ['source_id', 'scheduler_run_id'], true));
        }));
    }
    return [
        'counts' => $counts,
        'content_sha256' => hash('sha256', json_encode($samples, JSON_THROW_ON_ERROR)),
        'schema_sha256' => hash('sha256', json_encode($schema, JSON_THROW_ON_ERROR)),
    ];
};

try {
    if (!is_file($configPath)) {
        throw new RuntimeException('Local MySQL configuration is required for the product update rehearsal.');
    }

    $baseConfig = require $configPath;
    $databaseConfig = is_array($baseConfig['database'] ?? null) ? $baseConfig['database'] : [];
    $host = trim((string) ($databaseConfig['host'] ?? ''));
    $port = (int) ($databaseConfig['port'] ?? 3306);
    $charset = trim((string) ($databaseConfig['charset'] ?? 'utf8mb4'));

    if ($host === '' || !array_key_exists('user', $databaseConfig) || preg_match('/^[A-Za-z0-9_]+$/', $charset) !== 1) {
        throw new RuntimeException('Local MySQL configuration is incomplete.');
    }
    if (preg_match('/^tinycat_release_update_[a-f0-9]{12}$/', $databaseName) !== 1) {
        throw new RuntimeException('Unsafe rehearsal database name.');
    }
    if (!is_dir($artifactRoot)) {
        throw new RuntimeException('Release artifact directory is missing.');
    }

    $stem = $coreOnly ? 'tinycat.core' : 'tinycat';
    $manifestPath = $artifactRoot . '/' . $stem . '-update.json';
    $signaturePath = $artifactRoot . '/' . $stem . '-update.sig';
    $manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
    if (($manifest['distribution']['product'] ?? null) !== $product) { throw new RuntimeException('Signed rehearsal product does not match the selected channel.'); }
    $version = (string) $manifest['version'];
    if (version_compare($baselineVersion, (string) $manifest['minimum_version'], '<')) { throw new InvalidArgumentException('The baseline is older than the artifact minimum update version.'); }
    if (version_compare($baselineVersion, $version, '>=')) { throw new InvalidArgumentException('The published baseline must be older than the signed artifact.'); }
    $retiredContracts = array_values(array_intersect([
        'App/Core/Modules/ProvidesInstallation.php',
        'App/Core/Modules/FeatureGroup.php',
        'App/Core/Modules/FeatureSelection.php',
        'App/Core/Modules/ProvidesSchema.php',
        'App/Core/Modules/ProvidesManagedSchema.php',
        'App/Core/Modules/ProvidesManagedSchemas.php',
        'App/Core/Modules/StorageModule.php',
        'App/Core/Text/Policies.php',
        'App/Core/Text/TextPolicy.php',
        'App/Core/Feeds/FeedEntry.php',
        'App/Core/Feeds/FeedPipeline.php',
        'App/Core/Feeds/FeedSourceStore.php',
        'App/Core/Feeds/FeedTarget.php',
        'App/Core/Feeds/Rss.php',
        'App/Core/Feeds/SourceUrl.php',
        'App/Core/Feeds/WordPressFeed.php',
        'App/Core/Files/RemoteImageCache.php',
        'App/Core/Links/Outbound.php',
        'App/Core/Links/Presentation.php',
        'App/Core/Links/Providers.php',
        'App/Core/Support/AdminViews.php',
        'App/Core/Support/AdminSorting.php',
        'App/Core/Support/Pagination.php',
        'App/Core/Support/View.php',
        'App/Core/Support/Components.php',
        'App/Core/Support/Html.php',
        'App/Core/Support/Markup.php',
        'App/Core/Support/Text.php',
        'App/Core/Support/LocalUrls.php',
        'App/Core/Support/Format.php',
        'App/Core/Support/Module.php',
        'App/Core/Support/DeploymentIdentity.php',
        'App/Core/Support/BuildCleanup.php',
        'App/Core/Support/RuntimeAssetCleanup.php',
        'App/Core/Text/Hashtags.php',
        'App/Core/Text/PostText.php',
        'App/Core/Text/Revisions.php',
        'App/Core/Text/Segments.php',
        'App/Core/Identity/Locale.php',
        'App/Core/Identity/Readiness.php',
        'App/Core/Identity/GeneratedAvatar.php',
        'App/Core/Identity/avatar-options.json',
    ], $manifest['delete']));
    $packagePath = $artifactRoot . '/' . basename((string) ($manifest['package'] ?? ''));
    $keyEncoded = trim((string) file_get_contents((string) ($options['key'] ?? (\TinyCat\Tools\Workspace::directory('keys') . '/update-signing.key'))));
    $secretKey = base64_decode($keyEncoded, true);

    if (!is_string($secretKey) || strlen($secretKey) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
        throw new RuntimeException('Local release signing key is unavailable.');
    }

    $publicKey = base64_encode(sodium_crypto_sign_publickey_from_secretkey($secretKey));
    sodium_memzero($secretKey);
    $server = new PDO(
        "mysql:host={$host};port={$port};charset={$charset}",
        (string) $databaseConfig['user'],
        (string) ($databaseConfig['password'] ?? ''),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
    );
    $server->exec("CREATE DATABASE `{$databaseName}` CHARACTER SET {$charset} COLLATE utf8mb4_unicode_ci");
    $created = true;
    $database = new PDO(
        "mysql:host={$host};port={$port};dbname={$databaseName};charset={$charset}",
        (string) $databaseConfig['user'],
        (string) ($databaseConfig['password'] ?? ''),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
    );

    if (!mkdir($temporaryRoot, 0775, true) && !is_dir($temporaryRoot)) {
        throw new RuntimeException('Unable to create product rehearsal directory.');
    }

    exec('git -C ' . escapeshellarg($root) . ' archive --format=zip --output=' . escapeshellarg($baselineArchive) . ' ' . escapeshellarg($baselineRef), $archiveOutput, $archiveExit);
    if ($archiveExit !== 0) { throw new RuntimeException('Cannot extract the published supported baseline.'); }
    $extractZip($baselineArchive, $installRoot);
    if (!$coreOnly && is_file($installRoot . '/tools/modules/prepare.php')) {
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($installRoot . '/tools/modules/prepare.php') . ' 2>&1', $prepareOutput, $prepareExit);
        if ($prepareExit !== 0) {
            throw new RuntimeException('Cannot prepare baseline module sources: ' . implode(' ', $prepareOutput));
        }
    }
    if ($coreOnly && is_dir($installRoot . '/App/Modules')) { $removeTree($installRoot . '/App/Modules'); }
    $retiredContracts = array_values(array_filter($retiredContracts, static fn (string $relative): bool => is_file($installRoot . '/' . $relative)));
    $installConfig = $baseConfig;
    $installConfig['database'] = [...$databaseConfig, 'name' => $databaseName];
    $installConfig['app'] = [...(array) ($baseConfig['app'] ?? []), 'url' => 'http://localhost', 'debug' => 'on'];
    $installConfig['install'] = ['complete' => true, 'locale' => 'en'];
    $installConfig['cache'] = [...(array) ($baseConfig['cache'] ?? []), 'driver' => 'filesystem', 'directory' => $installRoot . '/storage/cache'];
    $installConfig['updates'] = [...(array) ($baseConfig['updates'] ?? []), 'public_key' => $publicKey];
    file_put_contents($installRoot . '/config.php', "<?php\ndeclare(strict_types=1);\n\nreturn " . var_export($installConfig, true) . ";\n", LOCK_EX);

    foreach (['storage', 'uploads/avatars'] as $directory) {
        $path = $installRoot . '/' . $directory;

        if (!is_dir($path)) {
            mkdir($path, 0775, true);
        }
    }

    file_put_contents($installRoot . '/storage/release-sentinel.txt', 'storage-' . $baselineVersion, LOCK_EX);
    file_put_contents($installRoot . '/uploads/avatars/release-sentinel.txt', 'uploads-' . $baselineVersion, LOCK_EX);
    $installRunner = <<<'PHP'
define('TINYCAT', true);
try {
require_once __ROOT__ . '/App/Core/Runtime/autoload.php';
if (class_exists(TinyCat\Core\Modules\Distribution::class)) {
    $sourceSelection = is_file(__ROOT__ . '/App/available-modules.php') ? require __ROOT__ . '/App/available-modules.php' : TinyCat\Core\Modules\SourceModules::selection(__ROOT__);
    if (__CORE_ONLY__) { $sourceSelection = []; }
    $available = TinyCat\Core\Modules\Distribution::describe(__ROOT__, __PRODUCT__, $sourceSelection);
    file_put_contents(__ROOT__ . '/storage/baseline-schemas.json', json_encode($available['schemas'], JSON_THROW_ON_ERROR));
    $plan = TinyCat\Core\Modules\Distribution::describe(__ROOT__, __PRODUCT__, (__CORE_ONLY__ || __PLATFORM_BASELINE__) ? $sourceSelection : require __ROOT__ . '/App/modules.php');
    file_put_contents(__ROOT__ . '/App/distribution.json', json_encode($plan, JSON_THROW_ON_ERROR));
    // A Git archive excludes generated outputs; prepare the baseline exactly
    // as its release builder does before booting the installed application.
    TinyCat\Core\Modules\Resources::configure(TinyCat\Core\Modules\Loader::fromSelection(__ROOT__, TinyCat\Core\Modules\Distribution::selection($plan, $plan['active']))->catalog);
    $compile = require __ROOT__ . '/tools/assets/compile-assets.php';
    foreach ($compile() as $relative => $content) {
        if (!TinyCat\Support\Storage::write(__ROOT__ . '/' . $relative, $content, 0644)) { throw new RuntimeException('Cannot prepare baseline release assets.'); }
    }
}
\TinyCat\Core\Runtime\Application::start();
TinyCat\Core\Installation\Installer::create_tables();
TinyCat\Core\Identity\Setup::administrator('release_admin', 'Release-Rehearsal-2026', 'en');
TinyCat\Core\Installation\Installer::default_settings(['locale' => 'en']);
if (isset($plan) && !$plan['legacy']) { TinyCat\Core\Modules\Deployment::write(__ROOT__, $plan, $plan['active'], $plan['active'], TinyCat\Support\Version::CURRENT); }
} catch (Throwable $error) { fwrite(STDERR, $error->getMessage() . "\n"); exit(1); }
PHP;
    [$installExit, $installOutput] = $run(str_replace(['__ROOT__', '__PLATFORM_BASELINE__', '__CORE_ONLY__', '__PRODUCT__'], [var_export($installRoot, true), array_key_exists('platform-baseline', $options) ? 'true' : 'false', $coreOnly ? 'true' : 'false', var_export($product, true)], $installRunner));
    if ($installExit !== 0) {
        throw new RuntimeException('Baseline installer failed (exit ' . $installExit . '): ' . implode(' ', $installOutput));
    }
    $assert(true, 'Supported baseline installer prepares the representative database.');
    if ($baselineModule !== null) {
        $moduleSeed = <<<'PHP'
        define('TINYCAT', true);
        require __ROOT__ . '/App/Core/Runtime/autoload.php'; TinyCat\Core\Runtime\Application::start();
        TinyCat\Core\Modules\ModulePackage::install(__MODULE__);
        $state = TinyCat\Core\Modules\Deployment::read(__ROOT__);
        TinyCat\Core\Modules\Lifecycle::activate([...$state['active'], 'tinycat.social'], $state);
        TinyCat\Database\Connection::insert('social_posts', ['author_id' => (int) TinyCat\Database\Connection::value('SELECT MIN(id) FROM users'), 'body' => 'Published module transition sentinel', 'published_at' => '2020-01-01 00:00:00', 'status' => 'published']);
        if (!__ACTIVE__) {
            $state = TinyCat\Core\Modules\Deployment::read(__ROOT__);
            TinyCat\Core\Modules\Lifecycle::activate(array_values(array_diff($state['active'], ['tinycat.social'])), $state);
        }
        PHP;
        [$moduleExit, $moduleOutput] = $run(str_replace(['__ROOT__', '__MODULE__', '__ACTIVE__'], [var_export($installRoot, true), var_export($baselineModule, true), $baselineModuleActive ? 'true' : 'false'], $moduleSeed));
        if ($moduleExit !== 0) { throw new RuntimeException('Published Social setup failed: ' . implode(' ', $moduleOutput)); }
        $assert(true, 'Published Social installs and creates data on its original core; active=' . ($baselineModuleActive ? 'true' : 'false') . '.');
    }

    $baselineSchemas = json_decode((string) file_get_contents($installRoot . '/storage/baseline-schemas.json'), true, 512, JSON_THROW_ON_ERROR);
    $retiredFiles = [];
    foreach ($manifest['distribution']['schemas'] as $id => $schema) {
        foreach ($schema['migrations'] as $index => $migration) {
            if ($migration['file'] !== null) { continue; }
            $original = $baselineSchemas[$id]['migrations'][$index] ?? null;
            $assert(is_array($original) && $migration['version'] === $original['version'] && $migration['id'] === $original['id'] && $migration['checksum'] === $original['checksum'], 'Archived metadata matches the published baseline: ' . $migration['id']);
            if (!is_array($original) || !is_string($original['file'])) { continue; }
            $retiredFiles[] = $original['file'];
            $assert(!isset($manifest['files'][$original['file']]) && in_array($original['file'], $manifest['delete'], true), 'Retired source is absent from the signed inventory and explicitly deleted: ' . $original['file']);
        }
    }
    $historySeed = $database->prepare("INSERT INTO migrations (kind, stream, migration, release_version, checksum, applied_at) VALUES ('global', 'tinycat', ?, ?, ?, ?)");
    $historySeed->execute(['fixture.baseline', $baselineVersion, str_repeat('a', 64), '2026-01-02 03:04:05']);
    // Long-running sites retain opaque version labels in their historical schema.
    foreach (['20260731_email_analytics_ip_limits', '20260801_performance_minification', '20260801_profile_links_and_legacy_cleanup'] as $historicalVersion) {
        $historySeed->execute([$historicalVersion, $historicalVersion, hash('sha256', $historicalVersion), '2026-08-01 03:04:05']);
    }
    if (isset($options['snapshot'])) {
        require_once $root . '/App/Core/Database/Snapshots.php';
        \TinyCat\Database\Snapshots::restore($database, (string) $options['snapshot']);
        $assert(true, 'Supplied snapshot is restored only into the isolated rehearsal database.');
    } elseif (!$coreOnly) {
        (require $root . '/tests/fixtures/releases/seed-shared-social.php')($database, true);
        $assert(true, 'Representative shared-storage users, posts, comments, reactions, tags, links and notifications are seeded.');
    }

    $accountColumns = $database->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN);
    $fixtureAvatarId = (int) $database->query('SELECT MIN(id) FROM users')->fetchColumn();
    $fixtureAvatarVersion = in_array('avatar_version', $accountColumns, true) ? str_repeat('d', 32) : null;
    $database->exec('UPDATE users SET avatar_exists=1' . ($fixtureAvatarVersion !== null ? ", avatar_version='" . $fixtureAvatarVersion . "'" : '') . ' WHERE id=' . $fixtureAvatarId);
    if (in_array('avatar_appearance', $accountColumns, true)) {
        $database->prepare('UPDATE users SET avatar_appearance=? WHERE id=?')->execute(['{"version":1,"fur":"ginger"}', $fixtureAvatarId]);
    }
    $fixtureAvatar = $installRoot . '/uploads/avatars/' . $fixtureAvatarId . ($fixtureAvatarVersion !== null ? '-' . $fixtureAvatarVersion : '') . '.webp';
    if (!is_dir(dirname($fixtureAvatar))) { mkdir(dirname($fixtureAvatar), 0700, true); }
    $canvas = imagecreatetruecolor(2, 2); imagewebp($canvas, $fixtureAvatar); imagedestroy($canvas);
    $fixtureAvatarHash = hash_file('sha256', $fixtureAvatar);
    $beforeDatabase = $databaseFingerprint($database);
    $beforeSchemaHistory = $database->query("SELECT stream AS module_id, migration, sequence AS version, checksum, applied_at FROM migrations WHERE kind = 'schema' ORDER BY stream, sequence")->fetchAll(PDO::FETCH_ASSOC);
    $beforeGlobalHistory = $database->query("SELECT migration, release_version AS version, checksum, applied_at FROM migrations WHERE kind = 'global' AND stream = 'tinycat' ORDER BY migration")->fetchAll(PDO::FETCH_ASSOC);
    $appliedBefore = $database->query("SELECT migration FROM migrations WHERE kind = 'global'")->fetchAll(PDO::FETCH_COLUMN);
    $expectedPending = array_values(array_filter(
        array_map(static fn (string $path): string => pathinfo($path, PATHINFO_FILENAME), (array) ($manifest['migrations'] ?? [])),
        static fn (string $id): bool => !in_array($id, $appliedBefore, true)
    ));
    $modulePending = false;
    $beforeDeployment = json_decode((string) file_get_contents($installRoot . '/storage/deployment.json'), true, 512, JSON_THROW_ON_ERROR);
    $installedOwners = $beforeDeployment['installed'];
    $schemaStates = array_column($database->query("SELECT stream AS module_id, MAX(sequence) AS version FROM migrations WHERE kind = 'schema' GROUP BY stream")->fetchAll(PDO::FETCH_ASSOC), 'version', 'module_id');
    foreach (($manifest['distribution']['schemas'] ?? []) as $id => $schema) {
        $owner = $manifest['distribution']['schemaOwners'][$id];
        if (!in_array($owner, $manifest['distribution']['framework'], true) && !in_array($owner, $installedOwners, true)) { continue; }
        if (!isset($schemaStates[$id]) || (int) $schemaStates[$id] < $schema['version']) { $modulePending = true; }
    }
    $beforeInventory = $inventory($installRoot);
    $protectedHashes = [
        'config' => hash_file('sha256', $installRoot . '/config.php'),
        'storage' => hash_file('sha256', $installRoot . '/storage/release-sentinel.txt'),
        'uploads' => hash_file('sha256', $installRoot . '/uploads/avatars/release-sentinel.txt'),
    ];
    $probeRunner = "define('TINYCAT', true); require " . var_export($installRoot . '/App/Core/Runtime/autoload.php', true)
        . "; \TinyCat\Core\Runtime\Application::start(); if (TinyCat\\Support\\Version::CURRENT !== " . var_export($baselineVersion, true) . ") exit(2);";
    [$probeExit, $probeOutput] = $run($probeRunner);
    $assert($probeExit === 0, 'Supported baseline boots before update: ' . implode(' ', $probeOutput));
    $rescue = \TinyCat\Tests\prepareReleaseRescue($installRoot, $run);

    if (isset($options['reject-artifact'])) {
        $rejectedRoot = realpath((string) $options['reject-artifact']);
        if ($rejectedRoot === false) { throw new InvalidArgumentException('Missing rejected artifact directory.'); }
        $rejectedPath = $rejectedRoot . '/' . $stem . '-update.json';
        $rejected = json_decode((string) file_get_contents($rejectedPath), true, flags: JSON_THROW_ON_ERROR);
        if (($rejected['distribution']['product'] ?? null) !== $product || version_compare($baselineVersion, (string) $rejected['minimum_version'], '>=')) { throw new InvalidArgumentException('The rejected artifact must require a newer baseline of the same product.'); }
        $operationFile = $installRoot . '/storage/updates/operation.json';
        $savedOperation = is_file($operationFile) ? file_get_contents($operationFile) : false;
        $rejectionRunner = <<<'PHP'
        define('TINYCAT', true);
        require __ROOT__ . '/App/Core/Runtime/autoload.php'; TinyCat\Core\Runtime\Application::start();
        try { TinyCat\Core\Updates\Manager::installLocalPackage(__MANIFEST__, __SIGNATURE__, __PACKAGE__); }
        catch (RuntimeException $error) {
            if ($error->getMessage() === __MESSAGE__) { echo "PASS original updater rejects the signed successor before changes\n"; exit(0); }
            throw $error;
        }
        throw new RuntimeException('The original updater accepted an unsupported direct jump.');
        PHP;
        [$rejectExit, $rejectOutput] = $run(str_replace(['__ROOT__', '__MANIFEST__', '__SIGNATURE__', '__PACKAGE__', '__MESSAGE__'], [var_export($installRoot, true), var_export($rejectedPath, true), var_export($rejectedRoot . '/' . $stem . '-update.sig', true), var_export($rejectedRoot . '/' . $rejected['package'], true), var_export('This release requires TinyCat ' . $rejected['minimum_version'] . ' or newer.', true)], $rejectionRunner));
        if ($rejectExit !== 0 || is_file($installRoot . '/storage/maintenance.json') || $inventory($installRoot) !== $beforeInventory || $databaseFingerprint($database) !== $beforeDatabase || (is_file($operationFile) ? file_get_contents($operationFile) : false) !== $savedOperation || json_decode((string) file_get_contents($installRoot . '/storage/deployment.json'), true, flags: JSON_THROW_ON_ERROR) !== $beforeDeployment) { throw new RuntimeException('Direct-jump rejection did not preserve the original installation: ' . implode(' ', $rejectOutput)); }
        $assert(true, 'Original updater enforces the signed bridge minimum before changing files, data, activation or journal.');
    }

    $updateRunner = <<<'PHP'
define('TINYCAT', true);
require __ROOT__ . '/App/Core/Runtime/autoload.php'; \TinyCat\Core\Runtime\Application::start();
$result = TinyCat\Core\Updates\Manager::installLocalPackage(__MANIFEST__, __SIGNATURE__, __PACKAGE__);
$backup = __ROOT__ . '/' . $result['backup'];
$metadata = json_decode((string) file_get_contents($backup . '/backup.json'), true, 512, JSON_THROW_ON_ERROR);
echo json_encode(['backup' => $backup, 'pending_migrations' => isset($metadata['database_identity']), 'applied_migrations' => $result['migrations']], JSON_THROW_ON_ERROR);
PHP;
    if ($directWeb) {
        $releaseSource = $temporaryRoot . '/github-release.json'; $network = [];
        $release = ['html_url' => 'https://github.com/hybernia1/TinyCat/releases/tag/v' . $version, 'published_at' => '2026-11-14T00:00:00Z', 'body' => 'Signed release fixture', 'assets' => []];
        foreach ([basename($manifestPath) => $manifestPath, basename($signaturePath) => $signaturePath, basename($packagePath) => $packagePath] as $name => $file) {
            $url = 'https://github.com/hybernia1/TinyCat/releases/download/v' . $version . '/' . $name;
            $release['assets'][] = ['name' => $name, 'browser_download_url' => $url]; $network[$url] = realpath($file);
        }
        file_put_contents($releaseSource, json_encode($release, JSON_THROW_ON_ERROR));
        $network['https://api.github.com/repos/hybernia1/TinyCat/releases/latest'] = $releaseSource;
        $updateRunner = '$GLOBALS[\'signedUpdateFixtures\'] = ' . var_export($network, true) . '; require ' . var_export($root . '/tests/fixtures/releases/github-transport.php', true) . ";\n" . <<<'PHP'
define('TINYCAT', true);
require __ROOT__ . '/App/Core/Runtime/autoload.php'; \TinyCat\Core\Runtime\Application::start();
if (__CACHED_AUTOLOAD__ && (!function_exists('opcache_is_script_cached') || !opcache_is_script_cached((string) realpath(__ROOT__ . '/App/Core/Runtime/autoload.php')))) {
    throw new RuntimeException('The cached-autoload scenario requires active OPcache and a cached baseline autoloader.');
}
// Published baselines keep their original PHP API; the new boot worker below uses the current API.
if (!(method_exists(TinyCat\Database\Schema::class, 'ready') ? TinyCat\Database\Schema::ready() : TinyCat\Database\Schema::app_db_ready())) { throw new RuntimeException('Baseline schema must be ready before the web update.'); }
foreach ([TinyCat\Database\Migrations::class, TinyCat\Database\ModuleSchemas::class, TinyCat\Core\Modules\ModuleSchema::class, TinyCat\Core\Modules\SchemaMigration::class, TinyCat\Core\Tasks\Schema::class, TinyCat\Core\Modules\Lifecycle::class, TinyCat\Core\Modules\Deployment::class, TinyCat\Core\Modules\Loader::class, TinyCat\Core\Modules\Definition::class, TinyCat\Support\AssetCompiler::class] as $class) { if (!class_exists($class)) { throw new RuntimeException('Missing baseline class.'); } }
foreach (['Policies', 'TextPolicy'] as $textClass) {
    if (is_file(__ROOT__ . '/App/Core/Text/' . $textClass . '.php') && !class_exists('TinyCat\\Core\\Text\\' . $textClass)) { throw new RuntimeException('Original text policy class was not loaded: ' . $textClass); }
}
foreach (['Locale', 'Readiness', 'GeneratedAvatar'] as $identityClass) {
    if (is_file(__ROOT__ . '/App/Core/Identity/' . $identityClass . '.php') && !class_exists('TinyCat\\Core\\Identity\\' . $identityClass)) { throw new RuntimeException('Original Identity class was not loaded: ' . $identityClass); }
}
// This code runs inside the immutable supported baseline, before its files change.
// Cache both original schema provider contracts and schema objects explicitly.
$cachedAccountSchema = method_exists(TinyCat\Core\Identity\ServiceProvider::class, 'schemas')
    ? TinyCat\Core\Identity\ServiceProvider::schemas()['tinycat.accounts']
    : TinyCat\Core\Identity\ServiceProvider::schema();
$cachedSocialSchemas = __CORE_ONLY__ ? [] : TinyCat\Social\Module::schemas();
$cachedSchemaParameters = (new ReflectionMethod(TinyCat\Core\Modules\ModuleSchema::class, '__construct'))->getNumberOfParameters();
$cachedAccountInterfaces = class_implements(TinyCat\Core\Identity\ServiceProvider::class);
$cachedSocialInterfaces = __CORE_ONLY__ ? [] : class_implements(TinyCat\Social\Module::class);
$retiredContracts = __RETIRED_CONTRACTS__;
foreach ($retiredContracts as $relative) {
    if (!is_file(__ROOT__ . '/' . $relative)) { throw new RuntimeException('The original contract must exist before update: ' . $relative); }
}
$check = TinyCat\Core\Updates\Manager::check(true);
if (empty($check['available']) || empty($check['compatible'])) { throw new RuntimeException('The published updater does not offer the stable update.'); }
$result = TinyCat\Core\Updates\Manager::installLatest();
foreach ($retiredContracts as $relative) {
    if (is_file(__ROOT__ . '/' . $relative)) { throw new RuntimeException('The signed update must physically remove the retired contract: ' . $relative); }
}
if ($cachedSchemaParameters !== (new ReflectionMethod(TinyCat\Core\Modules\ModuleSchema::class, '__construct'))->getNumberOfParameters()
    || $cachedAccountInterfaces !== class_implements(TinyCat\Core\Identity\ServiceProvider::class)
    || (!__CORE_ONLY__ && $cachedSocialInterfaces !== class_implements(TinyCat\Social\Module::class))
    || $cachedAccountSchema->version !== (method_exists(TinyCat\Core\Identity\ServiceProvider::class, 'schemas')
        ? TinyCat\Core\Identity\ServiceProvider::schemas()['tinycat.accounts']
        : TinyCat\Core\Identity\ServiceProvider::schema())->version
    || (!__CORE_ONLY__ && array_keys($cachedSocialSchemas) !== array_keys(TinyCat\Social\Module::schemas()))) {
    throw new RuntimeException('The updater must finish with the original schema classes and provider contracts still loaded.');
}
$operation = json_decode((string) file_get_contents(__ROOT__ . '/storage/updates/operation.json'), true, 512, JSON_THROW_ON_ERROR);
$backup = __ROOT__ . '/storage/updates/backups/' . $operation['backup'];
$metadata = json_decode((string) file_get_contents($backup . '/backup.json'), true, 512, JSON_THROW_ON_ERROR);
echo json_encode(['backup' => $backup, 'pending_migrations' => isset($metadata['database_identity']), 'applied_migrations' => $result['migrations']], JSON_THROW_ON_ERROR);
PHP;
    }
    $updateRunner = str_replace(
        ['__ROOT__', '__MANIFEST__', '__SIGNATURE__', '__PACKAGE__', '__CACHED_AUTOLOAD__', '__RETIRED_CONTRACTS__', '__CORE_ONLY__'],
        [var_export($installRoot, true), var_export($manifestPath, true), var_export($signaturePath, true), var_export($packagePath, true), $cachedAutoload ? 'true' : 'false', var_export($retiredContracts, true), $coreOnly ? 'true' : 'false'],
        $updateRunner
    );
    if (array_key_exists('asset-worker-no-ctype', $options)) {
        $scan = $temporaryRoot . '/worker-ini'; mkdir($scan, 0700);
        file_put_contents($scan . '/99-no-ctype.ini', "disable_functions=ctype_alpha,ctype_digit,ctype_space,ctype_alnum\n");
        $originalScan = getenv('PHP_INI_SCAN_DIR');
        $scan = ($originalScan === false ? PHP_CONFIG_FILE_SCAN_DIR : $originalScan) . PATH_SEPARATOR . $scan;
        // The parent has already loaded its extensions. Only newly spawned PHP
        // workers inherit the restricted scan, as with different web/CLI ini files.
        $probe = <<<'PHP'
        $probe = proc_open([PHP_BINARY, '-r', 'exit(function_exists("ctype_alpha") ? 1 : 0);'], [0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'], 1 => ['file', 'php://stderr', 'a'], 2 => ['file', 'php://stderr', 'a']], $pipes);
        if (!is_resource($probe) || proc_close($probe) !== 0) { throw new \RuntimeException('Fresh asset worker must really lack ctype.'); }
        PHP;
        $updateRunner = "if (!function_exists('ctype_alpha')) { throw new \\RuntimeException('Parent updater must retain ctype.'); }\nputenv(" . var_export('PHP_INI_SCAN_DIR=' . $scan, true) . ");\n" . $probe . "\n" . $updateRunner;
    }
    $updateRunner = "try {\n" . $updateRunner . "\n} catch (\\Throwable \$failure) { fwrite(STDERR, get_class(\$failure) . ': ' . \$failure->getMessage() . ' in ' . \$failure->getFile() . ':' . \$failure->getLine() . PHP_EOL); exit(1); }\n";
    [$updateExit, $updateOutput] = $run($updateRunner);
    if ($updateExit !== 0) {
        $operationFile = $installRoot . '/storage/updates/operation.json';
        $operation = is_file($operationFile) ? json_decode((string) file_get_contents($operationFile), true, flags: JSON_THROW_ON_ERROR) : [];
        if (($operation['phase'] ?? null) === 'failed' && is_string($operation['backup'] ?? null)) {
            [$recoveryExit, $recoveryOutput] = $run('$argv = ["console.php", "rollback", ' . var_export($operation['backup'], true) . ']; require ' . var_export($rescue['file'], true) . ';');
            if ($recoveryExit !== 0 || is_file($installRoot . '/storage/maintenance.json') || $inventory($installRoot) !== $beforeInventory || $databaseFingerprint($database) !== $beforeDatabase || json_decode((string) file_get_contents($installRoot . '/storage/deployment.json'), true, flags: JSON_THROW_ON_ERROR) !== $beforeDeployment) {
                throw new RuntimeException('Signed update failed and exact recovery failed: ' . implode(' ', [...$updateOutput, ...$recoveryOutput]));
            }
            echo "PASS failed update restored its exact managed files and database through rescue rollback\n";
        }
        throw new RuntimeException('Signed update failed: ' . implode(' ', $updateOutput));
    }
    $update = json_decode(implode("\n", $updateOutput), true);
    if ($updateExit !== 0 || !is_array($update)) {
        throw new RuntimeException('Signed production update failed (exit ' . $updateExit . '): ' . implode(' ', $updateOutput));
    }
    foreach ($retiredContracts as $relative) {
        $assert(!is_file($installRoot . '/' . $relative), 'The supported update physically removes the retired contract: ' . $relative);
    }
    $assert(!is_file($installRoot . '/App/autoload.php'), 'The signed update removes the public autoload facade.');
    [$rescueExit, $rescueOutput] = $run('$argv = ["console.php", "help"]; require ' . var_export($rescue['file'], true) . ';');
    $assert($rescueExit === 0 && hash_file('sha256', $rescue['file']) === $rescue['hash'], 'The prepared rescue launcher survives the signed web update: ' . implode(' ', $rescueOutput));
    foreach ($retiredFiles as $file) { $assert(!is_file($installRoot . '/' . $file), 'Supported update removes the archived PHP: ' . $file); }
    $journalTables = $database->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
    $assert(in_array('migrations', $journalTables, true) && !in_array('module_migrations', $journalTables, true) && !in_array('schema_migrations', $journalTables, true), 'The running baseline updater preserves one unified migration journal.');
    $assert((int) $database->query("SELECT COUNT(*) FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'module_migrations'")->fetchColumn() === 0, 'The retired writer view is removed after the supported baseline update.');
    $query = $database->prepare("SELECT sequence, checksum, applied_at FROM migrations WHERE kind = 'schema' AND stream = ? AND migration = ?");
    foreach ($beforeSchemaHistory as $row) {
        $query->execute([$row['module_id'], $row['migration']]); $stored = $query->fetch(PDO::FETCH_ASSOC);
        $assert(is_array($stored) && (int) $stored['sequence'] === (int) $row['version'] && $stored['checksum'] === $row['checksum'] && $stored['applied_at'] === $row['applied_at'], 'Published schema history survives conversion: ' . $row['migration']);
    }
    $convertedGlobal = $database->query("SELECT migration, release_version AS version, checksum, applied_at FROM migrations WHERE kind = 'global' AND stream = 'tinycat' ORDER BY migration")->fetchAll(PDO::FETCH_ASSOC);
    $assert($convertedGlobal === $beforeGlobalHistory, 'Global migration versions, checksums and timestamps survive conversion.');
    $assert(($update['pending_migrations'] ?? null) === ($expectedPending !== [] || $modulePending), 'Pending migrations match the baseline registry.');
    $upgradedColumns = $database->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN);
    $assert(!in_array('avatar_appearance', $upgradedColumns, true) && in_array('avatar_exists', $upgradedColumns, true) && in_array('avatar_version', $upgradedColumns, true), 'Signed account upgrade removes only appearance columns.');
    $assert((int) $database->query("SELECT MAX(sequence) FROM migrations WHERE kind='schema' AND stream='tinycat.accounts'")->fetchColumn() === 4, 'Signed updater applies the new account schema step.');
    $assert(hash_file('sha256', $fixtureAvatar) === $fixtureAvatarHash && (int) $database->query('SELECT avatar_exists FROM users WHERE id=' . $fixtureAvatarId)->fetchColumn() === 1, 'Signed update preserves uploaded avatar bytes and flags.');
    $afterDeployment = json_decode((string) file_get_contents($installRoot . '/storage/deployment.json'), true, 512, JSON_THROW_ON_ERROR);
    $assert($afterDeployment['installed'] === $installedOwners && $afterDeployment['active'] === $beforeDeployment['active'], 'A platform package preserves installed and active owners without activating an uninstalled module.');
    $assert(($update['applied_migrations'] ?? null) === $expectedPending, 'Only migrations absent from the baseline run.');
    foreach (['users'=>'users', 'notifications'=>'notifications', ...($coreOnly ? [] : ['content'=>'social_posts','content_comments'=>'social_comments','content_likes'=>'social_post_likes','comment_likes'=>'social_comment_likes','user_followers'=>'user_followers','content_tags'=>'social_post_tags','terms'=>'social_terms','content_links'=>'social_post_links'])] as $old => $table) {
        $assert((int) $database->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn() === $beforeDatabase['counts'][$old], 'Update preserves representative records in ' . $table);
    }
    foreach ((array) ($manifest['migrations'] ?? []) as $path) {
        $id = pathinfo((string) $path, PATHINFO_FILENAME);
        $statement = $database->prepare("SELECT checksum FROM migrations WHERE kind = 'global' AND migration = ?");
        $statement->execute([$id]);
        $assert($statement->fetchColumn() === ($manifest['files'][$path] ?? null), 'Updated database records the signed migration: ' . $id);
    }

    foreach ($protectedHashes as $label => $hash) {
        $path = match ($label) {
            'config' => $installRoot . '/config.php',
            'storage' => $installRoot . '/storage/release-sentinel.txt',
            'uploads' => $installRoot . '/uploads/avatars/release-sentinel.txt',
            default => throw new RuntimeException('Unknown protected path.'),
        };
        $assert(hash_file('sha256', $path) === $hash, ucfirst($label) . ' survives update byte-for-byte.');
    }

    $newBootRunner = "define('TINYCAT', true); require " . var_export($installRoot . '/App/Core/Runtime/autoload.php', true)
        . "; \TinyCat\Core\Runtime\Application::start(); if (TinyCat\\Support\\Version::CURRENT !== " . var_export($version, true) . " || " . ($coreOnly ? ($baselineModuleActive ? 'false' : 'class_exists(' . var_export('TinyCat\\Social\\Bots\\Importer', true) . ')') : "!class_exists('TinyCat\\\\Social\\\\Bots\\\\Importer')") . " || class_exists('TinyCat\\\\Extension\\\\Loader')) exit(2);";
    $newBootRunner .= "; if (!TinyCat\\Database\\Schema::ready() || (TinyCat\\Core\\Modules\\Distribution::read(" . var_export($installRoot, true) . ")[\"format\"] ?? null) !== " . (int) $manifest['distribution']['format'] . ") exit(3);";
    $newBootRunner .= "; if (TinyCat\\Support\\Languages::language_packages() === []) exit(4);";
    $newBootRunner = str_replace('; if (TinyCat', '; echo json_encode(["status" => TinyCat\\Database\\Schema::status(), "activation" => TinyCat\\Core\\Modules\\Deployment::read(' . var_export($installRoot, true) . '), "states" => TinyCat\\Database\\Connection::all("SELECT stream, MAX(sequence) AS version FROM migrations WHERE kind=\'schema\' GROUP BY stream")]); if (TinyCat', $newBootRunner);
    [$newBootExit, $newBootOutput] = $run($newBootRunner);
    $assert($newBootExit === 0, 'Updated runtime boots with the selected product: ' . implode(' ', $newBootOutput));

    $backup = is_array($update) ? (string) ($update['backup'] ?? '') : '';
    $metadata = json_decode((string) @file_get_contents($backup . '/backup.json'), true);
    $assert(is_array($metadata) && ($metadata['from_version'] ?? null) === $baselineVersion, 'Rollback backup records exact source version.');
    $assert(($metadata['database_backup_required'] ?? null) === (bool) ($update['pending_migrations'] ?? false), 'Database backup requirement matches pending migrations.');
    $needsDatabaseRestore = (bool) ($update['pending_migrations'] ?? false);
    $assert(!$needsDatabaseRestore || is_file($backup . '/database.sql'), 'Schema-changing updates include a MySQL snapshot.');


    $rollbackRunner = '$argv = ["console.php", "rollback", ' . var_export(basename($backup), true) . ']; require ' . var_export($rescue['file'], true) . ';';
    [$rollbackExit, $rollbackOutput] = $run($rollbackRunner);
    $assert($rollbackExit === 0, 'Standard updater restores its recorded database and file snapshot: ' . implode(' ', $rollbackOutput));
    $assert(is_file($installRoot . '/App/autoload.php') === isset($beforeInventory['App/autoload.php']), 'Rollback preserves the baseline autoload facade presence.');
    [$rescueExit, $rescueOutput] = $run('$argv = ["console.php", "help"]; require ' . var_export($rescue['file'], true) . ';');
    $assert($rescueExit === 0 && hash_file('sha256', $rescue['file']) === $rescue['hash'], 'The same rescue launcher runs after restoring the baseline: ' . implode(' ', $rescueOutput));
    $restoredInventory = $inventory($installRoot);
    $assert($restoredInventory === $beforeInventory, 'Rollback restores the exact managed baseline tree.');
    $assert($databaseFingerprint($database) === $beforeDatabase, 'Rollback restores the exact pre-update database content and schema.');
    $assert(hash_file('sha256', $fixtureAvatar) === $fixtureAvatarHash, 'Rollback retains original custom avatar bytes alongside restored appearance data.');
    $clearOldCache = "define('TINYCAT', true); require " . var_export($installRoot . '/App/Core/Runtime/autoload.php', true)
        . "; \TinyCat\Core\Runtime\Application::start(); (new ReflectionMethod(TinyCat\\Core\\Updates\\Manager::class, 'clearRuntimeCache'))->invoke(null);";
    [$clearCacheExit, $clearCacheOutput] = $run($clearOldCache);
    $assert($clearCacheExit === 0, 'Rollback invalidates settings cached by the updated runtime: ' . implode(' ', $clearCacheOutput));
    [$oldBootExit, $oldBootOutput] = $run($probeRunner);
    $assert($oldBootExit === 0, 'Rolled-back compatibility runtime boots: ' . implode(' ', $oldBootOutput));

    // Exercise the bridge with real Social data after proving the original
    // signed update rollback. The handoff has its own latest-operation backup.
    // Rollback is deliberately latest-operation-only. Exercise each boundary
    // independently; never rewrite a journal to simulate a backup stack.
    if ($moduleUpdate !== null) {
        [$replayExit, $replayOutput] = $run($updateRunner);
        if ($replayExit !== 0) { throw new RuntimeException('Cannot prepare the core for module rehearsal: ' . implode(' ', $replayOutput)); }
        $beforeModule = $databaseFingerprint($database);
        $commonBefore = $databaseFingerprint($database, true);
        $moduleRunner = <<<'PHP'
        define('TINYCAT', true);
        require __ROOT__ . '/App/Core/Runtime/autoload.php'; TinyCat\Core\Runtime\Application::start();
        $module = TinyCat\Core\Modules\ModulePackage::install(__MODULE__);
        $state = TinyCat\Core\Modules\Deployment::read(__ROOT__);
        if (in_array('tinycat.social', $state['active'], true) !== __ACTIVE__) { throw new RuntimeException('Package replacement must preserve saved activation.'); }
        echo json_encode($module, JSON_THROW_ON_ERROR);
        PHP;
        $moduleRunner = str_replace(['__ROOT__', '__MODULE__', '__ACTIVE__'], [var_export($installRoot, true), var_export($moduleUpdate, true), $baselineModuleActive ? 'true' : 'false'], $moduleRunner);
        [$moduleExit, $moduleOutput] = $run($moduleRunner);
        if ($moduleExit !== 0) { throw new RuntimeException('Actual successor Social replacement failed: ' . implode(' ', $moduleOutput)); }
        $module = json_decode(implode("\n", $moduleOutput), true, flags: JSON_THROW_ON_ERROR);
        $afterModule = $databaseFingerprint($database);
        if (isset($beforeModule['counts']['social_post_redirects']) && !isset($afterModule['counts']['social_post_redirects'])) {
            $assert($databaseFingerprint($database, true) === $commonBefore, 'Social preserves all shared columns, rows and prior journal entries.');
            $assert($afterModule['counts']['migrations'] === $beforeModule['counts']['migrations'] + 2, 'Only the publishing and bot deltas are appended.');
            $columns = $database->query('SHOW COLUMNS FROM bot_source_runs')->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
            $assert($columns['source_id']['Null'] === 'YES' && $columns['scheduler_run_id']['Null'] === 'YES'
                && str_contains($columns['scheduler_run_id']['Type'], 'unsigned')
                && !array_diff(['source_name', 'imported_count', 'skipped_count', 'duration_ms', 'error_stage'], array_keys($columns))
                && in_array('consecutive_errors', $database->query('SHOW COLUMNS FROM bot_sources')->fetchAll(PDO::FETCH_COLUMN), true),
                'Both run references can detach and diagnostic fields are present.');
        } else {
            $assert($afterModule === $beforeModule, 'A schema-neutral module replacement preserves every row and column.');
        }
        $moduleBoot = <<<'PHP'
        define('TINYCAT', true);
        require __ROOT__ . '/App/Core/Runtime/autoload.php'; TinyCat\Core\Runtime\Application::start();
        $modules = TinyCat\Core\Modules\Loader::load(__ROOT__);
        $plan = TinyCat\Core\Modules\Distribution::read(__ROOT__);
        $schemas = TinyCat\Core\Modules\Distribution::schemas($plan, __ROOT__, ['tinycat.social']);
        if (TinyCat\Database\ModuleSchemas::pending(TinyCat\Database\Connection::get(), $schemas)) {
            throw new RuntimeException('Successor module journal does not cover the packaged schema.');
        }
        $build = json_decode(file_get_contents(__ROOT__ . '/assets/build/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
        if ($modules->catalog->has('tinycat.social') !== __ACTIVE__ || $build['selection'] !== TinyCat\Core\Modules\Resources::fingerprint()) { throw new RuntimeException('Module runtime and assets must resume saved activation together.'); }
        PHP;
        [$moduleBootExit, $moduleBootOutput] = $run(str_replace(['__ROOT__', '__ACTIVE__'], [var_export($installRoot, true), $baselineModuleActive ? 'true' : 'false'], $moduleBoot));
        if ($moduleBootExit !== 0) { throw new RuntimeException('Successor module boot failed: ' . implode(' ', $moduleBootOutput)); }
        $assert(true, 'Actual successor runtime and compiled assets preserve saved activation.');
        [$restoreExit, $restoreOutput] = $run('$argv = ["console.php", "rollback", ' . var_export(basename($module['backup']), true) . ']; require ' . var_export($rescue['file'], true) . ';');
        $assert($restoreExit === 0 && $databaseFingerprint($database) === $beforeModule, 'Latest module replacement supports standard rollback: ' . implode(' ', $restoreOutput));
        [$moduleExit, $moduleOutput] = $run($moduleRunner);
        if ($moduleExit !== 0) { throw new RuntimeException('Cannot reinstall successor Social: ' . implode(' ', $moduleOutput)); }
        $beforeActivation = $databaseFingerprint($database);
        if (!$baselineModuleActive) {
            $activateRunner = <<<'PHP'
            define('TINYCAT', true);
            require __ROOT__ . '/App/Core/Runtime/autoload.php'; TinyCat\Core\Runtime\Application::start();
            $state = TinyCat\Core\Modules\Deployment::read(__ROOT__);
            echo json_encode(TinyCat\Core\Modules\Lifecycle::activate([...$state['active'], 'tinycat.social'], $state), JSON_THROW_ON_ERROR);
            PHP;
            [$activationExit, $activationOutput] = $run(str_replace('__ROOT__', var_export($installRoot, true), $activateRunner));
            if ($activationExit !== 0) { throw new RuntimeException('Successor Social activation failed: ' . implode(' ', $activationOutput)); }
            $activation = json_decode(implode("\n", $activationOutput), true, flags: JSON_THROW_ON_ERROR);
            $assert(in_array('tinycat.social', $activation['active'] ?? [], true) && $databaseFingerprint($database) === $beforeActivation, 'Successor Social reactivates while preserving the exact database.');
            [$restoreExit, $restoreOutput] = $run('$argv = ["console.php", "rollback", ' . var_export(basename($activation['backup']), true) . ']; require ' . var_export($rescue['file'], true) . ';');
            $assert($restoreExit === 0 && $databaseFingerprint($database) === $beforeActivation, 'Latest activation supports standard rollback: ' . implode(' ', $restoreOutput));
        }
    }

    if (!$coreOnly && isset($manifest['files']['App/Core/Modules/CoreSeparation.php'])) {
        [$bridgeExit, $bridgeOutput] = $run($updateRunner);
        if ($bridgeExit !== 0) { throw new RuntimeException('Cannot reinstall the bridge candidate: ' . implode(' ', $bridgeOutput)); }
        $bridgeDatabase = $databaseFingerprint($database);
        $bridgeBytes = [];
        foreach (['App/distribution.json', 'App/module-packages.json', 'storage/deployment.json', 'assets/build/manifest.json'] as $path) {
            $bridgeBytes[$path] = is_file($installRoot . '/' . $path) ? file_get_contents($installRoot . '/' . $path) : null;
        }
        $bridgeModules = array_filter($inventory($installRoot), static fn (string $path): bool => str_starts_with($path, 'App/Modules/'), ARRAY_FILTER_USE_KEY);
        $separateRunner = '$argv = ["console.php", "core-separate", ' . var_export($product, true) . ']; require ' . var_export($rescue['file'], true) . ';';
        [$separateExit, $separateOutput] = $run($separateRunner);
        if ($separateExit !== 0) { throw new RuntimeException('Social bridge separation failed: ' . implode(' ', $separateOutput)); }
        $separation = json_decode(implode("\n", $separateOutput), true, 512, JSON_THROW_ON_ERROR);
        $assert(($separation['product'] ?? null) === 'tinycat.core', 'The actual Social bridge changes its channel through explicit separation.');
        $assert($databaseFingerprint($database) === $bridgeDatabase, 'Social separation preserves every table, record and migration.');
        $assert(array_filter($inventory($installRoot), static fn (string $path): bool => str_starts_with($path, 'App/Modules/'), ARRAY_FILTER_USE_KEY) === $bridgeModules, 'Social separation preserves every module source byte.');
        [$restoreExit, $restoreOutput] = $run('$argv = ["console.php", "rollback", ' . var_export($separation['backup'], true) . ']; require ' . var_export($rescue['file'], true) . ';');
        $assert($restoreExit === 0, 'The actual Social separation supports standard rollback: ' . implode(' ', $restoreOutput));
        foreach ($bridgeBytes as $path => $bytes) {
            $assert((is_file($installRoot . '/' . $path) ? file_get_contents($installRoot . '/' . $path) : null) === $bytes, 'Social separation rollback restores original metadata bytes: ' . $path);
        }
        $assert($databaseFingerprint($database) === $bridgeDatabase, 'Social separation rollback restores its exact database snapshot.');
    }

    echo json_encode([
        'version' => (string) ($manifest['version'] ?? ''),
        'minimum_version' => (string) ($manifest['minimum_version'] ?? ''),
        'package_sha256' => (string) ($manifest['sha256'] ?? ''),
        'package_size' => (int) ($manifest['size'] ?? 0),
        'files' => count((array) ($manifest['files'] ?? [])),
        'deletions' => count((array) ($manifest['delete'] ?? [])),
        'retired_contracts' => count($retiredContracts),
        'migrations' => count((array) ($manifest['migrations'] ?? [])),
        'database_counts' => $beforeDatabase['counts'],
        'checks' => $checks,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
} catch (Throwable $exception) {
    $failures[] = $exception->getMessage();
} finally {
    $database = null;

    if ($created && $server instanceof PDO && preg_match('/^tinycat_release_update_[a-f0-9]{12}$/', $databaseName) === 1) {
        try {
            $server->exec("DROP DATABASE IF EXISTS `{$databaseName}`");
        } catch (Throwable $exception) {
            $failures[] = 'Unable to remove product rehearsal database: ' . $exception->getMessage();
        }
    }

    $server = null;

    if (is_dir($temporaryRoot)) {
        $removeTree($temporaryRoot);
    }
}

if ($failures !== []) {
    foreach (array_unique($failures) as $failure) {
        echo "FAIL {$failure}\n";
    }

    echo "\nRelease update rehearsal: {$checks} checks, " . count(array_unique($failures)) . " failures.\n";
    exit(1);
}

echo "PASS {$baselineVersion} representative MySQL update, data preservation and rollback ({$checks} checks)\n";
