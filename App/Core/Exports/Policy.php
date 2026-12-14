<?php
declare(strict_types=1);

namespace TinyCat\Core\Exports;

use TinyCat\Core\Files\FileStorage;

/** Resolved by the owner on use; no deployment data or paths come from the client. */
final readonly class Policy
{
    public function __construct(
        public Lifetime $lifetime = Lifetime::Download,
        public int $maxRows = 10000,
        public int $maxBytes = 20_971_520,
        public int $ttl = 3600,
        public ?FileStorage $storage = null,
        public string $csvDelimiter = ',',
        public bool $csvBom = true,
    ) {
        if ($maxRows < 1 || $maxRows > 1_048_575 || $maxBytes < 1 || $ttl < 1 || $ttl > 172800
            || !in_array($csvDelimiter, [',', ';', "\t"], true)) {
            throw new \InvalidArgumentException('Invalid export limits.');
        }
        if ($lifetime === Lifetime::Stored) {
            if ($storage === null || !str_starts_with($storage->directory, 'storage/') || $storage->baseUrl !== '' || $storage->extension !== 'bin') {
                throw new \InvalidArgumentException('Stored exports require private owner file storage.');
            }
        } elseif ($storage !== null) {
            throw new \InvalidArgumentException('Only stored exports accept owner storage.');
        }
    }
}
