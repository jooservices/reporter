<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Render;

use DateTimeZone;
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Exception\CapabilityException;
use JOOservices\Reporter\Exporter\Engine\Pdf\DompdfPdfEngine;
use JOOservices\Reporter\Exporter\Engine\Pdf\GotenbergPdfEngine;
use JOOservices\Reporter\Exporter\Engine\Pdf\PdfEngineRegistry;
use JOOservices\Reporter\Exporter\ExporterRegistry;
use JOOservices\Reporter\Exporter\Format\Pdf\PdfExporter;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\ExportResult;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Planner;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportRegistry;
use JOOservices\Reporter\ReportService;
use JOOservices\Reporter\Target\FileTarget;
use JOOservices\Reporter\Template\AssetResolver;
use JOOservices\Reporter\Template\PhpTemplateRenderer;
use JOOservices\Reporter\Template\TemplateDefinition;
use JOOservices\Reporter\Template\TemplateLayout;
use JOOservices\Reporter\Template\TemplateRegistry;
use JOOservices\Reporter\Tests\Support\Languages;
use JOOservices\Reporter\Tests\Support\PdfReport;
use JOOservices\Reporter\Tests\Support\RendererService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Real PDFs through both engines. The remote engine drives Chromium, so it is the one that must carry
 * every script and the logo; the in-process engine must produce a valid document with the Latin and
 * Vietnamese text its bundled fonts cover. Nothing is asserted from a stub.
 */
final class PdfExportTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $directory = sys_get_temp_dir() . '/jrpt-pdf-' . bin2hex(random_bytes(6));
        mkdir($directory);
        $this->directory = $directory;
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $leftover) {
            unlink($leftover);
        }

        rmdir($this->directory);
    }

    #[DataProvider('layouts')]
    public function testTheRemoteEngineRendersEveryScriptAndTheLogo(string $template, string $marker): void
    {
        $path = $this->directory . '/' . $template . '.pdf';
        $result = $this->export($path, $template, 'gotenberg');

        self::assertSame(count(Languages::rows()), $result->rows->written);
        self::assertSame('application/pdf', $result->file->contentType);
        self::assertStringStartsWith('%PDF-', (string) file_get_contents($path));
        self::assertTrue($result->diagnostics->engineIsRemote, 'the PHP memory figure is not the renderer is');

        $text = $this->text($path);
        // A long label wraps inside its column, so the comparison ignores the whitespace the layout
        // introduced: what matters is that every character reached the page.
        $flat = (string) preg_replace('/\s+/u', '', $text);

        self::assertStringContainsString($marker, $text);

        foreach (Languages::rows() as $tag => $row) {
            self::assertStringContainsString(
                (string) preg_replace('/\s+/u', '', $row['department']),
                $flat,
                $tag . ': lost in the PDF',
            );
        }

        self::assertGreaterThan(20_000, (int) filesize($path), 'a PDF with an embedded logo is not a stub');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function layouts(): iterable
    {
        yield 'document' => ['outpatient-document', 'Tổng hợp lượt khám ngoại trú'];
        yield 'table' => ['outpatient-table', 'Tổng số dòng'];
    }

    public function testTheInProcessEngineProducesAValidDocument(): void
    {
        $path = $this->directory . '/dompdf.pdf';
        $result = $this->export($path, 'outpatient-table', 'dompdf');

        self::assertSame(count(Languages::rows()), $result->rows->written);
        self::assertStringStartsWith('%PDF-', (string) file_get_contents($path));
        self::assertFalse($result->diagnostics->engineIsRemote, 'this engine runs in this process');

        $text = $this->text($path);

        $flat = (string) preg_replace('/\s+/u', '', $text);

        self::assertStringContainsString('KhoaNộitổnghợp', $flat, 'Vietnamese survives the bundled font');
        self::assertStringContainsString('OutpatientDepartment', $flat);
    }

    public function testRefusesAnEngineTheTemplateDoesNotSupport(): void
    {
        try {
            $this->export($this->directory . '/refused.pdf', 'outpatient-document', 'dompdf');
            self::fail('a template that declares one engine must not be rendered by another');
        } catch (CapabilityException $failure) {
            self::assertSame(
                ['template' => 'outpatient-document', 'engine' => 'dompdf', 'supported' => 'gotenberg'],
                $failure->context(),
            );
            self::assertFileDoesNotExist($this->directory . '/refused.pdf');
        }
    }

    private function export(string $path, string $template, string $engine): ExportResult
    {
        $formatters = new FormatterRegistry();
        $factory = RendererService::factory();

        $engines = new PdfEngineRegistry([
            new GotenbergPdfEngine(RendererService::client(), $factory, $factory, RendererService::url()),
            new DompdfPdfEngine(),
        ]);

        $fixtures = dirname(__DIR__) . '/Fixtures';
        $templates = new TemplateRegistry([
            new TemplateDefinition(
                'outpatient-document',
                'php',
                TemplateLayout::Document,
                $fixtures . '/pdf/document.php',
                ['gotenberg'],
                ['title', 'organisation', 'period', 'timezone', 'summary', 'method'],
                ['hospital-logo.png'],
            ),
            new TemplateDefinition(
                'outpatient-table',
                'php',
                TemplateLayout::Table,
                $fixtures . '/pdf/table.php',
                ['gotenberg', 'dompdf'],
                ['title', 'period', 'total_label'],
                ['hospital-logo.png'],
            ),
        ]);

        $exporter = new PdfExporter(
            $templates,
            $engines,
            new PhpTemplateRenderer(),
            new AssetResolver([$fixtures . '/brand']),
        );

        $service = new ReportService(
            new Planner(
                new ReportRegistry([new PdfReport()]),
                new ExporterRegistry([$exporter]),
                $formatters,
                new DateTimeZone('Asia/Ho_Chi_Minh'),
            ),
            $formatters,
        );

        return $service->export(
            new ExportRequest('outpatient-pdf', ReportInput::ofRows([]), Format::PDF, $template, $engine),
            new FileTarget($path),
            new ExportControl(),
        );
    }

    private function text(string $path): string
    {
        $output = [];
        $status = 0;
        exec(sprintf('pdftotext -enc UTF-8 %s - 2>/dev/null', escapeshellarg($path)), $output, $status);

        if ($status !== 0) {
            self::markTestSkipped('pdftotext is not installed on this machine');
        }

        return implode("\n", $output);
    }
}
