<?php
declare(strict_types=1);

namespace TinyCat\Core\Files;

use GdImage;
use RuntimeException;

if (!defined('TINYCAT')) {
    http_response_code(403);
    exit('Forbidden');
}

final class RasterStorage
{
    public function __construct(public readonly FileStorage $files, public readonly ImagePolicy $policy)
    {
        if ($files->extension !== 'webp') { throw new \InvalidArgumentException('Raster output requires WebP storage.'); }
    }

    /**
     * @return array<mixed>
     * @param array<mixed> $file
     */
    public function upload(array $file): array
    {
        if (!$this->policy->enabled) { throw new RuntimeException('Image uploads are disabled.'); }
        if (!extension_loaded('gd') || !function_exists('imagewebp')) {
            throw new RuntimeException('WebP image conversion is not available.');
        }

        if (in_array($file['error'] ?? UPLOAD_ERR_NO_FILE, [UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION], true)) {
            throw new RuntimeException('The server could not receive the uploaded image.');
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new InvalidImage('Uploaded image is not valid.');
        }

        $tmpName = (string) ($file['tmp_name'] ?? '');
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            throw new InvalidImage('Uploaded image is too large or not valid.');
        }
        return $this->storeFile($tmpName, (int) ($file['size'] ?? 0));
    }

    /** Remote attachments use the same raster validation and conversion as uploads.
     * @return array<mixed> */
    public function fromRemote(string $url): array
    {
        if (!$this->policy->enabled) { throw new RuntimeException('Image uploads are disabled.'); }
        $temporary = tempnam(sys_get_temp_dir(), 'tinycat-image-');
        if ($temporary === false) { throw new RuntimeException('Could not create image file.'); }
        try {
            \TinyCat\Http\Client::download($url, $temporary, $this->policy->maxSourceBytes, [
                'accept' => implode(',', $this->policy->allowedMimes),
                'policy' => fn (string $candidate): bool => ($this->policy->allowedRemote)($candidate),
            ]);
            clearstatcache(true, $temporary);
            $size = filesize($temporary);
            if ($size === false) { throw new RuntimeException('Could not read image file size.'); }
            return $this->storeFile($temporary, $size);
        } finally { if (is_file($temporary)) { unlink($temporary); } }
    }

    /** @return array<mixed> */
    private function storeFile(string $tmpName, int $size): array
    {
        if (!extension_loaded('gd') || !function_exists('imagewebp')) {
            throw new RuntimeException('WebP image conversion is not available.');
        }
        $maxSize = $this->policy->maxBytes;
        clearstatcache(true, $tmpName);
        $actualSize = @filesize($tmpName);
        $info = @getimagesize($tmpName);
        $sourceError = \TinyCat\Core\Files\Images::image_source_error(
            $info,
            $size,
            is_int($actualSize) ? $actualSize : 0,
            $this->policy->allowedMimes,
            $this->policy->maxSourceBytes,
            $this->policy->maxSourceDimension,
            $this->policy->maxSourcePixels
        );

        if ($sourceError !== '') {
            throw new InvalidImage(match ($sourceError) {
                'size' => 'Uploaded image is too large or has an invalid size.',
                'not_image', 'mime' => 'Image type is not allowed.',
                default => 'Image dimensions are too large.',
            });
        }

        if (!is_array($info)) {
            throw new InvalidImage('Image type is not allowed.');
        }

        $mime = strtolower((string) $info['mime']);
        $source = \TinyCat\Core\Files\Images::image_open($tmpName, $mime);

        if (!$source instanceof GdImage) {
            throw new InvalidImage('Uploaded image could not be read.');
        }

        try { $canvas = $this->resize($source); }
        finally { imagedestroy($source); }

        try {
            $relativePath = $this->files->publish(fn (string $target) => Images::image_write_webp($canvas, $target, $this->policy->qualities, $maxSize));
        } finally { imagedestroy($canvas); }
        $target = \TinyCat\Support\Paths::basePath($this->files->directory . '/' . $relativePath);
        $dimensions = @getimagesize($target) ?: [0, 0];

        return [
            'path' => $relativePath,
            'url' => $this->files->url($relativePath),
            'width' => (int) $dimensions[0],
            'height' => (int) $dimensions[1],
            'bytes' => (int) filesize($target),
        ];
    }

    private function resize(GdImage $source): GdImage
    {
        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $scale = min(1, $this->policy->maxDimension / max($sourceWidth, $sourceHeight));
        $width = max(1, (int) round($sourceWidth * $scale));
        $height = max(1, (int) round($sourceHeight * $scale));
        return \TinyCat\Core\Files\Images::image_resample($source, $width, $height);
    }

}
