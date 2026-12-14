<?php
declare(strict_types=1);

namespace TinyCat\Core\Modules;

use TinyCat\Core\Security\SignedMetadata;
use TinyCat\Core\Updates\Package;
use TinyCat\Support\{Config, Storage};
use TinyCat\Support\Paths;
use TinyCat\Support\Version;

/** Explicitly fetched, signed catalog; never executes module code while reading it. */
final class RemoteCatalog extends Package
{
    private const string DEFAULT_URL = 'https://raw.githubusercontent.com/hybernia1/TinyCat/main/modules/catalog.json';
    private const string DOMAIN = "tinycat.module-catalog.v1\n";

    /** @return array<string, mixed> */
    public static function read(): array
    {
        $url = (string) Config::get('modules.catalog_url', self::DEFAULT_URL);
        $parts = parse_url($url);
        if (!is_array($parts) || isset($parts['query']) || isset($parts['fragment']) || !str_ends_with((string) ($parts['path'] ?? ''), '/catalog.json')) {
            throw new \RuntimeException('Invalid module catalog URL.');
        }
        $signatureUrl = substr($url, 0, -strlen('catalog.json')) . 'catalog.sig';
        $json = self::fetch($url, 1048576);
        $signature = self::fetch($signatureUrl, 1024);
        $key = (string) Config::get('modules.catalog_public_key', SignedMetadata::TINYCAT_PUBLIC_KEY);
        if (!SignedMetadata::verify(self::DOMAIN . $json, $signature, $key)) {
            throw new \RuntimeException('Module catalog signature could not be verified.');
        }
        $catalog = self::decodeJson($json, 'module catalog', 32);
        if (($catalog['format'] ?? null) !== 1 || !is_array($catalog['modules'] ?? null) || !array_is_list($catalog['modules']) || count($catalog['modules']) > 1000) {
            throw new \RuntimeException('Invalid module catalog.');
        }
        $seen = [];
        foreach ($catalog['modules'] as $module) {
            if (!is_array($module) || !is_string($module['id'] ?? null) || preg_match('/^[a-z][a-z0-9-]*(?:\.[a-z][a-z0-9-]*)+$/D', $module['id']) !== 1 || isset($seen[$module['id']]) || !is_string($module['name'] ?? null) || strlen($module['name']) > 190 || !is_string($module['description'] ?? null) || strlen($module['description']) > 4096 || !is_string($module['source'] ?? null) || !is_array($module['releases'] ?? null) || !array_is_list($module['releases']) || count($module['releases']) > 100) {
                throw new \RuntimeException('Invalid catalog module.');
            }
            $seen[$module['id']] = true;
            $versions = [];
            foreach ($module['releases'] as $release) {
                if (!is_array($release) || !is_string($release['version'] ?? null) || !self::validVersion($release['version']) || isset($versions[$release['version']]) || !is_string($release['minimum_core'] ?? null) || !self::validVersion($release['minimum_core']) || !is_string($release['minimum_php'] ?? null) || !self::validVersion($release['minimum_php']) || !is_string($release['url'] ?? null) || !is_string($release['sha256'] ?? null) || preg_match('/^[a-f0-9]{64}$/D', $release['sha256']) !== 1 || !is_int($release['bytes'] ?? null) || $release['bytes'] < 1 || $release['bytes'] > ModulePackage::MAX_BYTES) {
                    throw new \RuntimeException('Invalid catalog release.');
                }
                self::githubUrl($release['url'], 'Invalid catalog package URL.');
                $versions[$release['version']] = true;
            }
        }
        $catalog['catalog_hash'] = hash('sha256', $json);
        return $catalog;
    }

    /** @param array<string, mixed> $catalog
     * @return array<string, mixed> */
    public static function presentation(array $catalog): array
    {
        $snapshot = Administration::snapshot();
        $root = Paths::basePath();
        $descriptor = $root . '/App/distribution.json';
        $base = is_file($descriptor) ? Distribution::validate(self::decodeJson((string) file_get_contents($descriptor), 'distribution')) : null;
        $packages = PackageRegistry::read($root);
        $available = array_column($snapshot['items'], null, 'id');
        $items = [];
        foreach ($catalog['modules'] as $module) {
            $id = $module['id'];
            $old = $packages[$id]['version'] ?? null;
            $bundled = isset($base['selection'][$id]);
            $unmanaged = $old === null && isset($available[$id]) && !$bundled;
            $candidate = null;
            foreach ($module['releases'] as $release) {
                if (version_compare(Version::CURRENT, $release['minimum_core'], '<') || version_compare(PHP_VERSION, $release['minimum_php'], '<')) {
                    continue;
                }
                if ($candidate === null || version_compare($release['version'], $candidate['version'], '>')) {
                    $candidate = $release;
                }
            }
            $reason = !$snapshot['manageable'] ? 'unavailable' : ($bundled ? 'bundled' : ($unmanaged ? 'unmanaged' : ($candidate === null ? 'incompatible' : ($old !== null && version_compare($candidate['version'], $old, '<=') ? 'current' : ''))));
            $items[] = ['id' => $id, 'name' => $module['name'], 'description' => $module['description'],
                'installed_version' => $old, 'selected_version' => $candidate['version'] ?? null,
                'action' => $reason === '' ? ($old === null ? 'install' : 'update') : null, 'reason' => $reason];
        }
        return ['items' => $items, 'revision' => self::revision($catalog['catalog_hash'], $snapshot['revision']), 'installation_revision' => $snapshot['revision']];
    }

    /** @return array<string, mixed> */
    public static function install(string $id, string $version, string $revision): array
    {
        $catalog = self::read();
        $listing = self::presentation($catalog);
        if (!hash_equals($listing['revision'], $revision)) {
            throw new \DomainException('modules.stale', 409);
        }
        $selected = null;
        foreach ($listing['items'] as $item) {
            if ($item['id'] !== $id || $item['action'] === null || $item['selected_version'] !== $version) {
                continue;
            }
            foreach ($catalog['modules'] as $module) {
                if ($module['id'] !== $id) {
                    continue;
                }
                foreach ($module['releases'] as $release) {
                    if ($release['version'] === $version) {
                        $selected = $release;
                        break;
                    }
                }
            }
        }
        if (!is_array($selected)) {
            throw new \RuntimeException('Module release is unavailable for installation.');
        }
        if (version_compare(Version::CURRENT, $selected['minimum_core'], '<') || version_compare(PHP_VERSION, $selected['minimum_php'], '<')) {
            throw new \RuntimeException('Module requires a newer runtime.');
        }
        $file = self::temporary();
        try {
            self::downloadGitHubFile($selected['url'], $file, ModulePackage::MAX_BYTES, 'application/octet-stream', 'module-catalog', 'module');
            clearstatcache(true, $file);
            if (filesize($file) !== $selected['bytes'] || !hash_equals($selected['sha256'], (string) hash_file('sha256', $file))) {
                throw new \RuntimeException('Module download does not match signed catalog.');
            }
            return ModulePackage::install($file, $listing['installation_revision'], ['id' => $id, 'version' => $version, 'minimum_core' => $selected['minimum_core'], 'minimum_php' => $selected['minimum_php']]);
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    private static function revision(string $catalogHash, string $installationRevision): string
    {
        return hash('sha256', $catalogHash . ':' . $installationRevision);
    }

    private static function fetch(string $url, int $limit): string
    {
        $file = self::temporary();
        try {
            self::downloadGitHubFile($url, $file, $limit, 'application/octet-stream', 'module-catalog', 'catalog');
            $bytes = file_get_contents($file);
            if (!is_string($bytes)) {
                throw new \RuntimeException('Cannot read module catalog.');
            }
            return $bytes;
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    /** Stage names follow the existing abandoned-upload cleanup policy. */
    private static function temporary(): string
    {
        $directory = Storage::path('modules/uploads');
        self::ensureDirectory($directory);
        $file = $directory . '/' . bin2hex(random_bytes(16)) . '.zip';
        $handle = @fopen($file, 'x+b');
        if ($handle === false) {
            throw new \RuntimeException('Cannot stage catalog download.');
        }
        fclose($handle);
        return $file;
    }
}
