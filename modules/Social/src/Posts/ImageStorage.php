<?php
declare(strict_types=1);

namespace TinyCat\Social\Posts;

use TinyCat\Core\Files\{FileStorage, ImagePolicy, RasterStorage};
use TinyCat\Core\Modules\FilePurpose;
use TinyCat\Core\Runtime\Startup;
use TinyCat\Database\Connection;

/** Social owns its attachment purpose, policy and existing physical identities. */
final class ImageStorage
{
    public static function files(): FileStorage
    {
        return new FileStorage('uploads/status-images', '/uploads/status-images', 'raster-images:uploads/status-images', 'webp');
    }

    public static function create(): RasterStorage
    {
        return new RasterStorage(self::files(), new ImagePolicy(
            enabled: (bool) Startup::option('content_images.enabled', true),
            maxSourceBytes: 10_485_760, maxSourceDimension: 8192, maxSourcePixels: 16_777_216,
            allowedMimes: ['image/jpeg', 'image/png', 'image/webp'], maxDimension: 800,
            maxBytes: max(20, min(1024, (int) Startup::option('content_images.max_upload_kb', 100))) * 1024,
            qualities: [82, 76, 70, 64, 58, 52, 46, 40],
            allowedRemote: static fn (string $url): bool => Policy::blockedHost($url) === '',
        ));
    }

    public static function current(): RasterStorage
    {
        $storage = FilePurpose::current('social.post-images');
        return $storage instanceof RasterStorage ? $storage : throw new \LogicException('Post images require raster storage.');
    }

    /** @param array<mixed> $item */
    public static function url(array $item): string
    {
        $hasSelectedPath = array_key_exists('image_path', $item) || array_key_exists('path', $item);
        $path = trim((string) ($item['image_path'] ?? $item['path'] ?? ''));

        if (!$hasSelectedPath) {
            $id = (int) ($item['id'] ?? $item['content_id'] ?? 0);
            $path = $id > 0 ? (string) Connection::value('SELECT path FROM social_post_images WHERE content_id = ? LIMIT 1', [$id]) : '';
        }

        return self::files()->url($path);
    }
}
