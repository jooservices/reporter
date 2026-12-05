<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Database;

use DateTimeImmutable;
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Examples\ClinicOutpatientReport;
use JOOservices\Reporter\Examples\VietnameseAmountFormatter;
use JOOservices\Reporter\Exporter\Engine\Pdf\GotenbergPdfEngine;
use JOOservices\Reporter\Exporter\Engine\Pdf\PdfEngineRegistry;
use JOOservices\Reporter\Exporter\Engine\Spreadsheet\OpenSpoutEngine;
use JOOservices\Reporter\Exporter\ExporterRegistry;
use JOOservices\Reporter\Exporter\Format\Csv\CsvExporter;
use JOOservices\Reporter\Exporter\Format\Pdf\PdfExporter;
use JOOservices\Reporter\Exporter\Format\Spreadsheet\SpreadsheetExporter;
use JOOservices\Reporter\Exporter\Format\Spreadsheet\SpreadsheetOptions;
use JOOservices\Reporter\ExportRequest;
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
use JOOservices\Reporter\Tests\Support\FixtureDatabase;
use JOOservices\Reporter\Tests\Support\Pdf;
use JOOservices\Reporter\Tests\Support\RendererService;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\TestCase;

/**
 * One report, three formats, one answer. The clinic's encounters are exported to CSV, to a workbook
 * and to the finished PDF from the same plan, and every value is compared across the three and with
 * the reviewed SQL oracle: a format that formats, rounds or drops a value differently fails here.
 */
final class CrossFormatAgreementTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        // The example consumer's code lives beside the examples, outside the autoloaded namespace
        // path, so the report this test exports is the published one and not a copy.
        require_once dirname(__DIR__, 2) . '/examples/shared/PdoCursorSource.php';
        require_once dirname(__DIR__, 2) . '/examples/shared/VietnameseAmountFormatter.php';
        require_once dirname(__DIR__, 2) . '/examples/shared/ClinicOutpatientReport.php';

        FixtureDatabase::rebuild('hospital');
        Pdf::requireTools();

        $directory = sys_get_temp_dir() . '/jrpt-cross-' . bin2hex(random_bytes(6));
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

    public function testTheSameReportCarriesTheSameValuesInEveryFormat(): void
    {
        $service = $this->service();
        $paths = [];

        foreach ([Format::CSV => 'csv', Format::XLSX => 'xlsx', Format::PDF => 'pdf'] as $format => $extension) {
            $path = $this->directory . '/clinic.' . $extension;
            $result = $service->export(
                new ExportRequest('clinic-outpatient', ReportInput::ofRows([]), $format),
                new FileTarget($path),
                new ExportControl(),
            );

            self::assertSame(5, $result->rows->written, $format . ': the encounters of the period');
            $paths[$format] = $path;
        }

        $csv = $this->csvRows($paths[Format::CSV]);
        $sheet = $this->sheetRows($paths[Format::XLSX]);
        $pdf = (string) preg_replace('/\s+/u', '', Pdf::text($paths[Format::PDF]));

        self::assertSame($csv, $sheet, 'the workbook and the CSV must carry the same values');

        foreach ($csv as $row) {
            foreach ($row as $value) {
                self::assertStringContainsString(
                    (string) preg_replace('/\s+/u', '', $value),
                    $pdf,
                    'the PDF lost the value "' . $value . '" the other formats carry',
                );
            }
        }

        $expected = FixtureDatabase::expected('hospital');
        $encounters = (int) $expected['encounters_by_department|Nội tổng hợp']
            + (int) $expected['encounters_by_department|Nhi khoa'];

        self::assertCount($encounters, $csv, 'every format carries the rows the oracle counted');
        self::assertSame(
            $this->invoicedTotal(),
            $this->sum($csv),
            'the invoiced amounts add up to the total the database holds',
        );
    }

    /**
     * The exported rows, without the header.
     *
     * @return list<list<string>>
     */
    private function csvRows(string $path): array
    {
        $file = new \SplFileObject($path, 'rb');
        $file->setFlags(\SplFileObject::READ_CSV | \SplFileObject::SKIP_EMPTY | \SplFileObject::DROP_NEW_LINE);
        $rows = [];

        foreach ($file as $row) {
            if (is_array($row) && $row !== [null]) {
                $rows[] = array_values(array_map($this->text(...), $row));
            }
        }

        return array_slice($rows, 1);
    }

    /**
     * The workbook read back by an independent reader, without the header.
     *
     * @return list<list<string>>
     */
    private function sheetRows(string $path): array
    {
        $sheet = IOFactory::load($path)->getActiveSheet();
        $rows = [];

        foreach ($sheet->toArray(null, true, true, false) as $row) {
            $rows[] = array_values(array_map($this->text(...), $row));
        }

        return array_slice($rows, 1);
    }

    /**
     * One cell as text, whatever a reader handed back for it.
     */
    private function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @param list<list<string>> $rows
     */
    private function sum(array $rows): string
    {
        $total = 0;

        foreach ($rows as $row) {
            $total += (int) str_replace('.', '', $row[5]);
        }

        return number_format($total, 0, ',', '.');
    }

    /**
     * The invoiced total of the period, read straight from the database.
     */
    private function invoicedTotal(): string
    {
        $statement = FixtureDatabase::connection()->query(
            "SELECT coalesce(sum(i.total), 0)::bigint
             FROM hospital.invoice i
             JOIN hospital.encounter e ON e.id = i.encounter_id
             WHERE (e.started_at AT TIME ZONE 'Asia/Ho_Chi_Minh')::date
                   BETWEEN DATE '2026-11-01' AND DATE '2026-11-30'",
        );
        $total = $statement instanceof \PDOStatement ? $statement->fetchColumn() : 0;

        return number_format(is_scalar($total) ? (float) $total : 0.0, 0, ',', '.');
    }

    private function service(): ReportService
    {
        $formatters = new FormatterRegistry(['amount' => new VietnameseAmountFormatter()]);
        $factory = RendererService::factory();
        $fixtures = dirname(__DIR__) . '/Fixtures';
        $templates = dirname(__DIR__, 2) . '/examples/pdf/templates';

        $pdf = new PdfExporter(
            new TemplateRegistry([
                new TemplateDefinition(
                    'clinic-outpatient',
                    'php',
                    TemplateLayout::Document,
                    $templates . '/clinic.php',
                    ['gotenberg'],
                    [],
                    ['hospital-logo.png', 'hospital-cover.png'],
                ),
            ]),
            new PdfEngineRegistry([
                new GotenbergPdfEngine(RendererService::client(), $factory, $factory, RendererService::url()),
            ]),
            new PhpTemplateRenderer(),
            new AssetResolver([$fixtures . '/brand']),
        );

        return new ReportService(
            new Planner(
                new ReportRegistry([
                    new ClinicOutpatientReport(
                        FixtureDatabase::connection(),
                        new DateTimeImmutable('2026-12-06T09:00:00+07:00'),
                    ),
                ]),
                new ExporterRegistry([
                    new CsvExporter(),
                    new SpreadsheetExporter(
                        Format::XLSX,
                        new OpenSpoutEngine(),
                        new SpreadsheetOptions(sheetName: 'Khám ngoại trú'),
                    ),
                    $pdf,
                ]),
                $formatters,
                new \DateTimeZone('Asia/Ho_Chi_Minh'),
            ),
            $formatters,
        );
    }
}
