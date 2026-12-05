<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Diagnostics;

use DateTimeImmutable;
use JOOservices\Reporter\Diagnostics\ExportDiagnostics;
use JOOservices\Reporter\Diagnostics\NullObserver;
use JOOservices\Reporter\Diagnostics\RowCounts;
use JOOservices\Reporter\Diagnostics\StageTimer;
use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\ExportResult;
use JOOservices\Reporter\Files\FileResult;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Report\ReportInput;
use PHPUnit\Framework\TestCase;

final class StageTimerTest extends TestCase
{
    public function testMeasuresEachStageItWasToldAbout(): void
    {
        $timer = new StageTimer();

        $timer->start('plan');
        $timer->stop('plan');
        $timer->start('export');
        $timer->stop('export');

        $durations = $timer->durations();

        self::assertSame(['plan', 'export'], array_keys($durations));
        self::assertGreaterThanOrEqual(0.0, $durations['plan']);
        self::assertGreaterThanOrEqual(0.0, $durations['export']);
    }

    public function testARunningStageIsNotReportedYet(): void
    {
        $timer = new StageTimer();
        $timer->start('plan');

        self::assertSame([], $timer->durations());
    }

    public function testAStageNeedsAName(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('A stage needs a name.');

        (new StageTimer())->start('');
    }

    public function testStoppingAStageThatNeverStartedIsAConfigurationFailure(): void
    {
        try {
            (new StageTimer())->stop('export');
            self::fail('a stage that never started cannot be measured');
        } catch (ConfigurationException $failure) {
            self::assertSame(['stage' => 'export'], $failure->context());
        }
    }

    public function testDiagnosticsSumTheirStages(): void
    {
        $diagnostics = new ExportDiagnostics(
            ['plan' => 0.25, 'export' => 1.5],
            1024,
            Format::CSV,
            null,
            false,
            new DateTimeImmutable('2026-12-06T09:00:00+07:00'),
            new DateTimeImmutable('2026-12-06T09:00:02+07:00'),
        );

        self::assertSame(1.75, $diagnostics->totalSeconds());
        self::assertSame(0, $diagnostics->sanitizedCells);
        self::assertFalse($diagnostics->engineIsRemote);
        self::assertNull($diagnostics->engineId);
        self::assertSame(1024, $diagnostics->peakMemoryBytes);
    }

    public function testTheDefaultObserverRecordsNothingAndChangesNothing(): void
    {
        $observer = new NullObserver();
        $request = new ExportRequest('invoice-totals', ReportInput::ofRows([]), Format::CSV);
        $result = new ExportResult(
            'invoice-totals',
            new FileResult(null, 0, 'text/csv'),
            new RowCounts(),
            new ExportDiagnostics([], 0, Format::CSV, null, false, new DateTimeImmutable(), new DateTimeImmutable()),
        );

        $observer->exportStarted($request);
        $observer->exportFinished($result);
        $observer->exportFailed($request, new ConfigurationException('ignored'));

        self::assertSame('invoice-totals', $result->reportId);
        self::assertSame(0, $result->rows->read);
    }
}
