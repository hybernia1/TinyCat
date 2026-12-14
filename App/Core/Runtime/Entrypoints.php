<?php
declare(strict_types=1);

namespace TinyCat\Core\Runtime;

use TinyCat\Core\Modules\Loader;
use TinyCat\Core\Updates\Manager;
use TinyCat\Support\Paths;

final class Entrypoints
{
    public static function run(string $name): void
    {
        if (preg_match('/^[a-z][a-z0-9-]*\.php$/D', $name) !== 1) {
            throw new \InvalidArgumentException('Invalid entrypoint.');
        }
        if (Manager::installationPending()) {
            throw new \RuntimeException('Installation recovery is required.');
        }
        $catalog = Loader::load(Paths::basePath())->catalog;
        $matches = [];
        foreach ($catalog->resources('entrypoints') as $directory) {
            if (is_file($directory . '/' . $name)) {
                $matches[] = $directory . '/' . $name;
            }
        }
        if (count($matches) !== 1) {
            throw new \RuntimeException('Entrypoint requires exactly one active owner.');
        }
        require $matches[0];
    }
}
