<?php
declare(strict_types=1);

namespace TinyCat\Core\Ui;

use GdImage;
use RuntimeException;
use Throwable;
use TinyCat\Core\Files\References;
use TinyCat\Core\Runtime\HttpKernel;
use TinyCat\Core\Runtime\Startup;
use TinyCat\Core\Settings\Store;
use TinyCat\Http\Document;
use TinyCat\Http\Request;
use TinyCat\Support\FileSweep;
use TinyCat\Support\Languages;
use TinyCat\Support\Paths;

if (!defined('TINYCAT')) {
    http_response_code(403);
    exit('Forbidden');
}

final class Branding
{
    public const LIGHT_THEME_COLOR = '#f6f6f4';
    public const DARK_THEME_COLOR = '#1c1d21';
    public const MANIFEST_THEME_COLOR = '#64748b';
    private const CACHE_VERSION = '2';

    public const VARIANTS = [
        'favicon' => [
            'route' => '/favicon-32x32.png',
            'suffix' => '-32.png',
            'size' => 32,
            'scale' => 1.0,
            'background' => null,
        ],
        'apple' => [
            'route' => '/apple-touch-icon.png',
            'suffix' => '-apple-touch.png',
            'size' => 180,
            'scale' => 1.0,
            'background' => '#ffffff',
        ],
        'pwa-192' => [
            'route' => '/icon-192.png',
            'suffix' => '-192.png',
            'size' => 192,
            'scale' => 1.0,
            'background' => '#ffffff',
        ],
        'pwa-512' => [
            'route' => '/icon-512.png',
            'suffix' => '-512.png',
            'size' => 512,
            'scale' => 1.0,
            'background' => '#ffffff',
        ],
        'maskable-512' => [
            'route' => '/icon-maskable-512.png',
            'suffix' => '-maskable-512.png',
            'size' => 512,
            'scale' => 0.64,
            'background' => self::MANIFEST_THEME_COLOR,
        ],
    ];

    public static function handles(string $path): bool
    {
        return $path === '/site.webmanifest' || array_any(self::VARIANTS, static fn (array $variant): bool => $variant['route'] === $path);
    }

    /**
     * @return array<mixed>
     */
    public static function metadata(): array
    {
        return [
            'manifest_url' => '/site.webmanifest?v=' . self::version(),
            'favicon_url' => self::iconUrl('favicon'),
            'apple_touch_icon_url' => self::iconUrl('apple'),
            'light_theme_color' => self::LIGHT_THEME_COLOR,
            'dark_theme_color' => self::DARK_THEME_COLOR,
        ];
    }

    public static function iconUrl(string $kind): string
    {
        $variant = self::variant($kind);
        $source = self::source();

        if ($variant === null || $source === null) {
            return '';
        }

        $variantPath = self::variantPath($source['path'], (string) $variant['suffix']);

        if (is_file($variantPath)) {
            return self::variantUrl($source['url'], (string) $variant['suffix']);
        }

        return (string) $variant['route'] . '?v=' . self::version();
    }

    public static function writeVariants(GdImage $source, string $directory, string $stem): void
    {
        $stem = preg_replace('/[^a-z0-9_-]/i', '', $stem) ?: 'favicon';

        if (!is_dir($directory)) {
            throw new RuntimeException('Site icon directory does not exist.');
        }

        $written = [];

        try {
            foreach (self::VARIANTS as $variant) {
                $path = $directory . DIRECTORY_SEPARATOR . $stem . (string) $variant['suffix'];
                $written[] = $path;
                $canvas = self::renderVariant($source, $variant);
                $saved = imagepng($canvas, $path, 9);
                imagedestroy($canvas);

                if (!$saved) {
                    throw new RuntimeException('Could not write site icon variant.');
                }
            }
        } catch (Throwable $exception) {
            foreach ($written as $path) {
                if (is_file($path)) {
                    @unlink($path);
                }
            }

            throw $exception;
        }
    }

    /** Delete only complete, unreferenced owner sets. All references resolve before unlink.
     * @param list<string> $paths
     * @param list<string>|null $onlyFiles Restrict scheduled scans to their visited batch. */
    public static function deleteUnused(array $paths, ?array $onlyFiles = null): int
    {
        $paths = array_values(array_unique(array_filter($paths, static fn (string $path): bool => preg_match('~^[0-9]{4}/[0-9]{2}/[a-z0-9_-]+\.webp$~iD', $path) === 1)));
        $retained = References::retained('branding', $paths);
        $allowed = $onlyFiles === null ? null : array_fill_keys(array_map(static fn (string $file): string => str_replace(DIRECTORY_SEPARATOR, '/', $file), $onlyFiles), true);
        $changed = 0;
        foreach (array_diff($paths, $retained) as $path) {
            $absolute = Paths::basePath('uploads/site/' . $path);
            $base = realpath(Paths::basePath('uploads/site'));
            $directory = realpath(dirname($absolute));
            if ($base === false || $directory === false || !str_starts_with($directory, $base . DIRECTORY_SEPARATOR)) {
                throw new RuntimeException('Branding path escapes upload storage.');
            }
            // Refuse symlinked year/month parents as well as symlinked files.
            if (is_link(dirname(dirname($absolute))) || is_link(dirname($absolute))) {
                throw new RuntimeException('Branding directory is a symlink.');
            }
            foreach ([$absolute, ...array_map(static fn (array $variant): string => self::variantPath($absolute, $variant['suffix']), self::VARIANTS)] as $file) {
                if ($allowed !== null && !isset($allowed[str_replace(DIRECTORY_SEPARATOR, '/', $file)])) {
                    continue;
                }
                if (is_link($file)) {
                    throw new RuntimeException('Branding file is a symlink.');
                }
                if (FileSweep::remove($file)) {
                    $changed++;
                }
            }
        }
        return $changed;
    }

    /** @return array{changed: int, has_more: bool} */
    public static function cleanupOrphans(int $limit): array
    {
        $base = Paths::basePath('uploads/site');
        return FileSweep::run($base, $limit, static function (array $files) use ($base): array {
            $paths = [];
            foreach ($files as $file) {
                if ($file->getMTime() > time() - 3600) {
                    continue;
                }
                $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($base) + 1));
                if (str_ends_with($relative, '.png')) {
                    $suffix = '';
                    foreach (self::VARIANTS as $variant) {
                        if (strlen($variant['suffix']) > strlen($suffix) && str_ends_with($relative, $variant['suffix'])) {
                            $suffix = $variant['suffix'];
                        }
                    }
                    if ($suffix !== '') {
                        $relative = substr($relative, 0, -strlen($suffix)) . '.webp';
                    }
                }
                if (preg_match('~^[0-9]{4}/[0-9]{2}/[a-z0-9_-]+\.webp$~iD', $relative) !== 1) {
                    continue;
                }
                // Protect an active preparation even when the encountered variant is older.
                $set = $base . '/' . $relative;
                $members = [$set, ...array_map(static fn (array $variant): string => self::variantPath($set, $variant['suffix']), self::VARIANTS)];
                if (array_any($members, static fn (string $path): bool => is_file($path) && filemtime($path) > time() - 3600)) {
                    continue;
                }
                $paths[$relative] = $relative;
            }
            return ['changed' => self::deleteUnused(array_values($paths), array_map(static fn (\SplFileInfo $file): string => $file->getPathname(), $files)), 'has_more' => false];
        });
    }

    public static function respondIcon(string $kind): never
    {
        $variant = self::variant($kind);
        $source = self::source();

        if ($variant === null || $source === null) {
            self::notFound();
        }

        $version = self::version();
        $etag = '"tinycat-icon-' . $kind . '-' . $version . '"';
        self::cacheHeaders($version, $etag);
        header('Content-Type: image/png');
        if (Request::current()->method() === 'HEAD') {
            exit;
        }

        $variantPath = self::variantPath($source['path'], (string) $variant['suffix']);

        if (is_file($variantPath)) {
            header('Content-Length: ' . (string) filesize($variantPath));
            readfile($variantPath);
            exit;
        }

        if (!extension_loaded('gd') || !function_exists('imagecreatefromwebp')) {
            self::notFound();
        }

        $image = @imagecreatefromwebp($source['path']);

        if (!$image instanceof GdImage) {
            self::notFound();
        }

        $canvas = self::renderVariant($image, $variant);
        imagedestroy($image);
        ob_start();
        imagepng($canvas, null, 9);
        imagedestroy($canvas);
        $png = (string) ob_get_clean();
        header('Content-Length: ' . strlen($png));
        echo $png;
        exit;
    }

    public static function respondManifest(): never
    {
        $version = self::version();

        $name = trim((string) Store::config('site.name', 'TinyCat')) ?: 'TinyCat';
        $description = trim((string) Store::config('site.meta_description', ''));
        $icons = [];

        foreach ([
            'pwa-192' => ['sizes' => '192x192', 'purpose' => 'any'],
            'pwa-512' => ['sizes' => '512x512', 'purpose' => 'any'],
            'maskable-512' => ['sizes' => '512x512', 'purpose' => 'maskable'],
        ] as $kind => $definition) {
            $src = self::iconUrl($kind);

            if ($src !== '') {
                $icons[] = [
                    'src' => $src,
                    'sizes' => $definition['sizes'],
                    'type' => 'image/png',
                    'purpose' => $definition['purpose'],
                ];
            }
        }

        $manifest = [
            'id' => '/',
            'name' => $name,
            'short_name' => self::shortName($name),
            'description' => $description,
            'lang' => Languages::language_code((string) Startup::option('i18n.locale', 'en')),
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => self::LIGHT_THEME_COLOR,
            'theme_color' => self::MANIFEST_THEME_COLOR,
            'icons' => $icons,
        ];

        $body = json_encode(
            $manifest,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR
        );
        $immutable = hash_equals($version, trim((string) ($_GET['v'] ?? '')));
        Document::respond($body, 'application/manifest+json', $immutable ? 31536000 : 86400, $immutable);
        exit;
    }

    /**
     * @return array<mixed>
     */
    private static function variant(string $kind): ?array
    {
        return isset(self::VARIANTS[$kind]) ? self::VARIANTS[$kind] : null;
    }

    /**
     * @return array<mixed>
     */
    private static function source(): ?array
    {
        $relativePath = trim(str_replace('\\', '/', (string) Store::config('site.favicon_path', '')), '/');

        if (
            $relativePath === ''
            || str_contains($relativePath, '..')
            || !preg_match('~^[a-z0-9/_-]+\.webp$~i', $relativePath)
        ) {
            return null;
        }

        $path = Paths::basePath('uploads/site/' . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));

        if (!is_file($path)) {
            return null;
        }

        $url = trim((string) Store::config('site.favicon_url', ''));

        if ($url === '' || !str_starts_with($url, '/uploads/site/')) {
            $url = '/uploads/site/' . $relativePath;
        }

        return ['path' => $path, 'url' => $url];
    }

    private static function variantPath(string $sourcePath, string $suffix): string
    {
        $stem = pathinfo($sourcePath, PATHINFO_FILENAME);

        return dirname($sourcePath) . DIRECTORY_SEPARATOR . $stem . $suffix;
    }

    private static function variantUrl(string $sourceUrl, string $suffix): string
    {
        $path = (string) (parse_url($sourceUrl, PHP_URL_PATH) ?: $sourceUrl);
        $directory = rtrim(str_replace('\\', '/', dirname($path)), '/');
        $stem = pathinfo($path, PATHINFO_FILENAME);

        return ($directory !== '' ? $directory : '') . '/' . $stem . $suffix;
    }

    private static function version(): string
    {
        $source = self::source();
        $fingerprint = implode('|', [
            self::CACHE_VERSION,
            (string) Store::config('site.name', 'TinyCat'),
            (string) Store::config('site.meta_description', ''),
            (string) Store::config('i18n.locale', Store::config('install.locale', 'en')),
            (string) ($source['url'] ?? ''),
            $source !== null ? (string) filemtime($source['path']) : '',
            $source !== null ? (string) filesize($source['path']) : '',
        ]);

        return substr(hash('sha256', $fingerprint), 0, 12);
    }

    private static function shortName(string $name): string
    {
        if (function_exists('mb_substr')) {
            return mb_substr($name, 0, 30);
        }

        return substr($name, 0, 30);
    }

    /**
     * @param array<mixed> $variant
     */
    private static function renderVariant(GdImage $source, array $variant): GdImage
    {
        $size = max(1, (int) ($variant['size'] ?? 32));
        $scale = max(0.1, min(1.0, (float) ($variant['scale'] ?? 1.0)));
        $background = $variant['background'] ?? null;
        $canvas = imagecreatetruecolor($size, $size);

        if (!$canvas instanceof GdImage) {
            throw new RuntimeException('Could not create site icon canvas.');
        }

        if (is_string($background) && preg_match('/^#([a-f0-9]{6})$/i', $background, $matches)) {
            $rgb = hexdec($matches[1]);
            $color = imagecolorallocate($canvas, ($rgb >> 16) & 255, ($rgb >> 8) & 255, $rgb & 255);
            if ($color === false) {
                throw new RuntimeException('Could not allocate icon color.');
            }
            imagefilledrectangle($canvas, 0, 0, $size, $size, $color);
        } else {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            if ($transparent === false) {
                throw new RuntimeException('Could not allocate icon color.');
            }
            imagefilledrectangle($canvas, 0, 0, $size, $size, $transparent);
            imagealphablending($canvas, true);
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $cropSize = min($sourceWidth, $sourceHeight);
        $sourceX = (int) floor(($sourceWidth - $cropSize) / 2);
        $sourceY = (int) floor(($sourceHeight - $cropSize) / 2);
        $contentSize = max(1, (int) round($size * $scale));
        $offset = (int) floor(($size - $contentSize) / 2);

        imagecopyresampled(
            $canvas,
            $source,
            $offset,
            $offset,
            $sourceX,
            $sourceY,
            $contentSize,
            $contentSize,
            $cropSize,
            $cropSize
        );

        return $canvas;
    }

    private static function cacheHeaders(string $version, string $etag): void
    {
        header_remove('Expires');
        header_remove('Pragma');
        header('ETag: ' . $etag);

        $requestedVersion = trim((string) ($_GET['v'] ?? ''));
        header('Cache-Control: ' . ($requestedVersion !== '' && hash_equals($version, $requestedVersion)
            ? 'public, max-age=31536000, immutable'
            : 'public, max-age=86400'));
        foreach (explode(',', (string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) as $candidate) {
            if (trim($candidate) === '*' || preg_replace('/^W\//', '', trim($candidate)) === $etag) {
                http_response_code(304);
                exit;
            }
        }
    }

    private static function notFound(): never
    {
        HttpKernel::exception(new \DomainException('Icon not found.', 404));
        exit;
    }
}
