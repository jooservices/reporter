<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Files;

use JOOservices\Reporter\Exception\StoreException;

/**
 * Publishes artifacts on a local filesystem. Everything is written to a temporary file beside the
 * destination and moved into place only when the export finished, so a reader never sees a partial
 * artifact and a failed export publishes nothing.
 */
final class LocalFileStore implements FileStore
{
    /** @var array<string, string> */
    private array $stagedPaths = [];

    /**
     * @return resource
     */
    public function openStream(string $key)
    {
        $directory = dirname($key);

        if (!is_dir($directory)) {
            throw new StoreException('The destination directory does not exist.', [
                'key' => $key,
                'directory' => $directory,
            ]);
        }

        $staged = $key . '.' . bin2hex(random_bytes(8)) . '.part';
        $opened = fopen($staged, 'wb');
        $stream = is_resource($opened) ? $opened : throw new StoreException('Unwritable.', ['key' => $key]);
        $this->stagedPaths[$key] = $staged;

        return $stream;
    }

    public function commit(string $key, int $bytes, string $contentType): FileResult
    {
        if (!isset($this->stagedPaths[$key])) {
            throw new StoreException('Nothing was staged under this key.', ['key' => $key]);
        }

        $staged = $this->stagedPaths[$key];
        unset($this->stagedPaths[$key]);

        return $this->move($staged, $key, $bytes, $contentType);
    }

    public function publish(string $key, string $stagedPath): FileResult
    {
        if (!is_file($stagedPath)) {
            throw new StoreException('The staged artifact does not exist.', [
                'key' => $key,
                'staged' => $stagedPath,
            ]);
        }

        $bytes = filesize($stagedPath);
        $measured = is_int($bytes) ? $bytes : throw new StoreException('Unmeasurable artifact.', ['key' => $key]);

        return $this->move($stagedPath, $key, $measured, 'application/octet-stream');
    }

    public function discard(string $key): void
    {
        $staged = $this->stagedPaths[$key] ?? null;
        unset($this->stagedPaths[$key]);

        if ($staged === null) {
            return;
        }

        if (!is_file($staged)) {
            return;
        }

        unlink($staged);
    }

    private function move(string $staged, string $key, int $bytes, string $contentType): FileResult
    {
        $hash = hash_file('sha256', $staged);
        $checksum = is_string($hash) ? $hash : throw new StoreException('Unreadable artifact.', ['key' => $key]);

        if (!$this->rename($staged, $key)) {
            throw new StoreException('The artifact could not be published.', [
                'key' => $key,
                'staged' => $staged,
            ]);
        }

        return new FileResult($key, $bytes, $contentType, $checksum);
    }

    /**
     * Renames without letting a filesystem warning escape the package: a destination that cannot be
     * written is reported as a typed store failure, not as a PHP warning in the caller's log.
     */
    private function rename(string $staged, string $key): bool
    {
        set_error_handler(static fn (int $severity, string $message): bool => true);

        try {
            return rename($staged, $key);
        } finally {
            restore_error_handler();
        }
    }
}
