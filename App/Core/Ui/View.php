<?php
declare(strict_types=1);

namespace TinyCat\Core\Ui;

use RuntimeException;
use Throwable;
use TinyCat\Core\Modules\Resources;
use TinyCat\Support\Paths;
use TinyCat\Support\Values;

final class View
{
    /**
     * @param array<mixed> $data
     */
    public static function render(string $template, array $data = [], ?string $directory = null): string
    {
        $file = self::templateFile($template, $directory ?? Paths::publicPath());

        if ($file === null) {
            throw new RuntimeException('Template was not found: ' . $template);
        }

        ob_start();

        try {
            extract($data, EXTR_SKIP);
            $result = require $file;
            $output = (string) ob_get_clean();
        } catch (Throwable $exception) {
            ob_end_clean();
            throw $exception;
        }

        if ($result !== 1 && $result !== null) {
            $output .= Values::string($result);
        }

        return $output;
    }

    /**
     * @param array<mixed> $data
     */
    public static function part(string $template, array $data = []): string
    {
        $parts = explode('/', $template, 2);
        if (count($parts) !== 2 || preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/D', $parts[0]) !== 1) {
            throw new RuntimeException('Partial must name its module: ' . $template);
        }
        return trim(self::render($parts[1], $data, Resources::templateDirectory($parts[0]) . '/parts'));
    }

    private static function templateFile(string $template, string $directory): ?string
    {
        $public = realpath($directory);

        if ($public === false || !is_dir($public)) {
            return null;
        }

        $template = trim(str_replace('\\', '/', $template), '/');

        if ($template === '' || str_contains($template, "\0")) {
            return null;
        }

        $segments = explode('/', $template);

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || str_starts_with($segment, '.')) {
                return null;
            }
        }

        $relative = implode(DIRECTORY_SEPARATOR, $segments);

        if (!str_ends_with($relative, '.php')) {
            $relative .= '.php';
        }

        $file = realpath($public . DIRECTORY_SEPARATOR . $relative);
        $publicPrefix = strtolower(rtrim($public, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR);

        if (
            $file === false
            || !is_file($file)
            || pathinfo($file, PATHINFO_EXTENSION) !== 'php'
            || !str_starts_with(strtolower($file), $publicPrefix)
        ) {
            return null;
        }

        return $file;
    }
}
