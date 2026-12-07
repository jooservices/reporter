<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ReportDefinition;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Report\RowSourceFactory;

/**
 * A report whose source is handed in, so a test can make the rows fail and watch what the export
 * leaves behind.
 */
final readonly class FailingReport implements ReportDefinition
{
    public function __construct(private RowSourceFactory $sources)
    {
    }

    public function id(): string
    {
        return 'failing';
    }

    public function plan(ReportInput $input): ReportPlan
    {
        return new ReportPlan(
            $this->id(),
            [new Column('department', 'Khoa'), new Column('note', 'Ghi chú')],
            $this->sources,
        );
    }
}
