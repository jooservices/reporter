<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Integration;

use DateTimeZone;
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Exporter\Engine\Spreadsheet\OpenSpoutEngine;
use JOOservices\Reporter\Exporter\ExporterRegistry;
use JOOservices\Reporter\Exporter\Format\Csv\CsvExporter;
use JOOservices\Reporter\Exporter\Format\Jsonl\JsonlExporter;
use JOOservices\Reporter\Exporter\Format\Spreadsheet\SpreadsheetExporter;
use JOOservices\Reporter\Exporter\Format\Spreadsheet\SpreadsheetOptions;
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
use JOOservices\Reporter\Report\Source\ArrayRowSourceFactory;
use JOOservices\Reporter\ReportService;
use JOOservices\Reporter\Target\FileTarget;
use JOOservices\Reporter\Tests\Support\Languages;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every format must give back exactly what it was given, in every script the fixtures cover: Latin
 * with and without diacritics, simplified and traditional Chinese, Japanese, Korean, Arabic and
 * Hebrew (right to left), Thai and Devanagari (shaping and combining marks), Cyrillic and Greek.
 */
final class MultilingualArtifactTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $directory = sys_get_temp_dir() . '/jrpt-lang-' . bin2hex(random_bytes(6));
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

    public function testCsvGivesBackEveryScriptUnchanged(): void
    {
        $path = $this->directory . '/languages.csv';
        $result = $this->service(new CsvExporter(), Format::CSV)->export(
            $this->request(Format::CSV),
            new FileTarget($path),
            new ExportControl(),
        );

        self::assertSame(count(Languages::rows()), $result->rows->written);

        $handle = fopen($path, 'rb');
        self::assertIsResource($handle);
        $rows = [];

        while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $rows[(string) $row[0]] = $row;
        }

        fclose($handle);

        foreach (Languages::rows() as $tag => $expected) {
            self::assertArrayHasKey($tag, $rows, $tag . ' is missing from the CSV');
            self::assertSame($expected['department'], $rows[$tag][1], $tag . ': the label changed');
            self::assertSame($expected['note'], $rows[$tag][2], $tag . ': the note changed');
            self::assertSame((string) $expected['visits'], $rows[$tag][3]);
            self::assertSame($expected['revenue'], $rows[$tag][4]);
        }
    }

    public function testJsonLinesGivesBackEveryScriptUnchangedAndUnescaped(): void
    {
        $path = $this->directory . '/languages.jsonl';
        $this->service(new JsonlExporter(), Format::JSONL)->export(
            $this->request(Format::JSONL),
            new FileTarget($path),
            new ExportControl(),
        );

        $raw = (string) file_get_contents($path);
        $decoded = [];

        foreach (explode("\n", trim($raw)) as $line) {
            /** @var array{language: string, department: string, note: string, visits: int, revenue: string} $row */
            $row = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            $decoded[$row['language']] = $row;
        }

        foreach (Languages::rows() as $tag => $expected) {
            self::assertSame($expected['department'], $decoded[$tag]['department'], $tag);
            self::assertSame($expected['note'], $decoded[$tag]['note'], $tag);
            self::assertSame($expected['visits'], $decoded[$tag]['visits'], $tag . ': a number stays a number');
            self::assertStringContainsString(
                $expected['department'],
                $raw,
                $tag . ': the bytes are in the file, not an escape sequence',
            );
        }
    }

    #[DataProvider('spreadsheetFormats')]
    public function testASpreadsheetReaderRecoversEveryScript(string $format): void
    {
        $path = $this->directory . '/languages.' . $format;
        $exporter = new SpreadsheetExporter(
            $format,
            new OpenSpoutEngine(),
            new SpreadsheetOptions(sheetName: 'Ngôn ngữ'),
        );

        $this->service($exporter, $format)->export(
            $this->request($format),
            new FileTarget($path),
            new ExportControl(),
        );

        $sheet = IOFactory::load($path)->getActiveSheet();
        $read = [];

        foreach ($sheet->getRowIterator(2) as $row) {
            $index = $row->getRowIndex();
            $read[$sheet->getCell('A' . $index)->getFormattedValue()] = [
                $sheet->getCell('B' . $index)->getFormattedValue(),
                $sheet->getCell('C' . $index)->getFormattedValue(),
                $sheet->getCell('D' . $index)->getValue(),
            ];
        }

        foreach (Languages::rows() as $tag => $expected) {
            self::assertArrayHasKey($tag, $read, $format . ': ' . $tag . ' is missing');
            self::assertSame($expected['department'], $read[$tag][0], $format . ': ' . $tag);
            self::assertSame($expected['note'], $read[$tag][1], $format . ': ' . $tag);
            self::assertSame($expected['visits'], $read[$tag][2], $format . ': ' . $tag . ' lost its number');
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function spreadsheetFormats(): iterable
    {
        yield 'xlsx' => [Format::XLSX];
        yield 'ods' => [Format::ODS];
    }

    private function request(string $format): ExportRequest
    {
        return new ExportRequest('languages', ReportInput::ofRows([]), $format);
    }

    private function service(object $exporter, string $format): ReportService
    {
        $definition = new class implements ReportDefinition {
            public function id(): string
            {
                return 'languages';
            }

            public function plan(ReportInput $input): ReportPlan
            {
                return new ReportPlan(
                    'languages',
                    [
                        new Column('language', 'Language'),
                        new Column('department', 'Department'),
                        new Column('note', 'Note'),
                        new Column('visits', 'Visits', ColumnType::Integer),
                        new Column('revenue', 'Revenue', ColumnType::Decimal),
                    ],
                    new ArrayRowSourceFactory(array_values(Languages::rows())),
                    new DateTimeZone('Asia/Ho_Chi_Minh'),
                );
            }
        };

        $formatters = new FormatterRegistry();

        /** @var \JOOservices\Reporter\Exporter\Exporter $exporter */
        return new ReportService(
            new Planner(
                new ReportRegistry([$definition]),
                new ExporterRegistry([$exporter]),
                $formatters,
                new DateTimeZone('Asia/Ho_Chi_Minh'),
            ),
            $formatters,
        );
    }
}
