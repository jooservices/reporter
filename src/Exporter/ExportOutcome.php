<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter;

use JOOservices\Reporter\Diagnostics\RowCounts;
use JOOservices\Reporter\Files\FileResult;

/**
 * What an exporter produced: the artifact and the rows it really moved.
 */
final readonly class ExportOutcome
{
    public function __construct(
        public FileResult $file,
        public RowCounts $rows,
        public int $sanitizedCells = 0,
    ) {
    }
}
