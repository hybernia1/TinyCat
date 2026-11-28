<?php
declare(strict_types=1);

require_once __DIR__ . '/../../tools/support/workspace.php';

require_once __DIR__ . '/../support/cache-isolation.php';

define('TINYCAT', true);
$root = dirname(__DIR__, 2);
require_once $root . '/App/Core/Runtime/autoload.php'; \TinyCat\Core\Runtime\Application::start();

$temporaryRoot = \TinyCat\Tools\Workspace::directory('tests/tmp') . '/package-artifact-' . bin2hex(random_bytes(6));
$output = $temporaryRoot . '/dist-a';
$repeatedOutput = $temporaryRoot . '/dist-b';
$keyPath = $temporaryRoot . '/signing.key';
$failures = [];
$names = [];
$managedPath = static function (string $path): string {
    $path = str_replace('\\', '/', trim($path));

    if ($path === ''
        || str_starts_with($path, '/')
        || preg_match('~^[A-Za-z]:/~', $path) === 1
        || preg_match('~(?:^|/)\.\.?(/|$)~', $path) === 1
        || preg_match('~^[A-Za-z0-9._-]+(?:/[A-Za-z0-9._-]+)*$~', $path) !== 1
    ) {
        return '';
    }

    return $path;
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

try {
    if (!mkdir($temporaryRoot, 0775, true) && !is_dir($temporaryRoot)) {
        throw new RuntimeException('Unable to create the package test directory.');
    }

    $keyPair = sodium_crypto_sign_keypair();
    $secretKey = sodium_crypto_sign_secretkey($keyPair);
    $publicKey = sodium_crypto_sign_publickey($keyPair);
    file_put_contents($keyPath, base64_encode($secretKey) . "\n", LOCK_EX);
    $version = \TinyCat\Support\Version::CURRENT;
    $command = escapeshellarg(PHP_BINARY)
        . ' ' . escapeshellarg($root . '/tools/release/build-update.php')
        . ' --version=' . escapeshellarg($version)
        . ' --allow-dirty'
        . (in_array('--fresh-install', $argv, true) ? ' --fresh-install' : ' --without-migrations')
        . ' --output=' . escapeshellarg($output)
        . ' --key=' . escapeshellarg($keyPath);
    exec($command . ' 2>&1', $buildOutput, $exitCode);

    if ($exitCode !== 0) {
        throw new RuntimeException('Package builder failed: ' . implode(' ', $buildOutput));
    }

    $unsupportedOutput = [];
    exec($command . ' --minimum-version=8.0.14 2>&1', $unsupportedOutput, $unsupportedExit);
    if ($unsupportedExit === 0 || !str_contains(implode(' ', $unsupportedOutput), 'Minimum update version must be between')) {
        throw new RuntimeException('Package builder must reject unsupported update baselines.');
    }
    exec($command . ' --legacy-upgrade 2>&1', $legacyOutput, $legacyExit);
    if ($legacyExit === 0 || !str_contains(implode(' ', $legacyOutput), 'Legacy upgrades are no longer supported')) {
        throw new RuntimeException('Package builder must reject the retired compatibility transport.');
    }

    $freshInstall = in_array('--fresh-install', $argv, true);
    // Update determinism is already checked against the independent --both build.
    if ($freshInstall) {
        $repeatedCommand = str_replace(
            '--output=' . escapeshellarg($output),
            '--output=' . escapeshellarg($repeatedOutput),
            $command
        );
        exec($repeatedCommand . ' 2>&1', $repeatedBuildOutput, $repeatedExitCode);

        if ($repeatedExitCode !== 0) {
            throw new RuntimeException('Repeated package build failed: ' . implode(' ', $repeatedBuildOutput));
        }
    }
    if (!$freshInstall) {
        $bothOutput = $temporaryRoot . '/both';
        $bothCommand = str_replace('--output=' . escapeshellarg($output), '--output=' . escapeshellarg($bothOutput), $command) . ' --both';
        exec($bothCommand . ' 2>&1', $bothLog, $bothExit);
        if ($bothExit !== 0) { throw new RuntimeException('Combined artifact build failed: ' . implode(' ', $bothLog)); }
        foreach (['update' => 'tinycat-update', 'install' => 'tinycat-install'] as $variant => $manifestName) {
            $json = (string) file_get_contents($bothOutput . '/' . $variant . '/' . $manifestName . '.json');
            $combined = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            $signature = base64_decode(trim((string) file_get_contents($bothOutput . '/' . $variant . '/' . $manifestName . '.sig')), true);
            if (!is_string($signature) || !sodium_crypto_sign_verify_detached($signature, $json, $publicKey)) { throw new RuntimeException('Invalid combined artifact signature.'); }
            if ($variant === 'update' && hash_file('sha256', $output . '/tinycat-' . $version . '.zip') !== $combined['sha256']) {
                $standalone = json_decode((string) file_get_contents($output . '/tinycat-update.json'), true, 512, JSON_THROW_ON_ERROR);
                $changed = array_filter(array_unique([...array_keys($standalone['files']), ...array_keys($combined['files'])]), static fn (string $path): bool => ($standalone['files'][$path] ?? null) !== ($combined['files'][$path] ?? null));
                throw new RuntimeException('Combined update differs from standalone update; changed files: ' . implode(', ', $changed));
            }
            if ($variant === 'install') {
                if ($combined['migrations'] !== [] || $combined['delete'] !== []) { throw new RuntimeException('Combined installer includes update operations.'); }
                $update = json_decode((string) file_get_contents($bothOutput . '/update/tinycat-update.json'), true, 512, JSON_THROW_ON_ERROR);
                $expected = array_filter($update['files'], static fn (string $path): bool => !str_starts_with($path, 'migrations/') && $path !== 'App/Support/Cache.php', ARRAY_FILTER_USE_KEY);
                if ($combined['files'] !== $expected) { throw new RuntimeException('Combined installer file hashes differ.'); }
            }
        }
    }

    $packageName = 'tinycat-' . $version . ($freshInstall ? '-install' : '') . '.zip';
    $manifestName = $freshInstall ? 'tinycat-install' : 'tinycat-update';
    $package = $output . '/' . $packageName;
    $manifestPath = $output . '/' . $manifestName . '.json';
    $signaturePath = $output . '/' . $manifestName . '.sig';
    $repeatedPackage = $repeatedOutput . '/' . $packageName;
    if (!$freshInstall) {
        $publishedHashes = [];
        foreach ([$package, $manifestPath, $signaturePath] as $publishedPath) { $publishedHashes[$publishedPath] = hash_file('sha256', $publishedPath); }
        $previousEpoch = getenv('SOURCE_DATE_EPOCH');
        putenv('SOURCE_DATE_EPOCH=invalid');
        try { exec($command . ' 2>&1', $failedBuildOutput, $failedBuildExit); }
        finally { putenv($previousEpoch === false ? 'SOURCE_DATE_EPOCH' : 'SOURCE_DATE_EPOCH=' . $previousEpoch); }
        if ($failedBuildExit === 0) { throw new RuntimeException('Invalid archive epoch unexpectedly succeeded.'); }
        foreach ($publishedHashes as $publishedPath => $hash) {
            if (hash_file('sha256', $publishedPath) !== $hash) { throw new RuntimeException('Failed build replaced a previously published artifact.'); }
        }
    }
    $manifestJson = (string) file_get_contents($manifestPath);
    $manifest = json_decode($manifestJson, true, 512, JSON_THROW_ON_ERROR);
    $expectedMinimum = \TinyCat\Support\Version::MINIMUM_UPDATE;
    if (($manifest['minimum_version'] ?? null) !== $expectedMinimum) {
        throw new RuntimeException('Package builder must default to the supported update baseline.');
    }
    foreach (array_keys($manifest['files']) as $path) {
        if (str_starts_with($path, 'migrations/') || in_array($path, ['App/Core/Updates/LegacyUpdate.php', 'App/Core/Modules/ProvidesLegacyUpgrade.php', 'App/Support/Cache.php'], true)) {
            throw new RuntimeException('Retired pre-6.0.4 migration transport must not be packaged: ' . $path);
        }
    }
    $signature = base64_decode(trim((string) file_get_contents($signaturePath)), true);

    if (!is_string($signature) || !sodium_crypto_sign_verify_detached($signature, $manifestJson, $publicKey)) {
        $failures[] = 'Generated artifact signature could not be verified.';
    }

    $manifest = json_decode($manifestJson, true, 512, JSON_THROW_ON_ERROR);

    if ($freshInstall && hash_file('sha256', $package) !== hash_file('sha256', $repeatedPackage)) {
        $failures[] = 'Repeated builds from the same source are not byte-identical.';
    }

    if (($manifest['version'] ?? null) !== $version) {
        $failures[] = 'Artifact target version does not match the current release.';
    }

    if (($manifest['migrations'] ?? null) !== []) {
        $failures[] = 'Stage 1 artifact fixture unexpectedly declares migrations.';
    }

    if (in_array('--fresh-install', $argv, true) && ($manifest['delete'] ?? null) !== []) {
        $failures[] = 'Fresh installation artifact unexpectedly declares update deletions.';
    }

    $migrationSources = \TinyCat\Core\Modules\Distribution::migrationSources($manifest['distribution'], $root);
    foreach ($migrationSources['files'] as $path => $_) {
        if (!isset($manifest['files'][$path])) { $failures[] = 'Missing declared executable/fresh source: ' . $path; }
    }
    foreach ($manifest['files'] as $path => $_) {
        if (str_starts_with($path, 'tests/') || !\TinyCat\Core\Modules\Distribution::includes($path, $manifest['distribution'], $migrationSources)) { $failures[] = 'Undeclared historical/test source: ' . $path; }
    }

    $legacyCacheLoader = isset($manifest['files']['App/Support/Cache.php']);
    $needsLegacyCacheLoader = !in_array('--fresh-install', $argv, true) && version_compare($manifest['minimum_version'], '6.0.0-dev.1', '<');
    if ($legacyCacheLoader !== $needsLegacyCacheLoader) {
        $failures[] = 'The legacy cache loader belongs only to updates supporting pre-6 installations.';
    }

    if (!in_array('--fresh-install', $argv, true)) {
        $retiredFiles = json_decode((string) file_get_contents($root . '/tools/release/update-deletions.json'), true, 512, JSON_THROW_ON_ERROR);
        foreach ($retiredFiles as $release => $paths) {
            if (version_compare((string) $release, $manifest['minimum_version'], '<=') || version_compare((string) $release, $version, '>')) { continue; }
            foreach ($paths as $path) {
                if (str_starts_with($path, 'App/Modules/') && !\TinyCat\Core\Modules\Distribution::includes($path, $manifest['distribution'])) {
                    if (in_array($path, $manifest['delete'], true)) { $failures[] = 'Foreign module cleanup: ' . $path; }
                    continue;
                }
                if (!in_array($path, $manifest['delete'], true)) { $failures[] = 'Missing overlay cleanup: ' . $path; }
                if (isset($manifest['files'][$path])) { $failures[] = 'Retired file is still packaged: ' . $path; }
            }
        }
    }
    $archive = new PharData($package);
    $iterator = new RecursiveIteratorIterator($archive);

    foreach ($iterator as $entry) {
        if (!$entry->isFile()) {
            continue;
        }

        $relative = str_replace('\\', '/', substr($entry->getPathname(), strlen('phar://' . $package) + 1));
        $names[] = $relative;

        if ($managedPath($relative) !== $relative) {
            $failures[] = "Unsafe artifact path: {$relative}";
        }

        if (preg_match('~^(?:\.git|\.github|\.work|dist|storage|tests|tools|uploads|vendor)(?:/|$)~', $relative) === 1) {
            $failures[] = "Development or private path in artifact: {$relative}";
        }

        if (in_array('--fresh-install', $argv, true) && str_starts_with($relative, 'migrations/')) {
            $failures[] = "Migration in fresh installation artifact: {$relative}";
        }

        $expectedHash = $manifest['files'][$relative] ?? null;

        if (!is_string($expectedHash) || hash('sha256', (string) $entry->getContent()) !== $expectedHash) {
            $failures[] = "Artifact file hash mismatch: {$relative}";
        }
    }

    sort($names, SORT_STRING);
    if ($manifest['distribution']['legacy'] && !in_array('--fresh-install', $argv, true)
        && !in_array('migrations/20261026_003_scheduler_runs.php', $names, true)
    ) {
        $failures[] = 'Updater bridge must retain authenticated migration files.';
    }
    if (in_array($manifest['distribution']['format'], [3, 4], true)) {
        foreach ($manifest['distribution']['schemas'] as $schema) {
            foreach ([...$schema['migrations'], ...(isset($schema['fresh']) ? [$schema['fresh']] : [])] as $migration) {
                if ($migration['file'] === null) {
                    if ($manifest['distribution']['format'] !== 4 || preg_match('/^[a-f0-9]{64}$/D', $migration['checksum']) !== 1) { $failures[] = 'Archived history requires format 4 and its original checksum.'; }
                    continue;
                }
                if (!in_array($migration['file'], $names, true) || ($manifest['files'][$migration['file']] ?? '') !== $migration['checksum']) { $failures[] = 'Owner migration or schema operation is missing from the signed artifact: ' . $migration['file']; }
            }
        }
    }
    $manifestNames = array_keys((array) ($manifest['files'] ?? []));
    sort($manifestNames, SORT_STRING);

    if ($manifestNames !== $names) {
        $failures[] = 'Manifest and archive file inventories differ.';
    }

    foreach (['composer.json', 'composer.lock', 'phpstan.neon', 'phpstan-baseline.neon', 'config.php'] as $file) {
        if (in_array($file, $names, true)) {
            $failures[] = "Development or private file in artifact: {$file}";
        }
    }

    foreach ($names as $name) {
        if (str_starts_with($name, 'docs/') && !in_array($name, ['docs/reference/api.md', 'docs/operations/updates.md', 'docs/operations/module-deployment.md', 'docs/operations/debugging.md', 'docs/contracts/error-handling.md'], true)) {
            $failures[] = "Internal release evidence in artifact: {$name}";
        }
    }

    foreach (['App/Core/Support/Version.php', 'App/Core/Support/Localization.php', 'App/Core/Updates/Manager.php', 'App/Modules/Social/src/Bots/Importer.php', 'App/Modules/Social/src/Bots/Administration.php', 'App/Modules/Social/src/Bots/Pages.php', 'index.php', 'scheduled-tasks.php', 'docs/reference/api.md', 'docs/operations/updates.md'] as $required) {
        if (!in_array($required, $names, true)) {
            $failures[] = "Required modular runtime file missing from artifact: {$required}";
        }
    }

    foreach ($names as $name) {
        if (str_starts_with($name, 'Extensions/') || in_array($name, ['App/Extension.php', 'Public/admin/extensions.php', 'docs/extensions.md'], true)) {
            $failures[] = 'Retired extension support in artifact: ' . $name;
        }
    }
    foreach (['App/AssetOptimizer.php', 'App/Support/Cache.php', 'App/distribution-target.json', 'App/bootstrap.php'] as $retired) {
        if (in_array($retired, $names, true)) { $failures[] = 'Retired updater bridge or asset optimizer in artifact: ' . $retired; }
    }

    foreach (['App/Core/Http/Api.php', 'App/Core/Http/Request.php', 'App/Core/Http/Response.php', 'App/Core/Http/Validator.php', 'App/Core/Database/Connection.php', 'App/Core/Support/Config.php', 'App/Core/Modules/Module.php', 'App/modules.php', 'App/Core/Ui/assets/runtime/api-client.js', 'App/Core/Ui/assets/runtime/dom.js', 'App/Core/Ui/assets/form-requests.js', 'App/Core/Ui/assets/dialogs.js'] as $required) {
        if (!in_array($required, $names, true)) {
            $failures[] = "Required module infrastructure missing from artifact: {$required}";
        }
    }

    foreach (['App/Modules/Social/src/Module.php', 'App/Modules/Social/src/Profiles/Api.php', 'App/Core/Identity/Avatar.php', 'App/Modules/Social/src/Profiles/Roles.php', 'App/Core/Notifications/ServiceProvider.php', 'App/Core/Notifications/Api.php', 'App/Modules/Social/src/Posts/Api.php', 'App/Modules/Social/src/Posts/ImageStorage.php', 'App/Core/Text/LinkParser.php', 'App/Core/Links/Metadata.php', 'App/Core/Ui/assets/component-builders.js', 'App/Modules/Social/assets/users/controller.js', 'App/Modules/Social/assets/status/controller.js', 'App/Core/Notifications/assets/controller.js'] as $required) {
        if (!in_array($required, $names, true)) { $failures[] = 'Required domain runtime missing: ' . $required; }
    }
    foreach (['App/Core.php', 'App/functions.php', 'App/Api.php', 'App/Bots.php', 'App/BotAdmin.php', 'App/Captcha.php', 'App/Cache.php', 'App/Minifier.php', 'App/SiteIdentity.php', 'App/Sitemap.php', 'App/PackageManager.php', 'App/Notifications.php', 'App/Avatar.php', 'App/UserRoles.php', 'App/StatusImage.php', 'App/StatusLinks.php', 'App/LinkMetadata.php'] as $retired) {
        if (in_array($retired, $names, true)) { $failures[] = 'Moved implementation remains in artifact: ' . $retired; }
    }

    unset($entry, $iterator, $archive);
    if (!$freshInstall) { (require $root . '/tests/fixtures/releases/product-channel-cases.php')($root, $temporaryRoot, $version, $keyPath, $secretKey, $publicKey, $output); }
    sodium_memzero($secretKey);
} catch (Throwable $exception) {
    $failures[] = $exception->getMessage();
} finally {
    if (is_dir($temporaryRoot)) {
        $removeTree($temporaryRoot);
    }
}

if ($failures !== []) {
    foreach (array_unique($failures) as $failure) {
        echo "FAIL {$failure}\n";
    }

    exit(1);
}

echo 'PASS signed monolith artifact boundary (' . count($names) . " runtime files)\n";
