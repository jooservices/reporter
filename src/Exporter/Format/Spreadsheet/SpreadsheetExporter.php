<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter\Format\Spreadsheet;

use JOOservices\Reporter\Capability\Capability;
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Diagnostics\RowCounts;
use JOOservices\Reporter\Exception\CapabilityException;
use JOOservices\Reporter\Exception\MappingException;
use JOOservices\Reporter\Exporter\CellPolicy;
use JOOservices\Reporter\Exporter\Engine\Spreadsheet\SpreadsheetEngine;
use JOOservices\Reporter\Exporter\ExportOutcome;
use JOOservices\Reporter\Exporter\Exporter;
use JOOservices\Reporter\Files\Sink\SinkFactory;
use JOOservices\Reporter\Files\TemporaryFile;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Target\Target;
use Throwable;

/**
 * Writes a report as a workbook through a streaming engine. A workbook is a ZIP container, so it is
 * built in a temporary file and published only when it is complete; a report that outgrows one sheet
 * either continues on the next sheet or is refused, by the policy the consumer chose, and is never
 * silently truncated.
 */
final readonly class SpreadsheetExporter implements Exporter
{
    public function __construct(
        private string $formatId,
        private SpreadsheetEngine $engine,
        private SpreadsheetOptions $options = new SpreadsheetOptions(),
        private SinkFactory $sinks = new SinkFactory(),
    ) {
        if (!in_array($formatId, $engine->formats(), true)) {
            throw new CapabilityException('This engine does not write that format.', [
                'engine' => $engine->id(),
                'format' => $formatId,
                'writes' => implode(', ', $engine->formats()),
            ]);
        }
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
        return [Capability::Streaming, Capability::SeekableTargetRequired];
    }

    public function export(
        ReportPlan $plan,
        Target $target,
        FormatterRegistry $formatters,
        ExportControl $control,
    ): ExportOutcome {
        $cells = new CellPolicy($this->options->sanitizeFormulas);
        $staged = $this->stagedPath();
        $perSheet = $this->engine->maxRowsPerSheet($this->formatId);
        $totals = new ColumnTotals($plan->columns);
        $source = $plan->rowSource->create();
        $read = 0;
        $written = 0;
        $sheets = 1;

        $this->refuseUnsupportedPresentation();
        $this->engine->present($this->options->presentation);
        $this->engine->open($staged, $this->formatId, $this->sheetName($sheets));

        try {
            $this->engine->writeRow($plan->headers());
            $rowsOnSheet = 1;

            foreach ($source->open() as $row) {
                ++$read;
                $control->guard($read, $written);

                if ($rowsOnSheet >= $perSheet) {
                    $this->overflow($plan, $perSheet, ++$sheets);
                    $rowsOnSheet = 1;
                }

                $values = $this->cells($plan, $row, $formatters, $cells);
                $totals->add($values);
                $this->engine->writeRow($values);
                ++$written;
                ++$rowsOnSheet;
            }

            $this->writeTotals($totals);
            $this->engine->close();
        } catch (Throwable $failure) {
            $source->close();
            $this->discardQuietly();

            throw $failure;
        }

        $source->close();

        return new ExportOutcome(
            $this->sinks->for($target)->publishStaged($staged, $this->contentType()),
            new RowCounts(read: $read, accepted: $written, written: $written),
            $cells->sanitizedCells(),
        );
    }

    /**
     * Writes the totals row, when the caller asked for one and the report has a column to total.
     * It is written on the last sheet, after the rows it sums, and it is not counted as a row of
     * the report: a reader can tell a total from a record, and so can a caller reading the counts.
     */
    private function writeTotals(ColumnTotals $totals): void
    {
        $label = $this->options->totalsLabel;

        if ($label === null || !$totals->wanted()) {
            return;
        }

        $this->engine->writeRow($totals->row($label));
    }

    /**
     * A sheet that cannot keep its header in view is said so, rather than written and left to
     * scroll away under a reader who was told it would not.
     */
    private function refuseUnsupportedPresentation(): void
    {
        if (!$this->options->presentation->freezeHeader) {
            return;
        }

        if ($this->engine->supportsFrozenHeader($this->formatId)) {
            return;
        }

        throw new CapabilityException('This format cannot keep its header row in view.', [
            'format' => $this->formatId,
            'engine' => $this->engine->id(),
        ]);
    }

    /**
     * Cleans up after a failed export without replacing the failure the caller must see: an engine
     * that cannot even throw its workbook away has nothing more useful to report than the reason the
     * export failed in the first place.
     */
    private function discardQuietly(): void
    {
        try {
            $this->engine->discard();
        } catch (Throwable) {
            // Intentionally ignored: the original failure is rethrown by the caller.
        }
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return list<string|int|bool|null>
     */
    private function cells(
        ReportPlan $plan,
        array $row,
        FormatterRegistry $formatters,
        CellPolicy $cells,
    ): array {
        $values = [];

        foreach ($plan->presentRow($row, $formatters) as $index => $value) {
            $values[] = $this->cell($plan, $index, $value, $cells);
        }

        return $values;
    }

    private function cell(
        ReportPlan $plan,
        int $index,
        string|int|bool|null $value,
        CellPolicy $cells,
    ): string|int|bool|null {
        if (!is_string($value)) {
            return $value;
        }

        if (mb_strlen($value) > $this->engine->maxCellLength()) {
            throw new MappingException('A value is longer than a cell of this format can hold.', [
                'report' => $plan->reportId,
                'column' => $plan->columns[$index]->key,
                'length' => mb_strlen($value),
                'allowed' => $this->engine->maxCellLength(),
            ]);
        }

        return $cells->apply($value);
    }

    private function overflow(ReportPlan $plan, int $perSheet, int $sheets): void
    {
        if (!$this->options->splitsOnOverflow()) {
            throw new CapabilityException('This report does not fit in one sheet of this format.', [
                'report' => $plan->reportId,
                'format' => $this->formatId,
                'rowsPerSheet' => $perSheet,
            ]);
        }

        $this->engine->startSheet($this->sheetName($sheets));
        $this->engine->writeRow($plan->headers());
    }

    private function sheetName(int $sheet): string
    {
        // A workbook allows 31 characters in a sheet name, counted as characters: a Vietnamese or
        // CJK name must be cut by character, never by byte.
        $suffix = $sheet > 1 ? ' ' . $sheet : '';
        $room = 31 - strlen($suffix);

        return mb_substr($this->options->sheetName, 0, $room) . $suffix;
    }

    private function contentType(): string
    {
        return $this->formatId === 'ods'
            ? 'application/vnd.oasis.opendocument.spreadsheet'
            : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    }

    private function stagedPath(): string
    {
        return TemporaryFile::path('reporter-workbook-');
    }
}
