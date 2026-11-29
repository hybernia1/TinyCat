<?php
declare(strict_types=1);
namespace TinyCat\Social\Posts;

use TinyCat\Core\Files\{FileStorage, ImagePolicy, RasterStorage};
use TinyCat\Core\Modules\FilePurpose;
use TinyCat\Core\Runtime\Startup;

/** Social owns its attachment purpose, policy and existing physical identities. */
final class ImageStorage
{
    public static function files(): FileStorage { return new FileStorage('uploads/status-images', '/uploads/status-images', 'raster-images:uploads/status-images', 'webp'); }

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

    private static function current(): RasterStorage
    {
        $storage = FilePurpose::current('social.post-images');
        return $storage instanceof RasterStorage ? $storage : throw new \LogicException('Post images require raster storage.');
    }

    /** @param array<mixed> $file
     * @return array<mixed> */
    public static function upload(array $file): array { return self::current()->upload($file); }
    /** @return array<mixed> */
    public static function fromRemote(string $url): array { return self::current()->fromRemote($url); }
    public static function url(string $path): string { return self::files()->url($path); }
    public static function delete(string $path): void { self::files()->delete($path); }
    /** @return array{changed: int, has_more: bool} */
    public static function cleanupOrphans(int $limit, string $relativeDirectory = ''): array { return self::files()->cleanupOrphans($limit, $relativeDirectory); }
}
