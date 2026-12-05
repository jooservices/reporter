<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use Psr\Http\Client\ClientExceptionInterface;
use RuntimeException;

/**
 * What a PSR-18 client throws when the service is not there.
 */
final class UnreachableRenderer extends RuntimeException implements ClientExceptionInterface
{
}
