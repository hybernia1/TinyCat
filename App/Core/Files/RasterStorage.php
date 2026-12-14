<?php
declare(strict_types=1);

namespace TinyCat\Core\Files;

use GdImage;
use RuntimeException;
use TinyCat\Http\Client;
use TinyCat\Support\Paths;

if (!defined('TINYCAT')) {
    http_response_code(403);
    exit('Forbidden');
}

final class RasterStorage
{
    public function __construct(public readonly FileStorage $files, public readonly ImagePolicy $policy)
    {
        if ($files->extension !== 'webp') {
            throw new \InvalidArgumentException('Raster output requires WebP storage.');
        }
    }

    /**
     * @return array<mixed>
     * @param array<mixed> $file
     */
    public function upload(array $file): array
    {
        if (!$this->policy->enabled) {
            throw new RuntimeException('Image uploads are disabled.');
        }
        Images::requireWebp();

        if (in_array($file['error'] ?? UPLOAD_ERR_NO_FILE, [UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION], true)) {
            throw new RuntimeException('The server could not receive the uploaded image.');
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new InvalidFile('Uploaded image is not valid.');
        }

        $tmpName = (string) ($file['tmp_name'] ?? '');
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            throw new InvalidFile('Uploaded image is too large or not valid.');
        }
        return $this->storeFile($tmpName, (int) ($file['size'] ?? 0));
    }

    /** Remote attachments use the same raster validation and conversion as uploads.
     * @return array<mixed> */
    public function fromRemote(string $url): array
    {
        if (!$this->policy->enabled) {
            throw new RuntimeException('Image uploads are disabled.');
        }
        $temporary = tempnam(sys_get_temp_dir(), 'tinycat-image-');
        if ($temporary === false) {
            throw new RuntimeException('Could not create image file.');
        }
        try {
            Client::download($url, $temporary, $this->policy->maxSourceBytes, [
                'accept' => implode(',', $this->policy->allowedMimes),
                'policy' => fn (string $candidate): bool => ($this->policy->allowedRemote)($candidate),
            ]);
            clearstatcache(true, $temporary);
            $size = filesize($temporary);
            if ($size === false) {
                throw new RuntimeException('Could not read image file size.');
            }
            Images::requireWebp();
            return $this->storeFile($temporary, $size);
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    /** @return array<mixed> */
    private function storeFile(string $tmpName, int $size): array
    {
        $maxSize = $this->policy->maxBytes;
        $source = Images::image_read(
            $tmpName,
            $size,
            $this->policy->allowedMimes,
            $this->policy->maxSourceBytes,
            $this->policy->maxSourceDimension,
            $this->policy->maxSourcePixels
        );

        if (is_string($source)) {
            throw new InvalidFile(match ($source) {
                'decode' => 'Uploaded image could not be read.',
                'size' => 'Uploaded image is too large or has an invalid size.',
                'not_image', 'mime' => 'Image type is not allowed.',
                default => 'Image dimensions are too large.',
            });
        }

        try {
            $canvas = $this->resize($source);
        } finally {
            imagedestroy($source);
        }

        try {
            $relativePath = $this->files->publish(fn (string $target) => Images::image_write_webp($canvas, $target, $this->policy->qualities, $maxSize));
        } finally {
            imagedestroy($canvas);
        }
        $target = Paths::basePath($this->files->directory . '/' . $relativePath);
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
        return Images::image_resample($source, $width, $height);
    }
}
