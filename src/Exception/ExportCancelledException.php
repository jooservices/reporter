<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exception;

/**
 * The caller cancelled a running export. What was staged is discarded, so no partial artifact is
 * published.
 */
final class ExportCancelledException extends ReporterRuntimeException
{
}
