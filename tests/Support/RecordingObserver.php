<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use JOOservices\Reporter\Diagnostics\ExportObserver;
use JOOservices\Reporter\Exception\ReporterException;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\ExportResult;

/**
 * Records the lifecycle an export reported, so a test can assert both the success and the failure
 * path without reading a log.
 */
final class RecordingObserver implements ExportObserver
{
    /** @var list<string> */
    public array $events = [];

    public ?ExportResult $result = null;

    public ?ReporterException $failure = null;

    public function exportStarted(ExportRequest $request): void
    {
        $this->events[] = 'started:' . $request->reportId;
    }

    /** @var list<array{rows: int, bytes: int}> */
    public array $progress = [];

    public function exportProgress(string $reportId, int $rowsRead, int $bytesWritten): void
    {
        $this->progress[] = ['rows' => $rowsRead, 'bytes' => $bytesWritten];
    }

    public function exportFinished(ExportResult $result): void
    {
        $this->events[] = 'finished:' . $result->reportId;
        $this->result = $result;
    }

    public function exportFailed(ExportRequest $request, ReporterException $failure): void
    {
        $this->events[] = 'failed:' . $request->reportId;
        $this->failure = $failure;
    }
}
