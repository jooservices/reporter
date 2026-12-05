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
use JOOservices\Reporter\Target\FileTarget;
use JOOservices\Reporter\Target\StreamTarget;
use JOOservices\Reporter\Tests\Support\FakeExporter;
use JOOservices\Reporter\Tests\Support\HeadcountDto;
use JOOservices\Reporter\Tests\Support\HeadcountReport;
use JOOservices\Reporter\Tests\Support\InvoiceTotalsReport;
use JOOservices\Reporter\Tests\Support\UpperCaseFormatter;
use JOOservices\Reporter\Tests\Support\WrongPlanReport;
use PHPUnit\Framework\TestCase;

final class PlannerTest extends TestCase
{
    public function testPlansARegisteredReportForARegisteredFormat(): void
    {
        $planned = $this->planner()->plan(
            new ExportRequest('invoice-totals', ReportInput::ofRows([], ['period' => '2026-11']), Format::CSV),
            new FileTarget('/tmp/invoices.csv'),
        );

        self::assertSame('invoice-totals', $planned->plan->reportId);
        self::assertSame(['period' => '2026-11'], $planned->plan->metadata);
        self::assertSame(Format::CSV, $planned->exporter->formatId());
    }

    public function testKeepsTheTimezoneItWasConfiguredWith(): void
    {
        self::assertSame('UTC', $this->planner()->defaultTimezone()->getName());
        self::assertSame(
            'Asia/Ho_Chi_Minh',
            $this->planner(timezone: new DateTimeZone('Asia/Ho_Chi_Minh'))->defaultTimezone()->getName(),
        );
    }

    public function testRefusesAnUnknownReport(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('No report is registered under this id.');

        $this->planner()->plan(
            new ExportRequest('payroll', ReportInput::ofRows([]), Format::CSV),
            new FileTarget('/tmp/payroll.csv'),
        );
    }

    public function testRefusesAnUnknownFormat(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('No exporter is registered for this format.');

        $this->planner()->plan(
            new ExportRequest('invoice-totals', ReportInput::ofRows([]), Format::PDF),
            new FileTarget('/tmp/invoices.pdf'),
        );
    }

    public function testRefusesATemplateTheFormatCannotRender(): void
    {
        try {
            $this->planner()->plan(
                new ExportRequest('invoice-totals', ReportInput::ofRows([]), Format::CSV, templateId: 'branded'),
                new FileTarget('/tmp/invoices.csv'),
            );
            self::fail('a CSV export cannot render a template');
        } catch (CapabilityException $failure) {
            self::assertSame(['format' => 'csv', 'template' => 'branded'], $failure->context());
        }
    }

    public function testRefusesAnEngineTheFormatDoesNotSelect(): void
    {
        try {
            $this->planner()->plan(
                new ExportRequest('invoice-totals', ReportInput::ofRows([]), Format::CSV, engineId: 'chromium'),
                new FileTarget('/tmp/invoices.csv'),
            );
            self::fail('a CSV export has no engine to select');
        } catch (CapabilityException $failure) {
            self::assertSame(['format' => 'csv', 'engine' => 'chromium'], $failure->context());
        }
    }

    public function testAcceptsAnEngineWhenTheFormatRendersRemotely(): void
    {
        $planner = $this->planner(exporter: new FakeExporter(Format::PDF, [Capability::RemoteEngine]));

        $planned = $planner->plan(
            new ExportRequest('invoice-totals', ReportInput::ofRows([]), Format::PDF, engineId: 'chromium'),
            new FileTarget('/tmp/invoices.pdf'),
        );

        self::assertSame(Format::PDF, $planned->exporter->formatId());
    }

    public function testAcceptsATemplateAndAnEngineWhenTheFormatRendersTemplates(): void
    {
        $planner = $this->planner(exporter: new FakeExporter(Format::XLSX, [Capability::Templates]));

        $planned = $planner->plan(
            new ExportRequest(
                'invoice-totals',
                ReportInput::ofRows([]),
                Format::XLSX,
                templateId: 'branded',
                engineId: 'phpspreadsheet',
            ),
            new FileTarget('/tmp/invoices.xlsx'),
        );

        self::assertSame(Format::XLSX, $planned->exporter->formatId());
    }

    public function testRefusesADestinationTheFormatCannotSeekIn(): void
    {
        $planner = $this->planner(exporter: new FakeExporter(Format::XLSX, [Capability::SeekableTargetRequired]));
        $pipe = popen('cat > /dev/null', 'w');
        self::assertIsResource($pipe);

        try {
            $planner->plan(
                new ExportRequest('invoice-totals', ReportInput::ofRows([]), Format::XLSX),
                new StreamTarget($pipe),
            );
            self::fail('a ZIP based format cannot write into a forward-only stream');
        } catch (CapabilityException $failure) {
            self::assertSame(['format' => 'xlsx', 'target' => 'stream'], $failure->context());
        } finally {
            pclose($pipe);
        }
    }

    public function testAcceptsASeekableDestinationForAFormatThatNeedsOne(): void
    {
        $planner = $this->planner(exporter: new FakeExporter(Format::XLSX, [Capability::SeekableTargetRequired]));

        $planned = $planner->plan(
            new ExportRequest('invoice-totals', ReportInput::ofRows([]), Format::XLSX),
            new FileTarget('/tmp/invoices.xlsx'),
        );

        self::assertSame(Format::XLSX, $planned->exporter->formatId());
    }

    public function testRefusesAPlanThatBelongsToAnotherReport(): void
    {
        $planner = new Planner(
            new ReportRegistry([new WrongPlanReport()]),
            new ExporterRegistry([new FakeExporter(Format::CSV)]),
            new FormatterRegistry(),
        );

        try {
            $planner->plan(
                new ExportRequest('wrong-plan', ReportInput::ofRows([]), Format::CSV),
                new FileTarget('/tmp/x.csv'),
            );
            self::fail('a definition must not plan another report');
        } catch (ConfigurationException $failure) {
            self::assertSame(['requested' => 'wrong-plan', 'planned' => 'someone-else'], $failure->context());
        }
    }

    public function testRefusesAColumnWhoseFormatterIsNotRegistered(): void
    {
        $planner = new Planner(
            new ReportRegistry([new HeadcountReport()]),
            new ExporterRegistry([new FakeExporter(Format::CSV)]),
            new FormatterRegistry(),
        );

        try {
            $planner->plan(
                new ExportRequest(
                    'headcount',
                    ReportInput::ofObject(new HeadcountDto('2026-11', [])),
                    Format::CSV,
                ),
                new FileTarget('/tmp/headcount.csv'),
            );
            self::fail('a column cannot name a formatter nobody registered');
        } catch (ConfigurationException $failure) {
            self::assertSame(
                ['report' => 'headcount', 'column' => 'department', 'formatter' => 'upper'],
                $failure->context(),
            );
        }
    }

    public function testAcceptsAColumnWhoseFormatterIsRegistered(): void
    {
        $planner = new Planner(
            new ReportRegistry([new HeadcountReport()]),
            new ExporterRegistry([new FakeExporter(Format::CSV)]),
            new FormatterRegistry(['upper' => new UpperCaseFormatter()]),
        );

        $planned = $planner->plan(
            new ExportRequest('headcount', ReportInput::ofObject(new HeadcountDto('2026-11', [])), Format::CSV),
            new FileTarget('/tmp/headcount.csv'),
        );

        self::assertSame(['Department', 'People'], $planned->plan->headers());
    }

    private function planner(?FakeExporter $exporter = null, ?DateTimeZone $timezone = null): Planner
    {
        return new Planner(
            new ReportRegistry([new InvoiceTotalsReport()]),
            new ExporterRegistry([$exporter ?? new FakeExporter(Format::CSV)]),
            new FormatterRegistry(),
            $timezone ?? new DateTimeZone('UTC'),
        );
    }
}
