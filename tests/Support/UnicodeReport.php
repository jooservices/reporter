<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use DateTimeZone;
use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ColumnType;
use JOOservices\Reporter\Report\ReportDefinition;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Report\Source\ArrayRowSourceFactory;

/**
 * A report whose values carry the things that break a CSV writer: quotes, the delimiter, newlines,
 * diacritics, CJK text and a value a spreadsheet would evaluate.
 */
final readonly class UnicodeReport implements ReportDefinition
{
    public function id(): string
    {
        return 'unicode';
    }

    public function plan(ReportInput $input): ReportPlan
    {
        return new ReportPlan(
            $this->id(),
            [
                new Column('department', 'Khoa, phòng'),
                new Column('note', 'Ghi chú'),
                new Column('people', 'Số người', ColumnType::Integer),
            ],
            new ArrayRowSourceFactory($input->rows()),
            new DateTimeZone('Asia/Ho_Chi_Minh'),
        );
    }
}
