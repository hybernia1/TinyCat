<?php
declare(strict_types=1);
namespace TinyCat\Core\Ui;

use GdImage;
use RuntimeException;
use Throwable;

/** Branding owns crop, names and favicon variants. */
final class BrandingUpload
{
    /**
     * @param array<mixed> $file
     * @return array<mixed>
     */
    public static function upload(array $file, string $name, string $variant): array
    {
        if (!extension_loaded('gd') || !function_exists('imagewebp')) {
            throw new RuntimeException('WebP image conversion is not available.');
        }

        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new \TinyCat\Core\Files\InvalidFile('Uploaded image is not valid.');
        }

        $tmpName = (string) ($file['tmp_name'] ?? '');

        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            throw new \TinyCat\Core\Files\InvalidFile('Uploaded image is not valid.');
        }

        clearstatcache(true, $tmpName);
        $actualSize = @filesize($tmpName);
        $info = @getimagesize($tmpName);
        $sourceError = \TinyCat\Core\Files\Images::image_source_error(
            $info,
            (int) ($file['size'] ?? 0),
            is_int($actualSize) ? $actualSize : 0,
            ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
            64 * 1024 * 1024,
            8192,
            16_777_216
        );

        if ($sourceError !== '') {
            throw new \TinyCat\Core\Files\InvalidFile(match ($sourceError) {
                'size' => 'Uploaded image is too large or has an invalid size.',
                'empty' => 'Uploaded image is empty.',
                'dimensions' => 'Uploaded image dimensions are too large.',
                default => 'Only JPEG, PNG, GIF, and WebP images can be uploaded.',
            });
        }

        if (!is_array($info)) {
            throw new \TinyCat\Core\Files\InvalidFile('Uploaded image is not valid.');
        }

        $mime = strtolower((string) $info['mime']);
        $source = \TinyCat\Core\Files\Images::image_open($tmpName, $mime);

        if (!$source instanceof GdImage) {
            throw new \TinyCat\Core\Files\InvalidFile('Only JPEG, PNG, GIF, and WebP images can be uploaded.');
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);


        if ($variant === 'favicon') {
            $targetWidth = 64;
            $targetHeight = 64;
            $cropSize = min($sourceWidth, $sourceHeight);
            $sourceX = (int) floor(($sourceWidth - $cropSize) / 2);
            $sourceY = (int) floor(($sourceHeight - $cropSize) / 2);
            $cropWidth = $cropSize;
            $cropHeight = $cropSize;
        } else {
            $maxWidth = 640;
            $scale = $sourceWidth > $maxWidth ? $maxWidth / $sourceWidth : 1.0;
            $targetWidth = max(1, (int) round($sourceWidth * $scale));
            $targetHeight = max(1, (int) round($sourceHeight * $scale));
            $sourceX = 0;
            $sourceY = 0;
            $cropWidth = $sourceWidth;
            $cropHeight = $sourceHeight;
        }

        $canvas = \TinyCat\Core\Files\Images::image_resample($source, $targetWidth, $targetHeight, $sourceX, $sourceY, $cropWidth, $cropHeight);

        $baseDirectory = \TinyCat\Support\Paths::basePath('uploads/site');
        $baseUrl = '/uploads/site';
        $subfolder = date('Y/m');
        $directory = $baseDirectory . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $subfolder);

        if (!\TinyCat\Support\Storage::ensureDirectory($directory)) {
            imagedestroy($source);
            imagedestroy($canvas);
            throw new RuntimeException('Could not create image directory.');
        }

        $base = \TinyCat\Core\Text\Text::slug($name);
        $base = $base !== '' ? $base : $variant;
        do {
            $token = bin2hex(random_bytes(16));
            $filename = $base . '-' . $token . '.webp';
            $target = $directory . DIRECTORY_SEPARATOR . $filename;
            $reservation = $directory . DIRECTORY_SEPARATOR . '.branding-' . $token;
            $reserved = @fopen($reservation, 'x');
        } while ($reserved === false && is_file($reservation));
        if ($reserved === false) { imagedestroy($source); imagedestroy($canvas); throw new RuntimeException('Could not reserve site image.'); }
        fclose($reserved);

        $ownedTarget = !file_exists($target);
        try {
            if (!$ownedTarget) { throw new RuntimeException('Site image identity already exists.'); }
            \TinyCat\Core\Files\Images::image_write_webp($canvas, $target);
            if ($variant === 'favicon') {
                \TinyCat\Core\Ui\Branding::writeVariants($source, $directory, pathinfo($filename, PATHINFO_FILENAME));
            }
        } catch (Throwable $exception) {
            if ($ownedTarget && is_file($target)) { @unlink($target); }
            throw $exception;
        } finally {
            @unlink($reservation);
            imagedestroy($source);
            imagedestroy($canvas);
        }

        return [
            'path' => trim($subfolder . '/' . $filename, '/'),
            'url' => $baseUrl . '/' . $subfolder . '/' . $filename,
            'size' => (int) filesize($target),
        ];
    }

}
