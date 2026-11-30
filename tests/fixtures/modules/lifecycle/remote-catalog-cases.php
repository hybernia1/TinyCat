<?php
declare(strict_types=1);

$remoteDir = $workspace . '/remote-catalog'; mkdir($remoteDir);
$catalogVersion = $major . '.' . $minor . '.' . ($patch + 4);
[$exit, $text, $error] = $run([PHP_BINARY, $candidate . '/tools/release/build-module.php', '--module=App/Modules/Notes', '--version=' . $catalogVersion, '--minimum-core=' . $versions[2], '--output=' . $remoteDir], $candidate);
$assert($exit === 0, 'Build the catalog module fixture: ' . $text . $error);
$zip = $remoteDir . '/fixture.notes-' . $catalogVersion . '.zip';
$url = 'https://raw.githubusercontent.com/example/catalog/catalog.json';
$sigUrl = 'https://raw.githubusercontent.com/example/catalog/catalog.sig';
$zipUrl = 'https://github.com/example/catalog/releases/download/v' . $catalogVersion . '/notes.zip';
$catalogPath = $remoteDir . '/catalog.json'; $signaturePath = $remoteDir . '/catalog.sig';
$record = ['format' => 1, 'modules' => [['id' => 'fixture.notes', 'name' => 'Notes', 'source' => 'Notes/module.json', 'description' => 'Fixture', 'releases' => [['version' => $catalogVersion, 'minimum_core' => $versions[2], 'minimum_php' => '8.4.0', 'url' => $zipUrl, 'sha256' => hash_file('sha256', $zip), 'bytes' => filesize($zip)]]]]];
$publish = static function (array $data) use ($catalogPath, $signaturePath, $secret): void {
    $bytes = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    file_put_contents($catalogPath, $bytes);
    file_put_contents($signaturePath, base64_encode(sodium_crypto_sign_detached("tinycat.module-catalog.v1\n" . $bytes, $secret)));
};
$publish($record);
$workerInput = $remoteDir . '/input.json';
$worker = static function (array $changes = []) use ($run, $fixture, $root, $url, $sigUrl, $zipUrl, $catalogPath, $signaturePath, $zip, $workerInput, $secret, $catalogVersion): array {
    $input = ['root' => $root, 'url' => $url, 'key' => base64_encode(sodium_crypto_sign_publickey_from_secretkey($secret)), 'network' => [$url => $catalogPath, $sigUrl => $signaturePath, $zipUrl => $zip], 'mode' => 'install', 'id' => 'fixture.notes', 'version' => $catalogVersion, 'revision' => str_repeat('0', 64)];
    file_put_contents($workerInput, json_encode(array_replace($input, $changes), JSON_THROW_ON_ERROR));
    return $run([PHP_BINARY, $fixture . '/remote-catalog-worker.php', $workerInput], $root);
};
$getRevision = static function () use ($worker, $assert): string {
    [$exit, $text, $error] = $worker(['mode' => 'read']);
    $assert($exit === 0, 'Read the signed catalog: ' . $text . $error);
    return json_decode($text, true, 32, JSON_THROW_ON_ERROR)['revision'];
};
$revision = $getRevision();
[$exit, $text] = $worker(['mode' => 'read']); $listed = json_decode($text, true, 32, JSON_THROW_ON_ERROR)['items'][0];
$assert($exit === 0 && $listed['action'] === 'update' && $listed['selected_version'] === $catalogVersion && $listed['installed_version'] === $separatedModuleVersion, 'Catalog presents one compatible update with installed version.');
[$exit, $text, $error] = $worker(['version' => '9.0.0', 'revision' => $revision]);
$assert($exit !== 0 && str_contains($text . $error, 'unavailable for installation'), 'A client cannot request an unselected or lower version.');
file_put_contents($signaturePath, base64_encode(str_repeat('x', SODIUM_CRYPTO_SIGN_BYTES)));
[$exit, $text, $error] = $worker(['mode' => 'read']); $assert($exit !== 0 && str_contains($text . $error, 'signature'), 'Invalid catalog signature is rejected.');
$changed = $record; $changed['modules'][0]['description'] = 'Updated and validly signed'; $publish($changed);
[$exit, $text, $error] = $worker(['revision' => $revision]);
$assert($exit !== 0 && str_contains($text . $error, 'modules.stale') && !is_file($root . '/storage/maintenance.json'), 'Changed signed catalog invalidates its old revision before deployment.');
$publish($record);
[$exit, $text, $error] = $worker(); $assert($exit !== 0 && str_contains($text . $error, 'modules.stale') && !is_file($root . '/storage/maintenance.json'), 'Stale installation revision is rejected before deployment.');
$changed = $record; $changed['modules'][0]['releases'][0]['sha256'] = str_repeat('a', 64); $publish($changed);
[$exit, $text, $error] = $worker(['revision' => $getRevision()]); $assert($exit !== 0 && str_contains($text . $error, 'does not match signed catalog'), 'Catalog checksum mismatch is rejected.');
$changed = $record; $changed['modules'][0]['releases'][0]['bytes']++; $publish($changed);
[$exit, $text, $error] = $worker(['revision' => $getRevision()]); $assert($exit !== 0 && str_contains($text . $error, 'does not match signed catalog'), 'Catalog size mismatch is rejected.');
$changed = $record; $changed['modules'][0]['releases'][0]['minimum_core'] = '1.0.0'; $publish($changed);
[$exit, $text, $error] = $worker(['revision' => $getRevision()]); $assert($exit !== 0 && str_contains($text . $error, 'does not match signed catalog'), 'Package minimum runtime must match the signed catalog.');
$changed = $record; $changed['modules'][0]['id'] = 'fixture.other'; $publish($changed);
[$exit, $text, $error] = $worker(['id' => 'fixture.other', 'revision' => $getRevision()]); $assert($exit !== 0 && str_contains($text . $error, 'does not match signed catalog'), 'Package identity must match the signed catalog.');
$publish($record);
$revision = $getRevision();
// The signed GET/POST check passes first. During ZIP transport a concurrent
// deployment changes the installation revision; only the locked preflight can
// reject the old installation snapshot after the ZIP has been verified.
$statePath = $root . '/storage/deployment.json';
$stateBeforeRace = (string) file_get_contents($statePath);
$registryBeforeRace = (string) file_get_contents($root . '/App/module-packages.json');
$notesBeforeRace = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/App/Modules/Notes', FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->isFile()) { $notesBeforeRace[substr($file->getPathname(), strlen($root))] = hash_file('sha256', $file->getPathname()); }
}
$assert(!is_file($root . '/storage/maintenance.json'), 'Race starts without maintenance.');
$marker = $remoteDir . '/transport-race.json';
[$exit, $text, $error] = $worker(['revision' => $revision, 'capture_stale' => true, 'race' => ['url' => $zipUrl, 'root' => $root, 'marker' => $marker]]);
$raceResult = json_decode($text, true, 32, JSON_THROW_ON_ERROR);
$assert($exit === 0 && ($raceResult['exception'] ?? null) === 'DomainException' && ($raceResult['code'] ?? null) === 409 && ($raceResult['message'] ?? null) === 'modules.stale', 'Locked lifecycle preflight rejects the transport-time revision change: ' . $text . $error);
$assert(is_file($marker) && file_get_contents($statePath) === file_get_contents($marker), 'Transport change occurred and the lifecycle left its state untouched.');
$beforeActivation = json_decode($stateBeforeRace, true, 32, JSON_THROW_ON_ERROR);
$afterActivation = json_decode((string) file_get_contents($statePath), true, 32, JSON_THROW_ON_ERROR);
$assert($afterActivation['active'] === $beforeActivation['active'] && $afterActivation['installed'] === $beforeActivation['installed'] && !is_file($root . '/storage/maintenance.json'), 'Rejected race preserves activation, installed owners and maintenance state.');
$notesAfterRace = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/App/Modules/Notes', FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->isFile()) { $notesAfterRace[substr($file->getPathname(), strlen($root))] = hash_file('sha256', $file->getPathname()); }
}
$assert($notesAfterRace === $notesBeforeRace && file_get_contents($root . '/App/module-packages.json') === $registryBeforeRace, 'Rejected race preserves module files and package registry exactly.');
file_put_contents($statePath, $stateBeforeRace, LOCK_EX);
// A package-only upgrade keeps the same descriptor, module manifests, schema,
// active/installed lists and core version. Its version must still invalidate
// the installation revision checked inside the lifecycle lock.
$revision = $getRevision();
$registryPath = $root . '/App/module-packages.json';
$descriptorBefore = (string) file_get_contents($root . '/App/distribution.json');
$marker = $remoteDir . '/registry-transport-race.json';
[$exit, $text, $error] = $worker(['revision' => $revision, 'capture_stale' => true, 'race' => ['url' => $zipUrl, 'root' => $root, 'marker' => $marker, 'kind' => 'registry']]);
$raceResult = json_decode($text, true, 32, JSON_THROW_ON_ERROR);
$assert($exit === 0 && ($raceResult['exception'] ?? null) === 'DomainException' && ($raceResult['code'] ?? null) === 409 && ($raceResult['message'] ?? null) === 'modules.stale', 'Registry-only package update is rejected by the locked revision check: ' . $text . $error);
$assert(is_file($marker) && file_get_contents($registryPath) === file_get_contents($marker), 'Registry-only change happened during transport and no package installation replaced it.');
$registryBeforeData = json_decode($registryBeforeRace, true, 64, JSON_THROW_ON_ERROR);
$registryAfterData = json_decode((string) file_get_contents($registryPath), true, 64, JSON_THROW_ON_ERROR);
$assert($registryBeforeData['packages']['fixture.notes']['version'] !== $registryAfterData['packages']['fixture.notes']['version'], 'Transport changed the independent package version.');
$registryAfterData['packages']['fixture.notes']['version'] = $registryBeforeData['packages']['fixture.notes']['version'];
$assert($registryAfterData === $registryBeforeData && file_get_contents($statePath) === $stateBeforeRace && file_get_contents($root . '/App/distribution.json') === $descriptorBefore && !is_file($root . '/storage/maintenance.json'), 'Registry version alone changed; descriptor, activation and maintenance remain unchanged.');
$notesAfterRegistryRace = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/App/Modules/Notes', FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->isFile()) { $notesAfterRegistryRace[substr($file->getPathname(), strlen($root))] = hash_file('sha256', $file->getPathname()); }
}
$assert($notesAfterRegistryRace === $notesBeforeRace, 'Rejected registry-only race leaves module files unchanged.');
file_put_contents($registryPath, $registryBeforeRace, LOCK_EX);
$revision = $getRevision();
$stateBefore = json_decode(file_get_contents($root . '/storage/deployment.json'), true);
[$exit, $text, $error] = $worker(['revision' => $revision]);
$stateAfter = json_decode(file_get_contents($root . '/storage/deployment.json'), true);
$assert($exit === 0 && $stateAfter['active'] === $stateBefore['active'] && $stateAfter['installed'] === $stateBefore['installed'], 'Catalog install retains activation and installed owners: ' . $text . $error);
[$exit, $text] = $worker(['mode' => 'read']); $listed = json_decode($text, true, 32, JSON_THROW_ON_ERROR)['items'][0];
$assert($exit === 0 && $listed['action'] === null && $listed['reason'] === 'current', 'An installed identical release is not offered again.');

$makeModule('catalognew', 1, ['tinycat.accounts']);
[$exit, $text, $error] = $run([PHP_BINARY, $candidate . '/tools/release/build-module.php', '--module=App/Modules/Catalognew', '--version=1.0.0', '--minimum-core=' . $versions[2], '--output=' . $remoteDir], $candidate);
$assert($exit === 0, 'Build a new independent catalog module: ' . $text . $error);
$newZip = $remoteDir . '/fixture.catalognew-1.0.0.zip';
$newRecord = $record; $newRecord['modules'][0]['id'] = 'fixture.catalognew';
$newRecord['modules'][0]['releases'][0]['version'] = '1.0.0';
$newRecord['modules'][0]['releases'][0]['sha256'] = hash_file('sha256', $newZip);
$newRecord['modules'][0]['releases'][0]['bytes'] = filesize($newZip);
$publish($newRecord);
$revision = $getRevision();
[$exit, $text, $error] = $worker(['id' => 'fixture.catalognew', 'version' => '1.0.0', 'revision' => $revision, 'network' => [$url => $catalogPath, $sigUrl => $signaturePath, $zipUrl => $newZip]]);
$newState = json_decode(file_get_contents($root . '/storage/deployment.json'), true);
$assert($exit === 0 && !in_array('fixture.catalognew', $newState['active'], true) && !in_array('fixture.catalognew', $newState['installed'], true), 'First catalog installation remains inactive: ' . $text . $error);
