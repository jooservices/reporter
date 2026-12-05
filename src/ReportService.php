<?php

declare(strict_types=1);

namespace JOOservices\Reporter;

use DateTimeImmutable;
use JOOservices\Reporter\Capability\Capability;
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Diagnostics\ExportDiagnostics;
use JOOservices\Reporter\Diagnostics\ExportObserver;
use JOOservices\Reporter\Diagnostics\NullObserver;
use JOOservices\Reporter\Diagnostics\StageTimer;
use JOOservices\Reporter\Exception\ReporterException;
use JOOservices\Reporter\Exporter\Exporter;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Target\Target;

/**
 * The one public entry point. It orchestrates an export and nothing else: it builds no exporter,
 * knows no format rule and never inspects a framework type.
 */
final readonly class ReportService
{
    public function __construct(
        private Planner $planner,
        private FormatterRegistry $formatters,
        private ExportObserver $observer = new NullObserver(),
    ) {
    }

    public function export(
        ExportRequest $request,
        Target $target,
        ?ExportControl $control = null,
    ): ExportResult {
        $control ??= new ExportControl();
        $control->watch($this->observer, $request->reportId);

        $this->observer->exportStarted($request);

        $timer = new StageTimer();
        $startedAt = new DateTimeImmutable();

        try {
            $timer->start('plan');
            $planned = $this->planner->plan($request, $target);
            $timer->stop('plan');

            $timer->start('export');
            $outcome = $planned->exporter->export($planned->plan, $target, $this->formatters, $control);
            $timer->stop('export');
        } catch (ReporterException $failure) {
            $this->observer->exportFailed($request, $failure);

            throw $failure;
        }

        $result = new ExportResult(
            $request->reportId,
            $outcome->file,
            $outcome->rows,
            new ExportDiagnostics(
                $timer->durations(),
                memory_get_peak_usage(true),
                $request->formatId,
                $outcome->engineId ?? $request->engineId,
                $outcome->engineIsRemote ?? $this->rendersRemotely($planned->exporter),
                $startedAt,
                new DateTimeImmutable(),
                $outcome->sanitizedCells,
            ),
        );

        $this->observer->exportFinished($result);

        return $result;
    }

    private function rendersRemotely(Exporter $exporter): bool
    {
        return in_array(Capability::RemoteEngine, $exporter->capabilities(), true);
    }
}
