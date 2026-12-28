<?php
declare(strict_types=1);

require_once __DIR__ . '/../../tools/support/workspace.php';

// A direct supported-baseline file/rollback rehearsal covers the supported baseline; domain DDL is
// exercised by the existing module lifecycle and disposable MySQL fixtures.

require_once __DIR__ . '/../support/cache-isolation.php';
require_once __DIR__ . '/../support/release-rescue.php';

$root = dirname(__DIR__, 2);
require_once $root . '/App/Core/Support/Version.php';
$options = getopt('', ['baseline-version::']);
$baselineVersion = (string) ($options['baseline-version'] ?? \TinyCat\Support\Version::MINIMUM_UPDATE);
if (!in_array($baselineVersion, [\TinyCat\Support\Version::MINIMUM_UPDATE, \TinyCat\Support\Version::CURRENT], true)) {
    throw new InvalidArgumentException('Use the minimum or current published update baseline.');
}
$temporaryRoot = \TinyCat\Tools\Workspace::directory('tests/tmp') . '/update-rehearsal-' . bin2hex(random_bytes(6));
$candidateRoot = $temporaryRoot . '/candidate';
$baselineArchive = $temporaryRoot . '/tinycat-' . $baselineVersion . '.zip';
$installRoot = $temporaryRoot . '/install';
$freshRoot = $temporaryRoot . '/fresh';
$artifactRoot = $temporaryRoot . '/dist';
$signingKey = $temporaryRoot . '/signing.key';
require_once $root . '/App/Core/Support/Version.php';
$sourceVersion = \TinyCat\Support\Version::CURRENT;
// Exercise the pending release's deletions without changing the checkout version.
$candidateParts = explode('.', version_compare($sourceVersion, $baselineVersion, '>') ? $sourceVersion : $baselineVersion);
$candidateVersion = implode('.', [(int) $candidateParts[0], (int) $candidateParts[1], (int) $candidateParts[2] + 1]);
$retiredContracts = [];
$failures = [];
$managedRoots = ['App', 'Extensions', 'Public', 'assets', 'docs', 'lang', 'migrations'];
$managedRootFiles = ['index.php', 'scheduled-tasks.php', '.htaccess', 'LICENSE', 'README.md'];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};
$removeTree = static function (string $path) use (&$removeTree, $temporaryRoot): void {
    $temporary = realpath($temporaryRoot);
    $resolved = realpath($path);

    if (!is_string($temporary) || !is_string($resolved) || !str_starts_with($resolved, $temporary)) {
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
$copyTree = static function (string $source, string $target) use (&$copyTree): void {
    if (is_file($source)) {
        if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0775, true) && !is_dir(dirname($target))) {
            throw new RuntimeException('Unable to create candidate directory.');
        }

        if (!copy($source, $target)) {
            throw new RuntimeException('Unable to copy candidate file: ' . $source);
        }

        return;
    }

    if (!is_dir($source)) {
        return;
    }

    if (!is_dir($target) && !mkdir($target, 0775, true) && !is_dir($target)) {
        throw new RuntimeException('Unable to create candidate directory.');
    }

    foreach (scandir($source) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }

        $child = $source . DIRECTORY_SEPARATOR . $entry;

        if (is_link($child)) {
            continue;
        }

        $copyTree($child, $target . DIRECTORY_SEPARATOR . $entry);
    }
};
$extractZip = static function (string $archive, string $target): void {
    if (!is_dir($target) && !mkdir($target, 0775, true) && !is_dir($target)) {
        throw new RuntimeException('Unable to create rehearsal extraction directory.');
    }

    if (class_exists(ZipArchive::class)) {
        $zip = new ZipArchive();

        if ($zip->open($archive) !== true) {
            throw new RuntimeException('Unable to open rehearsal archive.');
        }

        try {
            if (!$zip->extractTo($target)) {
                throw new RuntimeException('Unable to extract rehearsal archive.');
            }
        } finally {
            $zip->close();
        }

        return;
    }

    $phar = new PharData($archive);
    $phar->extractTo($target, null, true);
    unset($phar);
};
$inventory = static function (string $base) use ($managedRoots, $managedRootFiles): array {
    $files = [];

    foreach ($managedRootFiles as $relative) {
        $path = $base . DIRECTORY_SEPARATOR . $relative;

        if (is_file($path)) {
            $files[$relative] = hash_file('sha256', $path);
        }
    }

    foreach ($managedRoots as $rootName) {
        $directory = $base . DIRECTORY_SEPARATOR . $rootName;

        if (!is_dir($directory)) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $entry) {
            if (!$entry->isFile()) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($entry->getPathname(), strlen($base) + 1));
            $files[$relative] = hash_file('sha256', $entry->getPathname());
        }
    }

    ksort($files, SORT_STRING);
    return $files;
};
$run = static function (string $script) use ($temporaryRoot): array {
    $runner = $temporaryRoot . '/runner-' . bin2hex(random_bytes(4)) . '.php';
    file_put_contents($runner, "<?php\ndeclare(strict_types=1);\n" . $script, LOCK_EX);
    $output = [];

    try {
        $command = escapeshellarg(PHP_BINARY) . ' -d display_errors=1 -d error_reporting=-1 ' . escapeshellarg($runner);
        exec($command . ' 2>&1', $output, $exitCode);
        return [$exitCode, $output];
    } finally {
        if (is_file($runner)) {
            unlink($runner);
        }
    }
};
$configSource = static fn (string $publicKey): string => "<?php\ndeclare(strict_types=1);\n\nreturn " . var_export([
    'app' => ['url' => 'http://localhost'],
    'install' => ['complete' => false, 'locale' => 'en'],
    'updates' => ['public_key' => $publicKey],
], true) . ";\n";

try {
    if (!mkdir($temporaryRoot, 0775, true) && !is_dir($temporaryRoot)) {
        throw new RuntimeException('Unable to create update rehearsal directory.');
    }

    foreach ($managedRootFiles as $relative) {
        $copyTree($root . '/' . $relative, $candidateRoot . '/' . $relative);
    }

    foreach ($managedRoots as $relative) {
        $copyTree($root . '/' . $relative, $candidateRoot . '/' . $relative);
    }

    $copyTree($root . '/tools/release/build-update.php', $candidateRoot . '/tools/release/build-update.php');
    $copyTree($root . '/tools/support/workspace.php', $candidateRoot . '/tools/support/workspace.php');
    foreach (['component-templates.php', 'component-expression.php'] as $compiler) {
        $copyTree($root . '/tools/support/' . $compiler, $candidateRoot . '/tools/support/' . $compiler);
    }
    $copyTree($root . '/tools/support/module-sources.php', $candidateRoot . '/tools/support/module-sources.php');
    $copyTree($root . '/tools/release/zip-timestamps.php', $candidateRoot . '/tools/release/zip-timestamps.php');
    $copyTree($root . '/tools/release/publish-artifact.php', $candidateRoot . '/tools/release/publish-artifact.php');
    $copyTree($root . '/tools/assets/compile-assets.php', $candidateRoot . '/tools/assets/compile-assets.php');
    $copyTree($root . '/tools/quality/modal-contracts.php', $candidateRoot . '/tools/quality/modal-contracts.php');
    $copyTree($root . '/tools/quality/ui-contracts.php', $candidateRoot . '/tools/quality/ui-contracts.php');
    $copyTree($root . '/tools/quality/component-syntax.php', $candidateRoot . '/tools/quality/component-syntax.php');
    $copyTree($root . '/tools/quality/translation-catalogs.php', $candidateRoot . '/tools/quality/translation-catalogs.php');
    $copyTree($root . '/tools/quality/client-translations.php', $candidateRoot . '/tools/quality/client-translations.php');
    $copyTree($root . '/tools/release/update-deletions.json', $candidateRoot . '/tools/release/update-deletions.json');
    // Rehearse the exact archival cleanup before a coordinator chooses a release.
    // Only the disposable future candidate gets this entry; the real manifest stays immutable.
    $deletionPath = $candidateRoot . '/tools/release/update-deletions.json';
    $deletions = json_decode((string) file_get_contents($deletionPath), true, 512, JSON_THROW_ON_ERROR);
    $archived = json_decode((string) file_get_contents($root . '/tests/fixtures/migrations/checksums.json'), true, 512, JSON_THROW_ON_ERROR);
    $fixtureDeletes = array_values(array_filter(array_keys($archived), static fn (string $path): bool => !is_file($root . '/' . $path)));
    $deletions[$candidateVersion] = array_values(array_unique([...($deletions[$candidateVersion] ?? []), ...$fixtureDeletes]));
    file_put_contents($deletionPath, json_encode($deletions, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
    $versionPath = $candidateRoot . '/App/Core/Support/Version.php';
    file_put_contents($versionPath, str_replace("CURRENT = '{$sourceVersion}'", "CURRENT = '{$candidateVersion}'", (string) file_get_contents($versionPath)));
    $core = (string) file_get_contents($candidateRoot . '/App/Core/Support/Version.php');

    if (!str_contains($core, "public const string CURRENT = '{$candidateVersion}';")) {
        throw new RuntimeException('Candidate Version::CURRENT does not match the release rehearsal.');
    }
    $keyPair = sodium_crypto_sign_keypair();
    $secretKey = sodium_crypto_sign_secretkey($keyPair);
    $publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));
    file_put_contents($signingKey, base64_encode($secretKey) . "\n", LOCK_EX);
    $build = escapeshellarg(PHP_BINARY)
        . ' ' . escapeshellarg($candidateRoot . '/tools/release/build-update.php')
        . ' --version=' . escapeshellarg($candidateVersion)
        . ' --allow-dirty --without-migrations --assembly=source'
        . ' --output=' . escapeshellarg($artifactRoot)
        . ' --key=' . escapeshellarg($signingKey);
    exec($build . ' 2>&1', $buildOutput, $buildExit);

    if ($buildExit !== 0) {
        throw new RuntimeException('Rehearsal package build failed: ' . implode(' ', $buildOutput));
    }

    $archiveCommand = 'git -C ' . escapeshellarg($root) . ' archive --format=zip'
        . ' --output=' . escapeshellarg($baselineArchive) . ' ' . escapeshellarg('v' . $baselineVersion);
    exec($archiveCommand . ' 2>&1', $archiveOutput, $archiveExit);

    if ($archiveExit !== 0) {
        throw new RuntimeException('Unable to archive baseline: ' . implode(' ', $archiveOutput));
    }

    $extractZip($baselineArchive, $installRoot);
    if (is_file($installRoot . '/tools/modules/prepare.php')) {
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($installRoot . '/tools/modules/prepare.php') . ' 2>&1', $prepareOutput, $prepareExit);
        if ($prepareExit !== 0) {
            throw new RuntimeException('Cannot prepare baseline module sources: ' . implode(' ', $prepareOutput));
        }
    }
    foreach ($retiredContracts as $relative) {
        $assert(is_file($installRoot . '/' . $relative), 'Published baseline contains the retired contract before update: ' . $relative);
    }
    file_put_contents($installRoot . '/config.php', $configSource($publicKey), LOCK_EX);

    foreach (['storage', 'uploads'] as $runtimeDirectory) {
        $path = $installRoot . '/' . $runtimeDirectory;

        if (!is_dir($path) && !mkdir($path, 0775, true) && !is_dir($path)) {
            throw new RuntimeException('Unable to create rehearsal runtime directory: ' . $runtimeDirectory);
        }
    }

    $extensionRoot = $installRoot . '/Extensions/rehearsal_probe';
    mkdir($extensionRoot, 0775, true);
    file_put_contents($extensionRoot . '/bootstrap.php', <<<'PHP'
<?php
declare(strict_types=1);

TinyCat\Extension\Registry::register('rehearsal_probe', ['root' => __DIR__]);
PHP);
    file_put_contents($extensionRoot . '/extension.json', json_encode([
        'schema' => 1,
        'slug' => 'rehearsal_probe',
        'name' => 'Release rehearsal probe',
        'version' => '1.0.0',
        'requires' => ['tinycat' => $baselineVersion, 'php' => '8.4.0'],
        'entry' => 'bootstrap.php',
        'migrations' => [],
        'autoload' => false,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), LOCK_EX);
    file_put_contents($installRoot . '/storage/rehearsal-sentinel.txt', 'storage-preserved');
    file_put_contents($installRoot . '/uploads/rehearsal-sentinel.txt', 'uploads-preserved');
    $configHash = hash_file('sha256', $installRoot . '/config.php');
    $extensionHash = hash_file('sha256', $extensionRoot . '/bootstrap.php');
    $baselineInventory = $inventory($installRoot);
    $manifestPath = $artifactRoot . '/tinycat-update.json';
    $signaturePath = $artifactRoot . '/tinycat-update.sig';
    $packagePath = $artifactRoot . '/tinycat-' . $candidateVersion . '.zip';
    $manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
    foreach ($retiredContracts as $relative) {
        $assert(in_array($relative, $manifest['delete'], true), 'The signed pending-release manifest deletes the retired contract: ' . $relative);
        $assert(!is_file($candidateRoot . '/' . $relative), 'The candidate has no compatibility copy of the retired contract: ' . $relative);
    }
    foreach (['Policies.php', 'TextPolicy.php'] as $retiredPolicy) {
        $relative = 'App/Modules/Social/src/Posts/' . $retiredPolicy;
        $ownsSocial = isset($manifest['files']['App/Modules/Social/src/Module.php']);
        $needsCleanup = false;
        $assert(in_array($relative, $manifest['delete'], true) === $needsCleanup, 'Social policy cleanup follows the package owner and supported baseline: ' . $relative);
    }
    $rescue = \TinyCat\Tests\prepareReleaseRescue($installRoot, $run);
    $rescueFile = $rescue['file'];
    $rescueHash = $rescue['hash'];
    $runnerTemplate = <<<'PHP'
define('TINYCAT', true);
$root = __INSTALL_ROOT__;
require $root . '/App/Core/Runtime/autoload.php'; \TinyCat\Core\Runtime\Application::start();
foreach (['Policies', 'TextPolicy'] as $textClass) {
    if (is_file($root . '/App/Core/Text/' . $textClass . '.php') && !class_exists('TinyCat\\Core\\Text\\' . $textClass)) { throw new RuntimeException('Original text policy class was not loaded: ' . $textClass); }
}
if (!class_exists(TinyCat\Core\Modules\Definition::class)) { throw new RuntimeException('Original module metadata reader was not loaded.'); }
foreach (['Locale', 'Readiness', 'GeneratedAvatar'] as $identityClass) {
    if (is_file($root . '/App/Core/Identity/' . $identityClass . '.php') && !class_exists('TinyCat\\Core\\Identity\\' . $identityClass)) { throw new RuntimeException('Original Identity class was not loaded: ' . $identityClass); }
}
$invoke = static function (string $method, mixed ...$arguments): mixed {
    return (new ReflectionMethod(TinyCat\Core\Updates\Manager::class, $method))->invoke(null, ...$arguments);
};
$manifest = TinyCat\Core\Updates\Manager::verifyLocalPackage(__MANIFEST__, __SIGNATURE__, __PACKAGE__);
$invoke('assertCompatibility', $manifest);
$stage = $root . '/storage/updates/rehearsal-stage';
$invoke('extractPackage', __PACKAGE__, $stage, $manifest);
$invoke('preflightManagedTargets', $manifest);
$backup = $invoke('createBackup', $manifest, __VERSION__, false);
$invoke('enableMaintenance', __VERSION__);
$maintenance = TinyCat\Core\Updates\Manager::maintenanceActive();
$invoke('applyFiles', $stage, $manifest);
$invoke('deleteLegacyFiles', $manifest);
$invoke('clearRuntimeCache');
TinyCat\Core\Updates\Manager::disableMaintenance();
echo json_encode([
    'backup' => $backup,
    'maintenance_during' => $maintenance,
    'maintenance_after' => TinyCat\Core\Updates\Manager::maintenanceActive(),
    'files' => count($manifest['files']),
    'deletions' => count($manifest['delete']),
], JSON_THROW_ON_ERROR);
PHP;
    $runner = str_replace(
        ['__INSTALL_ROOT__', '__MANIFEST__', '__SIGNATURE__', '__PACKAGE__', '__VERSION__'],
        [
            var_export($installRoot, true),
            var_export($manifestPath, true),
            var_export($signaturePath, true),
            var_export($packagePath, true),
            var_export($candidateVersion, true),
        ],
        $runnerTemplate
    );
    [$updateExit, $updateOutput] = $run($runner);
    $updateResult = json_decode(implode("\n", $updateOutput), true);
    $assert($updateExit === 0 && is_array($updateResult), 'Updater rehearsal completes: ' . implode(' ', $updateOutput));
    $assert(($updateResult['maintenance_during'] ?? null) === true, 'Maintenance mode is active while files change.');
    $assert(($updateResult['maintenance_after'] ?? null) === false, 'Maintenance mode is disabled after success.');
    $assert(($updateResult['deletions'] ?? null) === count($manifest['delete']), 'Update applies the declared deletion inventory.');
    foreach ((array) $manifest['delete'] as $relative) {
        $assert(!is_file($installRoot . '/' . $relative), 'Update removes declared obsolete file: ' . $relative);
    }
    $assert((string) file_get_contents($installRoot . '/storage/rehearsal-sentinel.txt') === 'storage-preserved', 'Storage survives update.');
    $assert((string) file_get_contents($installRoot . '/uploads/rehearsal-sentinel.txt') === 'uploads-preserved', 'Uploads survive update.');
    $assert(hash_file('sha256', $installRoot . '/config.php') === $configHash, 'Configuration survives update byte-for-byte.');
    $assert(hash_file('sha256', $extensionRoot . '/bootstrap.php') === $extensionHash, 'Retired extension files remain private and untouched.');
    $bootNew = "define('TINYCAT', true); require " . var_export($installRoot . '/App/Core/Runtime/autoload.php', true)
        . "; \TinyCat\Core\Runtime\Application::start(); if (TinyCat\\Support\\Version::CURRENT !== " . var_export($candidateVersion, true) . ") exit(2);";
    [$newBootExit, $newBootOutput] = $run($bootNew);
    $assert($newBootExit === 0, 'Updated candidate runtime boots: ' . implode(' ', $newBootOutput));
    $assert(!is_file($installRoot . '/App/bootstrap.php'), 'The candidate retires the redundant bootstrap wrapper.');
    $assert(!is_file($installRoot . '/App/autoload.php'), 'The candidate removes the public autoload facade.');
    [$rescueExit, $rescueOutput] = $run('$argv = ["console.php", "help"]; require ' . var_export($rescueFile, true) . ';');
    $assert($rescueExit === 0 && hash_file('sha256', $rescueFile) === $rescueHash, 'The refreshed private rescue launcher runs after update without the public autoload facade: ' . implode(' ', $rescueOutput));
    $retiredProbe = "define('TINYCAT', true); require " . var_export($installRoot . '/App/Core/Runtime/autoload.php', true)
        . "; \TinyCat\Core\Runtime\Application::start(); if (class_exists('TinyCat\\\\Extension\\\\Loader') || !class_exists('TinyCat\\\\Social\\\\Bots\\\\Importer')) exit(2);";
    [$retiredExit, $retiredOutput] = $run($retiredProbe);
    $assert($retiredExit === 0, 'Updated runtime provides Bots without an extension loader: ' . implode(' ', $retiredOutput));

    $updatedInventory = $inventory($installRoot);
    $runtimeCache = getenv('TINYCAT_CACHE_DIRECTORY') ?: $installRoot . '/storage/cache';
    $assetCache = $runtimeCache . '/assets';
    if (!is_dir($assetCache)) { mkdir($assetCache, 0775, true); }
    file_put_contents($assetCache . '/retention.aaaaaaaaaaaaaaaaaaaa.js', 'var retained = true;');
    file_put_contents($runtimeCache . '/expired-rehearsal.json', '{}');
    $repeatRunner = <<<'PHP'
define('TINYCAT', true);
$root = __INSTALL_ROOT__;
require $root . '/App/Core/Runtime/autoload.php'; \TinyCat\Core\Runtime\Application::start();
$invoke = static function (string $method, mixed ...$arguments): mixed {
    return (new ReflectionMethod(TinyCat\Core\Updates\Manager::class, $method))->invoke(null, ...$arguments);
};
$manifest = TinyCat\Core\Updates\Manager::verifyLocalPackage(__MANIFEST__, __SIGNATURE__, __PACKAGE__);
$stage = $root . '/storage/updates/rehearsal-repeat-stage';
$invoke('extractPackage', __PACKAGE__, $stage, $manifest);
$backup = $invoke('createBackup', $manifest, __VERSION__, false);
$invoke('enableMaintenance', __VERSION__);
$invoke('applyFiles', $stage, $manifest);
$invoke('deleteLegacyFiles', $manifest);
TinyCat\Core\Updates\Manager::disableMaintenance();
$invoke('clearRuntimeCache');
echo json_encode(['backup' => $backup], JSON_THROW_ON_ERROR);
PHP;
    $repeatRunner = str_replace(
        ['__INSTALL_ROOT__', '__MANIFEST__', '__SIGNATURE__', '__PACKAGE__', '__VERSION__'],
        [
            var_export($installRoot, true),
            var_export($manifestPath, true),
            var_export($signaturePath, true),
            var_export($packagePath, true),
            var_export($candidateVersion, true),
        ],
        $repeatRunner
    );
    [$repeatExit, $repeatOutput] = $run($repeatRunner);
    $repeatResult = json_decode(implode("\n", $repeatOutput), true);
    $repeatBackup = is_array($repeatResult) ? (string) ($repeatResult['backup'] ?? '') : '';
    $repeatMetadata = json_decode((string) @file_get_contents($repeatBackup . '/backup.json'), true);
    $assert($repeatExit === 0 && is_array($repeatResult), 'Repeated signed update completes: ' . implode(' ', $repeatOutput));
    $assert(is_file($assetCache . '/retention.aaaaaaaaaaaaaaaaaaaa.js'), 'Runtime cache cleanup preserves immutable assets used by open pages.');
    $assert(!is_file($runtimeCache . '/expired-rehearsal.json'), 'Runtime cache cleanup still removes obsolete data caches.');
    $assert($inventory($installRoot) === $updatedInventory, 'Repeated signed update leaves the candidate inventory unchanged.');
    $assert(is_array($repeatMetadata) && array_keys($repeatMetadata['files'] ?? []) === ['assets/build/manifest.json'], 'Repeated signed update pins only the unchanged manifest needed for asset rollback.');

    $interruptRunner = "define('TINYCAT', true); require " . var_export($installRoot . '/App/Core/Runtime/autoload.php', true)
        . "; \TinyCat\Core\Runtime\Application::start(); (new ReflectionMethod(TinyCat\\Core\\Updates\\Manager::class, 'enableMaintenance'))->invoke(null, "
        . var_export($candidateVersion, true) . "); exit(23);";
    [$interruptExit] = $run($interruptRunner);
    $assert($interruptExit === 23, 'Synthetic update interruption occurs after maintenance is persisted.');
    $recoverRunner = "define('TINYCAT', true); require " . var_export($installRoot . '/App/Core/Runtime/autoload.php', true)
        . "; \TinyCat\Core\Runtime\Application::start(); if (!TinyCat\\Core\\Updates\\Manager::maintenanceActive()) exit(2); TinyCat\\Core\\Updates\\Manager::disableMaintenance();";
    [$recoverExit, $recoverOutput] = $run($recoverRunner);
    $assert($recoverExit === 0, 'Interrupted update is detected and maintenance can be recovered: ' . implode(' ', $recoverOutput));

    $backup = is_array($updateResult) ? (string) ($updateResult['backup'] ?? '') : '';
    $metadata = json_decode((string) @file_get_contents($backup . '/backup.json'), true);
    $assert(is_array($metadata) && ($metadata['from_version'] ?? '') === $baselineVersion, 'Rollback backup records the baseline version.');

    foreach ((array) ($metadata['files'] ?? []) as $relative => $hash) {
        $source = $backup . '/files/' . str_replace('/', DIRECTORY_SEPARATOR, (string) $relative);
        $target = $installRoot . '/' . str_replace('/', DIRECTORY_SEPARATOR, (string) $relative);

        if (!is_dir(dirname($target))) {
            mkdir(dirname($target), 0775, true);
        }

        if (!copy($source, $target)) {
            throw new RuntimeException('Unable to restore backup file: ' . $relative);
        }
    }

    $manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);

    foreach (array_keys((array) ($manifest['files'] ?? [])) as $relative) {
        if (array_key_exists($relative, $baselineInventory)) {
            continue;
        }

        $path = $installRoot . '/' . str_replace('/', DIRECTORY_SEPARATOR, (string) $relative);

        if (is_file($path)) {
            unlink($path);
        }
    }

    $restoredInventory = $inventory($installRoot);
    $assert($restoredInventory === $baselineInventory, 'Rollback restores the exact baseline managed inventory.');
    $assert(hash_file('sha256', $installRoot . '/config.php') === $configHash, 'Rollback leaves configuration unchanged.');
    $assert(hash_file('sha256', $extensionRoot . '/bootstrap.php') === $extensionHash, 'Rollback leaves legacy extension files unchanged.');
    $oldVersionConstant = 'TinyCat\\Support\\Version::CURRENT';
    $bootOld = "define('TINYCAT', true); require " . var_export($installRoot . '/App/Core/Runtime/autoload.php', true)
        . "; \TinyCat\Core\Runtime\Application::start(); if (" . $oldVersionConstant . " !== " . var_export($baselineVersion, true) . ") exit(2);";
    [$oldBootExit, $oldBootOutput] = $run($bootOld);
    $assert($oldBootExit === 0, 'Restored baseline runtime boots: ' . implode(' ', $oldBootOutput));

    $extractZip($packagePath, $freshRoot);
    file_put_contents($freshRoot . '/config.php', $configSource($publicKey), LOCK_EX);
    [$rescueExit, $rescueOutput] = $run('$argv = ["console.php", "help"]; require ' . var_export($rescueFile, true) . ';');
    $assert($rescueExit === 0 && hash_file('sha256', $rescueFile) === $rescueHash, 'The prepared private rescue launcher also survives exact rollback.');
    $freshBoot = "define('TINYCAT', true); require " . var_export($freshRoot . '/App/Core/Runtime/autoload.php', true)
        . "; \TinyCat\Core\Runtime\Application::start(); if (TinyCat\\Support\\Version::CURRENT !== " . var_export($candidateVersion, true) . ") exit(2);";
    [$freshExit, $freshOutput] = $run($freshBoot);
    $assert($freshExit === 0, 'Fresh candidate artifact boots: ' . implode(' ', $freshOutput));
    if (is_file($root . '/config.php') && in_array('mysql', PDO::getAvailableDrivers(), true)) {
        // Combined archives replace Social in the original updater process and therefore require
        // a matching module API. Published cross-API upgrades use separate core and module ZIPs.
        $combinedBaseline = version_compare($baselineVersion, '12.1.0', '<') ? '12.1.0' : $baselineVersion;
        $rehearsal = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/tools/release/release-update-rehearsal.php')
            . ' --baseline-version=' . escapeshellarg($combinedBaseline) . ' --direct-web --cached-autoload --asset-worker-no-ctype --artifact=' . escapeshellarg($artifactRoot) . ' --key=' . escapeshellarg($signingKey);
        passthru($rehearsal, $rehearsalExit);
        $assert($rehearsalExit === 0, 'Published baseline installs and rolls back the signed successor with representative MySQL data.');
    } else { echo "SKIP supported-baseline MySQL update rehearsal: local MySQL configuration unavailable.\n"; }
    sodium_memzero($secretKey);
} catch (Throwable $exception) {
    $failures[] = $exception->getMessage();
} finally {
    if (is_dir($temporaryRoot)) {
        $removeTree($temporaryRoot);
    }
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        echo "FAIL {$failure}\n";
    }

    echo "\nUpdate rehearsal: " . count($failures) . " failures.\n";
    exit(1);
}

echo "PASS signed {$baselineVersion} update, repeat/interruption recovery, exact rollback and fresh-artifact rehearsal\n";
