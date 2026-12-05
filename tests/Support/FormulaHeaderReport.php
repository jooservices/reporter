<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use DateTimeZone;
use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ReportDefinition;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Report\Source\ArrayRowSourceFactory;

/**
 * A report whose own headers start with characters a spreadsheet would evaluate. Headers come from
 * the report, not from the data, so they must be written exactly as declared.
 */
final readonly class FormulaHeaderReport implements ReportDefinition
{
    public function id(): string
    {
        return 'formula-header';
    }

    public function plan(ReportInput $input): ReportPlan
    {
        return new ReportPlan(
            $this->id(),
            [new Column('a', '=total'), new Column('b', '-delta')],
            new ArrayRowSourceFactory($input->rows()),
            new DateTimeZone('UTC'),
        );
    }
}
