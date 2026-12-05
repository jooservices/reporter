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
 * An application report built from rows the caller already has.
 */
final readonly class InvoiceTotalsReport implements ReportDefinition
{
    public function __construct(private string $timezone = 'Asia/Ho_Chi_Minh')
    {
    }

    public function id(): string
    {
        return 'invoice-totals';
    }

    public function plan(ReportInput $input): ReportPlan
    {
        return new ReportPlan(
            $this->id(),
            [
                new Column('number', 'Invoice'),
                new Column('issued_at', 'Issued', ColumnType::Date),
                new Column('net_amount', 'Net amount', ColumnType::Decimal),
                new Column('settled', 'Settled', ColumnType::Boolean),
            ],
            new ArrayRowSourceFactory($input->rows()),
            new DateTimeZone($this->timezone),
            ['period' => $input->parameters['period'] ?? 'unknown'],
        );
    }
}
