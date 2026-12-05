<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exception;

/**
 * A renderer could not be reached, refused the document, or answered with something that is not the
 * artifact it promised. Nothing is published.
 */
final class RenderException extends ReporterRuntimeException
{
}
