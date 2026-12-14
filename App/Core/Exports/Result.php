<?php
declare(strict_types=1);

namespace TinyCat\Core\Exports;

use TinyCat\Core\Files\FileStorage;
use TinyCat\Http\HttpException;
use TinyCat\Http\Response;

/** A private output handle; persist only owner-relative identity, never expose physical paths in JSON. */
final readonly class Result
{
    public function __construct(
        public string $path, public string $filename, public Format $format,
        public Lifetime $lifetime, public int $bytes, public ?int $expiresAt,
        public ?string $storedPath = null, private ?FileStorage $storage = null,
    ) {
    }

    /** Safe metadata for an owner record/resource; contains no physical directory or URL.
     * @return array{identity: string, filename: string, format: string, lifetime: string, bytes: int, expires_at: int|null} */
    public function metadata(): array
    {
        return ['identity' => $this->storedPath ?? basename($this->path), 'filename' => $this->filename, 'format' => $this->format->value, 'lifetime' => $this->lifetime->value, 'bytes' => $this->bytes, 'expires_at' => $this->expiresAt];
    }

    /** Reopen trusted owner metadata only after checking the requesting actor and domain record. */
    public static function openStored(FileStorage $storage, string $identity, string $filename, Format $format): self
    {
        Plan::validateFilename($filename, $format);
        if (!str_starts_with($storage->directory, 'storage/') || $storage->baseUrl !== '' || $storage->extension !== 'bin') {
            throw new \InvalidArgumentException('Stored exports must remain private.');
        }
        $path = $storage->existingPath($identity);
        $bytes = filesize($path);
        if ($bytes === false) {
            throw new \RuntimeException('Could not inspect stored export.');
        }
        return new self($path, $filename, $format, Lifetime::Stored, $bytes, null, $identity, $storage);
    }

    /** The opaque temporary identity is not an authorization token. */
    public static function openTemporary(string $identity, string $filename, Format $format): self
    {
        Plan::validateFilename($filename, $format);
        if (preg_match('/^([0-9]{10})-[a-f0-9]{32}\.bin$/D', $identity, $match) !== 1) {
            throw new \InvalidArgumentException('Invalid temporary export identity.');
        }
        $expires = (int) $match[1];
        if ($expires <= time()) {
            throw new HttpException('Export expired.', 410, 'export_expired');
        }
        $path = Temporary::directory() . '/' . $identity;
        if (is_link(Temporary::directory()) || is_link($path) || !is_file($path)) {
            throw new \RuntimeException('Temporary export is unavailable.');
        }
        $bytes = filesize($path);
        if ($bytes === false) {
            throw new \RuntimeException('Could not inspect temporary export.');
        }
        return new self($path, $filename, $format, Lifetime::Temporary, $bytes, $expires);
    }

    public function discard(): void
    {
        if ($this->storage !== null && $this->storedPath !== null) {
            $this->storage->delete($this->storedPath);
        } elseif (is_file($this->path) && !@unlink($this->path)) {
            throw new \RuntimeException('Could not remove export output.');
        }
    }

    /** The caller must authorize access again for every download request. */
    public function download(): never
    {
        if ($this->expiresAt !== null && $this->expiresAt <= time()) {
            throw new HttpException('Export expired.', 410, 'export_expired');
        }
        Response::downloadFile($this->path, $this->filename, $this->format->mime(), $this->lifetime === Lifetime::Download ? fn () => $this->discard() : null);
    }

    public function __destruct()
    {
        if ($this->lifetime === Lifetime::Download && is_file($this->path)) {
            @unlink($this->path);
        }
    }
}
