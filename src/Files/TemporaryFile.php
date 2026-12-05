<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Files;

/**
 * Names the temporary file a format builds before it is published. The name is random rather than
 * taken from a system call that can fail, so the package has no failure path it could never test.
 */
final class TemporaryFile
{
    private const NAME_BYTES = 16;

    public static function path(string $prefix): string
    {
        return sys_get_temp_dir() . '/' . $prefix . bin2hex(random_bytes(self::NAME_BYTES)) . '.tmp';
    }
}
