<?php

declare(strict_types=1);

namespace JOOservices\Reporter;

use JOOservices\Reporter\Exporter\Exporter;
use JOOservices\Reporter\Report\ReportPlan;

/**
 * A validated plan together with the exporter that will write it.
 */
final readonly class PlannedExport
{
    public function __construct(public ReportPlan $plan, public Exporter $exporter)
    {
    }
}
