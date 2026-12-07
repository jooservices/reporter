<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Exporter\Spreadsheet;

use JOOservices\Reporter\Capability\Capability;
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Exception\CapabilityException;
use JOOservices\Reporter\Exception\MappingException;
use JOOservices\Reporter\Exception\RowSourceException;
use JOOservices\Reporter\Exporter\Format\Spreadsheet\SheetPresentation;
use JOOservices\Reporter\Exporter\Format\Spreadsheet\SpreadsheetExporter;
use JOOservices\Reporter\Exporter\Format\Spreadsheet\SpreadsheetOptions;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Target\StoreTarget;
use JOOservices\Reporter\Tests\Support\FailingRowSourceFactory;
use JOOservices\Reporter\Tests\Support\FakeSpreadsheetEngine;
use JOOservices\Reporter\Tests\Support\InMemoryFileStore;
use JOOservices\Reporter\Tests\Support\RecordingRowSourceFactory;
use JOOservices\Reporter\Tests\Support\UnicodeReport;
use PHPUnit\Framework\TestCase;

final class SpreadsheetExporterTest extends TestCase
{
    public function testDeclaresItselfStreamingAndNeedingASeekableDestination(): void
    {
        $exporter = new SpreadsheetExporter(Format::XLSX, new FakeSpreadsheetEngine());

        self::assertSame(Format::XLSX, $exporter->formatId());
        self::assertSame(
            [Capability::Streaming, Capability::SeekableTargetRequired],
            $exporter->capabilities(),
        );
    }

    public function testRefusesAnEngineThatDoesNotWriteTheFormat(): void
    {
        try {
            new SpreadsheetExporter(Format::XLSX, new FakeSpreadsheetEngine(formats: ['ods']));
            self::fail('an engine must not be asked for a format it cannot write');
        } catch (CapabilityException $failure) {
            self::assertSame(
                ['engine' => 'fake', 'format' => 'xlsx', 'writes' => 'ods'],
                $failure->context(),
            );
        }
    }

    public function testWritesTheHeaderThenEveryRowAndPublishesTheWorkbook(): void
    {
        $engine = new FakeSpreadsheetEngine(maxRowsPerSheet: 100, maxCellLength: 100);
        $store = new InMemoryFileStore();

        $outcome = (new SpreadsheetExporter(Format::XLSX, $engine))->export(
            $this->plan([
                ['department' => 'Nội tổng hợp', 'note' => 'ổn', 'people' => 12],
                ['department' => '北京办公室', 'note' => null, 'people' => 7],
            ]),
            new StoreTarget($store, 'reports/report.xlsx'),
            new FormatterRegistry(),
            new ExportControl(),
        );

        self::assertSame(['Report'], $engine->sheets);
        self::assertSame([
            ['Khoa, phòng', 'Ghi chú', 'Số người'],
            ['Nội tổng hợp', 'ổn', 12],
            ['北京办公室', null, 7],
        ], $engine->rows);
        self::assertTrue($engine->closed);
        self::assertFalse($engine->discarded);
        self::assertSame(2, $outcome->rows->written);
        self::assertSame(2, $outcome->rows->read);
        self::assertSame(2, $outcome->rows->accepted);
        self::assertSame(0, $outcome->rows->skipped);
        self::assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $outcome->file->contentType,
        );
        self::assertSame('memory:reports/report.xlsx', $outcome->file->uri);
    }

    public function testClosesTheSourceAfterASuccessfulExport(): void
    {
        $sources = new RecordingRowSourceFactory([['department' => 'A', 'note' => '1', 'people' => 1]]);
        $plan = $this->plan([]);

        (new SpreadsheetExporter(Format::XLSX, new FakeSpreadsheetEngine(maxRowsPerSheet: 10, maxCellLength: 50)))
            ->export(
                new ReportPlan($plan->reportId, $plan->columns, $sources, $plan->timezone(), $plan->metadata),
                new StoreTarget(new InMemoryFileStore(), 'reports/closed.xlsx'),
                new FormatterRegistry(),
                new ExportControl(),
            );

        self::assertNotNull($sources->last);
        self::assertTrue($sources->last->isClosed(), 'a finished export releases its source');
    }

    public function testContinuesOnANewSheetWhenTheReportOutgrowsOne(): void
    {
        $engine = new FakeSpreadsheetEngine(maxRowsPerSheet: 3, maxCellLength: 100);

        $outcome = (new SpreadsheetExporter(Format::XLSX, $engine))->export(
            $this->plan([
                ['department' => 'A', 'note' => '1', 'people' => 1],
                ['department' => 'B', 'note' => '2', 'people' => 2],
                ['department' => 'C', 'note' => '3', 'people' => 3],
                ['department' => 'D', 'note' => '4', 'people' => 4],
            ]),
            new StoreTarget(new InMemoryFileStore(), 'reports/split.xlsx'),
            new FormatterRegistry(),
            new ExportControl(),
        );

        self::assertSame(['Report', 'Report 2'], $engine->sheets, 'the report continues on a second sheet');
        self::assertSame(4, $outcome->rows->written, 'no row is dropped at the boundary');
        self::assertSame(4, $outcome->rows->read, 'every row was read exactly once');
        self::assertCount(6, $engine->rows, 'two headers and four rows');
        self::assertSame(['Khoa, phòng', 'Ghi chú', 'Số người'], $engine->rows[3], 'the new sheet repeats the header');
        self::assertSame(['B', '2', 2], $engine->rows[2], 'the last row of the first sheet');
        self::assertSame(['C', '3', 3], $engine->rows[4], 'the first row of the second sheet');
        self::assertSame(['D', '4', 4], $engine->rows[5]);
    }

    public function testRefusesTheExportWhenTheConsumerChoseNotToSplit(): void
    {
        $engine = new FakeSpreadsheetEngine(maxRowsPerSheet: 2, maxCellLength: 100);
        $store = new InMemoryFileStore();

        try {
            (new SpreadsheetExporter(
                Format::XLSX,
                $engine,
                new SpreadsheetOptions(onOverflow: SpreadsheetOptions::ON_OVERFLOW_REJECT),
            ))->export(
                $this->plan([
                    ['department' => 'A', 'note' => '1', 'people' => 1],
                    ['department' => 'B', 'note' => '2', 'people' => 2],
                ]),
                new StoreTarget($store, 'reports/rejected.xlsx'),
                new FormatterRegistry(),
                new ExportControl(),
            );
            self::fail('a report that does not fit must be refused, not truncated');
        } catch (CapabilityException $failure) {
            self::assertSame(
                ['report' => 'unicode', 'format' => 'xlsx', 'rowsPerSheet' => 2],
                $failure->context(),
            );
            self::assertTrue($engine->discarded);
            self::assertSame([], $store->committed);
        }
    }

    public function testRefusesAValueLongerThanACellCanHold(): void
    {
        $engine = new FakeSpreadsheetEngine(maxRowsPerSheet: 100, maxCellLength: 5);

        try {
            (new SpreadsheetExporter(Format::XLSX, $engine))->export(
                $this->plan([['department' => 'Nội tổng hợp', 'note' => 'ổn', 'people' => 1]]),
                new StoreTarget(new InMemoryFileStore(), 'reports/long.xlsx'),
                new FormatterRegistry(),
                new ExportControl(),
            );
            self::fail('a value longer than a cell must not be silently cut');
        } catch (MappingException $failure) {
            self::assertSame(
                ['report' => 'unicode', 'column' => 'department', 'length' => 12, 'allowed' => 5],
                $failure->context(),
            );
            self::assertTrue($engine->discarded);
        }
    }

    public function testStopsAtTheLimitTheCallerSetAndPublishesNothing(): void
    {
        $engine = new FakeSpreadsheetEngine(maxRowsPerSheet: 100, maxCellLength: 50);
        $store = new InMemoryFileStore();

        try {
            (new SpreadsheetExporter(Format::XLSX, $engine))->export(
                $this->plan([
                    ['department' => 'A', 'note' => '1', 'people' => 1],
                    ['department' => 'B', 'note' => '2', 'people' => 2],
                ]),
                new StoreTarget($store, 'reports/limited.xlsx'),
                new FormatterRegistry(),
                new ExportControl(
                    new \JOOservices\Reporter\Control\Limits(maxRows: 1),
                    new \JOOservices\Reporter\Control\NeverCancelled(),
                    1,
                ),
            );
            self::fail('an export past its row limit must not publish a workbook');
        } catch (\JOOservices\Reporter\Exception\LimitExceededException $failure) {
            self::assertSame('maxRows', $failure->context()['limit']);
            self::assertCount(2, $engine->rows, 'the header and the one allowed row');
            self::assertTrue($engine->discarded);
            self::assertSame([], $store->committed);
        }
    }

    public function testAcceptsAValueExactlyAsLongAsACellAllows(): void
    {
        $engine = new FakeSpreadsheetEngine(maxRowsPerSheet: 100, maxCellLength: 12);

        $outcome = (new SpreadsheetExporter(Format::XLSX, $engine))->export(
            $this->plan([['department' => 'Nội tổng hợp', 'note' => 'ổn', 'people' => 1]]),
            new StoreTarget(new InMemoryFileStore(), 'reports/exact.xlsx'),
            new FormatterRegistry(),
            new ExportControl(),
        );

        self::assertSame(1, $outcome->rows->written, 'twelve characters fit a cell of twelve');
        self::assertSame(['Nội tổng hợp', 'ổn', 1], $engine->rows[1]);
    }

    public function testKeepsTheWorkbookUnpublishedWhenTheRowsFail(): void
    {
        $engine = new FakeSpreadsheetEngine(maxRowsPerSheet: 100, maxCellLength: 100);
        $sources = new FailingRowSourceFactory(1);
        $store = new InMemoryFileStore();
        $plan = $this->plan([]);

        try {
            (new SpreadsheetExporter(Format::XLSX, $engine))->export(
                new ReportPlan($plan->reportId, $plan->columns, $sources, $plan->timezone(), $plan->metadata),
                new StoreTarget($store, 'reports/failed.xlsx'),
                new FormatterRegistry(),
                new ExportControl(),
            );
            self::fail('a failing source must not publish a workbook');
        } catch (RowSourceException) {
            self::assertTrue($engine->discarded);
            self::assertFalse($engine->closed);
            self::assertNotNull($sources->last);
            self::assertTrue($sources->last->closed);
            self::assertSame([], $store->committed);
            self::assertFileDoesNotExist((string) $engine->path);
        }
    }

    public function testSanitizesFormulaValuesAndKeepsHeadersAsDeclared(): void
    {
        $engine = new FakeSpreadsheetEngine(maxRowsPerSheet: 100, maxCellLength: 100);

        $outcome = (new SpreadsheetExporter(Format::XLSX, $engine))->export(
            $this->plan([['department' => '=cmd|calc', 'note' => '-1', 'people' => 1]]),
            new StoreTarget(new InMemoryFileStore(), 'reports/formula.xlsx'),
            new FormatterRegistry(),
            new ExportControl(),
        );

        self::assertSame(['Khoa, phòng', 'Ghi chú', 'Số người'], $engine->rows[0]);
        self::assertSame(["'=cmd|calc", "'-1", 1], $engine->rows[1]);
        self::assertSame(2, $outcome->sanitizedCells);
    }

    public function testNamesTheOdsContentTypeAndShortensALongSheetName(): void
    {
        $engine = new FakeSpreadsheetEngine(maxRowsPerSheet: 1, maxCellLength: 100);

        $outcome = (new SpreadsheetExporter(
            Format::ODS,
            $engine,
            new SpreadsheetOptions(sheetName: 'Báo cáo khám ngoại trú tháng mười một'),
        ))->export(
            $this->plan([['department' => 'A', 'note' => '1', 'people' => 1]]),
            new StoreTarget(new InMemoryFileStore(), 'reports/report.ods'),
            new FormatterRegistry(),
            new ExportControl(),
        );

        self::assertSame('application/vnd.oasis.opendocument.spreadsheet', $outcome->file->contentType);
        self::assertSame(
            ['Báo cáo khám ngoại trú tháng mư', 'Báo cáo khám ngoại trú tháng  2'],
            $engine->sheets,
        );

        foreach ($engine->sheets as $sheet) {
            self::assertLessThanOrEqual(31, mb_strlen($sheet), 'a sheet name fits what a workbook allows');
        }
    }

    public function testAFailingCleanupDoesNotReplaceTheFailureTheCallerMustSee(): void
    {
        $engine = new FakeSpreadsheetEngine(maxRowsPerSheet: 100, maxCellLength: 5, failOnDiscard: true);

        try {
            (new SpreadsheetExporter(Format::XLSX, $engine))->export(
                $this->plan([['department' => 'Nội tổng hợp', 'note' => 'ổn', 'people' => 1]]),
                new StoreTarget(new InMemoryFileStore(), 'reports/long.xlsx'),
                new FormatterRegistry(),
                new ExportControl(),
            );
            self::fail('the mapping failure must reach the caller');
        } catch (MappingException $failure) {
            self::assertSame('A value is longer than a cell of this format can hold.', $failure->getMessage());
            self::assertTrue($engine->discarded, 'cleanup was attempted');
        }
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function plan(array $rows): ReportPlan
    {
        return (new UnicodeReport())->plan(ReportInput::ofRows($rows));
    }

    public function testEndsTheWorkbookWithTheTotalsRowWhenOneWasAskedFor(): void
    {
        $engine = new FakeSpreadsheetEngine();
        $exporter = new SpreadsheetExporter(
            Format::XLSX,
            $engine,
            new SpreadsheetOptions(totalsLabel: 'Tổng'),
        );

        $outcome = $exporter->export(
            $this->plan([
                ['department' => 'Nội', 'note' => 'a', 'people' => 18],
                ['department' => 'Nhi', 'note' => 'b', 'people' => 11],
            ]),
            new StoreTarget(new InMemoryFileStore(), 'reports/report.xlsx'),
            new FormatterRegistry(),
            new ExportControl(),
        );

        self::assertSame(['Tổng', null, '29'], $engine->rows[count($engine->rows) - 1]);
        self::assertSame(2, $outcome->rows->written, 'a total is not a row of the report');
    }

    public function testWritesNoTotalsRowWhenNobodyAskedForOne(): void
    {
        $engine = new FakeSpreadsheetEngine();

        (new SpreadsheetExporter(Format::XLSX, $engine, new SpreadsheetOptions()))->export(
            $this->plan([['department' => 'Nội', 'note' => 'a', 'people' => 1]]),
            new StoreTarget(new InMemoryFileStore(), 'reports/report.xlsx'),
            new FormatterRegistry(),
            new ExportControl(),
        );

        self::assertCount(2, $engine->rows, 'the header and one row, and nothing after them');
    }

    public function testTellsTheEngineHowTheSheetShouldLookBeforeItOpensOne(): void
    {
        $engine = new FakeSpreadsheetEngine();
        $presentation = new SheetPresentation([1 => 32.0, 3 => 14.5], freezeHeader: true);

        (new SpreadsheetExporter(Format::XLSX, $engine, new SpreadsheetOptions(presentation: $presentation)))
            ->export(
                $this->plan([['department' => 'a', 'note' => 'b', 'people' => 1]]),
                new StoreTarget(new InMemoryFileStore(), 'reports/report.xlsx'),
                new FormatterRegistry(),
                new ExportControl(),
            );

        self::assertSame($presentation, $engine->presentation);
    }

    public function testRefusesAFrozenHeaderTheFormatCannotKeep(): void
    {
        $engine = new FakeSpreadsheetEngine();
        $engine->freezesHeaderFor = Format::XLSX;

        $exporter = new SpreadsheetExporter(
            Format::ODS,
            $engine,
            new SpreadsheetOptions(presentation: new SheetPresentation(freezeHeader: true)),
        );

        try {
            $exporter->export(
                $this->plan([['department' => 'a', 'note' => 'b', 'people' => 1]]),
                new StoreTarget(new InMemoryFileStore(), 'reports/report.ods'),
                new FormatterRegistry(),
                new ExportControl(),
            );
            self::fail('a header that cannot be frozen must be refused, not quietly dropped');
        } catch (CapabilityException $failure) {
            self::assertSame(['format' => 'ods', 'engine' => 'fake'], $failure->context());
            self::assertSame([], $engine->rows, 'nothing is written for an export that is refused');
        }
    }
}
