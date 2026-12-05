<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Fixtures\Golden;

use DateTimeImmutable;
use DateTimeZone;
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Exporter\Engine\Spreadsheet\OpenSpoutEngine;
use JOOservices\Reporter\Exporter\Format\Spreadsheet\SpreadsheetExporter;
use JOOservices\Reporter\Exporter\Format\Spreadsheet\SpreadsheetOptions;
use JOOservices\Reporter\Files\TemporaryFile;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ColumnType;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Report\Source\ArrayRowSourceFactory;
use JOOservices\Reporter\Tests\Support\Languages;
use JOOservices\Reporter\Target\FileTarget;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;

/**
 * The one report the golden spreadsheet fixtures are made of: typed columns, Vietnamese and CJK text,
 * a value a spreadsheet would evaluate, an empty value and a boundary date.
 */
final class GoldenReport
{
    /**
     * @return array<string, array<string, array{value: scalar|null, type: string, formatted: string}>>
     */
    public static function record(): array
    {
        $recorded = [];

        foreach ([Format::XLSX, Format::ODS] as $format) {
            $path = TemporaryFile::path('reporter-golden-');

            (new SpreadsheetExporter(
                $format,
                new OpenSpoutEngine(),
                new SpreadsheetOptions(sheetName: 'Báo cáo'),
            ))->export(self::plan(), new FileTarget($path), new FormatterRegistry(), new ExportControl());

            $sheet = IOFactory::load($path)->getActiveSheet();
            $cells = [];

            foreach ($sheet->getRowIterator() as $row) {
                foreach ($row->getCellIterator() as $cell) {
                    $value = $cell->getValue();
                    $cells[$cell->getCoordinate()] = [
                        'value' => match (true) {
                            $value === null, is_scalar($value) => $value,
                            $value instanceof RichText => $value->getPlainText(),
                            default => get_debug_type($value),
                        },
                        'type' => $cell->getDataType(),
                        'formatted' => $cell->getFormattedValue(),
                    ];
                }
            }

            $recorded[$format] = $cells;
            unlink($path);
        }

        return $recorded;
    }

    /**
     * One row per script the fixtures cover, plus the three rows that carry the awkward values: a
     * local-midnight boundary either side of it, an empty amount, a negative count, a small decimal
     * and a value a spreadsheet would evaluate.
     *
     * @return list<array<string, mixed>>
     */
    private static function rows(): array
    {
        $rows = [];
        $boundary = new DateTimeImmutable('2026-11-30T23:30:00+07:00');

        foreach (Languages::rows() as $row) {
            $rows[] = [
                'department' => $row['department'],
                'visits' => $row['visits'],
                'revenue' => $row['revenue'],
                'closed_on' => $boundary,
                'settled' => true,
            ];
        }

        $rows[] = [
            'department' => 'Edge: empty amount',
            'visits' => 0,
            'revenue' => null,
            'closed_on' => new DateTimeImmutable('2026-12-01T00:30:00+07:00'),
            'settled' => false,
        ];
        $rows[] = [
            'department' => '=SUM(A1:A2)',
            'visits' => -7,
            'revenue' => '0.05',
            'closed_on' => new DateTimeImmutable('2026-11-01T00:00:00+07:00'),
            'settled' => false,
        ];

        return $rows;
    }

    public static function plan(): ReportPlan
    {
        return new ReportPlan(
            'golden',
            [
                new Column('department', 'Khoa'),
                new Column('visits', 'Lượt khám', ColumnType::Integer),
                new Column('revenue', 'Doanh thu', ColumnType::Decimal),
                new Column('closed_on', 'Ngày chốt', ColumnType::Date),
                new Column('settled', 'Quyết toán', ColumnType::Boolean),
            ],
            new ArrayRowSourceFactory(self::rows()),
            new DateTimeZone('Asia/Ho_Chi_Minh'),
            ['period' => '2026-11'],
        );
    }
}
