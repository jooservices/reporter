<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Database;

use DateTimeZone;
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Exporter\Engine\Spreadsheet\OpenSpoutEngine;
use JOOservices\Reporter\Exporter\ExporterRegistry;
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
use JOOservices\Reporter\Report\RowSourceFactory;
use JOOservices\Reporter\ReportService;
use JOOservices\Reporter\Target\FileTarget;
use JOOservices\Reporter\Tests\Support\FixtureDatabase;
use JOOservices\Reporter\Tests\Support\PdoRowSourceFactory;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\TestCase;

/**
 * Spreadsheets exported from the two reference databases, checked cell by cell against the reviewed
 * SQL oracle. Opening the workbook is not the proof; the numbers inside it are.
 */
final class SpreadsheetOracleTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        FixtureDatabase::rebuild('hospital');
        FixtureDatabase::rebuild('school');
        $directory = sys_get_temp_dir() . '/jrpt-sheet-db-' . bin2hex(random_bytes(6));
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

    public function testTheHospitalWorkbookCarriesTheNetAmountPerPayerTheOracleComputed(): void
    {
        $expected = FixtureDatabase::expected('hospital');
        $path = $this->directory . '/payer-net.xlsx';

        $result = $this->export('payer-net', [
            new Column('payer', 'Người chi trả'),
            new Column('net', 'Thực thu', ColumnType::Decimal),
        ], new PdoRowSourceFactory(FixtureDatabase::connection(), <<<'SQL'
            SELECT p.name AS payer,
                   to_char(sum(CASE WHEN pay.kind = 'payment' THEN pay.amount ELSE -pay.amount END),
                           'FM999999999.00') AS net
            FROM hospital.payment pay
            JOIN hospital.invoice_allocation ia ON ia.id = pay.allocation_id
            JOIN hospital.invoice i ON i.id = ia.invoice_id
            JOIN hospital.payer p ON p.id = ia.payer_id
            WHERE (i.issued_at AT TIME ZONE 'Asia/Ho_Chi_Minh')::date
                  BETWEEN DATE '2026-11-01' AND DATE '2026-11-30'
            GROUP BY p.name
            ORDER BY p.name
            SQL), $path, Format::XLSX);

        self::assertSame(2, $result->rows->written);

        $sheet = IOFactory::load($path)->getActiveSheet();

        self::assertSame(['Người chi trả', 'Thực thu'], [
            $sheet->getCell('A1')->getFormattedValue(),
            $sheet->getCell('B1')->getFormattedValue(),
        ]);
        self::assertSame(
            $expected['net_by_payer|Bảo hiểm Y tế Quốc gia'],
            $sheet->getCell('B2')->getFormattedValue(),
        );
        self::assertSame(
            $expected['net_by_payer|Người bệnh tự chi trả'],
            $sheet->getCell('B3')->getFormattedValue(),
        );
        self::assertSame('Bảo hiểm Y tế Quốc gia', $sheet->getCell('A2')->getFormattedValue());
    }

    public function testTheSchoolWorkbookCarriesTheAttendanceTheOracleComputed(): void
    {
        $expected = FixtureDatabase::expected('school');
        $path = $this->directory . '/attendance.ods';

        $result = $this->export('attendance', [
            new Column('measure', 'Chỉ tiêu'),
            new Column('value', 'Giá trị', ColumnType::Integer),
        ], new PdoRowSourceFactory(FixtureDatabase::connection(), <<<'SQL'
            SELECT 'attendance_denominator' AS measure, count(*)::int AS value
            FROM school.attendance a
            JOIN school.enrollment e ON e.id = a.enrollment_id
            JOIN school.class cl ON cl.id = e.class_id
            WHERE cl.term_id = 2
            UNION ALL
            SELECT 'attendance_present', count(*)::int
            FROM school.attendance a
            JOIN school.enrollment e ON e.id = a.enrollment_id
            JOIN school.class cl ON cl.id = e.class_id
            WHERE cl.term_id = 2 AND a.status = 'present'
            ORDER BY 1
            SQL), $path, Format::ODS);

        self::assertSame(2, $result->rows->written);

        $sheet = IOFactory::load($path)->getActiveSheet();

        self::assertSame((int) $expected['attendance_denominator|all'], $sheet->getCell('B2')->getValue());
        self::assertSame((int) $expected['attendance_present|all'], $sheet->getCell('B3')->getValue());
    }

    /**
     * @param list<Column> $columns
     */
    private function export(
        string $reportId,
        array $columns,
        RowSourceFactory $sources,
        string $path,
        string $format,
    ): \JOOservices\Reporter\ExportResult {
        $definition = new class ($reportId, $columns, $sources) implements ReportDefinition {
            /**
             * @param list<Column> $columns
             */
            public function __construct(
                private readonly string $reportId,
                private readonly array $columns,
                private readonly RowSourceFactory $sources,
            ) {
            }

            public function id(): string
            {
                return $this->reportId;
            }

            public function plan(ReportInput $input): ReportPlan
            {
                return new ReportPlan(
                    $this->reportId,
                    $this->columns,
                    $this->sources,
                    new DateTimeZone('Asia/Ho_Chi_Minh'),
                );
            }
        };

        $formatters = new FormatterRegistry();
        $service = new ReportService(
            new Planner(
                new ReportRegistry([$definition]),
                new ExporterRegistry([
                    new SpreadsheetExporter(
                        $format,
                        new OpenSpoutEngine(),
                        new SpreadsheetOptions(sheetName: 'Báo cáo'),
                    ),
                ]),
                $formatters,
                new DateTimeZone('Asia/Ho_Chi_Minh'),
            ),
            $formatters,
        );

        return $service->export(
            new ExportRequest($reportId, ReportInput::ofRows([]), $format),
            new FileTarget($path),
            new ExportControl(),
        );
    }
}
