<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Diagnostics;

use DateTimeImmutable;
use JOOservices\Reporter\Diagnostics\ExportDiagnostics;
use JOOservices\Reporter\Diagnostics\LoggerObserver;
use JOOservices\Reporter\Diagnostics\RowCounts;
use JOOservices\Reporter\Exception\CapabilityException;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\ExportResult;
use JOOservices\Reporter\Files\FileResult;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Tests\Support\RecordingLogger;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

/**
 * What a consumer's log receives. Everything here must be safe to send to a log aggregator: counts,
 * durations, ids and an already redacted failure context, and never a value from a row.
 */
final class LoggerObserverTest extends TestCase
{
    public function testLogsTheStartWithWhatWasAskedFor(): void
    {
        $logger = new RecordingLogger();

        (new LoggerObserver($logger))->exportStarted(
            new ExportRequest('encounters', ReportInput::ofRows([]), Format::PDF, 'outpatient', 'gotenberg'),
        );

        self::assertSame([[
            'level' => LogLevel::INFO,
            'message' => 'Report export started.',
            'context' => [
                'report' => 'encounters',
                'format' => 'pdf',
                'template' => 'outpatient',
                'engine' => 'gotenberg',
            ],
        ]], $logger->records);
    }

    public function testLogsProgressWithExactCounts(): void
    {
        $logger = new RecordingLogger();

        (new LoggerObserver($logger))->exportProgress('encounters', 500, 8_192);

        self::assertSame([[
            'level' => LogLevel::INFO,
            'message' => 'Report export progress.',
            'context' => ['report' => 'encounters', 'rows' => 500, 'bytes' => 8_192],
        ]], $logger->records);
    }

    public function testLogsWhatTheFinishedExportCost(): void
    {
        $logger = new RecordingLogger();

        (new LoggerObserver($logger))->exportFinished(new ExportResult(
            'encounters',
            new FileResult('/tmp/encounters.pdf', 57_000, 'application/pdf', 'abc123'),
            new RowCounts(read: 5, accepted: 5, written: 5),
            new ExportDiagnostics(
                ['plan' => 0.001, 'export' => 0.7123456],
                peakMemoryBytes: 8_388_608,
                formatId: 'pdf',
                engineId: 'gotenberg',
                engineIsRemote: true,
                startedAt: new DateTimeImmutable('2026-12-06T09:00:00+07:00'),
                finishedAt: new DateTimeImmutable('2026-12-06T09:00:01+07:00'),
                sanitizedCells: 2,
            ),
        ));

        self::assertCount(1, $logger->records);
        self::assertSame('Report export finished.', $logger->records[0]['message']);
        self::assertSame([
            'report' => 'encounters',
            'uri' => '/tmp/encounters.pdf',
            'bytes' => 57_000,
            'contentType' => 'application/pdf',
            'rows' => 5,
            'format' => 'pdf',
            'engine' => 'gotenberg',
            'engineIsRemote' => true,
            'sanitizedCells' => 2,
            'seconds' => 0.7133,
        ], $logger->records[0]['context']);
    }

    public function testLogsAFailureAtItsOwnLevelWithTheRedactedContext(): void
    {
        $logger = new RecordingLogger();
        $failure = new CapabilityException('This template needs another renderer.', [
            'template' => 'outpatient',
            'api_key' => 'super-secret-value',
        ]);

        (new LoggerObserver($logger, LogLevel::DEBUG, LogLevel::CRITICAL))->exportFailed(
            new ExportRequest('encounters', ReportInput::ofRows([]), Format::PDF),
            $failure,
        );

        self::assertSame([[
            'level' => LogLevel::CRITICAL,
            'message' => 'Report export failed.',
            'context' => [
                'report' => 'encounters',
                'format' => 'pdf',
                'failure' => CapabilityException::class,
                'reason' => 'This template needs another renderer.',
                'template' => 'outpatient',
                'api_key' => '[redacted]',
            ],
        ]], $logger->records);
        self::assertStringNotContainsString(
            'super-secret-value',
            json_encode($logger->records[0], JSON_THROW_ON_ERROR),
            'a context that reaches a log must already be redacted',
        );
    }

    public function testEverythingButAFailureUsesTheLevelItWasGiven(): void
    {
        $logger = new RecordingLogger();
        $observer = new LoggerObserver($logger, LogLevel::DEBUG, LogLevel::CRITICAL);

        $observer->exportStarted(new ExportRequest('encounters', ReportInput::ofRows([]), Format::CSV));
        $observer->exportProgress('encounters', 1, 0);

        self::assertSame(
            [LogLevel::DEBUG, LogLevel::DEBUG],
            array_column($logger->records, 'level'),
        );
    }
}
