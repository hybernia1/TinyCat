<?php
declare(strict_types=1);

namespace TinyCat\Core\Exports;

use TinyCat\Support\{FileSweep, Storage};

/** Only recognized private preparations and expiry-named outputs are disposable. */
final class Temporary
{
    public static function directory(): string
    {
        return Storage::path('exports');
    }

    /** @return array{changed: int, has_more: bool, inspected: int} */
    public static function cleanup(int $limit): array
    {
        return FileSweep::run(self::directory(), $limit, static function (array $files): array {
            $changed = 0;
            foreach ($files as $file) {
                $name = $file->getFilename();
                $path = $file->getPathname();
                clearstatcache(true, $path);
                $modified = @filemtime($path);
                $expired = preg_match('/^([0-9]{10})-[a-f0-9]{32}\.bin$/D', $name, $match) === 1 && (int) $match[1] <= time();
                $abandoned = preg_match('/^\.tinycat-write-[A-Za-z0-9]+(?:\.sheet)?$/D', $name) === 1 && $modified !== false && $modified < time() - 172800;
                if (($expired || $abandoned) && !is_link($path) && FileSweep::remove($path)) {
                    $changed++;
                }
            }
            return ['changed' => $changed, 'has_more' => false];
        }, 'exports', false);
    }
}
