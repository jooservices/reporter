<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter\Format\Jsonl;

use JOOservices\Reporter\Capability\Capability;
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Diagnostics\RowCounts;
use JOOservices\Reporter\Exception\MappingException;
use JOOservices\Reporter\Exception\StoreException;
use JOOservices\Reporter\Exporter\ExportOutcome;
use JOOservices\Reporter\Exporter\Exporter;
use JOOservices\Reporter\Files\Sink\SinkFactory;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Target\Target;
use JsonException;
use Throwable;

/**
 * Writes a report as JSON Lines: one object per row, keyed by column, written as it arrives. There
 * is no header row and no document wrapper, so the output stays append-only and a reader can start
 * before the export has finished.
 */
final readonly class JsonlExporter implements Exporter
{
    public function __construct(
        private JsonlOptions $options = new JsonlOptions(),
        private SinkFactory $sinks = new SinkFactory(),
    ) {
    }

    public function formatId(): string
    {
        return Format::JSONL;
    }

    /**
     * @return list<Capability>
     */
    public function capabilities(): array
    {
        return [Capability::Streaming];
    }

    public function export(
        ReportPlan $plan,
        Target $target,
        FormatterRegistry $formatters,
        ExportControl $control,
    ): ExportOutcome {
        $sink = $this->sinks->for($target);
        $stream = $sink->open();
        $source = $plan->rowSource->create();
        $bytes = 0;
        $read = 0;
        $written = 0;

        try {
            foreach ($source->open() as $row) {
                ++$read;
                $control->guard($read, $bytes);
                $bytes += $this->write($stream, $this->line($plan, $row, $formatters));
                ++$written;
            }
        } catch (Throwable $failure) {
            $source->close();
            $sink->discard();

            throw $failure;
        }

        $source->close();

        return new ExportOutcome(
            $sink->finish($bytes, 'application/x-ndjson; charset=utf-8'),
            new RowCounts(read: $read, accepted: $written, written: $written),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function line(ReportPlan $plan, array $row, FormatterRegistry $formatters): string
    {
        $values = $plan->presentRow($row, $formatters);
        $object = [];

        foreach ($plan->columns as $index => $column) {
            $value = $values[$index];

            if ($value === null && $this->options->skipNulls) {
                continue;
            }

            $object[$column->key] = $value;
        }

        try {
            return json_encode($object, $this->options->flags()) . "\n";
        } catch (JsonException $failure) {
            throw new MappingException('A row cannot be written as JSON.', [
                'report' => $plan->reportId,
                'reason' => $failure->getMessage(),
            ], $failure);
        }
    }

    /**
     * @param resource $stream
     */
    private function write($stream, string $bytes): int
    {
        $written = fwrite($stream, $bytes);

        if ($written === false) {
            throw new StoreException('The destination stopped accepting bytes.', ['bytes' => strlen($bytes)]);
        }

        return $written;
    }
}
