<?php
declare(strict_types=1);

namespace TinyCat\Core\Files;

use InvalidArgumentException;
use RuntimeException;
use TinyCat\Core\Modules\ModuleAutoload;
use TinyCat\Support\FileSweep;
use TinyCat\Support\Paths;
use TinyCat\Support\Storage;

/** File identities, bounded recovery and reference-aware deletion; no domain SQL. */
final readonly class FileStorage
{
    public function __construct(
        public string $directory,
        public string $baseUrl,
        public string $referenceGroup,
        public string $extension,
        public int $minimumAge = 3600,
        public int $identityLength = 32,
        public bool $referenceUrls = false,
    ) {
        if (preg_match('~^(?:uploads|storage)/[a-zA-Z0-9_/-]+$~D', $directory) !== 1
            || in_array('..', explode('/', $directory), true) || str_contains($directory, '//') || str_ends_with($directory, '/')
            || preg_match('/^[a-z0-9]+$/D', $extension) !== 1 || $referenceGroup === '' || $minimumAge < 1
            || $identityLength < 16 || $identityLength > 128 || $identityLength % 2 !== 0 || ($referenceUrls && $baseUrl === '')
            || ($baseUrl !== '' && preg_match('~^/[a-zA-Z0-9_/-]+$~D', $baseUrl) !== 1)) {
            throw new InvalidArgumentException('Invalid file storage definition.');
        }
    }

    /** The writer must atomically publish a complete file or throw. Returns its opaque identity. */
    public function publish(callable $writer): string
    {
        $path = date('Y/m') . '/' . bin2hex(random_bytes(max(1, intdiv($this->identityLength, 2)))) . '.' . $this->extension;
        $directory = Paths::basePath($this->directory . '/' . dirname($path));
        if (!Storage::ensureDirectory($directory)) {
            throw new RuntimeException('Could not create file directory.');
        }
        $target = $this->absolutePath($path);
        if ($target === '' || is_link($target) || file_exists($target)) {
            throw new RuntimeException('Invalid file destination.');
        }
        $reservation = $directory . '/.file-' . pathinfo(basename($path), PATHINFO_FILENAME);
        $handle = @fopen($reservation, 'x');
        if ($handle === false) {
            throw new RuntimeException('Could not reserve file identity.');
        }
        fclose($handle);
        $ownedTarget = !file_exists($target);
        try {
            if (!$ownedTarget) {
                throw new RuntimeException('File identity already exists.');
            }
            $writer($target);
            clearstatcache(true, $target);
            if (@filetype($target) !== 'file') {
                throw new RuntimeException('File writer did not publish a regular file.');
            }
        } catch (\Throwable $error) {
            if ($ownedTarget) {
                @unlink($target);
            } throw $error;
        } finally {
            @unlink($reservation);
        }
        return $path;
    }

    public function url(string $path): string
    {
        $path = $this->normalizePath($path);

        return $path === '' || $this->baseUrl === '' ? '' : $this->baseUrl . '/' . $path;
    }

    /** Resolve only an existing regular owner-relative file; authorization belongs to the caller. */
    public function existingPath(string $path): string
    {
        $file = $this->absolutePath($path);
        if ($file === '' || is_link($file) || !is_file($file) || !is_readable($file)) {
            throw new RuntimeException('Stored file is unavailable.');
        }
        return $file;
    }

    public function delete(string $path): void
    {
        $path = $this->normalizePath($path);
        if ($path !== '' && References::retained($this->referenceGroup, [$this->referenceUrls ? $this->url($path) : $path]) === []) {
            $this->deletePath($path);
        }
    }

    /**
     * Removes owned files without a retained owner reference. Files created in the
     * configured grace period are deliberately left alone so an in-flight upload cannot race
     * the scheduled cleanup.
     *
     * @return array{changed: int, has_more: bool}
     */
    public function cleanupOrphans(int $limit, string $relativeDirectory = ''): array
    {
        $limit = max(1, $limit);
        $relativeDirectory = trim(str_replace('\\', '/', $relativeDirectory), '/');

        if ($relativeDirectory !== '' && preg_match('~^\d{4}/\d{2}$~D', $relativeDirectory) !== 1) {
            throw new InvalidArgumentException('Invalid file cleanup directory.');
        }

        $directory = Paths::basePath($this->directory . ($relativeDirectory !== '' ? '/' . $relativeDirectory : ''));
        $base = realpath(Paths::basePath($this->directory));
        $resolved = realpath($directory);
        if ($base !== false && $resolved !== false && $resolved !== $base && !ModuleAutoload::inside($resolved, $base)) {
            throw new RuntimeException('File cleanup directory escapes storage.');
        }
        $pathPrefix = $relativeDirectory !== '' ? $relativeDirectory . '/' : '';

        if (!is_dir($directory)) {
            return ['changed' => 0, 'has_more' => false];
        }

        return FileSweep::run($directory, $limit, function (array $files) use ($pathPrefix, $directory): array {
            $paths = [];
            $temporary = [];
            foreach ($files as $file) {
                if ($file->getMTime() < time() - 172800 && preg_match('/^\.(?:image-|file-|tinycat-write-)[A-Za-z0-9]+$/D', $file->getFilename()) === 1) {
                    $temporary[] = $file->getPathname();
                }

                if ($file->getMTime() > time() - $this->minimumAge) {
                    continue;
                }
                $relative = $this->normalizePath($pathPrefix . str_replace('\\', '/', substr($file->getPathname(), strlen($directory) + 1)));
                if ($relative !== '') {
                    $paths[$relative] = $file->getPathname();
                }
            }
            $stored = array_fill_keys(References::retained($this->referenceGroup, array_map(fn (string $path): string => $this->referenceUrls ? $this->url($path) : $path, array_keys($paths))), true);
            $changed = 0;
            foreach ($paths as $relative => $path) {
                clearstatcache(true, $path);
                $modified = @filemtime($path);
                if (!isset($stored[$this->referenceUrls ? $this->url($relative) : $relative]) && $modified !== false && $modified <= time() - $this->minimumAge && !is_link($path) && $this->deletePath($relative)) {
                    $changed++;
                }
            }
            foreach ($temporary as $path) {
                clearstatcache(true, $path);
                $modified = @filemtime($path);
                if ($modified !== false && $modified < time() - 172800 && FileSweep::remove($path)) {
                    $changed++;
                }
            }
            return ['changed' => $changed, 'has_more' => false];
        });
    }

    private function absolutePath(string $path): string
    {
        $path = $this->normalizePath($path);
        if ($path === '') {
            return '';
        }

        $base = realpath(Paths::basePath($this->directory));
        $file = Paths::basePath($this->directory . '/' . $path);
        $directory = realpath(dirname($file));

        return $base !== false && $directory !== false && ModuleAutoload::inside($directory, $base) ? $file : '';
    }

    private function deletePath(string $path): bool
    {
        $file = $this->absolutePath($path);

        return $file !== '' && (!is_file($file) || @unlink($file));
    }

    private function normalizePath(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));

        return preg_match('~^\d{4}/\d{2}/[a-f0-9]{' . $this->identityLength . '}\.' . $this->extension . '$~D', $path) === 1 ? $path : '';
    }
}
