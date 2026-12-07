<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Exporter\Csv;

use JOOservices\Reporter\Capability\Capability;
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Exception\RowSourceException;
use JOOservices\Reporter\Exception\StoreException;
use JOOservices\Reporter\Exporter\Format\Csv\CsvExporter;
use JOOservices\Reporter\Exporter\Format\Csv\CsvOptions;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Target\StoreTarget;
use JOOservices\Reporter\Target\StreamTarget;
use JOOservices\Reporter\Tests\Support\FailingPublishStore;
use JOOservices\Reporter\Tests\Support\FailingRowSourceFactory;
use JOOservices\Reporter\Tests\Support\FormulaHeaderReport;
use JOOservices\Reporter\Tests\Support\InMemoryFileStore;
use JOOservices\Reporter\Tests\Support\RecordingRowSourceFactory;
use JOOservices\Reporter\Tests\Support\UnicodeReport;
use PHPUnit\Framework\TestCase;

final class CsvExporterTest extends TestCase
{
    public function testDeclaresItselfAsAStreamingCsvFormat(): void
    {
        $exporter = new CsvExporter();

        self::assertSame(Format::CSV, $exporter->formatId());
        self::assertSame([Capability::Streaming], $exporter->capabilities());
    }

    public function testEnclosesOnlyWhatRfc4180Requires(): void
    {
        $store = new InMemoryFileStore();

        $outcome = (new CsvExporter())->export(
            $this->plan([
                ['department' => 'Nội tổng hợp', 'note' => 'ổn', 'people' => 12],
                ['department' => 'Khoa, Nhi', 'note' => 'He said "no"', 'people' => 7],
                ['department' => "Hai\ndòng", 'note' => null, 'people' => 0],
            ]),
            new StoreTarget($store, 'reports/unicode.csv'),
            new FormatterRegistry(),
            new ExportControl(),
        );

        self::assertSame(
            "\"Khoa, phòng\",Ghi chú,Số người\r\n"
            . "Nội tổng hợp,ổn,12\r\n"
            . "\"Khoa, Nhi\",\"He said \"\"no\"\"\",7\r\n"
            . "\"Hai\ndòng\",,0\r\n",
            $store->contents('reports/unicode.csv'),
        );
        self::assertSame(3, $outcome->rows->written);
        self::assertSame(3, $outcome->rows->read);
        self::assertSame(0, $outcome->sanitizedCells);
        self::assertSame('text/csv; charset=utf-8', $outcome->file->contentType);
        self::assertSame(strlen($store->contents('reports/unicode.csv')), $outcome->file->bytes);
        self::assertSame(['reports/unicode.csv'], $store->committed);
    }

    public function testWritesHeadersOnlyForAnEmptyReport(): void
    {
        $store = new InMemoryFileStore();

        $outcome = (new CsvExporter())->export(
            $this->plan([]),
            new StoreTarget($store, 'reports/empty.csv'),
            new FormatterRegistry(),
            new ExportControl(),
        );

        self::assertSame("\"Khoa, phòng\",Ghi chú,Số người\r\n", $store->contents('reports/empty.csv'));
        self::assertSame(0, $outcome->rows->written);
    }

    public function testSanitizesFormulaValuesInRowsAndNeverInHeaders(): void
    {
        $store = new InMemoryFileStore();

        $outcome = (new CsvExporter())->export(
            $this->plan([['department' => '=cmd|calc', 'note' => '-1+1', 'people' => 1]]),
            new StoreTarget($store, 'reports/formula.csv'),
            new FormatterRegistry(),
            new ExportControl(),
        );

        self::assertSame(
            "\"Khoa, phòng\",Ghi chú,Số người\r\n'=cmd|calc,'-1+1,1\r\n",
            $store->contents('reports/formula.csv'),
        );
        self::assertSame(2, $outcome->sanitizedCells);
    }

    public function testWritesTheReportsOwnHeadersExactlyAsDeclared(): void
    {
        $store = new InMemoryFileStore();
        $plan = (new FormulaHeaderReport())->plan(ReportInput::ofRows([['a' => '=1', 'b' => 'ok']]));

        $outcome = (new CsvExporter())->export(
            $plan,
            new StoreTarget($store, 'reports/headers.csv'),
            new FormatterRegistry(),
            new ExportControl(),
        );

        self::assertSame("=total,-delta\r\n'=1,ok\r\n", $store->contents('reports/headers.csv'));
        self::assertSame(1, $outcome->sanitizedCells, 'only the row value was changed');
    }

    public function testCountsEveryByteItWroteIncludingTheByteOrderMark(): void
    {
        $store = new InMemoryFileStore();
        $exporter = new CsvExporter(new CsvOptions(byteOrderMark: true));

        $outcome = $exporter->export(
            $this->plan([['department' => 'Nhi', 'note' => 'ok', 'people' => 5]]),
            new StoreTarget($store, 'reports/bom.csv'),
            new FormatterRegistry(),
            new ExportControl(),
        );

        $written = $store->contents('reports/bom.csv');

        self::assertStringStartsWith("\xEF\xBB\xBF", $written);
        self::assertSame(strlen($written), $outcome->file->bytes);
        self::assertSame(strlen($written) - 3, (new CsvExporter())->export(
            $this->plan([['department' => 'Nhi', 'note' => 'ok', 'people' => 5]]),
            new StoreTarget(new InMemoryFileStore(), 'reports/no-bom.csv'),
            new FormatterRegistry(),
            new ExportControl(),
        )->file->bytes);
    }

    public function testClosesTheSourceAfterASuccessfulExport(): void
    {
        $sources = new RecordingRowSourceFactory([['department' => 'Nhi', 'note' => 'ok', 'people' => 5]]);
        $plan = $this->planWith($sources);

        (new CsvExporter())->export(
            $plan,
            new StoreTarget(new InMemoryFileStore(), 'reports/closed.csv'),
            new FormatterRegistry(),
            new ExportControl(),
        );

        self::assertNotNull($sources->last);
        self::assertTrue($sources->last->isClosed(), 'a finished export releases its source');
    }

    public function testHonoursDelimiterEnclosureLineEndingAndByteOrderMark(): void
    {
        $store = new InMemoryFileStore();
        $exporter = new CsvExporter(new CsvOptions(';', "'", "\n", true, false));

        $exporter->export(
            $this->plan([['department' => "O'Hara;Nhi", 'note' => '=1+1', 'people' => 3]]),
            new StoreTarget($store, 'reports/options.csv'),
            new FormatterRegistry(),
            new ExportControl(),
        );

        self::assertSame(
            "\xEF\xBB\xBFKhoa, phòng;Ghi chú;Số người\n'O''Hara;Nhi';=1+1;3\n",
            $store->contents('reports/options.csv'),
        );
    }

    public function testWritesIntoAStreamTheCallerOwnsWithoutClosingIt(): void
    {
        $stream = fopen('php://memory', 'w+b');
        self::assertIsResource($stream);

        $outcome = (new CsvExporter())->export(
            $this->plan([['department' => 'Nhi', 'note' => 'ok', 'people' => 5]]),
            new StreamTarget($stream),
            new FormatterRegistry(),
            new ExportControl(),
        );

        rewind($stream);

        self::assertSame(
            "\"Khoa, phòng\",Ghi chú,Số người\r\nNhi,ok,5\r\n",
            stream_get_contents($stream),
        );
        self::assertNull($outcome->file->uri);
        self::assertSame(1, fwrite($stream, 'x'), 'the caller still owns an open stream');
        fclose($stream);
    }

    public function testClosesTheSourceAndPublishesNothingWhenTheRowsFail(): void
    {
        $store = new InMemoryFileStore();
        $sources = new FailingRowSourceFactory(2);

        try {
            (new CsvExporter())->export(
                $this->plan([], $sources),
                new StoreTarget($store, 'reports/failed.csv'),
                new FormatterRegistry(),
                new ExportControl(),
            );
            self::fail('a failing row source must not produce an artifact');
        } catch (RowSourceException $failure) {
            self::assertSame(['rows' => 2], $failure->context());
            self::assertNotNull($sources->last);
            self::assertTrue($sources->last->closed);
            self::assertSame([], $store->committed);
            self::assertSame(['reports/failed.csv'], $store->discarded);
        }
    }

    public function testPublishesNothingWhenTheDestinationRefusesTheFinalStep(): void
    {
        $store = new FailingPublishStore();

        try {
            (new CsvExporter())->export(
                $this->plan([['department' => 'Nhi', 'note' => 'ok', 'people' => 5]]),
                new StoreTarget($store, 'reports/unpublishable.csv'),
                new FormatterRegistry(),
                new ExportControl(),
            );
            self::fail('a destination that cannot publish must raise a typed failure');
        } catch (StoreException $failure) {
            self::assertSame('publication failed', $failure->getMessage());
            self::assertSame('reports/unpublishable.csv', $failure->context()['key']);
        }
    }

    public function testRaisesATypedFailureWhenTheDestinationStopsAcceptingBytes(): void
    {
        $stream = fopen('php://memory', 'rb');
        self::assertIsResource($stream);

        try {
            (new CsvExporter())->export(
                $this->plan([]),
                new StreamTarget($stream),
                new FormatterRegistry(),
                new ExportControl(),
            );
            self::fail('a read-only destination must not look like a successful export');
        } catch (StoreException $failure) {
            self::assertSame('The destination stopped accepting bytes.', $failure->getMessage());
            self::assertSame(['bytes' => 39], $failure->context());
        } finally {
            fclose($stream);
        }
    }

    private function planWith(RecordingRowSourceFactory $sources): ReportPlan
    {
        $plan = $this->plan([]);

        return new ReportPlan($plan->reportId, $plan->columns, $sources, $plan->timezone(), $plan->metadata);
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function plan(array $rows, ?FailingRowSourceFactory $sources = null): ReportPlan
    {
        $plan = (new UnicodeReport())->plan(ReportInput::ofRows($rows));

        if ($sources === null) {
            return $plan;
        }

        return new ReportPlan($plan->reportId, $plan->columns, $sources, $plan->timezone(), $plan->metadata);
    }
}
