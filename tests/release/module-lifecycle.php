<?php
declare(strict_types=1);

require_once __DIR__ . '/../support/mysql.php';

// Real signed products and fresh PHP workers; the developer's DB/config/storage are never targets.
$source = dirname(__DIR__, 2);
require_once $source . '/tests/support/execution.php';
require_once $source . '/App/Core/Support/Version.php';
[$major, $minor, $patch] = array_map('intval', explode('.', \TinyCat\Support\Version::MINIMUM_UPDATE));
$versions = array_map(static fn (int $offset): string => $major . '.' . $minor . '.' . ($patch + $offset), range(0, 3));
$workspace = sys_get_temp_dir() . '/tinycat-distribution-' . bin2hex(random_bytes(10));
$checks = 0;
$assert = static function (bool $value, string $message) use (&$checks): void { $checks++; if (!$value) { throw new RuntimeException($message); } };
$copy = static function (string $from, string $to) use (&$copy): void {
    if (is_file($from)) { if (!is_dir(dirname($to))) { mkdir(dirname($to), 0700, true); } copy($from, $to); return; }
    if (!is_dir($to)) { mkdir($to, 0700, true); }
    foreach (scandir($from) ?: [] as $name) { if ($name !== '.' && $name !== '..' && !is_link($from . '/' . $name)) { $copy($from . '/' . $name, $to . '/' . $name); } }
};
$run = static function (array $command, string $directory, string $input = '', array $environment = []): array {
    $label = basename((string) $command[1]);
    if (in_array($label, ['Console.php', 'console.php'], true) && preg_match('/^[a-z][a-z-]*$/D', (string) ($command[2] ?? '')) === 1) { $label .= '/' . $command[2]; }
    return \TinyCatTests\Execution::measure('worker/' . $label, static function () use ($command, $directory, $input, $environment): array {
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $directory, array_merge(getenv(), $environment));
        if (!is_resource($process)) { throw new RuntimeException('Cannot start distribution fixture worker.'); }
        fwrite($pipes[0], $input); fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); $errors = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
        return [proc_close($process), (string) $output, (string) $errors];
    });
};
$http = null;
try {
    mkdir($workspace, 0700);
    $candidate = $workspace . '/source';
    foreach (['App', 'assets', 'tools'] as $directory) { $copy($source . '/' . $directory, $candidate . '/' . $directory); }
    foreach (['index.php', 'scheduled-tasks.php', '.htaccess', 'README.md', 'LICENSE'] as $file) { $copy($source . '/' . $file, $candidate . '/' . $file); }
    // This fixture exercises deployment state, not the complete translation
    // matrix. Keep two real locales; translation/package groups cover all twelve.
    $resolvedCandidate = realpath($candidate); $resolvedWorkspace = realpath($workspace);
    if ($resolvedCandidate === false || $resolvedWorkspace === false || $resolvedCandidate !== $resolvedWorkspace . DIRECTORY_SEPARATOR . 'source') { throw new RuntimeException('Unsafe lifecycle fixture source.'); }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($resolvedCandidate . '/App', FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->isFile() && $file->getExtension() === 'json' && in_array(basename($file->getPath()), ['lang', 'emails'], true)
            && !in_array($file->getFilename(), ['en.json', 'cs.json'], true)) { unlink($file->getPathname()); }
    }
    $assert(array_map(basename(...), glob($candidate . '/App/Core/Support/lang/*.json') ?: []) === ['cs.json', 'en.json'], 'Lifecycle fixture retains source and alternate locales.');
    foreach (['App/Core/Support/compiled', 'assets/build'] as $generated) {
        $path = $candidate . '/' . $generated;
        $resolvedGenerated = realpath($path); $resolvedWorkspace = realpath($workspace);
        if ($resolvedGenerated !== false && ($resolvedWorkspace === false || !str_starts_with($resolvedGenerated, $resolvedWorkspace . DIRECTORY_SEPARATOR . 'source' . DIRECTORY_SEPARATOR))) { throw new RuntimeException('Unsafe generated fixture path.'); }
        if (is_dir($path)) { foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $file) { $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname()); } rmdir($path); }
    }
    $fixture = $source . '/tests/fixtures/modules/lifecycle';
    $makeModule = static function (string $short, int $version, array $requires) use ($candidate, $fixture): void {
        $id = 'fixture.' . $short; $namespace = 'Lifecycle' . ucfirst($short); $table = 'lifecycle_' . $short;
        $root = $candidate . '/App/Modules/' . ucfirst($short);
        foreach (['src', 'migrations', 'lang', 'assets'] as $directory) { if (!is_dir($root . '/' . $directory)) { mkdir($root . '/' . $directory, 0700, true); } }
        file_put_contents($root . '/src/Module.php', strtr((string) file_get_contents($fixture . '/Module.php.tpl'), ['@@NAMESPACE@@' => $namespace, '@@ID@@' => $id, '@@SHORT@@' => $short, '@@TABLE@@' => $table, '@@VERSION@@' => (string) $version]));
        file_put_contents($root . '/module.json', json_encode(['format' => 2, 'coreApi' => 3, 'id' => $id, 'httpNamespace' => 'fixture-' . $short, 'namespace' => 'TinyCat\\Modules\\' . $namespace . '\\', 'requires' => $requires,
            'providers' => ['routes', 'schema', 'contributions']], JSON_THROW_ON_ERROR));
        file_put_contents($root . '/migrations/1.php', '<?php return static function (PDO $pdo): void { $id = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === \'mysql\' ? \'INTEGER PRIMARY KEY AUTO_INCREMENT\' : \'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY\'; $pdo->exec(\'CREATE TABLE ' . $table . ' (id \' . $id . \', body TEXT NOT NULL, ticks INTEGER NOT NULL DEFAULT 0)\'); };');
        if ($version >= 2) { file_put_contents($root . '/migrations/2.php', '<?php return static function (PDO $pdo): void { $pdo->exec(\'ALTER TABLE ' . $table . ' ADD COLUMN revision INTEGER NOT NULL DEFAULT 2\'); };'); }
        if ($version >= 3) { file_put_contents($root . '/migrations/3.php', '<?php return static function (PDO $pdo): void { $pdo->exec(\'ALTER TABLE ' . $table . ' ADD COLUMN revision_three INTEGER NOT NULL DEFAULT 3\'); };'); }
        if ($version >= 4) { file_put_contents($root . '/migrations/4.php', '<?php return static function (PDO $pdo): void { $pdo->exec(\'CREATE TABLE failed_migration (id INTEGER)\'); throw new RuntimeException(\'Injected migration failure\'); };'); }
        file_put_contents($root . '/migrations/historical-fixture.php', '<?php throw new RuntimeException("Unreferenced source must not ship");');
        $relative = 'App/Modules/' . ucfirst($short) . '/assets/';
        file_put_contents($root . '/assets/module.json', json_encode([['routes' => ['public'], 'entries' => [$relative . 'index.js'], 'styles' => [$relative . 'style.css'], 'components' => [], 'translations' => [$table . '.title']]], JSON_THROW_ON_ERROR));
        file_put_contents($root . '/assets/index.js', 'window.lifecycle' . ucfirst($short) . 'Loaded = true;');
        file_put_contents($root . '/assets/style.css', '.lifecycle-' . $short . ' { color: inherit; }');
        if ($short === 'addon') {
            $component = $version === 1 ? 'retired' : 'replacement';
            file_put_contents($root . '/assets/components.json', "{\n  \"fixture/" . $component . "\": {\"tag\": \"span\", \"children\": [\"Package extension\"]}\n}\n");
            $extension = $root . '/assets/component-extensions.json';
            if ($version === 1) { file_put_contents($extension, json_encode([['target' => 'scheduler/run-detail', 'component' => 'fixture/retired']], JSON_THROW_ON_ERROR)); }
            elseif (is_file($extension)) { unlink($extension); }
        }
        foreach (glob($candidate . '/App/Core/Support/lang/*.json') ?: [] as $language) { $locale = basename($language); file_put_contents($root . '/lang/' . $locale, json_encode([$table => ['title' => 'Selected ' . $short]], JSON_THROW_ON_ERROR)); }
    };
    $makeModule('notes', 1, ['tinycat.accounts']); $makeModule('reports', 1, ['fixture.notes']);
    $base = [];
    $selection = ['fixture.notes' => 'App/Modules/Notes/module.json', 'fixture.reports' => 'App/Modules/Reports/module.json'];
    file_put_contents($candidate . '/App/modules.php', '<?php return ' . var_export($selection, true) . ';');
    $pair = sodium_crypto_sign_keypair(); $secret = sodium_crypto_sign_secretkey($pair); $public = sodium_crypto_sign_publickey($pair);
    $key = $workspace . '/signing.key'; file_put_contents($key, base64_encode($secret));
    $build = static function (string $version, string $output, bool $fresh = false) use ($run, $candidate, $key, $base, $assert): void {
        // Only these variants are consumed: the initial installation and three successive updates.
        $command = [PHP_BINARY, $candidate . '/tools/release/build-update.php', '--version=' . $version, '--assembly=source', '--product=fixture.lifecycle', ($base === [] ? '--active' : '--active=' . implode(',', $base)), '--allow-dirty', '--output=' . $output . ($fresh ? '/install' : '/update'), '--key=' . $key];
        if ($fresh) { $command[] = '--fresh-install'; }
        [$exit, $text, $error] = $run($command, $candidate);
        $assert($exit === 0, 'Signed fixture product build: ' . $text . $error);
        $kind = $fresh ? 'install' : 'update';
        $directory = $output . '/' . $kind;
        $manifest = json_decode((string) file_get_contents($directory . '/fixture.lifecycle-' . $kind . '.json'), true, 512, JSON_THROW_ON_ERROR);
        $helper = 'App/Core/Installation/configuration-windows.ps1';
        $assert(isset($manifest['files'][$helper]) && $manifest['files'][$helper] === hash_file('sha256', $candidate . '/' . $helper), 'Signed ' . $kind . ' manifest includes the exact Windows configuration helper.');
        $zip = new ZipArchive();
        $assert($zip->open($directory . '/' . $manifest['package']) === true, 'Open the existing signed ' . $kind . ' ZIP for helper verification.');
        try {
            $inventory = json_decode((string) $zip->getFromName('assets/build/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
            $locales = array_keys($inventory['clients']['/']['catalogs'] ?? []); sort($locales);
            $assert($locales === ['cs', 'en'], 'Each signed lifecycle generation serves both fixture locales.');
            $bytes = $zip->getFromName($helper);
            $assert(is_string($bytes) && hash_equals($manifest['files'][$helper], hash('sha256', $bytes)), 'Signed ' . $kind . ' ZIP contains the helper bytes declared by its manifest.');
        } finally { $zip->close(); }
    };
    $initialVersionFile = $candidate . '/App/Core/Support/Version.php';
    file_put_contents($initialVersionFile, preg_replace("/CURRENT = '[^']+'/", "CURRENT = '" . $versions[0] . "'", (string) file_get_contents($initialVersionFile)));
    $build($versions[0], $workspace . '/v1', true);
    $installManifest = json_decode((string) file_get_contents($workspace . '/v1/install/fixture.lifecycle-install.json'), true, 512, JSON_THROW_ON_ERROR);
    $assert($installManifest['distribution']['product'] === 'fixture.lifecycle' && $installManifest['minimum_version'] === $versions[0], 'Signed identity prevents old updaters from applying module packages');
    $assert($installManifest['migrations'] === [] && !isset($installManifest['files']['App/Modules/Social/src/Module.php']) && isset($installManifest['files']['App/Core/Settings/Store.php']) && isset($installManifest['files']['App/Modules/Notes/src/Module.php']), 'fixture product package contains only available product owners, including inactive modules');
    $assert(isset($installManifest['files']['scheduled-tasks.php']) && isset($installManifest['files']['App/Console.php']), 'fixture product has a working production CLI instead of a missing social scheduler');
    $root = $workspace . '/installation'; mkdir($root, 0700);
    $zip = new ZipArchive(); $zip->open($workspace . '/v1/install/' . $installManifest['package']); $zip->extractTo($root); $zip->close();
    // Failure-injection cases below assert technical diagnostics explicitly.
    $config = ['app' => ['debug' => 'on'], 'database' => tinycat_test_database_config($root . '/database.database.json'), 'cache' => ['directory' => $root . '/storage/cache'], 'updates' => ['public_key' => base64_encode($public)], 'i18n' => ['locale' => 'en']];
    file_put_contents($root . '/config.php', '<?php return ' . var_export($config, true) . ';'); $configHash = hash_file('sha256', $root . '/config.php');
    $entry = $root . '/App/Console.php';
    $console = static function (array $args, string $input = '') use ($run, $root, &$entry): array { return $run([PHP_BINARY, $entry, ...$args], $root, $input); };
    $administrator = json_encode(['username' => 'distribution_admin', 'password' => 'Module-Regression-42', 'password_confirm' => 'Module-Regression-42', 'locale' => 'en'], JSON_THROW_ON_ERROR);
    [$exit, $text, $error] = $console(['install'], $administrator); $assert($exit === 0, 'Fresh artifact CLI installation: ' . $text . $error);
    [$exit, $text, $error] = $console(['rescue']); $assert($exit === 0 && is_file($root . '/storage/updates/console.php'), 'Private rescue launcher is available without dev tools: ' . $text . $error);
    $entry = $root . '/storage/updates/console.php';
    foreach (['App/distribution.json', 'App/module-packages.json'] as $metadataFile) {
        $path = $root . '/' . $metadataFile;
        $original = is_file($path) ? file_get_contents($path) : null;
        file_put_contents($path, '{broken');
        [$exit] = $console(['help']); $assert($exit === 0, 'Help remains available with corrupt ' . $metadataFile);
        [$exit] = $console(['rescue']); $assert($exit === 0, 'Rescue remains available with corrupt ' . $metadataFile);
        [$exit] = $console(['status']); $assert($exit !== 0, 'Normal status rejects corrupt ' . $metadataFile);
        if ($original === null) { unlink($path); } else { file_put_contents($path, $original); }
    }
    $pdo = \tinycat_test_database($root . '/database.database.json');
    $assert(!is_file($root . '/App/Modules/Notes/migrations/historical-fixture.php') && !is_file($root . '/App/Modules/Reports/migrations/historical-fixture.php'), 'Signed product excludes unreferenced migration fixtures from selected owners');
    $assert(count($pdo->query("SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'")->fetchAll()) === 7, 'Fresh signed fixture product creates exactly its declared tables: ' . implode(', ', $pdo->query("SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN)));
    $assert(password_verify('Module-Regression-42', (string) $pdo->query('SELECT password FROM users')->fetchColumn()), 'CLI uses the shared account password writer');

    $schemaHistory = $pdo->query('SELECT * FROM migrations ORDER BY kind, stream, migration')->fetchAll(PDO::FETCH_ASSOC);
    $pdo->exec("CREATE TABLE module_installations (module_id VARCHAR(190) PRIMARY KEY, version INTEGER NOT NULL, status VARCHAR(20) NOT NULL)");
    $pdo->exec("INSERT INTO module_installations SELECT stream, MAX(sequence), 'ready' FROM migrations WHERE kind='schema' GROUP BY stream");
    $pdo->exec("UPDATE module_installations SET status='failed' WHERE module_id='tinycat.accounts'");
    [$exit] = $console(['upgrade']);
    $assert($exit !== 0 && !is_file($root . '/storage/maintenance.json'), 'A failed legacy schema operation is refused before deployment admission');
    $pdo->exec("UPDATE module_installations SET status='ready' WHERE module_id='tinycat.accounts'");
    [$exit, $text, $error] = $console(['upgrade']);
    $assert($exit !== 0 && str_contains($text . $error, '9.0.5') && !is_file($root . '/storage/maintenance.json'), 'Even consistent duplicate state requires completing original 9.0.5 before admission');
    $assert($pdo->query('SELECT * FROM migrations ORDER BY kind, stream, migration')->fetchAll(PDO::FETCH_ASSOC) === $schemaHistory, 'Rejected prerequisite preserves the exact journal');
    $assert((int) $pdo->query('SELECT COUNT(*) FROM module_installations')->fetchColumn() > 0, 'Rejected prerequisite preserves old state');
    // Isolated fixture models retirement already completed by original 9.0.5.
    $pdo->exec('DROP TABLE module_installations');
    [$exit, $text, $error] = $console(['upgrade']);
    $assert($exit === 0, 'Completed retirement admits deployment: ' . $text . $error);

    $assert($pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'site.public_enabled'")->fetchColumn() === '0', 'Fresh signed products keep public presentation disabled until explicitly enabled');
    $publicSetup = 'define("TINYCAT", true); require ' . var_export($root . '/App/Core/Runtime/autoload.php', true) . '; \\TinyCat\\Core\\Settings\\Store::setSetting("site.public_enabled", true, "bool", "site");';
    [$exit, $text, $error] = $run([PHP_BINARY, '-r', $publicSetup], $root);
    $assert($exit === 0, 'Public asset lifecycle scenarios explicitly enable the website: ' . $text . $error);
    [$exit] = $console(['install'], $administrator); $assert($exit !== 0 && (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 1, 'Fresh installer refuses to adopt existing data');
    $packagePhase = 'install'; require $fixture . '/package-cases.php';
    [$exit] = $console(['deactivate', 'tinycat.accounts']); $assert($exit !== 0, 'Required product modules cannot be disabled');
    [$exit] = $console(['activate', 'fixture.unknown']); $assert($exit !== 0, 'An unknown capability blocks activation before DDL');
    $socket = stream_socket_server('tcp://127.0.0.1:0', $socketError, $socketMessage);
    if ($socket === false) { throw new RuntimeException('Cannot allocate fixture HTTP port.'); }
    $address = stream_socket_get_name($socket, false); fclose($socket);
    $startHttp = static function () use ($address, $root, $fixture, $workspace) {
        $worker = proc_open([PHP_BINARY, '-S', $address, '-t', $root, $fixture . '/worker.php'], [0 => ['pipe', 'r'], 1 => ['file', $workspace . '/http.log', 'a'], 2 => ['file', $workspace . '/http.log', 'a']], $httpPipes, $root, array_merge(getenv(), ['TINYCAT_DISTRIBUTION_ROOT' => $root]));
        if (!is_resource($worker)) { throw new RuntimeException('Cannot start product HTTP worker.'); }
        fclose($httpPipes[0]);
        for ($attempt = 0; $attempt < 100; $attempt++) {
            $probe = @stream_socket_client('tcp://' . $address, $socketError, $socketMessage, 0.1);
            if (is_resource($probe)) { fclose($probe); return $worker; }
            usleep(50000);
        }
        proc_terminate($worker); proc_close($worker);
        throw new RuntimeException('Product HTTP worker did not start.');
    };
    $http = $startHttp();
    $request = static function (string $path) use ($address): array {
        $curl = curl_init('http://' . $address . $path);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30]);
        $body = curl_exec($curl); $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE); curl_close($curl);
        return [$status, is_string($body) ? $body : ''];
    };
    [$status] = $request('/api/fixture-notes'); $assert($status === 404, 'Inactive module exposes no HTTP API');
    [$exit, $text, $error] = $console(['activate', 'fixture.reports']); $assert($exit === 0, 'Module activation installs immutable migrations: ' . $text . $error);
    [$exit, $text, $error] = $run([PHP_BINARY, $fixture . '/prepared-worker.php', $root], $root);
    $assert($exit === 0, 'A new process reads the prepared generation after lifecycle finalization despite mismatched signed inventory: ' . $text . $error);
    $body = "Unicode 🐈; quotes ' and \" and\nnewlines";
    $insert = $pdo->prepare('INSERT INTO lifecycle_notes(body) VALUES (?)'); $insert->execute([$body]);
    [$status, $json] = $request('/api/fixture-notes'); $assert($status === 200 && str_contains($json, 'Unicode'), 'Activation registers the real authorized product API');
    [$status, $html] = $request('/fixture-notes'); $assert($status === 200 && str_contains($html, 'Selected notes'), 'Activation adds module-owned translations');
    [$status, $html] = $request('/fixture-notes'); $assert($status === 200, 'fixture product public HTTP boot remains ready after optional activation');
    $assert(preg_match_all('~(?:src|href)="(/assets/build/[^"?]+)~', $html, $assetMatches) > 0, 'Changed selection receives its rebuilt canonical assets');
    $delivered = '';
    foreach ($assetMatches[1] as $url) { [$assetStatus, $asset] = $request(html_entity_decode($url)); $assert($assetStatus === 200, 'Selected build asset is served'); $delivered .= $asset; }
    $assert(str_contains($delivered, 'lifecycleNotesLoaded'), 'Activated module JavaScript is delivered');
    [$exit, $text, $error] = $console(['task', 'fixture.notes.tick']); $assert($exit === 0 && (int) $pdo->query('SELECT ticks FROM lifecycle_notes')->fetchColumn() === 1, 'Activated scheduled contribution runs through the shared CLI: ' . $text . $error);
    $assert((int) $pdo->query("SELECT COUNT(*) FROM scheduler_runs WHERE task = 'fixture.notes.tick' AND status = 'completed' AND finished_at IS NOT NULL")->fetchColumn() === 1, 'CLI records persistent core execution history without Scheduler');
    [$exit] = $console(['task', 'fixture.notes.tick', '--unknown=1']);
    $assert($exit !== 0 && (int) $pdo->query('SELECT COUNT(*) FROM scheduler_runs')->fetchColumn() === 1, 'Invalid task options fail before creating a run');

    [$exit] = $console(['deactivate', 'fixture.notes']); $assert($exit !== 0, 'Active dependents block deactivation');
    [$exit, $text, $error] = $console(['deactivate', 'fixture.reports', 'fixture.notes']); $assert($exit === 0 && $pdo->query('SELECT body FROM lifecycle_notes')->fetchColumn() === $body, 'Deactivation retains data and schema history: ' . $text . $error);
    [$exit] = $console(['task', 'fixture.notes.tick']); $assert($exit !== 0 && (int) $pdo->query('SELECT ticks FROM lifecycle_notes')->fetchColumn() === 1, 'Inactive contributions cannot execute');
    [$status] = $request('/api/fixture-notes'); $assert($status === 404, 'Deactivation removes HTTP routes on the next request');
    proc_terminate($http); proc_close($http); $http = null;
    echo "PASS activation, assets and deactivation HTTP checks; HTTP worker stopped\n";
    $state = json_decode((string) file_get_contents($root . '/storage/deployment.json'), true, 512, JSON_THROW_ON_ERROR);
    $assert(!in_array('fixture.notes', $state['active'], true) && in_array('fixture.notes', $state['installed'], true), 'Activation and installation are separate states');
    $pdo->exec("INSERT INTO users(id, username, password, role, status) VALUES (2, 'deletion_fixture', 'fixture', 'user', 'active')");
    [$exit, $text, $error] = $run([PHP_BINARY, $fixture . '/delete-worker.php', $root], $root);
    $assert($exit === 0 && is_file($root . '/storage/notes-deleted-2.txt') && is_file($root . '/storage/reports-deleted-2.txt'), 'Inactive installed data owners participate in account deletion: ' . $text . $error);
    // Update inactive data, then activate and update again with the old provider already cached in PHP.
    $makeModule('notes', 2, ['tinycat.accounts']);
    $retired = ['App/Core/obsolete-fixture.php', 'App/Modules/Notes/obsolete.php', 'App/Modules/Addon/obsolete.php', 'App/Modules/Addon/missing.php'];
    // Exercise the real retired guides using the fixture's supported transition.
    $deletions = json_decode((string) file_get_contents($source . '/tools/release/update-deletions.json'), true, flags: JSON_THROW_ON_ERROR);
    $guides = array_values(array_filter($deletions['12.2.2'], static fn (string $path): bool => str_starts_with($path, 'docs/')));
    sort($guides, SORT_STRING);
    foreach ($guides as $guide) {
        $path = $root . '/' . $guide;
        if (!is_dir(dirname($path))) { mkdir(dirname($path), 0700, true); }
        file_put_contents($path, 'Previous release: ' . $guide);
    }
    file_put_contents($root . '/docs/local.md', 'Local notes');
    file_put_contents($candidate . '/tools/release/update-deletions.json', json_encode([$versions[1] => [...$retired, ...$guides]], JSON_THROW_ON_ERROR));
    foreach (array_slice($retired, 0, 3) as $path) { file_put_contents($root . '/' . $path, '<?php // historical fixture'); }
    $versionFile = $candidate . '/App/Core/Support/Version.php'; $versionSource = (string) file_get_contents($versionFile);
    file_put_contents($versionFile, str_replace("CURRENT = '" . $versions[0] . "'", "CURRENT = '" . $versions[1] . "'", $versionSource));
    $build($versions[1], $workspace . '/v2');
    $cleanupManifest = json_decode((string) file_get_contents($workspace . '/v2/update/fixture.lifecycle-update.json'), true, 512, JSON_THROW_ON_ERROR);
    $assert($cleanupManifest['delete'] === [$retired[0], $retired[1], ...$guides], 'Builder retires core and owned inactive module files, excluding existing and absent independent module paths');
    $foreignCleanup = $cleanupManifest; $foreignCleanup['delete'][] = $retired[3];
    $foreignCleanupJson = json_encode($foreignCleanup, JSON_THROW_ON_ERROR);
    file_put_contents($workspace . '/foreign-cleanup.json', $foreignCleanupJson);
    file_put_contents($workspace . '/foreign-cleanup.sig', base64_encode(sodium_crypto_sign_detached($foreignCleanupJson, $secret)));
    [$exit, $text, $error] = $console(['update', $workspace . '/foreign-cleanup.json', $workspace . '/foreign-cleanup.sig', $workspace . '/v2/update/' . $cleanupManifest['package']]);
    $assert($exit !== 0 && str_contains($error, 'overlaps an independently installed module') && !is_file($root . '/storage/maintenance.json') && is_file($root . '/' . $retired[0]), 'Runtime still rejects signed foreign module deletions even when the target is absent, before any change');
    $update = static function (string $directory) use ($console): array {
        $manifest = json_decode((string) file_get_contents($directory . '/fixture.lifecycle-update.json'), true, 512, JSON_THROW_ON_ERROR);
        return $console(['update', $directory . '/fixture.lifecycle-update.json', $directory . '/fixture.lifecycle-update.sig', $directory . '/' . $manifest['package']]);
    };
    [$exit, $text, $error] = $update($workspace . '/v2/update'); $assert($exit === 0, 'Signed inactive-module update: ' . $text . $error);
    $assert(!is_file($root . '/' . $retired[0]) && !is_file($root . '/' . $retired[1]) && is_file($root . '/' . $retired[2]), 'Update cleans its owned legacy files and preserves independent module files');
    foreach ($guides as $guide) { $assert(!is_file($root . '/' . $guide), 'Overlay retires ' . $guide); }
    $assert(file_get_contents($root . '/docs/local.md') === 'Local notes', 'Unmanaged documentation survives the overlay.');
    $operation = json_decode((string) file_get_contents($root . '/storage/updates/operation.json'), true, flags: JSON_THROW_ON_ERROR);
    [$exit, $text, $error] = $console(['rollback', $operation['backup']]);
    $assert($exit === 0, 'Rollback of documentation retirement: ' . $text . $error);
    foreach ($guides as $guide) { $assert(file_get_contents($root . '/' . $guide) === 'Previous release: ' . $guide, 'Rollback restores ' . $guide); }
    [$exit, $text, $error] = $update($workspace . '/v2/update');
    $assert($exit === 0, 'Reapply signed update after rollback: ' . $text . $error);
    $packagePhase = 'after-core-update'; require $fixture . '/package-cases.php';
    $assert((int) $pdo->query("SELECT MAX(sequence) FROM migrations WHERE kind='schema' AND stream='fixture.notes'")->fetchColumn() === 2 && $pdo->query('SELECT body FROM lifecycle_notes')->fetchColumn() === $body, 'Inactive module migrates without losing data');
    [$exit, $text, $error] = $console(['activate', 'fixture.notes']); $assert($exit === 0, 'Updated inactive module can be activated: ' . $text . $error);
    $makeModule('notes', 3, ['tinycat.accounts']);
    file_put_contents($versionFile, str_replace("CURRENT = '" . $versions[0] . "'", "CURRENT = '" . $versions[2] . "'", $versionSource));
    $build($versions[2], $workspace . '/v3');
    $manifest = json_decode((string) file_get_contents($workspace . '/v3/update/fixture.lifecycle-update.json'), true, 512, JSON_THROW_ON_ERROR);
    [$exit, $text, $error] = $run([PHP_BINARY, $fixture . '/update-worker.php', $root, $workspace . '/v3/update/fixture.lifecycle-update.json', $workspace . '/v3/update/fixture.lifecycle-update.sig', $workspace . '/v3/update/' . $manifest['package']], $root);
    $assert($exit === 0 && (json_decode($text, true)['cached_provider_version'] ?? null) === 2, 'Update uses signed migrations while the old PHP provider is cached: ' . $text . $error);
    $assert((int) $pdo->query('SELECT revision_three FROM lifecycle_notes')->fetchColumn() === 3, 'Cached old provider cannot suppress the next migration');
    [$exit, $text, $error] = $run([PHP_BINARY, $fixture . '/prepared-worker.php', $root, '--source'], $root);
    $assert($exit === 0, 'Fresh updated runtime reads the build made by a fresh worker: ' . $text . $error);
    $http = $startHttp();
    [$status, $html] = $request('/fixture-notes');
    $assert($status === 200 && str_contains($html, 'Selected notes'), 'A fresh HTTP worker renders the current build after a cached-provider update.');
    $assert(preg_match_all('~(?:src|href)="(/assets/build/[^"?]+)~', $html, $assetMatches) > 0, 'Lifecycle delivers current canonical build bundles.');
    foreach ($assetMatches[1] as $url) { [$assetStatus] = $request(html_entity_decode($url)); $assert($assetStatus === 200, 'Fresh build asset exists after old-provider update.'); }
    proc_terminate($http); proc_close($http); $http = null;
    [$exit, $text, $error] = $console(['assets']);
    $assert($exit === 0 && (json_decode($text, true)['assets'] ?? null) === 'built', 'Explicit CLI rebuilds the same canonical inventory: ' . $text . $error);
    [$exit, $text, $error] = $run([PHP_BINARY, $fixture . '/prepared-worker.php', $root], $root);
    $assert($exit === 0, 'Fresh reader consumes the generation actually published by the repair command: ' . $text . $error);
    // A valid signature does not authorize a different product or a fresh-install artifact.
    $foreign = $manifest; $foreign['distribution']['product'] = 'fixture.other';
    $foreignPath = $workspace . '/foreign.json'; $signed = json_encode($foreign, JSON_THROW_ON_ERROR); file_put_contents($foreignPath, $signed); file_put_contents($workspace . '/foreign.sig', base64_encode(sodium_crypto_sign_detached($signed, $secret)));
    [$exit] = $console(['update', $foreignPath, $workspace . '/foreign.sig', $workspace . '/v3/update/' . $manifest['package']]);
    $assert($exit !== 0 && !is_file($root . '/storage/maintenance.json'), 'Cross-product update is rejected before changes');
    [$exit] = $console(['update', $workspace . '/v1/install/fixture.lifecycle-install.json', $workspace . '/v1/install/fixture.lifecycle-install.sig', $workspace . '/v1/install/' . $installManifest['package']]);
    $assert($exit !== 0, 'Fresh-install artifacts cannot overwrite an installed product');
    $stateBytes = file_get_contents($root . '/storage/deployment.json');
    $makeModule('notes', 4, ['tinycat.accounts']);
    file_put_contents($candidate . '/App/Console.php', "\n// New managed CLI entry for recovery regression.\n", FILE_APPEND);
    file_put_contents($versionFile, str_replace("CURRENT = '" . $versions[0] . "'", "CURRENT = '" . $versions[3] . "'", $versionSource));
    $build($versions[3], $workspace . '/v4');
    if (PHP_OS_FAMILY === 'Windows') {
        $replacement = json_decode((string) file_get_contents($workspace . '/v4/update/fixture.lifecycle-update.json'), true, 512, JSON_THROW_ON_ERROR);
        [$exit, $text, $error] = $run([PHP_BINARY, $root . '/App/Console.php', 'update', $workspace . '/v4/update/fixture.lifecycle-update.json', $workspace . '/v4/update/fixture.lifecycle-update.sig', $workspace . '/v4/update/' . $replacement['package']], $root);
        $assert($exit !== 0 && !is_file($root . '/storage/maintenance.json') && (int) $pdo->query("SELECT MAX(sequence) FROM migrations WHERE kind='schema' AND stream='fixture.notes'")->fetchColumn() === 3, 'Windows refuses replacement of a running managed CLI before DB or file changes');
    }
    [$exit, $text, $error] = $update($workspace . '/v4/update');
    $assert($exit !== 0 && str_contains($error, 'Injected migration failure') && is_file($root . '/storage/maintenance.json'), 'Failed migration keeps maintenance and recovery journal: ' . $text . $error);
    [$retryExit] = $console(['upgrade']);
    $assert($retryExit !== 0 && $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='failed_migration'")->fetchColumn() === 'failed_migration', 'The shared operation journal blocks retry after partial DDL without per-stream failure markers');
    $operation = json_decode((string) file_get_contents($root . '/storage/updates/operation.json'), true, 512, JSON_THROW_ON_ERROR);
    [$exit, $text, $error] = $console(['rollback', $operation['backup']]); $assert($exit === 0, 'Failed migration restores the signed previous files and DB: ' . $text . $error);
    $assert(!$pdo->query("SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME= 'failed_migration'")->fetchColumn() && (int) $pdo->query("SELECT MAX(sequence) FROM migrations WHERE kind='schema' AND stream='fixture.notes'")->fetchColumn() === 3, 'Rollback removes partial DDL and restores schema metadata');
    $assert(file_get_contents($root . '/storage/deployment.json') === $stateBytes && $pdo->query('SELECT body FROM lifecycle_notes')->fetchColumn() === $body, 'Rollback restores activation state and retained data byte for byte');
    [$exit, $text, $error] = $run([PHP_BINARY, $fixture . '/prepared-worker.php', $root], $root);
    $assert($exit === 0, 'Fresh rollback runtime can reuse its retained selection-bound generation: ' . $text . $error);
    // An explicit interruption leaves the previous state and a complete recoverable snapshot.
    [$exit] = $run([PHP_BINARY, $fixture . '/interrupt-worker.php', $root], $root); $assert($exit === 23 && is_file($root . '/storage/maintenance.json'), 'Interruption retains maintenance and the operation journal');
    [$exit] = $console(['deactivate', 'fixture.notes']); $assert($exit !== 0, 'Interrupted operations cannot be silently replaced');
    $operation = json_decode((string) file_get_contents($root . '/storage/updates/operation.json'), true, 512, JSON_THROW_ON_ERROR);
    $snapshot = $root . '/storage/updates/backups/' . $operation['backup'] . '/database.sql';
    $snapshotBytes = file_get_contents($snapshot); file_put_contents($snapshot, 'corrupt', FILE_APPEND);
    [$exit] = $console(['rollback', $operation['backup']]);
    $assert($exit !== 0 && $pdo->query("SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME= 'interrupted_module'")->fetchColumn() === 'interrupted_module', 'Corrupt backup is rejected before changing the live DB');
    file_put_contents($snapshot, $snapshotBytes);
    $configBytes = file_get_contents($root . '/config.php');
    $otherConfig = $config; $otherConfig['database'] = tinycat_test_database_config($root . '/other.database.json');
    file_put_contents($root . '/config.php', '<?php return ' . var_export($otherConfig, true) . ';');
    [$exit, $text, $error] = $console(['rollback', $operation['backup']]);
    $assert($exit !== 0 && str_contains($error, 'snapshot destination'), 'Rollback refuses a changed database destination');
    file_put_contents($root . '/config.php', $configBytes);
    $descriptor = file_get_contents($root . '/App/distribution.json');
    $registryPath = $root . '/App/module-packages.json';
    $registry = is_file($registryPath) ? file_get_contents($registryPath) : null;
    file_put_contents($root . '/App/distribution.json', '{broken');
    file_put_contents($registryPath, '{broken');
    [$exit, $text, $error] = $console(['rollback', $operation['backup']]); $assert($exit === 0, 'Interrupted operation restores despite corrupt module metadata: ' . $text . $error);
    file_put_contents($root . '/App/distribution.json', $descriptor);
    if ($registry === null) { unlink($registryPath); } else { file_put_contents($registryPath, $registry); }
    $assert(!$pdo->query("SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME= 'interrupted_module'")->fetchColumn() && $pdo->query('SELECT body FROM lifecycle_notes')->fetchColumn() === $body, 'Rollback removes introduced tables and preserves original bytes');
    $assert(!is_file($root . '/storage/maintenance.json') && hash_file('sha256', $root . '/config.php') === $configHash, 'Recovery clears maintenance and leaves private configuration unchanged');
    require $fixture . '/separation-cases.php';
    require $fixture . '/remote-catalog-cases.php';
    echo "PASS signed product distribution, module activation, inactive upgrades, tasks and recovery ({$checks} checks)\n";
} finally {
    if (is_resource($http)) { proc_terminate($http); proc_close($http); }
    $insert = null; $pdo = null;
    $resolved = realpath($workspace); $temporary = realpath(sys_get_temp_dir());
    if ($resolved !== false && $temporary !== false && str_starts_with($resolved, $temporary . DIRECTORY_SEPARATOR . 'tinycat-distribution-')) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($resolved, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $file) { $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname()); }
        rmdir($resolved);
    }
}
