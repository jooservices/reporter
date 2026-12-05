<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Examples;

use DateTimeZone;
use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ColumnType;
use JOOservices\Reporter\Report\ReportDefinition;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Report\Source\ArrayRowSourceFactory;

/**
 * The report both example consumers export, so the two artifacts can be compared byte for byte.
 */
final readonly class DepartmentHeadcountReport implements ReportDefinition
{
    public function id(): string
    {
        return 'department-headcount';
    }

    public function plan(ReportInput $input): ReportPlan
    {
        return new ReportPlan(
            $this->id(),
            [
                new Column('department', 'Department'),
                new Column('people', 'People', ColumnType::Integer),
                new Column('payroll', 'Monthly payroll', ColumnType::Decimal),
                new Column('reviewed_at', 'Reviewed', ColumnType::Date),
            ],
            new ArrayRowSourceFactory($input->rows()),
            new DateTimeZone('Asia/Ho_Chi_Minh'),
            ['period' => $input->parameters['period'] ?? 'unknown'],
        );
    }
}
