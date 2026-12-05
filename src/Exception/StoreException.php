<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exception;

/**
 * A destination could not be opened, written, measured or published. A store failure never leaves a
 * published artifact behind.
 */
final class StoreException extends ReporterRuntimeException
{
}
