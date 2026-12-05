<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exception;

use Throwable;

/**
 * Every failure Reporter raises implements this interface so a caller can catch the package's own
 * failures without catching unrelated runtime errors.
 */
interface ReporterException extends Throwable
{
    /**
     * Redacted facts about the failure: scalars are kept, secrets are masked and structures are
     * reduced to their type, so diagnostics never carry report data or credentials.
     *
     * @return array<string, scalar|null>
     */
    public function context(): array;
}
