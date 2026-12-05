<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exception;

/**
 * Reduces a failure context to values that are safe to log.
 */
final class Context
{
    private const SECRET_PATTERN = '/pass|secret|token|credential|authorization|api[-_]?key/i';

    /**
     * @param array<string, mixed> $context
     *
     * @return array<string, scalar|null>
     */
    public static function redact(array $context): array
    {
        $safe = [];

        foreach ($context as $key => $value) {
            $safe[$key] = self::redactValue($key, $value);
        }

        return $safe;
    }

    private static function redactValue(string $key, mixed $value): string|int|float|bool|null
    {
        if (preg_match(self::SECRET_PATTERN, $key) === 1) {
            return '[redacted]';
        }

        if ($value === null) {
            return null;
        }

        if (is_scalar($value)) {
            return $value;
        }

        return '[' . get_debug_type($value) . ']';
    }
}
