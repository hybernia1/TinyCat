<?php
declare(strict_types=1);

namespace TinyCat\Social\Posts;

use GdImage;

use RuntimeException;
use TinyCat\Core\Files\FileStorage;
use TinyCat\Core\Files\Images;
use TinyCat\Core\Links\Metadata;
use TinyCat\Support\Paths;
use TinyCat\Support\Storage;

/** Derived raster cache, protected by lazy references from every installed owner. */
final class LinkImages
{
    public static function store(string $imageUrl, string $variant = 'card'): string
    {
        $imageUrl = trim($imageUrl);
        if ($imageUrl === '' || !extension_loaded('gd') || !function_exists('imagewebp')) {
            return '';
        }
        if (str_starts_with($imageUrl, '/uploads/links/')) {
            if (!self::exists($imageUrl)) {
                return '';
            }
            @touch(Paths::basePath(ltrim($imageUrl, '/')));
            return $imageUrl;
        }
        if (!Metadata::isSafeRemoteUrl($imageUrl)) {
            return '';
        }

        if (!in_array($variant, ['card', 'social', 'video', 'reel'], true)) {
            throw new \InvalidArgumentException('Unknown link image variant.');
        }
        $subfolder = date('Y/m');
        $filename = substr(hash('sha256', $variant === 'card' ? $imageUrl : $imageUrl . "\0" . $variant), 0, 40) . '.webp';
        $directory = Paths::basePath('uploads/links/' . $subfolder);
        $target = $directory . DIRECTORY_SEPARATOR . $filename;
        $localUrl = '/uploads/links/' . $subfolder . '/' . $filename;

        if (is_file($target)) {
            @touch($target);
            return $localUrl;
        }

        $response = Metadata::fetchImage($imageUrl);
        $body = (string) ($response['body'] ?? '');
        $info = $body !== '' && function_exists('getimagesizefromstring') ? @getimagesizefromstring($body) : false;
        $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $width = is_array($info) ? (int) $info[0] : 0;
        $height = is_array($info) ? (int) $info[1] : 0;
        $mime = is_array($info) ? strtolower((string) $info['mime']) : '';

        if (
            $response === null
            || !in_array($mime, $allowedMimes, true)
            || $width < 1
            || $height < 1
            || $width > 8192
            || $height > 8192
            || $height > intdiv(20_000_000, $width)
        ) {
            return '';
        }

        $source = @imagecreatefromstring($body);
        if (!$source instanceof GdImage) {
            return '';
        }

        $targetWidth = 184;
        $targetHeight = 172;
        $targetRatio = $targetWidth / $targetHeight;
        $sourceRatio = $width / $height;
        $cropWidth = $width;
        $cropHeight = $height;
        $sourceX = 0;
        $sourceY = 0;

        if ($sourceRatio > $targetRatio) {
            $cropWidth = max(1, (int) round($height * $targetRatio));
            $sourceX = (int) floor(($width - $cropWidth) / 2);
        } elseif ($sourceRatio < $targetRatio) {
            $cropHeight = max(1, (int) round($width / $targetRatio));
            $sourceY = (int) floor(($height - $cropHeight) / 2);
        }

        if ($variant !== 'card') {
            [$maxWidth, $maxHeight] = match ($variant) {
                'social' => [800, 600], 'reel' => [540, 960], default => [960, 540]
            };
            $scale = min(1, $maxWidth / $width, $maxHeight / $height);
            $targetWidth = max(1, (int) round($width * $scale));
            $targetHeight = max(1, (int) round($height * $scale));
            $sourceX = $sourceY = 0;
            $cropWidth = $width;
            $cropHeight = $height;
        }

        $canvas = Images::image_resample($source, $targetWidth, $targetHeight, $sourceX, $sourceY, $cropWidth, $cropHeight);
        imagedestroy($source);

        if (!Storage::ensureDirectory($directory)) {
            imagedestroy($canvas);
            return '';
        }

        try {
            Images::image_write_webp($canvas, $target, [$variant === 'card' ? 62 : 78], keepExisting: true);
            return $localUrl;
        } catch (RuntimeException) {
            return '';
        } finally {
            imagedestroy($canvas);
        }
    }

    public static function files(): FileStorage
    {
        return new FileStorage('uploads/links', '/uploads/links', 'link-images', 'webp', identityLength: 40, referenceUrls: true);
    }

    public static function exists(string $url): bool
    {
        if (!str_starts_with($url, '/uploads/links/')) {
            return false;
        }
        $relative = str_replace('\\', '/', trim(substr($url, strlen('/uploads/links/')), '/'));
        if (!preg_match('~^[0-9]{4}/[0-9]{2}/[a-f0-9]{40}\.webp$~', $relative) || str_contains($relative, '..')) {
            return false;
        }

        return is_file(Paths::basePath('uploads/links/' . $relative));
    }
}
