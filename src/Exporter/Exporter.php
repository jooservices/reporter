<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter;

use JOOservices\Reporter\Capability\Capability;
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Target\Target;

/**
 * Encodes a plan's rows into one format. An exporter owns encoding rules only: it does not decide
 * what the data means and does not choose where the artifact finally lives.
 */
interface Exporter
{
    public function formatId(): string;

    /**
     * @return list<Capability>
     */
    public function capabilities(): array;

    public function export(
        ReportPlan $plan,
        Target $target,
        FormatterRegistry $formatters,
        ExportControl $control,
    ): ExportOutcome;
}
