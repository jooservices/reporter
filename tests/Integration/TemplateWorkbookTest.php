<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use JOOservices\Reporter\Capability\Capability;
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Exception\CapabilityException;
use JOOservices\Reporter\Exporter\Engine\Workbook\PhpSpreadsheetTemplateEngine;
use JOOservices\Reporter\Exporter\Format\Spreadsheet\TemplateWorkbookExporter;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ColumnType;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Report\Source\ArrayRowSourceFactory;
use JOOservices\Reporter\Target\FileTarget;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\TestCase;

/**
 * The designed workbook keeps its design: the template's styles, merged title, column widths and
 * logo survive the export, the variables are filled, and the rows land in the declared row area.
 */
final class TemplateWorkbookTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $directory = sys_get_temp_dir() . '/jrpt-template-' . bin2hex(random_bytes(6));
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

    public function testTheFilledWorkbookKeepsTheDesignAndCarriesTheRows(): void
    {
        $path = $this->directory . '/outpatient.xlsx';
        $exporter = new TemplateWorkbookExporter(new PhpSpreadsheetTemplateEngine(), $this->template());

        self::assertSame(Format::XLSX, $exporter->formatId());
        self::assertSame(
            [Capability::Templates, Capability::Assets, Capability::SeekableTargetRequired],
            $exporter->capabilities(),
        );

        $outcome = $exporter->export(
            $this->plan(),
            new FileTarget($path),
            new FormatterRegistry(),
            new ExportControl(),
        );

        self::assertSame(2, $outcome->rows->written);
        self::assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $outcome->file->contentType,
        );

        $sheet = IOFactory::load($path)->getActiveSheet();

        self::assertSame('Báo cáo', $sheet->getTitle(), 'the designer named the sheet');
        self::assertSame('BÁO CÁO KHÁM NGOẠI TRÚ', $sheet->getCell('A1')->getFormattedValue());
        self::assertTrue($sheet->getStyle('A1')->getFont()->getBold(), 'the title keeps its style');
        self::assertSame(16.0, $sheet->getStyle('A1')->getFont()->getSize());
        self::assertSame(['A1:D1'], array_values(array_map(
            static fn (string $range): string => $range,
            $sheet->getMergeCells(),
        )), 'the merged title survives');
        self::assertSame(28.0, $sheet->getColumnDimension('A')->getWidth(), 'column widths survive');
        self::assertSame('DCE6F1', $sheet->getStyle('A5')->getFill()->getStartColor()->getRGB());
        self::assertCount(1, $sheet->getDrawingCollection(), 'the logo is still in the workbook');

        self::assertSame('2026-11', $sheet->getCell('B2')->getFormattedValue(), 'the period variable is filled');
        self::assertSame('Asia/Ho_Chi_Minh', $sheet->getCell('B3')->getFormattedValue());
        self::assertSame('Nội tổng hợp', $sheet->getCell('A6')->getFormattedValue(), 'the rows start at the marker');
        self::assertSame('BN-0001', $sheet->getCell('B6')->getFormattedValue());
        self::assertSame('2026-11-30', $sheet->getCell('C6')->getFormattedValue());
        self::assertSame('250000.00', $sheet->getCell('D6')->getFormattedValue());
        self::assertSame(3, $sheet->getCell('E6')->getValue(), 'a typed number stays a number');
        self::assertTrue($sheet->getCell('F6')->getValue(), 'a boolean stays a boolean');
        self::assertSame('北京办公室', $sheet->getCell('A7')->getFormattedValue());
        self::assertSame("'=1+1", $sheet->getCell('B7')->getFormattedValue(), 'an untrusted value stays text');
        self::assertSame(1, $outcome->sanitizedCells);
    }

    public function testAnEmptyReportLeavesTheRowMarkerCleared(): void
    {
        $path = $this->directory . '/empty.xlsx';

        $outcome = (new TemplateWorkbookExporter(new PhpSpreadsheetTemplateEngine(), $this->template()))->export(
            $this->plan(new ArrayRowSourceFactory([])),
            new FileTarget($path),
            new FormatterRegistry(),
            new ExportControl(),
        );

        self::assertSame(0, $outcome->rows->written);

        $sheet = IOFactory::load($path)->getActiveSheet();

        self::assertSame('', $sheet->getCell('A6')->getFormattedValue(), 'the marker is gone, not printed');
        self::assertSame('2026-11', $sheet->getCell('B2')->getFormattedValue(), 'the variables are still filled');
    }

    public function testRefusesATemplateThatDoesNotExistBeforeReadingAnyRow(): void
    {
        $sources = new ArrayRowSourceFactory([]);

        try {
            (new TemplateWorkbookExporter(
                new PhpSpreadsheetTemplateEngine(),
                $this->directory . '/missing.xlsx',
            ))->export(
                $this->plan($sources),
                new FileTarget($this->directory . '/out.xlsx'),
                new FormatterRegistry(),
                new ExportControl(),
            );
            self::fail('a template that does not exist cannot be filled');
        } catch (CapabilityException $failure) {
            self::assertSame('The template workbook does not exist.', $failure->getMessage());
            self::assertSame([], glob($this->directory . '/*') ?: []);
        }
    }

    private function template(): string
    {
        return dirname(__DIR__) . '/Fixtures/templates/outpatient.xlsx';
    }

    private function plan(?ArrayRowSourceFactory $sources = null): ReportPlan
    {
        return new ReportPlan(
            'outpatient',
            [
                new Column('department', 'Khoa'),
                new Column('patient', 'Mã bệnh nhân'),
                new Column('started_on', 'Ngày khám', ColumnType::Date),
                new Column('invoiced', 'Hóa đơn', ColumnType::Decimal),
                new Column('visits', 'Lượt', ColumnType::Integer),
                new Column('settled', 'Đã quyết toán', ColumnType::Boolean),
            ],
            $sources ?? new ArrayRowSourceFactory([
                [
                    'department' => 'Nội tổng hợp',
                    'patient' => 'BN-0001',
                    'started_on' => new DateTimeImmutable('2026-11-30T10:00:00+07:00'),
                    'invoiced' => '250000.00',
                    'visits' => 3,
                    'settled' => true,
                ],
                [
                    'department' => '北京办公室',
                    'patient' => '=1+1',
                    'started_on' => new DateTimeImmutable('2026-11-18T10:00:00+07:00'),
                    'invoiced' => '420000.00',
                    'visits' => 1,
                    'settled' => false,
                ],
            ]),
            new DateTimeZone('Asia/Ho_Chi_Minh'),
            ['period' => '2026-11'],
        );
    }
}
