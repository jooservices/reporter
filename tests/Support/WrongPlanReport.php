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
 * A definition that returns a plan belonging to another report, which planning must refuse.
 */
final readonly class WrongPlanReport implements ReportDefinition
{
    public function id(): string
    {
        return 'wrong-plan';
    }

    public function plan(ReportInput $input): ReportPlan
    {
        return new ReportPlan(
            'someone-else',
            [new Column('a', 'A')],
            new ArrayRowSourceFactory($input->rows()),
            new DateTimeZone('UTC'),
        );
    }
}
