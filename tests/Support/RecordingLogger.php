<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use Psr\Log\AbstractLogger;

/**
 * A PSR-3 logger that keeps what it was told, so a test can assert the exact record a consumer's
 * log would receive.
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{level: string, message: string, context: array<string, mixed>}> */
    public array $records = [];

    /**
     * @param array<string, mixed> $context
     */
    public function log(mixed $level, string|\Stringable $message, array $context = []): void
    {
        $this->records[] = [
            'level' => is_scalar($level) ? (string) $level : get_debug_type($level),
            'message' => (string) $message,
            'context' => $context,
        ];
    }
}
