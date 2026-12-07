<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ReportDefinition;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Report\Source\ArrayRowSourceFactory;

/**
 * The smallest report that exports: two text columns and the rows it was handed. It names no
 * timezone, so a test can see which one the caller's wiring supplied.
 */
final readonly class SimpleReport implements ReportDefinition
{
    public function id(): string
    {
        return 'simple';
    }

    public function plan(ReportInput $input): ReportPlan
    {
        return new ReportPlan(
            $this->id(),
            [new Column('a', 'A'), new Column('b', 'B')],
            new ArrayRowSourceFactory($input->rows()),
        );
    }
}
