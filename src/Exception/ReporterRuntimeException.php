<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exception;

use RuntimeException;
use Throwable;

/**
 * Base class of the package's failures. It holds the redacted context of the failure.
 */
abstract class ReporterRuntimeException extends RuntimeException implements ReporterException
{
    /** @var array<string, scalar|null> */
    private array $context;

    /**
     * @param array<string, mixed> $context
     */
    public function __construct(string $message, array $context = [], ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);

        $this->context = Context::redact($context);
    }

    /**
     * @return array<string, scalar|null>
     */
    public function context(): array
    {
        return $this->context;
    }
}
