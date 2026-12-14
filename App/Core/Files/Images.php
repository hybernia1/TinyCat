<?php
declare(strict_types=1);

namespace TinyCat\Core\Files;

use GdImage;
use RuntimeException;

final class Images
{
    public static function requireWebp(): void
    {
        if (!extension_loaded('gd') || !function_exists('imagewebp')) {
            throw new RuntimeException('WebP image conversion is not available.');
        }
    }

    /**
     * @param list<string> $allowedMimes
     * @return GdImage|'size'|'not_image'|'mime'|'empty'|'dimensions'|'decode'
     */
    public static function image_read(string $path, int $reportedBytes, array $allowedMimes, int $maxBytes, int $maxDimension, int $maxPixels): GdImage|string
    {
        clearstatcache(true, $path);
        $actualBytes = @filesize($path);
        $info = @getimagesize($path);
        $error = self::image_source_error($info, $reportedBytes, $actualBytes !== false ? $actualBytes : 0, $allowedMimes, $maxBytes, $maxDimension, $maxPixels);
        if ($error !== '') {
            return $error;
        }

        $image = self::image_open($path, strtolower((string) ($info['mime'] ?? '')));
        return $image !== false ? $image : 'decode';
    }

    /** Decode only after checking source metadata and resource limits. */
    public static function image_open(string $path, string $mime): GdImage|false
    {
        $source = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/gif' => @imagecreatefromgif($path),
            'image/webp' => @imagecreatefromwebp($path),
            default => false,
        };
        return $source instanceof GdImage && $mime === 'image/jpeg' ? self::image_apply_orientation($source, $path) : $source;
    }

    public static function image_resample(GdImage $source, int $width, int $height, int $sourceX = 0, int $sourceY = 0, ?int $cropWidth = null, ?int $cropHeight = null): GdImage
    {
        if ($width < 1 || $height < 1) {
            throw new \InvalidArgumentException('Image dimensions must be positive.');
        }
        $canvas = imagecreatetruecolor($width, $height);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        if ($transparent === false || !imagefill($canvas, 0, 0, $transparent)
            || !imagecopyresampled($canvas, $source, 0, 0, $sourceX, $sourceY, $width, $height, $cropWidth ?? imagesx($source), $cropHeight ?? imagesy($source))) {
            imagedestroy($canvas);
            throw new RuntimeException('Could not resize image.');
        }
        return $canvas;
    }

    /** @param list<int> $qualities */
    public static function image_write_webp(GdImage $image, string $target, array $qualities = [86], int $maxBytes = 0, bool $keepExisting = false): void
    {
        if (!is_dir(dirname($target))) {
            throw new RuntimeException('Image directory does not exist.');
        }
        $temporary = @tempnam(dirname($target), '.image-');
        if ($temporary === false) {
            throw new RuntimeException('Could not create temporary image.');
        }
        try {
            $written = false;
            $fits = false;
            foreach ($qualities as $quality) {
                if (!@imagewebp($image, $temporary, $quality)) {
                    continue;
                }
                clearstatcache(true, $temporary);
                $bytes = filesize($temporary);
                $written = is_int($bytes) && $bytes > 0;
                $fits = $written && ($maxBytes < 1 || $bytes <= $maxBytes);
                if ($fits) {
                    break;
                }
            }
            if (!$written) {
                throw new RuntimeException('Could not write WebP image.');
            }
            if (!$fits) {
                throw new \LengthException('The image could not be compressed to the configured limit.');
            }
            if ($keepExisting && is_file($target)) {
                return;
            }
            if (!@rename($temporary, $target)) {
                if ($keepExisting && is_file($target)) {
                    return;
                }
                throw new RuntimeException('Could not publish WebP image.');
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    /**
     * @param array<mixed> $allowedMimes
     * @param array<mixed>|false $info
     * @return ''|'size'|'not_image'|'mime'|'empty'|'dimensions'
     */
    public static function image_source_error(
        array|false $info,
        int $reportedBytes,
        int $actualBytes,
        array $allowedMimes,
        int $maxBytes,
        int $maxDimension,
        int $maxPixels
    ): string {
        if ($reportedBytes < 1 || $actualBytes < 1 || $reportedBytes !== $actualBytes || $actualBytes > $maxBytes) {
            return 'size';
        }

        if (!is_array($info) || empty($info['mime'])) {
            return 'not_image';
        }

        if (!in_array(strtolower((string) $info['mime']), $allowedMimes, true)) {
            return 'mime';
        }

        $width = (int) ($info[0] ?? 0);
        $height = (int) ($info[1] ?? 0);

        if ($width < 1 || $height < 1) {
            return 'empty';
        }

        if (
            $width > $maxDimension
            || $height > $maxDimension
            || $height > intdiv($maxPixels, $width)
        ) {
            return 'dimensions';
        }

        return '';
    }

    public static function image_apply_orientation(GdImage $image, string $path): GdImage
    {
        if (!function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        $rotate = static function (GdImage $source, int $angle): GdImage {
            $rotated = imagerotate($source, $angle, 0);

            if (!$rotated instanceof GdImage) {
                return $source;
            }

            imagedestroy($source);
            return $rotated;
        };

        $flip = static function (GdImage $source, int $mode): GdImage {
            if (function_exists('imageflip')) {
                imageflip($source, $mode);
            }

            return $source;
        };

        return match ($orientation) {
            2 => $flip($image, IMG_FLIP_HORIZONTAL),
            3 => $rotate($image, 180),
            4 => $flip($image, IMG_FLIP_VERTICAL),
            5 => $flip($rotate($image, -90), IMG_FLIP_HORIZONTAL),
            6 => $rotate($image, -90),
            7 => $flip($rotate($image, 90), IMG_FLIP_HORIZONTAL),
            8 => $rotate($image, 90),
            default => $image,
        };
    }
}
