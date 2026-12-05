<?php

declare(strict_types=1);

namespace JOOservices\Reporter;

use JOOservices\Reporter\Diagnostics\ExportDiagnostics;
use JOOservices\Reporter\Diagnostics\RowCounts;
use JOOservices\Reporter\Files\FileResult;

/**
 * What one finished export returned to its caller.
 */
final readonly class ExportResult
{
    public function __construct(
        public string $reportId,
        public FileResult $file,
        public RowCounts $rows,
        public ExportDiagnostics $diagnostics,
    ) {
    }
}
