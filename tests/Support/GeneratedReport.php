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

/**
 * A report whose rows are made up on the spot, as many as its parameters ask for: no database, no
 * file, nothing to warm up, so what a measurement sees is the export itself.
 */
final readonly class GeneratedReport implements ReportDefinition
{
    public function id(): string
    {
        return 'generated';
    }

    public function plan(ReportInput $input): ReportPlan
    {
        $rows = $input->parameters['rows'] ?? 1_000;

        return new ReportPlan(
            $this->id(),
            [
                new Column('department', 'Khoa'),
                new Column('patient', 'Mã bệnh nhân'),
                new Column('visits', 'Lượt', ColumnType::Integer),
                new Column('invoiced', 'Hóa đơn', ColumnType::Decimal),
            ],
            new GeneratedRowSourceFactory(is_numeric($rows) ? (int) $rows : 1_000),
            new DateTimeZone('Asia/Ho_Chi_Minh'),
        );
    }
}
