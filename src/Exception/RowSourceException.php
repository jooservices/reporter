<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exception;

/**
 * A row source could not be opened or failed while it was being read. The export stops, the source
 * is closed and nothing is published.
 */
final class RowSourceException extends ReporterRuntimeException
{
}
