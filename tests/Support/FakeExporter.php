<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use JOOservices\Reporter\Capability\Capability;
use JOOservices\Reporter\Diagnostics\RowCounts;
use JOOservices\Reporter\Exporter\ExportOutcome;
use JOOservices\Reporter\Exporter\Exporter;
use JOOservices\Reporter\Files\FileResult;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Target\Target;
use RuntimeException;
use Throwable;

/**
 * An exporter that satisfies the contract without touching an external service. It records the rows
 * it was given so a test can assert what the service really passed through.
 */
final class FakeExporter implements Exporter
{
    /** @var list<list<string|int|bool|null>> */
    public array $rows = [];

    /** @var list<string> */
    public array $headers = [];

    /**
     * @param list<Capability> $capabilities
     */
    public function __construct(
        private readonly string $formatId = 'fake',
        private readonly array $capabilities = [Capability::Streaming],
        private readonly ?Throwable $failure = null,
        private readonly int $sanitizedCells = 0,
    ) {
    }

    public function formatId(): string
    {
        return $this->formatId;
    }

    /**
     * @return list<Capability>
     */
    public function capabilities(): array
    {
        return $this->capabilities;
    }

    public function export(ReportPlan $plan, Target $target, FormatterRegistry $formatters): ExportOutcome
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }

        $source = $plan->rowSource->create();
        $this->headers = $plan->headers();
        $written = 0;

        try {
            foreach ($source->open() as $row) {
                $values = $plan->normalizeRow($row);

                foreach ($plan->columns as $index => $column) {
                    if ($column->formatterId !== null) {
                        $values[$index] = $formatters->get($column->formatterId)->format($values[$index]);
                    }
                }

                $this->rows[] = array_values($values);
                ++$written;
            }
        } finally {
            $source->close();
        }

        if ($target->describe() === 'unwritable') {
            throw new RuntimeException('the fake target refused the write');
        }

        return new ExportOutcome(
            new FileResult($target->describe(), $written * 16, 'application/x-fake'),
            new RowCounts(read: $written, accepted: $written, written: $written),
            $this->sanitizedCells,
        );
    }
}
