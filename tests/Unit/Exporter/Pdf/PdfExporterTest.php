<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Exporter\Pdf;

use DateTimeZone;
use JOOservices\Reporter\Capability\Capability;
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Control\Limits;
use JOOservices\Reporter\Control\NeverCancelled;
use JOOservices\Reporter\Exception\CapabilityException;
use JOOservices\Reporter\Exception\StoreException;
use JOOservices\Reporter\Exporter\Engine\Pdf\DompdfPdfEngine;
use JOOservices\Reporter\Exporter\Engine\Pdf\GotenbergPdfEngine;
use JOOservices\Reporter\Exporter\Engine\Pdf\PdfEngineRegistry;
use JOOservices\Reporter\Exporter\Format\Pdf\PdfExporter;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ColumnType;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Report\Source\ArrayRowSourceFactory;
use JOOservices\Reporter\Target\StoreTarget;
use JOOservices\Reporter\Template\AssetResolver;
use JOOservices\Reporter\Template\PhpTemplateRenderer;
use JOOservices\Reporter\Template\TemplateDefinition;
use JOOservices\Reporter\Template\TemplateLayout;
use JOOservices\Reporter\Template\TemplateRegistry;
use JOOservices\Reporter\Template\TemplateRenderer;
use JOOservices\Reporter\Tests\Support\FailingPublishStore;
use JOOservices\Reporter\Tests\Support\FakeHttpClient;
use JOOservices\Reporter\Tests\Support\InMemoryFileStore;
use JOOservices\Reporter\Tests\Support\RecordingObserver;
use JOOservices\Reporter\Tests\Support\RecordingRowSourceFactory;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;

final class PdfExporterTest extends TestCase
{
    public function testDeclaresEverythingAPdfPathNeeds(): void
    {
        self::assertSame(Format::PDF, $this->exporter()->formatId());
        self::assertSame(
            [
                Capability::Templates,
                Capability::Assets,
                Capability::Pagination,
                Capability::RemoteEngine,
                Capability::SeekableTargetRequired,
            ],
            $this->exporter()->capabilities(),
        );
    }

    public function testRendersThroughTheEngineTheReportSelectedAndSaysWhichOneItWas(): void
    {
        $store = new InMemoryFileStore();

        $outcome = $this->exporter()->export(
            $this->plan(['template' => 'table', 'engine' => 'dompdf']),
            new StoreTarget($store, 'reports/report.pdf'),
            new FormatterRegistry(),
            new ExportControl(),
        );

        self::assertSame(2, $outcome->rows->written);
        self::assertSame('dompdf', $outcome->engineId);
        self::assertFalse($outcome->engineIsRemote);
        self::assertSame('application/pdf', $outcome->file->contentType);
    }

    public function testRefusesAnExportThatDoesNotSayWhichTemplateToDraw(): void
    {
        try {
            $this->exporter()->export(
                $this->plan([]),
                new StoreTarget(new InMemoryFileStore(), 'reports/report.pdf'),
                new FormatterRegistry(),
                new ExportControl(),
            );
            self::fail('a PDF cannot be drawn without a template');
        } catch (CapabilityException $failure) {
            self::assertSame(
                ['report' => 'pdf-report', 'registered' => 'table, remote-only'],
                $failure->context(),
            );
        }
    }

    public function testRefusesAnEmptyTemplateNameAsLoudlyAsAMissingOne(): void
    {
        try {
            $this->exporter()->export(
                $this->plan(['template' => '']),
                new StoreTarget(new InMemoryFileStore(), 'reports/report.pdf'),
                new FormatterRegistry(),
                new ExportControl(),
            );
            self::fail('an empty template name is not a template');
        } catch (CapabilityException $failure) {
            self::assertSame('A PDF export needs the template it should draw.', $failure->getMessage());
        }
    }

    public function testRefusesATemplateThatNeedsAnotherRenderer(): void
    {
        $exporter = new PdfExporter(
            new TemplateRegistry([
                new TemplateDefinition('table', 'twig', TemplateLayout::Table, $this->templatePath(), ['dompdf']),
            ]),
            new PdfEngineRegistry([new DompdfPdfEngine()]),
            new PhpTemplateRenderer(),
            new AssetResolver([]),
        );

        try {
            $exporter->export(
                $this->plan(['template' => 'table']),
                new StoreTarget(new InMemoryFileStore(), 'reports/report.pdf'),
                new FormatterRegistry(),
                new ExportControl(),
            );
            self::fail('a template written for another renderer must not be drawn by this one');
        } catch (CapabilityException $failure) {
            self::assertSame(
                ['template' => 'table', 'renderer' => 'php', 'needs' => 'twig'],
                $failure->context(),
            );
        }
    }

    public function testRefusesAReportLargerThanTheEngineAccepts(): void
    {
        $exporter = new PdfExporter(
            new TemplateRegistry([
                new TemplateDefinition('table', 'php', TemplateLayout::Table, $this->templatePath(), ['dompdf']),
            ]),
            new PdfEngineRegistry([new DompdfPdfEngine(maxRows: 1)]),
            new PhpTemplateRenderer(),
            new AssetResolver([]),
        );

        try {
            $exporter->export(
                $this->plan(['template' => 'table']),
                new StoreTarget(new InMemoryFileStore(), 'reports/report.pdf'),
                new FormatterRegistry(),
                new ExportControl(),
            );
            self::fail('a PDF engine that cannot hold the report must refuse it');
        } catch (CapabilityException $failure) {
            self::assertSame(
                ['report' => 'pdf-report', 'engine' => 'dompdf', 'maxRows' => 1],
                $failure->context(),
            );
        }
    }

    public function testAcceptsAReportThatExactlyFillsTheEngine(): void
    {
        $exporter = new PdfExporter(
            new TemplateRegistry([
                new TemplateDefinition('table', 'php', TemplateLayout::Table, $this->templatePath(), ['dompdf']),
            ]),
            new PdfEngineRegistry([new DompdfPdfEngine(maxRows: 2)]),
            new PhpTemplateRenderer(),
            new AssetResolver([]),
        );

        $outcome = $exporter->export(
            $this->plan(['template' => 'table']),
            new StoreTarget(new InMemoryFileStore(), 'reports/report.pdf'),
            new FormatterRegistry(),
            new ExportControl(),
        );

        self::assertSame(2, $outcome->rows->written, 'the last row the engine can hold is still drawn');
    }

    public function testReportsNoBytesWhileItIsStillReadingRows(): void
    {
        $observer = new RecordingObserver();
        $control = new ExportControl(new Limits(), new NeverCancelled(), 1);
        $control->watch($observer, 'pdf-report');

        $this->exporter()->export(
            $this->plan(['template' => 'table']),
            new StoreTarget(new InMemoryFileStore(), 'reports/report.pdf'),
            new FormatterRegistry(),
            $control,
        );

        // A PDF does not exist until the whole document is laid out, so there is nothing written
        // while the rows are read. Reporting anything else would be a number the caller cannot use,
        // and a byte limit would then stop an export that has written nothing.
        self::assertSame(
            [['rows' => 1, 'bytes' => 0], ['rows' => 2, 'bytes' => 0]],
            $observer->progress,
        );
    }

    public function testReleasesTheSourceEvenWhenTheReportIsRefused(): void
    {
        $sources = new RecordingRowSourceFactory([
            ['department' => 'Khoa', 'visits' => 1],
            ['department' => 'Khoa 2', 'visits' => 2],
        ]);
        $exporter = new PdfExporter(
            new TemplateRegistry([
                new TemplateDefinition('table', 'php', TemplateLayout::Table, $this->templatePath(), ['dompdf']),
            ]),
            new PdfEngineRegistry([new DompdfPdfEngine(maxRows: 1)]),
            new PhpTemplateRenderer(),
            new AssetResolver([]),
        );

        $plan = $this->plan(['template' => 'table']);

        try {
            $exporter->export(
                new ReportPlan($plan->reportId, $plan->columns, $sources, $plan->timezone(), $plan->metadata),
                new StoreTarget(new InMemoryFileStore(), 'reports/report.pdf'),
                new FormatterRegistry(),
                new ExportControl(),
            );
            self::fail('a report larger than the engine accepts must be refused');
        } catch (CapabilityException) {
            self::assertNotNull($sources->last);
            self::assertTrue($sources->last->isClosed(), 'the source is released even on the way out');
        }
    }

    public function testLeavesNoRenderedFileBehindWhenPublishingFails(): void
    {
        $before = glob(sys_get_temp_dir() . '/reporter-pdf-*') ?: [];

        try {
            $this->exporter()->export(
                $this->plan(['template' => 'table', 'engine' => 'dompdf']),
                new StoreTarget(new FailingPublishStore(), 'reports/report.pdf'),
                new FormatterRegistry(),
                new ExportControl(),
            );
            self::fail('a refused publication must not leave the document behind');
        } catch (StoreException $failure) {
            self::assertSame('publication failed', $failure->getMessage());
            self::assertSame($before, glob(sys_get_temp_dir() . '/reporter-pdf-*') ?: []);
        }
    }

    public function testUsesTheDefaultEngineWhenTheReportNamesNone(): void
    {
        $outcome = $this->exporter()->export(
            $this->plan(['template' => 'table']),
            new StoreTarget(new InMemoryFileStore(), 'reports/default.pdf'),
            new FormatterRegistry(),
            new ExportControl(),
        );

        self::assertSame('dompdf', $outcome->engineId, 'the first registered engine');
    }

    public function testAnEmptyOrNonStringEngineNameFallsBackToTheDefault(): void
    {
        foreach ([['template' => 'table', 'engine' => ''], ['template' => 'table', 'engine' => 7]] as $metadata) {
            $outcome = $this->exporter()->export(
                $this->plan($metadata),
                new StoreTarget(new InMemoryFileStore(), 'reports/default.pdf'),
                new FormatterRegistry(),
                new ExportControl(),
            );

            self::assertSame('dompdf', $outcome->engineId, 'the first registered engine renders it');
        }
    }

    public function testRefusesAnEngineTheTemplateDoesNotSupport(): void
    {
        try {
            $this->exporter()->export(
                $this->plan(['template' => 'remote-only', 'engine' => 'dompdf']),
                new StoreTarget(new InMemoryFileStore(), 'reports/report.pdf'),
                new FormatterRegistry(),
                new ExportControl(),
            );
            self::fail('a template that declares one engine must not be rendered by another');
        } catch (CapabilityException $failure) {
            self::assertSame(
                ['template' => 'remote-only', 'engine' => 'dompdf', 'supported' => 'gotenberg'],
                $failure->context(),
            );
        }
    }

    private function exporter(?TemplateRenderer $renderer = null): PdfExporter
    {
        $factory = new Psr17Factory();

        return new PdfExporter(
            new TemplateRegistry([
                new TemplateDefinition(
                    'table',
                    'php',
                    TemplateLayout::Table,
                    $this->templatePath(),
                    ['dompdf', 'gotenberg'],
                    ['title', 'period', 'total_label'],
                ),
                new TemplateDefinition(
                    'remote-only',
                    'php',
                    TemplateLayout::Document,
                    $this->templatePath(),
                    ['gotenberg'],
                ),
            ]),
            new PdfEngineRegistry([
                new DompdfPdfEngine(),
                new GotenbergPdfEngine(new FakeHttpClient(), $factory, $factory, 'http://renderer.invalid'),
            ]),
            $renderer ?? new PhpTemplateRenderer(),
            new AssetResolver([]),
        );
    }

    private function templatePath(): string
    {
        return dirname(__DIR__, 3) . '/Fixtures/pdf/table.php';
    }

    /**
     * @param array<string, scalar|null> $metadata
     */
    private function plan(array $metadata): ReportPlan
    {
        return new ReportPlan(
            'pdf-report',
            [new Column('department', 'Khoa'), new Column('visits', 'Lượt', ColumnType::Integer)],
            new ArrayRowSourceFactory([
                ['department' => 'Khoa Nội tổng hợp', 'visits' => 12],
                ['department' => '北京门诊部', 'visits' => 7],
            ]),
            new DateTimeZone('Asia/Ho_Chi_Minh'),
            $metadata + ['title' => 'Báo cáo', 'period' => '2026-11', 'total_label' => 'Tổng'],
        );
    }
}
