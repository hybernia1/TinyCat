<?php
declare(strict_types=1);

namespace TinyCat\Support;

use InvalidArgumentException;
use JsonException;
use Throwable;
use TinyCat\Core\Runtime\Failure;

if (!defined('TINYCAT')) {
    http_response_code(403);
    exit('Forbidden');
}

/**
 * Shared cache facade for computed data and node-local coordination.
 *
 * JSON entries and private computed files use the configured cache directory.
 * Operational namespaces and their locks have independent lifetimes.
 */
final class Cache
{
    private const int MEMCACHED_TIMEOUT_MS = 100;
    private const int MEMCACHED_MAX_ITEM_BYTES = 900000;

    private static ?\Memcached $memcachedClient = null;
    private static bool $memcachedInitialized = false;
    private static ?string $driver = null;
    /** @var array<mixed>|null */
    private static ?array $memcachedConfig = null;

    private function __construct()
    {
    }

    public static function get(string $key, int $ttl = 300): mixed
    {
        $lookup = self::lookup($key);

        return $lookup['found'] && $lookup['written_at'] >= time() - max(1, $ttl) ? $lookup['value'] : null;
    }

    /**
     * Coalesce computed-array misses between workers on this application node.
     * A refresh already in progress can serve stale data; a cold miss waits up
     * to two seconds, then computes independently if the lock is unavailable.
     *
     * @param callable(): array<mixed> $compute
     * @return array<mixed>
     */
    public static function rememberArray(string $key, int $ttl, callable $compute, bool $refresh = true): array
    {
        if (!$refresh) {
            $stale = self::read($key);
            return is_array($stale) ? $stale : [];
        }
        $cached = self::get($key, $ttl);
        if (is_array($cached)) {
            return $cached;
        }

        $directory = self::directory('locks');
        $lock = null;
        if (Storage::ensureDirectory($directory)) {
            // Keep lock files: unlinking one while another worker waits would
            // let later requests lock a different inode for the same key.
            $opened = @fopen($directory . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.lock', 'c');
            $lock = $opened === false ? null : $opened;
        }
        $acquired = false;
        try {
            if (is_resource($lock)) {
                $acquired = flock($lock, LOCK_EX | LOCK_NB);
                if (!$acquired) {
                    $stale = self::read($key);
                    if (is_array($stale)) {
                        return $stale;
                    }
                    $deadline = hrtime(true) + 2_000_000_000;
                    do {
                        usleep(10000);
                        $acquired = flock($lock, LOCK_EX | LOCK_NB);
                    } while (!$acquired && hrtime(true) < $deadline);
                }
                // A producer may have published while still holding the lock at our deadline.
                $cached = self::get($key, $ttl);
                if (is_array($cached)) {
                    return $cached;
                }
            }
            $value = $compute();
            self::put($key, $value, $ttl);
            return $value;
        } finally {
            if (is_resource($lock)) {
                if ($acquired) {
                    flock($lock, LOCK_UN);
                }
                fclose($lock);
            }
        }
    }

    /** Coordinate a read/compute/fill with its owner's invalidation on this node.
     * Unlike rememberArray, this never serves stale data or computes without the lock.
     * @template T
     * @param callable(): T $operation
     * @return T */
    public static function synchronized(string $key, callable $operation, bool $shared = false, ?string $directory = null): mixed
    {
        $directory ??= self::directory('coordination');
        if (!Storage::ensureDirectory($directory)) {
            throw new \RuntimeException('Cannot create cache coordination directory.');
        }
        $lock = @fopen($directory . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.lock', 'c');
        if ($lock === false) {
            throw new \RuntimeException('Cannot open cache coordination lock.');
        }
        try {
            if (!flock($lock, $shared ? LOCK_SH : LOCK_EX)) {
                throw new \RuntimeException('Cannot acquire cache coordination lock.');
            }
            return $operation();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public static function read(string $key): mixed
    {
        $lookup = self::lookup($key);

        return $lookup['found'] ? $lookup['value'] : null;
    }

    public static function put(string $key, mixed $value, int $ttl = 300, int $staleTtl = 3600): bool
    {
        $primary = self::driver() === 'memcached';
        $write = static function () use ($primary, $key, $value, $ttl, $staleTtl): bool {
            try {
                $payload = self::encode($value, $ttl, $staleTtl);
            } catch (JsonException) {
                return false;
            }
            $name = self::jsonFileName($key);
            if (!$primary) {
                return self::writeFile($name, $payload);
            }
            if (!self::memcachedPut($key, $payload, $ttl, $staleTtl)) {
                // Persist the primary bypass until a successful mutation reconciles both stores.
                $marked = self::writeFile($name, '', 'invalidations');
                self::memcachedForget($key);
                return self::writeFile($name, $payload) && $marked;
            }
            return self::filesystemForget($key) && self::clearInvalidation($key);
        };
        return $primary ? self::withMutationLock(hash('sha256', $key), $write) : $write();
    }

    public static function forget(string $key): bool
    {
        if (self::driver() !== 'memcached') {
            return self::filesystemForget($key);
        }

        return self::withMutationLock(hash('sha256', $key), static function () use ($key): bool {
            $primary = self::memcachedForget($key);
            $marked = $primary || self::writeFile(self::jsonFileName($key), '', 'invalidations');
            $filesystem = self::filesystemForget($key);
            return $marked && $filesystem && (!$primary || self::clearInvalidation($key));
        });
    }

    public static function file(string $fileName, string $namespace = ''): string
    {
        if (
            preg_match('/^[A-Za-z0-9._-]+$/', $fileName) !== 1
            || $fileName === '.'
            || $fileName === '..'
        ) {
            throw new InvalidArgumentException('Invalid cache file name.');
        }

        return self::directory($namespace) . DIRECTORY_SEPARATOR . $fileName;
    }

    public static function directory(string $namespace = ''): string
    {
        $configured = Config::get('cache.directory', getenv('TINYCAT_CACHE_DIRECTORY') ?: null);
        $directory = is_string($configured) && $configured !== ''
            ? $configured
            : Storage::path('cache');

        if ($namespace === '') {
            return $directory;
        }

        foreach (explode('/', str_replace('\\', '/', $namespace)) as $segment) {
            if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $segment) !== 1) {
                throw new InvalidArgumentException('Invalid cache namespace.');
            }

            $directory .= DIRECTORY_SEPARATOR . $segment;
        }

        return $directory;
    }

    public static function writeFile(string $fileName, string $content, string $namespace = ''): bool
    {
        $path = self::file($fileName, $namespace);
        $write = static fn (): bool => Storage::write($path, $content, 0664, true);
        return $namespace === '' && str_ends_with($fileName, '.json') ? self::withRootFileLock($fileName, $write) : $write();
    }

    /** Invalidate only computed root JSON entries; never unlink coordination
     * locks, resumable progress, private namespaces or unknown files. */
    public static function clearComputed(): void
    {
        $directory = self::directory();
        if (is_link($directory)) {
            throw new \RuntimeException('Unsafe cache directory.');
        }
        if (!is_dir($directory)) {
            return;
        }
        foreach (new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS) as $file) {
            if ($file instanceof \SplFileInfo && !$file->isLink() && $file->isFile() && $file->getExtension() === 'json') {
                FileSweep::remove($file->getPathname());
            }
        }
    }

    /**
     * Data caches only: generated assets and lock files have separate lifetimes.
     * Unrecognized or expired computed entries are disposable misses.
     * @return array{changed: int, has_more: bool}
     */
    public static function cleanupExpired(int $limit): array
    {
        $directory = self::directory();
        return FileSweep::run($directory, $limit, static function (array $files): array {
            $changed = 0;
            foreach ($files as $file) {
                if ($file->getExtension() !== 'json') {
                    continue;
                }
                $path = $file->getPathname();
                if (!self::expiredFile($path)) {
                    continue;
                }
                // Recheck under the writer's lock; the first read may predate a refresh.
                if (self::withRootFileLock($file->getFilename(), static fn (): bool => !is_link($path) && self::expiredFile($path) && FileSweep::remove($path))) {
                    $changed++;
                }
            }
            return ['changed' => $changed, 'has_more' => false];
        }, 'expired-cache', false);
    }

    /**
     * @return array{
     *     driver: 'filesystem'|'memcached',
     *     available: bool,
     *     memcached: array{
     *         configured: bool,
     *         extension: bool,
     *         available: bool,
     *         stats: array{servers: int, version: string, uptime: int, items: int, bytes: int, limit_bytes: int, hits: int, misses: int, evictions: int}
     *     }
     * }
     */
    public static function diagnostics(): array
    {
        $driver = self::driver();
        $memcachedConfigured = $driver === 'memcached';
        $memcachedExtension = class_exists('Memcached');
        $versions = $memcachedConfigured ? self::memcachedVersions() : [];
        $memcachedAvailable = $versions !== [];

        return [
            'driver' => $driver,
            'available' => !$memcachedConfigured || $memcachedAvailable,
            'memcached' => [
                'configured' => $memcachedConfigured,
                'extension' => $memcachedExtension,
                'available' => $memcachedAvailable,
                'stats' => self::memcachedDiagnostics($memcachedConfigured, $versions),
            ],
        ];
    }

    public static function available(): bool
    {
        return self::driver() !== 'memcached' || self::memcachedVersions() !== [];
    }

    /** Serialize mutations separately from rememberArray's computation lock. */
    private static function withMutationLock(string $name, callable $mutation): bool
    {
        $directory = self::directory('mutations');
        if (!Storage::ensureDirectory($directory)) {
            return false;
        }
        $lock = @fopen($directory . DIRECTORY_SEPARATOR . $name . '.lock', 'c');
        if ($lock === false) {
            return false;
        }
        try {
            if (!flock($lock, LOCK_EX)) {
                return false;
            }
            return $mutation();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private static function clearInvalidation(string $key): bool
    {
        $file = self::file(self::jsonFileName($key), 'invalidations');
        return !is_file($file) || @unlink($file);
    }

    /** Bound the number of lock files independently of how many disposable records are written. */
    private static function withRootFileLock(string $fileName, callable $operation): bool
    {
        return self::withMutationLock('file-' . substr(hash('sha256', $fileName), 0, 2), $operation);
    }

    private static function expiredFile(string $path): bool
    {
        $contents = @file_get_contents($path);
        return !is_string($contents) || !self::decode($contents)['found'];
    }

    /**
     * @param array<string, string> $versions
     * @return array{servers: int, version: string, uptime: int, items: int, bytes: int, limit_bytes: int, hits: int, misses: int, evictions: int}
     */
    private static function memcachedDiagnostics(bool $enabled, array $versions): array
    {
        $metrics = [
            'servers' => 0,
            'version' => '',
            'uptime' => 0,
            'items' => 0,
            'bytes' => 0,
            'limit_bytes' => 0,
            'hits' => 0,
            'misses' => 0,
            'evictions' => 0,
        ];

        if (!$enabled || ($client = self::memcachedClient()) === null) {
            return $metrics;
        }

        try {
            $serverStats = $client->getStats();

            if ($client->getResultCode() !== \Memcached::RES_SUCCESS) {
                return $metrics;
            }
        } catch (Throwable $failure) {
            Failure::report($failure);
            return $metrics;
        }

        $versionValues = [];

        foreach ($serverStats as $endpoint => $server) {
            if (!is_array($server)) {
                continue;
            }

            $metrics['servers']++;
            $metrics['uptime'] = max($metrics['uptime'], max(0, (int) ($server['uptime'] ?? 0)));
            $metrics['items'] += max(0, (int) ($server['curr_items'] ?? 0));
            $metrics['bytes'] += max(0, (int) ($server['bytes'] ?? 0));
            $metrics['limit_bytes'] += max(0, (int) ($server['limit_maxbytes'] ?? 0));
            $metrics['hits'] += max(0, (int) ($server['get_hits'] ?? 0));
            $metrics['misses'] += max(0, (int) ($server['get_misses'] ?? 0));
            $metrics['evictions'] += max(0, (int) ($server['evictions'] ?? 0));
            $version = trim((string) ($server['version'] ?? ($versions[$endpoint] ?? '')));

            if ($version !== '') {
                $versionValues[] = $version;
            }
        }

        $versionValues = array_values(array_unique($versionValues));
        $metrics['version'] = implode(', ', $versionValues);

        return $metrics;
    }

    /**
     * @return array{found: bool, value: mixed, written_at: int}
     */
    private static function lookup(string $key): array
    {
        if (self::driver() !== 'memcached') {
            return self::filesystemLookup($key);
        }

        $marker = self::file(self::jsonFileName($key), 'invalidations');
        clearstatcache(true, $marker);
        if (is_file($marker)) {
            return self::filesystemLookup($key);
        }
        $lookup = self::memcachedLookup($key);

        return $lookup['found'] ? $lookup : self::filesystemLookup($key);
    }

    /**
     * @return array{found: bool, value: mixed, written_at: int}
     */
    private static function filesystemLookup(string $key): array
    {
        $file = self::jsonFile($key);

        if (!is_file($file)) {
            return self::cacheMiss();
        }

        // A concurrent Windows replacement can remove the file after is_file().
        $json = @file_get_contents($file);

        if (!is_string($json) || $json === '') {
            return self::cacheMiss();
        }

        return self::decode($json);
    }

    /** @return array{found: bool, value: mixed, written_at: int} */
    private static function decode(string $json): array
    {
        try {
            $entry = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return self::cacheMiss();
        }
        if (!is_array($entry) || ($entry['_tinycat_cache'] ?? null) !== 3
            || !is_int($entry['written_at'] ?? null) || !is_int($entry['ttl'] ?? null)
            || !is_int($entry['stale_ttl'] ?? null) || !array_key_exists('value', $entry)
            || $entry['written_at'] <= time() - (max(1, $entry['ttl']) + max(0, $entry['stale_ttl']))) {
            return self::cacheMiss();
        }
        return ['found' => true, 'value' => $entry['value'], 'written_at' => $entry['written_at']];
    }

    private static function encode(mixed $value, int $ttl, int $staleTtl): string
    {
        return json_encode(['_tinycat_cache' => 3, 'written_at' => time(), 'ttl' => max(1, $ttl), 'stale_ttl' => max(0, $staleTtl), 'value' => $value], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private static function filesystemForget(string $key): bool
    {
        $file = self::jsonFile($key);

        return !is_file($file) || @unlink($file);
    }

    /**
     * @return array{found: bool, value: mixed, written_at: int}
     */
    private static function memcachedLookup(string $key): array
    {
        $client = self::memcachedClient();

        if ($client === null) {
            return self::cacheMiss();
        }

        try {
            $payload = $client->get(self::memcachedKey($key));
            $result = $client->getResultCode();
        } catch (Throwable $failure) {
            Failure::report($failure);
            return self::cacheMiss();
        }

        if ($result === \Memcached::RES_NOTFOUND) {
            return self::cacheMiss();
        }

        if ($result !== \Memcached::RES_SUCCESS || !is_string($payload)) {
            return self::cacheMiss();
        }

        return self::decode($payload);
    }

    private static function memcachedPut(string $key, string $payload, int $ttl, int $staleTtl): bool
    {
        $client = self::memcachedClient();

        if ($client === null) {
            return false;
        }

        if (strlen($payload) > self::memcachedMaxItemBytes()) {
            return false;
        }

        try {
            // Relative expiry avoids clock skew between PHP and the cache server.
            // Memcached interprets durations above 30 days as Unix timestamps.
            $retention = max(1, $ttl) + max(0, $staleTtl);
            return $client->set(self::memcachedKey($key), $payload, $retention <= 2_592_000 ? $retention : time() + $retention);
        } catch (Throwable $failure) {
            Failure::report($failure);
            return false;
        }
    }

    private static function memcachedForget(string $key): bool
    {
        $client = self::memcachedClient();

        if ($client === null) {
            return false;
        }

        try {
            if ($client->delete(self::memcachedKey($key))) {
                return true;
            }

            return $client->getResultCode() === \Memcached::RES_NOTFOUND;
        } catch (Throwable $failure) {
            Failure::report($failure);
            return false;
        }
    }

    /** @return array<string, string> */
    private static function memcachedVersions(): array
    {
        try {
            return array_filter(self::memcachedClient()?->getVersion() ?: [], static fn (mixed $version): bool => is_string($version) && $version !== '');
        } catch (Throwable $failure) {
            Failure::report($failure);
            return [];
        }
    }

    private static function memcachedClient(): ?\Memcached
    {
        if (self::$memcachedInitialized) {
            return self::$memcachedClient;
        }

        self::$memcachedInitialized = true;

        if (!class_exists('Memcached')) {
            return null;
        }

        $config = self::memcachedConfig();

        try {
            $persistentId = self::persistentId($config['persistent_id'] ?? '');
            $client = $persistentId !== '' ? new \Memcached($persistentId) : new \Memcached();
            $timeout = self::boundedInt($config['timeout_ms'] ?? self::MEMCACHED_TIMEOUT_MS, 10, 1000);
            $client->setOption(\Memcached::OPT_CONNECT_TIMEOUT, $timeout);
            $client->setOption(\Memcached::OPT_SEND_TIMEOUT, $timeout * 1000);
            $client->setOption(\Memcached::OPT_RECV_TIMEOUT, $timeout * 1000);
            $client->setOption(\Memcached::OPT_RETRY_TIMEOUT, 1);
            $client->setOption(\Memcached::OPT_TCP_NODELAY, true);

            if ($client->getServerList() === [] && !$client->addServers(self::memcachedServers($config['servers'] ?? []))) {
                return null;
            }

            return self::$memcachedClient = $client;
        } catch (Throwable $failure) {
            Failure::report($failure);
            return null;
        }
    }

    private static function memcachedKey(string $key): string
    {
        $config = self::memcachedConfig();

        return self::memcachedPrefix((string) ($config['prefix'] ?? 'tinycat:')) . hash('sha256', Version::CURRENT . ':' . Paths::basePath() . ':' . self::directory() . ':' . $key);
    }

    private static function memcachedMaxItemBytes(): int
    {
        $config = self::memcachedConfig();

        return self::boundedInt(
            $config['max_item_bytes'] ?? self::MEMCACHED_MAX_ITEM_BYTES,
            1024,
            1000000
        );
    }

    /**
     * @return 'filesystem'|'memcached'
     */
    private static function driver(): string
    {
        if (self::$driver !== null) {
            return self::$driver === 'memcached' ? 'memcached' : 'filesystem';
        }

        $config = Config::get('cache', []);
        $driver = is_array($config) ? strtolower(trim((string) ($config['driver'] ?? 'filesystem'))) : 'filesystem';

        return self::$driver = $driver === 'memcached' ? 'memcached' : 'filesystem';
    }

    /**
     * @return array<mixed>
     */
    private static function memcachedConfig(): array
    {
        if (self::$memcachedConfig !== null) {
            return self::$memcachedConfig;
        }

        $config = Config::get('cache.memcached', []);

        return self::$memcachedConfig = is_array($config) ? $config : [];
    }

    /**
     * @return list<array{host: string, port: int, weight: int}>
     */
    private static function memcachedServers(mixed $configured): array
    {
        $servers = [];

        foreach (is_array($configured) ? $configured : [] as $server) {
            if (!is_array($server)) {
                continue;
            }

            $host = trim((string) ($server['host'] ?? ''));
            $port = self::boundedInt($server['port'] ?? 11211, 1, 65535);

            if ($host === '' || strlen($host) > 255 || preg_match('/[\s\x00-\x1F]/', $host) === 1) {
                continue;
            }

            $servers[] = [
                'host' => $host,
                'port' => $port,
                'weight' => self::boundedInt($server['weight'] ?? 0, 0, 1000),
            ];
        }

        return $servers !== [] ? $servers : [['host' => '127.0.0.1', 'port' => 11211, 'weight' => 0]];
    }

    private static function memcachedPrefix(string $prefix): string
    {
        $prefix = preg_replace('/[^A-Za-z0-9:_-]+/', '_', $prefix) ?? 'tinycat:';
        $prefix = substr($prefix, 0, 120);

        return $prefix !== '' ? $prefix : 'tinycat:';
    }

    private static function persistentId(mixed $value): string
    {
        $value = preg_replace('/[^A-Za-z0-9_.-]+/', '_', trim((string) $value)) ?? '';

        return substr($value, 0, 120);
    }

    private static function boundedInt(mixed $value, int $minimum, int $maximum): int
    {
        return max($minimum, min($maximum, (int) $value));
    }

    /**
     * @return array{found: false, value: null, written_at: 0}
     */
    private static function cacheMiss(): array
    {
        return ['found' => false, 'value' => null, 'written_at' => 0];
    }

    private static function jsonFile(string $key): string
    {
        return self::file(self::jsonFileName($key));
    }

    private static function jsonFileName(string $key): string
    {
        return hash('sha256', $key) . '.json';
    }
}
