<?php
declare(strict_types=1);

namespace TinyCat\Core\Updates;

use TinyCat\Support\{Cache, FileSweep, Paths, Storage};
use TinyCat\Support\Config;

/** Retain the current build and one verified rollback; retire their predecessors. */
final class Cleanup
{
    private const string PHP_NAME = '/^(?:components|[a-z0-9-]+)\.[a-f0-9]{24}\.php$/D';
    private const string COMPILED_NAME = '/^(?:(?:components|[a-z0-9-]+)\.[a-f0-9]{24}\.php|startup\.[a-f0-9]{24}\.json)$/D';
    private const string ASSET_NAME = '/^[A-Za-z0-9_.-]+\.[a-f0-9]{24}\.(?:js|css|json|svg|png|jpe?g|gif|webp|avif|ico|woff2?|ttf|otf)$/D';

    /** @return array{changed: int, has_more: bool} */
    public static function run(int $limit): array
    {
        $entered = false;
        try {
            return Manager::runTask(static function () use ($limit, &$entered): array {
                $entered = true;
                return self::runGuarded($limit);
            });
        } catch (\RuntimeException $error) {
            if ($entered) {
                throw $error;
            }
            // Retention defers while deployment admission is closed, including recovery.
            return ['changed' => 0, 'has_more' => true];
        }
    }

    /** Deployment admission is held before the retention lock.
     * @return array{changed: int, has_more: bool} */
    private static function runGuarded(int $limit): array
    {
        $root = str_replace('\\', '/', Storage::path('updates'));
        if (!is_dir($root) || is_link($root)) {
            return ['changed' => 0, 'has_more' => false];
        }
        $lock = fopen($root . '/cleanup.lock', 'c+');
        if ($lock === false) {
            throw new \RuntimeException('Unable to open update cleanup lock.');
        }
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                return ['changed' => 0, 'has_more' => true];
            }
            $state = self::backupState($root . '/backups');
            $eligible = (bool) Config::get('updates.backups.cleanup', true) ? ($state['eligible'] ?? []) : [];
            $limit = max(1, $limit);
            // Both parts receive a reserved share; one-entry callers rotate them.
            $single = $limit === 1;
            $key = 'deployment-cleanup-part-' . hash('sha256', $root);
            $part = $single ? max(0, (int) Cache::get($key, 86400)) % 2 : 0;
            if ($single) {
                Cache::put($key, 1 - $part, 86400, 0);
            }
            $updates = !$single || $part === 0 ? self::sweepUpdates($root, $single ? 1 : intdiv($limit, 2), $eligible) : ['changed' => 0, 'has_more' => true];
            $builds = (!$single || $part === 1) && $state !== null
                ? self::sweepBuilds($single ? 1 : $limit - intdiv($limit, 2), $state['latest'])
                : ['changed' => 0, 'has_more' => true];
            return ['changed' => $updates['changed'] + $builds['changed'], 'has_more' => $updates['has_more'] || $builds['has_more']];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @param list<string> $eligible
     * @return array{changed: int, has_more: bool} */
    private static function sweepUpdates(string $root, int $limit, array $eligible): array
    {
        $allowed = static function (string $relative) use ($root, $eligible): bool {
            $parts = explode('/', $relative);
            if ($parts[0] === 'downloads') {
                return true;
            }
            if (in_array($parts[0], ['staging', 'verification'], true)) {
                if (count($parts) === 1) {
                    return true;
                }
                $modified = @filemtime($root . '/' . $parts[0] . '/' . $parts[1]);
                return $modified !== false && $modified < time() - 172800;
            }
            if ($parts[0] !== 'backups') {
                return false;
            }
            if (count($parts) === 1) {
                return true;
            }
            return in_array($root . '/backups/' . $parts[1], $eligible, true);
        };
        $limit = max(1, $limit);
        $remaining = $limit;
        $consume = static function (array $files, int $deletionLimit) use ($root, $eligible, &$remaining): array {
            $changed = 0;
            $maximum = min($remaining, $deletionLimit);
            foreach ($files as $file) {
                if ($changed >= $maximum) {
                    break;
                }
                $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                $parts = explode('/', $relative);
                $backup = $parts[0] === 'backups' && isset($parts[1]) && in_array($root . '/backups/' . $parts[1], $eligible, true);
                if (!$backup && !in_array($parts[0], ['downloads', 'staging', 'verification'], true)) {
                    continue;
                }
                if ($backup && count($parts) === 3 && in_array($file->getFilename(), ['backup.json', 'completed.json'], true)) {
                    $marker = $file->getPath() . '/completed.json';
                    if ($file->getFilename() === 'backup.json' && $changed + 1 + (int) is_file($marker) <= $maximum && self::onlyMetadata($file->getPath())) {
                        if (is_file($marker)) {
                            if (!FileSweep::remove($marker)) {
                                continue;
                            }
                            $changed++;
                        }
                        $changed += (int) FileSweep::remove($file->getPathname());
                        @rmdir($file->getPath());
                    }
                    continue;
                }
                if ($parts[0] === 'downloads' && preg_match('/^\.tinycat-download-[A-Za-z0-9]+$/D', $file->getFilename()) !== 1) {
                    continue;
                }
                clearstatcache(true, $file->getPathname());
                $modified = @filemtime($file->getPathname());
                if ($backup || ($modified !== false && $modified < time() - 172800)) {
                    if (!FileSweep::remove($file->getPathname())) {
                        continue;
                    }
                    $changed++;
                    $parent = str_replace('\\', '/', $file->getPath());
                    // Bounded by the walker depth; leave recovery metadata until all payload is gone.
                    for ($depth = 0; $depth < 16 && $parent !== $root; $depth++) {
                        if (!@rmdir($parent)) {
                            break;
                        }
                        $parent = dirname($parent);
                    }
                }
            }
            $remaining -= $changed;
            return ['changed' => $changed, 'has_more' => false];
        };
        // Each area owns its scan cursor: a large staging tree cannot starve backups.
        $areas = ['backups', 'downloads', 'staging', 'verification', 'state-temporaries'];
        $key = 'update-cleanup-area-' . hash('sha256', $root);
        $offset = $limit < count($areas) ? max(0, (int) Cache::get($key, 86400)) % count($areas) : 0;
        $areas = [...array_slice($areas, $offset), ...array_slice($areas, 0, $offset)];
        $selected = array_slice($areas, 0, min($limit, count($areas)));
        if ($limit < count($areas)) {
            Cache::put($key, ($offset + count($selected)) % count($areas), 86400, 0);
        }
        $hasMore = count($selected) < count($areas);
        foreach ($selected as $index => $area) {
            $budget = intdiv($limit, count($selected)) + ($index < $limit % count($selected) ? 1 : 0);
            if ($area === 'state-temporaries') {
                $result = self::stateTemporaries($root, $budget);
                $remaining -= $result['changed'];
            } else {
                $result = FileSweep::run($root . '/' . $area, $budget, static fn (array $files): array => $consume($files, $budget), 'update-retention-' . $area, true,
                    static fn (string $relative): bool => $allowed($area . '/' . $relative), true);
            }
            $hasMore = $hasMore || $result['has_more'];
        }
        // Metadata may have been visited before the last payload in this pass.
        // Request another bounded pass until every selected backup is gone.
        foreach ($eligible as $backup) {
            if (is_dir($backup)) {
                $hasMore = true;
                break;
            }
        }
        return ['changed' => $limit - $remaining, 'has_more' => $hasMore];
    }

    /** Only abandoned atomic/state preparations, never nested backup payloads.
     * Deployment admission already excludes installation and recovery.
     * @return array{changed: int, has_more: bool} */
    private static function stateTemporaries(string $updates, int $limit): array
    {
        $directories = [dirname($updates), $updates, $updates . '/installation-private'];
        $key = 'state-temporary-directory-' . hash('sha256', $updates);
        $offset = $limit < count($directories) ? max(0, (int) Cache::get($key, 86400)) % count($directories) : 0;
        $directories = [...array_slice($directories, $offset), ...array_slice($directories, 0, $offset)];
        if ($limit < count($directories)) {
            Cache::put($key, ($offset + $limit) % count($directories), 86400, 0);
        }
        $selected = array_slice($directories, 0, min($limit, count($directories)));
        $changed = 0;
        $more = count($selected) < count($directories);
        foreach ($selected as $index => $directory) {
            self::safePath($directory);
            $budget = intdiv($limit, count($selected)) + ($index < $limit % count($selected) ? 1 : 0);
            $result = FileSweep::run($directory, $budget, static function (array $files): array {
                $changed = 0;
                foreach ($files as $file) {
                    if (preg_match('/^\.(?:tinycat-write-[A-Za-z0-9]+|install-config-[A-Za-z0-9]+(?:\.php)?)$/D', $file->getFilename()) !== 1) {
                        continue;
                    }
                    if ($file->getMTime() < time() - 172800 && FileSweep::remove($file->getPathname())) {
                        $changed++;
                    }
                }
                return ['changed' => $changed, 'has_more' => false];
            }, 'state-temporaries', false);
            $changed += $result['changed'];
            $more = $more || $result['has_more'];
        }
        return ['changed' => $changed, 'has_more' => $more];
    }

    private static function onlyMetadata(string $directory): bool
    {
        $count = 0;
        foreach (new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS) as $entry) {
            if (!$entry instanceof \SplFileInfo || $entry->isLink() || !$entry->isFile() || !in_array($entry->getFilename(), ['backup.json', 'completed.json'], true) || ++$count > 2) {
                return false;
            }
        }
        return $count >= 1;
    }

    /** Only a verified latest committed snapshot permits retirement of predecessors.
     * @return array{latest: ?string, eligible: list<string>}|null */
    private static function backupState(string $directory): ?array
    {
        if (is_link($directory)) {
            return null;
        }
        if (!is_dir($directory)) {
            return ['latest' => null, 'eligible' => []];
        }
        $operationFile = dirname($directory) . '/operation.json';
        if (!is_file($operationFile) || is_link($operationFile) || filesize($operationFile) > 4096) {
            return null;
        }
        $operation = json_decode((string) file_get_contents($operationFile), true);
        $id = $operation['backup'] ?? null;
        if (($operation['phase'] ?? null) !== 'complete' || !is_string($id) || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/D', $id) !== 1) {
            return null;
        }
        $latest = $directory . '/' . $id;
        $eligible = [];
        $verified = false;
        $visited = 0;
        foreach (new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS) as $entry) {
            // Fail closed when even the backup catalogue exceeds the inspection budget.
            if (++$visited > 5000) {
                throw new \RuntimeException('Backup catalogue exceeds 5000 entries; automatic retention requires review.');
            }
            if (!$entry instanceof \SplFileInfo || !$entry->isDir() || $entry->isLink()) {
                continue;
            }
            $path = str_replace('\\', '/', $entry->getPathname());
            if (is_link($path . '/backup.json') || is_link($path . '/completed.json')) {
                continue;
            }
            if (!is_file($path . '/backup.json') || filesize($path . '/backup.json') > 1048576) {
                continue;
            }
            $metadata = json_decode((string) file_get_contents($path . '/backup.json'), true);
            if (!is_array($metadata) || ($metadata['format'] ?? null) !== 2 || !is_array($metadata['files'] ?? null)
                || !is_string($metadata['from_version'] ?? null) || !is_string($metadata['to_version'] ?? null)) {
                continue;
            }
            if ($path !== $latest) {
                $eligible[] = $path;
                continue;
            }
            if (!is_file($path . '/completed.json') || filesize($path . '/completed.json') > 4096) {
                continue;
            }
            $marker = json_decode((string) file_get_contents($path . '/completed.json'), true);
            if (!is_array($marker) || ($marker['version'] ?? null) !== $metadata['to_version'] || !empty($marker['retiring'])
                || !is_string($marker['completed_at'] ?? null) || strtotime($marker['completed_at']) === false
                || !self::payloadExists($path, $metadata['files'])) {
                continue;
            }
            $database = $metadata['database'] ?? [];
            if (!is_array($database) || (!empty($metadata['database_backup_required']) && !isset($database['database.sql']))) {
                continue;
            }
            foreach ($database as $name => $hash) {
                if (!in_array($name, ['database.sql', 'database.index.jsonl'], true) || !is_string($hash)
                    || is_link($path . '/' . $name) || !is_file($path . '/' . $name) || hash_file('sha256', $path . '/' . $name) !== $hash) {
                    continue 2;
                }
            }
            $verified = true;
        }
        return $verified ? ['latest' => $latest, 'eligible' => $eligible] : null;
    }

    /** @param array<mixed> $files */
    private static function payloadExists(string $directory, array $files): bool
    {
        if (count($files) > 5000) {
            return false;
        }
        foreach ($files as $relative => $hash) {
            if (!is_string($relative) || preg_match('~^[A-Za-z0-9._/-]+$~D', $relative) !== 1 || in_array('..', explode('/', $relative), true) || !is_string($hash)) {
                return false;
            }
            $path = realpath($directory . '/files/' . $relative);
            $base = realpath($directory . '/files');
            if ($path === false || $base === false || !str_starts_with($path, $base . DIRECTORY_SEPARATOR) || !is_file($path) || is_link($directory . '/files/' . $relative)
                || hash_file('sha256', $path) !== $hash) {
                return false;
            }
        }
        return true;
    }

    /** @return array{changed: int, has_more: bool} */
    private static function sweepBuilds(int $batch, ?string $backup): array
    {
        $root = Paths::basePath();
        $assets = $root . '/assets/build';
        $compiled = $root . '/App/Core/Support/compiled';
        $manifest = $assets . '/manifest.json';
        $index = $compiled . '/translations.php';
        // A source checkout has nothing to retire; an incomplete release must not be pruned.
        if (!is_file($manifest) && !is_file($index)) {
            return ['changed' => 0, 'has_more' => false];
        }
        $keep = [];
        self::inventory($root, $keep, true);
        foreach (array_keys($keep) as $relative) {
            self::safePath($root . '/' . $relative);
            if (!is_file($root . '/' . $relative)) {
                throw new \RuntimeException('Incomplete current build cleanup inventory.');
            }
        }
        if ($backup !== null) {
            self::inventory($backup . '/files', $keep, false);
        }
        // Resolve references inside current and rollback client payloads before deleting anything.
        $pending = array_keys($keep);
        $seen = [];
        while ($pending !== []) {
            $relative = array_pop($pending);
            if (isset($seen[$relative]) || !str_starts_with($relative, 'assets/build/')) {
                continue;
            }
            $seen[$relative] = true;
            $path = $root . '/' . $relative;
            if (!is_file($path) && $backup !== null) {
                $path = $backup . '/files/' . $relative;
            }
            if (!is_file($path)) {
                continue;
            }
            self::safePath($path);
            if (!in_array(pathinfo($path, PATHINFO_EXTENSION), ['js', 'css', 'json'], true)) {
                continue;
            }
            $before = $keep;
            $content = self::read($path);
            if (preg_match('~^assets/build/locale-[a-z0-9-]+\.([a-f0-9]{24})\.json$~D', $relative, $match)
                && substr(hash('sha256', $content), 0, 24) !== $match[1]) {
                throw new \RuntimeException('Damaged language index; cannot safely retire build outputs.');
            }
            self::assetReferences(str_replace('\\/', '/', $content), $keep);
            foreach (array_diff_key($keep, $before) as $name => $_) {
                $pending[] = $name;
            }
        }
        $changed = 0;
        $more = false;
        $directories = [$assets => self::ASSET_NAME, $compiled => self::COMPILED_NAME];
        $batch = max(1, $batch);
        $key = 'deployment-build-directory-' . hash('sha256', $root);
        $count = count($directories);
        if ($batch < $count) {
            $offset = max(0, (int) Cache::get($key, 86400)) % $count;
            Cache::put($key, ($offset + $batch) % $count, 86400, 0);
            $directories = [...array_slice($directories, $offset, null, true), ...array_slice($directories, 0, $offset, true)];
            $directories = array_slice($directories, 0, $batch, true);
            $more = true;
        }
        $index = 0;
        foreach ($directories as $directory => $pattern) {
            $budget = intdiv($batch, count($directories)) + ($index++ < $batch % count($directories) ? 1 : 0);
            self::safePath($directory);
            $result = FileSweep::run($directory, $budget, static function (array $files) use ($root, $pattern, $keep): array {
                $changed = 0;
                foreach ($files as $file) {
                    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                    if (isset($keep[$relative]) || preg_match($pattern, $file->getFilename()) !== 1) {
                        continue;
                    }
                    if (FileSweep::remove($file->getPathname())) {
                        $changed++;
                    }
                }
                return ['changed' => $changed, 'has_more' => false];
            }, 'release-builds', false);
            $changed += $result['changed'];
            $more = $more || $result['has_more'];
        }
        return ['changed' => $changed, 'has_more' => $more];
    }

    /** @param array<string, true> $keep */
    private static function inventory(string $root, array &$keep, bool $required): void
    {
        $manifest = $root . '/assets/build/manifest.json';
        $index = $root . '/App/Core/Support/compiled/translations.php';
        $catalogs = null;
        if ($required || is_file($manifest)) {
            $data = json_decode(self::read($manifest), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($data) || !is_array($data['assets'] ?? null) || !is_array($data['clients'] ?? null)
                || !is_string($data['server_components'] ?? null) || preg_match(self::PHP_NAME, $data['server_components']) !== 1) {
                throw new \RuntimeException('Invalid build cleanup asset manifest.');
            }
            $keep['App/Core/Support/compiled/' . $data['server_components']] = true;
            if ($required && !is_file($root . '/App/Core/Support/compiled/' . $data['server_components'])) {
                throw new \RuntimeException('Missing current build cleanup components.');
            }
            self::assetReferences(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), $keep);
            if (isset($data['startup_index'])) {
                $name = $data['startup_index'];
                if (!is_string($name) || !preg_match('/^startup\.[a-f0-9]{24}\.json$/D', $name)) {
                    throw new \RuntimeException('Invalid startup index path.');
                }
                $keep['App/Core/Support/compiled/' . $name] = true;
            }
            $catalogs = $data['translations']['catalogs'] ?? null;
        }
        // Historical rollback snapshots can still contain the former separate PHP index.
        if ($catalogs === null && is_file($index)) {
            self::safePath($index);
            $data = (static fn (string $path): mixed => require $path)($index);
            if (!is_array($data) || !is_array($data['catalogs'] ?? null) || $data['catalogs'] === []) {
                throw new \RuntimeException('Invalid build cleanup translation index.');
            }
            $catalogs = $data['catalogs'];
        }
        if ($required && (!is_array($catalogs) || $catalogs === [])) {
            throw new \RuntimeException('Missing current build translation inventory.');
        }
        if (is_array($catalogs)) {
            foreach ($catalogs as $name) {
                if (!is_string($name) || preg_match(self::PHP_NAME, $name) !== 1) {
                    throw new \RuntimeException('Invalid build cleanup catalog path.');
                }
                $keep['App/Core/Support/compiled/' . $name] = true;
                if ($required && !is_file($root . '/App/Core/Support/compiled/' . $name)) {
                    throw new \RuntimeException('Missing current build cleanup catalog.');
                }
            }
        }
    }

    /** @param array<string, true> $keep */
    private static function assetReferences(string $text, array &$keep): void
    {
        preg_match_all('~/assets/build/([A-Za-z0-9_.-]+)~', $text, $matches);
        foreach ($matches[1] as $name) {
            if (preg_match(self::ASSET_NAME, $name) !== 1) {
                throw new \RuntimeException('Invalid build cleanup asset path.');
            }
            $keep['assets/build/' . $name] = true;
        }
    }

    private static function read(string $path): string
    {
        self::safePath($path);
        if (!is_file($path) || filesize($path) > 16777216) {
            throw new \RuntimeException('Missing or oversized build cleanup inventory.');
        }
        $text = file_get_contents($path);
        if ($text === false) {
            throw new \RuntimeException('Unable to read build cleanup inventory.');
        }
        return $text;
    }

    private static function safePath(string $path): void
    {
        for ($current = $path; $current !== dirname($current); $current = dirname($current)) {
            if (is_link($current)) {
                throw new \RuntimeException('Symbolic link in build cleanup inventory.');
            }
        }
    }
}
