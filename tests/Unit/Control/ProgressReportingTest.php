<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Control;

use DateTimeZone;
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Control\Limits;
use JOOservices\Reporter\Control\NeverCancelled;
use JOOservices\Reporter\Exception\RowSourceException;
use JOOservices\Reporter\Exporter\ExporterRegistry;
use JOOservices\Reporter\Exporter\Format\Csv\CsvExporter;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Planner;
use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ColumnType;
use JOOservices\Reporter\Report\ReportDefinition;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Report\ReportRegistry;
use JOOservices\Reporter\Report\RowSourceFactory;
use JOOservices\Reporter\ReportService;
use JOOservices\Reporter\Target\StreamTarget;
use JOOservices\Reporter\Tests\Support\CountingRowSourceFactory;
use JOOservices\Reporter\Tests\Support\FailingRowSourceFactory;
use JOOservices\Reporter\Tests\Support\RecordingObserver;
use PHPUnit\Framework\TestCase;

/**
 * What an observer is told while an export runs. The counts must be exact, because a progress number
 * a caller cannot trust is worse than none.
 */
final class ProgressReportingTest extends TestCase
{
    public function testReportsProgressOnItsCheckIntervalWithExactCounts(): void
    {
        $observer = new RecordingObserver();
        $stream = fopen('php://memory', 'w+b');
        self::assertIsResource($stream);

        $result = $this->service(new CountingRowSourceFactory(250), $observer)->export(
            new ExportRequest('progress', ReportInput::ofRows([]), Format::CSV),
            new StreamTarget($stream),
            new ExportControl(new Limits(), new NeverCancelled(), 100),
        );

        self::assertCount(2, $observer->progress, '250 rows checked every 100 reports twice');
        self::assertSame(100, $observer->progress[0]['rows']);
        self::assertSame(200, $observer->progress[1]['rows']);
        self::assertGreaterThan(0, $observer->progress[0]['bytes']);
        self::assertLessThan($observer->progress[1]['bytes'], $observer->progress[0]['bytes']);
        self::assertSame(250, $result->rows->written, 'the final count is the artifact, not the last report');
        self::assertSame(
            ['started:progress', 'finished:progress'],
            array_values(array_filter(
                $observer->events,
                static fn (string $event): bool => !str_starts_with($event, 'progress'),
            )),
        );

        rewind($stream);
        $lines = explode("\r\n", rtrim((string) stream_get_contents($stream), "\r\n"));
        fclose($stream);

        self::assertCount(251, $lines, 'the header and every row reached the stream');
    }

    public function testRecordsOneFailureAndNoCompletionWhenTheSourceDiesMidStream(): void
    {
        $observer = new RecordingObserver();
        $stream = fopen('php://memory', 'w+b');
        self::assertIsResource($stream);

        try {
            $this->service(new FailingRowSourceFactory(120), $observer)->export(
                new ExportRequest('progress', ReportInput::ofRows([]), Format::CSV),
                new StreamTarget($stream),
                new ExportControl(new Limits(), new NeverCancelled(), 50),
            );
            self::fail('a source that dies mid-stream must not finish the export');
        } catch (RowSourceException $failure) {
            self::assertSame(
                ['started:progress', 'failed:progress'],
                array_values(array_filter(
                    $observer->events,
                    static fn (string $event): bool => !str_starts_with($event, 'progress'),
                )),
                'exactly one failure and no completion',
            );
            self::assertSame($failure, $observer->failure);
            self::assertNull($observer->result);
            self::assertCount(2, $observer->progress, 'progress stops where the rows stopped');
            self::assertSame(100, $observer->progress[1]['rows']);
        } finally {
            fclose($stream);
        }
    }

    private function service(RowSourceFactory $sources, RecordingObserver $observer): ReportService
    {
        $definition = new class ($sources) implements ReportDefinition {
            public function __construct(private readonly RowSourceFactory $sources)
            {
            }

            public function id(): string
            {
                return 'progress';
            }

            public function plan(ReportInput $input): ReportPlan
            {
                return new ReportPlan(
                    $this->id(),
                    [
                        new Column('department', 'Khoa'),
                        new Column('note', 'Ghi chú'),
                        new Column('people', 'Số người', ColumnType::Integer),
                    ],
                    $this->sources,
                    new DateTimeZone('UTC'),
                );
            }
        };

        $formatters = new FormatterRegistry();

        return new ReportService(
            new Planner(
                new ReportRegistry([$definition]),
                new ExporterRegistry([new CsvExporter()]),
                $formatters,
                new DateTimeZone('UTC'),
            ),
            $formatters,
            $observer,
        );
    }
}
