<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exception;

/**
 * An export reached a row, byte or time limit the caller set. What was staged is discarded, so no
 * partial artifact is published.
 */
final class LimitExceededException extends ReporterRuntimeException
{
}
