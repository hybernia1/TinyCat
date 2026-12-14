<?php
declare(strict_types=1);

namespace TinyCat\Core\Files;

/** Owner-supplied limits, encoding and remote admission. No settings are read here. */
final readonly class ImagePolicy
{
    /** @var \Closure(string): bool */
    public \Closure $allowedRemote;

    /** @param list<string> $allowedMimes
     * @param list<int> $qualities
     * @param callable(string): bool $allowedRemote */
    public function __construct(
        public bool $enabled,
        public int $maxSourceBytes,
        public int $maxSourceDimension,
        public int $maxSourcePixels,
        public array $allowedMimes,
        public int $maxDimension,
        public int $maxBytes,
        public array $qualities,
        callable $allowedRemote,
    ) {
        if (min($maxSourceBytes, $maxSourceDimension, $maxSourcePixels, $maxDimension, $maxBytes) < 1
            || $allowedMimes === [] || array_diff($allowedMimes, ['image/jpeg', 'image/png', 'image/gif', 'image/webp']) !== []
            || $qualities === [] || array_any($qualities, static fn (int $quality): bool => $quality < 0 || $quality > 100)) {
            throw new \InvalidArgumentException('Invalid image policy.');
        }
        $this->allowedRemote = \Closure::fromCallable($allowedRemote);
    }
}
