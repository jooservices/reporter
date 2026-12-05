<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Diagnostics;

use JOOservices\Reporter\Exception\ReporterException;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\ExportResult;

/**
 * The default observer: it records nothing, so diagnostics cost nothing when nobody asked for them.
 */
final class NullObserver implements ExportObserver
{
    public function exportStarted(ExportRequest $request): void
    {
    }

    public function exportProgress(string $reportId, int $rowsRead, int $bytesWritten): void
    {
    }

    public function exportFinished(ExportResult $result): void
    {
    }

    public function exportFailed(ExportRequest $request, ReporterException $failure): void
    {
    }
}
