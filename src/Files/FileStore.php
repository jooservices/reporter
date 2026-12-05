<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Files;

/**
 * Where artifacts are published. A sequential format writes into `openStream()`; a format that needs
 * seeking, a ZIP container or a whole rendered document stages a file and calls `publish()`.
 * A store never reads the report's rows.
 */
interface FileStore
{
    /**
     * @return resource
     */
    public function openStream(string $key);

    public function publish(string $key, string $stagedPath): FileResult;

    /**
     * Removes whatever an interrupted export left behind under this key.
     */
    public function discard(string $key): void;
}
