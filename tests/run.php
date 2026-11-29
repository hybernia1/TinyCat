<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This test runner is available only from the command line.\n");
    exit(1);
}

require_once __DIR__ . '/support/cache-isolation.php';

$root = dirname(__DIR__);
require_once __DIR__ . '/support/execution.php';
$tests = [
    'Canonical module source preparation' => 'tests/tools/module-sources.php',
    'Module catalog and legacy composition' => 'tests/quality/module-catalog.php',
    'File-based module availability and activation' => 'tests/quality/module-availability.php',
    'Unified module resources and selection' => 'tests/quality/module-resources.php',
    'Offline registries and technical startup' => 'tests/quality/runtime-registries.php',
    'Manifest module vertical pilot' => 'tests/quality/module-pilot.php',
    'Module infrastructure boundaries' => 'tests/quality/module-boundaries.php',
    'Class dependency boundaries' => 'tests/quality/dependencies.php',
    'UI component and stylesheet contracts' => 'tests/quality/ui-contracts.php',
    'Structured exports and output lifecycle' => 'tests/infrastructure/exports.php',
    'Filesystem storage' => 'tests/infrastructure/storage.php',
    'Bounded session ownership' => 'tests/infrastructure/session.php',
    'Runtime debug modes' => 'tests/infrastructure/debug.php',
    'Failure boundaries and recovery' => 'tests/infrastructure/failures.php',
    'Shared infrastructure' => 'tests/infrastructure/run.php',
    'Unified migration journal' => 'tests/infrastructure/migrations.php',
    'Current account and inbox read indexes' => 'tests/infrastructure/read-indexes.php',
    'Admin list sorting' => 'tests/presentation/admin-sorting.php',
    'Standalone RSS presentation' => 'tests/presentation/rss.php',
    'Standalone oEmbed presentation' => 'tests/presentation/oembed.php',
    'JSON AJAX client' => 'tests/frontend/run.php',
    'Monolith API inventory' => 'tests/quality/monolith-inventory.php',
    'Metadata DNS scope' => 'tests/infrastructure/network/metadata-dns.php',
    'HTTP batch connection reuse' => 'tests/infrastructure/network/http-client-reuse.php',
    'Link parser' => 'tests/domains/status/link-parser.php',
    'Audio playback' => 'tests/domains/status/audio.php',
    'Content link resolution and UTM policy' => 'tests/domains/status/content-links.php',
    'Rate limiter isolation' => 'tests/domains/security/rate-limiter.php',
    'MySQL rate limiter' => 'tests/domains/security/rate-limiter-mysql.php',
    'Concurrent Social status writes' => 'tests/domains/status/write-concurrency.php',
    'Write-path integrity' => 'tests/domains/status/write-path-integrity.php',
    'Shared post text and historical cleanup' => 'tests/domains/status/post-text.php',
    'Current post status and report storage' => 'tests/domains/moderation/schema.php',
    'Runtime URL and raster hardening' => 'tests/domains/security/runtime-hardening.php',
    'Browser language detection' => 'tests/domains/users/language-detection.php',
    'Translation catalogs' => 'tests/presentation/localization.php',
    'Source translation contracts' => 'tests/presentation/translation-catalogs.php',
    'Compiled translation delivery' => 'tests/presentation/compiled-translations.php',
    'Inline tokens and numeric tags' => 'tests/domains/status/inline-tokens.php',
    'Relaxed usernames' => 'tests/domains/users/usernames.php',
    'Account lifecycle ownership' => 'tests/domains/users/account-lifecycle.php',
    'Standalone account identity' => 'tests/domains/accounts/identity.php',
    'Standalone registration and recovery' => 'tests/domains/accounts/onboarding.php',
    'Standalone account profile' => 'tests/domains/accounts/profile.php',
    'Immutable avatar storage and crash recovery' => 'tests/domains/accounts/avatar-storage.php',
    'Standalone account administration' => 'tests/domains/accounts/administration.php',
    'Standalone account resources and avatars' => 'tests/domains/accounts/avatars.php',
    'Standalone Accounts module and presentation' => 'tests/domains/accounts/module.php',
    'Core without domain data and Social-owned storage' => 'tests/domains/publishing/module.php',
    'Social data ownership and optional composition' => 'tests/domains/publishing/social-boundaries.php',
    'Render-only partials' => 'tests/quality/render-only-partials.php',
    'Installation component presentation' => 'tests/presentation/installation.php',
    'HTML sanitizer' => 'tests/domains/security/html-sanitizer.php',
    'Presentation templates' => 'tests/presentation/view-templates.php',
    'Module presentation components' => 'tests/presentation/components.php',
    'Dashboard presentation' => 'tests/presentation/dashboard.php',
    'Public export data' => 'tests/domains/status/public-exports.php',
    'Archive media filters' => 'tests/domains/status/archive-filters.php',
    'Public route smoke' => 'tests/http/public-route-smoke.php',
    'API HTTP contract' => 'tests/http/api-contract.php',
    'Hot-read query budgets' => 'tests/performance/hot-read-query-budgets.php',
    'SQL execution profiler' => 'tests/tools/performance-profiler.php',
    'Cache' => 'tests/infrastructure/cache/run.php',
    'Atomic MySQL settings writes' => 'tests/infrastructure/settings-writes.php',
    'Settings pre-DB and transaction cache boundaries' => 'tests/infrastructure/cache/settings-boot.php',
    'Concurrent warm settings readers' => 'tests/infrastructure/cache/settings-readers.php',
    'Settings read-fill invalidation race' => 'tests/infrastructure/cache/settings-consistency.php',
    'Installed inactive file recovery' => 'tests/domains/scheduler/file-recovery.php',
    'Current public profile cache' => 'tests/domains/users/public-profile-cache.php',
    'Memcached integration' => 'tests/infrastructure/cache/memcached.php',
    'Concurrent cache refresh' => 'tests/infrastructure/cache/concurrency.php',
    'Asset optimizer' => 'tests/assets/run.php',
    'Asset reachability and delivery budgets' => 'tests/assets/budgets.php',
    'Asset dependency graph' => 'tests/assets/graph.php',
    'Installed asset build delivery' => 'tests/assets/prepared.php',
    'Built-in Bots' => 'tests/domains/bots/run.php',
    'Standalone ČSFD cinema premieres' => 'tests/domains/bots/csfd-premieres.php',
    'Bot publication queue' => 'tests/domains/bots/queue.php',
    'Per-feed publication queues' => 'tests/domains/bots/feed-queue.php',
    'Bot duplicate housekeeping' => 'tests/domains/bots/duplicate-cleanup.php',
    'Updater' => 'tests/release/updater/run.php',
    'Database snapshot and restoration' => 'tests/release/database-snapshots.php',
    'Signed product module lifecycle' => 'tests/release/module-lifecycle.php',
    'Scheduled file cleanup' => 'tests/domains/scheduler/files.php',
    'Task deployment admission' => 'tests/domains/scheduler/deployment.php',
    'Cleanup retention and bounded scans' => 'tests/domains/scheduler/retention.php',
    'Site health and system notifications' => 'tests/domains/health/health.php',
    'Registered notification subjects' => 'tests/domains/notifications/inbox.php',
    'HTTP health measurements and limits' => 'tests/domains/health/health-http.php',
    'Scheduled tasks' => 'tests/domains/scheduler/run.php',
    'Scheduler CLI transport' => 'tests/domains/scheduler/cli.php',
    'Demo importer tooling' => 'tests/tools/demo-import.php',
    'Bot source attribution SQL' => 'tests/tools/bot-source-attribution.php',
    'One-off link optimizer' => 'tests/tools/link-optimizer.php',
    'YouTube thumbnail cleanup' => 'tests/tools/youtube-thumbnails.php',
    'Search semantics' => 'tests/domains/search/search.php',
    'MySQL search semantics' => 'tests/domains/search/search-mysql.php',
    'Signed package artifact' => 'tests/release/package-artifact.php',
    'Build snapshot and invalidation' => 'tests/release/build-preparation.php',
    'Fresh installation package artifact' => 'tests/release/fresh-package-artifact.php',
    'Update and rollback rehearsal' => 'tests/release/update-rehearsal.php',
    'Installation API rehearsal' => 'tests/release/installation-api.php',
    'MySQL installer rehearsal' => 'tests/release/mysql-installer-rehearsal.php',
];

$manualTests = [
    'Archived 2.0.25 report integrity (manual)' => 'tests/performance/performance-baseline.php',
];
$allTests = [...$tests, ...$manualTests];

$allItems = array_flip($allTests);
if (\TinyCatTests\Execution::listing()) { foreach ($allItems as $id => $label) { echo $id . ' ' . $label . "\n"; } exit(0); }
$concurrency = \TinyCatTests\Execution::jobs();
foreach (array_slice($_SERVER['argv'] ?? [], 1) as $argument) {
    if ($argument !== '--list' && !str_starts_with($argument, '--only=') && !str_starts_with($argument, '--jobs=')) { throw new InvalidArgumentException('Unknown test runner option: ' . $argument); }
}
$explicit = array_any($_SERVER['argv'] ?? [], static fn (string $argument): bool => str_starts_with($argument, '--only='));
$items = $explicit ? \TinyCatTests\Execution::select($allItems) : array_flip($tests);
$parallel = require __DIR__ . '/support/parallel-groups.php';
foreach ($parallel as $id => $processes) {
    if (!isset($allItems[$id]) || !is_int($processes) || $processes < 1 || $processes > 3) { throw new InvalidArgumentException('Invalid audited parallel group: ' . $id); }
}
\TinyCatTests\Execution::plan($allItems, array_keys($items));

// Prepare once before readers run; no HTTP fixture may compile on demand.
$buildExit = \TinyCatTests\Execution::run('tests/setup-assets', 'Source test asset build', [PHP_BINARY, $root . '/tools/assets/compile-assets.php', '--publish']);
if ($buildExit !== 0) { exit($buildExit > 0 ? $buildExit : 1); }

$jobs = [];
foreach ($allTests as $label => $relative) {
    if (!isset($items[$relative])) { continue; }
    $jobs[$relative] = ['label' => $label, 'command' => [PHP_BINARY, $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative)]];
    if (isset($parallel[$relative])) { $jobs[$relative]['processes'] = $parallel[$relative]; }
}
$exitCode = \TinyCatTests\Execution::batch($jobs, $concurrency);
if ($exitCode !== 0) { fwrite(STDERR, "\nFAIL test suite; running fixtures drained, queued groups not started.\n"); exit($exitCode > 0 ? $exitCode : 1); }

echo "\nPASS TinyCat monolith test suite (" . count($jobs) . " groups)\n";
