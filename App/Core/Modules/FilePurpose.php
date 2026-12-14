<?php
declare(strict_types=1);

namespace TinyCat\Core\Modules;

use TinyCat\Core\Files\{DocumentStorage, RasterStorage};

/** An active owner declares a purpose, resolving its operational policy only on use. */
final readonly class FilePurpose
{
    /** @var \Closure(): (RasterStorage|DocumentStorage) */
    public \Closure $resolve;

    /** @param callable(): (RasterStorage|DocumentStorage) $resolve */
    public function __construct(public string $id, callable $resolve, public int $order = 100)
    {
        $this->resolve = \Closure::fromCallable($resolve);
    }

    public static function current(string $id): RasterStorage|DocumentStorage
    {
        foreach (Resources::registries()->entries->filePurposes as $purpose) {
            if ($purpose->id === $id) {
                return ($purpose->resolve)();
            }
        }
        throw new \InvalidArgumentException('Unknown file purpose.');
    }
}
