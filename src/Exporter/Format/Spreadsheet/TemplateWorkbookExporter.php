<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter\Format\Spreadsheet;

use JOOservices\Reporter\Capability\Capability;
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Diagnostics\RowCounts;
use JOOservices\Reporter\Exception\CapabilityException;
use JOOservices\Reporter\Exporter\CellPolicy;
use JOOservices\Reporter\Exporter\Engine\Workbook\WorkbookTemplateEngine;
use JOOservices\Reporter\Exporter\ExportOutcome;
use JOOservices\Reporter\Exporter\Exporter;
use JOOservices\Reporter\Files\Sink\SinkFactory;
use JOOservices\Reporter\Files\TemporaryFile;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Target\Target;
use Throwable;

/**
 * Fills a workbook a designer made: the template keeps its styles, images and layout, the report
 * fills its variables and its row area. This path loads the whole workbook on purpose, so it is
 * bounded: a report larger than the engine accepts is refused before a row is read, and the
 * streaming exporter remains the path for a large report.
 */
final readonly class TemplateWorkbookExporter implements Exporter
{
    public function __construct(
        private WorkbookTemplateEngine $engine,
        private string $templatePath,
        private bool $sanitizeFormulas = true,
        private SinkFactory $sinks = new SinkFactory(),
    ) {
    }

    public function formatId(): string
    {
        return Format::XLSX;
    }

    /**
     * @return list<Capability>
     */
    public function capabilities(): array
    {
        return [Capability::Templates, Capability::Assets, Capability::SeekableTargetRequired];
    }

    public function export(
        ReportPlan $plan,
        Target $target,
        FormatterRegistry $formatters,
        ExportControl $control,
    ): ExportOutcome {
        $cells = new CellPolicy($this->sanitizeFormulas);
        $declared = $this->engine->open($this->templatePath);
        $source = $plan->rowSource->create();
        $read = 0;
        $written = 0;

        try {
            $this->engine->fillVariables($this->variables($plan, $declared));

            foreach ($source->open() as $row) {
                ++$read;
                $control->guard($read, $written);
                $this->refuseOverflow($plan, $read);
                $this->engine->writeRow($this->cells($plan, $row, $formatters, $cells));
                ++$written;
            }

            $staged = $this->stagedPath();
            $this->engine->save($staged);
        } catch (Throwable $failure) {
            $source->close();
            $this->discardQuietly();

            throw $failure;
        }

        $source->close();

        return new ExportOutcome(
            $this->sinks->for($target)->publishStaged(
                $staged,
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ),
            new RowCounts(read: $read, accepted: $written, written: $written),
            $cells->sanitizedCells(),
        );
    }

    /**
     * The values a template may ask for: the report's own metadata, plus the period and the column
     * headers, all as scalars.
     *
     * @param list<string> $declared
     *
     * @return array<string, scalar|null>
     */
    private function variables(ReportPlan $plan, array $declared): array
    {
        $available = $plan->metadata;
        $available['report'] = $plan->reportId;
        $available['timezone'] = $plan->timezone()->getName();
        $available['columns'] = implode(', ', $plan->headers());

        $missing = array_diff($declared, array_keys($available));

        if ($missing !== []) {
            throw new CapabilityException('The template asks for variables this report does not have.', [
                'report' => $plan->reportId,
                'missing' => implode(', ', $missing),
                'available' => implode(', ', array_keys($available)),
            ]);
        }

        return $available;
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

        foreach ($plan->presentRow($row, $formatters) as $value) {
            $values[] = is_string($value) ? $cells->apply($value) : $value;
        }

        return $values;
    }

    private function refuseOverflow(ReportPlan $plan, int $read): void
    {
        if ($read <= $this->engine->maxRows()) {
            return;
        }

        throw new CapabilityException('This report is larger than the template engine accepts.', [
            'report' => $plan->reportId,
            'engine' => $this->engine->id(),
            'maxRows' => $this->engine->maxRows(),
        ]);
    }

    private function discardQuietly(): void
    {
        try {
            $this->engine->discard();
        } catch (Throwable) {
            // Intentionally ignored: the original failure is rethrown by the caller.
        }
    }

    private function stagedPath(): string
    {
        return TemporaryFile::path('reporter-template-');
    }
}
