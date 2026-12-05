<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exception;

/**
 * Input data does not fit the report it is given to, or a value cannot be represented in its column.
 */
final class MappingException extends ReporterRuntimeException
{
}
