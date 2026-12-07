<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Exporter\Engine\Spreadsheet\OpenSpoutEngine;
use JOOservices\Reporter\Exporter\ExporterRegistry;
use JOOservices\Reporter\Exporter\Format\Spreadsheet\SheetPresentation;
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
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Real workbooks, read back by a library other than the one that wrote them: OpenSpout writes, and
 * PhpSpreadsheet is the independent reader that says what a spreadsheet application would see.
 */
final class SpreadsheetArtifactTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $directory = sys_get_temp_dir() . '/jrpt-sheet-' . bin2hex(random_bytes(6));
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

    #[DataProvider('formats')]
    public function testAnIndependentReaderRecoversTheColumnsTypesAndUnicodeValues(string $format): void
    {
        $path = $this->directory . '/clinic.' . $format;

        $result = $this->service($format)->export(
            new ExportRequest('clinic', ReportInput::ofRows([]), $format),
            new FileTarget($path),
            new ExportControl(),
        );

        self::assertFileExists($path);
        self::assertSame(2, $result->rows->written);
        self::assertSame(filesize($path), $result->file->bytes);
        self::assertSame(hash_file('sha256', $path), $result->file->checksum);

        $sheet = IOFactory::load($path)->getActiveSheet();

        self::assertSame('Khám ngoại trú', $sheet->getTitle());
        self::assertSame(
            ['Khoa', 'Lượt khám', 'Doanh thu', 'Ngày chốt', 'Đã quyết toán'],
            [
                $sheet->getCell('A1')->getFormattedValue(),
                $sheet->getCell('B1')->getFormattedValue(),
                $sheet->getCell('C1')->getFormattedValue(),
                $sheet->getCell('D1')->getFormattedValue(),
                $sheet->getCell('E1')->getFormattedValue(),
            ],
        );
        self::assertSame('Nội tổng hợp', $sheet->getCell('A2')->getFormattedValue());
        self::assertSame(412, $sheet->getCell('B2')->getValue(), 'a count stays a number');
        self::assertSame('184500.00', $sheet->getCell('C2')->getFormattedValue(), 'a decimal keeps its digits');
        self::assertSame('2026-11-30', $sheet->getCell('D2')->getFormattedValue());
        self::assertTrue($sheet->getCell('E2')->getValue(), 'a boolean stays a boolean');
        self::assertSame('北京办公室', $sheet->getCell('A3')->getFormattedValue());
        self::assertNull($sheet->getCell('C3')->getValue(), 'a null column stays empty');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function formats(): iterable
    {
        yield 'xlsx' => [Format::XLSX];
        yield 'ods' => [Format::ODS];
    }

    private function service(string $format, ?SpreadsheetOptions $options = null): ReportService
    {
        $definition = new class implements ReportDefinition {
            public function id(): string
            {
                return 'clinic';
            }

            public function plan(ReportInput $input): ReportPlan
            {
                return new ReportPlan(
                    'clinic',
                    [
                        new Column('department', 'Khoa'),
                        new Column('visits', 'Lượt khám', ColumnType::Integer),
                        new Column('revenue', 'Doanh thu', ColumnType::Decimal),
                        new Column('closed_on', 'Ngày chốt', ColumnType::Date),
                        new Column('settled', 'Đã quyết toán', ColumnType::Boolean),
                    ],
                    new ArrayRowSourceFactory([
                        [
                            'department' => 'Nội tổng hợp',
                            'visits' => 412,
                            'revenue' => '184500.00',
                            'closed_on' => new DateTimeImmutable('2026-11-30T12:00:00+07:00'),
                            'settled' => true,
                        ],
                        [
                            'department' => '北京办公室',
                            'visits' => 97,
                            'revenue' => null,
                            'closed_on' => new DateTimeImmutable('2026-11-30T12:00:00+07:00'),
                            'settled' => false,
                        ],
                    ]),
                    new DateTimeZone('Asia/Ho_Chi_Minh'),
                );
            }
        };

        $formatters = new FormatterRegistry();

        return new ReportService(
            new Planner(
                new ReportRegistry([$definition]),
                new ExporterRegistry([
                    new SpreadsheetExporter(
                        $format,
                        new OpenSpoutEngine(),
                        $options ?? new SpreadsheetOptions(sheetName: 'Khám ngoại trú'),
                    ),
                ]),
                $formatters,
                new DateTimeZone('Asia/Ho_Chi_Minh'),
            ),
            $formatters,
        );
    }

    public function testAnIndependentReaderSeesTheFrozenHeaderTheWidthsAndTheTotal(): void
    {
        $path = $this->directory . '/presented.xlsx';

        $this->service(Format::XLSX, new SpreadsheetOptions(
            sheetName: 'Khám ngoại trú',
            presentation: new SheetPresentation([1 => 36.0, 2 => 12.0], freezeHeader: true),
            totalsLabel: 'Tổng',
        ))->export(
            new ExportRequest('clinic', ReportInput::ofRows([]), Format::XLSX),
            new FileTarget($path),
            new ExportControl(),
        );

        $sheet = IOFactory::load($path)->getActiveSheet();

        self::assertSame('A2', $sheet->getFreezePane(), 'the header row stays in view');
        self::assertSame(36.0, $sheet->getColumnDimension('A')->getWidth());
        self::assertSame(12.0, $sheet->getColumnDimension('B')->getWidth());
        self::assertSame('Tổng', $sheet->getCell('A4')->getFormattedValue());
        self::assertSame('509', $sheet->getCell('B4')->getFormattedValue(), 'the visits add up: 412 plus 97');
        self::assertSame('184500.00', $sheet->getCell('C4')->getFormattedValue(), 'and so does the money');
    }
}
