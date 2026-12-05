<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Diagnostics;

use JOOservices\Reporter\Exception\ReporterException;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\ExportResult;

/**
 * Watches an export without changing it. An observer may measure and log, and must not alter output.
 */
interface ExportObserver
{
    public function exportStarted(ExportRequest $request): void;

    /**
     * Called while the rows are moving, on the export's own check interval. It must not change the
     * export and must not assume it will be called a fixed number of times.
     */
    public function exportProgress(string $reportId, int $rowsRead, int $bytesWritten): void;

    public function exportFinished(ExportResult $result): void;

    public function exportFailed(ExportRequest $request, ReporterException $failure): void;
}
