<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter\Format\Csv;

use JOOservices\Reporter\Capability\Capability;
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Diagnostics\RowCounts;
use JOOservices\Reporter\Exception\StoreException;
use JOOservices\Reporter\Exporter\CellPolicy;
use JOOservices\Reporter\Exporter\ExportOutcome;
use JOOservices\Reporter\Exporter\Exporter;
use JOOservices\Reporter\Files\Sink\SinkFactory;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Target\Target;
use Throwable;

/**
 * Writes a report as CSV, one row at a time: the rows are never collected, so the memory the export
 * needs does not grow with the report. A failure closes the row source, discards what was staged and
 * leaves no published artifact.
 */
final readonly class CsvExporter implements Exporter
{
    public function __construct(
        private CsvOptions $options = new CsvOptions(),
        private SinkFactory $sinks = new SinkFactory(),
    ) {
    }

    public function formatId(): string
    {
        return Format::CSV;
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
        $cells = new CellPolicy($this->options->sanitizeFormulas);
        $sink = $this->sinks->for($target);
        $stream = $sink->open();
        $source = $plan->rowSource->create();
        $read = 0;
        $written = 0;

        try {
            $bytes = $this->write($stream, $this->preamble() . $this->row($plan->headers(), new CellPolicy(false)));

            foreach ($source->open() as $row) {
                ++$read;
                $control->guard($read, $bytes);
                $values = $plan->presentRow($row, $formatters);
                $bytes += $this->writeRow($stream, $values, $cells);
                ++$written;
            }
        } catch (Throwable $failure) {
            $source->close();
            $sink->discard();

            throw $failure;
        }

        $source->close();

        return new ExportOutcome(
            $sink->finish($bytes, 'text/csv; charset=utf-8'),
            new RowCounts(read: $read, accepted: $written, written: $written),
            $cells->sanitizedCells(),
        );
    }

    private function preamble(): string
    {
        return $this->options->byteOrderMark ? "\xEF\xBB\xBF" : '';
    }

    /**
     * @param resource $stream
     * @param list<string|int|bool|null> $values
     */
    private function writeRow($stream, array $values, CellPolicy $cells): int
    {
        return $this->write($stream, $this->row($values, $cells));
    }

    /**
     * @param list<string|int|bool|null> $values
     */
    private function row(array $values, CellPolicy $cells): string
    {
        $fields = [];

        foreach ($values as $value) {
            $fields[] = $this->enclose($cells->apply($value));
        }

        return implode($this->options->delimiter, $fields) . $this->options->lineEnding;
    }

    private function enclose(string $field): string
    {
        $mustEnclose = str_contains($field, $this->options->delimiter)
            || str_contains($field, $this->options->enclosure)
            || str_contains($field, "\n")
            || str_contains($field, "\r");

        if (!$mustEnclose) {
            return $field;
        }

        $escaped = str_replace(
            $this->options->enclosure,
            $this->options->enclosure . $this->options->enclosure,
            $field,
        );

        return $this->options->enclosure . $escaped . $this->options->enclosure;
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
