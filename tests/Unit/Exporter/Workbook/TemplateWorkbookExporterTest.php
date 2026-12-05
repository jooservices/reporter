<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Exporter\Workbook;

use DateTimeZone;
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Exception\CapabilityException;
use JOOservices\Reporter\Exception\RowSourceException;
use JOOservices\Reporter\Exporter\Format\Spreadsheet\TemplateWorkbookExporter;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ColumnType;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Report\RowSourceFactory;
use JOOservices\Reporter\Report\Source\ArrayRowSourceFactory;
use JOOservices\Reporter\Target\StoreTarget;
use JOOservices\Reporter\Tests\Support\FailingRowSourceFactory;
use JOOservices\Reporter\Tests\Support\FakeWorkbookTemplateEngine;
use JOOservices\Reporter\Tests\Support\InMemoryFileStore;
use JOOservices\Reporter\Tests\Support\RecordingRowSourceFactory;
use PHPUnit\Framework\TestCase;

final class TemplateWorkbookExporterTest extends TestCase
{
    public function testFillsTheVariablesTheTemplateDeclaresAndWritesEveryRow(): void
    {
        $engine = new FakeWorkbookTemplateEngine(['period', 'timezone', 'columns', 'report']);
        $store = new InMemoryFileStore();

        $outcome = (new TemplateWorkbookExporter($engine, 'template.xlsx'))->export(
            $this->plan(),
            new StoreTarget($store, 'reports/filled.xlsx'),
            new FormatterRegistry(),
            new ExportControl(),
        );

        self::assertSame([
            'period' => '2026-11',
            'report' => 'outpatient',
            'timezone' => 'Asia/Ho_Chi_Minh',
            'columns' => 'Khoa, Số tiền',
        ], $engine->variables);
        self::assertSame([['Nội tổng hợp', '250000.00'], ["'=1+1", '420000.00']], $engine->rows);
        self::assertSame(['period', 'report', 'timezone', 'columns'], array_keys($engine->variables));
        self::assertTrue($engine->saved);
        self::assertFalse($engine->discarded);
        self::assertSame(2, $outcome->rows->written);
        self::assertSame(1, $outcome->sanitizedCells);
        self::assertSame('memory:reports/filled.xlsx', $outcome->file->uri);
    }

    public function testClosesTheSourceAfterASuccessfulExport(): void
    {
        $sources = new RecordingRowSourceFactory([['department' => 'A', 'amount' => '1.00']]);
        $engine = new FakeWorkbookTemplateEngine();

        (new TemplateWorkbookExporter($engine, 'template.xlsx'))->export(
            $this->plan($sources),
            new StoreTarget(new InMemoryFileStore(), 'reports/closed.xlsx'),
            new FormatterRegistry(),
            new ExportControl(),
        );

        self::assertNotNull($sources->last);
        self::assertTrue($sources->last->isClosed(), 'a finished export releases its source');
        self::assertSame([['A', '1.00']], $engine->rows);
    }

    public function testRefusesATemplateThatAsksForAVariableTheReportDoesNotHave(): void
    {
        $engine = new FakeWorkbookTemplateEngine(['period', 'signed_by']);
        $store = new InMemoryFileStore();

        try {
            (new TemplateWorkbookExporter($engine, 'template.xlsx'))->export(
                $this->plan(),
                new StoreTarget($store, 'reports/unfilled.xlsx'),
                new FormatterRegistry(),
                new ExportControl(),
            );
            self::fail('a template cannot ask for something the report does not know');
        } catch (CapabilityException $failure) {
            self::assertSame([
                'report' => 'outpatient',
                'missing' => 'signed_by',
                'available' => 'period, report, timezone, columns',
            ], $failure->context());
            self::assertTrue($engine->discarded);
            self::assertFalse($engine->saved);
            self::assertSame([], $store->committed);
        }
    }

    public function testRefusesAReportLargerThanTheTemplateEngineAccepts(): void
    {
        $engine = new FakeWorkbookTemplateEngine(maxRows: 1);
        $store = new InMemoryFileStore();

        try {
            (new TemplateWorkbookExporter($engine, 'template.xlsx'))->export(
                $this->plan(),
                new StoreTarget($store, 'reports/too-big.xlsx'),
                new FormatterRegistry(),
                new ExportControl(),
            );
            self::fail('a template path is bounded and must say so');
        } catch (CapabilityException $failure) {
            self::assertSame(
                ['report' => 'outpatient', 'engine' => 'fake-template', 'maxRows' => 1],
                $failure->context(),
            );
            self::assertCount(1, $engine->rows, 'the row past the limit is not written');
            self::assertTrue($engine->discarded);
            self::assertSame([], $store->committed);
        }
    }

    public function testStopsAtTheLimitTheCallerSetAndFillsNothingFurther(): void
    {
        $engine = new FakeWorkbookTemplateEngine();

        try {
            (new TemplateWorkbookExporter($engine, 'template.xlsx'))->export(
                $this->plan(),
                new StoreTarget(new InMemoryFileStore(), 'reports/limited.xlsx'),
                new FormatterRegistry(),
                new ExportControl(
                    new \JOOservices\Reporter\Control\Limits(maxRows: 1),
                    new \JOOservices\Reporter\Control\NeverCancelled(),
                    1,
                ),
            );
            self::fail('an export past its row limit must not fill a workbook');
        } catch (\JOOservices\Reporter\Exception\LimitExceededException $failure) {
            self::assertSame('maxRows', $failure->context()['limit']);
            self::assertCount(1, $engine->rows, 'the row past the limit is never written');
            self::assertTrue($engine->discarded);
            self::assertFalse($engine->saved);
        }
    }

    public function testKeepsNothingWhenTheRowsFail(): void
    {
        $engine = new FakeWorkbookTemplateEngine();
        $sources = new FailingRowSourceFactory(0);
        $store = new InMemoryFileStore();

        try {
            (new TemplateWorkbookExporter($engine, 'template.xlsx'))->export(
                $this->plan($sources),
                new StoreTarget($store, 'reports/failed.xlsx'),
                new FormatterRegistry(),
                new ExportControl(),
            );
            self::fail('a failing source must not fill a workbook');
        } catch (RowSourceException) {
            self::assertTrue($engine->discarded);
            self::assertFalse($engine->saved);
            self::assertNotNull($sources->last);
            self::assertTrue($sources->last->closed);
        }
    }

    public function testAFailingCleanupDoesNotReplaceTheFailureTheCallerMustSee(): void
    {
        $engine = new FakeWorkbookTemplateEngine(['signed_by'], failOnDiscard: true);

        try {
            (new TemplateWorkbookExporter($engine, 'template.xlsx'))->export(
                $this->plan(),
                new StoreTarget(new InMemoryFileStore(), 'reports/failed.xlsx'),
                new FormatterRegistry(),
                new ExportControl(),
            );
            self::fail('the capability failure must reach the caller');
        } catch (CapabilityException $failure) {
            self::assertSame(
                'The template asks for variables this report does not have.',
                $failure->getMessage(),
            );
            self::assertTrue($engine->discarded, 'cleanup was attempted');
        }
    }

    private function plan(?RowSourceFactory $sources = null): ReportPlan
    {
        return new ReportPlan(
            'outpatient',
            [new Column('department', 'Khoa'), new Column('amount', 'Số tiền', ColumnType::Decimal)],
            $sources ?? new ArrayRowSourceFactory([
                ['department' => 'Nội tổng hợp', 'amount' => '250000.00'],
                ['department' => '=1+1', 'amount' => '420000.00'],
            ]),
            new DateTimeZone('Asia/Ho_Chi_Minh'),
            ['period' => '2026-11'],
        );
    }
}
