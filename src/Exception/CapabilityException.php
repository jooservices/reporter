<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exception;

/**
 * The requested combination of format, template, engine and destination is not supported, and the
 * export is refused before the row source is opened.
 */
final class CapabilityException extends ReporterRuntimeException
{
}
