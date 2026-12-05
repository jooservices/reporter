<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Examples;

use DateTimeZone;
use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ColumnType;
use JOOservices\Reporter\Report\ReportDefinition;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Report\RowSourceFactory;

/**
 * The outpatient encounters of the reporting period, read from a cursor.
 */
final readonly class DepartmentEncountersReport implements ReportDefinition
{
    public function __construct(private RowSourceFactory $sources)
    {
    }

    public function id(): string
    {
        return 'department-encounters';
    }

    public function plan(ReportInput $input): ReportPlan
    {
        return new ReportPlan(
            $this->id(),
            [
                new Column('department', 'Khoa'),
                new Column('patient', 'Mã bệnh nhân'),
                new Column('started_on', 'Ngày khám', ColumnType::Text),
                new Column('invoiced', 'Hóa đơn', ColumnType::Decimal),
            ],
            $this->sources,
            new DateTimeZone('Asia/Ho_Chi_Minh'),
            ['period' => '2026-11'],
        );
    }
}
