<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use DateTimeZone;
use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ColumnType;
use JOOservices\Reporter\Report\ReportDefinition;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Report\RowSourceFactory;
use JOOservices\Reporter\Report\Source\ArrayRowSourceFactory;

/**
 * The report the PDF fixtures are drawn from: one row per script the fixtures cover, with the
 * variables both layouts expect.
 */
final readonly class PdfReport implements ReportDefinition
{
    public function __construct(
        private string $title = 'Báo cáo khám ngoại trú',
        private ?RowSourceFactory $sources = null,
    ) {
    }

    public function id(): string
    {
        return 'outpatient-pdf';
    }

    public function plan(ReportInput $input): ReportPlan
    {
        $rows = [];

        foreach (Languages::rows() as $row) {
            $rows[] = [
                'department' => $row['department'],
                'note' => $row['note'],
                'visits' => $row['visits'],
                'revenue' => $row['revenue'],
            ];
        }

        return new ReportPlan(
            $this->id(),
            [
                new Column('department', 'Khoa / Department'),
                new Column('note', 'Ghi chú / Note'),
                new Column('visits', 'Lượt khám', ColumnType::Integer),
                new Column('revenue', 'Doanh thu', ColumnType::Decimal),
            ],
            $this->sources ?? new ArrayRowSourceFactory($rows),
            new DateTimeZone('Asia/Ho_Chi_Minh'),
            [
                'title' => $this->title,
                'organisation' => 'Phòng khám Đa khoa An Khang',
                'period' => 'Tháng 11 năm 2026',
                'summary' => 'Tổng hợp lượt khám ngoại trú theo khoa trong kỳ báo cáo.',
                'method' => 'Số liệu lấy từ hệ thống bệnh án điện tử; số dòng của báo cáo',
                'total_label' => 'Tổng số dòng',
            ],
        );
    }
}
