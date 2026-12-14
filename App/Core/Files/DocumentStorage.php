<?php
declare(strict_types=1);

namespace TinyCat\Core\Files;

/** Opaque, private document bytes. MIME admission is not parsing or malware detection. */
final readonly class DocumentStorage
{
    /** @param list<string> $allowedMimes */
    public function __construct(public FileStorage $files, public int $maxBytes, public array $allowedMimes)
    {
        if (!str_starts_with($files->directory, 'storage/') || $files->baseUrl !== '' || $files->extension !== 'bin'
            || $maxBytes < 1 || $allowedMimes === []) {
            throw new \InvalidArgumentException('Documents require private binary storage and explicit limits.');
        }
    }

    /** @param array<mixed> $file
     * @return array{path: string, bytes: int, mime: string} */
    public function upload(array $file): array
    {
        if (in_array($file['error'] ?? UPLOAD_ERR_NO_FILE, [UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION], true)) {
            throw new \RuntimeException('The server could not receive the uploaded document.');
        }
        $temporary = (string) ($file['tmp_name'] ?? '');
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($temporary)) {
            throw new InvalidFile('Invalid document upload.');
        }
        return $this->storeFile($temporary, (int) ($file['size'] ?? 0));
    }

    /** Trusted local input; HTTP callers must use upload(), never client-provided paths.
     * @return array{path: string, bytes: int, mime: string} */
    public function storeFile(string $source, int $reportedBytes): array
    {
        clearstatcache(true, $source);
        $bytes = @filesize($source);
        if ($bytes === false) {
            throw new \RuntimeException('Could not read document size.');
        }
        if ($bytes < 1 || $bytes !== $reportedBytes || $bytes > $this->maxBytes) {
            throw new InvalidFile('Invalid document size.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($source);
        if ($mime === false) {
            throw new \RuntimeException('Could not inspect document type.');
        }
        if (!in_array($mime, $this->allowedMimes, true)) {
            throw new InvalidFile('Document type is not allowed.');
        }
        $path = $this->files->publish(static function (string $target) use ($source, $bytes): void {
            $input = @fopen($source, 'rb');
            if ($input === false) {
                throw new \RuntimeException('Could not open document.');
            }
            $temporary = @tempnam(dirname($target), '.tinycat-write-');
            try {
                if ($temporary === false) {
                    throw new \RuntimeException('Could not prepare document.');
                }
                $output = @fopen($temporary, 'wb');
                if ($output === false) {
                    throw new \RuntimeException('Could not write document.');
                }
                try {
                    $copied = stream_copy_to_stream($input, $output, $bytes + 1);
                } finally {
                    fclose($output);
                }
                if ($copied !== $bytes || !@chmod($temporary, 0600) || !@rename($temporary, $target)) {
                    throw new \RuntimeException('Could not publish complete document.');
                }
            } finally {
                fclose($input);
                if (is_string($temporary) && is_file($temporary)) {
                    @unlink($temporary);
                }
            }
        });
        return ['path' => $path, 'bytes' => $bytes, 'mime' => $mime];
    }
}
