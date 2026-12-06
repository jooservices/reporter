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
        $stream = $this->openForWriting($staged, $key);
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
        $checksum = $this->checksum($staged, $key);
        $this->rename($staged, $key);

        return new FileResult($key, $bytes, $contentType, $checksum);
    }

    /**
     * Opens the staged file, reporting a destination that cannot be written as a typed store
     * failure instead of a PHP warning.
     *
     * @return resource
     */
    private function openForWriting(string $staged, string $key)
    {
        set_error_handler(static function (int $severity, string $message) use ($key): bool {
            throw new StoreException('The destination could not be opened for writing.', [
                'key' => $key,
                'reason' => $message,
                'severity' => $severity,
            ]);
        });

        try {
            $opened = fopen($staged, 'wb');
        } finally {
            restore_error_handler();
        }

        return is_resource($opened) ? $opened : throw new StoreException('Unwritable.', ['key' => $key]);
    }

    /**
     * Hashes the staged artifact, reporting an unreadable file as a typed store failure instead of a
     * PHP warning.
     */
    private function checksum(string $staged, string $key): string
    {
        set_error_handler(static function (int $severity, string $message) use ($key): bool {
            throw new StoreException('The artifact could not be read.', [
                'key' => $key,
                'reason' => $message,
                'severity' => $severity,
            ]);
        });

        try {
            $hash = hash_file('sha256', $staged);
        } finally {
            restore_error_handler();
        }

        return is_string($hash) ? $hash : throw new StoreException('Unreadable artifact.', ['key' => $key]);
    }

    /**
     * Renames the staged file into place. A filesystem warning becomes the typed store failure
     * itself, so a destination that cannot be written is reported to the caller instead of being
     * printed into its log.
     */
    private function rename(string $staged, string $key): void
    {
        set_error_handler(static function (int $severity, string $message) use ($key, $staged): bool {
            throw new StoreException('The artifact could not be published.', [
                'key' => $key,
                'staged' => $staged,
                'reason' => $message,
                'severity' => $severity,
            ]);
        });

        try {
            rename($staged, $key);
        } finally {
            restore_error_handler();
        }
    }
}
