<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Report;

/**
 * A report type the application owns: it names itself and turns its input into a validated plan.
 * Reporter never interprets the application's data; this is the only place that does.
 */
interface ReportDefinition
{
    public function id(): string;

    public function plan(ReportInput $input): ReportPlan;
}
