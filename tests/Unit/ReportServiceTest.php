<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit;

use DateTimeZone;
use JOOservices\Reporter\Capability\Capability;
use JOOservices\Reporter\Exception\CapabilityException;
use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\Exporter\ExporterRegistry;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Planner;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportRegistry;
use JOOservices\Reporter\ReportService;
use JOOservices\Reporter\Target\FileTarget;
use JOOservices\Reporter\Tests\Support\FakeExporter;
use JOOservices\Reporter\Tests\Support\InvoiceTotalsReport;
use JOOservices\Reporter\Tests\Support\RecordingObserver;
use PHPUnit\Framework\TestCase;

final class ReportServiceTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $rows;

    protected function setUp(): void
    {
        $this->rows = [
            [
                'number' => 'INV-1',
                'issued_at' => new \DateTimeImmutable('2026-11-30T23:30:00+00:00'),
                'net_amount' => '1250.75',
                'settled' => true,
            ],
        ];
    }

    public function testExportsAReportAndReportsWhatItCost(): void
    {
        $exporter = new FakeExporter(Format::CSV, [Capability::Streaming], sanitizedCells: 2);
        $observer = new RecordingObserver();
        $service = $this->service($exporter, $observer);

        $result = $service->export(
            new ExportRequest('invoice-totals', ReportInput::ofRows($this->rows), Format::CSV),
            new FileTarget('/tmp/invoices.csv'),
        );

        self::assertSame('invoice-totals', $result->reportId);
        self::assertSame('file:/tmp/invoices.csv', $result->file->uri);
        self::assertSame(16, $result->file->bytes);
        self::assertSame(1, $result->rows->written);
        self::assertSame(1, $result->rows->read);
        self::assertSame(0, $result->rows->skipped);
        self::assertSame(['Invoice', 'Issued', 'Net amount', 'Settled'], $exporter->headers);
        self::assertSame([['INV-1', '2026-12-01', '1250.75', true]], $exporter->rows);
        self::assertSame(['plan', 'export'], array_keys($result->diagnostics->stages));
        self::assertSame(Format::CSV, $result->diagnostics->formatId);
        self::assertFalse($result->diagnostics->engineIsRemote);
        self::assertSame(2, $result->diagnostics->sanitizedCells);
        self::assertGreaterThan(0, $result->diagnostics->peakMemoryBytes);
        self::assertSame(['started:invoice-totals', 'finished:invoice-totals'], $observer->events);
        self::assertSame($result, $observer->result);
    }

    public function testMarksTheMemoryFigureAsLocalOrRemotePerEngine(): void
    {
        $exporter = new FakeExporter(Format::PDF, [Capability::RemoteEngine]);
        $service = $this->service($exporter, new RecordingObserver());

        $result = $service->export(
            new ExportRequest(
                'invoice-totals',
                ReportInput::ofRows($this->rows),
                Format::PDF,
                engineId: 'chromium',
            ),
            new FileTarget('/tmp/invoices.pdf'),
        );

        self::assertTrue($result->diagnostics->engineIsRemote);
        self::assertSame('chromium', $result->diagnostics->engineId);
    }

    public function testReportsTheEngineThatRenderedRatherThanTheOneThatWasAsked(): void
    {
        $exporter = new FakeExporter(
            Format::PDF,
            [Capability::RemoteEngine],
            engineId: 'dompdf',
            engineIsRemote: false,
        );
        $service = $this->service($exporter, new RecordingObserver());

        $result = $service->export(
            new ExportRequest(
                'invoice-totals',
                ReportInput::ofRows($this->rows),
                Format::PDF,
                engineId: 'chromium',
            ),
            new FileTarget('/tmp/invoices.pdf'),
        );

        self::assertSame('dompdf', $result->diagnostics->engineId, 'what rendered, not what was asked');
        self::assertFalse($result->diagnostics->engineIsRemote, 'and whether that engine was remote');
    }

    public function testReportsAPlanningRefusalToTheObserverAndRethrowsIt(): void
    {
        $observer = new RecordingObserver();
        $service = $this->service(new FakeExporter(Format::CSV), $observer);

        try {
            $service->export(
                new ExportRequest('invoice-totals', ReportInput::ofRows($this->rows), Format::CSV, 'branded'),
                new FileTarget('/tmp/invoices.csv'),
            );
            self::fail('a refused export must not return a result');
        } catch (CapabilityException $failure) {
            self::assertSame(['started:invoice-totals', 'failed:invoice-totals'], $observer->events);
            self::assertSame($failure, $observer->failure);
            self::assertNull($observer->result);
        }
    }

    public function testReportsAnExporterFailureToTheObserverAndRethrowsIt(): void
    {
        $failure = new ConfigurationException('the fake exporter refused', ['stage' => 'export']);
        $observer = new RecordingObserver();
        $service = $this->service(new FakeExporter(Format::CSV, [Capability::Streaming], $failure), $observer);

        try {
            $service->export(
                new ExportRequest('invoice-totals', ReportInput::ofRows($this->rows), Format::CSV),
                new FileTarget('/tmp/invoices.csv'),
            );
            self::fail('a failed export must not return a result');
        } catch (ConfigurationException $thrown) {
            self::assertSame($failure, $thrown);
            self::assertSame(['started:invoice-totals', 'failed:invoice-totals'], $observer->events);
        }
    }

    public function testUsesTheDefaultObserverWhenNobodyAsksForDiagnostics(): void
    {
        $formatters = new FormatterRegistry();
        $service = new ReportService(
            new Planner(
                new ReportRegistry([new InvoiceTotalsReport()]),
                new ExporterRegistry([new FakeExporter(Format::CSV)]),
                $formatters,
                new DateTimeZone('UTC'),
            ),
            $formatters,
        );

        $result = $service->export(
            new ExportRequest('invoice-totals', ReportInput::ofRows($this->rows), Format::CSV),
            new FileTarget('/tmp/invoices.csv'),
        );

        self::assertSame(1, $result->rows->written);
    }

    private function service(FakeExporter $exporter, RecordingObserver $observer): ReportService
    {
        $formatters = new FormatterRegistry();

        return new ReportService(
            new Planner(
                new ReportRegistry([new InvoiceTotalsReport()]),
                new ExporterRegistry([$exporter]),
                $formatters,
                new DateTimeZone('UTC'),
            ),
            $formatters,
            $observer,
        );
    }
}
