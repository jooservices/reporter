<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Diagnostics;

use JOOservices\Reporter\Exception\ReporterException;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\ExportResult;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

/**
 * Writes the life of an export to any PSR-3 logger: started, progress on the export's own check
 * interval, finished, failed.
 *
 * Nothing it logs comes from a row. The counts, the durations, the engine and a failure's already
 * redacted context are safe to send anywhere a log goes, which is the point of having this in the
 * package instead of in every consumer.
 */
final readonly class LoggerObserver implements ExportObserver
{
    /**
     * @param string $level    the level everything but a failure is logged at
     * @param string $failures the level a failed export is logged at
     */
    public function __construct(
        private LoggerInterface $logger,
        private string $level = LogLevel::INFO,
        private string $failures = LogLevel::ERROR,
    ) {
    }

    public function exportStarted(ExportRequest $request): void
    {
        $this->logger->log($this->level, 'Report export started.', [
            'report' => $request->reportId,
            'format' => $request->formatId,
            'template' => $request->templateId,
            'engine' => $request->engineId,
        ]);
    }

    public function exportProgress(string $reportId, int $rowsRead, int $bytesWritten): void
    {
        $this->logger->log($this->level, 'Report export progress.', [
            'report' => $reportId,
            'rows' => $rowsRead,
            'bytes' => $bytesWritten,
        ]);
    }

    public function exportFinished(ExportResult $result): void
    {
        $this->logger->log($this->level, 'Report export finished.', [
            'report' => $result->reportId,
            'uri' => $result->file->uri,
            'bytes' => $result->file->bytes,
            'contentType' => $result->file->contentType,
            'rows' => $result->rows->written,
            'format' => $result->diagnostics->formatId,
            'engine' => $result->diagnostics->engineId,
            'engineIsRemote' => $result->diagnostics->engineIsRemote,
            'sanitizedCells' => $result->diagnostics->sanitizedCells,
            'seconds' => round($result->diagnostics->totalSeconds(), 4),
        ]);
    }

    public function exportFailed(ExportRequest $request, ReporterException $failure): void
    {
        $this->logger->log($this->failures, 'Report export failed.', [
            'report' => $request->reportId,
            'format' => $request->formatId,
            'failure' => $failure::class,
            'reason' => $failure->getMessage(),
        ] + $failure->context());
    }
}
