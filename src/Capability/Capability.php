<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Capability;

/**
 * What an exporter can do. Planning compares these with the request and the destination, so a
 * combination is refused before any data is read.
 */
enum Capability
{
    case Streaming;
    case SeekableTargetRequired;
    case Templates;
    case Assets;
    case Pagination;
    case RemoteEngine;
}
