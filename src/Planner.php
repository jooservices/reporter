<?php

declare(strict_types=1);

namespace JOOservices\Reporter;

use DateTimeZone;
use JOOservices\Reporter\Capability\Capability;
use JOOservices\Reporter\Exception\CapabilityException;
use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\Exporter\Exporter;
use JOOservices\Reporter\Exporter\ExporterRegistry;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Report\ReportRegistry;
use JOOservices\Reporter\Target\Target;

/**
 * Decides whether an export can be done at all, and prepares it. Everything that can be refused is
 * refused here, before a row source is opened: an unknown report or format, a template or engine the
 * exporter does not support, a destination that cannot seek, a column naming a formatter nobody
 * registered.
 */
final readonly class Planner
{
    public function __construct(
        private ReportRegistry $reports,
        private ExporterRegistry $exporters,
        private FormatterRegistry $formatters,
        private DateTimeZone $defaultTimezone = new DateTimeZone('UTC'),
    ) {
    }

    public function plan(ExportRequest $request, Target $target): PlannedExport
    {
        $definition = $this->reports->get($request->reportId);
        $exporter = $this->exporters->get($request->formatId);

        $this->refuseUnsupported($request, $target, $exporter);

        // A report that named no timezone is placed in the application's, so an application states
        // it once in its wiring instead of in every report it owns.
        $plan = $definition->plan($request->input)->inTimezone($this->defaultTimezone);

        if ($plan->reportId !== $request->reportId) {
            throw new ConfigurationException('A report definition returned a plan for another report.', [
                'requested' => $request->reportId,
                'planned' => $plan->reportId,
            ]);
        }

        $this->refuseUnknownFormatters($plan);

        return new PlannedExport($plan->selecting($request->templateId, $request->engineId), $exporter);
    }

    public function defaultTimezone(): DateTimeZone
    {
        return $this->defaultTimezone;
    }

    private function refuseUnsupported(ExportRequest $request, Target $target, Exporter $exporter): void
    {
        $capabilities = $exporter->capabilities();

        if ($request->templateId !== null) {
            $this->refuseTemplate($request, $capabilities);
        }

        if ($request->engineId !== null) {
            $this->refuseEngine($request, $capabilities);
        }

        if (in_array(Capability::SeekableTargetRequired, $capabilities, true)) {
            $this->refuseForwardOnlyTarget($request, $target);
        }
    }

    /**
     * @param list<Capability> $capabilities
     */
    private function refuseTemplate(ExportRequest $request, array $capabilities): void
    {
        if (in_array(Capability::Templates, $capabilities, true)) {
            return;
        }

        throw new CapabilityException('This format does not render templates.', [
            'format' => $request->formatId,
            'template' => $request->templateId,
        ]);
    }

    /**
     * @param list<Capability> $capabilities
     */
    private function refuseEngine(ExportRequest $request, array $capabilities): void
    {
        if (in_array(Capability::RemoteEngine, $capabilities, true)) {
            return;
        }

        if (in_array(Capability::Templates, $capabilities, true)) {
            return;
        }

        throw new CapabilityException('This format has no selectable engine.', [
            'format' => $request->formatId,
            'engine' => $request->engineId,
        ]);
    }

    private function refuseForwardOnlyTarget(ExportRequest $request, Target $target): void
    {
        if ($target->isSeekable()) {
            return;
        }

        throw new CapabilityException('This format needs a destination it can seek in.', [
            'format' => $request->formatId,
            'target' => $target->describe(),
        ]);
    }

    private function refuseUnknownFormatters(ReportPlan $plan): void
    {
        foreach ($plan->columns as $column) {
            if ($column->formatterId !== null && !$this->formatters->has($column->formatterId)) {
                throw new ConfigurationException('A column names a formatter nobody registered.', [
                    'report' => $plan->reportId,
                    'column' => $column->key,
                    'formatter' => $column->formatterId,
                ]);
            }
        }
    }
}
