<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter\Format\Pdf;

use JOOservices\Reporter\Capability\Capability;
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Diagnostics\RowCounts;
use JOOservices\Reporter\Exception\CapabilityException;
use JOOservices\Reporter\Exporter\Engine\Pdf\PdfEngine;
use JOOservices\Reporter\Exporter\Engine\Pdf\PdfEngineRegistry;
use JOOservices\Reporter\Exporter\ExportOutcome;
use JOOservices\Reporter\Exporter\Exporter;
use JOOservices\Reporter\Files\Sink\SinkFactory;
use JOOservices\Reporter\Files\TemporaryFile;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Target\Target;
use JOOservices\Reporter\Template\AssetResolver;
use JOOservices\Reporter\Template\TemplateDefinition;
use JOOservices\Reporter\Template\TemplateRegistry;
use JOOservices\Reporter\Template\TemplateRenderer;
use Throwable;

/**
 * Writes a report as PDF: a template draws the page, an engine renders it. A document and a paginated
 * table are both this format; the template says which layout it is.
 *
 * A PDF is not a stream: the whole document is laid out before a single byte of it exists, so the
 * exporter collects the rows it was allowed to collect, refuses a report larger than the engine
 * accepts before opening the source, and publishes only a complete document.
 */
final readonly class PdfExporter implements Exporter
{
    public function __construct(
        private TemplateRegistry $templates,
        private PdfEngineRegistry $engines,
        private TemplateRenderer $renderer,
        private AssetResolver $assets,
        private SinkFactory $sinks = new SinkFactory(),
    ) {
    }

    public function formatId(): string
    {
        return Format::PDF;
    }

    /**
     * @return list<Capability>
     */
    public function capabilities(): array
    {
        return [
            Capability::Templates,
            Capability::Assets,
            Capability::Pagination,
            Capability::RemoteEngine,
            Capability::SeekableTargetRequired,
        ];
    }

    public function export(
        ReportPlan $plan,
        Target $target,
        FormatterRegistry $formatters,
        ExportControl $control,
    ): ExportOutcome {
        $template = $this->templates->get($this->templateId($plan));
        $engine = $this->engines->resolve($this->engineId($plan));

        if (!$template->supports($engine->id())) {
            throw new CapabilityException('This template cannot be rendered by that engine.', [
                'template' => $template->id,
                'engine' => $engine->id(),
                'supported' => implode(', ', $template->engines),
            ]);
        }

        if ($this->renderer->id() !== $template->rendererId) {
            throw new CapabilityException('This template needs another renderer.', [
                'template' => $template->id,
                'renderer' => $this->renderer->id(),
                'needs' => $template->rendererId,
            ]);
        }

        $assets = $this->assets->resolve($template->assets);
        $source = $plan->rowSource->create();
        $rows = [];
        $read = 0;

        try {
            foreach ($source->open() as $row) {
                ++$read;
                $control->guard($read, 0);
                $this->refuseOverflow($plan, $engine, $read);
                $rows[] = $plan->presentRow($row, $formatters);
            }
        } finally {
            $source->close();
        }

        $html = $this->renderer->render($template, $plan->headers(), $rows, $this->variables($plan), $assets);
        $staged = TemporaryFile::path('reporter-pdf-');
        file_put_contents($staged, $engine->render($html, $assets));

        try {
            $file = $this->sinks->for($target)->publishStaged($staged, 'application/pdf');
        } catch (Throwable $failure) {
            if (is_file($staged)) {
                unlink($staged);
            }

            throw $failure;
        }

        return new ExportOutcome(
            file: $file,
            rows: new RowCounts(read: $read, accepted: $read, written: $read),
            engineId: $engine->id(),
            engineIsRemote: $engine->isRemote(),
        );
    }

    /**
     * @return array<string, scalar|null>
     */
    private function variables(ReportPlan $plan): array
    {
        $variables = $plan->metadata;
        $variables['report'] = $plan->reportId;
        $variables['timezone'] = $plan->timezone()->getName();

        return $variables;
    }

    private function templateId(ReportPlan $plan): string
    {
        $id = $plan->metadata['template'] ?? null;

        if (!is_string($id) || $id === '') {
            throw new CapabilityException('A PDF export needs the template it should draw.', [
                'report' => $plan->reportId,
                'registered' => implode(', ', $this->templates->ids()),
            ]);
        }

        return $id;
    }

    private function engineId(ReportPlan $plan): ?string
    {
        $id = $plan->metadata['engine'] ?? null;

        if (!is_string($id)) {
            return null;
        }

        return $id === '' ? null : $id;
    }

    private function refuseOverflow(ReportPlan $plan, PdfEngine $engine, int $read): void
    {
        if ($read <= $engine->maxRows()) {
            return;
        }

        throw new CapabilityException('This report is larger than the PDF engine accepts.', [
            'report' => $plan->reportId,
            'engine' => $engine->id(),
            'maxRows' => $engine->maxRows(),
        ]);
    }
}
