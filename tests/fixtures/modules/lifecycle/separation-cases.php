<?php
declare(strict_types=1);

// Reuse the installed active Notes, inactive Reports and independent Addon owners.
$separationBefore = [];
foreach (['App/distribution.json', 'App/module-packages.json', 'storage/deployment.json', 'assets/build/manifest.json'] as $path) {
    $separationBefore[$path] = file_get_contents($root . '/' . $path);
}
$historyBefore = $pdo->query('SELECT * FROM migrations ORDER BY kind, stream, migration')->fetchAll(PDO::FETCH_ASSOC);
[$exit] = $console(['core-separate', 'wrong.product']);
$assert($exit !== 0 && !is_file($root . '/storage/maintenance.json'), 'Wrong expected source product is rejected before separation');
// Force compilation to fail after the two metadata files have been replaced.
$scriptPath = $root . '/App/Modules/Notes/assets/index.js';
$scriptBytes = file_get_contents($scriptPath);
file_put_contents($scriptPath, 'import "./missing-separation-fixture.js";');
[$exit, $text, $error] = $console(['core-separate', 'fixture.lifecycle']);
$assert($exit !== 0 && str_contains($error, 'missing-separation-fixture') && is_file($root . '/storage/maintenance.json'), 'Interrupted ownership publication retains maintenance after the injected asset failure: ' . $text . $error);
$operation = json_decode(file_get_contents($root . '/storage/updates/operation.json'), true);
$assert($operation['phase'] === 'failed' && json_decode(file_get_contents($root . '/App/distribution.json'), true)['product'] === 'tinycat.core', 'Failure occurs after metadata replacement and records recovery');
[$exit, $text, $error] = $console(['rollback', $operation['backup']]);
$assert($exit === 0, 'Failed separation restores through the existing recovery CLI: ' . $text . $error);
foreach ($separationBefore as $path => $bytes) { $assert(file_get_contents($root . '/' . $path) === $bytes, 'Failed separation restores exact bytes: ' . $path); }
file_put_contents($scriptPath, $scriptBytes);
[$exit, $text, $error] = $console(['core-separate', 'fixture.lifecycle']);
$assert($exit === 0, 'Explicit separation succeeds without replacing module sources: ' . $text . $error);
$separated = json_decode($text, true);
$state = json_decode(file_get_contents($root . '/storage/deployment.json'), true);
$beforeState = json_decode($separationBefore['storage/deployment.json'], true);
$assert($state['product'] === 'tinycat.core' && $state['active'] === $beforeState['active'] && $state['installed'] === $beforeState['installed'], 'Separation preserves active and inactive installed owners');
$basePlan = json_decode(file_get_contents($root . '/App/distribution.json'), true);
$packages = json_decode(file_get_contents($root . '/App/module-packages.json'), true)['packages'];
$assert($basePlan['selection'] === [] && isset($packages['fixture.notes'], $packages['fixture.reports'], $packages['fixture.addon']), 'Distribution becomes core while all original and independent modules remain registered');
$assert($pdo->query('SELECT * FROM migrations ORDER BY kind, stream, migration')->fetchAll(PDO::FETCH_ASSOC) === $historyBefore && $pdo->query('SELECT body FROM lifecycle_notes')->fetchColumn() === $body, 'Separation preserves exact migration history and user data');
[$exit] = $console(['core-separate', 'tinycat.core']);
$assert($exit !== 0 && !is_file($root . '/storage/maintenance.json'), 'Repeated separation is rejected before changes');
[$exit, $text, $error] = $console(['rollback', $separated['backup']]);
$assert($exit === 0, 'Completed separation also supports standard rollback: ' . $text . $error);
foreach ($separationBefore as $path => $bytes) { $assert(file_get_contents($root . '/' . $path) === $bytes, 'Completed separation rollback restores exact bytes: ' . $path); }
[$exit, $text, $error] = $console(['core-separate', 'fixture.lifecycle']);
$assert($exit === 0, 'Separate again for the signed core-only update scenario: ' . $text . $error);
$separatedRegistry = file_get_contents($root . '/App/module-packages.json');
$notesHash = hash_file('sha256', $root . '/App/Modules/Notes/src/Module.php');
$coreOutput = $workspace . '/separated-core';
[$exit, $text, $error] = $run([PHP_BINARY, $candidate . '/tools/release/build-update.php', '--version=' . $versions[3], '--allow-dirty', '--output=' . $coreOutput, '--key=' . $key], $candidate);
$assert($exit === 0, 'Default builder creates signed core independently of the failing distributed Notes migration: ' . $text . $error);
$coreManifest = json_decode(file_get_contents($coreOutput . '/tinycat.core-update.json'), true);
$assert($coreManifest['distribution']['selection'] === [] && !isset($coreManifest['files']['App/Modules/Notes/src/Module.php']), 'Default signed core has no functional modules');
[$exit, $text, $error] = $console(['update', $coreOutput . '/tinycat.core-update.json', $coreOutput . '/tinycat.core-update.sig', $coreOutput . '/' . $coreManifest['package']]);
$assert($exit === 0 && file_get_contents($root . '/App/module-packages.json') === $separatedRegistry && hash_file('sha256', $root . '/App/Modules/Notes/src/Module.php') === $notesHash, 'Signed core update preserves separated module code and registry: ' . $text . $error);
$assert($pdo->query('SELECT * FROM migrations ORDER BY kind, stream, migration')->fetchAll(PDO::FETCH_ASSOC) === $historyBefore && $pdo->query('SELECT body FROM lifecycle_notes')->fetchColumn() === $body, 'Independent core update preserves module history and data');
$operation = json_decode(file_get_contents($root . '/storage/updates/operation.json'), true);
[$exit, $text, $error] = $console(['rollback', $operation['backup']]);
$assert($exit === 0 && file_get_contents($root . '/App/module-packages.json') === $separatedRegistry, 'Core rollback retains separated ownership: ' . $text . $error);
$makeModule('notes', 3, ['tinycat.accounts']);
$separatedModuleVersion = $versions[3];
[$exit, $text, $error] = $run([PHP_BINARY, $candidate . '/tools/release/build-module.php', '--module=App/Modules/Notes', '--version=' . $separatedModuleVersion, '--minimum-core=' . $versions[2], '--output=' . $workspace . '/separated-notes'], $candidate);
$assert($exit === 0, 'Build a newer independent package for the previously distributed owner: ' . $text . $error);
[$exit, $text, $error] = $console(['module-install', $workspace . '/separated-notes/fixture.notes-' . $separatedModuleVersion . '.zip']);
$assert($exit === 0 && json_decode(file_get_contents($root . '/App/module-packages.json'), true)['packages']['fixture.notes']['version'] === $separatedModuleVersion, 'Former distributed owner now accepts independent module updates: ' . $text . $error);
